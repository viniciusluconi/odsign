<?php

namespace App\Services\WhatsApp\Qr;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP do WAHA (WhatsApp HTTP API, motor GOWS), na rede interna do Docker. Só o que o ODSign usa: a sessão do
 * número da plataforma, o QR Code ou o código de pareamento, o envio de texto e de PDF e os limites do número
 * (bloqueio temporário e cota). Nada de ler conversas: os eventos de mensagens recebidas nem são assinados.
 */
class WahaClient
{
    /** Eventos do webhook: só a situação da sessão e a das nossas mensagens (nunca "message", o que chega ao número). */
    public const EVENTS = ['session.status', 'message.ack'];

    /**
     * O que o motor GOWS não guarda no volume da sessão (WAHA › Sessions › GOWS): cada opção que falta vale como ligada, e
     * desligar todas funciona desde a versão 2026.8.1. O envio, a situação das mensagens e a conferência do número não dependem
     * disso.
     */
    public const STORAGE_OFF = ['messages' => false, 'groups' => false, 'chats' => false, 'labels' => false, 'contacts' => false, 'messageSecrets' => false];

    public function __construct(protected string $url, protected string $key, protected string $session) {}

    public function session(): string
    {
        return $this->session;
    }

    protected function http(int $timeout = 15): PendingRequest
    {
        return Http::baseUrl(rtrim($this->url, '/'))->withHeaders(['X-Api-Key' => $this->key])->acceptJson()->timeout($timeout)->connectTimeout(5);
    }

    /** @return array<string, mixed> */
    protected function call(string $method, string $path, array $data = [], int $timeout = 15): array
    {
        try {
            $res = $this->http($timeout)->{$method}($path, $data);
        } catch (ConnectionException $e) {
            // Conexão que nem abriu: nada chegou ao WAHA. Depois dela, a mensagem pode ter saído.
            throw new WahaException('Sem resposta do WAHA ('.$e->getMessage().').', unconfirmed: str_starts_with($path, '/api/send') && ! $e->getPrevious() instanceof ConnectException);
        }

        return $this->check($res);
    }

    /** @return array<string, mixed> */
    protected function check(Response $res): array
    {
        if ($res->successful()) {
            return (array) ($res->json() ?? []);
        }
        // 4xx: {"error": "..."} ou {"message": "..."}; 500: {"exception": {"message": "server returned error 463"}}.
        $text = $res->json('exception.message') ?? $res->json('error') ?? $res->json('message') ?? $res->body();
        $text = is_string($text) ? $text : (string) json_encode($text);
        // Sessão parada: 422 {"error": "Session status is not as expected...", "status": "STOPPED", "expected": ["WORKING"]}.
        $stopped = $res->status() === 422 && $res->json('expected') !== null;
        $message = match (true) {
            $res->status() === 401 => 'O WAHA recusou a chave da API.',
            $res->status() === 404 => 'Sessão não encontrada no WAHA: conecte o número de novo.',
            $stopped => 'O número não está conectado no WAHA.',
            default => 'WAHA respondeu '.$res->status().': '.mb_substr((string) $text, 0, 200),
        };

        throw new WahaException($message, $res->status(), WahaException::restrictionIn((string) $text), sessionDown: $stopped || $res->status() === 404);
    }

    // ---------------------------------------------------------------- sessão

