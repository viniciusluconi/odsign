<?php

namespace App\Services\WhatsApp;

use App\Support\Phone;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente mínimo da Graph API para a Cloud API do WhatsApp (uma conta WhatsApp Business da plataforma).
 * Autenticação por token permanente de usuário do sistema (Bearer). Toda falha vira MetaApiException
 * com mensagem clara, sem o token.
 */
class MetaClient
{
    public const BASE_URL = 'https://graph.facebook.com';

    /** Versão mais recente da Graph API (v27.0, de 04/11/2026); v21.0 é a mais antiga ainda aceita (até 21/01/2027). */
    public const DEFAULT_VERSION = 'v27.0';

    /** whatsapp_business_manager_messaging_limit substitui messaging_limit_tier (obsoleto desde a v24: limite por portfólio). */
    public const PHONE_FIELDS = 'id,display_phone_number,verified_name,quality_rating,code_verification_status,name_status,status,platform_type,throughput,account_mode,whatsapp_business_manager_messaging_limit,is_official_business_account,health_status,webhook_configuration';

    public const ACCOUNT_FIELDS = 'id,name,status,currency,timezone_id,message_template_namespace,account_review_status,business_verification_status,ownership_type,health_status,whatsapp_business_manager_messaging_limit';

    /**
     * Campos do webhook que o app assina (configuração automática em Superadmin › WhatsApp); "messages" traz a situação
     * das mensagens enviadas e, da assinatura pelo WhatsApp, só o clique nos botões e a resposta do Flow (o resto é
     * descartado sem ser lido).
     */
    public const WEBHOOK_FIELDS = ['messages', 'message_template_status_update', 'message_template_quality_update', 'template_category_update', 'phone_number_quality_update', 'phone_number_name_update', 'account_update', 'account_review_update', 'business_capability_update'];

    public const TEMPLATE_FIELDS = 'id,name,language,status,category,parameter_format,components,quality_score,rejected_reason,previous_category';

    public function __construct(
        protected ?string $token = null,
        protected ?string $wabaId = null,
        protected ?string $phoneNumberId = null,
        protected ?string $version = null,
        protected ?string $appId = null,
        protected ?string $appSecret = null,
    ) {}

    /** @param  array<string, mixed>  $c  credenciais da integração (ou config services.whatsapp) */
    public static function fromCredentials(array $c): self
    {
        $v = fn (string $k) => ($s = trim((string) ($c[$k] ?? ''))) === '' ? null : $s;

        return new self($v('token'), $v('waba_id'), $v('phone_number_id'), $v('api_version'), $v('app_id'), $v('app_secret'));
    }

    public function configured(): bool
    {
        return (bool) ($this->token && $this->wabaId && $this->phoneNumberId);
    }

    public function version(): string
    {
        $v = (string) $this->version;

        return preg_match('/^v\d{2,3}\.0$/', $v) ? $v : self::DEFAULT_VERSION;
    }

    public function phoneNumberId(): ?string
    {
        return $this->phoneNumberId;
    }

    /** $json: corpo em JSON (sem ele, o envio de arquivo escolhe o formato: o Content-Type do JSON estraga o multipart). */
    protected function http(bool $json = true): PendingRequest
    {
        if (! $this->token) {
            throw new MetaApiException('Informe o token de acesso da Meta.');
        }

        $http = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson();
        $http = ($json ? $http->asJson() : $http)
            ->connectTimeout(10)->timeout(20)->withToken($this->token)->withHeaders(['User-Agent' => 'ODSign']);

        // Com o segredo do app, toda chamada leva a prova do token (exigida quando o app ativa "Require App Secret").
        return $this->appSecret ? $http->withQueryParameters(['appsecret_proof' => hash_hmac('sha256', $this->token, $this->appSecret)]) : $http;
    }

