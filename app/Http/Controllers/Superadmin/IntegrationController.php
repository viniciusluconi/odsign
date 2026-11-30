<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\WebhookTestController;
use App\Jobs\TestFreeTsa;
use App\Models\Integration;
use App\Models\SealCertificate;
use App\Models\Setting;
use App\Models\WhatsappTemplate;
use App\Services\Ai\AnthropicService;
use App\Services\Ai\ChatGptGrant;
use App\Services\Ai\OpenAiService;
use App\Services\Auth\AppleSignIn;
use App\Services\Auth\GoogleOAuth;
use App\Services\Billing\AsaasClient;
use App\Services\Git\GitRepository;
use App\Services\IntegrationConfigurator;
use App\Services\Marketing\ConversionDestinations;
use App\Services\Marketing\ConversionFeeds;
use App\Services\Marketing\MetaConversions;
use App\Services\Notifier;
use App\Services\Proofs\Seal\ChainValidator;
use App\Services\Proofs\Seal\SealPolicies;
use App\Services\Proofs\SealService;
use App\Services\Proofs\Timestamp\FreeTsa;
use App\Services\Sms\ComteleClient;
use App\Services\Sms\SmsMaisClient;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\StorageError;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Cnpj;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class IntegrationController extends Controller
{
    /** Campos por integração; os listados em SECRETS são mascarados e só substituídos quando reenviados. */
    public const FIELDS = [
        'asaas' => ['api_key', 'environment', 'webhook_token', 'overdue_days'],
        's3' => ['key', 'secret', 'region', 'bucket', 'endpoint'],
        'mail' => ['driver', 'host', 'port', 'username', 'password', 'encryption', 'key', 'secret', 'region', 'from_address', 'from_name'],
        'webhooks' => ['timeout'],
        'openai' => ['mode', 'model', 'effort', 'api_key', 'client_id'],
        'anthropic' => ['mode', 'api_key', 'oauth_token', 'model', 'effort'],
        'github' => ['token'],
        // WhatsApp da plataforma (Cloud API da Meta): exclusivo do Superadmin; contas e usuários não conectam o próprio.
        'whatsapp' => ['app_id', 'app_secret', 'waba_id', 'phone_number_id', 'token', 'verify_token', 'api_version'],
        // SMS da plataforma (exclusivo do Superadmin): SMS Mais (principal) e Comtele ("sms", reserva); ordem e
        // liga/desliga em Superadmin › SMS. A rota da Comtele é escolhida lá depois do teste.
        'smsmais' => ['token', 'long_sms', 'webhook_token'],
        'sms' => ['api_key', 'api', 'route', 'webhook_token'],
        // Provas do envelope concluído (globais, independentes): carimbo do tempo FreeTSA (sem credenciais) e selo
        // eletrônico ICP-Brasil da operadora (o certificado .pfx/.p12 e a senha ficam no cofre do selo, não aqui).
        'freetsa' => [],
        'icp_seal' => ['operator_cnpj', 'icp_brand'],
        // Continuar com o Google no login (cliente OAuth do tipo Aplicativo da Web; só openid, email e profile) e, no app
        // do iPhone, o Client ID do cliente do tipo iOS (docs/modulos/app-login.md).
        'google' => ['client_id', 'client_secret', 'ios_client_id'],
        // Iniciar sessão com a Apple no app do iPhone: Team ID (sem ele, o IOS_TEAM_ID), Key ID e a chave .p8 com o
        // serviço Sign in with Apple, para trocar e revogar os tokens da Apple (AppleSignIn).
        'apple' => ['team_id', 'key_id', 'private_key'],
        // Conversões para as plataformas de anúncio (ConversionDestinations), desligadas por padrão: Google Ads e
        // Microsoft Ads leem o arquivo de importação (usuário odsign e a senha gerada aqui), com o nome de cada conversão
        // como foi criada lá; a Meta recebe pela Conversions API.
        'google_ads' => ['feed_password', 'name_cadastro', 'name_ativacao', 'name_teste_iniciado', 'name_checkout_iniciado', 'name_pagamento_1', 'name_renovacao'],
        'meta_ads' => ['dataset_id', 'access_token', 'api_version', 'test_event_code', 'only_meta'],
        'microsoft_ads' => ['feed_password', 'name_cadastro', 'name_ativacao', 'name_teste_iniciado', 'name_checkout_iniciado', 'name_pagamento_1', 'name_renovacao'],
    ];

    public const SECRETS = ['api_key', 'webhook_token', 'secret', 'password', 'key', 'token', 'oauth_token', 'app_secret', 'client_secret', 'access_token', 'feed_password', 'private_key'];

    /**
     * Chaves e tokens nunca têm espaços: ao colar um token que quebrou de linha no terminal, os espaços e
     * quebras no meio são removidos (senão a credencial é recusada como inválida). Senhas ficam como vieram.
     */
    public const COMPACT = ['api_key', 'webhook_token', 'secret', 'key', 'token', 'oauth_token', 'app_secret', 'app_id', 'waba_id', 'phone_number_id', 'verify_token', 'client_id', 'client_secret', 'access_token', 'dataset_id', 'test_event_code', 'ios_client_id', 'team_id', 'key_id'];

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
        if ($type === 'anthropic') {
            $creds['mode'] = ($creds['mode'] ?? null) ?: AnthropicService::DEFAULT_MODE;
        }
        $masked = collect(self::FIELDS[$type])->mapWithKeys(fn ($f) => [$f => in_array($f, self::SECRETS, true) && ! empty($creds[$f]) ? '••••'.substr((string) $creds[$f], -4) : ($creds[$f] ?? null)])->all();

        return [
            'type' => $type, 'active' => (bool) $i?->active, 'credentials' => $masked,
            'last_tested_at' => $i?->last_tested_at?->toIso8601String(), 'last_test_ok' => $i?->last_test_ok, 'last_error' => $i?->last_error,
        ];
    }

    /**
     * Integrações com a página no próprio canal (Superadmin › WhatsApp e › SMS, aba Conexão): a lista de Integrações só
     * mostra a situação delas e leva para lá; os links antigos (?tab=whatsapp, smsmais, sms) também.
     */
    public const CHANNEL_PAGES = ['whatsapp' => 'superadmin.whatsapp.index', 'smsmais' => 'superadmin.sms.index', 'sms' => 'superadmin.sms.index'];

    public function index(Request $request): Response|RedirectResponse
    {
        if ($page = self::CHANNEL_PAGES[(string) $request->input('tab')] ?? null) {
            return redirect()->route($page, ['tab' => 'conexao']);
        }

        $grant = new ChatGptGrant($request->user()->id);

        return Inertia::render('Superadmin/Integrations', [
            'integrations' => collect(array_keys(self::FIELDS))->mapWithKeys(fn ($type) => [$type => self::presented($type)]),
            'webhookUrl' => route('webhooks.asaas'),
            // Arquivos de importação de conversões (Google Ads e Microsoft Ads): endereço e usuário (a senha fica na integração).
            'conversionFeeds' => ['user' => ConversionDestinations::FEED_USER, 'google' => route('conversions.feed', 'google'), 'microsoft' => route('conversions.feed', 'microsoft'), 'counts' => ConversionDestinations::counts()],
            'webhookTestUrl' => route('webhooks.test-receiver'),
            // Continuar com o Google: endereço de retorno e domínio para cadastrar no Google Cloud.
            'google' => ['redirect_uri' => GoogleOAuth::redirectUri(), 'origin' => rtrim((string) config('app.url'), '/'), 'domain' => config('site.domain')],
            // Iniciar sessão com a Apple: o app (Bundle ID) e o Team ID do .env, que a integração pode trocar.
            'apple' => ['bundle_id' => config('mobile.ios.bundle_id'), 'team_id' => config('mobile.ios.team_id') ?: null],
            'gitRemote' => (function () {
                $git = app(GitRepository::class);

                return $git->isRepo() ? ['url' => $git->remoteUrl(), 'branch' => $git->branch()] : null;
            })(),
            'envFallback' => self::envFallback(),
            'openai' => ['callback' => ChatGptGrant::callback(), 'connected' => $grant->connected((string) Integration::where('type', 'openai')->first()?->credential('client_id')), 'selected' => $grant->selected()],
            'anthropicModels' => collect(AnthropicService::MODELS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'anthropicModes' => collect(AnthropicService::MODES)->map(fn ($m, $value) => ['value' => $value] + $m)->values(),
            'anthropicEfforts' => collect(AnthropicService::EFFORTS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'tab' => $request->input('tab', 'overview'),
            // Aplicativos conectados (OAuth): cadastrados pelo php artisan oauth:client.
            'oauthClients' => fn () => OAuthClientController::overview(),
            'freetsa' => FreeTsa::publicInfo() + ['test_pending' => Cache::has(TestFreeTsa::PENDING_KEY), 'test_result' => Cache::get('proofs:freetsa:test-result'), 'tries' => (int) config('proofs.freetsa.tries'), 'min_interval_ms' => (int) config('proofs.freetsa.min_interval_ms')],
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
        return ['s3' => env('DOCUMENTS_DISK') === 's3' && (bool) env('AWS_BUCKET'), 'mail' => config('mail.default') !== 'log', 'asaas' => (bool) env('ASAAS_API_KEY'), 'webhooks' => false, 'anthropic' => (bool) (config('services.anthropic.mode') === 'subscription' ? config('services.anthropic.oauth_token') : config('services.anthropic.key')), 'github' => (bool) config('services.github.token'), 'whatsapp' => (bool) (env('WHATSAPP_TOKEN') && env('WHATSAPP_WABA_ID') && env('WHATSAPP_PHONE_NUMBER_ID')), 'sms' => (bool) config('services.sms.api_key'), 'smsmais' => (bool) config('services.smsmais.token'), 'freetsa' => false, 'icp_seal' => false, 'google' => false, 'apple' => false, 'google_ads' => false, 'meta_ads' => false, 'microsoft_ads' => false];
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
            'openai' => [
                'credentials.mode' => ['nullable', 'in:api'],
                'credentials.api_key' => ['nullable', 'string', 'max:1024'],
                'credentials.model' => ['nullable', Rule::in(OpenAiService::MODELS)],
                'credentials.effort' => ['nullable', 'in:'.implode(',', array_keys(OpenAiService::EFFORTS))],
                'credentials.client_id' => ['nullable', 'string', 'max:200', 'not_in:dynamic_agent_client'],
            ],
            'anthropic' => [
                'credentials.mode' => ['nullable', 'in:'.implode(',', array_keys(AnthropicService::MODES))],
                'credentials.model' => ['nullable', 'in:'.implode(',', array_keys(AnthropicService::MODELS))],
                'credentials.effort' => ['nullable', 'in:'.implode(',', array_keys(AnthropicService::EFFORTS))],
            ],
            'asaas' => [
                'credentials.environment' => ['nullable', 'in:sandbox,production'],
                'credentials.overdue_days' => ['nullable', 'integer', 'min:0', 'max:120'],
            ],
            // Remetente inválido ou porta fora da faixa derrubariam todos os envios (convites, lembretes, senha).
            'mail' => [
                'credentials.driver' => ['nullable', 'in:smtp,ses'],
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
                'credentials.api_version' => ['nullable', 'regex:/^v\d{2,3}\.0$/'],
            ],
            'sms' => [
                'credentials.api' => ['nullable', 'in:'.implode(',', array_keys(ComteleClient::APIS))],
                'credentials.route' => ['nullable', 'integer', 'min:1'],
                'credentials.webhook_token' => self::smsWebhookTokenRule(),
            ],
            'smsmais' => [
                'credentials.token' => ['nullable', 'string', 'max:255'],
                'credentials.long_sms' => ['nullable', 'boolean'],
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
            'google_ads', 'microsoft_ads' => collect(ConversionDestinations::EVENTS)->mapWithKeys(fn ($e) => ["credentials.name_{$e}" => ['nullable', 'string', 'max:100']])->all(),
            'meta_ads' => [
                'credentials.dataset_id' => ['nullable', 'string', 'max:40', 'regex:/^\d*$/'],
                'credentials.access_token' => ['nullable', 'string', 'max:600'],
                'credentials.api_version' => ['nullable', 'regex:/^v\d{2,3}\.0$/'],
                'credentials.test_event_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9]*$/'],
                'credentials.only_meta' => ['nullable', 'boolean'],
            ],
            'icp_seal' => ['credentials.operator_cnpj' => ['nullable', 'string', 'max:20', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && ! Cnpj::valid($value)) {
                    $fail('Informe um CNPJ válido.');
                }
            }], 'credentials.icp_brand' => ['nullable', 'boolean']],
            default => [],
        }, ['credentials.client_id.regex' => 'Cole o Client ID como o Google mostra (termina em .apps.googleusercontent.com).', 'credentials.ios_client_id.regex' => 'Cole o Client ID como o Google mostra (termina em .apps.googleusercontent.com).', 'credentials.team_id.regex' => 'O Team ID tem 10 letras maiúsculas e números.', 'credentials.key_id.regex' => 'O Key ID tem 10 letras maiúsculas e números.', 'credentials.app_id.regex' => 'Use só os números do ID.', 'credentials.waba_id.regex' => 'Use só os números do ID.', 'credentials.phone_number_id.regex' => 'Use só os números do ID.', 'credentials.api_version.regex' => 'Use o formato v27.0.', 'credentials.region.regex' => 'Use o código da região, como sa-east-1 (no Cloudflare R2, auto).', 'credentials.bucket.regex' => 'Use só o nome do bucket (letras, números, pontos e hífens), sem s3:// nem pastas.', 'credentials.endpoint.url' => 'Informe o endereço completo, com https:// (ex.: https://s3.wasabisys.com).'], ['credentials.region' => 'região', 'credentials.bucket' => 'bucket', 'credentials.endpoint' => 'endpoint', 'credentials.app_id' => 'ID do app', 'credentials.waba_id' => 'ID da conta WhatsApp Business', 'credentials.phone_number_id' => 'ID do número', 'credentials.verify_token' => 'token de verificação', 'credentials.api_version' => 'versão da Graph API', 'credentials.api' => 'painel da Comtele', 'credentials.route' => 'rota de envio', 'credentials.long_sms' => 'SMS longo', 'credentials.webhook_token' => 'token do webhook', 'credentials.operator_cnpj' => 'CNPJ da operadora', 'credentials.timeout' => 'tempo limite', 'credentials.mode' => 'conexão', 'credentials.model' => 'modelo', 'credentials.effort' => 'esforço', 'credentials.environment' => 'ambiente', 'credentials.overdue_days' => 'dias para suspensão', 'credentials.driver' => 'envio por', 'credentials.port' => 'porta', 'credentials.encryption' => 'segurança', 'credentials.from_address' => 'remetente (e-mail)', 'credentials.from_name' => 'remetente (nome)', 'credentials.client_id' => 'Client ID', 'credentials.client_secret' => 'Client secret', 'credentials.ios_client_id' => 'Client ID do iOS', 'credentials.team_id' => 'Team ID', 'credentials.key_id' => 'Key ID', 'credentials.private_key' => 'chave .p8']);
        $i = Integration::firstOrNew(['type' => $type]);
        $current = $i->credentials ?? [];
        foreach (self::FIELDS[$type] as $f) {
            if (! $request->has("credentials.{$f}")) {
                continue;
            }
            $v = $request->input("credentials.{$f}");
            if (in_array($f, self::SECRETS, true) && (is_string($v) && str_starts_with($v, '••••'))) {
                continue; // valor mascarado: manter o atual
            }
            $current[$f] = in_array($f, self::COMPACT, true) && is_string($v) ? preg_replace('/\s+/u', '', $v) : $v;
        }
        if ($type === 'webhooks' && empty($current['timeout'])) {
            $current['timeout'] = 10;
        }
        if ($type === 'whatsapp') {
            // Token de verificação do webhook gerado aqui (a Meta pede o mesmo valor na configuração do webhook).
            $current['verify_token'] = ($current['verify_token'] ?? null) ?: Str::random(40);
            $current['api_version'] = ($current['api_version'] ?? null) ?: MetaClient::DEFAULT_VERSION;
        }
        if ($type === 'sms' || $type === 'smsmais') {
            // Os provedores de SMS não assinam os callbacks: o token secreto vai na URL do webhook (gerado uma vez, aqui).
            $current['webhook_token'] = ($current['webhook_token'] ?? null) ?: Str::random(40);
        }
        if ($type === 'sms') {
            $current['api'] = ($current['api'] ?? null) ?: 'v4';
        }
        if ($type === 'smsmais') {
            $current['long_sms'] = filter_var($current['long_sms'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        if ($type === 'google_ads' || $type === 'microsoft_ads') {
            // Senha do arquivo de importação (Basic, usuário odsign): gerada uma vez, aqui.
            $current['feed_password'] = ($current['feed_password'] ?? null) ?: Str::random(40);
        }
        if ($type === 'meta_ads') {
            $current['only_meta'] = filter_var($current['only_meta'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $current['api_version'] = ($current['api_version'] ?? null) ?: MetaClient::DEFAULT_VERSION;
        }
        if ($type === 'anthropic') {
            $current['mode'] = ($current['mode'] ?? null) ?: AnthropicService::DEFAULT_MODE;
            $current['model'] = ($current['model'] ?? null) ?: AnthropicService::DEFAULT_MODEL;
            $current['effort'] = ($current['effort'] ?? null) ?: AnthropicService::DEFAULT_EFFORT;
        }
        // Sem bucket o S3 não troca o disco de documentos (IntegrationConfigurator): ficaria "ativo" sem efeito nenhum.
        if ($type === 's3' && $request->boolean('active', (bool) $i->active) && ! trim((string) ($current['bucket'] ?? ''))) {
            return back()->withErrors(['credentials.bucket' => 'Informe o bucket antes de ativar o armazenamento S3.'])->with('error', 'Informe o bucket antes de ativar o armazenamento S3.');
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
        if ($type === 'openai' && $request->boolean('active', (bool) $i->active) && ! (new OpenAiService($current))->configured()) {
            return back()->with('error', 'Informe a chave da API antes de ativar a integração da plataforma.');
        }
        $i->credentials = $current;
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
        if (! WhatsappTemplate::exists()) {
            try {
                $whatsapp->syncTemplates($client);
            } catch (\Throwable) {
                // Sem permissão de leitura dos modelos: o teste da conexão continua válido.
            }
        }
        $status = (string) ($number['status'] ?? '');

        return 'Conectado: '.($snapshot['waba']['name'] ?? 'conta WhatsApp Business').' · '.($number['verified_name'] ?? '').' '.($number['display_phone_number'] ?? '')
            .($status && $status !== 'CONNECTED' ? " (situação do número: {$status})" : '').'.';
    }

    /**
     * Confere a API key (saldo) e, no Painel Novo, as rotas contratadas com as credenciais salvas (mesmo com a
     * integração desligada); guarda o retrato para Superadmin › SMS. Sem rota escolhida, usa a única disponível.
     */
    public static function testSms(Integration $i): string
    {
        $c = $i->credentials ?? [];
        $client = ComteleClient::fromCredentials($c);
        if (! $client->hasKey()) {
            throw new \RuntimeException('Informe a API key da Comtele antes de testar.');
        }
        $snapshot = app(SmsService::class)->refreshSnapshot('comtele', $client);
        if ($snapshot['error']) {
            throw new \RuntimeException($snapshot['error']);
        }
        $balance = $snapshot['balance'] !== null ? ' · saldo '.number_format((float) $snapshot['balance'], 2, ',', '.') : '';
        if ($client->api() === 'legacy') {
            return 'Conectado ao Painel Antigo da Comtele'.$balance.'. Sem webhook de status nesse painel: o histórico mostra só se o SMS foi aceito.';
        }
        $routes = collect($snapshot['routes']);
        if ($routes->isEmpty()) {
            throw new \RuntimeException('A chave funciona, mas a conta não tem rotas de envio contratadas. Fale com a Comtele.');
        }
        if (! $client->route() && $routes->count() === 1) {
            $c['route'] = $routes->first()['id'];
            $i->credentials = $c;
            $i->save();
            app(IntegrationConfigurator::class)->apply();
        } elseif ($client->route() && ! $routes->contains(fn ($r) => $r['id'] === $client->route())) {
            throw new \RuntimeException('A rota '.$client->route().' não pertence a esta conta. Escolha uma das rotas em Superadmin › SMS.');
        }
        $route = $routes->firstWhere('id', (int) ($c['route'] ?? 0));

        return 'Conectado à Comtele'.$balance.' · '.($route ? 'rota '.$route['name'] : $routes->count().' rotas disponíveis: escolha a de envio em Superadmin › SMS').'.';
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
                    if (($c['driver'] ?? 'smtp') !== 'ses' && ! trim((string) ($c['host'] ?? ''))) {
                        throw new \RuntimeException('Informe o servidor SMTP antes de testar.');
                    }
                    config(IntegrationConfigurator::mailConfig($c));
                    if ($from = Setting::get('mail.from_address')) {
                        config(['mail.from.address' => $from]);
                    }
                    if ($fromName = Setting::get('mail.from_name')) {
                        config(['mail.from.name' => $fromName]);
                    }
                    Mail::purge(config('mail.default'));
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
                case 'sms':
                    $msg = self::testSms($i);
                    $ok = true;
                    break;
                case 'smsmais':
                    $msg = self::testSmsMais($i);
                    $ok = true;
                    break;
                case 'freetsa':
                    // Pela fila, com o mesmo limite global de 1 requisição por segundo; o resultado aparece na tela.
                    Cache::put(TestFreeTsa::PENDING_KEY, now()->toIso8601String(), 300);
                    TestFreeTsa::dispatch();

                    return back()->with('success', 'Teste da FreeTSA enviado para a fila. O resultado aparece aqui em instantes.');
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
                case 'google_ads':
                case 'microsoft_ads':
                    $destination = $type === 'google_ads' ? 'google' : 'microsoft';
                    $names = collect(ConversionDestinations::EVENTS)->filter(fn ($e) => trim((string) ($c["name_{$e}"] ?? '')) !== '')->count();
                    if (! $names) {
                        throw new \RuntimeException('Informe o nome de pelo menos uma conversão, igual ao criado na plataforma.');
                    }
                    $lines = max(0, substr_count(app(ConversionFeeds::class)->csv($destination, false), "\n") - 2);
                    $ok = true;
                    $msg = "Arquivo pronto: {$lines} conversões, {$names} nomes de conversão configurados.";
                    break;
                case 'meta_ads':
                    $msg = MetaConversions::test($c);
                    $ok = true;
                    break;
                case 'openai':
                    (new OpenAiService($c))->complete('Teste de conexão do ODSign.', 'Responda apenas OK.', 1024);
                    $ok = true;
                    $msg = 'A OpenAI concluiu uma solicitação com o modelo e a conexão selecionados.';
                    break;
                case 'anthropic':
                    $ai = new AnthropicService($c['api_key'] ?? null, $c['model'] ?? null, $c['effort'] ?? null, $c['mode'] ?? null, $c['oauth_token'] ?? null);
                    $ok = true;
                    $msg = 'Conectado: '.$ai->test().' disponível'.($ai->mode() === 'subscription' ? ' pela assinatura (Claude Code)' : ' pela API').'.';
                    break;
            }
        } catch (\Throwable $e) {
            $error = Str::limit($e->getMessage(), 500);
        }
        $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => $ok, 'last_error' => $ok ? null : ($error ?? ($msg ?? 'Falha'))])->save();

        return back()->with($ok ? 'success' : 'error', $ok ? ($msg ?? 'Conexão OK.') : 'Falha: '.($error ?? $msg ?? 'erro desconhecido'));
    }
}
