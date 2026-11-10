<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope as MailEnvelope;
use Illuminate\Queue\SerializesModels;

/** E-mail transacional único, parametrizado por tipo (convite, lembrete, concluído, recusado, anulado…). */
class EnvelopeNotification extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int,string>  $lines
     */
    public function __construct(
        public string $mailSubject,
        public string $heading,
        public array $lines = [],
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public ?string $note = null,
        public ?string $replyToEmail = null,
    ) {
        // Textos do layout do Laravel (rodapé) em português, independentemente do APP_LOCALE (lang/pt_BR.json).
        $this->locale = 'pt_BR';
    }

    /**
     * Linha como HTML seguro, numa linha só: o texto vem de usuários (mensagem do remetente, motivo da recusa, nomes)
     * e dentro de um bloco HTML não é interpretado como Markdown (sem links ou formatação injetados).
     */
    public static function htmlLine(string $line): string
    {
        return str_replace(["\r\n", "\r", "\n"], '', nl2br(e($line), false));
    }

    public function envelope(): MailEnvelope
    {
        return new MailEnvelope(
            subject: $this->mailSubject,
            replyTo: $this->replyToEmail ? [$this->replyToEmail] : [],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.envelope', text: 'mail.envelope-text');
    }
}
