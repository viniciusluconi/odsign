<?php

namespace App\Services\WhatsApp;

use App\Support\Phone;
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
    public const PHONE_FIELDS = 'id,display_phone_number,verified_name,quality_rating,code_verification_status,name_status,status,platform_type,throughput,account_mode,whatsapp_business_manager_messaging_limit,is_official_business_account,health_status';

    public const ACCOUNT_FIELDS = 'id,name,status,currency,timezone_id,message_template_namespace,account_review_status,business_verification_status,ownership_type,health_status,whatsapp_business_manager_messaging_limit';

    /**
     * Campos do webhook que o app assina (configuração automática em Superadmin › WhatsApp). user_preferences traz o
     * "parar" ou "retomar" das ofertas que a pessoa escolhe no próprio WhatsApp ("Ofertas e anúncios").
     */
    public const WEBHOOK_FIELDS = ['messages', 'message_template_status_update', 'message_template_quality_update', 'template_category_update', 'phone_number_quality_update', 'phone_number_name_update', 'account_update', 'account_review_update', 'business_capability_update', 'user_preferences'];

    public const TEMPLATE_FIELDS = 'id,name,language,status,category,parameter_format,components,quality_score,rejected_reason,previous_category';

    /**
     * BSUID (identificador da pessoa no portfólio, desde abril de 2026): quem ativa nome de usuário no WhatsApp pode
     * chegar sem o número, só com ele. Código do país (2 letras), ponto e até 128 letras e números
     * (US.13491208655302741918); o do portfólio pai leva ENT (US.ENT.11815799212886844830). Vale sempre o valor inteiro.
     */
    public const BSUID_PATTERN = '/^[A-Za-z]{2}\.(?:ENT\.)?[A-Za-z0-9]{1,128}$/';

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

    /** O destino é um BSUID (e não um número de celular)? */
    public static function isBsuid(?string $value): bool
    {
        return $value !== null && preg_match(self::BSUID_PATTERN, $value) === 1;
    }

    /**
     * Destinatário do envio: o número sempre com "+" (sem ele a Meta completa com o código de país do número da
     * plataforma; celular brasileiro vai sem o 9 inicial, Phone::whatsapp, e o gravado e exibido continua com o 9) ou o
     * BSUID em "recipient", sem "to" (com os dois, a Meta usa o "to"). Modelos de autenticação só vão para número
     * (WhatsAppService::deliver confere antes).
     *
     * @return array<string, string>
     */
    protected static function recipient(string $to): array
    {
        return self::isBsuid($to) ? ['recipient' => $to] : ['to' => '+'.Phone::whatsapp($to)];
    }

    public function version(): string
    {
        $v = (string) $this->version;

        return preg_match('/^v\d{2,3}\.0$/', $v) ? $v : self::DEFAULT_VERSION;
    }

    public function wabaId(): ?string
    {
        return $this->wabaId;
    }

    public function phoneNumberId(): ?string
    {
        return $this->phoneNumberId;
    }

    /** $json: corpo em JSON (sem ele, o envio de arquivo monta o multipart). */
    protected function http(bool $json = true): PendingRequest
    {
        if (! $this->token) {
            throw new MetaApiException('Informe o token de acesso da Meta.');
        }

        $http = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson()
            ->connectTimeout(10)->timeout(20)->withToken($this->token)->withHeaders(['User-Agent' => 'ODSign']);
        if ($json) {
            $http->asJson();
        }

        // Com o segredo do app, toda chamada leva a prova do token (exigida quando o app ativa "Require App Secret").
        return $this->appSecret ? $http->withQueryParameters(['appsecret_proof' => hash_hmac('sha256', $this->token, $this->appSecret)]) : $http;
    }

    /**
     * @param  array<string, mixed>  $query  parâmetros na URL (o Guzzle descarta query string escrita direto no caminho)
     * @return array<string, mixed>
     */
    protected function call(string $method, string $uri, array $data = [], array $query = []): array
    {
        try {
            $http = $this->http();
            if ($query) {
                $http->withQueryParameters($query);
            }
            $res = $data === [] && $method !== 'get' ? $http->{$method}($uri) : $http->{$method}($uri, $data);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $json = $res->json();

        return is_array($json) ? $json : [];
    }

    protected function error(Response $res): MetaApiException
    {
        $e = $res->json('error');
        $code = is_array($e) && isset($e['code']) ? (int) $e['code'] : null;
        $sub = is_array($e) && isset($e['error_subcode']) ? (int) $e['error_subcode'] : null;
        $details = is_array($e) ? ($e['error_data']['details'] ?? null) : null;
        $message = is_array($e) ? (string) ($e['error_user_msg'] ?? $e['message'] ?? '') : '';
        // Resumable Upload API responde com debug_info em vez de error.
        if ($message === '' && is_string($res->json('debug_info.message'))) {
            $message = mb_substr((string) $res->json('debug_info.message'), 0, 200);
        }
        if ($message === '') {
            $message = match (true) {
                $res->status() === 401 => 'não autorizado (HTTP 401)',
                $res->status() >= 500 => 'Graph API indisponível (HTTP '.$res->status().')',
                default => 'HTTP '.$res->status(),
            };
        }

        return new MetaApiException($this->hide(MetaApiException::describe($code, $message, is_string($details) ? $details : null, $sub)), $code, $sub, is_string($details) ? $details : null, $res->status());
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
     * @return array{valid: bool, expires_at: int|null, type: string|null, scopes: list<string>, app_id: string|null}|null null sem ID/segredo do app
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

    // ---------------------------------------------------------------- envio

    /**
     * Envia um modelo aprovado. Devolve {contacts: [{input, wa_id}], messages: [{id, message_status?}]} (enviado ao
     * BSUID, contacts traz user_id em vez do wa_id).
     *
     * $to: número ou BSUID (recipient). $phoneNumberId: número que envia (o de relacionamento, por exemplo); sem ele, o
     * número da integração.
     * $marketing: modelo de Marketing vai pela Marketing Messages API (POST /{número}/marketing_messages), que otimiza a
     * entrega e substitui a Cloud API para marketing em 13/10/2027. Enquanto a conta não aceita os termos dela, a Meta
     * entrega pela Cloud API sozinha (product_policy padrão CLOUD_API_FALLBACK).
     *
     * @param  list<array<string, mixed>>  $components
     * @return array<string, mixed>
     */
    public function sendTemplate(string $to, string $name, string $language, array $components = [], ?string $callbackData = null, ?string $phoneNumberId = null, bool $marketing = false): array
    {
        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($components) {
            $template['components'] = $components;
        }

        return $this->call('post', ($phoneNumberId ?: $this->phone()).($marketing ? '/marketing_messages' : '/messages'), array_filter([
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
        ] + self::recipient($to) + [
            'type' => 'template',
            'template' => $template,
            'biz_opaque_callback_data' => $callbackData, // devolvido nos webhooks de status (até 512 caracteres)
        ], fn ($v) => $v !== null));
    }

    /**
     * Texto livre, só dentro da janela de atendimento (24 h depois da última mensagem da pessoa): respostas
     * automáticas aos botões e ao SAIR. Sai pelo número que recebeu a mensagem; $to é o número ou o BSUID.
     *
     * @return array<string, mixed>
     */
    public function sendText(string $to, string $body, ?string $phoneNumberId = null, bool $preview = false): array
    {
        return $this->call('post', ($phoneNumberId ?: $this->phone()).'/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
        ] + self::recipient($to) + [
            'type' => 'text',
            'text' => ['preview_url' => $preview, 'body' => mb_substr($body, 0, 4096)],
        ]);
    }

    /**
     * Arquivo já enviado à Meta (uploadMedia), dentro da janela de atendimento: image, video, audio, document ou
     * sticker. Legenda só em imagem, vídeo e documento (até 1.024 caracteres); o documento leva o nome do arquivo.
     *
     * @return array<string, mixed>
     */
    public function sendMedia(string $to, string $type, string $mediaId, ?string $caption = null, ?string $fileName = null, ?string $phoneNumberId = null): array
    {
        $media = ['id' => $mediaId];
        if ($caption !== null && trim($caption) !== '' && in_array($type, ['image', 'video', 'document'], true)) {
            $media['caption'] = mb_substr($caption, 0, 1024);
        }
        if ($type === 'document' && $fileName) {
            $media['filename'] = mb_substr($fileName, 0, 240);
        }

        return $this->call('post', ($phoneNumberId ?: $this->phone()).'/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
        ] + self::recipient($to) + [
            'type' => $type,
            $type => $media,
        ]);
    }

    /**
     * Marca a mensagem recebida (e as anteriores da conversa) como lida: a pessoa vê os ✓✓ azuis. $typing mostra
     * "digitando…" até a resposta sair (no máximo 25 s).
     */
    public function markRead(string $wamid, ?string $phoneNumberId = null, bool $typing = false): void
    {
        $this->call('post', ($phoneNumberId ?: $this->phone()).'/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $wamid] + ($typing ? ['typing_indicator' => ['type' => 'text']] : []));
    }

    /** Envia o arquivo para a Meta (POST /{número}/media, multipart) e devolve o id da mídia, que vale 30 dias. */
    public function uploadMedia(string $contents, string $mime, string $fileName, ?string $phoneNumberId = null): string
    {
        try {
            $res = $this->http(false)->timeout(90)->attach('file', $contents, $fileName, ['Content-Type' => $mime])
                ->post(($phoneNumberId ?: $this->phone()).'/media', ['messaging_product' => 'whatsapp', 'type' => $mime]);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $id = (string) ($res->json('id') ?? '');

        return $id !== '' ? $id : throw new MetaApiException('Meta: o arquivo foi enviado, mas a Meta não devolveu o identificador.');
    }

    /**
     * Endereço temporário (5 minutos) de uma mídia: as recebidas ficam 7 dias na Meta; as enviadas, 30.
     *
     * @return array{url: string, mime_type: string|null, file_size: int|null}
     */
    public function media(string $mediaId): array
    {
        $res = $this->call('get', rawurlencode($mediaId));
        $url = (string) ($res['url'] ?? '');
        if (! str_starts_with($url, 'https://')) {
            throw new MetaApiException('Meta: o arquivo não está mais disponível (a Meta guarda os recebidos por 7 dias).', null, null, null, 404);
        }

        return ['url' => $url, 'mime_type' => isset($res['mime_type']) ? (string) $res['mime_type'] : null, 'file_size' => isset($res['file_size']) ? (int) $res['file_size'] : null];
    }

    /** Baixa o arquivo do endereço de media() (exige o token; sem o appsecret_proof, que a URL assinada recusa). */
    public function download(string $url, int $maxBytes): string
    {
        if (! str_starts_with($url, 'https://') || ! $this->token) {
            throw new MetaApiException('Meta: endereço do arquivo inválido.', null, null, null, 400);
        }
        try {
            $res = Http::withToken($this->token)->withHeaders(['User-Agent' => 'ODSign'])->connectTimeout(10)->timeout(90)->get($url);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta ao baixar o arquivo (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw new MetaApiException('Meta: não foi possível baixar o arquivo (HTTP '.$res->status().').', null, null, null, $res->status());
        }
        $body = $res->body();
        if (strlen($body) > $maxBytes) {
            throw new MetaApiException('Arquivo grande demais para abrir no Chat.', null, null, null, 413);
        }

        return $body;
    }

    /**
     * Amostra de mídia para criar modelo com imagem no cabeçalho (Resumable Upload API): abre a sessão no app
     * (POST /{app-id}/uploads) e envia os bytes (POST /{sessão} com "Authorization: OAuth" e file_offset 0).
     * Devolve o identificador "h" usado em example.header_handle.
     */
    public function uploadSample(string $contents, string $fileName, string $mime = 'image/png'): string
    {
        if (! $this->appId) {
            throw new MetaApiException('Informe o ID do app da Meta em Superadmin › WhatsApp › Conexão para enviar a imagem do cabeçalho.');
        }
        $session = $this->call('post', $this->appId.'/uploads', [], ['file_name' => $fileName, 'file_length' => strlen($contents), 'file_type' => $mime]);
        $id = (string) ($session['id'] ?? '');
        if ($id === '') {
            throw new MetaApiException('Meta: a sessão de envio da imagem não foi criada.');
        }
        try {
            // A sessão já vem assinada (upload:...?sig=...): nada pode ser acrescentado à URL (nem o appsecret_proof),
            // senão a Meta recusa com "HMAC check failed".
            $res = Http::baseUrl(self::BASE_URL.'/'.$this->version())->acceptJson()->connectTimeout(10)->timeout(60)
                ->withHeaders(['Authorization' => 'OAuth '.$this->token, 'file_offset' => '0', 'User-Agent' => 'ODSign'])
                ->withBody($contents, $mime)->post($id);
        } catch (ConnectionException) {
            throw new MetaApiException('Meta: sem resposta da Graph API (tempo esgotado ou rede indisponível). Tente novamente.');
        }
        if (! $res->successful()) {
            throw $this->error($res);
        }
        $handle = (string) ($res->json('h') ?? '');

        return $handle !== '' ? $handle : throw new MetaApiException('Meta: a imagem foi enviada, mas a Meta não devolveu o identificador.');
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
