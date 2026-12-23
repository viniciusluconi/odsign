<?php

namespace App\Services\Mail;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Throwable;

/**
 * O que houve com um e-mail que não saiu, pela Mail API da Hostinger ou pelo SMTP: decide se a fila tenta de novo e o que o
 * remetente lê no sino. Só o que com certeza não saiu, por um problema que passa (provedor fora do ar, limite, credencial),
 * é tentado de novo: endereço recusado continua recusado, e o que pode ter saído chegaria duas vezes.
 */
final class MailFailure
{
    /** O provedor recusou o endereço de quem recebe. */
    public const ADDRESS = 'address';

    /** Sem resposta depois de entregue ao provedor: pode ter saído. */
    public const UNCONFIRMED = 'unconfirmed';

    /** O envio não está funcionando agora; o endereço não tem culpa. */
    public const SERVICE = 'service';

    /** Recusas da API que não são da mensagem: credencial, demora e limite de envios. */
    private const PASSING = [401, 403, 408, 425, 429];

    public static function kind(Throwable $e): string
    {
        return match (true) {
            self::maybeSent($e) => self::UNCONFIRMED,
            self::addressRefused($e) => self::ADDRESS,
            default => self::SERVICE,
        };
    }

    public static function retryable(Throwable $e): bool
    {
        return ! self::maybeSent($e) && ! self::addressRefused($e) && ! self::messageRefused($e);
    }

    /** Só a Mail API lança MailApiTransportException sem ser "não saiu"; no SMTP, o servidor aceitou o DATA e não respondeu. */
    private static function maybeSent(Throwable $e): bool
    {
        return $e instanceof MailApiTransportException
            || ($e instanceof TransportExceptionInterface && ! $e instanceof UnexpectedResponseException && preg_match('/< 354\b/', $e->getDebug()) === 1);
    }

    private static function addressRefused(Throwable $e): bool
    {
        if (self::messageRefused($e)) {
            return preg_match('/\bto\.\d|\b(recipients?|address(es)?|e-?mail)\b/i', $e->getMessage()) === 1;
        }

        // SMTP: recusa definitiva (5xx) logo depois do RCPT TO.
        return $e instanceof UnexpectedResponseException && preg_match('/> RCPT TO:[^\n]*\n[^\n]*< 5\d\d/', $e->getDebug()) === 1;
    }

    /** A API leu e recusou esta mensagem (validação): mandar igual dá a mesma recusa. */
    private static function messageRefused(Throwable $e): bool
    {
        return $e instanceof MailApiNotSentException && $e->status >= 400 && $e->status < 500 && ! in_array($e->status, self::PASSING, true);
    }
}
