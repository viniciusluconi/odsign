<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\SiteApiKey;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Billing\PlanCatalog;
use App\Services\Docs\OpenApiSpec;
use App\Services\Marketing\SiteMetrics;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Services\SignupService;
use App\Services\Support\SiteSupport;
use App\Support\Brand;
use App\Support\Branding;
use App\Support\LegalInfo;
use App\Support\Phone;
use App\Support\SignupOrigin;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * API pública que o site e a central de ajuda consomem (eles ficam fora deste app): os dados das páginas (marca, planos,
 * dados legais, eventos e referência da API), o contrato OpenAPI e, com a chave do site (SiteApiKey), o Fale conosco, o
 * chat do atendimento (canal "site", SiteSupport; o token da conversa vem no cabeçalho X-Chat-Token, guardado pelo site
 * num cookie dele) e a medição das páginas (SiteMetrics). O IP e o navegador de quem está no site vêm em X-Visitor-Ip e
 * X-Visitor-Agent.
 */
class PublicSiteController extends Controller
{
    public const CONTACT_SUBJECTS = ['comercial' => 'Planos e contratação', 'suporte' => 'Suporte no uso do app', 'cobranca' => 'Cobrança e pagamento', 'parcerias' => 'Parcerias e integrações', 'privacidade' => 'Privacidade e proteção de dados (LGPD)', 'outro' => 'Outro assunto'];

    /**
     * Conversas começadas por IP na hora e no dia, no total do dia e por celular na hora: [máximo, segundos] (os mesmos
     * números de antes, quando o chat respondia pelo próprio domínio do site).
     */
    public const START_LIMITS = [
        'ip' => [10, 3600],
        'ip-day' => [40, 86400],
        'all' => [300, 86400],
        'phone' => [3, 3600],
    ];