    /** @return array<string, mixed>|null situação da sessão (null: não existe) */
    public function sessionInfo(): ?array
    {
        try {
            return $this->call('get', '/api/sessions/'.rawurlencode($this->session));
        } catch (WahaException $e) {
            if ($e->status === 404) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Cria a sessão (ou atualiza a configuração da que existe) e inicia. $webhook: o endereço que recebe a situação, assinado
     * com HMAC SHA-512 ($secret).
     *
     * @return array<string, mixed>
     */
    public function start(string $webhook, string $secret): array
    {
        $config = [
            'webhooks' => [[
                'url' => $webhook,
                'events' => self::EVENTS,
                'hmac' => ['key' => $secret],
                'retries' => ['policy' => 'exponential', 'delaySeconds' => 5, 'attempts' => 5],
            ]],
            'gows' => ['storage' => self::STORAGE_OFF],
        ];
        $info = $this->sessionInfo();
        if (! $info) {
            return $this->call('post', '/api/sessions', ['name' => $this->session, 'start' => true, 'config' => $config]);
        }
        // Atualizar a configuração reinicia a sessão no WAHA: só quando ela mudou (reconectar à toa conta contra o número).
        $current = $info['config']['webhooks'][0] ?? [];
        if (($current['url'] ?? null) !== $webhook || ($current['hmac']['key'] ?? null) !== $secret || array_values((array) ($current['events'] ?? [])) !== self::EVENTS || self::storesMessages($info)) {
            $info = $this->call('put', '/api/sessions/'.rawurlencode($this->session), ['config' => $config]);
        }
        if (in_array($info['status'] ?? null, ['STOPPED', 'FAILED'], true)) {
            return $this->call('post', '/api/sessions/'.rawurlencode($this->session).'/start');
        }

        return $this->sessionInfo() ?? $info;
    }

    /**
     * A sessão ainda guarda no WAHA algo do que passa pelo número (STORAGE_OFF)? O que a configuração não diz está ligado.
     *
     * @param  array<string, mixed>  $info  sessionInfo()
     */
    public static function storesMessages(array $info): bool
    {
        $storage = (array) ($info['config']['gows']['storage'] ?? []);
        foreach (array_keys(self::STORAGE_OFF) as $kind) {
            if (($storage[$kind] ?? null) !== false) {
                return true;
            }
        }

        return false;
    }

    /** Desconecta o número (sai do WhatsApp no celular também) e apaga a sessão. */
    public function logout(): void
    {
        try {
            $this->call('post', '/api/sessions/'.rawurlencode($this->session).'/logout');
        } catch (WahaException $e) {
            if ($e->status !== 404) {
                throw $e;
            }
        }
        try {
            $this->call('delete', '/api/sessions/'.rawurlencode($this->session));
        } catch (WahaException $e) {
            if ($e->status !== 404) {
                throw $e;
            }
        }
    }

    /** QR Code atual em PNG (data URI). Muda a cada ~20 s enquanto a sessão está em SCAN_QR_CODE. */
    public function qr(): string
    {
        $res = $this->call('get', '/api/'.rawurlencode($this->session).'/auth/qr?format=image');
        $data = (string) ($res['data'] ?? '');
        if ($data === '') {
            throw new WahaException('O WAHA não devolveu o QR Code.');
        }

        return 'data:'.($res['mimetype'] ?? 'image/png').';base64,'.$data;
    }

    /** Código de 8 caracteres para parear pelo número (WhatsApp › Dispositivos conectados › Conectar com número). */
    public function requestCode(string $phone): string
    {
        $res = $this->call('post', '/api/'.rawurlencode($this->session).'/auth/request-code', ['phoneNumber' => $phone]);

        return (string) ($res['code'] ?? throw new WahaException('O WAHA não devolveu o código de pareamento.'));
    }

    /** @return array{isActive?: bool, timeEnforcementEnds?: int|null}|null bloqueio temporário de contatos novos (463) */
    public function timelock(): ?array
    {
        return $this->optional('/api/sessions/'.rawurlencode($this->session).'/timelock');
    }

    /** @return array{cappingStatus?: string, totalQuota?: int, usedQuota?: int, cycleEnd?: int}|null cota do número (475) */
    public function capping(): ?array
    {
        return $this->optional('/api/sessions/'.rawurlencode($this->session).'/capping');
    }

    /** Leitura que nem toda versão do motor tem: sem ela, null (o envio segue só com o que o erro disser). */
    protected function optional(string $path): ?array
    {
        try {
            return $this->call('get', $path, [], 8);
        } catch (WahaException $e) {
            // A chave recusada é problema de configuração; o resto (rota que o motor não tem, consulta que esgotou o
            // tempo no WhatsApp) só deixa a leitura em branco.
            if ($e->status === 401) {
                throw $e;
            }

            return null;
        }
    }

    // ---------------------------------------------------------------- envio

    /**
     * Conversa do celular no WhatsApp (o número com ou sem o 9º dígito, como o WhatsApp tem): null só quando o WAHA diz que
     * o número não tem WhatsApp. $phone: só dígitos, com o 55.
     */
    public function chatId(string $phone): ?string
    {
        $res = $this->call('get', '/api/contacts/check-exists', ['phone' => $phone, 'session' => $this->session]);
        if (! isset($res['numberExists'])) {
            throw new WahaException('O WAHA respondeu sem dizer se o número tem WhatsApp.');
        }
        if (! $res['numberExists']) {
            return null;
        }

        return (string) (($res['pn'] ?? null) ?: ($res['chatId'] ?? '')) ?: null;
    }

    /** @return string ID da mensagem no WhatsApp */
    public function sendText(string $chatId, string $text): string
    {
        return $this->messageId($this->call('post', '/api/sendText', ['session' => $this->session, 'chatId' => $chatId, 'text' => $text, 'linkPreview' => false], 30));
    }

    /** PDF com a legenda (base64; até ~16 MB). @return string ID da mensagem */
    public function sendFile(string $chatId, string $bytes, string $filename, string $caption, string $mimetype = 'application/pdf'): string
    {
        return $this->messageId($this->call('post', '/api/sendFile', [
            'session' => $this->session, 'chatId' => $chatId, 'caption' => $caption,
            'file' => ['mimetype' => $mimetype, 'filename' => $filename, 'data' => base64_encode($bytes)],
        ], 60));
    }

    /** "Digitando..." por um instante antes de um aviso (como faz quem escreve de verdade). */
    public function typing(string $chatId, bool $on): void
    {
        try {
            $this->call('post', $on ? '/api/startTyping' : '/api/stopTyping', ['session' => $this->session, 'chatId' => $chatId], 5);
        } catch (WahaException) {
            // Só um detalhe de presença: nunca impede o envio.
        }
    }

    /**
     * ID da mensagem na resposta do envio, que muda de motor para motor ("true_<conversa>_<id>", {id: {_serialized}},
     * {key: {id}}): fica só a parte final, a mesma que volta no message.ack. Numa resposta sem ele, vazia ou de um
     * intermediário no caminho, a mensagem pode ter saído ou não, como na falta de resposta.
     */
    protected function messageId(array $res): string
    {
        $raw = $res['id'] ?? $res['key']['id'] ?? $res['message']['id'] ?? null;
        if (is_array($raw)) {
            $raw = $raw['_serialized'] ?? $raw['id'] ?? null;
        }
        $id = is_string($raw) ? self::shortId($raw) : '';

        return $id !== '' ? $id : throw new WahaException('A resposta do WAHA veio sem o ID da mensagem, que pode ter saído.', unconfirmed: true);
    }

    public static function shortId(string $id): string
    {
        $parts = explode('_', $id);

        return (string) end($parts);
    }
}
