<?php

namespace App\Services\Sms;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

/**
 * Erro de um provedor de SMS (SMS Mais ou Comtele), com mensagem em português e sem credenciais. O desfecho
 * decide o que acontece com a mensagem:
 *
 * - rejected: o provedor recusou com certeza (token inválido, sem saldo, número ou texto recusado). Nada saiu: o
 *   próximo provedor pode enviar.
 * - unavailable: o pedido não chegou ao provedor (sem conexão, fora do ar, limite de requisições). Nada saiu: o
 *   próximo provedor pode enviar e a fila pode tentar de novo depois.
 * - uncertain: o pedido pode ter sido aceito (tempo esgotado depois de enviado, gateway sem resposta). Nenhum outro
 *   provedor reenvia sozinho, para o SMS não chegar em dobro; a situação é conferida depois.
 *
 * $pause: segundos que o provedor fica no fim da fila de provedores (problema da conta ou do serviço, não da
 * mensagem), para os próximos SMS não esperarem pelo mesmo erro. $reason: a situação que o provedor deu à mensagem
 * (invalid_number, optout...), guardada em provider_status.
 */
class SmsException extends RuntimeException
{
    public const REJECTED = 'rejected';

    public const UNAVAILABLE = 'unavailable';

    public const UNCERTAIN = 'uncertain';

    public function __construct(string $message, public readonly ?int $status = null, public readonly string $outcome = self::REJECTED, public readonly ?int $pause = null, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    /** A fila pode tentar de novo mais tarde (nada foi aceito). */
    public function transient(): bool
    {
        return $this->outcome === self::UNAVAILABLE;
    }

    /** O provedor pode ter aceito: não reenviar por outro provedor. */
    public function uncertain(): bool
    {
        return $this->outcome === self::UNCERTAIN;
    }

    /**
     * Falha de transporte. Sem conexão estabelecida (DNS, recusada, TLS, tempo de conexão), o pedido não saiu; depois
     * dela (tempo de resposta esgotado, conexão caída no meio), ele pode ter chegado ao provedor.
     */
    public static function connection(string $provider, ConnectionException $e): self
    {
        return $e->getPrevious() instanceof ConnectException
            ? new self("{$provider}: sem conexão com o servidor (fora do ar ou rede indisponível).", null, self::UNAVAILABLE, SmsProviders::PAUSE_SHORT)
            : new self("{$provider}: o servidor não respondeu a tempo; não dá para saber se o SMS foi aceito.", null, self::UNCERTAIN, SmsProviders::PAUSE_SHORT);
    }

    /**
     * Desfecho de uma resposta HTTP de erro: gateways sem resposta do servidor (504, 520, 524) deixam dúvida;
     * limite de requisições e indisponibilidade (408, 429, 5xx) não aceitaram nada; o resto é recusa.
     */
    public static function outcomeFor(int $status): string
    {
        return match (true) {
            in_array($status, [504, 520, 524], true) => self::UNCERTAIN,
            in_array($status, [408, 425, 429], true) || $status >= 500 => self::UNAVAILABLE,
            default => self::REJECTED,
        };
    }

    /** Pausa do provedor por código HTTP: credencial ou saldo (até alguém resolver) e indisponibilidade (minutos). */
    public static function pauseFor(int $status): ?int
    {
        return match (true) {
            in_array($status, [401, 402, 403], true) => SmsProviders::PAUSE_LONG,
            in_array($status, [408, 425, 429], true) || $status >= 500 => SmsProviders::PAUSE_SHORT,
            default => null,
        };
    }

    /** Texto para usuários e signatários: sem detalhes técnicos da conta da plataforma. */
    public function publicMessage(): string
    {
        return 'Não foi possível enviar o SMS agora. Tente de novo em alguns minutos.';
    }
}
