<?php

namespace App\Services\Notifications;

use App\Models\Account;
use App\Models\AppRelease;
use App\Models\Coupon;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SealCertificate;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappTemplate;
use App\Services\Sms\SmsProviders;
use App\Support\Dates;
use App\Support\SignupOrigin;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avisos da plataforma no sino da equipe do Superadmin (cada tipo só para quem tem o módulo do painel): novas contas,
 * planos contratados, suspensões, Fale conosco, saúde das integrações (Asaas, SMS, modelos do
 * WhatsApp, certificado do selo) e o fim das trocas de versão pedidas pela própria pessoa.
 */
class PlatformAlerts
{
    public const SECURITY_EVENTS = [
        'login' => 'Cinco tentativas de senha incorreta para a mesma conta em dez minutos.',
        'admin' => 'Uma conta recebeu permissões administrativas.',
        'ssh' => 'Foram registradas várias falhas de autenticação SSH na VPS.',
        'backup' => 'A cópia de segurança falhou ou está atrasada. Confira o backup local e o envio externo.',
        'malware' => 'O ClamAV encontrou um arquivo suspeito no armazenamento local. Confira a varredura na VPS.',
        'protection' => 'Uma proteção da VPS ou a verificação HTTPS do aplicativo falhou.',
        'boot_ok' => 'A VPS reiniciou. SSH, HTTP, HTTPS, WAF, banco de dados e antivírus passaram na verificação após a inicialização.',
        'queue' => 'A fila ou o agendador do aplicativo parou: convites, avisos, lembretes e conclusões esperam. Confira Filas e Agendador no Painel.',
        'short_domain' => 'O domínio dos links curtos parou de responder: os convites e os links que já saíram por ele não abrem. Confira o DNS, o certificado e o nginx. Em Configurações gerais, os próximos podem voltar ao endereço do app.',
        'dependencies' => 'A auditoria de dependências encontrou um aviso ou não conseguiu concluir.',
        'cli' => 'Alguém da equipe entrou no servidor como root pela CLI do Superadmin.',
        'cli_blocked' => 'A senha do root foi errada vezes demais na CLI do Superadmin, que ficou 15 minutos fechada.',
    ];

    public function security(string $event, ?int $userId = null): int
    {
        $team = $this->team()->reject(fn (User $user) => in_array($event, ['admin', 'cli'], true) && $user->id === $userId);

        return $this->center->send($team, 'platform.security', ['event' => $event, 'user_id' => $userId],
            $userId ? 'user' : null, $userId, 'security-'.$event.($userId ? '-'.$userId : ''));
    }

    /** Dias antes do vencimento do certificado do selo em que sai o aviso. */
    public const SEAL_WARN_DAYS = [30, 7, 1];

    /** Situações de modelo do WhatsApp que param os envios. */
    public const TEMPLATE_PROBLEMS = ['REJECTED', 'PAUSED', 'DISABLED'];

    public function __construct(protected NotificationCenter $center) {}

