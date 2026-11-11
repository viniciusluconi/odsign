<?php

namespace App\Services;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Services\Sms\SmsService;
use App\Services\Storage\StorageError;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envia as notificações por e-mail do ciclo de vida do envelope e, para quem tem celular, o mesmo aviso pela
 * forma de envio do destinatário: WhatsApp ou SMS da plataforma (convite, lembrete, expiração, conclusão...).
 * Falhas de envio não interrompem o fluxo.
 */
class Notifier
{
    public const DO_NOT_FORWARD = 'Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas.';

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

    /** Detalhes do documento no cartão do e-mail: documento, status, linhas extras e o ID. */
    protected static function details(Envelope $e, string $status, ?string $tone = null, array $extra = []): array
    {
        return [
            ['label' => 'Documento', 'value' => $e->subject],
            ['label' => 'Status', 'value' => $status, 'tone' => $tone],
            ...$extra,
            ['label' => 'ID do documento', 'value' => (string) $e->id, 'tone' => 'mono'],
        ];
    }

    /** "dd/mm/aaaa às HH:mm" no fuso de exibição. */
    protected static function when(mixed $d): string
    {
        $local = Dates::local($d ?? now());

        return $local->format('d/m/Y').' às '.$local->format('H:i');
    }

    /** @return array<int,array{label:string,text:string}> */
    protected static function message(string $label, ?string $text): array
    {
        return $text ? [['label' => $label, 'text' => $text]] : [];
    }

    public function invitation(Envelope $e, Recipient $r, string $token, bool $reminder = false, bool $corrected = false, bool $resent = false): void
    {
        $sender = $e->sender;
        $viewer = $r->type === 'viewer';
        $verb = $viewer ? 'visualizar' : 'assinar';
        $prefix = $reminder ? 'Lembrete: ' : ($corrected ? 'Corrigido: ' : '');
        $this->send($r->email, new EnvelopeNotification(
            $prefix.$e->subject,
            match (true) {
                $reminder => $viewer ? 'Um documento aguarda sua visualização' : 'Um documento aguarda sua assinatura',
                $corrected => "{$sender->name} corrigiu um documento para você {$verb}",
                default => "{$sender->name} enviou um documento para você {$verb}",
            },
            [($corrected ? "{$sender->name} corrigiu “{$e->subject}”" : "{$sender->name} enviou “{$e->subject}”")." para você {$verb}."],
            $viewer ? 'Revisar documento' : ($reminder ? 'Assinar agora' : 'Revisar e assinar'),
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
            $sender->email,
            icon: $reminder ? 'lembrete' : 'assinar',
            lead: match (true) {
                $reminder => "{$sender->name} ainda aguarda você {$verb} “{$e->subject}”.",
                $corrected => 'O remetente corrigiu o documento. Revise a versão atualizada pelo botão abaixo.',
                default => $viewer ? 'Abra o documento pelo botão abaixo, sem precisar criar uma conta.' : 'Revise o documento e assine em poucos minutos, sem precisar criar uma conta.',
            },
            fromName: $sender->name,
            fromEmail: $sender->email,
            messages: [...self::message('Mensagem do remetente', $e->message), ...self::message('Mensagem para você', $r->private_message)],
            details: self::details($e, $viewer ? 'Aguardando sua visualização' : 'Aguardando sua assinatura', null,
                $e->expires_at ? [['label' => 'Disponível até', 'value' => Dates::date($e->expires_at)]] : []),
        ));
        $this->mobile($reminder ? 'signing_reminder' : ($resent ? 'signing_resend' : 'signing_invite'), $e, $r, $token);
    }

    /**
     * Mesmo aviso pelo celular, na forma de envio do destinatário: SMS para quem escolheu SMS; WhatsApp para os
     * demais com celular (quando a ação está configurada).
     *
     * @param  array<string, string|null>  $extra
     */
    protected function mobile(string $action, Envelope $e, Recipient $r, ?string $token, array $extra = []): void
    {
        if (! $r->phone) {
            return;
        }
        try {
            $r->channel() === 'sms'
                ? app(SmsService::class)->notifyRecipient($action, $e, $r, $token, $extra)
                : app(WhatsAppService::class)->notifyRecipient($action, $e, $r, $token, $extra);
        } catch (\Throwable $ex) {
            Log::warning('Falha ao preparar aviso pelo celular', ['action' => $action, 'recipient' => $r->id, 'error' => $ex->getMessage()]);
        }
    }

