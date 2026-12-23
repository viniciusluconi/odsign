<?php

namespace App\Services\Notifications;

use App\Jobs\SendWhatsAppQrMessage;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\WhatsappMessage;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\SigningService;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppSigning;
use App\Support\Phone;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Avisos a quem recebe o envelope (convite, lembrete, prazo acabando e documento concluído) que esperam na fila, por e-mail,
 * WhatsApp ou SMS:
 *
 * - Antes de sair, confere se o aviso ainda faz sentido: a fila pode voltar horas depois, com o envelope anulado, a pessoa já
 *   tendo assinado ou trocada na correção, e os avisos parados não chegam todos de uma vez.
 * - A trilha só diz que o convite saiu pelo WhatsApp ou por SMS depois que o canal o aceitou, com a hora em que isso
 *   aconteceu. O e-mail entra na trilha ao ir para a fila; se não sai (notSent) ou é recusado (EnvelopeAlerts::mailFailed), a
 *   trilha diz também isso.
 */
class QueuedNotices
{
    /** Avisos que pedem uma ação da pessoa: só valem enquanto ela ainda precisa agir. */
    public const ASKS = ['signing_invite', 'signing_reminder', 'signing_whatsapp'];

    /** Avisos de documento concluído (com o PDF na conversa, na assinatura pelo WhatsApp). */
    public const DONE = ['envelope_completed', 'signing_whatsapp_signed', 'signing_whatsapp_document'];

    // O que o aviso é, para a trilha e para a conferência. SCHEDULED: o lembrete automático; REMINDER: o do botão Lembrar.
    public const INVITE = 'invite';

    public const RESENT = 'resent';

    public const REMINDER = 'reminder';

    public const SCHEDULED = 'scheduled';

    public const EXPIRING = 'expiring';

    public const COMPLETED = 'completed';

    /** Na trilha, cada aviso: a ação, o que aconteceu ("... a Fulano [contato]") e o nome na linha do celular. */
    protected const TRAIL = [
        self::INVITE => ['sent', 'Convite enviado', 'Convite'],
        self::RESENT => ['resent', 'Convite reenviado', 'Convite reenviado'],
        self::REMINDER => ['reminder_sent', 'Lembrete enviado', 'Lembrete'],
        self::SCHEDULED => ['reminder_sent', 'Lembrete enviado', 'Lembrete'],
        self::EXPIRING => [null, null, 'Lembrete'],
        self::COMPLETED => ['copy_sent', null, null],
    ];

    /** Lembrete automático parado há mais que isto: o seguinte já foi, ou vai, no lugar dele. */
    protected const REMINDER_HOURS = 24;

    /** @var array<string, class-string<WhatsappMessage|SmsMessage>> */
    protected const MOBILE = ['whatsapp' => WhatsappMessage::class, 'sms' => SmsMessage::class];

    /** Situações em que a mensagem saiu. */
    protected const LEFT = ['accepted', 'sent', 'delivered', 'read'];

    public function __construct(protected AuditLogger $audit) {}

    // ---------------------------------------------------------------- antes de entrar na fila

    /**
     * Um aviso por vez na fila do celular: com um esperando, o lembrete e o reenvio não entram (o que está lá sai antes) e o
     * convite novo ou corrigido, com os dados de agora, toma o lugar do antigo. falso: não há o que pôr na fila.
     *
     * @param  class-string<WhatsappMessage|SmsMessage>  $model
     */
    public function takesTurn(string $model, Recipient $r, string $action, ?string $notice): bool
    {
        if (! in_array($action, self::ASKS, true)) {
            return true;
        }
        $waiting = $this->waiting($model, $r);
        if ($action === 'signing_reminder' || $notice === self::RESENT) {
            return ! $waiting->exists();
        }
        $waiting->update(['status' => 'canceled', 'error' => 'Um convite mais novo para a mesma pessoa saiu no lugar.']);

        return true;
    }

    /** O convite ou o lembrete de quem só recebe pelo celular ainda está na fila? */
    public function isWaiting(Recipient $r): bool
    {
        $model = self::MOBILE[$r->channel()] ?? null;

        return $model && ! $r->email && $this->waiting($model, $r)->exists();
    }

