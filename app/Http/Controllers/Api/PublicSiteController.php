<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RecordAccess;
use App\Http\Middleware\SiteApiKey;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Billing\PlanCatalog;
use App\Services\Docs\OpenApiSpec;
use App\Services\Links\FreeLinks;
use App\Services\Links\LinkTarget;
use App\Services\Marketing\SiteMetrics;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Services\SignupService;
use App\Support\Brand;
use App\Support\Branding;
use App\Support\LegalInfo;
use App\Support\SignupOrigin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * API pública que o site e a central de ajuda consomem (eles ficam fora deste app): os dados das páginas (marca, planos,
 * dados legais, eventos e referência da API), o contrato OpenAPI e, com a chave do site (SiteApiKey), o Fale conosco, os
 * links curtos grátis (FreeLinks) e a medição das páginas (SiteMetrics). O IP e o navegador de quem está no site vêm em
 * X-Visitor-Ip e X-Visitor-Agent.
 */
class PublicSiteController extends Controller
{
    public const CONTACT_SUBJECTS = ['comercial' => 'Planos e contratação', 'suporte' => 'Suporte no uso do app', 'cobranca' => 'Cobrança e pagamento', 'parcerias' => 'Parcerias e integrações', 'privacidade' => 'Privacidade e proteção de dados (LGPD)', 'outro' => 'Outro assunto'];

    /** Tudo o que as páginas do site e da central precisam do app, numa leitura só (o site guarda em cache). */
    public function site(PlanCatalog $catalog, FreeLinks $links): JsonResponse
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
                // Verificação pública (verificar.odsign.com.br): o endereço que o site, os termos e a privacidade mostram.
                'verify_url' => rtrim(Notifier::url('verify.show'), '/'),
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
                // Pague pelo uso e excedente à venda para todos: preços, faixas, grátis e o limite das contas novas; senão, null.
                'usage' => $catalog->usage(),
            ],
            // Links curtos grátis, sem conta: quantos por pessoa. Null: o site não mostra o campo, o item do menu nem a página.
            'free_links' => $links->available() ? ['limit' => FreeLinks::LIMIT] : null,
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
            'email' => ['required', 'email:filter', 'max:190'],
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
     * Link curto grátis, sem conta (FreeLinks): `url`, o endereço de quem está no site, e `browser`, o código que o site guarda no navegador
     * dele. Com os links da pessoa já criados, 429 com `over`, e o site abre a janela dos planos.
     */
    public function link(Request $request, FreeLinks $links): JsonResponse
    {
        if (! $links->available()) {
            return $this->json(['message' => 'A criação de links grátis está fora do ar. Tente de novo mais tarde.'], 503);
        }
        $data = $request->validate([
            'url' => ['required', 'string', 'max:'.(LinkTarget::MAX * 2)],
            'browser' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{20,64}$/'],
        ], ['url.required' => 'Cole o endereço que você quer encurtar.'], ['url' => 'endereço']);
        $ip = SiteApiKey::visitorIp($request);
        // Quem publica um link é a pessoa, e não o servidor do site: é o endereço dela que vai ao registro de acesso.
        $request->attributes->set(RecordAccess::VISITOR, $ip);
        [$link, $left] = $links->create($data['url'], $ip, $data['browser'] ?? null);

        return $link
            ? $this->json(['link' => $link->address(), 'left' => $left], 201)
            : $this->json(['message' => 'Os '.FreeLinks::LIMIT.' links grátis deste navegador ou desta rede de internet já foram criados.', 'over' => true, 'left' => 0], 429);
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

    /** @param  array<string, mixed>  $data */
    protected function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
