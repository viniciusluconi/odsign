<?php

namespace App\Services\Sms;

use App\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API de SMS da Comtele, sempre pela Rota Premium, a de códigos de acesso (documentação conferida em
 * 25/12/2026). Só leva o SMS: o código é gerado, guardado e conferido pelo ODSign (PhoneOtpService), e o tokenmanager
 * da Comtele não é usado.
 *
 * - "v4" (Painel Novo, portal.comtele.com.br; developers.comtele.com.br): https://api.comtele.com.br, cabeçalho
 *   x-api-key, POST /messages/sms/send. A rota vai em cada envio (`route`): a configurada ou, sem ela, a que se chama
 *   Premium em GET /routes. Conta sem a Rota Premium não envia por aqui.
 * - "v2" (Painel Antigo, sms.comtele.com.br; docs.comtele.com.br): https://sms.comtele.com.br/api/v2, cabeçalho
 *   auth-key, POST /send. Não há parâmetro de rota: a Premium é ligada na conta pela Comtele.
 *
 * O remetente configurável (`sender`) só identifica o envio nos relatórios da Comtele: quem recebe não o vê. A API não
 * impede envio em dobro nem consulta um envio pelo identificador: sem confirmação, a mensagem espera o webhook.
 */
class ComteleClient implements SmsProvider
{
    public const NAME = 'Comtele';

    public const APIS = ['v4' => 'Painel Novo (portal.comtele.com.br)', 'v2' => 'Painel Antigo (sms.comtele.com.br)'];

    public const BASE_URLS = ['v4' => 'https://api.comtele.com.br', 'v2' => 'https://sms.comtele.com.br/api/v2'];

    /** A pessoa espera o código na tela: sem resposta logo, a reserva entra (sem conexão) ou ela pede outro. */
    public const CONNECT_TIMEOUT = 3;

    public const TIMEOUT = 8;

    /** Rota Premium achada pelo nome: vale um dia, e o sms:sync a confere de hora em hora. */
    protected const ROUTE_HOURS = 24;

    /** Situação da Comtele (webhook) → situação local; as de falha têm a explicação em FAILURES. "Processed" é da v2. */
    public const STATUS_MAP = [
        'Analysis' => 'accepted', 'Created' => 'accepted', 'Processing' => 'accepted', 'Queued' => 'accepted', 'Sending' => 'accepted', 'Processed' => 'accepted',
        'Sent' => 'sent', 'Delivered' => 'delivered', 'Read' => 'read', 'Canceled' => 'canceled',
    ];

    public const FAILURES = [
        'Expired' => 'O prazo de entrega expirou (celular desligado ou fora de área).',
        'Failed' => 'Não foi possível concluir a entrega.',
        'Error' => 'Não foi possível concluir a entrega.',
        'Invalid' => 'A mensagem é inválida e não pode ser enviada.',
        'InvalidNumber' => 'Número de celular inválido.',
        'Rejected' => 'Conteúdo rejeitado pela operadora.',
        'Undeliverable' => 'A operadora não conseguiu entregar no aparelho.',
        'LowBalance' => 'Saldo insuficiente na conta da Comtele.',
        'Blocked' => 'Número na lista de bloqueio da conta da Comtele.',
        'LimitExceeded' => 'Limite de tentativas de entrega atingido.',
    ];

    /** O que nunca pode sair numa mensagem de erro (histórico e log), com o que entra no lugar. @var array<string, string> */
    protected array $secrets = [];

    public function __construct(protected ?string $key, protected string $api = 'v4', protected string $sender = '', protected ?int $route = null)
    {
        $this->api = isset(self::BASE_URLS[$api]) ? $api : 'v4';
        if ($this->key) {
            $this->secrets[$this->key] = '••••';
        }
    }