    /**
     * Aviso ao remetente no celular confirmado: pelo WhatsApp quando a ação está pronta; sem ela, por SMS.
     *
     * @param  array<string, string|null>  $extra
     */
    protected function mobileSender(string $action, Envelope $e, array $extra = []): void
    {
        try {
            $whatsapp = app(WhatsAppService::class);
            if ($whatsapp->resolve($action)) {
                $whatsapp->notifySender($action, $e, $extra);
            } else {
                app(SmsService::class)->notifySender($action, $e, $extra);
            }
        } catch (\Throwable $ex) {
            Log::warning('Falha ao preparar aviso pelo celular', ['action' => $action, 'envelope' => $e->id, 'error' => $ex->getMessage()]);
        }
    }

    /** Participante concluiu a etapa (envelope ainda em curso): só aviso no celular do remetente (não há e-mail). */
    public function recipientSigned(Envelope $e, Recipient $r): void
    {
        if (! self::sameEmail($r->email, $e->sender?->email)) {
            $this->mobileSender('sender_recipient_signed', $e, ['participante' => $r->name]);
        }
    }

    /** Envelope expirado: só aviso no celular (aos participantes pendentes já notificados e ao remetente); não há e-mail. */
    public function expired(Envelope $e): void
    {
        $notified = [];
        foreach ($e->recipients as $r) {
            if (! in_array($r->status, ['sent', 'delivered'], true) || ! $r->phone || in_array($r->phone, $notified, true)) {
                continue;
            }
            $notified[] = $r->phone;
            $this->mobile('envelope_expired', $e, $r, null);
        }
        $this->mobileSender('sender_expired', $e);
    }

    public function completed(Envelope $e, ?Recipient $r, ?string $url, ?string $token = null): void
    {
        $to = $r ? $r->email : $e->sender->email;
        $this->send($to, new EnvelopeNotification(
            'Concluído: '.$e->subject,
            $r ? 'O documento foi concluído' : 'Seu documento foi concluído',
            ["Todas as partes concluíram a assinatura de “{$e->subject}”.", 'Baixe o documento assinado e o certificado de conclusão pelo botão acima.'],
            'Ver documento concluído',
            $url,
            $r ? self::DO_NOT_FORWARD : null,
            icon: 'concluido',
            lead: 'Todas as partes assinaram. A versão final do documento já está disponível.',
            fromName: $r ? $e->sender->name : null,
            fromEmail: $r ? $e->sender->email : null,
            details: self::details($e, 'Concluído', 'success', [['label' => 'Concluído em', 'value' => self::when($e->completed_at)]]),
        ));
        $r ? $this->mobile('envelope_completed', $e, $r, $token) : $this->mobileSender('sender_completed', $e);
    }

