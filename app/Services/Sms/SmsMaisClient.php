<?php

namespace App\Services\Sms;

use App\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Cliente da API da SMS Mais (smsmais.com; especificação OpenAPI em smsmais.com/doc/openapi.yaml, conferida em
 * 11/11/2026). Base https://smsmais.com e cabeçalho "Authorization: Bearer {token}" (painel da SMS Mais ›
 * Configurações › API). O token de homologação começa com "sbx_" e usa os mesmos endereços: nada é cobrado e só o
 * celular verificado da conta recebe SMS de verdade.
 *
 * - Envio: POST /send {"messages": [{"id": ext_id, "destinations": [{"to": "5511..."}], "msg": texto}]}. O ext_id
 *   repetido não duplica a mensagem (reenvio seguro); saldo insuficiente recusa o lote inteiro com HTTP 402 sem
 *   inserir nada.
 * - Situação: GET /status?ext_id= (404 = mensagem desconhecida) e o webhook de entrega cadastrado no painel da SMS
 *   Mais (lista de {externalid, to, delivery, data, data_entrega}). Nos dois, `data` é a hora em que o SMS saiu para a
 *   operadora; a da entrega só vem no webhook, em `data_entrega`.
 * - Saldo: GET /saldo (R$, preço do SMS e SMS equivalentes). Respostas (MO): GET /buscar_respostas.
 * - Até 160 caracteres por SMS; acima disso só com o SMS longo contratado (sem ele, chars_exceeded).
 */
class SmsMaisClient implements SmsProvider
{
    public const NAME = 'SMS Mais';

    public const BASE_URL = 'https://smsmais.com';

    public const MAX_CHARS = 160;

    /** Segundos para conectar e para responder. */
    protected const TIMEOUTS = [5, 20];

    /** Num código, a pessoa espera na tela; a consulta da situação passa à frente das outras filas. */
    protected const CODE_TIMEOUTS = [3, 8];

    /** Situação de entrega (webhook "delivery", consulta "entrega") → situação local. */
    public const STATUS_MAP = ['Waiting' => 'accepted', 'Releasing' => 'accepted', 'Sent' => 'sent', 'Delivered' => 'delivered'];

    /**
     * Situações de falha e a explicação. "Duplicate" (reenvio com o mesmo ext_id descartado) não muda a original.
     * A SMS Mais não repassa o motivo da operadora: "Undelivered" em segundos é recusa da rota ou da operadora, não
     * celular fora de área (que só expira depois de horas de novas tentativas), então o texto não adivinha a causa.
     */
    public const FAILURES = [
        'Undelivered' => 'A operadora não entregou o SMS (a SMS Mais não informa o motivo).',
        'Expired' => 'A operadora não confirmou a entrega dentro do prazo.',
        'Invalid' => 'Número de celular inválido.',
        'Blocked' => 'Número bloqueado para envio.',
        'Rejected' => 'Mensagem recusada pela operadora.',
        'Characters Exceeded' => 'Texto acima de 160 caracteres (SMS longo não contratado na SMS Mais).',
        'Not sent' => 'A SMS Mais não enviou a mensagem.',
    ];

    /** Situações por mensagem na resposta do envio que significam "não enviado" (as demais: aceito). */
    protected const NOT_SENT = ['optout', 'chars_exceeded', 'invalid_number', 'fraude', 'busy', 'error'];

    /** Códigos de erro da API → explicação. */
    protected const ERRORS = [
        'unauthorized' => 'token inválido ou ausente. Confira o token em Configurações › API no painel da SMS Mais.',
        'insufficient_balance' => 'saldo insuficiente na conta da SMS Mais.',
        'held_no_balance' => 'sem saldo: a SMS Mais segurou a mensagem e só envia na próxima recarga.',
        'chars_exceeded' => 'texto acima de 160 caracteres (SMS longo não contratado).',
        'invalid_number' => 'número de celular fora do formato.',
        'optout' => 'o número pediu para não receber SMS (descadastro na SMS Mais).',
        'fraude' => 'conteúdo bloqueado pela SMS Mais (termo proibido).',
        'busy' => 'a SMS Mais está ocupada no momento.',
        'error' => 'a SMS Mais não conseguiu enfileirar a mensagem.',
        'invalid_json' => 'requisição inválida.',
        'invalid_payload' => 'requisição inválida.',
        'empty' => 'requisição sem mensagens.',
        'insert_error' => 'erro interno da SMS Mais ao registrar a mensagem.',
        'rate_limited' => 'limite de requisições atingido.',
    ];

