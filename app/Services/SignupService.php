<?php

namespace App\Services;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\EmailCode;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\User;
use App\Services\Billing\Referrals;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Verification\EmailCodes;
use App\Support\LegalInfo;
use App\Support\SignupOrigin;
use App\Support\SiteLinks;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cadastro público ("Experimente grátis", no padrão do trial do DocuSign): e-mail → dados → código por e-mail, sem
 * celular (07/12/2026). A conta (no plano do cadastro, por padrão o plano gratuito à venda) e o usuário administrador só
 * são criados com o e-mail confirmado: pelo código certo ou, sem código, pelo Google ou pela Apple.
 *
 * Configuração em Superadmin › Configurações gerais › Cadastro público (signup.*); o código sai por EmailCodes.
 */
class SignupService
{
    /** Proteção contra o disparo de e-mails em massa pelo formulário público. */
    public const MAX_CODES_PER_IP_HOUR = 10;

    public const MAX_CODES_PER_EMAIL_DAY = 6;

    public function __construct(protected EmailCodes $codes) {}

    public function enabled(): bool
    {
        return Setting::get('signup.enabled', '0') === '1';
    }

    /**
     * Plano das contas criadas pelo cadastro: o escolhido ou, sem escolha, o plano gratuito à venda. Nunca o Interno, da operação,
     * nem o Pague pelo uso, que pede cartão.
     */
    public function plan(): ?Plan
    {
        $id = Setting::get('signup.plan_id');
        $selling = fn () => Plan::where('active', true)->where('name', '<>', PlanCatalogSeeder::PROTECTED);
        $plan = $id ? $selling()->find((int) $id) : null;

        return $plan && ! $plan->usage_based ? $plan : $selling()->where('price', 0)->orderBy('id')->get()->first(fn (Plan $p) => $p->freeLimited());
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
            $issues[] = 'Nenhum plano à venda para as novas contas: escolha o plano do cadastro em Superadmin › Planos.';
        }

