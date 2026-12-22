<?php

namespace App\Services\Notifications;

use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Notifier;
use App\Support\Dates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Avisos do ciclo do envelope no sino. Para o remetente: abriu, assinou (enquanto falta alguém), concluiu, recusou,
 * prazo acabando, expirou, anulado por outra pessoa e convite pelo celular que não chegou. Para o usuário da conta
 * que é destinatário: documento para você assinar, que sai das não lidas quando a parte dele termina ou quando o
 * envelope encerra. Ações da própria pessoa não geram aviso para ela.
 */
class EnvelopeAlerts
{
    /** Ações do celular que levam o link de assinatura (as que o remetente pode corrigir e reenviar). */
    public const DELIVERY_ACTIONS = ['signing_invite', 'signing_reminder'];

    /** Falhas recentes que a varredura confere (notifications:sweep); cada mensagem gera um aviso só. */
    public const DELIVERY_WINDOW_HOURS = 48;

    public function __construct(protected NotificationCenter $center) {}

    /** Envio em massa terminou: sino de quem iniciou, com quantos saíram e quantos ficaram de fora. */
    public function batchDone(EnvelopeBatch $batch): void
    {
        NotificationCenter::safely(function () use ($batch) {
            $user = $batch->user;
            if ($user) {
                $this->center->send($user, 'envelope.batch_done', ['name' => $batch->name, 'total' => $batch->total, 'sent' => $batch->sent, 'failed' => $batch->failed], 'envelope_batch', $batch->id, "batch:{$batch->id}", once: true);
            }
        });
    }

    public function viewed(Envelope $e, Recipient $r): void
    {
        NotificationCenter::safely(function () use ($e, $r) {
            if ($sender = $this->senderOtherThan($e, $r->email)) {
                $this->center->send($sender, 'envelope.viewed', $this->base($e) + ['actor' => $this->name($r)], 'envelope', $e->id, "viewed:{$e->id}");
            }
        });
    }

    /** A parte do destinatário terminou. Com o envelope concluído, o aviso de conclusão basta. */
    public function signed(Envelope $e, Recipient $r): void
    {
        NotificationCenter::safely(function () use ($e, $r) {
            $fresh = $e->fresh(['recipients', 'sender']);
            // A mesma pessoa em outra parte já convidada (parte e testemunha, por exemplo): o "para você assinar"
            // continua não lido, porque ainda falta a vez dela.
            $stillDue = $fresh?->recipients->contains(fn (Recipient $x) => $x->id !== $r->id && $x->needsAction() && ! $x->isDone()
                && in_array($x->status, ['sent', 'delivered'], true) && Notifier::sameEmail($x->email, $r->email));
            if (! $stillDue) {
                $this->resolveFor($e, $r->email);
            }
            // Concluído, ou todos já concluíram e o documento final está sendo gerado logo depois da resposta: o aviso é
            // o "concluído", não o "assinou".
            if (! $fresh || $fresh->status === 'completed' || $fresh->recipients->every(fn (Recipient $x) => ! $x->needsAction() || $x->isDone())) {
                return;
            }
            if ($sender = $this->senderOtherThan($fresh, $r->email)) {
                $this->center->send($sender, 'envelope.signed', $this->base($fresh) + [
                    'actor' => $this->name($r),
                    'viewer' => $r->type === 'viewer',
                    'pending' => $this->pending($fresh, $sender),
                ], 'envelope', $e->id, "signed:{$e->id}");
            }
        });
    }

    public function completed(Envelope $e): void
    {
        NotificationCenter::safely(function () use ($e) {
            $this->center->resolve('envelope.action_required', 'envelope', $e->id);
            if ($sender = $this->sender($e)) {
                $this->center->send($sender, 'envelope.completed', $this->base($e), 'envelope', $e->id, "completed:{$e->id}", once: true);
            }
        });
    }

    public function declined(Envelope $e, Recipient $r): void
    {
        NotificationCenter::safely(function () use ($e, $r) {
            $this->center->resolve('envelope.action_required', 'envelope', $e->id);
            if ($sender = $this->senderOtherThan($e, $r->email)) {
                $this->center->send($sender, 'envelope.declined', $this->base($e) + ['actor' => $this->name($r), 'reason' => $r->decline_reason], 'envelope', $e->id, "declined:{$e->id}", once: true);
            }
        });
    }

