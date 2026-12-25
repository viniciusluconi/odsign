<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WebhookTestController;
use App\Jobs\TestTimestampAuthority;
use App\Models\AiReading;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\Setting;
use App\Services\Ai\AiReadings;
use App\Services\Ai\AnthropicReader;
use App\Services\Auth\AppleSignIn;
use App\Services\Auth\GoogleOAuth;
use App\Services\Billing\AsaasClient;
use App\Services\Git\GitRepository;
use App\Services\IntegrationConfigurator;
use App\Services\Links\WebRisk;
use App\Services\Mail\HostingerMailClient;
use App\Services\Mail\MailApiException;
use App\Services\Marketing\ConversionDestinations;
use App\Services\Marketing\ConversionFeeds;
use App\Services\Notifier;
use App\Services\Proofs\Seal\ChainValidator;
use App\Services\Proofs\Seal\SealPolicies;
use App\Services\Proofs\SealService;
use App\Services\Proofs\Timestamp\TimestampAuthority;
use App\Services\Sms\ComteleClient;
use App\Services\Sms\PhoneOtpService;
use App\Services\Sms\SmsMaisClient;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\StorageError;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\Qr\QrConnection;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Cnpj;
use App\Support\Dates;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class IntegrationController extends Controller
{
    /** Campos por integração; os listados em SECRETS são mascarados e só substituídos quando reenviados. */
    public const FIELDS = [
        'asaas' => ['api_key', 'environment', 'webhook_token', 'overdue_days'],
        's3' => ['key', 'secret', 'region', 'bucket', 'endpoint'],
        // E-mail: pela Mail API da Hostinger (o token da caixa, hPanel › E-mails › Agentic mail › API), SMTP ou SES.
        'mail' => ['driver', 'api_token', 'host', 'port', 'username', 'password', 'encryption', 'key', 'secret', 'region', 'from_address', 'from_name'],
        'webhooks' => ['timeout'],
        'github' => ['token'],
        // WhatsApp da plataforma (Cloud API da Meta): exclusivo do Superadmin; contas e usuários não conectam o próprio.
        // login_config_id: a configuração do Login do Facebook para Empresas, da conexão pela tela da Meta (MetaLogin).
        'whatsapp' => ['app_id', 'app_secret', 'waba_id', 'phone_number_id', 'token', 'verify_token', 'api_version', 'login_config_id'],
        // WhatsApp por QR Code (15/12/2026): o WAHA com um número comum, no lugar da Cloud API quando ligado (um método por
        // vez). Configuração, conectar e desconectar em Superadmin › WhatsApp › Conexão (WhatsAppQrController).
        'whatsapp_qr' => ['api_url', 'api_key', 'session', 'webhook_url', 'webhook_secret', 'hourly_limit', 'daily_limit', 'min_interval'],
        // SMS da plataforma (exclusivo do Superadmin): SMS Mais; liga/desliga em Superadmin › SMS.
        'smsmais' => ['token', 'long_sms', 'webhook_token'],
        // Comtele: a reserva dos códigos da conta (PhoneOtpService), pela Rota Premium.
        'comtele' => ['api_key', 'api', 'sender', 'route', 'webhook_token'],
        // Provas do envelope concluído (globais, independentes): carimbo do tempo FreeTSA, com a DigiCert de
        // reserva (sem credenciais), e selo
        // eletrônico ICP-Brasil da operadora (o certificado .pfx/.p12 e a senha ficam no cofre do selo, não aqui).
        'freetsa' => [],
        'digicert' => [],
        'icp_seal' => ['operator_cnpj', 'icp_brand'],
        // Continuar com o Google no login (cliente OAuth do tipo Aplicativo da Web; só openid, email e profile) e, no app
        // do iPhone, o Client ID do cliente do tipo iOS (docs/modulos/app-login.md).
        'google' => ['client_id', 'client_secret', 'ios_client_id'],
        // Iniciar sessão com a Apple no app do iPhone: Team ID (sem ele, o IOS_TEAM_ID), Key ID e a chave .p8 com o
        // serviço Sign in with Apple, para trocar e revogar os tokens da Apple (AppleSignIn).
        'apple' => ['team_id', 'key_id', 'private_key'],
        // Conversões offline do Google Ads (docs/modulos/medicao-e-atribuicao.md): o Google lê o arquivo de importação
        // (usuário odsign e a senha gerada aqui), com o nome de cada conversão como foi criada lá.
        // Preencher com IA (11/12/2026, docs/integracoes/anthropic.md): a chave da API da Anthropic e o modelo que lê os
        // documentos (vazio = config('ai.default_model'), o Haiku). Desligada por padrão.
        'anthropic' => ['api_key', 'model'],
        // Google Web Risk: confere o destino dos links curtos dos clientes (App\Services\Links\WebRisk). Desligada por padrão.
        'web_risk' => ['api_key'],
        'google_ads' => ['feed_password', 'name_cadastro', 'name_ativacao', 'name_teste_iniciado', 'name_checkout_iniciado', 'name_pagamento_1', 'name_renovacao'],
    ];

    public const SECRETS = ['api_key', 'api_token', 'webhook_token', 'webhook_secret', 'secret', 'password', 'key', 'token', 'oauth_token', 'app_secret', 'client_secret', 'private_key'];

    /**
     * Chaves e tokens nunca têm espaços: ao colar um token que quebrou de linha no terminal, os espaços e
     * quebras no meio são removidos (senão a credencial é recusada como inválida). Senhas ficam como vieram.
     */
    public const COMPACT = ['api_key', 'api_token', 'webhook_token', 'secret', 'key', 'token', 'oauth_token', 'app_secret', 'app_id', 'waba_id', 'phone_number_id', 'verify_token', 'login_config_id', 'client_id', 'client_secret', 'ios_client_id', 'team_id', 'key_id'];

    /**
     * Integração como vai para as telas: credenciais com os segredos mascarados (•••• + 4 finais) e o último teste.
     * Usada aqui e em Superadmin › SMS (credenciais dos provedores na própria tela).
     *
     * @return array{type: string, active: bool, credentials: array<string, mixed>, last_tested_at: string|null, last_test_ok: bool|null, last_error: string|null}
     */
    public static function presented(string $type): array
    {
        $i = Integration::where('type', $type)->first();
        $creds = $i?->credentials ?? [];
        $masked = collect(self::FIELDS[$type])->mapWithKeys(fn ($f) => [$f => in_array($f, self::SECRETS, true) ? Integration::mask($creds[$f] ?? null) : ($creds[$f] ?? null)])->all();

        return [
            'type' => $type, 'active' => (bool) $i?->active, 'credentials' => $masked,
            'last_tested_at' => $i?->last_tested_at?->toIso8601String(), 'last_test_ok' => $i?->last_test_ok, 'last_error' => $i?->last_error,
        ];
    }

    /**
     * Integrações com a página no próprio canal (Superadmin › WhatsApp e › SMS, aba Conexão): a lista de Integrações só
     * mostra a situação delas e leva para lá; os links antigos (?tab=whatsapp, smsmais, sms) também.
     */
    public const CHANNEL_PAGES = ['whatsapp' => 'superadmin.whatsapp.index', 'whatsapp_qr' => 'superadmin.whatsapp.index', 'smsmais' => 'superadmin.sms.index', 'comtele' => 'superadmin.sms.index'];

    public function index(Request $request): Response|RedirectResponse
    {
        if ($page = self::CHANNEL_PAGES[(string) $request->input('tab')] ?? null) {
            return redirect()->route($page, ['tab' => 'conexao']);
        }

        return Inertia::render('Superadmin/Integrations', [
            'integrations' => collect(array_keys(self::FIELDS))->mapWithKeys(fn ($type) => [$type => self::presented($type)]),
            // Caixa da Mail API da Hostinger que envia os e-mails (vem do token).
            'mailAddress' => Integration::where('type', 'mail')->first()?->credential('address'),
            'webhookUrl' => route('webhooks.asaas'),
            'webhookTestUrl' => route('webhooks.test-receiver'),
            // Arquivo de importação do Google Ads: endereço e usuário (a senha fica na integração).
            'conversionFeed' => ['user' => ConversionDestinations::FEED_USER, 'url' => route('conversions.feed', 'google'), 'counts' => ConversionDestinations::counts()['google'] ?? []],
            // Continuar com o Google: endereço de retorno e domínio para cadastrar no Google Cloud.
            'google' => ['redirect_uri' => GoogleOAuth::redirectUri(), 'origin' => rtrim((string) config('app.url'), '/'), 'domain' => config('site.domain')],
            // Iniciar sessão com a Apple: o app (Bundle ID) e o Team ID do .env, que a integração pode trocar.
            'apple' => ['bundle_id' => config('mobile.ios.bundle_id'), 'team_id' => config('mobile.ios.team_id') ?: null],
            'gitRemote' => (function () {
                $git = app(GitRepository::class);

                return $git->isRepo() ? ['url' => $git->remoteUrl(), 'branch' => $git->branch()] : null;
            })(),
            'envFallback' => self::envFallback(),
            'tab' => $request->input('tab', 'overview'),
            // Preencher com IA: leituras e custo estimado do mês (sem nada dos documentos) e o modelo padrão.
            'ai' => fn () => [
                'default_model' => config('ai.default_model'),
                'month' => AiReading::where('created_at', '>=', Dates::monthStart())
                    ->selectRaw("count(*) as readings, sum(case when status = 'failed' then 1 else 0 end) as failed, coalesce(sum(cost_usd), 0) as cost_usd, coalesce(avg(duration_ms), 0) as avg_ms")
                    ->first()?->only(['readings', 'failed', 'cost_usd', 'avg_ms']),
            ],
            // Aplicativos conectados (OAuth): cadastrados pelo php artisan oauth:client.
            'oauthClients' => fn () => OAuthClientController::overview(),
            // Autoridades de carimbo do tempo: a FreeTSA e a reserva.
            'tsa' => collect(TimestampAuthority::ALL)->mapWithKeys(fn ($a) => [$a::KEY => $a::publicInfo() + ['test_pending' => Cache::has(TestTimestampAuthority::pendingKey($a::KEY)), 'test_result' => Cache::get(TestTimestampAuthority::resultKey($a::KEY)), 'tries' => (int) config('proofs.freetsa.tries'), 'min_interval_ms' => (int) config('proofs.'.$a::KEY.'.min_interval_ms')]]),
            'seal' => [
                'certificate' => SealCertificate::current()?->publicData(),
                'history' => SealCertificate::whereIn('status', ['replaced', 'removed'])->latest('id')->limit(5)->get()->map(fn ($c) => $c->publicData()),
                'operator_cnpj' => SealService::operatorCnpj(),
                'report' => session('sealReport'),
                'dev_allowed' => ChainValidator::devTrustAllowed(),
                'roots' => count(array_filter(app(ChainValidator::class)->anchors(), fn ($a) => ! $a['dev'])),
                'policy' => SealPolicies::signaturePolicy()['label'] ?? 'PAdES baseline B-B',
                // Com o S3 fora do ar a tela continua abrindo (é aqui que se corrigem as credenciais).
                'has_sample' => app(DocumentStorage::class)->exists(SealService::TEST_SAMPLE_PATH),
            ],
        ]);
    }

    /** Integrações que, desligadas no painel, ainda funcionam pelo .env. */
    public static function envFallback(): array
    {
        // S3 pelo .env só vale para documentos com DOCUMENTS_DISK=s3 (só AWS_BUCKET não muda o disco).
        return ['s3' => env('DOCUMENTS_DISK') === 's3' && (bool) env('AWS_BUCKET'), 'mail' => config('mail.default') !== 'log', 'asaas' => (bool) env('ASAAS_API_KEY'), 'webhooks' => false, 'github' => (bool) config('services.github.token'), 'whatsapp' => (bool) (env('WHATSAPP_TOKEN') && env('WHATSAPP_WABA_ID') && env('WHATSAPP_PHONE_NUMBER_ID')), 'whatsapp_qr' => false, 'smsmais' => (bool) config('services.smsmais.token'), 'comtele' => (bool) config('services.comtele.api_key'), 'firebase_sms' => false, 'freetsa' => false, 'digicert' => false, 'icp_seal' => false, 'google' => false, 'apple' => false, 'google_ads' => false, 'anthropic' => false, 'web_risk' => false];
    }

    /** Servidor embutido do PHP atendendo uma requisição por vez (o processo `php -S` só recebe a variável com mais de um worker). */
    public static function singleWorkerServer(): bool
    {
        return PHP_SAPI === 'cli-server' && (int) (getenv('PHP_CLI_SERVER_WORKERS') ?: 1) <= 1;
    }

    /** Estado atual de cada integração (bloco "Integrações" do Painel). */
    public static function statuses(): array
    {
        $env = self::envFallback();

        return collect(array_keys(self::FIELDS))->map(function ($type) use ($env) {
            $i = Integration::where('type', $type)->first();

            return [
                'type' => $type,
                'active' => (bool) $i?->active,
                'ok' => $i?->last_test_ok,
                'last_error' => $i?->last_error,
                'tested_at' => $i?->last_tested_at?->toIso8601String(),
                'env' => $env[$type] ?? false,
            ];
        })->all();
    }

    /**
     * Token do webhook do SMS (vai na URL, a autenticação dos avisos): vazio gera um novo ao salvar (troca quando a
     * URL vaza), mascarado mantém o atual; informado, só letras e números, de 20 a 80 (o formato que a rota aceita).
     */
    protected static function smsWebhookTokenRule(): array
    {
        return ['nullable', 'string', 'max:120', function ($attr, $value, $fail) {
            $v = is_string($value) ? (string) preg_replace('/\s+/u', '', $value) : '';
            if ($v !== '' && ! str_starts_with($v, '••••') && ! preg_match('/^[A-Za-z0-9]{20,80}$/', $v)) {
                $fail('Use de 20 a 80 letras e números, ou deixe vazio para gerar um novo token.');
            }
        }];
    }

    public function update(Request $request, string $type)
    {
        abort_unless(isset(self::FIELDS[$type]), 404);
        $request->validate(['active' => ['boolean'], 'credentials' => ['array']] + match ($type) {
            'asaas' => [
                'credentials.environment' => ['nullable', 'in:sandbox,production'],
                'credentials.overdue_days' => ['nullable', 'integer', 'min:0', 'max:120'],
            ],
            // Remetente inválido ou porta fora da faixa derrubariam todos os envios (convites, lembretes, senha).
            'mail' => [
                'credentials.driver' => ['nullable', 'in:smtp,ses,hostinger'],
                'credentials.api_token' => ['nullable', 'string', 'max:400'],
                'credentials.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
                'credentials.encryption' => ['nullable', 'in:tls,ssl,none'],
                'credentials.from_address' => ['nullable', 'email'],
                'credentials.from_name' => ['nullable', 'string', 'max:100'],
            ],
            // Endpoint sem https://, região ou bucket com espaço, barra ou s3:// impedem o cliente S3 de funcionar: com a
            // integração ativa, todos os documentos ficariam inacessíveis.
            's3' => [
                'credentials.region' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9-]+$/i'],
                'credentials.bucket' => ['nullable', 'string', 'max:255', 'regex:/^[a-z0-9][a-z0-9._-]*$/i'],
                'credentials.endpoint' => ['nullable', 'string', 'max:255', 'url:http,https'],
            ],
            // Tempo limite das entregas: também prende a requisição do botão "Testar" em Configurações › API › Webhooks.
            'webhooks' => ['credentials.timeout' => ['nullable', 'integer', 'min:1', 'max:60']],
            'whatsapp' => [
                'credentials.app_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
                'credentials.waba_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
                'credentials.phone_number_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
                'credentials.verify_token' => ['nullable', 'string', 'max:100'],
                'credentials.login_config_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
                'credentials.api_version' => ['nullable', 'regex:/^v\d{2,3}\.0$/'],
            ],
            'whatsapp_qr' => [
                'credentials.api_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
                'credentials.session' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_-]*$/'],
                'credentials.webhook_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
                'credentials.hourly_limit' => ['nullable', 'integer', 'min:1', 'max:1000'],
                'credentials.daily_limit' => ['nullable', 'integer', 'min:1', 'max:20000'],
                'credentials.min_interval' => ['nullable', 'integer', 'min:5', 'max:600'],
            ],
            'smsmais' => [
                'credentials.token' => ['nullable', 'string', 'max:255'],
                'credentials.long_sms' => ['nullable', 'boolean'],
                'credentials.webhook_token' => self::smsWebhookTokenRule(),
            ],
            'comtele' => [
                'credentials.api_key' => ['nullable', 'string', 'max:100'],
                'credentials.api' => ['nullable', 'in:'.implode(',', array_keys(ComteleClient::APIS))],
                'credentials.sender' => ['nullable', 'string', 'max:40'],
                'credentials.route' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
                'credentials.webhook_token' => self::smsWebhookTokenRule(),
            ],
            'google' => [
                'credentials.client_id' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]*$/'],
                'credentials.client_secret' => ['nullable', 'string', 'max:255'],
                'credentials.ios_client_id' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]*$/'],
            ],
            'apple' => [
                'credentials.team_id' => ['nullable', 'string', 'regex:/^[A-Z0-9]{0,10}$/'],
                'credentials.key_id' => ['nullable', 'string', 'regex:/^[A-Z0-9]{0,10}$/'],
                'credentials.private_key' => ['nullable', 'string', 'max:5000'],
            ],
            'anthropic' => [
                'credentials.api_key' => ['nullable', 'string', 'max:300', 'regex:/^(sk-ant-[A-Za-z0-9_-]+|••••.*)?$/u'],
                'credentials.model' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9.-]*$/'],
            ],
            'web_risk' => ['credentials.api_key' => ['nullable', 'string', 'max:100', 'regex:/^([A-Za-z0-9_.-]{30,100}|••••.*)?$/u']],
            'google_ads' => collect(ConversionDestinations::EVENTS)->mapWithKeys(fn ($e) => ["credentials.name_{$e}" => ['nullable', 'string', 'max:100']])->all(),
            'icp_seal' => ['credentials.operator_cnpj' => ['nullable', 'string', 'max:20', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && ! Cnpj::valid($value)) {
                    $fail('Informe um CNPJ válido.');
                }
            }], 'credentials.icp_brand' => ['nullable', 'boolean']],
            default => [],
        }, ['credentials.client_id.regex' => 'Cole o Client ID como o Google mostra (termina em .apps.googleusercontent.com).', 'credentials.ios_client_id.regex' => 'Cole o Client ID como o Google mostra (termina em .apps.googleusercontent.com).', 'credentials.team_id.regex' => 'O Team ID tem 10 letras maiúsculas e números.', 'credentials.key_id.regex' => 'O Key ID tem 10 letras maiúsculas e números.', 'credentials.app_id.regex' => 'Use só os números do ID.', 'credentials.api_key.regex' => $type === 'web_risk' ? 'Cole a chave da API inteira, como o Google Cloud mostra.' : 'Cole a chave da API como o Console da Anthropic mostra (começa com sk-ant-).', 'credentials.model.regex' => 'Use o ID do modelo como a Anthropic publica (ex.: claude-haiku-5-5).', 'credentials.project_id.regex' => 'Use o ID do projeto como o Firebase mostra (letras minúsculas, números e hífens).', 'credentials.waba_id.regex' => 'Use só os números do ID.', 'credentials.login_config_id.regex' => 'Use só os números do ID.', 'credentials.phone_number_id.regex' => 'Use só os números do ID.', 'credentials.api_version.regex' => 'Use o formato v27.0.', 'credentials.region.regex' => 'Use o código da região, como sa-east-1 (no Cloudflare R2, auto).', 'credentials.bucket.regex' => 'Use só o nome do bucket (letras, números, pontos e hífens), sem s3:// nem pastas.', 'credentials.endpoint.url' => 'Informe o endereço completo, com https:// (ex.: https://s3.wasabisys.com).'], ['credentials.region' => 'região', 'credentials.bucket' => 'bucket', 'credentials.endpoint' => 'endpoint', 'credentials.app_id' => 'ID do app', 'credentials.waba_id' => 'ID da conta WhatsApp Business', 'credentials.phone_number_id' => 'ID do número', 'credentials.verify_token' => 'token de verificação', 'credentials.login_config_id' => 'ID da configuração do login', 'credentials.api_version' => 'versão da Graph API', 'credentials.long_sms' => 'SMS longo', 'credentials.api' => 'painel', 'credentials.sender' => 'identificação', 'credentials.route' => 'ID da rota', 'credentials.webhook_token' => 'token do webhook', 'credentials.operator_cnpj' => 'CNPJ da operadora', 'credentials.timeout' => 'tempo limite', 'credentials.environment' => 'ambiente', 'credentials.overdue_days' => 'dias para suspensão', 'credentials.driver' => 'envio por', 'credentials.port' => 'porta', 'credentials.encryption' => 'segurança', 'credentials.from_address' => 'remetente (e-mail)', 'credentials.from_name' => 'remetente (nome)', 'credentials.client_id' => 'Client ID', 'credentials.client_secret' => 'Client secret', 'credentials.ios_client_id' => 'Client ID do iOS', 'credentials.team_id' => 'Team ID', 'credentials.key_id' => 'Key ID', 'credentials.private_key' => 'chave .p8', 'credentials.model' => 'modelo']);
        $i = Integration::firstOrNew(['type' => $type]);
        $current = $i->credentials ?? [];
        foreach (self::FIELDS[$type] as $f) {
            if (! $request->has("credentials.{$f}")) {
                continue;
            }
            $v = $request->input("credentials.{$f}");
            if (in_array($f, self::SECRETS, true) && Integration::untouched("credentials.{$f}", $v, $current[$f] ?? null)) {
                continue;
            }
            $current[$f] = in_array($f, self::COMPACT, true) && is_string($v) ? preg_replace('/\s+/u', '', $v) : $v;
        }
        // Mail API da Hostinger: o token novo é conferido na hora e diz qual caixa envia (o remetente é sempre ela).
        if ($type === 'mail' && ($current['driver'] ?? null) === 'hostinger' && ! empty($current['api_token']) && ($current['api_token'] !== ($i->credentials['api_token'] ?? null) || empty($current['mailbox_id']))) {
            try {
                $mailbox = (new HostingerMailClient($current['api_token']))->me()['mailboxes'][0] ?? null;
            } catch (MailApiException $e) {
                return back()->withErrors(['credentials.api_token' => $e->getMessage()]);
            }
            if (! $mailbox) {
                return back()->withErrors(['credentials.api_token' => 'O token não dá acesso a nenhuma caixa. Gere outro escolhendo a caixa que vai enviar.']);
            }
            $current['mailbox_id'] = $mailbox['resourceId'];
            $current['address'] = $mailbox['address'];
        }
        if ($type === 'webhooks' && empty($current['timeout'])) {
            $current['timeout'] = 10;
        }
        if ($type === 'whatsapp') {
            // Token de verificação do webhook gerado aqui (a Meta pede o mesmo valor na configuração do webhook).
            $current['verify_token'] = ($current['verify_token'] ?? null) ?: Str::random(40);
            $current['api_version'] = ($current['api_version'] ?? null) ?: MetaClient::DEFAULT_VERSION;
            // Token colado à mão no lugar do gerado pela tela da Meta: a conexão passa a ser a manual.
            if (($current['token'] ?? null) !== ($i->credentials['token'] ?? null)) {
                unset($current['connected_via']);
            }
        }
        if ($type === 'whatsapp_qr') {
            $current['webhook_secret'] = ($current['webhook_secret'] ?? null) ?: Str::random(48);
            // Ligar o QR Code (no lugar da Cloud API) só com o número conectado: sem isso, nada sairia pelo WhatsApp.
            if ($request->boolean('active') && ! $i->active && (! filled($current['api_key'] ?? null) || ! app(QrConnection::class)->paired())) {
                return back()->withErrors(['active' => 'Conecte o número pelo QR Code antes de usar este método.'])->with('error', 'Conecte o número pelo QR Code em WhatsApp › Conexão antes de ligar.');
            }
        }
        if ($type === 'google_ads') {
            // Senha do arquivo de importação (Basic, usuário odsign): gerada uma vez, aqui.
            $current['feed_password'] = ($current['feed_password'] ?? null) ?: Str::random(40);
        }
        if ($type === 'smsmais') {
            // O provedor de SMS não assina os callbacks: o token secreto vai na URL do webhook (gerado uma vez, aqui).
            $current['webhook_token'] = ($current['webhook_token'] ?? null) ?: Str::random(40);
            $current['long_sms'] = filter_var($current['long_sms'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        if ($type === 'comtele') {
            $current['webhook_token'] = ($current['webhook_token'] ?? null) ?: Str::random(40);
            $current['api'] = ($current['api'] ?? null) ?: 'v4';
        }
        // Sem bucket o S3 não troca o disco de documentos (IntegrationConfigurator): ficaria "ativo" sem efeito nenhum.
        if ($type === 's3' && $request->boolean('active', (bool) $i->active) && ! trim((string) ($current['bucket'] ?? ''))) {
            return back()->withErrors(['credentials.bucket' => 'Informe o bucket antes de ativar o armazenamento S3.'])->with('error', 'Informe o bucket antes de ativar o armazenamento S3.');
        }
        // Sem a chave, ligada não faria nada (a IA só aparece com a integração ligada e a chave salva).
        if (in_array($type, ['anthropic', 'web_risk'], true) && $request->boolean('active', (bool) $i->active) && ! filled($current['api_key'] ?? null)) {
            return back()->withErrors(['credentials.api_key' => 'Informe a chave da API antes de ligar a integração.'])->with('error', 'Informe a chave da API antes de ligar a integração.');
        }
        if ($type === 'icp_seal') {
            $current['operator_cnpj'] = Cnpj::digits($current['operator_cnpj'] ?? null);
            // Marca ICP-Brasil nos PDFs assinados com o certificado: só com autorização do ITI (Res. CG ICP-Brasil nº 82/2010).
            $current['icp_brand'] = filter_var($current['icp_brand'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $cert = SealCertificate::current();
            // Trocar ou apagar o CNPJ com um certificado ativo deixaria o selo de um CNPJ que não é mais o da operadora
            // (vazio aqui = o SEAL_OPERATOR_CNPJ do .env, como em SealService::operatorCnpj).
            if ($cert && $cert->cnpj !== ($current['operator_cnpj'] ?? Cnpj::digits(config('proofs.seal.operator_cnpj')))) {
                return back()->withErrors(['credentials.operator_cnpj' => 'O certificado ativo é do CNPJ '.Cnpj::format($cert->cnpj).'. Substitua ou remova o certificado antes de trocar o CNPJ.']);
            }
            if ($request->boolean('active') && ! $cert?->hasSecrets()) {
                return back()->with('error', 'Envie e valide o certificado de selo (.pfx/.p12) antes de ativar o selo.');
            }
        }
        $i->replaceCredentials($current);
        $i->active = $request->boolean('active', $i->active ?? false);
        $i->save();
        app(IntegrationConfigurator::class)->apply();
        if ($provider = SmsProviders::forIntegration($type)) {
            // Credencial nova ou trocada: o provedor sai da pausa (a próxima tentativa confere de verdade).
            app(SmsProviders::class)->resume($provider);
        }

        return back()->with('success', 'Integração salva.');
    }

    /**
     * Confere token, conta WhatsApp Business e número escolhido com as credenciais salvas (mesmo com a integração
     * desligada), guarda o retrato da conta para Superadmin › WhatsApp e traz os modelos na primeira vez.
     */
    public static function testWhatsApp(array $c): string
    {
        $client = MetaClient::fromCredentials($c);
        if (! $client->configured()) {
            throw new \RuntimeException('Informe o token, o ID da conta WhatsApp Business e o ID do número antes de testar.');
        }
        $whatsapp = app(WhatsAppService::class);
        $snapshot = $whatsapp->refreshSnapshot($client);
        if ($snapshot['error']) {
            throw new \RuntimeException($snapshot['error']);
        }
        $number = collect($snapshot['numbers'])->first(fn ($n) => (string) ($n['id'] ?? '') === (string) $client->phoneNumberId());
        if (! $number) {
            throw new \RuntimeException('O ID do número não pertence a esta conta WhatsApp Business. Escolha um dos números em Superadmin › WhatsApp.');
        }
        if (($snapshot['token']['valid'] ?? true) === false && empty($snapshot['token']['error'])) {
            throw new \RuntimeException('Token inválido ou revogado (debug_token). Gere um novo token do usuário do sistema.');
        }
        try {
            $whatsapp->syncTemplates($client);
        } catch (\Throwable) {
            // Sem permissão de leitura dos modelos: o teste da conexão continua válido.
        }
        $status = (string) ($number['status'] ?? '');

        return 'Conectado: '.($snapshot['waba']['name'] ?? 'conta WhatsApp Business').' · '.($number['verified_name'] ?? '').' '.($number['display_phone_number'] ?? '')
            .($status && $status !== 'CONNECTED' ? " (situação do número: {$status})" : '').'.';
    }

    /** Pergunta ao Google por uma página que ele mantém marcada para testes: a chave vale quando ele a aponta como perigosa. */
    protected static function testWebRisk(string $key): string
    {
        if ($key === '') {
            throw new \RuntimeException('Informe a chave da API antes de testar.');
        }
        try {
            $threats = app(WebRisk::class)->threats($key, WebRisk::MARKED, 10);
        } catch (RequestException $e) {
            throw new \RuntimeException(match ($e->response->status()) {
                400 => 'O Google não reconheceu a chave. Copie-a de novo em Google Cloud › APIs e serviços › Credenciais.',
                403 => 'O Google recusou a chave. Confira se a Web Risk API está ativada no projeto, com o faturamento ligado, e se a restrição da chave a inclui.',
                429 => 'O Google recusou por excesso de consultas. Tente de novo em alguns minutos.',
                default => 'O Google respondeu com o erro '.$e->response->status().'. Tente de novo em alguns minutos.',
            });
        } catch (ConnectionException) {
            throw new \RuntimeException('O Google não respondeu. Tente de novo em alguns minutos.');
        }
        if ($threats === []) {
            throw new \RuntimeException('O Google respondeu, mas não apontou a página de teste dele. Confira se a chave é da Web Risk API.');
        }

        return 'O Google Web Risk respondeu e apontou a página de teste. Os destinos dos links curtos passam a ser conferidos.';
    }

    /**
     * Confere o token da SMS Mais (saldo) com as credenciais salvas, mesmo com a integração desligada, e guarda o
     * retrato para Superadmin › SMS. Token de homologação (sbx_) funciona, com aviso.
     */
    public static function testSmsMais(Integration $i): string
    {
        $client = SmsMaisClient::fromCredentials($i->credentials ?? []);
        if (! $client->hasKey()) {
            throw new \RuntimeException('Informe o token da SMS Mais antes de testar.');
        }
        $snapshot = app(SmsService::class)->refreshSnapshot('smsmais', $client);
        if ($snapshot['error']) {
            throw new \RuntimeException($snapshot['error']);
        }
        $balance = $snapshot['balance'] !== null ? ' · saldo R$ '.number_format((float) $snapshot['balance'], 2, ',', '.').($snapshot['sms'] !== null ? ' (cerca de '.number_format((int) $snapshot['sms'], 0, ',', '.').' SMS)' : '') : '';

        return 'Conectado à SMS Mais'.$balance.($client->sandbox() ? ' · token de homologação: nada é cobrado e só o celular verificado da conta recebe SMS de verdade' : '').'.';
    }

    /**
     * Confere a chave da Comtele (saldo) e a rota dos códigos com as credenciais em uso, as do painel ou, com a integração
     * desligada, as salvas ou as do .env, e guarda o retrato para Superadmin › SMS. Só lê: nenhum SMS sai.
     */
    public static function testComtele(Integration $i): string
    {
        $c = $i->credentials ?? [];
        $client = ComteleClient::fromCredentials(filled($c['api_key'] ?? null) ? $c : (array) config('services.comtele'));
        if (! $client->hasKey()) {
            throw new \RuntimeException('Informe a chave da API da Comtele antes de testar.');
        }
        $snapshot = app(SmsService::class)->refreshSnapshot('comtele', $client);
        if ($snapshot['error']) {
            throw new \RuntimeException($snapshot['error']);
        }
        $legacy = $client->api() === 'v2';
        // O Painel Antigo conta créditos; o Novo, reais.
        $msg = 'Conectado à Comtele'.($snapshot['balance'] === null ? '' : ' · saldo '.($legacy ? '' : 'R$ ').number_format($snapshot['balance'], $legacy ? 0 : 2, ',', '.'));
        if ($legacy) {
            $msg .= ' · Painel Antigo: a rota não vai no envio, então confirme com a Comtele que a conta está na Rota Premium';
        } else {
            $listed = implode(', ', array_map(fn (array $r) => "{$r['name']} (ID {$r['id']})", $snapshot['routes'])) ?: 'nenhuma';
            $route = collect($snapshot['routes'])->firstWhere('id', $snapshot['route']);
            if (! $route) {
                throw new \RuntimeException($snapshot['route']
                    ? "A rota {$snapshot['route']} não é desta conta. Rotas dela: {$listed}."
                    : "Nenhuma rota da conta se chama Premium: contrate a Rota Premium ou informe o ID dela. Rotas da conta: {$listed}.");
            }
            $msg .= " · rota {$route['name']}".($route['premium'] ? '' : ' (não parece ser a Rota Premium: confira o ID)');
        }

        return $msg.'.';
    }

    /**
     * Grava, lê e apaga um arquivo no bucket com as credenciais salvas (mesma configuração do disco de documentos).
     * Erros viram mensagens claras (credencial, bucket, região, rede) sem a access key, o secret ou o corpo XML da resposta.
     */
    public static function testS3(array $c): string
    {
        $disk = IntegrationConfigurator::s3Disk($c);
        if (! $disk['bucket']) {
            throw new \RuntimeException('Informe o bucket antes de testar.');
        }
        $path = 'odsign-teste/'.Str::random(8).'.txt';
        try {
            $s3 = Storage::build($disk + ['throw' => true]);
            $s3->put($path, 'ok');
            try {
                $read = $s3->get($path);
            } finally {
                $s3->delete($path); // o arquivo de teste não fica no bucket nem quando a leitura falha
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException(StorageError::describe($e, [$disk['key'], $disk['secret']]));
        }
        if ($read !== 'ok') {
            throw new \RuntimeException('O arquivo de teste foi gravado, mas a leitura devolveu outro conteúdo.');
        }

        return "Gravação, leitura e exclusão no bucket {$disk['bucket']} funcionando.";
    }

    public function test(Request $request, string $type)
    {
        abort_unless(isset(self::FIELDS[$type]), 404);
        if ($type === 'mail') {
            $request->validate(['to' => ['nullable', 'email']], [], ['to' => 'enviar teste para']);
        }
        $i = Integration::firstOrNew(['type' => $type]);
        $c = $i->credentials ?? [];
        $ok = false;
        $error = null;
        try {
            switch ($type) {
                case 'asaas':
                    $info = (new AsaasClient($c['api_key'] ?? null, $c['environment'] ?? 'sandbox'))->testConnection();
                    $ok = true;
                    $msg = 'Conectado: '.($info['name'] ?? $info['email'] ?? 'conta Asaas');
                    break;
                case 's3':
                    $msg = self::testS3($c);
                    $ok = true;
                    break;
                case 'mail':
                    // Testa as credenciais salvas no painel (mesmo com a integração desligada), não o .env; o remetente
                    // de Configurações gerais continua valendo. O mailer já resolvido é descartado para usar a nova configuração.
                    if (($c['driver'] ?? null) === 'hostinger') {
                        if (empty($c['api_token']) || empty($c['mailbox_id'])) {
                            throw new \RuntimeException('Informe e salve o token da Mail API da Hostinger antes de testar.');
                        }
                    } elseif (($c['driver'] ?? 'smtp') !== 'ses' && ! trim((string) ($c['host'] ?? ''))) {
                        throw new \RuntimeException('Informe o servidor SMTP antes de testar.');
                    }
                    config(IntegrationConfigurator::mailConfig($c));
                    if ($from = Setting::get('mail.from_address')) {
                        config(['mail.from.address' => $from]);
                    }
                    if ($fromName = IntegrationConfigurator::senderName(Setting::get('mail.from_name'))) {
                        config(['mail.from.name' => $fromName]);
                    }
                    Mail::purge(config('mail.default'));
                    Mail::purge('smtp'); // a reserva da Hostinger
                    $to = $request->input('to') ?: $request->user()->email;
                    // Mesmo layout dos avisos (logotipo, remetente), na hora; erro sem as credenciais.
                    app(Notifier::class)->connectionTest($to);
                    $ok = true;
                    $msg = "E-mail de teste enviado para {$to}.";
                    break;
                case 'webhooks':
                    // Sem URL informada, usa o receptor de teste do próprio sistema (confere a assinatura e responde 200).
                    $receiver = route('webhooks.test-receiver');
                    $url = $request->input('url') ?: $receiver;
                    abort_unless(filter_var($url, FILTER_VALIDATE_URL), 422, 'Informe uma URL válida para teste.');
                    $internal = rtrim($url, '/') === $receiver;
                    // Mesmo formato das entregas reais (DeliverWebhook): corpo JSON e o evento em X-Event; no receptor interno, assinado em X-Signature.
                    $body = json_encode(['event' => 'test.ping', 'sent_at' => now()->toIso8601String()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $headers = ['X-Event' => 'test.ping'] + ($internal ? ['X-Signature' => hash_hmac('sha256', $body, WebhookTestController::secret())] : []);
                    if ($internal && self::singleWorkerServer()) {
                        // Servidor embutido com um só worker (php artisan serve sem --no-reload): uma chamada HTTP a ele mesmo
                        // ficaria na fila atrás desta requisição até estourar o tempo limite. Valida o receptor no próprio processo.
                        $sub = Request::create($receiver, 'POST', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EVENT' => $headers['X-Event'], 'HTTP_X_SIGNATURE' => $headers['X-Signature']], content: $body);
                        try {
                            $sent = (new WebhookTestController)($sub);
                        } catch (HttpException $e) {
                            $sent = response()->json(['ok' => false], $e->getStatusCode());
                        }
                        $status = $sent->getStatusCode();
                        $confirmed = ($sent->getData(true)['ok'] ?? false) === true;
                    } else {
                        $res = Http::timeout(max(1, (int) ($c['timeout'] ?? 10)))->withHeaders($headers)->withBody($body, 'application/json')->post($url);
                        $status = $res->status();
                        $confirmed = $res->json('ok') === true;
                    }
                    // No receptor interno exige a confirmação no corpo (uma página de login ou erro com 200 não conta).
                    $ok = $status >= 200 && $status < 300 && (! $internal || $confirmed);
                    $msg = $internal
                        ? ($ok ? 'Receptor de teste respondeu HTTP '.$status.' e confirmou a assinatura.' : 'Receptor de teste respondeu HTTP '.$status.'.')
                        : 'Resposta HTTP '.$status;
                    if ($ok) {
                        // Webhooks só guardam o tempo limite global: com o teste aprovado, a integração fica ativa (verde).
                        $c['timeout'] = ($c['timeout'] ?? null) ?: 10;
                        $i->credentials = $c;
                        $i->active = true;
                    }
                    break;
                case 'github':
                    // Testa o token salvo (mesmo com a integração desligada), no repositório do aplicativo.
                    $git = app(GitRepository::class)->withToken($c['token'] ?? null);
                    abort_unless($git->hasToken(), 422, 'Informe o token.');
                    abort_unless($git->isRepo(), 422, 'O diretório do aplicativo não é um repositório git.');
                    abort_unless($git->remoteUrl(), 422, 'O repositório não tem remote "origin".');
                    // O token só vai para GitRepository::AUTH_URL: com outro origin o teste passaria sem usá-lo.
                    abort_unless($git->remoteIsGitHub(), 422, 'O remote "origin" ('.$git->remoteUrl().') não é do GitHub por HTTPS; o token só é enviado para '.GitRepository::AUTH_URL.'.');
                    $git->run(['ls-remote', '--heads', 'origin'], auth: true, timeout: 30);
                    $ok = true;
                    $msg = 'Acesso confirmado a '.$git->remoteUrl().'.';
                    break;
                case 'whatsapp':
                    $msg = self::testWhatsApp($c);
                    $ok = true;
                    break;
                case 'whatsapp_qr':
                    $state = app(QrConnection::class)->refresh();
                    if (! in_array($state['status'], ['WORKING', 'SCAN_QR_CODE', 'STARTING', 'STOPPED'], true)) {
                        throw new \RuntimeException($state['error'] ?: 'Sessão: '.(QrConnection::STATUS_LABELS[$state['status']] ?? $state['status']).'.');
                    }
                    $msg = 'WAHA respondeu. Sessão: '.(QrConnection::STATUS_LABELS[$state['status']] ?? $state['status']).'.';
                    $ok = true;
                    break;
                case 'smsmais':
                    $msg = self::testSmsMais($i);
                    $ok = true;
                    break;
                case 'comtele':
                    $msg = self::testComtele($i);
                    $ok = true;
                    break;
                case 'freetsa':
                case 'digicert':
                    // Pela fila, com o mesmo limite global de 1 requisição por segundo; o resultado aparece na tela.
                    Cache::put(TestTimestampAuthority::pendingKey($type), now()->toIso8601String(), 300);
                    TestTimestampAuthority::dispatch($type);

                    return back()->with('success', 'Teste do carimbo enviado para a fila. O resultado aparece aqui em instantes.');
                case 'icp_seal':
                    $msg = app(SealService::class)->test();
                    $ok = true;
                    break;
                case 'google':
                    $msg = app(GoogleOAuth::class)->test($c);
                    $ok = true;
                    break;
                case 'apple':
                    $msg = app(AppleSignIn::class)->test($c);
                    $ok = true;
                    break;
                case 'anthropic':
                    $msg = app(AnthropicReader::class)->test((string) ($c['api_key'] ?? ''), AiReadings::model($i));
                    $ok = true;
                    break;
                case 'web_risk':
                    $msg = self::testWebRisk((string) ($c['api_key'] ?? ''));
                    $ok = true;
                    break;
                case 'google_ads':
                    // Confere os nomes e conta as linhas do arquivo, sem marcar nada como exportado.
                    $names = collect(ConversionDestinations::EVENTS)->filter(fn ($e) => trim((string) ($c["name_{$e}"] ?? '')) !== '')->count();
                    if (! $names) {
                        throw new \RuntimeException('Informe o nome de pelo menos uma conversão, igual ao criado no Google Ads.');
                    }
                    $lines = $i->active ? max(0, substr_count(app(ConversionFeeds::class)->csv('google', false), "\n") - 2) : 0;
                    $ok = true;
                    $msg = "Arquivo pronto: {$lines} conversões, {$names} nomes de conversão configurados.".($i->active ? '' : ' Ligue a integração para o arquivo ser servido.');
                    break;
            }
        } catch (\Throwable $e) {
            $error = Str::limit($e->getMessage(), 500);
        }
        $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => $ok, 'last_error' => $ok ? null : ($error ?? ($msg ?? 'Falha'))])->save();

        return back()->with($ok ? 'success' : 'error', $ok ? ($msg ?? 'Conexão OK.') : 'Falha: '.($error ?? $msg ?? 'erro desconhecido'));
    }
}
