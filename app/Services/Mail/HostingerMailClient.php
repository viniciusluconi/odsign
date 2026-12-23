<?php

namespace App\Services\Mail;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da Mail API da Hostinger (Agentic Mail, `https://api.mail.hostinger.com/api/v1`), com o token de API da
 * caixa (hPanel › E-mails › Agentic mail › API). Não é o token da API da conta (developers.hostinger.com): um não vale
 * no outro.
 *
 * O envio (`POST /mailboxes/{id}/send`) responde `204` quando aceita a mensagem; a falha de entrega volta depois como
 * devolução na própria caixa. Sem novas tentativas no envio: a API não tem chave de idempotência e repetir
 * uma chamada que esgotou o tempo pode duplicar o e-mail. `ConnectionException` antes da resposta é o único caso em
 * que a mensagem com certeza não saiu (MailApiTransportException::$notSent).
 */
final class HostingerMailClient
{
    public const BASE_URL = 'https://api.mail.hostinger.com/api/v1';

    private const READ_TIMEOUT = 20;

    private const SEND_TIMEOUT = 30;

    public function __construct(private readonly string $token, private readonly ?string $baseUrl = null) {}

    private function url(string $path): string
    {
        return ($this->baseUrl ?? self::BASE_URL).$path;
    }

    private function http(int $timeout): PendingRequest
    {
        return Http::withToken($this->token)
            ->acceptJson()
            ->withUserAgent('ODSign/'.config('app.version', '1'))
            ->connectTimeout(8)
            ->timeout($timeout);
    }

    /** `GET /me`: pedido de e-mail e caixas que o token gerencia. @return array{orderResourceId: string|null, mailboxes: list<array{resourceId: string, address: string}>} */
    public function me(): array
    {
        $data = $this->read(fn () => $this->http(self::READ_TIMEOUT)->get($this->url('/me')));

        return [
            'orderResourceId' => is_string($data['orderResourceId'] ?? null) ? $data['orderResourceId'] : null,
            'mailboxes' => array_values(array_filter(array_map(static fn ($m) => is_array($m) && isset($m['resourceId'], $m['address']) ? ['resourceId' => (string) $m['resourceId'], 'address' => (string) $m['address']] : null, (array) ($data['mailboxes'] ?? [])))),
        ];
    }

    /**
     * `POST /mailboxes/{id}/send`.
     *
     * @param  array{to?: list<string>, cc?: list<string>, bcc?: list<string>, displayName?: string, subject?: string, text?: string, html?: string, attachments?: list<array{filename: string, content: string, contentType?: string, cid?: string, encoding?: string}>}  $message
     */
    public function send(string $mailboxId, array $message): void
    {
        try {
            $response = $this->http(self::SEND_TIMEOUT)->post($this->url('/mailboxes/'.rawurlencode($mailboxId).'/send'), $message);
        } catch (ConnectionException $e) {
            // Sem resposta: pode ter sido a conexão (não saiu) ou o tempo de resposta (pode ter saído).
            $notSent = $e->getPrevious() instanceof ConnectException || preg_match('/cURL error (6|7)\b|Connection timed out|Could not resolve|Failed to connect|Connection refused/i', $e->getMessage()) === 1;
            throw new MailApiTransportException('A API de e-mail da Hostinger não respondeu: '.$e->getMessage(), $notSent);
        }
        if ($response->successful()) {
            return;
        }
        $code = (string) ($response->json('code') ?? '');
        $message = self::errorText($response);
        // Resposta de erro: a mensagem não saiu e pode ir pelo SMTP de reserva. Só o tempo esgotado num gateway deixa dúvida.
        throw new MailApiTransportException("Hostinger recusou o envio ({$response->status()}".($code !== '' ? ", $code" : '')."): $message", ! in_array($response->status(), [504, 520, 524], true), $response->status());
    }

    /** @return array<string, mixed> o `data` da resposta (ou o corpo inteiro, quando não há `data`) */
    private function read(callable $call): array
    {
        try {
            /** @var Response $response */
            $response = $call();
        } catch (ConnectionException) {
            throw new MailApiException(504, 'A API de e-mail da Hostinger não respondeu. Tente de novo em instantes.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new MailApiException(422, 'A Hostinger recusou o token da API de e-mail. Gere um novo em hPanel › E-mails › Agentic mail › API, com acesso à caixa e ao envio (SMTP).');
        }
        if (! $response->successful()) {
            throw new MailApiException($response->status() === 404 ? 404 : 502, 'Hostinger: '.self::errorText($response));
        }
        $json = $response->json();
        if (! is_array($json)) {
            return [];
        }

        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    private static function errorText(Response $response): string
    {
        $error = $response->json('error') ?? $response->json('message');

        return is_string($error) && $error !== '' ? mb_substr($error, 0, 300) : 'erro '.$response->status();
    }
}