    /**
     * @param  array<string, mixed>  $query  parâmetros na URL (o Guzzle descarta query string escrita direto no caminho)
     * @return array<string, mixed>
     */
    protected function call(string $method, string $uri, array $data = [], array $query = []): array
    {
        $sending = $method === 'post' && str_ends_with($uri, '/messages');
        try {
            $http = $this->http();
            if ($query) {
                $http->withQueryParameters($query);
            }
            $res = $data === [] && $method !== 'get' ? $http->{$method}($uri) : $http->{$method}($uri, $data);
        } catch (ConnectionException $e) {
            // Conexão que nem abriu: nada chegou à Meta. Depois dela, a mensagem pode ter saído.
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.', unconfirmed: $sending && ! $e->getPrevious() instanceof ConnectException);
        }
        if (! $res->successful()) {
            throw $this->error($res, $sending);
        }
        $json = $res->json();

        return is_array($json) ? $json : [];
    }

    /** @param  bool  $sending  envio de mensagem: num gateway sem resposta, ela pode ter saído */
    protected function error(Response $res, bool $sending = false): MetaApiException
    {
        $e = $res->json('error');
        $code = is_array($e) && isset($e['code']) ? (int) $e['code'] : null;
        $sub = is_array($e) && isset($e['error_subcode']) ? (int) $e['error_subcode'] : null;
        $details = is_array($e) ? ($e['error_data']['details'] ?? null) : null;
        $text = is_array($e) ? (string) ($e['error_user_msg'] ?? $e['message'] ?? '') : '';
        if ($text === '') {
            $text = match (true) {
                $res->status() === 401 => 'não autorizado (HTTP 401)',
                $res->status() >= 500 => 'Graph API indisponível (HTTP '.$res->status().')',
                default => 'HTTP '.$res->status(),
            };
        }

        return new MetaApiException($this->hide(MetaApiException::describe($code, $text, is_string($details) ? $details : null, $sub)), $code, $sub, is_string($details) ? $details : null, $res->status(), $sending && in_array($res->status(), [504, 520, 524], true));
    }

    protected function hide(string $text): string
    {
        foreach (array_filter([$this->token, $this->appSecret]) as $secret) {
            $text = str_replace($secret, '••••', $text);
        }

        return $text;
    }

    protected function waba(): string
    {
        return $this->wabaId ?: throw new MetaApiException('Informe o ID da conta WhatsApp Business (WABA).');
    }

    protected function phone(): string
    {
        return $this->phoneNumberId ?: throw new MetaApiException('Escolha o número que envia as mensagens (ID do número).');
    }

    // ---------------------------------------------------------------- conta e números

    /** @return array<string, mixed> */
    public function account(): array
    {
        try {
            return $this->call('get', $this->waba(), ['fields' => self::ACCOUNT_FIELDS]);
        } catch (MetaApiException $e) {
            if ($e->metaCode !== 100) {
                throw $e;
            }

            return $this->call('get', $this->waba(), ['fields' => 'id,name,currency,timezone_id,message_template_namespace,account_review_status']);
        }
    }

    /** @return list<array<string, mixed>> */
    public function phoneNumbers(): array
    {
        try {
            $res = $this->call('get', $this->waba().'/phone_numbers', ['fields' => self::PHONE_FIELDS, 'limit' => 50]);
        } catch (MetaApiException $e) {
            if ($e->metaCode !== 100) {
                throw $e;
            }
            // Campo não disponível nesta versão da API: repete só com os essenciais.
            $res = $this->call('get', $this->waba().'/phone_numbers', ['fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,status', 'limit' => 50]);
        }

        return array_values($res['data'] ?? []);
    }

    /** @return list<array<string, mixed>> */
    public function subscribedApps(): array
    {
        return array_values($this->call('get', $this->waba().'/subscribed_apps')['data'] ?? []);
    }

    /** Inscreve o app (dono do token) para receber os webhooks desta conta WhatsApp Business (idempotente). */
    public function subscribeApp(): void
    {
        $this->call('post', $this->waba().'/subscribed_apps');
    }

    /**
     * Tira o desvio do webhook do número escolhido, que volta a usar o endereço do app. Outro sistema ligado ao mesmo
     * número pode pôr o endereço dele no número, e a situação dos envios deixa de chegar aqui.
     * Devolve o endereço que foi tirado, ou null quando não havia desvio.
     */
    public function clearNumberOverride(string $ownUrl): ?string
    {
        $url = $this->call('get', $this->phone(), ['fields' => 'webhook_configuration'])['webhook_configuration']['phone_number'] ?? null;
        if (! is_string($url) || $url === '' || $url === $ownUrl) {
            return null;
        }
        $this->call('post', $this->phone(), ['webhook_configuration' => ['override_callback_uri' => '']]);

        return $url;
    }