    public function signup(Account $account, User $user, ?Plan $plan): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.signup', array_filter([
            'account' => $account->name, 'name' => $user->name, 'email' => $user->email, 'plan' => $plan?->name,
            // De onde veio (campanha, clique de anúncio, página de entrada, domínio de referência): SignupOrigin.
            'origin' => SignupOrigin::label($account->settings['signup']['origin'] ?? null),
        ], fn ($v) => $v !== null), 'account', $account->id, "signup:{$account->id}", once: true));
    }

    public function checkoutPaid(Account $account, ?Plan $plan, int|string $subscriptionId, ?float $value = null, ?string $coupon = null): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.checkout_paid', array_filter([
            'account' => $account->name, 'plan' => $plan?->name, 'value' => $value, 'coupon' => $coupon,
        ], fn ($v) => $v !== null), 'account', $account->id, "checkout:{$subscriptionId}", once: true));
    }

    /**
     * Pagamento que não liberou nada na conta ($of: "do plano Team, já cancelado"): a equipe devolve ou acerta com o
     * cliente. Um aviso por cobrança.
     */
    public function paymentToReview(Payment $payment, string $of): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.payment_review', [
            'account' => $payment->account?->name, 'value' => (float) $payment->value, 'of' => $of, 'plan' => $payment->account?->plan()->value('name'),
        ], 'account', $payment->account_id, "payment-review:{$payment->id}", once: true));
    }

    /**
     * Dinheiro que voltou ou pode voltar ($kind: `refunded`, `partial` ou `disputed`, a contestação da compra no cartão), com o plano
     * que terminou por isso, se terminou. Um aviso por cobrança e motivo.
     */
    public function paymentReversed(Payment $payment, string $kind, ?string $ended = null): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.payment_reversed', [
            'account' => $payment->account?->name, 'value' => (float) $payment->value, 'kind' => $kind, 'ended' => $ended,
        ], 'account', $payment->account_id, "payment-reversed:{$kind}:{$payment->id}", once: true));
    }

    /** O pagamento confirmado que fechou o limite de usos de um cupom (Coupons::redeem): um aviso por limite. */
    public function couponExhausted(Coupon $coupon): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.coupon_exhausted', [
            'coupon' => $coupon->code, 'limit' => (int) $coupon->max_redemptions,
        ], 'coupon', $coupon->id, 'coupon-exhausted:'.$coupon->id.':'.$coupon->max_redemptions, once: true));
    }

    /** Plano cancelado pelo cliente em Plano e cobrança (PlanCancellation::cancel), com o último dia do plano. */
    public function planCanceled(Account $account, Subscription $sub): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.plan_canceled', [
            'account' => $account->name, 'plan' => $sub->plan?->name, 'until' => $sub->ends_at?->toDateString(),
        ], 'account', $account->id, 'plan-canceled:'.$sub->id.':'.$sub->canceled_at?->getTimestamp(), once: true));
    }

    /** Cancelamento desfeito pelo cliente em Plano e cobrança (PlanCancellation::resume), com a próxima cobrança. */
    public function planResumed(Account $account, Subscription $sub): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.plan_resumed', [
            'account' => $account->name, 'plan' => $sub->plan?->name, 'due' => $sub->next_due_date?->toDateString(),
        ], 'account', $account->id, 'plan-resumed:'.$sub->id.':'.now()->getTimestamp(), once: true));
    }

    public function accountSuspended(Account $account): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.account_suspended', ['account' => $account->name],
            'account', $account->id, 'suspended:'.$account->id.':'.($account->suspended_at?->getTimestamp() ?? now()->getTimestamp()), once: true));
    }

    /**
     * Cobrança pelo Asaas com problema (o texto de cada um fica no NotificationCatalog): `webhook`, os avisos de pagamento dele
     * estão sendo recusados; `unconfirmed`, há contas em atraso que ele não confirma; `removals`, o que foi cancelado aqui espera
     * a integração ser ligada; `cancel`, o cancelamento de um plano ficou sem resposta. Um aviso por problema e $period.
     *
     * @param  array<string, mixed>  $data
     */
    public function asaas(string $problem, string $period, array $data = []): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.asaas', ['problem' => $problem] + $data,
            'integration', 'asaas', "asaas-{$problem}:{$period}", once: true));
    }

    /**
     * Pague pelo uso com algo para a equipe conferir (o texto de cada um fica no NotificationCatalog): `close`, `mismatch`, `off`,
     * `refused`, `unanswered` e `declined`. Um aviso por problema e $period.
     *
     * @param  array<string, mixed>  $data
     */
    public function usage(string $problem, string $period, array $data = []): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.usage', ['problem' => $problem] + $data, 'usage', $problem, "usage-{$problem}:{$period}", once: true));
    }

    /**
     * Links curtos (o texto de cada um fica no NotificationCatalog): `blocked`, o Google apontou o destino de um link, que foi bloqueado;
     * `domain`, apontou o próprio domínio curto; `free`, os links grátis do site chegaram ao teto do dia. Um aviso por problema e $period.
     *
     * @param  array<string, mixed>  $data
     */
    public function shortLinks(string $problem, string $period, array $data = [], ?int $accountId = null): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.short_links', ['problem' => $problem] + $data,
            $accountId ? 'account' : 'short_links', $accountId ?? $problem, "short-links-{$problem}:{$period}", once: true));
    }

    /** Chave em settings: desde que dia o Asaas não confirma alguma conta em atraso (aaaa-mm-dd). */
    public const UNCONFIRMED_SINCE = 'platform.overdue_unconfirmed_since';

    /**
     * As contas em atraso que o Asaas não confirmou na rotina de hoje (BillingService::suspendOverdue). Uma noite sem resposta
     * passa sozinha: o aviso sai a partir do dia seguinte, uma vez por semana enquanto durar.
     *
     * @param  list<string>  $accounts  nomes das contas
     * @param  int|null  $status  código HTTP da falha (0 = sem resposta); null com a integração desligada
     */
    public function overdueUnconfirmed(array $accounts, ?int $status): void
    {
        NotificationCenter::safely(function () use ($accounts, $status) {
            $since = Setting::get(self::UNCONFIRMED_SINCE);
            $days = $since ? (int) Carbon::parse($since)->diffInDays(Dates::today()) : 0;
            if (! $accounts && $since) {
                Setting::put(self::UNCONFIRMED_SINCE, null);
            } elseif ($accounts && ! $since) {
                Setting::put(self::UNCONFIRMED_SINCE, Dates::today());
            } elseif ($days > 0) {
                $this->asaas('unconfirmed', $since.':'.intdiv($days - 1, 7), ['since' => $since, 'total' => count($accounts), 'account' => $accounts[0], 'status' => $status]);
            }
        });
    }

    /** @param  array{name: string, email: string, message: string}  $data */
    public function contact(array $data, string $subject): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.contact', [
            'actor' => $data['name'], 'email' => $data['email'], 'subject' => $subject, 'text' => $data['message'],
        ]));
    }

    /** Pedido de exclusão da própria conta feito no app do celular (a equipe confirma e exclui pelo Superadmin). */
    public function accountDeletion(User $user, ?string $reason): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.account_deletion', [
            'actor' => $user->name, 'email' => $user->email, 'account' => $user->account?->name, 'account_id' => $user->account_id, 'reason' => $reason,
        ], 'user', $user->id));
    }

    /** Provedor de SMS pausado (erro dele ou sem saldo): no máximo um aviso por hora e provedor. */
    public function smsPaused(string $provider, string $reason): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.sms_paused', [
            'provider' => SmsProviders::PROVIDERS[$provider]['label'] ?? $provider, 'reason' => $reason,
        ], 'sms_provider', $provider, "sms-paused:{$provider}:".now()->format('Y-m-d-H'), once: true));
    }

    /** A Meta rejeitou, pausou ou desativou um modelo (pelo webhook ou na sincronização). */
    public function whatsappTemplate(WhatsappTemplate $template): void
    {
        NotificationCenter::safely(function () use ($template) {
            if (! in_array($template->status, self::TEMPLATE_PROBLEMS, true)) {
                return;
            }
            $reason = $template->rejected_reason ? (WhatsappTemplate::REJECTION_LABELS[$template->rejected_reason] ?? $template->rejected_reason) : $template->status_detail;
            $this->center->send($this->team(), 'platform.whatsapp_template', [
                'name' => $template->name, 'status' => $template->status, 'status_label' => WhatsappTemplate::STATUS_LABELS[$template->status] ?? $template->status, 'reason' => $reason,
            ], 'whatsapp_template', $template->id, "template:{$template->id}:{$template->status}:".now()->toDateString(), once: true);
        });
    }

    /**
     * A Meta avisou que vai recusar ou mudar a categoria de um modelo (WhatsAppService::categoryChange), em geral 24 h antes: um
     * aviso por modelo, categoria e data.
     */
    public function whatsappTemplateWarned(WhatsappTemplate $template, string $category, ?CarbonInterface $at): void
    {
        $this->templateCategory($template, $category, 'warned:'.($at ?? now())->toDateString(), ['before' => true, 'at' => $at?->toIso8601String()]);
    }

    /** A Meta mudou a categoria de um modelo (pelo webhook ou na sincronização): um aviso por modelo, categoria e dia. */
    public function whatsappTemplateReclassified(WhatsappTemplate $template): void
    {
        $this->templateCategory($template, (string) $template->category, 'done:'.now()->toDateString());
    }

    /** @param  array<string, mixed>  $data */
    protected function templateCategory(WhatsappTemplate $template, string $category, string $key, array $data = []): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.whatsapp_template', $data + ['name' => $template->name, 'category' => $category],
            'whatsapp_template', $template->id, "template:{$template->id}:{$category}:{$key}", once: true));
    }

    /**
     * A classificação de qualidade de um número da plataforma caiu na Meta (WhatsAppService::watchQuality): um aviso por
     * número, classificação e dia. `sender`: é o número que envia códigos, convites e avisos.
     */
    public function whatsappQuality(string $id, string $number, string $from, string $to, bool $sender): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.whatsapp_quality', [
            'number' => $number, 'from' => $from, 'to' => $to, 'sender' => $sender,
        ], 'whatsapp_number', $id, "whatsapp-quality:{$id}:{$to}:".now()->toDateString(), once: true));
    }

    /**
     * WhatsApp por QR Code (15/12/2026): o número caiu, foi bloqueado por um tempo para contatos novos (463) ou chegou à
     * cota (475). $key: o motivo, para um aviso por motivo e dia.
     */
    public function whatsappQr(string $text, string $key): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.whatsapp_qr', [
            'text' => $text,
        ], 'whatsapp_qr', 'qr', "whatsapp-qr:{$key}:".now()->toDateString(), once: true));
    }

    /** Varredura (notifications:sweep): certificado do selo em uso a 30, 7 e 1 dia do vencimento (um aviso por marco). */
    public function sealExpiring(): int
    {
        $sent = 0;
        // Tudo dentro do safely: uma falha ao ler o certificado não derruba o resto da varredura (jobs com falha).
        NotificationCenter::safely(function () use (&$sent) {
            $cert = SealCertificate::current();
            if (! $cert?->not_after || $cert->not_after->isPast()) {
                return;
            }
            $days = (int) ceil(now()->diffInSeconds($cert->not_after) / 86400);
            $mark = collect(self::SEAL_WARN_DAYS)->sort()->first(fn (int $d) => $days <= $d);
            if ($mark === null) {
                return;
            }
            $sent = $this->center->send($this->team(), 'platform.seal_expiring', [
                'not_after' => $cert->not_after->toIso8601String(), 'days' => $days, 'subject' => $cert->subject_name,
            ], 'seal_certificate', $cert->id, "seal:{$cert->id}:{$mark}", once: true);
        });

        return $sent;
    }

    /** Troca de versão publicada ou que falhou (revertida): para quem pediu. */
    public function releaseFinished(AppRelease $release): void
    {
        NotificationCenter::safely(function () use ($release) {
            if (! in_array($release->status, ['success', 'failed'], true) || ! ($user = User::find($release->requested_by))) {
                return;
            }
            $this->center->send($user, 'platform.release_finished', ['version' => $release->version, 'status' => $release->status],
                'app_release', $release->id, "release:{$release->id}", once: true);
        });
    }

    /**
     * Prova (carimbo ou selo) que falhou de vez (ProcessesProof, sem mais tentativas): um aviso por pessoa que junta as
     * falhas enquanto não é lido ("3 provas de envelopes falharam").
     */
    public function proofFailed(EnvelopeProof $proof): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.proof_failed', [
            'kind' => $proof->kind === 'seal' ? 'selo eletrônico' : 'carimbo do tempo',
            'account' => Account::query()->whereKey($proof->account_id)->value('name'),
            'error' => $proof->last_error,
            'final' => false, // junta com o documento sem selo (documentNotSealed), que não tem volta; esta prova dá para reemitir
        ], 'envelope_proof', $proof->id, 'proofs-failed'));
    }

    /** Documento concluído sem a assinatura ICP-Brasil da operadora (CompletionService): junta com as provas que falharam. */
    public function documentNotSealed(Envelope $envelope, string $error): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.proof_failed', [
            'kind' => 'selo do documento', 'account' => $envelope->account?->name, 'error' => $error, 'final' => true,
        ], 'envelope', $envelope->id, 'proofs-failed'));
    }

    /**
     * Varredura (notifications:sweep): jobs que falharam na fila desde a última olhada (o maior id visto fica em settings).
     * Um aviso só por pessoa, atualizado com o total enquanto não é lido. Devolve quantas pessoas receberam.
     */
    public function failedJobs(): int
    {
        $sent = 0;
        NotificationCenter::safely(function () use (&$sent) {
            $seen = (int) Setting::get(self::FAILED_JOBS_SEEN, 0);
            $last = DB::table('failed_jobs')->where('id', '>', $seen)->orderByDesc('id')->first(['id', 'queue', 'payload']);
            if (! $last) {
                return;
            }
            Setting::put(self::FAILED_JOBS_SEEN, (string) $last->id);
            $sent = $this->center->send($this->team(), 'platform.jobs_failed', [
                'total' => DB::table('failed_jobs')->count(),
                'job' => class_basename((string) (json_decode((string) $last->payload, true)['displayName'] ?? 'Job')),
                'queue' => $last->queue,
            ], 'failed_jobs', null, 'jobs-failed');
        });

        return $sent;
    }

    /** Chave em settings: o maior id de failed_jobs já avisado. */
    public const FAILED_JOBS_SEEN = 'platform.failed_jobs_seen';

    /** @return Collection<int, User> equipe ativa do Superadmin (o catálogo filtra pelo módulo de cada tipo) */
    protected function team(): Collection
    {
        return User::where('is_superadmin', true)->where('status', 'active')->get();
    }
}
