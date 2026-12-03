<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API de SMS da Comtele.
 *
 * - "v4" (Painel Novo, portal.comtele.com.br; documentação em developers.comtele.com.br): base
 *   https://api.comtele.com.br, cabeçalho x-api-key, envio em POST /messages/sms/send com a rota contratada,
 *   saldo em GET /balance, rotas em GET /routes e situação de entrega pelo webhook de status.
 * - "legacy" (Painel Antigo, sms.comtele.com.br; docs.comtele.com.br): base https://sms.comtele.com.br/api/v2,
 *   cabeçalho auth-key, POST /send e GET /credits. Não tem rotas nem webhook de status.
 *
 * O celular vai só com dígitos e o código do país (5511987654321), como nos exemplos da Comtele. O SMS longo sai
 * em partes (sem limite de caracteres aqui); a Comtele não tem consulta de situação por identificador nem
 * impede envio em dobro, então um envio sem confirmação espera o webhook em vez de ser repetido.
 */
class ComteleClient implements SmsProvider
{
    public const NAME = 'Comtele';

    /** Situação da Comtele → situação local (as de falha têm a explicação em FAILURES). */
    public const STATUS_MAP = [
        'Analysis' => 'accepted', 'Created' => 'accepted', 'Processing' => 'accepted', 'Queued' => 'accepted', 'Sending' => 'accepted',
        'Sent' => 'sent', 'Delivered' => 'delivered', 'Read' => 'read', 'Canceled' => 'canceled',
    ];

    public const FAILURES = [
        'Expired' => 'O prazo de entrega expirou (celular desligado ou fora de área).',
        'Failed' => 'Não foi possível concluir a entrega.',
        'Invalid' => 'A mensagem é inválida e não pode ser enviada.',
        'InvalidNumber' => 'Número de celular inválido.',
        'Rejected' => 'Conteúdo rejeitado pela operadora.',
        'Undeliverable' => 'A operadora não conseguiu entregar no aparelho.',
        'LowBalance' => 'Saldo insuficiente na conta da Comtele.',
        'Blocked' => 'Número na lista de bloqueio da conta da Comtele.',
        'LimitExceeded' => 'Limite de tentativas de entrega atingido.',
    ];

    /** Falhas depois do envio em que a reserva pode entregar (problema da rota, da operadora ou da conta, não do número). */
    public const RETRY_ELSEWHERE = ['Expired', 'Failed', 'Rejected', 'Undeliverable', 'LowBalance', 'LimitExceeded'];

    public const APIS = ['v4' => 'Painel Novo (api.comtele.com.br)', 'legacy' => 'Painel Antigo (sms.comtele.com.br)'];

    public const BASE_URLS = ['v4' => 'https://api.comtele.com.br', 'legacy' => 'https://sms.comtele.com.br/api/v2'];

    public function __construct(protected ?string $key, protected string $api = 'v4', protected ?int $route = null)
    {
        $this->api = isset(self::BASE_URLS[$api]) ? $api : 'v4';
    }

    /** @param  array<string, mixed>  $c  credenciais da integração (api_key, api, route) */
    public static function fromCredentials(array $c): self
    {
        $route = $c['route'] ?? null;

        return new self(($c['api_key'] ?? null) ?: null, (string) (($c['api'] ?? null) ?: 'v4'), is_numeric($route) && (int) $route > 0 ? (int) $route : null);
    }

    public function api(): string
    {
        return $this->api;
    }

    public function route(): ?int
    {
        return $this->route;
    }

    public function hasKey(): bool
    {
        return (bool) $this->key;
    }

    /** Pronto para enviar: chave e, no Painel Novo, a rota de envio escolhida. */
    public function configured(): bool
    {
        return $this->hasKey() && ($this->api === 'legacy' || $this->route !== null);
    }

    /** Situação de entrega por webhook só existe no Painel Novo. */
    public function supportsStatusWebhook(): bool
    {
        return $this->api === 'v4';
    }

    public function maxChars(): ?int
    {
        return null;
    }

    public function supportsLookup(): bool
    {
        return false;
    }

    public function lookup(string $reference): ?array
    {
        throw new SmsException('A Comtele não tem consulta de situação: ela chega pelo webhook de status.');
    }

    /** @return array{balance: float|null, routes: list<array{id: int, name: string, product: string, price: float|null}>, api: string} */
    public function account(): array
    {
        return ['balance' => $this->balance(), 'routes' => $this->routes(), 'api' => $this->api];
    }

    protected function http(): PendingRequest
    {
        if (! $this->key) {
            throw new SmsException('Informe a API key da Comtele em Superadmin › SMS › Conexão.');
        }

        return Http::baseUrl(self::BASE_URLS[$this->api])->acceptJson()->asJson()->connectTimeout(5)->timeout(20)
            ->withHeaders([$this->api === 'v4' ? 'x-api-key' : 'auth-key' => $this->key, 'User-Agent' => 'ODSign']);
    }