    /** O que nunca pode voltar numa mensagem de erro (histórico e log), com o que entra no lugar. @var array<string, string> */
    protected array $secrets = [];

    public function __construct(protected ?string $token, protected bool $longSms = false)
    {
        if ($this->token) {
            $this->secrets[$this->token] = '••••';
        }
    }

    /** @param  array<string, mixed>  $c  credenciais da integração (token, long_sms) */
    public static function fromCredentials(array $c): self
    {
        return new self(($c['token'] ?? null) ?: null, filter_var($c['long_sms'] ?? false, FILTER_VALIDATE_BOOLEAN));
    }

    public function hasKey(): bool
    {
        return (bool) $this->token;
    }

    public function configured(): bool
    {
        return $this->hasKey();
    }

    /** Token de homologação (sbx_): nada é cobrado e só o celular verificado da conta recebe de verdade. */
    public function sandbox(): bool
    {
        return str_starts_with((string) $this->token, 'sbx_');
    }

    public function longSms(): bool
    {
        return $this->longSms;
    }

    public function maxChars(): ?int
    {
        return $this->longSms ? null : self::MAX_CHARS;
    }

    public function supportsLookup(): bool
    {
        return true;
    }

    /**
     * Chama a API e devolve o JSON da resposta (null quando não é JSON). Toda falha vira SmsException com mensagem
     * clara, sem o token, o texto, o código nem o número inteiro, e com o desfecho certo para a fila.
     */
    protected function call(string $method, string $uri, array $data = [], array $headers = [], array $timeouts = self::TIMEOUTS): mixed
    {
        if (! $this->token) {
            throw new SmsException('Informe o token da SMS Mais em Superadmin › SMS › Conexão.');
        }
        try {
            $res = Http::baseUrl(self::BASE_URL)->acceptJson()->asJson()->connectTimeout($timeouts[0])->timeout($timeouts[1])
                ->withToken($this->token)->withHeaders($headers + ['User-Agent' => 'ODSign'])
                ->{$method}($uri, $data);
        } catch (ConnectionException $e) {
            throw SmsException::connection(self::NAME, $e);
        }
        if (! $res->successful()) {
            $status = $res->status();

            throw new SmsException(self::NAME.': '.$this->hide($this->errorMessage($res)), $status, SmsException::outcomeFor($status), SmsException::pauseFor($status), self::errorCode($res) ?: null);
        }

        return $res->json();
    }

    /** Primeiro objeto da resposta: a API responde com um objeto ou uma lista de itens. */
    protected static function first(mixed $json): ?array
    {
        if (! is_array($json)) {
            return null;
        }
        $item = array_is_list($json) ? ($json[0] ?? null) : $json;

        return is_array($item) ? $item : null;
    }

    /** Código do erro na resposta (invalid_number, insufficient_balance...); vazio quando ela não traz. */
    protected static function errorCode(Response $res): string
    {
        $item = self::first($res->json()) ?? [];
        $code = collect(['error', 'status'])->map(fn ($k) => $item[$k] ?? null)->first(fn ($v) => is_string($v) && $v !== '');

        return strtolower((string) $code);
    }

