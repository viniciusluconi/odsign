<?php

namespace App\Services;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Recipient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Envia as notificações por e-mail do ciclo de vida do envelope. Falhas de envio não interrompem o fluxo. */
class Notifier
{
    public const DO_NOT_FORWARD = 'Não encaminhe este e-mail: o link é pessoal e dá acesso ao documento.';

    protected function send(?string $to, EnvelopeNotification $mail): void
    {
        if (! $to) {
            return;
        }
        try {
            Mail::to($to)->queue($mail);
        } catch (\Throwable $e) {
            Log::warning('Falha ao enviar e-mail', ['to' => $to, 'error' => $e->getMessage()]);
        }
    }

    public function invitation(Envelope $e, Recipient $r, string $token, bool $reminder = false, bool $corrected = false): void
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
            $lines[] = 'Disponível até '.$e->expires_at->timezone('America/Sao_Paulo')->format('d/m/Y').'.';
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
    }

    public function completed(Envelope $e, ?Recipient $r, ?string $url): void
    {
        $to = $r ? $r->email : $e->sender->email;
        $this->send($to, new EnvelopeNotification(
            'Concluído: '.$e->subject,
            'Todos assinaram',
            ['O documento "'.$e->subject.'" foi concluído por todos os participantes.', 'Baixe o documento assinado e o certificado de conclusão pelo link abaixo.'],
            'Ver documento',
            $url,
        ));
    }

    public function carbonCopy(Envelope $e, Recipient $r, string $url): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Cópia: '.$e->subject,
            'Você recebeu uma cópia',
            ["{$e->sender->name} incluiu você como destinatário de cópia do documento concluído."],
            'Ver documento',
            $url,
        ));
    }

    public function declined(Envelope $e, Recipient $by, ?Recipient $to = null): void
    {
        $this->send($to ? $to->email : $e->sender->email, new EnvelopeNotification(
            "{$by->name} recusou: {$e->subject}",
            'Documento recusado',
            ["{$by->name} ({$by->email}) recusou-se a assinar.", 'Motivo: '.($by->decline_reason ?: 'não informado')],
            $to ? null : 'Ver envelope',
            $to ? null : route('envelopes.show', $e),
        ));
    }

    public function voided(Envelope $e, Recipient $r): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Anulado: '.$e->subject,
            'Documento anulado',
            ["{$e->sender->name} anulou o documento \"{$e->subject}\".", 'Motivo: '.$e->void_reason, 'O link de assinatura não está mais disponível.'],
        ));
    }

    public function viewedBySender(Envelope $e, Recipient $r): void
    {
        $this->send($e->sender->email, new EnvelopeNotification(
            "{$r->name} visualizou: {$e->subject}",
            'Documento visualizado',
            ["{$r->name} abriu o documento pela primeira vez."],
            'Ver envelope',
            route('envelopes.show', $e),
        ));
    }

    public function expiring(Envelope $e, Recipient $r, string $token): void
    {
        $this->send($r->email, new EnvelopeNotification(
            'Expira em breve: '.$e->subject,
            'O documento expira em breve',
            ['O documento "'.$e->subject.'" expira em '.$e->expires_at?->timezone('America/Sao_Paulo')->format('d/m/Y').'.'],
            'Revisar documento',
            $r->signingUrl($token),
            self::DO_NOT_FORWARD,
        ));
    }

    public function plain(string $to, string $subject, string $heading, array $lines, ?string $actionText = null, ?string $url = null): void
    {
        $this->send($to, new EnvelopeNotification($subject, $heading, $lines, $actionText, $url));
    }
}