    /**
     * Chama a API e devolve o "object" (v4) ou "Object" (legado) da resposta. Toda falha vira SmsException com
     * mensagem clara, sem a chave, e com o desfecho para a reserva e a fila (sem conexão: não saiu; tempo de
     * resposta esgotado: pode ter saído; recusa da API: não saiu).
     */
    protected function call(string $method, string $uri, array $data = []): mixed
    {
        try {
            $res = $this->http()->{$method}($uri, $data);
        } catch (ConnectionException $e) {
            throw SmsException::connection(self::NAME, $e);
        }
        $json = $res->json();
        $json = is_array($json) ? $json : [];
        $failed = $this->api === 'v4' ? ($json['hasError'] ?? false) === true : array_key_exists('Success', $json) && $json['Success'] !== true;
        if (! $res->successful() || $failed) {
            $status = $res->status();
            $http = ! $res->successful();

            throw new SmsException(self::NAME.': '.$this->hide($this->errorMessage($res, $json)), $status, $http ? SmsException::outcomeFor($status) : SmsException::REJECTED, $http ? SmsException::pauseFor($status) : null);
        }

        return $this->api === 'v4' ? ($json['object'] ?? null) : ($json['Object'] ?? null);
    }

    /** @param  array<string, mixed>  $json */
    protected function errorMessage(Response $res, array $json): string
    {
        $parts = [];
        foreach (['message', 'Message'] as $k) {
            if (is_string($json[$k] ?? null) && trim($json[$k]) !== '') {
                $parts[] = trim($json[$k]);
            }
        }
        foreach ((array) ($json['errors'] ?? []) as $e) {
            if (is_string($e) && trim($e) !== '') {
                $parts[] = trim($e);
            }
        }
        $msg = implode(' ', array_unique($parts));
        $status = $res->status();
        $hint = match (true) {
            $status === 401 => 'API key inválida, de outro painel ou de um IP não autorizado (HTTP 401). Confira a chave em Configurações › Chaves de API e os IPs autorizados na Comtele.',
            $status === 403 => 'acesso negado para esta API key ou para o IP deste servidor (HTTP 403).',
            $status === 404 => 'endereço não encontrado (HTTP 404). Confira se a conta é do Painel Novo ou do Painel Antigo.',
            $status === 429 => 'limite de requisições atingido; tente novamente em instantes (HTTP 429).',
            $status >= 500 => 'serviço indisponível no momento (HTTP '.$status.').',
            $res->successful() => '',
            default => 'HTTP '.$status,
        };

        return trim($msg !== '' ? $msg.($hint !== '' && ! $res->successful() ? ' ('.rtrim($hint, '.').')' : '') : ($hint ?: 'resposta inválida da API.'));
    }

    protected function hide(string $message): string
    {
        return $this->key ? str_replace($this->key, '••••', $message) : $message;
    }

    /** Saldo disponível na conta (créditos ou reais, como a Comtele informa). */
    public function balance(): ?float
    {
        $object = $this->call('get', $this->api === 'v4' ? '/balance' : '/credits');
        $value = is_array($object) ? ($object['balance'] ?? null) : $object;

        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * Rotas de envio contratadas (só no Painel Novo).
     *
     * @return list<array{id: int, name: string, product: string, price: float|null}>
     */
    public function routes(): array
    {
        if ($this->api !== 'v4') {
            return [];
        }
        $rows = [];
        foreach ((array) $this->call('get', '/routes') as $r) {
            if (is_array($r) && is_numeric($r['id'] ?? null)) {
                $rows[] = [
                    'id' => (int) $r['id'],
                    'name' => (string) ($r['displayName'] ?? 'Rota '.$r['id']),
                    'product' => (string) ($r['productName'] ?? ''),
                    'price' => is_numeric($r['farePrice'] ?? null) ? (float) $r['farePrice'] : null,
                ];
            }
        }

        return $rows;
    }

    /**
     * Envia um SMS para um número. $custom (identificador do ODSign) volta no webhook de status (messageCustom) e
     * liga a situação de entrega ao registro local; $tag aparece nos relatórios da Comtele.
     *
     * @return array{request_id: string|null}
     */
    public function send(string $to, string $message, string $tag, string $custom): array
    {
        $digits = (string) preg_replace('/\D+/', '', $to);
        if ($this->api === 'legacy') {
            // "Sender" é só um identificador interno da requisição (volta nos relatórios), não o remetente exibido.
            $object = $this->call('post', '/send', ['Sender' => $custom, 'Receivers' => $digits, 'Content' => $message]);

            return ['request_id' => is_array($object) && is_string($object['requestUniqueId'] ?? null) ? $object['requestUniqueId'] : null];
        }
        if (! $this->route) {
            throw new SmsException('Escolha a rota de envio da Comtele em Superadmin › SMS.');
        }
        $object = $this->call('post', '/messages/sms/send', [
            'receivers' => [$digits],
            'contactGroups' => [],
            'message' => $message,
            'route' => $this->route,
            'tag' => $tag,
            'custom' => $custom,
            'scheduleDate' => null,
        ]);

        return ['request_id' => is_array($object) && is_string($object['requestId'] ?? null) ? $object['requestId'] : null];
    }

    /** Cancela uma requisição ainda não enviada (só no Painel Novo). */
    public function cancel(string $requestId): void
    {
        if ($this->api !== 'v4') {
            throw new SmsException('O cancelamento só existe no Painel Novo da Comtele.');
        }
        $this->call('post', '/api/messages/request/cancel', ['requestId' => $requestId]);
    }
}
