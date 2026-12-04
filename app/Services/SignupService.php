<?php

namespace App\Services;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Consent\MarketingConsent;
use App\Services\Journeys\JourneyService;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Sms\SmsService;
use App\Support\SignupOrigin;
use App\Support\SiteLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Cadastro público ("Experimente grátis", no padrão do trial do DocuSign): e-mail → dados → código por SMS.
 * A conta (no plano do cadastro, por padrão o plano gratuito à venda) e o usuário administrador só são criados
 * depois do código certo, com o celular já confirmado: o acesso ao app só é liberado após a confirmação.
 *
 * Configuração em Superadmin › Configurações gerais › Cadastro público (signup.*); o código sai pela ação
 * "Código do cadastro" de Superadmin › SMS.
 */
class SignupService
{
    /** Proteção contra disparo de SMS em massa pelo formulário público (SMS pumping). */
    public const MAX_SMS_PER_IP_HOUR = 6;

    public const MAX_SMS_PER_PHONE_DAY = 6;

    public function __construct(protected SmsService $sms) {}

    public function enabled(): bool
    {
        return Setting::get('signup.enabled', '0') === '1';
    }

    /** Plano das contas criadas pelo cadastro: o escolhido ou, sem escolha, o plano gratuito à venda. */
    public function plan(): ?Plan
    {
        $id = Setting::get('signup.plan_id');
        $plan = $id ? Plan::where('active', true)->find((int) $id) : null;

        return $plan ?? Plan::where('active', true)->where('price', 0)->orderBy('id')->first();
    }

    /** Link configurado em Configurações gerais ou, sem ele, a página do site (odsign.com.br/termos-de-uso). */
    public function termsUrl(): ?string
    {
        return Setting::get('signup.terms_url') ?: SiteLinks::terms();
    }

    public function privacyUrl(): ?string
    {
        return Setting::get('signup.privacy_url') ?: SiteLinks::privacy();
    }

    /** O que impede o cadastro agora (vazio = disponível). @return list<string> */
    public function issues(): array
    {
        $issues = [];
        if (! $this->enabled()) {
            $issues[] = 'O cadastro público está desligado (Superadmin › Configurações gerais › Cadastro público).';
        }
        if (! $this->plan()) {
            $issues[] = 'Nenhum plano à venda para as novas contas: escolha o plano do cadastro em Configurações gerais.';
        }
        // Com a confirmação pelo WhatsApp pronta, o SMS não é preciso (fica como alternativa na tela, se estiver pronto).
        if (! app(SignupWhatsApp::class)->available()) {
            foreach ($this->sms->status('signup_verification')['issues'] as $issue) {
                $issues[] = 'SMS › Código do cadastro: '.$issue;
            }
        }

        return $issues;
    }

    public function available(): bool
    {
        return $this->issues() === [];
    }

    /** Só celular brasileiro (DDD + 9 dígitos começando com 9): o SMS da plataforma envia para o Brasil e isso barra números caros. */
    public static function brazilianMobile(?string $digits): bool
    {
        return (bool) preg_match('/^55[1-9][1-9]9\d{8}$/', (string) $digits);
    }

    /** Limites por IP e por número antes de cada envio de código. Lança RuntimeException com a mensagem da tela. */
    public function guardSms(string $phone, ?string $ip): void
    {
        $key = 'signup-sms:'.($ip ?: 'sem-ip');
        $today = SmsMessage::where('action', 'signup_verification')->where('to', $phone)->where('created_at', '>=', now()->subDay())->count();
        if ($today >= self::MAX_SMS_PER_PHONE_DAY) {
            throw new RuntimeException('Muitos códigos pedidos para este celular. Tente de novo amanhã ou use outro número.');
        }
        if (RateLimiter::hit($key, 3600) > self::MAX_SMS_PER_IP_HOUR) {
            throw new RuntimeException('Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora.');
        }
    }

