<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Transporte `hostinger` do Mail do Laravel: envia pela Mail API da Hostinger (Agentic Mail) com a caixa conectada em
 * Superadmin › Integrações › E-mail. Com o SMTP preenchido, o mailer padrão vira `failover` [hostinger, smtp]
 * (IntegrationConfigurator::mailConfig): a recusa antes de aceitar a mensagem (sem conexão, 429, 5xx) vai pelo SMTP.
 *
 * A API não aceita Reply-To nem cabeçalhos próprios. Mensagem com Reply-To de outro domínio (o remetente do documento,
 * para a resposta chegar a ele) vai pelo SMTP de reserva quando ele existe; sem reserva, sai pela API sem o Reply-To.
 * O remetente é sempre a caixa conectada; o nome do From da mensagem vira o nome de exibição.
 */
class HostingerTransport extends AbstractTransport
{
    public function __construct(private readonly HostingerMailClient $client, private readonly string $mailbox, private readonly string $fromName, private readonly bool $hasFallback = false)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $from = $email->getFrom()[0] ?? null;
        $fromDomain = $from ? strtolower(substr(strrchr($from->getAddress(), '@') ?: '', 1)) : '';
        foreach ($email->getReplyTo() as $reply) {
            $domain = strtolower(substr(strrchr($reply->getAddress(), '@') ?: '', 1));
            if ($this->hasFallback && $domain !== '' && $domain !== $fromDomain) {
                throw new MailApiNotSentException('Mensagem com Reply-To de outro domínio: vai pelo SMTP de reserva.');
            }
        }
        $addr = static fn (array $list) => array_values(array_map(static fn (Address $a) => $a->getAddress(), $list));
        $to = $addr($email->getTo());
        $cc = $addr($email->getCc());
        $known = array_map('strtolower', array_merge($to, $cc));
        $bcc = array_values(array_filter($addr($message->getEnvelope()->getRecipients()), static fn ($a) => ! in_array(strtolower($a), $known, true)));
        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            if (! $part instanceof DataPart) {
                continue;
            }
            $inline = $part->getDisposition() === 'inline';
            $attachments[] = array_filter([
                'filename' => $part->getFilename() ?: 'anexo',
                'content' => base64_encode($part->getBody()),
                'contentType' => $part->getMediaType().'/'.$part->getMediaSubtype(),
                'cid' => $inline && $part->hasContentId() ? $part->getContentId() : null,
            ], static fn ($v) => $v !== null);
        }
        try {
            $this->client->send($this->mailbox, array_filter([
                'to' => $to ?: null,
                'cc' => $cc ?: null,
                'bcc' => $bcc ?: null,
                'displayName' => self::displayName((string) ($from?->getName() ?: ''), $this->fromName),
                'subject' => (string) $email->getSubject(),
                'html' => $email->getHtmlBody() !== null ? (string) $email->getHtmlBody() : null,
                'text' => $email->getTextBody() !== null ? (string) $email->getTextBody() : null,
                'attachments' => $attachments ?: null,
            ], static fn ($v) => $v !== null));
        } catch (MailApiTransportException $e) {
            throw $e->forMailer();
        }
    }

    /** Nome de exibição sem o endereço nem aspas ("ODSign <noreply@...>" vira "ODSign"): a API recusa esses sinais. */
    public static function displayName(string $name, string $fallback): string
    {
        $clean = static fn (string $n) => mb_substr(trim((string) preg_replace(['/<[^>]*>/', '/["<>]/', '/\s+/'], ['', '', ' '], $n)), 0, 100);

        return $clean($name) ?: ($clean($fallback) ?: 'ODSign');
    }

    public function __toString(): string
    {
        return 'hostinger://api.mail.hostinger.com';
    }
}