    /** Junto com o aviso "expira em breve" aos destinatários (um por prazo). */
    public function expiring(Envelope $e): void
    {
        NotificationCenter::safely(function () use ($e) {
            if (! $e->expires_at || ! ($sender = $this->sender($e))) {
                return;
            }
            $date = Dates::local($e->expires_at)->toDateString();
            $this->center->send($sender, 'envelope.expiring', $this->base($e) + ['expires_at' => $date, 'pending' => $this->pending($e, $sender)], 'envelope', $e->id, "expiring:{$e->id}:{$date}", once: true);
        });
    }

    public function expired(Envelope $e): void
    {
        NotificationCenter::safely(function () use ($e) {
            $this->center->resolve('envelope.action_required', 'envelope', $e->id);
            if ($sender = $this->sender($e)) {
                $this->center->send($sender, 'envelope.expired', $this->base($e) + ['pending' => $this->pending($e, $sender)], 'envelope', $e->id, "expired:{$e->id}", once: true);
            }
        });
    }

    /** Anulado: o "para você assinar" encerra; o remetente só recebe aviso quando quem anulou foi outra pessoa. */
    public function voided(Envelope $e, ?User $by): void
    {
        NotificationCenter::safely(function () use ($e, $by) {
            $this->center->resolve('envelope.action_required', 'envelope', $e->id);
            $sender = $this->sender($e);
            if ($sender && $by && $by->id !== $sender->id) {
                $this->center->send($sender, 'envelope.voided', $this->base($e) + ['actor' => $by->name, 'reason' => $e->void_reason], 'envelope', $e->id, "voided:{$e->id}", once: true);
            }
        });
    }

    /**
     * O convite saiu para um destinatário que é usuário ativo da conta (mesmo e-mail): aviso no sino dele. Quem está
     * agindo agora não recebe, nem o remetente na primeira vez da ordem (é ele quem está enviando, pela tela ou pela
     * API); quando a vez dele chega depois de outra pessoa, recebe. Correções juntam ao aviso aberto.
     */
    public function actionRequired(Envelope $e, Recipient $r, bool $corrected = false): void
    {
        NotificationCenter::safely(function () use ($e, $r, $corrected) {
            if ($e->is_template || ! $r->needsAction() || ! $r->email) {
                return;
            }
            $first = $e->recipients->filter(fn (Recipient $x) => $x->needsAction())->min('routing_order');
            $users = $this->accountUsers($e, $r->email)
                ->reject(fn (User $u) => auth()->id() === $u->id || ($u->id === $e->sender_id && $r->routing_order <= $first));
            foreach ($users as $u) {
                $this->center->send($u, 'envelope.action_required', $this->base($e) + [
                    'actor' => $e->sender?->name,
                    'self' => $u->id === $e->sender_id,
                    'viewer' => $r->type === 'viewer',
                    'corrected' => $corrected,
                    'message' => $e->message,
                    'expires_at' => $e->expires_at ? Dates::local($e->expires_at)->toDateString() : null,
                ], 'envelope', $e->id, "action:{$e->id}");
            }
        });
    }

    /**
     * Varredura (notifications:sweep): convites e lembretes pelo WhatsApp ou SMS que falharam ou não saíram por falta
     * de cota nas últimas 48 h. Um aviso por mensagem ao remetente, só com o envelope ainda em curso; mensagem sem cota
     * também avisa os administradores (uma vez por mês e canal).
     */
    public function deliveryFailures(): int
    {
        $since = now()->subHours(self::DELIVERY_WINDOW_HOURS);
        $count = 0;
        foreach (['whatsapp' => WhatsappMessage::class, 'sms' => SmsMessage::class] as $channel => $model) {
            $model::query()->whereIn('action', self::DELIVERY_ACTIONS)->whereNotNull('recipient_id')->whereNotNull('envelope_id')
                ->where(fn ($q) => $q->where(fn ($f) => $f->where('status', 'failed')->where('failed_at', '>=', $since))
                    ->orWhere(fn ($s) => $s->where('status', 'skipped')->where('created_at', '>=', $since)))
                ->chunkById(200, function (Collection $messages) use ($channel, &$count) {
                    // Uma mensagem com problema não impede as outras nem o resto da varredura (selo e jobs com falha).
                    foreach ($messages as $m) {
                        NotificationCenter::safely(function () use ($channel, $m, &$count) {
                            $count += $this->deliveryFailed($channel, $m);
                        });
                    }
                });
        }

        return $count;
    }