    public function carbonCopy(Envelope $e, Recipient $r, string $url, ?string $token = null): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Cópia: '.$e->subject,
            'Você recebeu uma cópia',
            ["{$e->sender->name} incluiu você como destinatário de cópia de “{$e->subject}”, já assinado por todas as partes."],
            'Ver documento concluído',
            $url,
            self::DO_NOT_FORWARD,
            icon: 'concluido',
            lead: 'O documento foi concluído e a versão final já está disponível.',
            fromName: $e->sender->name,
            fromEmail: $e->sender->email,
            details: self::details($e, 'Concluído', 'success', [['label' => 'Concluído em', 'value' => self::when($e->completed_at)]]),
        ));
        $this->mobile('envelope_copy', $e, $r, $token);
    }

    /** Sem $to: aviso ao remetente (com o e-mail de quem recusou e link do envelope). Com $to: aviso aos demais destinatários. */
    public function declined(Envelope $e, Recipient $by, ?Recipient $to = null): void
    {
        // O e-mail de quem recusou só vai para o remetente: os demais destinatários não precisam dele.
        $this->send($to ? $to->email : $e->sender->email, new EnvelopeNotification(
            "{$by->name} recusou: {$e->subject}",
            "{$by->name} recusou a assinatura",
            ["{$by->name} recusou-se a assinar “{$e->subject}”."],
            $to ? null : 'Ver detalhes',
            $to ? null : self::url('envelopes.show', $e),
            icon: 'recusado',
            lead: 'Com a recusa, o documento foi encerrado e não pode mais ser assinado.',
            fromName: $by->name,
            fromEmail: $to ? null : $by->email,
            fromLabel: 'Recusado por',
            messages: self::message('Motivo da recusa', $by->decline_reason ?: 'Não informado'),
            details: self::details($e, 'Recusado', 'danger', [['label' => 'Recusado em', 'value' => self::when($by->declined_at)]]),
        ));
        $to ? $this->mobile('envelope_declined', $e, $to, null, ['participante' => $by->name]) : $this->mobileSender('sender_declined', $e, ['participante' => $by->name]);
    }

    public function voided(Envelope $e, Recipient $r): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Anulado: '.$e->subject,
            'O documento foi anulado',
            ["{$e->sender->name} anulou “{$e->subject}”. Não é mais preciso assinar."],
            icon: 'cancelado',
            lead: 'O link de assinatura não está mais disponível.',
            fromName: $e->sender->name,
            fromEmail: $e->sender->email,
            messages: self::message('Motivo da anulação', $e->void_reason ?: 'Não informado'),
            details: self::details($e, 'Anulado', 'danger', [['label' => 'Anulado em', 'value' => self::when($e->voided_at)]]),
        ));
        $this->mobile('envelope_voided', $e, $r, null);
    }

    public function viewedBySender(Envelope $e, Recipient $r): void
    {
        // O próprio remetente abrindo o envelope em que também assina não gera aviso para ele mesmo.
        if (self::sameEmail($r->email, $e->sender->email)) {
            return;
        }
        $this->send($e->sender->email, new EnvelopeNotification(
            "{$r->name} visualizou: {$e->subject}",
            "{$r->name} visualizou o documento",
            ["{$r->name} abriu “{$e->subject}” pela primeira vez."],
            'Ver detalhes',
            self::url('envelopes.show', $e),
            icon: 'assinar',
            lead: 'Acompanhe o andamento das assinaturas pela plataforma.',
            fromName: $r->name,
            fromEmail: $r->email,
            fromLabel: 'Visualizado por',
            details: self::details($e, 'Visualizado', null, [['label' => 'Visualizado em', 'value' => self::when(now())]]),
        ));
    }

    public function expiring(Envelope $e, Recipient $r, string $token): void
    {
        $viewer = $r->type === 'viewer';
        $this->send($r->email, new EnvelopeNotification(
            'Expira em breve: '.$e->subject,
            'O documento expira em breve',
            ["{$e->sender->name} aguarda você ".($viewer ? 'visualizar' : 'assinar')." “{$e->subject}”."],
            $viewer ? 'Revisar documento' : 'Assinar agora',
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
            icon: 'lembrete',
            lead: 'O prazo termina em '.Dates::date($e->expires_at).'. Depois disso, o link deixa de funcionar.',
            fromName: $e->sender->name,
            fromEmail: $e->sender->email,
            details: self::details($e, $viewer ? 'Aguardando sua visualização' : 'Aguardando sua assinatura', null, [['label' => 'Expira em', 'value' => Dates::date($e->expires_at)]]),
        ));
        $this->mobile('envelope_expiring', $e, $r, $token);
    }

    /**
     * E-mail avulso no mesmo layout (redefinição de senha, cobrança...). $options são os demais parâmetros nomeados de
     * EnvelopeNotification (icon, lead, details, noteTitle...).
     *
     * @param  array<int,string>  $lines
     * @param  array<string,mixed>  $options
     */
    public function plain(string $to, string $subject, string $heading, array $lines, ?string $actionText = null, ?string $url = null, ?string $note = null, array $options = []): void
    {
        $this->send($to, new EnvelopeNotification($subject, $heading, $lines, $actionText, $url, $note, ...$options));
    }
}
