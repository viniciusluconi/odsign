<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\Concerns\ListsFailedSends;
use App\Models\Integration;
use App\Models\Setting;
use App\Models\SupportContact;
use App\Models\User;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\IntegrationConfigurator;
use App\Services\Journeys\JourneyService;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Superadmin › WhatsApp, com tudo do canal num lugar só (as mesmas abas do SMS): Visão geral (números conectados e conta),
 * Mensagens (o modelo de cada ação da plataforma), Modelos (criar, ver, editar, excluir, sincronizar), Jornadas, Envios
 * com falha e Conexão (credenciais, teste e webhook; salvas e testadas pelas rotas de Integrações, com a mesma validação
 * e cifra). As conversas (tudo o que foi enviado e recebido) ficam em Superadmin › Atendimento (WhatsAppChatController).
 */
class WhatsAppController extends Controller
{
    use ListsFailedSends;

    public function __construct(protected WhatsAppService $whatsapp) {}

    public function index(Request $request): Response|RedirectResponse
    {
        // A aba Chat (e, antes dela, Mensagens) virou o item Atendimento do menu: links antigos (avisos, e-mails, favoritos)
        // abrem lá, com a conversa pedida.
        if (in_array($request->input('tab'), ['chat', 'messages'], true)) {
            return redirect()->route('superadmin.support.index', array_filter(['conversa' => $request->integer('conversa') ?: null]));
        }
        $integration = Integration::where('type', 'whatsapp')->first();
        $templates = WhatsappTemplate::with('actions')->orderBy('name')->orderBy('language')->get();
        $month = now()->startOfMonth();
        $monthly = WhatsappMessage::where('created_at', '>=', $month)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $credentials = $this->whatsapp->credentials();

        return Inertia::render('Superadmin/WhatsApp/Index', [
            'tab' => $request->input('tab', 'overview'),
            'connection' => [
                'configured' => $this->whatsapp->configured(),
                'active' => (bool) $integration?->active,
                'env' => ! $integration?->active && $this->whatsapp->configured(),
                // Aba Conexão: as credenciais com os segredos mascarados e se o .env deste servidor tem um WhatsApp.
                'credentials' => IntegrationController::presented('whatsapp')['credentials'],
                'env_available' => IntegrationController::envFallback()['whatsapp'],
                'last_test_ok' => $integration?->last_test_ok,
                'last_error' => $integration?->last_error,
                'tested_at' => $integration?->last_tested_at?->toIso8601String(),
                'waba_id' => $credentials['waba_id'] ?? null,
                'phone_number_id' => $credentials['phone_number_id'] ?? null,
                'app_ready' => ! empty($credentials['app_id']) && ! empty($this->whatsapp->webhookSecrets()['app_secret']),
                'api_version' => $this->whatsapp->client()->version(),
                'snapshot' => $this->whatsapp->snapshot(),
                'templates_synced_at' => Setting::get('whatsapp.templates_synced_at'),
                'webhook' => [
                    'url' => route('webhooks.whatsapp'),
                    'verify_token' => $this->whatsapp->webhookSecrets()['verify_token'] ?: null,
                    'last_event_at' => Setting::get('whatsapp.webhook_last_at'),
                    'fields' => MetaClient::WEBHOOK_FIELDS,
                ],
            ],
            'templates' => $templates->map(fn (WhatsappTemplate $t) => $this->templateRow($t))->values(),
            'actions' => collect(WhatsAppActions::ACTIONS)->map(fn ($def, $key) => $this->actionRow($key, $def, $templates))->values(),
            'kpis' => [
                'month_total' => (int) $monthly->except(['skipped'])->sum(),
                'delivered' => (int) (($monthly['delivered'] ?? 0) + ($monthly['read'] ?? 0)),
                'read' => (int) ($monthly['read'] ?? 0),
                'failed' => (int) ($monthly['failed'] ?? 0),
                'skipped' => (int) ($monthly['skipped'] ?? 0),
                'approved' => $templates->where('status', 'APPROVED')->count(),
                'pending' => $templates->where('status', 'PENDING')->count(),
                'templates' => $templates->where('status', '!=', 'DELETED')->count(),
            ],
            'variables' => collect(WhatsAppActions::VARIABLES)->map(fn ($v, $key) => ['key' => $key] + $v)->values(),
            'languages' => collect(TemplateBuilder::LANGUAGES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'recommended' => collect(WhatsAppActions::recommended())->map(fn ($r, $name) => ['name' => $name, 'label' => $r['label'], 'category' => $r['category'], 'exists' => $templates->contains(fn ($t) => $t->name === $name && $t->status !== 'DELETED')])->values(),
            'linkBase' => WhatsAppActions::linkBase(),
            'trackBase' => WhatsAppActions::trackBase(),
            'brandImage' => WhatsAppActions::headerImageUrl(TemplateBuilder::BRAND_IMAGE),
            'relationshipNumberId' => $this->whatsapp->relationshipNumberId(),
            'journeys' => fn () => $this->journeys(),
            'failures' => fn () => $this->failures($request),
            'failureFilters' => $this->failureFilters($request),
            'appName' => config('app.name'),
        ]);
    }

    /**
     * Aba Envios com falha: as mensagens que a Meta recusou (com o código e o texto do erro) ou que nem saíram, no
     * período, com a ação, o destino mascarado, a conta e a conversa do Atendimento.
     *
     * @return array{meta: array<string, int>, data: list<array<string, mixed>>}
     */
    protected function failures(Request $request): array
    {
        $filters = $this->failureFilters($request);
        $since = $this->failureSince($filters['period']);
        $page = WhatsappMessage::with('account:id,name')->where('status', $filters['failure'])
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('id')->paginate(25)->withQueryString();

        return ['meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()], 'data' => collect($page->items())->map(fn (WhatsappMessage $m) => [
            'id' => $m->id,
            'at' => ($m->failed_at ?? $m->created_at)?->toIso8601String(),
            'action_label' => WhatsAppActions::label($m->action),
            'template' => $m->template_name,
            // Quem usa nome de usuário no WhatsApp pode não ter número: o destino é o BSUID, que não vai para a tela.
            'to' => MetaClient::isBsuid($m->to) ? 'Nome de usuário do WhatsApp' : Phone::mask($m->to),
            'account' => $m->account ? ['id' => $m->account->id, 'name' => $m->account->name] : null,
            'code' => $m->error_code,
            'error' => $m->error,
            'conversation_id' => $m->conversation_id,
        ])->values()->all()];
    }

    /** Aba Jornadas: ajustes, número de relacionamento, condições do marketing e resultados por etapa. */
    protected function journeys(): array
    {
        $journeys = app(JourneyService::class);
        $limit = $this->whatsapp->portfolioLimit();

        $templates = WhatsappTemplate::whereIn('name', array_keys(WhatsAppActions::relationshipTemplates()))->where('language', 'pt_BR')->where('status', '!=', 'DELETED')->get()->keyBy('name');

        return [
            'settings' => JourneyService::settings(),
            'templates' => collect(WhatsAppActions::relationshipTemplates())->map(fn ($r, $name) => [
                'name' => $name,
                'label' => $r['label'],
                'category' => $r['category'],
                'status' => $templates[$name]->status ?? null,
                'status_label' => isset($templates[$name]) ? (WhatsappTemplate::STATUS_LABELS[$templates[$name]->status] ?? $templates[$name]->status) : null,
                'category_now' => $templates[$name]->category ?? null,
            ])->values(),
            'number' => $this->whatsapp->relationshipNumber(),
            'portfolio_limit' => $limit === PHP_INT_MAX ? 'unlimited' : $limit,
            'budget_used' => $journeys->budgetUsed(),
            // O marketing vai para todos, menos quem pediu para parar (MarketingConsent).
            'stopped' => User::whereNotNull('marketing_whatsapp_stopped_at')->where('is_superadmin', false)->where('status', 'active')->count(),
            'users' => User::where('is_superadmin', false)->where('status', 'active')->count(),
            // Quem conversou pelo chat do site (as etapas lead_* só vão para quem não tem cadastro).
            'leads' => SupportContact::whereNotNull('phone')->count(),
            'lead_stopped' => SupportContact::whereNotNull('phone')->whereNotNull('marketing_whatsapp_stopped_at')->count(),
            'steps' => $journeys->stats(),
            'recent' => $journeys->recent(),
        ];
    }

    public function updateJourneys(Request $request)
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'budget' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'cost_marketing' => ['required', 'numeric', 'min:0', 'max:100'],
            'cost_utility' => ['required', 'numeric', 'min:0', 'max:100'],
            'control_pct' => ['required', 'integer', 'min:0', 'max:50'],
            'review_url' => ['nullable', 'url:https', 'max:500'],
            'support_hours' => ['required', 'string', 'max:80'],
        ], [], ['budget' => 'orçamento', 'cost_marketing' => 'custo do marketing', 'cost_utility' => 'custo da utilidade', 'control_pct' => 'grupo de controle', 'review_url' => 'link de avaliação', 'support_hours' => 'horário de atendimento']);
        JourneyService::save($data + ['review_url' => '']);

        return back()->with('success', $data['enabled'] ? 'Jornadas salvas e ligadas.' : 'Jornadas salvas (desligadas: nada é enviado).');
    }

    /**
     * Cria na Meta os modelos das jornadas que faltam (textos aprovados em docs/estrategia-whatsapp.md) e liga cada
     * ação ao seu. Nada é enviado antes de a Meta aprovar e de as jornadas estarem ligadas.
     */
    public function journeyTemplates(Request $request)
    {
        $created = [];
        $errors = [];
        foreach (WhatsAppActions::relationshipTemplates() as $name => $r) {
            if (WhatsappTemplate::where('name', $name)->where('language', 'pt_BR')->where('status', '!=', 'DELETED')->exists()) {
                continue;
            }
            try {
                $this->whatsapp->createFromForm(['name' => $name, 'language' => 'pt_BR'] + $r, $request->user());
                $created[] = $name;
            } catch (MetaApiException $e) {
                $errors[] = "{$name}: ".$e->getMessage();
                Log::warning('Meta recusou o modelo da jornada', ['template' => $name, 'error' => $e->getMessage()]);
            }
        }
        $linked = count($this->whatsapp->autoLink()['linked']);
        $msg = ($created ? count($created).' modelo(s) enviado(s) para análise da Meta' : 'Nenhum modelo novo').($linked ? " · {$linked} ação(ões) configurada(s)" : '').'.';

        return back()->with($errors ? 'error' : 'success', $errors ? $msg.' Falhas: '.Str::limit(implode(' | ', $errors), 600) : $msg);
    }

    /** Número de relacionamento: boas-vindas, jornadas e respostas dos clientes saem por ele, separados dos convites. */
    public function useRelationshipNumber(string $id)
    {
        $numbers = collect($this->whatsapp->snapshot()['numbers'] ?? []);
        abort_unless($numbers->contains(fn ($n) => (string) ($n['id'] ?? '') === $id), 404, 'Número não encontrado na conta. Clique em Atualizar.');
        $this->whatsapp->setRelationshipNumber($id);

        return back()->with('success', (string) $id === (string) ($this->whatsapp->credentials()['phone_number_id'] ?? '')
            ? 'Número escolhido para o relacionamento. Ele é o mesmo dos convites e códigos: quem bloquear o marketing deixa de receber os dois.'
            : 'Número escolhido para o relacionamento com os clientes.');
    }

    public function clearRelationshipNumber()
    {
        $this->whatsapp->setRelationshipNumber(null);

        return back()->with('success', 'Número de relacionamento removido: o marketing para; as mensagens da conta saem pelo número dos convites.');
    }

    /** @return array<string, mixed> */
    protected function templateRow(WhatsappTemplate $t): array
    {
        return [
            'id' => $t->id,
            'meta_id' => $t->meta_id,
            'name' => $t->name,
            'language' => $t->language,
            'language_label' => TemplateBuilder::LANGUAGES[$t->language] ?? $t->language,
            'category' => $t->category,
            'category_label' => WhatsappTemplate::CATEGORY_LABELS[$t->category] ?? $t->category,
            'status' => $t->status,
            'status_label' => WhatsappTemplate::STATUS_LABELS[$t->status] ?? $t->status,
            'quality' => $t->quality,
            'quality_label' => $t->quality ? (WhatsappTemplate::QUALITY_LABELS[$t->quality] ?? $t->quality) : null,
            'rejected_reason' => $t->rejected_reason ? (WhatsappTemplate::REJECTION_LABELS[$t->rejected_reason] ?? $t->rejected_reason) : null,
            'status_detail' => $t->status_detail,
            'preview' => TemplateSchema::preview($t),
            'parameters' => TemplateSchema::parameters($t),
            'form' => TemplateBuilder::form($t),
            'used_by' => $t->actions->pluck('action')->values(),
            'updated_at' => ($t->synced_at ?? $t->updated_at)?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    protected function actionRow(string $key, array $def, $templates): array
    {
        $a = $this->whatsapp->action($key);
        $status = $this->whatsapp->status($key);

        return [
            'key' => $key,
            'group' => $def['group'],
            'group_label' => WhatsAppActions::GROUPS[$def['group']],
            'label' => $def['label'],
            'description' => $def['description'],
            'category' => $def['category'],
            'variables' => $def['variables'],
            'quota' => $def['quota'],
            'recommended' => $def['recommended'] ?? null,
            'fallback' => isset($def['fallback']) ? (WhatsAppActions::get($def['fallback'])['label'] ?? null) : null,
            'template_id' => $a?->whatsapp_template_id,
            'active' => (bool) $a?->active,
            'mapping' => (object) ($a?->mapping ?? []),
            'required' => $key === 'phone_verification' ? (bool) ($a?->option('required', true) ?? true) : null,
            'ready' => $status['ready'],
            'issues' => $status['issues'],
            'warnings' => $a?->template ? TemplateSchema::warnings($a->template, $def['category']) : [],
            'suggested' => $this->whatsapp->suggest($key)?->id,
            'sent_month' => WhatsappMessage::where('action', $key)->where('created_at', '>=', now()->startOfMonth())->whereNotIn('status', ['failed', 'skipped'])->count(),
            // Modelos que podem ser escolhidos: códigos aceitam autenticação e também utilidade (com aviso da regra da
            // Meta); avisos aceitam utilidade/marketing (modelo de autenticação só envia código).
            'compatible' => $templates->filter(fn (WhatsappTemplate $t) => $t->status !== 'DELETED' && ($def['category'] === 'AUTHENTICATION' || $t->category !== 'AUTHENTICATION'))
                ->map(fn (WhatsappTemplate $t) => ['id' => $t->id, 'auto' => (object) TemplateSchema::autoMapping($t, $def['variables'])])->values(),
        ];
    }

    // ---------------------------------------------------------------- conexão

    public function sync()
    {
        try {
            $n = $this->whatsapp->syncTemplates();
            $snapshot = $this->whatsapp->refreshSnapshot();
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($snapshot['error'] ? 'error' : 'success', $snapshot['error'] ?: "Sincronizado: {$n} modelo(s) e ".count($snapshot['numbers']).' número(s).');
    }

    /** Webhook automático: endereço e campos no app (com ID e segredo do app) e inscrição do app na conta. */
    public function subscribe()
    {
        $secrets = $this->whatsapp->webhookSecrets();
        $client = $this->whatsapp->client();
        try {
            $done = [];
            if (! empty($this->whatsapp->credentials()['app_id']) && $secrets['app_secret'] && $secrets['verify_token']) {
                $client->subscribeAppWebhook(route('webhooks.whatsapp'), $secrets['verify_token']);
                $done[] = 'endereço e eventos configurados no app';
            }
            $client->subscribeApp();
            $done[] = 'app inscrito na conta WhatsApp Business';
        } catch (MetaApiException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->whatsapp->refreshSnapshot($client);

        return back()->with('success', 'Webhook: '.implode(' e ', $done).'.');
    }

    public function useNumber(string $id)
    {
        $numbers = collect($this->whatsapp->snapshot()['numbers'] ?? []);
        abort_unless($numbers->contains(fn ($n) => (string) ($n['id'] ?? '') === $id), 404, 'Número não encontrado na conta. Clique em Atualizar.');
        $i = Integration::firstOrNew(['type' => 'whatsapp']);
        $i->credentials = array_merge($i->credentials ?? [], ['phone_number_id' => $id]);
        $i->save();
        app(IntegrationConfigurator::class)->apply();
        $this->whatsapp->forget();

        // Integração desligada no painel: o envio segue pelo .env (WHATSAPP_PHONE_NUMBER_ID), não por esta escolha.
        return $i->active
            ? back()->with('success', 'Número escolhido para enviar as mensagens.')
            : back()->with('error', 'Número salvo, mas a integração está desligada em WhatsApp › Conexão'.($this->whatsapp->configured() ? ': as mensagens continuam saindo pelas credenciais do .env' : '').'. Ligue a integração para usar este número.');
    }

    public function register(Request $request, string $id)
    {
        $data = $request->validate(['pin' => ['required', 'digits:6']], [], ['pin' => 'PIN']);
        $numbers = collect($this->whatsapp->snapshot()['numbers'] ?? []);
        abort_unless($numbers->contains(fn ($n) => (string) ($n['id'] ?? '') === $id), 404);
        try {
            $this->whatsapp->client()->registerNumber($id, $data['pin']);
        } catch (MetaApiException $e) {
            return back()->withErrors(['pin' => $e->getMessage()]);
        }
        $this->whatsapp->refreshSnapshot();

        return back()->with('success', 'Número registrado na Cloud API.');
    }

    // ---------------------------------------------------------------- modelos

    public function storeTemplate(Request $request)
    {
        $data = $this->validTemplate($request);
        if (WhatsappTemplate::where('name', $data['name'])->where('language', $data['language'])->where('status', '!=', 'DELETED')->exists()) {
            throw ValidationException::withMessages(['name' => 'Já existe um modelo com este nome neste idioma.']);
        }
        try {
            $t = $this->whatsapp->createFromForm($data, $request->user());
        } catch (MetaApiException $e) {
            Log::warning('Meta recusou o modelo do WhatsApp', ['template' => $data['name'], 'category' => $data['category'], 'error' => $e->getMessage()]);

            throw ValidationException::withMessages(['meta' => $e->getMessage()]);
        }

        return back()->with('success', $t->isApproved() ? "Modelo {$t->name} criado e já aprovado pela Meta." : "Modelo {$t->name} enviado para análise da Meta (costuma levar de minutos a 24 h).");
    }

    public function updateTemplate(Request $request, WhatsappTemplate $whatsappTemplate)
    {
        $template = $whatsappTemplate;
        abort_unless(in_array($template->status, ['APPROVED', 'REJECTED', 'PAUSED'], true), 422, 'Só modelos aprovados, recusados ou pausados podem ser editados.');
        $data = $this->validTemplate($request, $template);
        try {
            // Imagem no cabeçalho: a edição também precisa de uma amostra nova (header_handle).
            if (! empty($data['header_image'])) {
                $data['header_handle'] = $this->whatsapp->headerHandle($data['header_image']);
            }
            $built = TemplateBuilder::build($data);
            $payload = ['components' => $built['payload']['components']] + array_intersect_key($built['payload'], ['message_send_ttl_seconds' => true]);
            $this->whatsapp->editTemplate($template, $payload, $built['variables']);
        } catch (MetaApiException $e) {
            throw ValidationException::withMessages(['meta' => $e->getMessage()]);
        }

        return back()->with('success', 'Alterações enviadas para análise da Meta.');
    }

    /** @return array<string, mixed> */
    protected function validTemplate(Request $request, ?WhatsappTemplate $editing = null): array
    {
        $data = $request->validate(TemplateBuilder::rules((bool) $editing), TemplateBuilder::messages(), TemplateBuilder::attributes());
        if ($editing) {
            // Nome, idioma e categoria não mudam na edição.
            $data = ['name' => $editing->name, 'language' => $editing->language, 'category' => in_array($editing->category, ['AUTHENTICATION', 'MARKETING'], true) ? $editing->category : 'UTILITY'] + $data;
        }
        if ($errors = TemplateBuilder::problems($data)) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** Cria os modelos recomendados que faltam e liga cada ação ao seu (vale quando a Meta aprovar). */
    public function recommended(Request $request)
    {
        $created = [];
        $errors = [];
        foreach (WhatsAppActions::recommended() as $name => $r) {
            if (WhatsappTemplate::where('name', $name)->where('language', 'pt_BR')->where('status', '!=', 'DELETED')->exists()) {
                continue;
            }
            try {
                $this->whatsapp->createFromForm(['name' => $name, 'language' => 'pt_BR'] + $r, $request->user());
                $created[] = $name;
            } catch (MetaApiException $e) {
                $errors[] = "{$name}: ".$e->getMessage();
                Log::warning('Meta recusou o modelo recomendado do WhatsApp', ['template' => $name, 'error' => $e->getMessage()]);
            }
        }
        $linked = count($this->whatsapp->autoLink()['linked']);
        $msg = ($created ? count($created).' modelo(s) enviado(s) para análise' : 'Nenhum modelo novo').($linked ? " · {$linked} ação(ões) configurada(s)" : '').'.';

        return back()->with($errors ? 'error' : 'success', $errors ? $msg.' Falhas: '.Str::limit(implode(' | ', $errors), 600) : $msg);
    }

    public function destroyTemplate(WhatsappTemplate $whatsappTemplate)
    {
        $template = $whatsappTemplate;
        abort_if($template->status === 'DISABLED', 422, 'A Meta não permite excluir modelos desativados.');
        try {
            $this->whatsapp->deleteTemplate($template);
        } catch (MetaApiException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Modelo {$template->name} excluído.");
    }

    // ---------------------------------------------------------------- ações

    public function updateAction(Request $request, string $action)
    {
        $def = WhatsAppActions::get($action);
        abort_unless($def, 404);
        $data = $request->validate([
            'template_id' => ['nullable', 'integer', 'exists:whatsapp_templates,id'],
            'active' => ['boolean'],
            'mapping' => ['nullable', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:40'],
            'required' => ['nullable', 'boolean'],
        ]);
        $a = WhatsappAction::firstOrNew(['action' => $action]);
        $template = isset($data['template_id']) ? WhatsappTemplate::find($data['template_id']) : null;
        $mapping = array_filter($data['mapping'] ?? [], fn ($v) => $v !== null && $v !== '');
        if ($template && ! $mapping) {
            $mapping = TemplateSchema::autoMapping($template, $def['variables']);
        }
        $active = $request->has('active') ? (bool) $data['active'] : $a->active;
        if ($active && $template) {
            $problems = TemplateSchema::issues($template, $def['category'], $def['variables'], $mapping);
            if ($problems) {
                throw ValidationException::withMessages(['mapping' => $problems[0]]);
            }
        }
        if ($active && ! $template) {
            throw ValidationException::withMessages(['template_id' => 'Escolha o modelo antes de ligar a ação.']);
        }
        $a->fill([
            'whatsapp_template_id' => $template?->id,
            'active' => $active,
            'mapping' => $template ? $mapping : null,
            'options' => $action === 'phone_verification' ? ['required' => (bool) ($data['required'] ?? $a->option('required', true))] : $a->options,
        ]);
        $a->save();
        $this->whatsapp->forget();
        $status = $this->whatsapp->status($action);

        return back()->with('success', $status['ready'] ? 'Ação salva e pronta para enviar.' : 'Ação salva. '.($status['issues'][0] ?? ''));
    }

    /**
     * Liga cada ação ao modelo correspondente da conta (pelo nome e pelo texto), associando os parâmetros. Ações que
     * já usam um modelo aprovado e completo ficam como estão.
     */
    public function autoLink()
    {
        $result = $this->whatsapp->autoLink();
        $labels = fn (array $keys) => implode(', ', array_map(fn ($k) => WhatsAppActions::get($k)['label'] ?? $k, $keys));
        $msg = $result['linked'] ? count($result['linked']).' ação(ões) associada(s): '.$labels(array_keys($result['linked'])).'.' : 'Nenhuma ação nova para associar.';
        if ($result['missing']) {
            $msg .= ' Sem modelo correspondente: '.$labels($result['missing']).'.';
        }

        return back()->with('success', $msg);
    }

    /** Envia a mensagem da ação com dados de exemplo para um celular (não conta em cota nenhuma). */
    public function testAction(Request $request, string $action)
    {
        $def = WhatsAppActions::get($action);
        abort_unless($def, 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()]], [], ['phone' => 'celular']);
        $values = collect(WhatsAppActions::VARIABLES)->map(fn ($v) => $v['example'])->all();
        $values['nome'] = $request->user()->name;
        $values['codigo'] = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        // Relacionamento: o teste sai pelo número de relacionamento (quando escolhido), como as jornadas.
        $phoneId = $def['group'] === 'relationship' ? $this->whatsapp->relationshipNumberId() : null;
        // Detalhe da Meta só do envio deste teste (sem pegar o erro de um teste anterior quando nem chegou a enviar).
        $before = (int) WhatsappMessage::max('id');
        try {
            $this->whatsapp->sendNow($action, (string) Phone::normalize($data['phone']), $values, ['user_id' => $request->user()->id, 'phone_number_id' => $phoneId], test: true);
        } catch (RuntimeException $e) {
            $detail = WhatsappMessage::where('id', '>', $before)->where('action', $action)->where('user_id', $request->user()->id)->latest('id')->value('error');

            return back()->withErrors(['phone' => $detail ?: $e->getMessage()]);
        }

        return back()->with('success', 'Mensagem de teste enviada. Confira a entrega no Chat.');
    }
}