    protected function deliveryFailed(string $channel, WhatsappMessage|SmsMessage $m): int
    {
        $e = Envelope::with(['sender', 'account'])->find($m->envelope_id);
        $r = $e ? Recipient::where('envelope_id', $e->id)->find($m->recipient_id) : null;
        if (! $e || ! $r || ! $e->isInProgress()) {
            return 0;
        }
        $quota = $m->status === 'skipped';
        if ($quota && $e->account) {
            app(AccountAlerts::class)->channelQuota($e->account, $channel);
        }
        $sender = $this->sender($e);

        return $sender ? $this->center->send($sender, 'envelope.delivery_failed', $this->base($e) + [
            'actor' => $this->name($r),
            'channel' => $channel,
            'action' => $m->action,
            'quota' => $quota,
            'reason' => $quota ? null : $this->reason($m),
        ], 'envelope', $e->id, "delivery:{$channel}:{$m->id}", once: true) : 0;
    }

    /** Motivo da falha em português (o erro bruto da Meta ou do provedor, quando não há tradução). */
    protected function reason(Model $m): ?string
    {
        $code = (string) ($m->error_code ?? '');

        return match ($code) {
            '131026' => 'o número não tem WhatsApp ou não pode receber a mensagem',
            '131049', '131050' => 'o WhatsApp não entregou a mensagem a este número agora',
            '131047' => 'a conversa com o número expirou',
            default => $m->error ?: null,
        };
    }

    /** "documento para você assinar" fora das não lidas para quem tem este e-mail na conta. */
    protected function resolveFor(Envelope $e, ?string $email): void
    {
        $ids = $email ? $this->accountUsers($e, $email, onlyActive: false)->pluck('id')->all() : [];
        if ($ids) {
            $this->center->resolve('envelope.action_required', 'envelope', $e->id, $ids);
        }
    }

    /** @return Collection<int, User> */
    protected function accountUsers(Envelope $e, string $email, bool $onlyActive = true): Collection
    {
        return User::where('account_id', $e->account_id)
            ->when($onlyActive, fn ($q) => $q->where('status', 'active'))
            ->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->get();
    }

    /** Remetente que recebe os avisos (ativo e ainda na conta do envelope; nos links de teste, ninguém). */
    protected function sender(Envelope $e): ?User
    {
        $u = $e->sender;

        return ! $e->test_link && $u && $u->status === 'active' && (int) $u->account_id === (int) $e->account_id ? $u : null;
    }

    /** Remetente, menos quando foi ele mesmo quem agiu (o remetente que também assina). */
    protected function senderOtherThan(Envelope $e, ?string $email): ?User
    {
        $u = $this->sender($e);

        return $u && ! Notifier::sameEmail($u->email, $email) ? $u : null;
    }

    /** @return array<string, mixed> */
    protected function base(Envelope $e): array
    {
        return ['envelope' => (string) $e->subject];
    }

    /** @return list<string> quem ainda precisa assinar ou visualizar ($you, o remetente, aparece como "você") */
    protected function pending(Envelope $e, ?User $you = null): array
    {
        return $e->recipients->filter(fn (Recipient $x) => $x->needsAction() && ! $x->isDone())
            ->map(fn (Recipient $x) => $you && Notifier::sameEmail($x->email, $you->email) ? NotificationCatalog::YOU : $this->name($x))
            ->filter()->unique()->values()->all();
    }

    protected function name(Recipient $r): string
    {
        return trim((string) $r->name) ?: (string) ($r->email ?: 'Destinatário');
    }
}
