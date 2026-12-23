<?php

namespace App\Services\Notifications;

use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappMessage;
use App\Services\AuditLogger;
use App\Services\Mail\MailFailure;
use App\Services\Notifier;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\Qr\QrSender;
use App\Support\Dates;
use Illuminate\Support\Collection;

/**
 * Avisos do ciclo do envelope no sino. Para o remetente: abriu, assinou (enquanto falta alguém), concluiu, recusou,
 * prazo acabando, expirou, correção parada, anulado por outra pessoa e convite que não chegou, por qualquer canal. Para o usuário da conta
 * que é destinatário: documento para você assinar, que sai das não lidas quando a parte dele termina ou quando o
 * envelope encerra. Ações da própria pessoa não geram aviso para ela.
 */
class EnvelopeAlerts
{
    /** Falhas recentes que a varredura confere (notifications:sweep); cada mensagem gera um aviso só. */
    public const DELIVERY_WINDOW_HOURS = 48;

    /** Minutos na fila do celular até o remetente saber que o convite ainda não saiu. */
    public const WAITING_MINUTES = 30;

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
                $this->center->send($sender, 'envelope.completed', $this->base($e) + ($e->hasSigners() ? [] : ['unsigned' => true]), 'envelope', $e->id, "completed:{$e->id}", once: true);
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
                    'asked' => $r->askedTo(),
                    'corrected' => $corrected,
                    'message' => $e->message,
                    'expires_at' => $e->expires_at ? Dates::local($e->expires_at)->toDateString() : null,
                ], 'envelope', $e->id, "action:{$e->id}");
            }
        });
    }

    /** Dias em correção até quem enviou ser lembrado dela. */
    public const CORRECTION_DAYS = 2;

    /** Avisos de correção parada por pessoa e por dia: na primeira vez, meses de correções esquecidas não chegam todos juntos. */
    protected const CORRECTIONS_PER_DAY = 5;

    /**
     * Varredura (envelopes:process-schedules): em correção ninguém assina, e o envelope não expira nem lembra ninguém. Um aviso por
     * correção, os das mais recentes antes. As mais velhas que o próprio sino ficam de fora: apagado, o aviso sairia de novo.
     */
    public function forgottenCorrections(): int
    {
        $count = 0;
        $old = Envelope::withoutGlobalScopes()->where('is_template', false)->where('status', 'correct')
            ->whereBetween('status_changed_at', [now()->subDays(NotificationCenter::RETENTION_DAYS), now()->subDays(self::CORRECTION_DAYS)])
            ->with('sender')->orderByDesc('status_changed_at')->orderBy('id');
        foreach ($old->lazy(200) as $e) {
            NotificationCenter::safely(function () use ($e, &$count) {
                $type = 'envelope.correction_waiting';
                $sender = $this->sender($e);
                $key = "correction:{$e->id}:".$e->status_changed_at->getTimestamp();
                $sent = fn () => UserNotification::where('user_id', $sender->id)->where('type', $type);
                if ($sender && ! $sent()->where('group_key', $key)->exists() && $sent()->where('created_at', '>=', now()->subDay())->count() < self::CORRECTIONS_PER_DAY) {
                    $count += $this->center->send($sender, $type, $this->base($e) + ['since' => Dates::local($e->status_changed_at)->toDateString()], 'envelope', $e->id, $key, once: true);
                }
            });
        }

        return $count;
    }

    /** @var array<string, class-string<WhatsappMessage|SmsMessage>> */
    protected const MOBILE = ['whatsapp' => WhatsappMessage::class, 'sms' => SmsMessage::class];

    /**
     * Varredura (notifications:sweep): convite, lembrete ou documento concluído pelo WhatsApp ou SMS que falhou, não saiu por
     * falta de cota ou ficou sem confirmação nas últimas 48 h. Um aviso por mensagem ao remetente, só enquanto a pessoa ainda
     * precisa do que ela levava; mensagem sem cota também avisa os administradores (uma vez por mês e canal).
     */
    public function deliveryFailures(): int
    {
        $since = now()->subHours(self::DELIVERY_WINDOW_HOURS);
        $count = 0;
        foreach (self::MOBILE as $channel => $model) {
            $model::query()->whereIn('action', [...QueuedNotices::ASKS, ...QueuedNotices::DONE])->whereNotNull('recipient_id')->whereNotNull('envelope_id')
                ->where(fn ($q) => $q->where(fn ($f) => $f->where('status', 'failed')->where('failed_at', '>=', $since))
                    ->orWhere(fn ($s) => $s->where('status', 'skipped')->where('created_at', '>=', $since))
                    ->orWhere(fn ($u) => $u->where('status', 'uncertain')->whereBetween('created_at', [$since, now()->subMinutes(self::WAITING_MINUTES)])))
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
        [$e, $r] = $this->missed($m->action, $m->envelope_id, $m->recipient_id);
        if (! $e) {
            return 0;
        }
        // Outra mensagem com o mesmo fim já tomou o lugar desta (o convite com o link depois do pedido com o PDF, um
        // reenvio): se ela também não chegar, o aviso é o dela.
        $same = in_array($m->action, QueuedNotices::ASKS, true) ? QueuedNotices::ASKS : QueuedNotices::DONE;
        if ($m::where('envelope_id', $e->id)->where('recipient_id', $r->id)->whereIn('action', $same)->where('id', '>', $m->id)->where('status', '!=', 'canceled')->exists()) {
            return 0;
        }
        // O convite trocou de canal na correção e já foi pelo novo: se por lá também não chegar, o aviso é o de lá.
        $now = $r->channel();
        if ($same === QueuedNotices::ASKS && $now !== $channel && ($now === 'email' || self::MOBILE[$now]::where('envelope_id', $e->id)->where('recipient_id', $r->id)->whereIn('action', $same)
            ->where('created_at', '>', $m->created_at)->where('status', '!=', 'canceled')->exists())) {
            return 0;
        }
        $problem = $this->problem($m);
        if ($problem === 'quota' && $e->account) {
            app(AccountAlerts::class)->channelQuota($e->account, $channel);
        }

        return $this->undelivered($e, $r, $channel, $m->action, $problem, "delivery:{$channel}:{$m->id}");
    }

    /**
     * Varredura: convites e lembretes parados na fila do celular (número do WhatsApp fora do ar ou bloqueado, fila parada). Um
     * aviso por envelope, ou por envio em massa, com quem ainda não recebeu; a mensagem sai sozinha quando o canal voltar.
     */
    public function stillWaiting(): int
    {
        $count = 0;
        foreach (self::MOBILE as $channel => $model) {
            $waiting = $model::query()->where('status', 'queued')->whereIn('action', QueuedNotices::ASKS)->whereNotNull('recipient_id')->whereNotNull('envelope_id')
                ->whereBetween('created_at', [now()->subHours(self::DELIVERY_WINDOW_HOURS), now()->subMinutes(self::WAITING_MINUTES)])
                ->when($channel === 'whatsapp' && ! $this->numberStopped(), fn ($q) => $q->where('provider', '!=', 'qr'))
                ->orderBy('id')->get(['id', 'action', 'envelope_id', 'recipient_id', 'created_at', ...($channel === 'whatsapp' ? ['bulk'] : [])]);
            $batches = Envelope::withoutGlobalScopes()->whereIn('id', $waiting->pluck('envelope_id')->unique())->whereNotNull('batch_id')->pluck('batch_id', 'id');
            foreach ($waiting->groupBy(fn ($m) => isset($batches[$m->envelope_id]) ? 'batch:'.$batches[$m->envelope_id] : $m->envelope_id) as $key => $messages) {
                NotificationCenter::safely(function () use ($channel, $key, $messages, $batches, &$count) {
                    $first = $messages->first();
                    $batch = isset($batches[$first->envelope_id]) ? EnvelopeBatch::withoutGlobalScopes()->find($batches[$first->envelope_id]) : null;
                    // Quem também tem e-mail já recebeu por ele. No envio em massa, o nome do lote basta: acha um convite que ainda importa.
                    $missed = $messages->lazy()->map(fn ($m) => $this->missed($m->action, $m->envelope_id, $m->recipient_id))->filter(fn ($x) => $x[1] && ! $x[1]->email)->take($batch ? 1 : 20)->values()->collect();
                    $sender = $missed->isEmpty() ? null : $this->sender($missed[0][0]);
                    $count += $sender ? $this->center->send($sender, 'envelope.delivery_failed', $this->base($missed[0][0]) + [
                        'actors' => $missed->map(fn ($x) => $this->name($x[1]))->reverse()->values()->all(),
                        'channel' => $channel,
                        'action' => $first->action,
                        'problem' => 'waiting',
                        'batch' => $batch?->name,
                        'bulk' => (bool) $first->bulk,
                    ], $batch ? 'envelope_batch' : 'envelope', $batch->id ?? $first->envelope_id, "waiting:{$key}:".$first->created_at->toDateString(), once: true) : 0;
                });
            }
        }

        return $count;
    }

    /** O número do QR Code está fora do ar ou bloqueado e nada saiu por ele nesse tempo (a fila andando no ritmo dele não conta). */
    protected function numberStopped(): bool
    {
        $qr = app(QrConnection::class);

        return (! $qr->connected() || $qr->pausedUntil())
            && ! WhatsappMessage::where('provider', 'qr')->where('status', '!=', 'uncertain')->where('sent_at', '>=', now()->subMinutes(self::WAITING_MINUTES))->exists();
    }

    /**
     * E-mail de um envelope que o provedor não aceitou, no fim das tentativas (EnvelopeNotification::failed). A trilha registrou
     * o envio ao pôr na fila: registra também que ele não chegou.
     *
     * @param  array{id: string, action: string, envelope: string, recipient: int}  $about
     * @param  string  $to  endereço para onde ele ia
     */
    public function mailFailed(array $about, string $to, \Throwable $ex): void
    {
        NotificationCenter::safely(function () use ($about, $to, $ex) {
            $e = Envelope::withoutGlobalScopes()->find($about['envelope']);
            $r = $e?->recipients()->find($about['recipient']);
            if (! $e || ! $r) {
                return;
            }
            $problem = MailFailure::kind($ex);
            $why = [MailFailure::ADDRESS => 'o endereço foi recusado', MailFailure::UNCONFIRMED => 'sem confirmação do envio'][$problem] ?? 'o envio falhou';
            app(AuditLogger::class)->system($e, 'delivery_failed', QueuedNotices::mailName($about['action'])." não entregue a {$r->name} [{$to}]: {$why}", $r);
            if ($this->missed($about['action'], $e->id, $r->id)[0]) {
                $this->undelivered($e, $r, 'email', $about['action'], $problem, "delivery:email:{$about['id']}");
            }
        });
    }

    /**
     * O envelope e a pessoa de um aviso que não chegou, enquanto ela ainda precisa dele; senão, nulos. Em correção, o convite sai
     * de novo ao enviar as correções.
     *
     * @return array{0: Envelope|null, 1: Recipient|null}
     */
    protected function missed(string $action, ?string $envelopeId, ?int $recipientId): array
    {
        $e = Envelope::withoutGlobalScopes()->with(['sender', 'account', 'recipients'])->find($envelopeId);
        $r = $e?->recipients->firstWhere('id', $recipientId);
        $needed = $r && (in_array($action, QueuedNotices::ASKS, true) ? in_array($e->status, Envelope::SIGNABLE, true) && ! $r->isDone() : $e->status === 'completed');

        return $needed ? [$e, $r] : [null, null];
    }

    protected function undelivered(Envelope $e, Recipient $r, string $channel, string $action, string $problem, string $group): int
    {
        $sender = $this->sender($e);

        return $sender ? $this->center->send($sender, 'envelope.delivery_failed', $this->base($e) + [
            'actor' => $this->name($r), 'channel' => $channel, 'action' => $action, 'problem' => $problem,
        ], 'envelope', $e->id, $group, once: true) : 0;
    }

    /**
     * O que houve, do ponto de vista de quem enviou (os textos ficam em NotificationCatalog). O erro técnico, com o nome do
     * provedor e o código, fica só em Superadmin › Envios com falha.
     */
    protected function problem(WhatsappMessage|SmsMessage $m): string
    {
        $code = (string) ($m instanceof SmsMessage ? $m->provider_status : $m->error_code);

        return match (true) {
            $m->status === 'skipped' => 'quota',
            $m->status === 'uncertain' => 'unconfirmed',
            in_array($code, ['131026', QrSender::NO_WHATSAPP, 'invalid_number', 'Invalid', 'Blocked'], true) => 'number',
            $code === 'optout' => 'opt_out',
            in_array($code, ['131049', '131050', 'Undelivered', 'Expired', 'Rejected'], true) => 'undelivered',
            default => 'service',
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

    /** Quem recebe os avisos do envelope (Envelope::watcher). */
    protected function sender(Envelope $e): ?User
    {
        return $e->watcher();
    }

    /** O mesmo, menos quando foi a própria pessoa quem agiu (o remetente que também assina). */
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