    protected function errorMessage(Response $res): string
    {
        $item = self::first($res->json()) ?? [];
        $code = self::errorCode($res);
        $parts = [];
        if ($code !== '') {
            $parts[] = self::ERRORS[$code] ?? $code;
        }
        foreach (['detail', 'message'] as $k) {
            if (is_string($item[$k] ?? null) && trim($item[$k]) !== '' && ! in_array(trim($item[$k]), $parts, true)) {
                $parts[] = trim($item[$k]);
            }
        }
        if (! $parts && ! $res->json() && trim($res->body()) !== '' && strlen($res->body()) <= 200 && ! str_contains($res->body(), '<')) {
            $parts[] = trim($res->body()); // texto simples (ex.: "Messages not found")
        }
        $status = $res->status();
        $hint = match (true) {
            $status === 401 => 'token inválido ou ausente (HTTP 401)',
            $status === 402 => 'saldo insuficiente (HTTP 402)',
            $status === 403 => 'acesso negado para este token (HTTP 403)',
            $status === 404 => 'não encontrado (HTTP 404)',
            $status === 422 => 'mensagem recusada (HTTP 422)',
            $status === 429 => 'limite de requisições atingido; tente novamente em instantes (HTTP 429)',
            $status >= 500 => 'serviço indisponível no momento (HTTP '.$status.')',
            default => 'HTTP '.$status,
        };
        $msg = implode(' ', $parts);

        return $msg !== '' ? rtrim($msg, '.').' ('.$hint.').' : ucfirst($hint).'.';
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

    /**
     * Envia um SMS pelo lote (POST /send) com o identificador do ODSign como ext_id: repetido, a SMS Mais não
     * duplica (o mesmo identificador vai em Idempotency-Key). Situação "não enviado" na resposta vira recusa; uma
     * resposta que não dá para interpretar fica em dúvida (pode ter sido aceita). $tag, a ação, diz se é um código.
     */
    public function send(string $to, string $text, string $tag, string $reference): array
    {
        $digits = (string) preg_replace('/\D+/', '', $to);
        $this->protect($text, $digits);
        $json = $this->call('post', '/send', ['messages' => [[
            'id' => $reference,
            'destinations' => [['to' => $digits]],
            'msg' => $text,
        ]]], ['Idempotency-Key' => $reference], in_array($tag, SmsCodes::PURPOSES, true) ? self::CODE_TIMEOUTS : self::TIMEOUTS);
        if (is_array($json) && $json === []) {
            throw new SmsException(self::NAME.': a mensagem não foi registrada (resposta vazia).', 200);
        }
        $item = self::first($json);
        if (is_array($item['messages'] ?? null)) {
            $item = self::first($item['messages']); // envelope {"messages": [...]}
        }
        $status = is_string($item['status'] ?? null) ? strtolower($item['status']) : null;
        if ($status !== null && in_array($status, self::NOT_SENT, true)) {
            $why = self::ERRORS[$status].(is_string($item['message'] ?? null) && $item['message'] !== '' ? ' ('.$this->hide($item['message']).')' : '');

            throw new SmsException(self::NAME.': '.$why, 200, in_array($status, ['busy', 'error'], true) ? SmsException::UNAVAILABLE : SmsException::REJECTED, reason: $status);
        }
        $id = $item['id'] ?? null;
        if (! is_array($item) || ($status === null && ! is_scalar($id) && ($item['sucesso'] ?? $item['success'] ?? null) !== true)) {
            throw new SmsException(self::NAME.': resposta inesperada ao envio; não dá para saber se o SMS foi aceito.', 200, SmsException::UNCERTAIN, SmsProviders::PAUSE_SHORT);
        }
        $held = $status === 'held_no_balance';

        return [
            'request_id' => is_scalar($id) && (string) $id !== '' ? (string) $id : null,
            'note' => $held ? 'Retido pela SMS Mais por falta de saldo: sai na próxima recarga.' : null,
            'pause' => $held ? SmsProviders::PAUSE_LONG : null,
        ];
    }

    /** @return array{balance: float|null, price: float|null, sms: int|null, sandbox: bool} saldo em R$ */
    public function account(): array
    {
        $data = self::first($this->call('get', '/saldo'));
        $data = is_array($data['data'] ?? null) ? $data['data'] : ($data ?? []);
        $sms = $data['sms_equivalente'] ?? $data['saldo_sms'] ?? null;

        return [
            'balance' => is_numeric($data['saldo'] ?? null) ? (float) $data['saldo'] : null,
            'price' => is_numeric($data['preco_sms_atual'] ?? null) ? (float) $data['preco_sms_atual'] : null,
            'sms' => is_numeric($sms) ? (int) $sms : null,
            'sandbox' => $this->sandbox(),
        ];
    }

    public function lookup(string $reference): ?array
    {
        try {
            $row = self::first($this->call('get', '/status', ['ext_id' => $reference], timeouts: self::CODE_TIMEOUTS));
        } catch (SmsException $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
        }
        if (! $row) {
            // Só o 404 diz que a SMS Mais não recebeu: resposta 200 vazia ou estranha não autoriza um novo envio, que
            // poderia sair em dobro. Continua sem confirmação até a próxima consulta.
            throw new SmsException(self::NAME.': resposta inesperada à consulta da situação; não dá para saber se o SMS foi recebido.', 200, SmsException::UNCERTAIN);
        }
        $status = is_string($row['entrega'] ?? null) ? $row['entrega'] : '';

        return ['status' => $status, 'sent_at' => is_string($row['data'] ?? null) ? $row['data'] : null];
    }

    /**
     * Respostas (MO) recebidas depois de $sinceId (cursor: use last_id na próxima chamada).
     *
     * @return array{last_id: int, items: list<array{reference: string|null, from: string, text: string, at: string|null}>}
     */
    public function replies(int $sinceId, int $limit = 200): array
    {
        $json = $this->call('get', '/buscar_respostas', ['desde_id' => $sinceId, 'limit' => $limit]);
        $items = [];
        $last = $sinceId;
        foreach ((array) ($json['respostas'] ?? []) as $r) {
            if (! is_array($r) || ! is_string($r['resposta'] ?? null)) {
                continue;
            }
            $last = max($last, (int) ($r['id'] ?? 0));
            $ref = $r['mensagem_respondida']['ext_id'] ?? null;
            $items[] = ['reference' => is_string($ref) ? $ref : null, 'from' => (string) ($r['destinatario'] ?? ''), 'text' => $r['resposta'], 'at' => is_string($r['recebida_em'] ?? null) ? $r['recebida_em'] : null];
        }

        return ['last_id' => max($last, (int) ($json['ultimo_id'] ?? 0)), 'items' => $items];
    }

    /**
     * Eventos do webhook de entrega (lista de {externalid, delivery, data, data_entrega}; voz usa "entrega"): `at` é a hora da
     * situação e `sent_at`, a da saída para a operadora.
     *
     * @return list<array{reference: string, status: string, at: string|null, sent_at: string|null}>
     */
    public static function events(array $payload): array
    {
        $events = [];
        foreach (array_is_list($payload) ? $payload : [$payload] as $e) {
            $ref = is_array($e) ? ($e['externalid'] ?? $e['externalId'] ?? $e['ext_id'] ?? null) : null;
            $status = is_array($e) ? ($e['delivery'] ?? $e['entrega'] ?? $e['status'] ?? null) : null;
            if (is_scalar($ref) && (string) $ref !== '' && is_string($status) && $status !== '') {
                $time = fn (string $field) => is_string($e[$field] ?? null) && $e[$field] !== '' ? $e[$field] : null;
                $events[] = ['reference' => (string) $ref, 'status' => $status, 'at' => $time('data_entrega'), 'sent_at' => $time('data')];
            }
        }

        return $events;
    }

    /** Data da SMS Mais (America/Sao_Paulo, "Y-m-d H:i:s") em UTC; inválida ou vazia: agora. */
    public static function time(?string $value): Carbon
    {
        try {
            return $value ? Carbon::parse($value, 'America/Sao_Paulo')->utc() : now();
        } catch (\Throwable) {
            return now();
        }
    }
}
