<?php

namespace App\Services\Notifications;

use App\Models\Account;
use App\Models\AppRelease;
use App\Models\Coupon;
use App\Models\EnvelopeProof;
use App\Models\ModuleReview;
use App\Models\Plan;
use App\Models\SealCertificate;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Review\ReviewTarget;
use App\Services\Sms\SmsProviders;
use App\Support\Phone;
use App\Support\SignupOrigin;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avisos da plataforma no sino da equipe do Superadmin (cada tipo só para quem tem o módulo do painel): novas contas,
 * planos contratados, suspensões, atendimento pelo WhatsApp, Fale conosco, saúde das integrações (SMS, modelos do
 * WhatsApp, certificado do selo) e o fim das revisões e trocas de versão pedidas pela própria pessoa.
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
        'dependencies' => 'A auditoria de dependências encontrou um aviso ou não conseguiu concluir.',
    ];

    public function security(string $event, ?int $userId = null): int
    {
        $team = $this->team()->reject(fn (User $user) => $event === 'admin' && $user->id === $userId);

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

    /** Mensagem que o atendimento passou para a equipe: junta as da mesma conversa enquanto ninguém abre o aviso. */
    public function whatsappSupport(WhatsappReply $reply): void
    {
        NotificationCenter::safely(function () use ($reply) {
            $conversation = $reply->conversation;
            // Sem nome nem número (só o BSUID de quem usa nome de usuário), vale o rótulo da conversa.
            $who = $conversation?->name ?: $reply->user?->name ?: ($conversation ? $conversation->numberLabel() : Phone::format(Phone::fromWaId($reply->from)));
            $this->center->send($this->team(), 'platform.whatsapp_support', [
                'actor' => $who,
                'text' => $reply->text,
                'label' => WhatsappReply::INTENT_LABELS[$reply->intent] ?? 'Mensagem',
            ], 'conversation', $conversation?->id, 'whatsapp:'.($conversation?->id ?? $reply->from));
        });
    }

    /** Chat do app: pedido para falar com a equipe ou mensagem que o atendimento automático passou para ela. */
    public function supportApp(SupportConversation $conversation, ?string $text, string $label): void
    {
        $site = $conversation->isSite();
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.support_app', [
            // No site, o nome informado nesta conversa (o do contato pode ser de outra conversa do mesmo e-mail).
            'actor' => ($site ? $conversation->name : $conversation->user?->name) ?: ($conversation->name ?: 'Alguém'),
            'text' => $text,
            'label' => $label,
            // Sem o canal (avisos antigos e o app), o texto diz "no chat do app".
        ] + ($site ? ['channel' => 'site'] : []), 'conversation', $conversation->id, 'support-app:'.$conversation->id));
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
     * A classificação de qualidade de um número da plataforma caiu na Meta (WhatsAppService::watchQuality): um aviso por
     * número, classificação e dia. `sender`: é o número que envia códigos, convites e avisos; `relationship`: o das jornadas.
     */
    public function whatsappQuality(string $id, string $number, string $from, string $to, bool $sender, bool $relationship): void
    {
        NotificationCenter::safely(fn () => $this->center->send($this->team(), 'platform.whatsapp_quality', [
            'number' => $number, 'from' => $from, 'to' => $to, 'sender' => $sender, 'relationship' => $relationship,
        ], 'whatsapp_number', $id, "whatsapp-quality:{$id}:{$to}:".now()->toDateString(), once: true));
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

    /** Revisão terminada (íntegro, não íntegro ou erro): para quem pediu. Cancelada pela própria pessoa não avisa. */
    public function reviewFinished(ModuleReview $review): void
    {
        NotificationCenter::safely(function () use ($review) {
            if (! in_array($review->status, ['integro', 'nao_integro', 'error'], true) || ! ($user = User::find($review->requested_by))) {
                return;
            }
            $target = ReviewTarget::find($review->feature_key);
            $this->center->send($user, 'platform.review_finished', [
                'name' => $target?->name ?? $review->feature_key,
                'status' => $review->status,
                'status_label' => ModuleReview::STATUSES[$review->status] ?? $review->status,
                'summary' => $review->summary,
                'category' => ReviewTarget::category($review->feature_key),
            ], 'module_review', $review->id, "review:{$review->id}", once: true);
        });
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
            'account' => Account::withTrashed()->whereKey($proof->account_id)->value('name'),
            'error' => $proof->last_error,
        ], 'envelope_proof', $proof->id, 'proofs-failed'));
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