    /** Tudo o que as páginas do site e da central precisam do app, numa leitura só (o site guarda em cache). */
    public function site(PlanCatalog $catalog): JsonResponse
    {
        $offers = $catalog->offers();
        $legal = LegalInfo::get();
        $contact = trim((string) Setting::get('mail.contact_url', ''));
        $logo = Branding::logoPath();
        $favicon = Branding::logoPath('favicon');
        try {
            $free = app(SignupService::class)->plan();
        } catch (\Throwable) {
            $free = null;
        }

        return response()->json([
            'brand' => [
                'name' => Brand::name(),
                'logo_url' => $logo ? Notifier::url(Branding::SLOTS['app'][2], ['v' => pathinfo($logo, PATHINFO_FILENAME)]) : null,
                'favicon_url' => $favicon ? Notifier::url(Branding::SLOTS['favicon'][2], ['v' => pathinfo($favicon, PATHINFO_FILENAME)]) : null,
            ],
            'links' => [
                'app_url' => rtrim((string) config('app.url'), '/'),
                'support_url' => CheckoutController::supportUrl(),
                'contact_url' => $contact === '' ? null : (filter_var($contact, FILTER_VALIDATE_EMAIL) ? 'mailto:'.$contact : $contact),
            ],
            'legal' => array_intersect_key($legal, array_flip(['company', 'cnpj', 'address', 'dpo_name', 'dpo_email', 'report', 'report_url'])),
            'free_plan' => ['name' => $free?->name ?? 'gratuito', 'days' => $free?->freeDays() ?? Plan::DEFAULT_FREE_DAYS],
            'plans' => [
                'offers' => $offers,
                'max_savings' => $catalog->maxSavings($offers),
                'unlimited' => $catalog->unlimited($offers),
                'comparison' => $catalog->comparison($offers),
                'included' => $catalog->included($offers),
            ],
            'webhook_events' => Webhook::EVENTS,
            'api' => [
                'version' => OpenApiSpec::VERSION,
                'base_url' => OpenApiSpec::baseUrl(),
                'app_url' => OpenApiSpec::appUrl(),
                'sample_id' => OpenApiSpec::SAMPLE_ID,
                'events' => OpenApiSpec::EVENT_DESCRIPTIONS,
                'examples' => collect(array_keys(OpenApiSpec::EVENT_DESCRIPTIONS))->mapWithKeys(fn (string $e) => [$e => OpenApiSpec::exampleWebhook($e)])->all(),
                'response_refs' => OpenApiSpec::RESPONSE_REFS,
            ],
            'chat' => ['enabled' => SiteSupport::enabled()],
        ], 200, ['Cache-Control' => 'public, max-age=60'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Contrato OpenAPI 3.1 (Postman, Insomnia, Swagger, geradores de SDK), liberado para qualquer origem. */
    public function openApi(string $format): Response
    {
        $yaml = $format === 'yaml';

        return response($yaml ? OpenApiSpec::yaml() : OpenApiSpec::json(), 200, [
            'Content-Type' => $yaml ? 'application/yaml; charset=UTF-8' : 'application/json; charset=UTF-8',
            'Content-Disposition' => 'inline; filename="'.Str::slug(Brand::name()).'-openapi.'.($yaml ? 'yaml' : 'json').'"',
            'Access-Control-Allow-Origin' => '*',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    /**
     * Fale conosco do site (o site já conferiu o campo-isca e o tempo de preenchimento): e-mail para a equipe do
     * Superadmin, com resposta direta para quem escreveu, e o aviso no sino.
     */
    public function contact(Request $request, Notifier $notifier): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:120'],
            'subject' => ['required', Rule::in(array_keys(self::CONTACT_SUBJECTS))],
            'message' => ['required', 'string', 'min:10', 'max:4000'],
            'origin' => ['nullable', 'array'],
            'host' => ['nullable', 'string', 'max:190'],
        ], [], ['name' => 'nome', 'email' => 'e-mail', 'phone' => 'telefone', 'company' => 'empresa', 'subject' => 'assunto', 'message' => 'mensagem']);
        $subject = self::CONTACT_SUBJECTS[$data['subject']];
        $host = preg_match('/^[a-z0-9.\-]{1,190}$/i', (string) ($data['host'] ?? '')) ? (string) $data['host'] : (string) config('site.domain');
        // A origem da visita (a consulta que o site repassou), limpa pelas mesmas regras do cadastro.
        $query = array_filter((array) ($data['origin'] ?? []), fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH);
        $origin = SignupOrigin::label(SignupOrigin::fromRequest(Request::create('https://'.$host.'/contato', 'GET', $query)));

        app(PlatformAlerts::class)->contact($data, $subject);
        $team = User::where('is_superadmin', true)->where('status', 'active')->pluck('email')->filter()->unique();
        foreach ($team as $to) {
            $notifier->plain($to, 'Fale conosco: '.$subject, 'Nova mensagem pelo site', [], null, null, null, [
                'icon' => 'lembrete',
                'illustration' => 'atendimento',
                'lead' => 'Mensagem enviada pelo formulário Fale conosco de '.$host.'. Responda direto a este e-mail.',
                'replyToEmail' => $data['email'],
                'details' => array_values(array_filter([
                    ['label' => 'Nome', 'value' => $data['name']],
                    ['label' => 'E-mail', 'value' => $data['email']],
                    ! empty($data['phone']) ? ['label' => 'Telefone', 'value' => $data['phone']] : null,
                    ! empty($data['company']) ? ['label' => 'Empresa', 'value' => $data['company']] : null,
                    ['label' => 'Assunto', 'value' => $subject],
                    $origin ? ['label' => 'Origem', 'value' => $origin] : null,
                ])),
                'messages' => [['label' => 'Mensagem de '.$data['name'], 'text' => $data['message']]],
            ]);
        }

        return $this->json(['ok' => true], 202);
    }

    /**
     * Fim do roteiro do chat (a pergunta, o nome e o WhatsApp): a conversa e o token dela, que o site guarda no cookie
     * dele. Erros de nome e de celular voltam no campo de cada um, para o roteiro perguntar de novo.
     */
    public function chatStart(Request $request, SiteSupport $support): JsonResponse
    {
        $this->chatOn();
        $validator = Validator::make($request->all(), [
            'nome' => ['required', 'string', 'max:120'],
            'celular' => ['required', 'string', 'max:30', Phone::rule()],
            'mensagem' => ['required', 'string', 'max:'.SiteSupport::MAX_LENGTH],
            'pagina' => ['nullable', 'string', 'max:500'],
            'referencia' => ['nullable', 'string', 'max:500'],
            'utm' => ['nullable', 'array'],
            '_hp' => ['nullable', 'max:0'],
            '_t' => ['required', 'integer'],
        ], ['celular.required' => 'Informe o seu WhatsApp com DDD.'], ['nome' => 'nome', 'celular' => 'WhatsApp', 'mensagem' => 'mensagem']);
        $errors = $validator->errors();
        if ($errors->hasAny(['_hp', '_t']) || SiteSupport::tooFast($request->input('_t'))) {
            return $this->json(['message' => 'Não foi possível enviar. Atualize a página e tente de novo.', 'errors' => (object) []], 422);
        }
        $data = $validator->validate();
        if (SiteSupport::cleanName((string) $data['nome']) === '' || trim((string) $data['mensagem']) === '') {
            throw ValidationException::withMessages(array_filter([
                'nome' => SiteSupport::cleanName((string) $data['nome']) === '' ? 'Informe o seu nome.' : null,
                'mensagem' => trim((string) $data['mensagem']) === '' ? 'Escreva a mensagem.' : null,
            ]));
        }
        $ip = SiteApiKey::visitorIp($request);
        $keys = [
            'ip' => 'site-chat-start:'.$ip,
            'ip-day' => 'site-chat-start-day:'.$ip,
            'all' => 'site-chat-start-all',
            'phone' => 'site-chat-start-phone:'.sha1((string) Phone::normalize((string) $data['celular'])),
        ];
        foreach ($keys as $limit => $key) {
            if (RateLimiter::tooManyAttempts($key, self::START_LIMITS[$limit][0])) {
                return $this->json(['message' => $limit === 'phone'
                    ? 'Muitas conversas começadas com este WhatsApp na última hora. Tente de novo mais tarde.'
                    : 'Muitas conversas começadas agora. Tente de novo mais tarde ou escreva pelo formulário de contato.'], 429);
            }
        }
        foreach ($keys as $limit => $key) {
            RateLimiter::hit($key, self::START_LIMITS[$limit][1]);
        }

        [$token, $c] = $support->start($data, [
            'page' => SiteSupport::page($data['pagina'] ?? null, (string) config('site.domain')),
            'referrer' => SiteSupport::referrer($data['referencia'] ?? null),
            'utm' => SiteSupport::utm($data['utm'] ?? null),
        ]);

        return $this->json(['thread' => $support->thread($c), 'token' => $token], 201);
    }

    /** Mensagens (com depois, só as novas), quem está escrevendo e o andamento. Com o chat aberto, conta como visto. */
    public function chatShow(Request $request, SiteSupport $support): JsonResponse
    {
        $c = $this->conversation($request, $support);
        $data = $request->validate(['depois' => ['nullable', 'integer', 'min:0'], 'aberto' => ['nullable', 'boolean']]);

        return $this->json($support->thread($c, (int) ($data['depois'] ?? 0), $request->boolean('aberto', true)));
    }

    /** Mensagem da pessoa (ou o botão Falar com a equipe, intent "human"), com a página em que ela está. */
    public function chatSend(Request $request, SiteSupport $support): JsonResponse
    {
        $c = $this->conversation($request, $support);
        $data = $request->validate([
            'text' => ['nullable', 'required_unless:intent,human', 'string', 'max:'.SiteSupport::MAX_LENGTH],
            'intent' => ['nullable', 'in:text,human'],
            'pagina' => ['nullable', 'string', 'max:500'],
            'depois' => ['nullable', 'integer', 'min:0'],
        ], [], ['text' => 'mensagem']);
        $human = ($data['intent'] ?? 'text') === 'human';
        $text = $human ? 'Falar com a equipe' : trim((string) $data['text']);
        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'Escreva a mensagem.']);
        }
        $support->receiveSite($c, $text, $human ? 'human' : 'text', SiteSupport::page($data['pagina'] ?? null, (string) config('site.domain')));

        return $this->json($support->thread($c->refresh(), (int) ($data['depois'] ?? 0)));
    }