    /**
     * O que segura agora o convite ou o lembrete de quem só recebe pelo celular: "waiting" (o canal está parado, e o aviso sai da
     * fila quando ele voltar), "service" ou "quota" (não sai) ou null (sai). Os motivos são os de NotificationCatalog.
     *
     * @param  string  $action  signing_invite ou signing_reminder
     */
    public function obstacle(Envelope $e, Recipient $r, string $action): ?string
    {
        $channel = $r->channel();
        if ($r->email || $e->test_link || ! isset(self::MOBILE[$channel])) {
            return null;
        }
        if ($channel === 'whatsapp' && $r->hasAuth('whatsapp_sign') && app(WhatsAppSigning::class)->usable($e->account)) {
            return app(WhatsAppService::class)->obstacle('signing_whatsapp', $e->account);
        }
        $service = app($channel === 'sms' ? SmsService::class : WhatsAppService::class);

        return $service->obstacle($service->resolve($action) ?? $action, $e->account);
    }

    /** O último convite ou lembrete não chegou à pessoa, por nenhum canal dela. Com $since, só se a falha foi de lá para cá. */
    public function lastFailed(Recipient $r, ?CarbonInterface $since = null): bool
    {
        $model = self::MOBILE[$r->channel()] ?? null;
        $mobile = $model ? $model::where('envelope_id', $r->envelope_id)->where('recipient_id', $r->id)->whereIn('action', self::ASKS)->latest('id')->first() : null;
        // O e-mail recusado entra na trilha depois do registro do envio.
        $mail = $r->email ? AuditEvent::where('envelope_id', $r->envelope_id)->where('recipient_id', $r->id)->whereIn('action', ['sent', 'resent', 'reminder_sent', 'delivery_failed'])->latest('id')->first() : null;
        $recent = fn (?CarbonInterface $at) => ! $since || $at?->gte($since);

        return (! $model || (in_array($mobile?->status, ['failed', 'skipped'], true) && $recent($mobile->failed_at)))
            && (! $r->email || ($mail?->action === 'delivery_failed' && $recent($mail->created_at)));
    }

    /**
     * @param  class-string<WhatsappMessage|SmsMessage>  $model
     * @return Builder<WhatsappMessage|SmsMessage>
     */
    protected function waiting(string $model, Recipient $r): Builder
    {
        // Um dia é o máximo que um aviso espera pelo número (os de um envio em massa, duas semanas): registro mais velho perdeu o
        // job e não segura os seguintes.
        return $model::where('envelope_id', $r->envelope_id)->where('recipient_id', $r->id)->where('status', 'queued')->whereIn('action', self::ASKS)
            ->where(fn ($q) => $q->where('created_at', '>=', now()->subHours(25))
                ->when($model === WhatsappMessage::class, fn ($q) => $q->orWhere(fn ($b) => $b->where('bulk', true)->where('created_at', '>=', now()->subHours(SendWhatsAppQrMessage::BULK_WAIT_HOURS + 1)))));
    }

    // ---------------------------------------------------------------- antes de sair

    /** Aviso pelo celular que perdeu o sentido na fila: fica cancelado (fora da cota) e não sai. */
    public function drops(WhatsappMessage|SmsMessage $m, ?string $notice = null): bool
    {
        $why = $m instanceof SmsMessage && $m->payment_id ? $this->settled($m->payment_id) : $this->obsolete($m->action, $m->envelope_id, $m->recipient_id, (string) $m->to, $notice);
        if ($why === null) {
            return false;
        }
        $m->update(['status' => 'canceled', 'error' => "Não saiu: {$why}."]);

        return true;
    }

    /**
     * Por que o aviso não deve mais sair (null: ainda vale).
     *
     * @param  string  $to  celular ou e-mail para onde ele vai
     */
    public function obsolete(string $action, ?string $envelopeId, ?int $recipientId, string $to, ?string $notice = null): ?string
    {
        $asks = in_array($action, self::ASKS, true);
        if (! $envelopeId || ! $asks && ! in_array($action, self::DONE, true)) {
            return null;
        }
        [$e, $r] = $this->find($envelopeId, $recipientId);
        if (! $e || ! $r) {
            return $e ? 'a pessoa saiu do envelope' : 'o envelope foi excluído';
        }
        if (! $asks) {
            return $e->status === 'completed' ? null : 'o envelope não está concluído';
        }

        return match ($state = app(SigningService::class)->state($r)) {
            'sign', 'correcting' => match (true) {
                $r->status === 'created' || ! $this->sameContact($r, $to) => 'a pessoa ou o contato dela mudou na correção',
                in_array($notice, [self::SCHEDULED, self::EXPIRING], true) && Cache::has(self::reachedKey($r->id, $to)) => 'outro aviso acabou de sair para a mesma pessoa',
                default => null,
            },
            'signed', 'finalizing', 'completed' => 'a pessoa já assinou',
            'waiting' => 'ainda não é a vez da pessoa',
            default => 'o envelope foi '.['voided' => 'anulado', 'declined' => 'recusado', 'expired' => 'encerrado pelo prazo'][$state],
        };
    }

