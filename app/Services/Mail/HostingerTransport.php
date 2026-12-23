<?php

namespace App\Services\Mail;

use App\Services\IntegrationConfigurator;
use Closure;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Transporte `hostinger` do Mail do Laravel: envia pela Mail API da Hostinger (Agentic Mail) com a caixa conectada em
 * Superadmin › Integrações › E-mail. Com o SMTP preenchido ele fica de reserva, escolhida mensagem a mensagem, e a falha
 * de um caminho nunca fecha o outro para os e-mails seguintes:
 *
 * - A API não aceita Reply-To nem cabeçalhos próprios. Mensagem com Reply-To de outro domínio (o remetente do documento,
 *   para a resposta chegar a ele) vai pelo SMTP; com ele fora do ar, sai pela API sem o Reply-To.
 * - As outras vão pela API; a que ela não aceitou (fora do ar, limite, credencial ou mensagem recusada) vai pelo SMTP.
 * - O que pode ter saído (sem resposta depois do envio) não vai pelo outro caminho: chegaria duas vezes (MailFailure).
 *
 * O remetente é sempre a caixa conectada; o nome do From da mensagem vira o nome de exibição.
 */
class HostingerTransport extends AbstractTransport
{
    /** Segundos sem procurar o SMTP depois de uma falha dele: a fila é uma só e não espera o tempo limite a cada convite. */
    private const RESERVE_PAUSE = 60;

    private float $reserveAfter = 0.0;

    /** @param  (Closure(): TransportInterface)|null  $reserve  o SMTP de reserva, montado só quando precisa */
    public function __construct(private readonly HostingerMailClient $client, private readonly string $mailbox, private readonly string $fromName, private readonly ?Closure $reserve = null)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $reserve = $this->reserve && microtime(true) >= $this->reserveAfter;
        if ($reserve && self::repliesElsewhere($email)) {
            try {
                $this->viaReserve($message);

                return;
            } catch (TransportExceptionInterface $e) {
                if (! MailFailure::retryable($e)) {
                    throw $e;
                }
            }
            $this->viaApi($email, $message);

            return;
        }
        try {
            $this->viaApi($email, $message);
        } catch (MailApiNotSentException $e) {
            if (! $reserve) {
                throw $e;
            }
            $this->viaReserve($message);
        }
    }

    /** A resposta tem de ir para outro domínio, que não o da caixa que envia. */
    private static function repliesElsewhere(Email $email): bool
    {
        $domain = static fn (?Address $a) => $a ? strtolower(substr(strrchr($a->getAddress(), '@') ?: '', 1)) : '';
        $from = $domain($email->getFrom()[0] ?? null);

        return array_any($email->getReplyTo(), static fn (Address $reply) => ! in_array($domain($reply), ['', $from], true));
    }

    private function viaReserve(SentMessage $message): void
    {
        try {
            ($this->reserve)()->send($message->getOriginalMessage(), $message->getEnvelope());
        } catch (TransportExceptionInterface $e) {
            if (MailFailure::retryable($e)) {
                $this->reserveAfter = microtime(true) + self::RESERVE_PAUSE;
            }

            throw $e;
        }
    }

    private function viaApi(Email $email, SentMessage $message): void
    {
        $from = $email->getFrom()[0] ?? null;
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
        return IntegrationConfigurator::senderName($name) ?? IntegrationConfigurator::senderName($fallback) ?? 'ODSign';
    }

    public function __toString(): string
    {
        return 'hostinger://api.mail.hostinger.com';
    }
}