        return $issues;
    }

    public function available(): bool
    {
        return $this->issues() === [];
    }

    /** Só celular brasileiro (DDD + 9 dígitos começando com 9): as mensagens da plataforma vão só para o Brasil. */
    public static function brazilianMobile(?string $digits): bool
    {
        return (bool) preg_match('/^55[1-9][1-9]9\d{8}$/', (string) $digits);
    }

    /**
     * Envia o código ao e-mail do cadastro, com os limites por IP e por endereço (um cadastro novo com o mesmo e-mail não
     * zera a conta). Lança RuntimeException com a mensagem da tela.
     */
    public function sendCode(Signup $signup, ?string $ip): void
    {
        $lock = Cache::lock('signup-email:'.hash('sha256', $signup->email), 60);
        if (! $lock->get()) {
            throw new RuntimeException('Já há um envio em andamento para este e-mail. Aguarde um instante.');
        }
        try {
            $today = EmailCode::where('purpose', 'signup')->where('email', $signup->email)->where('created_at', '>=', now()->subDay())->count();
            if ($today >= self::MAX_CODES_PER_EMAIL_DAY) {
                throw new RuntimeException('Muitos códigos pedidos para este e-mail. Tente de novo amanhã.');
            }
            if (RateLimiter::hit('signup-email-ip:'.($ip ?: 'sem-ip'), 3600) > self::MAX_CODES_PER_IP_HOUR) {
                throw new RuntimeException('Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora.');
            }
            $this->codes->send('signup', $signup, $signup->email);
        } finally {
            $lock->release();
        }
    }

    /**
     * Corrigir e-mail, na etapa do código: o cadastro continua com os mesmos dados e o endereço certo. É um registro novo, no
     * lugar do anterior, para o código sair na hora, sem o intervalo do que foi para o endereço errado.
     */
    public function correctEmail(Signup $signup, string $email): Signup
    {
        return DB::transaction(function () use ($signup, $email) {
            $fixed = $signup->replicate()->fill(['email' => $email]);
            $fixed->save();
            $this->codes->cancel('signup', $signup);
            $signup->delete();

            return $fixed;
        });
    }

    /**
     * Cria a conta e o usuário administrador a partir do cadastro com o e-mail já confirmado (código por e-mail, Google
     * ou Apple). O e-mail é conferido de novo aqui: dois cadastros simultâneos com o mesmo e-mail não criam duas contas.
     * Cadastro desligado no meio do caminho não cria conta.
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
                // terms: a versão dos Termos, da Política e do Acordo aceita agora, com a data e o IP. origin: campanha (UTM) e
                // endereço de onde veio o cadastro (SignupOrigin), para medir anúncios e links.
                'settings' => ['signup' => ['at' => now()->toIso8601String(), 'ip' => $signup->ip, 'terms' => LegalInfo::VERSION] + array_filter(['origin' => $origin])],
            ]);
            $user = new User(['account_id' => $account->id, 'name' => $name, 'email' => $signup->email, 'role' => 'admin', 'status' => 'active']);
            // A senha já está em hash no cadastro (o cast "hashed" não refaz o hash).
            $user->forceFill(['password' => $signup->getAttributes()['password'], 'email_verified_at' => now()])->save();
            // A senha está no usuário, e o IP, na conta: o cadastro concluído não guarda outra cópia.
            $signup->forceFill(['user_id' => $user->id, 'completed_at' => now(), 'password' => null, 'ip' => null, 'user_agent' => null])->save();
            ActivityLog::record('signup', $account, ['plan' => $plan->name], 'Cadastro público: '.$account->name);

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
        // Sino da equipe do Superadmin (módulo Contas): nova conta pelo cadastro público.
        if ($user->account) {
            app(PlatformAlerts::class)->signup($user->account, $user, $plan);
        }

        return $user;
    }

    /**
     * Conta criada por um aplicativo conectado com permissão de provisão (hoje o Orvya, pelo /oauth/provision): os mesmos
     * dados que a pessoa informou lá, com o e-mail já confirmado por ele, no mesmo plano do cadastro público. Não passa
     * pelo `signup.enabled` (o cadastro público do site é outra porta; quem liga e desliga a provisão é a permissão do
     * aplicativo), mas exige um plano para as contas novas.
     *
     * A senha nasce aleatória e não é informada a ninguém: a pessoa usa o ODSign pelo aplicativo e, se quiser entrar
     * direto aqui, pede uma senha pelo "Esqueci minha senha". Nenhum e-mail sai daqui (decisão de 09/12/2026).
     *
     * `terms`: a versão dos Termos do ODSign que a pessoa aceitou no cadastro do aplicativo, quando ele a informa.
     *
     * @param  array{email: string, name: string, company?: ?string, terms?: ?string, origin?: array<string, mixed>}  $data
     */
    public function provision(array $data): User
    {
        $plan = $this->plan() ?? throw new RuntimeException('Nenhum plano à venda para as contas novas.');
        $email = mb_strtolower(trim($data['email']));
        $name = trim($data['name']) !== '' ? trim($data['name']) : $email;

        $user = DB::transaction(function () use ($data, $email, $name, $plan) {
            if (User::query()->where('email', $email)->exists()) {
                throw new RuntimeException('Este e-mail já tem uma conta.');
            }
            $account = Account::create([
                'name' => trim((string) ($data['company'] ?? '')) ?: $name,
                'email' => $email,
                'plan_id' => $plan->id,
                'status' => 'active',
                'settings' => ['signup' => ['at' => now()->toIso8601String()] + array_filter(['terms' => $data['terms'] ?? null, 'origin' => $data['origin'] ?? null])],
            ]);
            $user = new User(['account_id' => $account->id, 'name' => $name, 'email' => $email, 'role' => 'admin', 'status' => 'active']);
            $user->forceFill(['password' => Hash::make(Str::random(64)), 'email_verified_at' => now()])->save();
            ActivityLog::record('signup', $account, ['plan' => $plan->name, 'origin' => $data['origin'] ?? null], 'Conta criada pelo aplicativo: '.$account->name);

            return $user;
        });
        // Funil (relatório Origem e conversões) e sino da equipe do Superadmin, como no cadastro público.
        if ($user->account) {
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($user->account, 'cadastro'));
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