    /**
     * Cria a conta e o usuário administrador (celular confirmado) a partir do cadastro concluído.
     * E-mail e celular são conferidos de novo aqui: dois cadastros simultâneos com o mesmo e-mail ou o mesmo
     * celular (os dois recebem o código) não criam duas contas. Cadastro desligado no meio do caminho não cria conta.
     */
    public function complete(Signup $signup): User
    {
        $plan = $this->plan() ?? throw new RuntimeException('O cadastro está indisponível no momento. Tente mais tarde.');

        $user = DB::transaction(function () use ($signup, $plan) {
            // A mesma linha serializa as conclusões e o desligamento do cadastro pelo Superadmin.
            $enabled = Setting::whereKey('signup.enabled')->lockForUpdate()->first();
            if ($enabled?->value !== '1') {
                throw new RuntimeException('O cadastro está indisponível no momento. Tente mais tarde.');
            }
            if (User::query()->where('email', $signup->email)->exists()) {
                throw new RuntimeException('Este e-mail já tem uma conta. Entre com ele ou recupere a senha.');
            }
            if (! $signup->phone || User::where('phone', $signup->phone)->whereNotNull('phone_verified_at')->exists()) {
                throw new RuntimeException('Este celular já está confirmado em outra conta. Entre com ela ou use outro número.');
            }
            $name = trim($signup->first_name.' '.$signup->last_name);
            // Parceiro do link (?parceiro=CODIGO): a conta nasce ligada a ele e, sem outro cupom no link, com o cupom dele.
            $origin = SignupOrigin::normalize($signup->origin);
            $partner = Partner::byCode($origin['partner'] ?? null);
            if ($partner && empty($origin['coupon']) && ($code = $partner->coupon()->value('code'))) {
                $origin['coupon'] = $code;
            }
            $account = Account::create([
                'name' => trim((string) $signup->company) ?: $name,
                'email' => $signup->email,
                'plan_id' => $plan->id,
                'partner_id' => $partner?->id,
                'status' => 'active',
                // origin: campanha (UTM) e endereço de onde veio o cadastro (SignupOrigin), para medir anúncios e links.
                'settings' => ['signup' => ['at' => now()->toIso8601String(), 'marketing_opt_in' => $signup->marketing_opt_in, 'ip' => $signup->ip] + array_filter(['origin' => $origin])],
            ]);
            $user = new User(['account_id' => $account->id, 'name' => $name, 'email' => $signup->email, 'phone' => $signup->phone, 'role' => 'admin', 'status' => 'active']);
            // A senha já está em hash no cadastro (o cast "hashed" não refaz o hash).
            $user->forceFill(['password' => $signup->getAttributes()['password'], 'phone_verified_at' => now()])->save();
            $signup->forceFill(['user_id' => $user->id, 'completed_at' => now(), 'phone_verified_at' => now()])->save();
            ActivityLog::record('signup', $account, ['plan' => $plan->name], 'Cadastro público: '.$account->name);
            // Aceite das dicas, novidades e ofertas por e-mail (caixa desmarcada do 1/3), com a prova; marcando ou não, já
            // respondeu (o aviso do app não aparece). O WhatsApp vale sem aceite, até a pessoa pedir para parar.
            $consent = app(MarketingConsent::class);
            if ($signup->marketing_opt_in) {
                $consent->grant($user, ['email'], 'signup', MarketingConsent::emailText(), $signup->ip, $signup->user_agent);
            }
            $consent->prompted($user);

            return $user;
        });
        // Indique e ganhe: a conta criada pelo link de indicação fica ligada a quem indicou (nunca impede o cadastro).
        if ($user->account) {
            Referrals::safely(fn (Referrals $r) => $r->attach($user->account, $user->account->setting('signup.origin')));
        }
        // Funil (relatório Origem e conversões): a conta criada pelo cadastro.
        if ($user->account) {
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($user->account, 'cadastro'));
        }
        // Boas-vindas pelo WhatsApp na hora (mensagem da conta), depois de gravar a conta.
        JourneyService::safely(fn (JourneyService $j) => $j->trigger($user, 'welcome', 'signup', null, true));
        // Sino da equipe do Superadmin (módulo Contas): nova conta pelo cadastro público.
        if ($user->account) {
            app(PlatformAlerts::class)->signup($user->account, $user, $plan);
        }

        return $user;
    }

    /** Remove cadastros não concluídos com mais de 7 dias (dados pessoais não ficam guardados sem motivo). */
    public function prune(): int
    {
        return Signup::whereNull('completed_at')->where('created_at', '<', now()->subDays(7))->delete();
    }
}