    /**
     * E-mail da fila: as mesmas regras, mais a do convite repetido (um mais novo já foi ou vai para a pessoa) e a do lembrete
     * automático velho.
     *
     * @param  array{notice: string, action: string, envelope: string, recipient: int, at: int}  $about
     */
    public function obsoleteMail(array $about, string $to): ?string
    {
        if ($why = $this->obsolete($about['action'], $about['envelope'], $about['recipient'], $to, $about['notice'])) {
            return $why;
        }
        $at = Carbon::createFromTimestamp($about['at']);

        return match (true) {
            $about['notice'] === self::SCHEDULED && $at->lt(now()->subHours(self::REMINDER_HOURS)) => 'o lembrete ficou velho na fila',
            in_array($about['action'], self::ASKS, true) && Recipient::whereKey($about['recipient'])->where('sent_at', '>', $at->copy()->addSeconds(2))->exists() => 'um convite mais novo saiu no lugar',
            default => null,
        };
    }

    /**
     * O e-mail que perdeu o sentido na fila: a trilha registrou o envio, então registra também que ele não saiu.
     *
     * @param  array{notice: string, action: string, envelope: string, recipient: int}  $about
     */
    public function notSent(array $about, string $to, string $why): void
    {
        [$e, $r] = $this->find($about['envelope'], $about['recipient']);
        if ($e && $r && self::TRAIL[$about['notice']][0]) {
            $this->audit->system($e, 'not_sent', self::mailName($about['action'])." a {$r->name} [{$to}] não saiu: {$why}", $r);
        }
    }

    /** O aviso por e-mail, para a trilha dizer que ele não saiu ou não chegou. */
    public static function mailName(string $action): string
    {
        return (['signing_invite' => 'Convite', 'signing_reminder' => 'Lembrete'][$action] ?? 'Aviso de documento concluído').' por e-mail';
    }

    /** Em correção, o convite que ainda não saiu espera: enviada, sai o novo no lugar; desistindo dela, sai este mesmo. */
    public function waitsForCorrection(WhatsappMessage $m): bool
    {
        return in_array($m->action, self::ASKS, true) && $m->envelope_id && Envelope::withoutGlobalScopes()->whereKey($m->envelope_id)->where('status', 'correct')->exists();
    }

    // ---------------------------------------------------------------- depois de sair

    /**
     * O WhatsApp ou o provedor de SMS aceitou o aviso (uma vez por mensagem): registra na trilha, com a hora de agora.
     *
     * @param  bool  $confirmed  quem chama não é a fila: o provedor confirmou depois a mensagem que tinha ficado sem resposta
     */
    public function left(WhatsappMessage|SmsMessage $m, ?string $notice = null, bool $confirmed = false): void
    {
        // Da fila sem um dos tipos daqui, o aviso é da versão anterior, que registrava o envio ao pôr na fila. O pedido com o PDF
        // leva o nome ("Convite"): dele só faltava o registro do WhatsApp.
        $old = ! $confirmed && ! isset(self::TRAIL[(string) $notice]);
        $named = $old && $notice !== null;
        $notice = isset(self::TRAIL[(string) $notice]) ? $notice : match (true) {
            in_array($m->action, self::DONE, true) => self::COMPLETED,
            in_array($m->action, self::ASKS, true) => $m->action === 'signing_reminder' ? self::REMINDER : self::INVITE,
            default => null,
        };
        if (! $notice || ! $m->envelope_id || ! in_array($m->status, self::LEFT, true) || ! Cache::add("notice.left:{$m->getTable()}:{$m->id}", 1, now()->addDays(2))) {
            return;
        }
        [$e, $r] = $this->find($m->envelope_id, $m->recipient_id);
        if (! $e || ! $r) {
            return;
        }
        $this->reached($r->id, (string) $m->to);
        if ($old && AuditEvent::where('envelope_id', $e->id)->where('recipient_id', $r->id)->whereIn('action', ['whatsapp_sent', 'sms_sent', 'copy_sent'])->where('created_at', '>=', $m->created_at)->exists()) {
            return;
        }
        // Quem também tem e-mail já teve o aviso registrado com ele.
        if (! $r->email && ! $named) {
            $this->log($e, $r, $notice, system: true);
        }
        $this->logMobile($e, $r, $m, self::TRAIL[$notice][2]);
    }

