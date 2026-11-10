<?php

namespace App\Services;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Services\Storage\StorageError;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envia as notificações por e-mail do ciclo de vida do envelope (e, para quem tem celular, o mesmo aviso pelo
 * WhatsApp da plataforma: convite, lembrete, expiração e conclusão). Falhas de envio não interrompem o fluxo.
 */
class Notifier
{
    public const DO_NOT_FORWARD = 'Não encaminhe este e-mail: o link é pessoal e dá acesso ao documento.';

    /**
     * URL absoluta para e-mails, sempre a partir do APP_URL: nunca do Host/X-Forwarded-Host da requisição
     * (um cabeçalho forjado não pode desviar links com token para outro domínio).
     */
    public static function url(string $name, mixed $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $parameters, false);
    }

    /** Mesmo endereço, ignorando maiúsculas e espaços (evita mandar o mesmo aviso duas vezes para a mesma pessoa). */
    public static function sameEmail(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }

    protected function send(?string $to, EnvelopeNotification $mail): void
    {
        if (! $to) {
            return;
        }
        try {
            Mail::to($to)->queue($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar e-mail', ['to' => $to, 'subject' => $mail->mailSubject, 'error' => self::safeError($e)]);
        }
    }

    /** Mensagem de erro do envio sem as credenciais do SMTP/SES. */
    public static function safeError(\Throwable $e): string
    {
        return StorageError::sanitize($e->getMessage(), [
            config('mail.mailers.smtp.password'),
            config('mail.mailers.smtp.username'),
            config('services.ses.key'),
            config('services.ses.secret'),
        ]);
    }

    public function invitation(Envelope $e, Recipient $r, string $token, bool $reminder = false, bool $corrected = false, bool $resent = false): void
    {
        $sender = $e->sender;
        $verb = $r->type === 'viewer' ? 'visualizar' : 'assinar';
        $lines = ["{$sender->name} enviou um documento para você {$verb}."];
        if ($e->message) {
            $lines[] = $e->message;
        }
        if ($r->private_message) {
            $lines[] = 'Mensagem para você: '.$r->private_message;
        }
        if ($e->expires_at) {
            $lines[] = 'Disponível até '.Dates::date($e->expires_at).'.';
        }
        $prefix = $reminder ? 'Lembrete: ' : ($corrected ? 'Corrigido: ' : '');
        $this->send($r->email, new EnvelopeNotification(
            $prefix.$e->subject,
            $reminder ? 'Lembrete: documento aguardando você' : 'Você tem um documento para '.$verb,
            $lines,
            'Revisar documento',
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
            $sender->email,
        ));
        $this->whatsapp($reminder ? 'signing_reminder' : ($resent ? 'signing_resend' : 'signing_invite'), $e, $r, $token);
    }

    /**
     * Mesmo aviso pelo WhatsApp da plataforma, quando o destinatário tem celular e a ação está configurada.
     *
     * @param  array<string, string|null>  $extra
     */
    protected function whatsapp(string $action, Envelope $e, Recipient $r, ?string $token, array $extra = []): void
    {
        if (! $r->phone) {
            return;
        }
        try {
            app(WhatsAppService::class)->notifyRecipient($action, $e, $r, $token, $extra);
        } catch (\Throwable $ex) {
            Log::warning('Falha ao preparar aviso pelo WhatsApp', ['action' => $action, 'recipient' => $r->id, 'error' => $ex->getMessage()]);
        }
    }

    /**
     * Aviso ao remetente pelo WhatsApp (celular confirmado do remetente), quando a ação está configurada.
     *
     * @param  array<string, string|null>  $extra
     */
    protected function whatsappSender(string $action, Envelope $e, array $extra = []): void
    {
        try {
            app(WhatsAppService::class)->notifySender($action, $e, $extra);
        } catch (\Throwable $ex) {
            Log::warning('Falha ao preparar aviso pelo WhatsApp', ['action' => $action, 'envelope' => $e->id, 'error' => $ex->getMessage()]);
        }
    }

    /** Participante concluiu a etapa (envelope ainda em curso): só WhatsApp ao remetente, como antes não havia e-mail. */
    public function recipientSigned(Envelope $e, Recipient $r): void
    {
        if (! self::sameEmail($r->email, $e->sender?->email)) {
            $this->whatsappSender('sender_recipient_signed', $e, ['participante' => $r->name]);
        }
    }

    /** Envelope expirado: só WhatsApp (aos participantes pendentes já notificados e ao remetente); não havia e-mail. */
    public function expired(Envelope $e): void
    {
        $notified = [];
        foreach ($e->recipients as $r) {
            if (! in_array($r->status, ['sent', 'delivered'], true) || ! $r->phone || in_array($r->phone, $notified, true)) {
                continue;
            }
            $notified[] = $r->phone;
            $this->whatsapp('envelope_expired', $e, $r, null);
        }
        $this->whatsappSender('sender_expired', $e);
    }

    public function completed(Envelope $e, ?Recipient $r, ?string $url, ?string $token = null): void
    {
        $to = $r ? $r->email : $e->sender->email;
        $this->send($to, new EnvelopeNotification(
            'Concluído: '.$e->subject,
            'Todos assinaram',
            ['O documento "'.$e->subject.'" foi concluído por todos os participantes.', 'Baixe o documento assinado e o certificado de conclusão pelo link abaixo.'],
            'Ver documento',
            $url,
            $r ? self::DO_NOT_FORWARD : null,
        ));
        $r ? $this->whatsapp('envelope_completed', $e, $r, $token) : $this->whatsappSender('sender_completed', $e);
    }

    public function carbonCopy(Envelope $e, Recipient $r, string $url, ?string $token = null): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Cópia: '.$e->subject,
            'Você recebeu uma cópia',
            ["{$e->sender->name} incluiu você como destinatário de cópia do documento concluído."],
            'Ver documento',
            $url,
            self::DO_NOT_FORWARD,
        ));
        $this->whatsapp('envelope_copy', $e, $r, $token);
    }

    /** Sem $to: aviso ao remetente (com o e-mail de quem recusou e link do envelope). Com $to: aviso aos demais destinatários. */
    public function declined(Envelope $e, Recipient $by, ?Recipient $to = null): void
    {
        // O e-mail de quem recusou só vai para o remetente: os demais destinatários não precisam dele.
        $who = $to ? $by->name : "{$by->name} ({$by->email})";
        $this->send($to ? $to->email : $e->sender->email, new EnvelopeNotification(
            "{$by->name} recusou: {$e->subject}",
            'Documento recusado',
            ["{$who} recusou-se a assinar o documento \"{$e->subject}\".", 'Motivo: '.($by->decline_reason ?: 'não informado')],
            $to ? null : 'Ver envelope',
            $to ? null : self::url('envelopes.show', $e),
        ));
        $to ? $this->whatsapp('envelope_declined', $e, $to, null, ['participante' => $by->name]) : $this->whatsappSender('sender_declined', $e, ['participante' => $by->name]);
    }

    public function voided(Envelope $e, Recipient $r): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Anulado: '.$e->subject,
            'Documento anulado',
            ["{$e->sender->name} anulou o documento \"{$e->subject}\".", 'Motivo: '.($e->void_reason ?: 'não informado'), 'O link de assinatura não está mais disponível.'],
        ));
        $this->whatsapp('envelope_voided', $e, $r, null);
    }

    public function viewedBySender(Envelope $e, Recipient $r): void
    {
        // O próprio remetente abrindo o envelope em que também assina não gera aviso para ele mesmo.
        if (self::sameEmail($r->email, $e->sender->email)) {
            return;
        }
        $this->send($e->sender->email, new EnvelopeNotification(
            "{$r->name} visualizou: {$e->subject}",
            'Documento visualizado',
            ["{$r->name} abriu o documento pela primeira vez."],
            'Ver envelope',
            self::url('envelopes.show', $e),
        ));
    }

    public function expiring(Envelope $e, Recipient $r, string $token): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Expira em breve: '.$e->subject,
            'O documento expira em breve',
            ['O documento "'.$e->subject.'" expira em '.Dates::date($e->expires_at).'.'],
            'Revisar documento',
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
        ));
        $this->whatsapp('envelope_expiring', $e, $r, $token);
    }

    /** @param  array<int,string>  $lines */
    public function plain(string $to, string $subject, string $heading, array $lines, ?string $actionText = null, ?string $url = null, ?string $note = null): void
    {
        $this->send($to, new EnvelopeNotification($subject, $heading, $lines, $actionText, $url, $note));
    }
}