    /** Resposta à pergunta das dicas e ofertas pelo WhatsApp: a prova do aceite leva o IP e o navegador de quem está no site. */
    public function chatOffers(Request $request, SiteSupport $support): JsonResponse
    {
        $c = $this->conversation($request, $support);
        $data = $request->validate(['aceite' => ['required', 'boolean']], [], ['aceite' => 'resposta']);
        $support->offers($c, (bool) $data['aceite'], SiteApiKey::visitorIp($request), SiteApiKey::visitorAgent($request));

        return $this->json($support->thread($c->refresh(), (int) $request->integer('depois')));
    }

    /** Nota de 1 a 5 do atendimento (os botões que aparecem depois que a IA encerra). */
    public function chatRate(Request $request, SiteSupport $support): JsonResponse
    {
        $c = $this->conversation($request, $support);
        $data = $request->validate(['nota' => ['required', 'integer', 'min:1', 'max:5']], [], ['nota' => 'nota']);
        if (! $support->rate($c, (int) $data['nota'])) {
            throw ValidationException::withMessages(['nota' => 'Este atendimento não está esperando uma nota.']);
        }

        return $this->json($support->thread($c->refresh()));
    }

    /**
     * Página vista (kind "view") ou clique num botão de chamada ("click") no site: as somas sem cookie de SiteMetrics,
     * com o endereço, o Referer e o navegador que o site repassou. Nunca falha para o site.
     */
    public function metrics(Request $request, SiteMetrics $metrics): Response
    {
        $data = Validator::make($request->all(), [
            'kind' => ['required', 'in:view,click'],
            'url' => ['required', 'string', 'max:2000'],
            'referer' => ['nullable', 'string', 'max:2000'],
            'agent' => ['nullable', 'string', 'max:500'],
            'purpose' => ['nullable', 'string', 'max:60'],
            'button' => ['nullable', 'string', 'max:40'],
        ]);
        // Só páginas do site e da central de ajuda (os domínios de config('site')).
        if ($data->fails()) {
            return response()->noContent()->header('Cache-Control', 'no-store');
        }
        $data = $data->validated();
        $host = mb_strtolower((string) parse_url($data['url'], PHP_URL_HOST));
        $site = array_filter([mb_strtolower((string) config('site.domain')), mb_strtolower((string) config('site.docs_domain'))]);
        if (! in_array(parse_url($data['url'], PHP_URL_SCHEME), ['http', 'https'], true) || ! in_array($host, $site, true)) {
            return response()->noContent()->header('Cache-Control', 'no-store');
        }
        $server = array_filter([
            'HTTP_USER_AGENT' => $data['agent'] ?? null,
            'HTTP_REFERER' => $data['referer'] ?? null,
            'HTTP_SEC_PURPOSE' => $data['purpose'] ?? null,
        ]);
        try {
            $visit = Request::create($data['url'], 'GET', [], [], [], $server);
            if ($data['kind'] === 'view') {
                $metrics->visit($visit, response('', 200, ['Content-Type' => 'text/html; charset=UTF-8']));
            } elseif (preg_match('/^[a-z0-9-]{1,40}$/', (string) ($data['button'] ?? ''))) {
                parse_str((string) parse_url($data['url'], PHP_URL_QUERY), $query);
                $metrics->click($visit, $data['url'], (string) $data['button'], is_array($query) ? $query : []);
            }
        } catch (\Throwable) {
            // A medição nunca derruba nada.
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    /** Chat desligado: 403 (o site esconde o botão quando /api/public/site diz que está desligado). */
    protected function chatOn(): void
    {
        if (! SiteSupport::enabled()) {
            throw new HttpResponseException($this->json(['message' => 'O chat do atendimento não está disponível agora.'], 403));
        }
    }

    /** A conversa do token (X-Chat-Token); sem ela, 404 (o site apaga o cookie dele). */
    protected function conversation(Request $request, SiteSupport $support): SupportConversation
    {
        $this->chatOn();
        $c = $support->conversationByToken((string) $request->header('X-Chat-Token'));
        if (! $c) {
            throw new HttpResponseException($this->json(['message' => 'Conversa não encontrada.'], 404));
        }

        return $c;
    }

    /** @param  array<string, mixed>  $data */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