    /** Um aviso acabou de sair para este contato: o automático que vier logo atrás, da mesma fila parada, não sai. */
    public function reached(int $recipientId, string $to): void
    {
        Cache::put(self::reachedKey($recipientId, $to), 1, now()->addHour());
    }

    protected static function reachedKey(int $recipientId, string $to): string
    {
        return "notice.reached:{$recipientId}:".(str_contains($to, '@') ? 'email' : 'mobile');
    }

    /** O aviso à pessoa na trilha ("Convite enviado a Fulano [contato]"): por e-mail, para quem tem, ou pelo celular. */
    public function log(Envelope $e, Recipient $r, string $notice, bool $system = false): void
    {
        [$action, $what] = self::TRAIL[$notice];
        if ($action) {
            $text = $what ? "{$what} a {$r->name} [{$r->contactLabel()}]" : "{$r->name} recebeu o documento concluído por ".($r->email ? 'e-mail' : $r->channelLabel());
            $terms = $notice === self::INVITE ? $r->invitationTerms() : [];
            $system ? $this->audit->system($e, $action, $text, $r, $terms) : $this->audit->log($e, $action, $text, $r, $terms);
        }
    }

    /** Por onde o aviso foi, no celular; na assinatura pelo WhatsApp, com o documento que seguiu junto. */
    protected function logMobile(Envelope $e, Recipient $r, WhatsappMessage|SmsMessage $m, ?string $label): void
    {
        $to = "{$r->name} [".Phone::mask($r->phone).']';
        if ($m->action === 'signing_whatsapp') {
            $sha = $m->signing?->pdf_sha256;
            $this->audit->system($e, 'whatsapp_signing_sent', "{$label} enviado pelo WhatsApp a {$to}, com o documento em PDF (SHA-256 {$sha})", $r, ['pdf_sha256' => $sha], $sha);
        } elseif ($m->action === 'signing_whatsapp_signed' || $m->action === 'signing_whatsapp_document') {
            $this->audit->system($e, 'whatsapp_sent', "Documento assinado enviado por WhatsApp a {$to}".($m->action === 'signing_whatsapp_document' ? ', na conversa aberta pela assinatura' : ''), $r);
        } elseif ($label) {
            [$action, $channel] = $m instanceof SmsMessage ? ['sms_sent', 'SMS'] : ['whatsapp_sent', 'WhatsApp'];
            $this->audit->system($e, $action, "{$label} enviado por {$channel} a {$to}", $r);
        }
    }

    // ---------------------------------------------------------------- apoio

    /** @return array{0: Envelope|null, 1: Recipient|null} o envelope e o destinatário como estão agora */
    protected function find(string $envelopeId, ?int $recipientId): array
    {
        $e = Envelope::withoutGlobalScopes()->with(['recipients', 'sender'])->find($envelopeId);

        return [$e, $e?->recipients->firstWhere('id', $recipientId)?->setRelation('envelope', $e)];
    }

    protected function sameContact(Recipient $r, string $to): bool
    {
        return str_contains($to, '@') ? Notifier::sameEmail($r->email, $to) : $r->channel() !== 'email' && $r->phone === $to;
    }

    /** Lembrete de cobrança por SMS: a fatura paga ou cancelada enquanto a fila estava parada não é mais cobrada. */
    protected function settled(int $paymentId): ?string
    {
        return Payment::whereKey($paymentId)->whereIn('status', ['pending', 'overdue'])->exists() ? null : 'a cobrança não está mais em aberto';
    }
}