    /**
     * Endereço, token de verificação e campos do webhook no nível do app (o mesmo que App Dashboard › WhatsApp ›
     * Configuração). Usa o token do app (ID|segredo); a Meta confere o endereço na hora com um GET.
     * Eventos de modelos e da conta sempre vão para este endereço (o override por conta vale só para mensagens).
     */
    public function subscribeAppWebhook(string $callbackUrl, string $verifyToken): void
    {
        if (! $this->appId || ! $this->appSecret) {
            throw new MetaApiException('Informe o ID e o segredo do app da Meta para configurar o webhook automaticamente.');
        }
        try {
            $res = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson()->asForm()->connectTimeout(10)->timeout(30)
                ->post($this->appId.'/subscriptions', [
                    'object' => 'whatsapp_business_account',
                    'callback_url' => $callbackUrl,
                    'verify_token' => $verifyToken,
                    'fields' => implode(',', self::WEBHOOK_FIELDS),
                    'access_token' => $this->appId.'|'.$this->appSecret,
                ]);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
    }

    /**
     * Situação do token (validade, expiração e permissões) pelo debug_token com o token do app.
     *
     * @return array{valid: bool, expires_at: int|null, type: string|null, scopes: list<string>, app_id: string|null, app_name: string|null}|null null sem ID/segredo do app
     */
    public function debugToken(): ?array
    {
        if (! $this->appId || ! $this->appSecret || ! $this->token) {
            return null;
        }
        try {
            $res = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson()->connectTimeout(10)->timeout(20)
                ->get('debug_token', ['input_token' => $this->token, 'access_token' => $this->appId.'|'.$this->appSecret]);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $d = (array) $res->json('data', []);

        return [
            'valid' => (bool) ($d['is_valid'] ?? false),
            'expires_at' => isset($d['expires_at']) ? (int) $d['expires_at'] : null, // 0 = nunca expira
            'type' => isset($d['type']) ? (string) $d['type'] : null,
            'scopes' => array_values(array_map('strval', (array) ($d['scopes'] ?? []))),
            'app_id' => isset($d['app_id']) ? (string) $d['app_id'] : null,
            'app_name' => isset($d['application']) ? (string) $d['application'] : null,
        ];
    }

    /** Registra o número na Cloud API (PIN de 6 dígitos da confirmação em duas etapas). */
    public function registerNumber(string $phoneNumberId, string $pin): void
    {
        $this->call('post', $phoneNumberId.'/register', ['messaging_product' => 'whatsapp', 'pin' => $pin]);
    }

    // ---------------------------------------------------------------- modelos

    /** @return list<array<string, mixed>> todos os modelos da conta (todas as páginas) */
    public function templates(): array
    {
        $all = [];
        $after = null;
        for ($page = 0; $page < 50; $page++) {
            $res = $this->call('get', $this->waba().'/message_templates', array_filter(['fields' => self::TEMPLATE_FIELDS, 'limit' => 100, 'after' => $after]));
            array_push($all, ...array_values($res['data'] ?? []));
            $after = $res['paging']['cursors']['after'] ?? null;
            if (! $after || empty($res['paging']['next'])) {
                break;
            }
        }

        return $all;
    }

    /** @return array<string, mixed> */
    public function template(string $id): array
    {
        return $this->call('get', $id, ['fields' => self::TEMPLATE_FIELDS]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> {id, status, category}
     */
    public function createTemplate(array $payload): array
    {
        return $this->call('post', $this->waba().'/message_templates', $payload);
    }

    /**
     * Edita um modelo (só components; nome, idioma e categoria de aprovado não mudam). Aprovado: até 1 vez a cada
     * 24 h e 10 a cada 30 dias; recusado ou pausado: sem limite. Toda edição volta para análise.
     *
     * @param  array<string, mixed>  $payload
     */
    public function editTemplate(string $id, array $payload): void
    {
        $this->call('post', $id, $payload);
    }

    /** Exclui o modelo no idioma informado (hsm_id) ou, sem id, em todos os idiomas. */
    public function deleteTemplate(string $name, ?string $id = null): void
    {
        $this->call('delete', $this->waba().'/message_templates', [], array_filter(['name' => $name, 'hsm_id' => $id]));
    }

    // ---------------------------------------------------------------- Flows

    /** @return list<array<string, mixed>> Flows da conta (id, name, status: DRAFT, PUBLISHED, DEPRECATED, BLOCKED, THROTTLED) */
    public function flows(): array
    {
        return array_values($this->call('get', $this->waba().'/flows', ['fields' => 'id,name,status', 'limit' => 100])['data'] ?? []);
    }

    /**
     * Cria um Flow com o JSON e, com $publish, já o publica (POST /{waba}/flows). Erros de validação do JSON viram
     * MetaApiException com a primeira mensagem da Meta.
     *
     * @param  list<string>  $categories
     * @return string ID do Flow
     */
    public function createFlow(string $name, array $categories, string $flowJson, bool $publish = true): string
    {
        $res = $this->call('post', $this->waba().'/flows', ['name' => $name, 'categories' => $categories, 'flow_json' => $flowJson, 'publish' => $publish]);
        $errors = array_values(array_filter((array) ($res['validation_errors'] ?? []), 'is_array'));
        if ($errors) {
            throw new MetaApiException('Meta: o Flow não passou na validação ('.mb_substr((string) ($errors[0]['message'] ?? $errors[0]['error'] ?? 'erro no JSON'), 0, 300).').');
        }
        $id = (string) ($res['id'] ?? '');

        return $id !== '' ? $id : throw new MetaApiException('Meta: a criação do Flow não devolveu o ID.');
    }

    /** Publica um Flow em rascunho (depois de publicado, o JSON não muda mais). */
    public function publishFlow(string $id): void
    {
        $this->call('post', $id.'/publish');
    }

    // ---------------------------------------------------------------- envio

    /**
     * Envia um modelo aprovado. Devolve {contacts: [{input, wa_id}], messages: [{id, message_status?}]}. O número vai
     * sempre com "+" (sem ele a Meta completa com o código de país do número da plataforma); celular brasileiro vai sem
     * o 9 inicial (Phone::whatsapp), e o gravado e exibido continua com o 9.
     *
     * @param  list<array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public function sendTemplate(string $to, string $name, string $language, array $components = [], ?string $callbackData = null): array
    {
        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($components) {
            $template['components'] = $components;
        }

        return $this->send(array_filter([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '+'.Phone::whatsapp($to),
            'type' => 'template',
            'template' => $template,
            'biz_opaque_callback_data' => $callbackData, // devolvido nos webhooks de status (até 512 caracteres)
        ], fn ($v) => $v !== null));
    }

    /**
     * Mensagem de sessão (fora de modelo), só dentro da janela de 24 h aberta por uma mensagem da pessoa: hoje, a
     * assinatura pelo WhatsApp (Flow de confirmação, botões de motivo da recusa e respostas curtas). $message traz o tipo e
     * o conteúdo ({type: interactive, interactive: {...}} ou {type: text, text: {body}}); $replyTo cita a mensagem dela.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    public function sendMessage(string $to, array $message, ?string $callbackData = null, ?string $replyTo = null): array
    {
        return $this->send(array_filter([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '+'.Phone::whatsapp($to),
            'context' => $replyTo ? ['message_id' => $replyTo] : null,
            'biz_opaque_callback_data' => $callbackData,
        ], fn ($v) => $v !== null) + $message);
    }

    /**
     * Envia e confere se a Meta devolveu o ID da mensagem: numa resposta 200 vazia ou de um intermediário no caminho, ela pode
     * ter saído ou não, como na falta de resposta.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    protected function send(array $message): array
    {
        $res = $this->call('post', $this->phone().'/messages', $message);
        $id = $res['messages'][0]['id'] ?? null;

        return is_string($id) && $id !== '' ? $res : throw new MetaApiException('Meta: a resposta do envio veio sem o ID da mensagem, que pode ter saído.', unconfirmed: true);
    }

    // ---------------------------------------------------------------- mídia

    /**
     * Sobe um arquivo para o número (POST /{phone-number-id}/media) e devolve o ID da mídia, usado no cabeçalho de
     * documento do modelo. A Meta guarda o arquivo por 30 dias; documentos vão até 100 MB.
     */
    public function uploadMedia(string $bytes, string $mime, string $filename): string
    {
        try {
            // Sem asJson(): o Content-Type "application/json" ficava no multipart e a Meta não lia os campos ("The
            // parameter messaging_product is required", 11/12/2026), e o pedido com o PDF caía para o convite com link.
            $res = $this->http(json: false)->asMultipart()->timeout(120)
                ->attach('file', $bytes, $filename, ['Content-Type' => $mime])
                ->post($this->phone().'/media', ['messaging_product' => 'whatsapp', 'type' => $mime]);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $id = $res->json('id');

        return is_string($id) && $id !== '' ? $id : throw new MetaApiException('Meta: o envio do arquivo não devolveu o ID da mídia.');
    }

    /**
     * Baixa uma mídia recebida (a foto do documento enviada pelo Flow): GET /{media-id} dá o endereço temporário (5 min) e
     * o arquivo vem dele, com o mesmo token. Devolve os bytes e o tipo; recusa acima de $maxBytes.
     *
     * @return array{bytes: string, mime: string}
     */
    public function downloadMedia(string $id, int $maxBytes = 20 * 1024 * 1024): array
    {
        if (! preg_match('/^\d{5,40}$/', $id)) {
            throw new MetaApiException('Meta: identificador de mídia inválido.');
        }
        $info = $this->call('get', $id);
        $url = (string) ($info['url'] ?? '');
        if (! str_starts_with($url, 'https://') || (int) ($info['file_size'] ?? 0) > $maxBytes) {
            throw new MetaApiException('Meta: a mídia não está disponível para download.');
        }
        try {
            // Sem appsecret_proof: o endereço vem assinado pela Meta e não aceita parâmetros a mais.
            $res = Http::withToken((string) $this->token)->withHeaders(['User-Agent' => 'ODSign'])->connectTimeout(10)->timeout(60)->get($url);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful() || strlen($res->body()) > $maxBytes) {
            throw new MetaApiException('Meta: não foi possível baixar a mídia (HTTP '.$res->status().').');
        }

        return ['bytes' => $res->body(), 'mime' => (string) ($info['mime_type'] ?? $res->header('Content-Type'))];
    }

    /**
     * Exemplo de arquivo para a aprovação de um modelo com documento no cabeçalho (Resumable Upload API): abre a sessão
     * no app (POST /{app-id}/uploads) e envia o arquivo; devolve o identificador (header_handle) do exemplo.
     */
    public function uploadExample(string $bytes, string $mime, string $filename): string
    {
        if (! $this->appId) {
            throw new MetaApiException('Informe o ID do app da Meta para enviar o exemplo do documento do modelo.');
        }
        $session = $this->call('post', $this->appId.'/uploads', [], ['file_name' => $filename, 'file_length' => strlen($bytes), 'file_type' => $mime]);
        $id = (string) ($session['id'] ?? '');
        if ($id === '') {
            throw new MetaApiException('Meta: a sessão de envio do exemplo não foi aberta.');
        }
        try {
            // O envio do arquivo usa "OAuth", não "Bearer" (documentação da Resumable Upload API).
            $res = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson()->connectTimeout(10)->timeout(120)
                ->withHeaders(['Authorization' => 'OAuth '.$this->token, 'file_offset' => '0', 'User-Agent' => 'ODSign'])
                ->withBody($bytes, $mime)->post($id);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $handle = $res->json('h');

        return is_string($handle) && $handle !== '' ? $handle : throw new MetaApiException('Meta: o envio do exemplo não devolveu o identificador do arquivo.');
    }

    // ---------------------------------------------------------------- webhook

    /** Confere o cabeçalho X-Hub-Signature-256 (HMAC-SHA256 do corpo com o segredo do app). */
    public static function validSignature(string $body, ?string $header, ?string $appSecret): bool
    {
        if (! $appSecret || ! $header || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $body, $appSecret), $header);
    }
}