    /** @param  array<string, mixed>  $c  credenciais da integração (api_key, api, sender, route) */
    public static function fromCredentials(array $c): self
    {
        $route = $c['route'] ?? null;

        return new self(($c['api_key'] ?? null) ?: null, (string) (($c['api'] ?? null) ?: 'v4'), trim((string) ($c['sender'] ?? '')), is_numeric($route) && (int) $route > 0 ? (int) $route : null);
    }

    public function api(): string
    {
        return $this->api;
    }

    public function hasKey(): bool
    {
        return (bool) $this->key;
    }

    public function configured(): bool
    {
        return $this->hasKey();
    }

    /** O SMS longo sai em partes (o código cabe sempre numa só). */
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
        throw new SmsException('A Comtele não consulta um envio pelo identificador: a situação chega pelo webhook.');
    }

    /**
     * Envia pela Rota Premium, com o saldo conferido antes: sem ele, a Comtele aceita o pedido e o SMS não sai (visto em
     * 25/12/2026). $reference é o identificador do ODSign, que volta no webhook (`custom` na v4 e, junto do
     * remetente, `Sender` na v2). $tag, a ação, só identifica o envio quando não há remetente configurado.
     *
     * @return array{request_id: string|null}
     */
    public function send(string $to, string $text, string $tag, string $reference): array
    {
        $digits = Phone::fromWaId($to);
        $this->protect($text, $digits);
        if (! preg_match('/^55[1-9][1-9]9\d{8}$/', $digits)) {
            throw new SmsException(self::NAME.': só envia para celular do Brasil, com DDD.', reason: 'invalid_number');
        }
        $route = $this->api === 'v4' ? $this->premiumRoute() : null;
        $this->assertBalance();
        if ($this->api === 'v2') {
            // Os destinatários vão num texto só, com DDD e número, sem o 55.
            $object = $this->call('post', '/send', ['Sender' => trim($this->sender.' '.$reference), 'Receivers' => substr($digits, 2), 'Content' => $text]);

            return ['request_id' => is_string($object['requestUniqueId'] ?? null) ? $object['requestUniqueId'] : null];
        }
        $object = $this->call('post', '/messages/sms/send', [
            'receivers' => [$digits],
            'contactGroups' => [],
            'message' => $text,
            'route' => $route,
            'tag' => $this->sender ?: $tag,
            'custom' => $reference,
            'scheduleDate' => null,
        ]);

        return ['request_id' => is_string($object['requestId'] ?? null) ? $object['requestId'] : null];
    }

    /**
     * Saldo e, no Painel Novo, as rotas da conta e a que está em uso, com o preço.
     *
     * @return array{balance: float|null, price: float|null, sms: int|null, api: string, route: int|null, routes: list<array{id: int, name: string, product: string, price: float|null, premium: bool}>}
     */
    public function account(): array
    {
        $balance = $this->balance();
        $routes = $this->routes();
        $route = $this->pickRoute($routes);
        $price = collect($routes)->firstWhere('id', $route)['price'] ?? null;
        $this->rememberRoute($route, $price);

        return [
            'balance' => $balance, 'price' => $price, 'sms' => $balance !== null && $price ? (int) floor($balance / $price) : null,
            'api' => $this->api, 'route' => $route, 'routes' => $routes,
        ];
    }

    /** Saldo em R$ (Painel Novo) ou em créditos (Antigo); null quando a resposta não o traz. */
    protected function balance(): ?float
    {
        $data = $this->read($this->api === 'v4' ? '/balance' : '/credits');
        $balance = is_array($data) ? ($data['balance'] ?? null) : $data;

        return is_numeric($balance) ? (float) $balance : null;
    }

    /** O saldo cobre um SMS? Sem resposta à consulta, o envio segue: quem decide é a Comtele. */
    protected function assertBalance(): void
    {
        try {
            $balance = $this->balance();
        } catch (SmsException) {
            return;
        }
        $price = rescue(fn () => Cache::get($this->routeKey().'.price'), report: false);
        if ($balance !== null && ($balance <= 0 || (is_numeric($price) && $balance < (float) $price))) {
            throw new SmsException(self::NAME.': sem saldo para um SMS. Recarregue a conta.', 402, pause: SmsProviders::PAUSE_LONG);
        }
    }

    /**
     * Rotas da conta (só no Painel Novo).
     *
     * @return list<array{id: int, name: string, product: string, price: float|null, premium: bool}>
     */
    public function routes(): array
    {
        if ($this->api !== 'v4') {
            return [];
        }
        $rows = [];
        foreach ((array) $this->read('/routes') as $r) {
            if (! is_array($r) || ! is_numeric($r['id'] ?? null)) {
                continue;
            }
            $name = is_string($r['displayName'] ?? null) ? $r['displayName'] : 'Rota '.$r['id'];
            $product = is_string($r['productName'] ?? null) ? $r['productName'] : '';
            $rows[] = [
                'id' => (int) $r['id'],
                'name' => $name,
                'product' => $product,
                'price' => is_numeric($r['farePrice'] ?? null) ? (float) $r['farePrice'] : null,
                // Na mesma conta há as de RCS e a de Marketing, mais barata e sem prioridade.
                'premium' => preg_match('/premium/iu', "{$name} {$product}") === 1 && preg_match('/rcs|marketing/iu', "{$name} {$product}") !== 1,
            ];
        }

        return $rows;
    }

    /**
     * A rota deste envio: a configurada ou a Premium da conta. Sem nenhuma, o SMS não sai por outra rota: a reserva envia.
     *
     * @throws SmsException
     */
    protected function premiumRoute(): int
    {
        if ($this->route) {
            return $this->route;
        }
        $known = rescue(fn () => Cache::get($this->routeKey()), report: false);
        if (is_int($known)) {
            return $known;
        }
        $routes = $this->routes();
        $route = $this->pickRoute($routes)
            ?? throw new SmsException(self::NAME.': nenhuma rota da conta se chama Premium. Contrate a Rota Premium ou informe o ID dela em Superadmin › SMS › Conexão.', pause: SmsProviders::PAUSE_LONG);
        $this->rememberRoute($route, collect($routes)->firstWhere('id', $route)['price'] ?? null);

        return $route;
    }

    /** @param  list<array{id: int, premium: bool}>  $routes */
    protected function pickRoute(array $routes): ?int
    {
        return $this->route ?? collect($routes)->firstWhere('premium', true)['id'] ?? null;
    }

    /** @param  float|null  $price  preço de um SMS nela, para saber se o saldo o cobre */
    protected function rememberRoute(?int $route, ?float $price): void
    {
        if ($this->api !== 'v4') {
            return;
        }
        rescue(fn () => $price ? Cache::put($this->routeKey().'.price', $price, now()->addHours(self::ROUTE_HOURS)) : Cache::forget($this->routeKey().'.price'), report: false);
        if ($this->route) {
            return;
        }
        rescue(fn () => $route ? Cache::put($this->routeKey(), $route, now()->addHours(self::ROUTE_HOURS)) : Cache::forget($this->routeKey()), report: false);
    }

    protected function routeKey(): string
    {
        return 'sms.comtele.route.'.substr(hash('sha256', (string) $this->key), 0, 16);
    }

    protected function http(): PendingRequest
    {
        if (! $this->key) {
            throw new SmsException('Informe a chave da API da Comtele em Superadmin › SMS › Conexão.');
        }

        return Http::baseUrl(self::BASE_URLS[$this->api])->acceptJson()->asJson()
            ->connectTimeout(self::CONNECT_TIMEOUT)->timeout(self::TIMEOUT)
            ->withHeaders([$this->api === 'v4' ? 'x-api-key' : 'auth-key' => $this->key, 'User-Agent' => 'ODSign']);
    }

    /**
     * Chama a API e devolve o "object" (v4) ou o "Object" (v2) da resposta. Toda falha vira SmsException com o desfecho
     * certo para a reserva e a fila, sem a chave, o código nem o número inteiro.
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
        $accepted = $this->api === 'v4' ? ($json['hasError'] ?? null) === false : ($json['Success'] ?? null) === true;
        if ($res->successful() && $accepted) {
            return $this->api === 'v4' ? ($json['object'] ?? null) : ($json['Object'] ?? null);
        }
        $refused = $this->api === 'v4' ? ($json['hasError'] ?? null) === true : array_key_exists('Success', $json);
        if ($res->successful() && ! $refused) {
            // 200 sem dizer se aceitou: no envio, o SMS pode ter saído.
            throw new SmsException(self::NAME.': resposta inesperada; não dá para saber se o SMS foi aceito.', $res->status(), SmsException::UNCERTAIN, SmsProviders::PAUSE_SHORT);
        }
        $status = $res->status();
        $message = $this->errorMessage($res, $json);
        // Sem saldo, a v2 responde 400: vale como o 402 dos outros (pausa até a recarga).
        $broke = preg_match('/(saldo|cr[eé]dito).*insuficiente|insuficiente.*(saldo|cr[eé]dito)/iu', $message) === 1;

        throw new SmsException(self::NAME.': '.$this->hide($message), $broke ? 402 : $status,
            $res->successful() || $broke ? SmsException::REJECTED : SmsException::outcomeFor($status),
            $broke ? SmsProviders::PAUSE_LONG : ($res->successful() ? null : SmsException::pauseFor($status)));
    }

    /** Consulta da conta: não envia nada, então a falta de resposta nunca deixa um SMS em dúvida. */
    protected function read(string $uri): mixed
    {
        try {
            return $this->call('get', $uri);
        } catch (SmsException $e) {
            throw $e->uncertain() ? new SmsException(self::NAME.': sem resposta à consulta da conta.', $e->status, SmsException::UNAVAILABLE, $e->pause) : $e;
        }
    }

    /** @param  array<string, mixed>  $json */
    protected function errorMessage(Response $res, array $json): string
    {
        $parts = array_filter([$json['message'] ?? null, $json['Message'] ?? null, ...array_values((array) ($json['errors'] ?? []))], fn ($v) => is_string($v) && trim($v) !== '');
        $status = $res->status();
        $hint = match (true) {
            $status === 401 => 'chave da API recusada (HTTP 401). Confira se ela é deste painel e, no Painel Novo, se o IP deste servidor está autorizado',
            $status === 403 => 'acesso negado para esta chave ou para o IP deste servidor (HTTP 403)',
            $status === 404 => 'endereço não encontrado (HTTP 404). Confira se a conta é do Painel Novo ou do Painel Antigo',
            $status === 429 => 'limite de requisições atingido (HTTP 429)',
            $status >= 500 => "serviço indisponível no momento (HTTP {$status})",
            $res->successful() => '',
            default => "HTTP {$status}",
        };
        $message = rtrim(implode(' ', array_unique(array_map('trim', $parts))), '. ');

        return match (true) {
            $message === '' => ($hint ?: 'pedido recusado, sem explicação').'.',
            $hint === '' => $message.'.',
            default => "{$message} ({$hint}).",
        };
    }

    /** O texto do SMS leva o código: ele e o número não podem voltar num erro que vai para o histórico e para o log. */
    protected function protect(string $text, string $digits): void
    {
        $this->secrets[$text] = '(texto do SMS)';
        preg_match_all('/\d{4,8}/', $text, $codes);
        foreach ($codes[0] as $code) {
            $this->secrets[$code] = str_repeat('•', strlen($code));
        }
        $this->secrets[$digits] = Phone::mask($digits);
        $this->secrets[substr($digits, 2)] = Phone::mask($digits);
    }

    protected function hide(string $message): string
    {
        // strtr troca primeiro o trecho mais longo: o texto inteiro antes do código, o número antes de um pedaço dele.
        return strtr($message, array_filter($this->secrets, fn ($hidden, $secret) => (string) $secret !== '', ARRAY_FILTER_USE_BOTH));
    }
}
