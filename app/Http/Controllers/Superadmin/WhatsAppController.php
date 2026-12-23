<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\Concerns\ListsFailedSends;
use App\Models\Integration;
use App\Models\Setting;
use App\Models\WhatsappAction;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\ConversationWindows;
use App\Services\WhatsApp\ExamplePdf;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\PlainTexts;
use App\Services\WhatsApp\TemplateBuilder;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Superadmin › WhatsApp, com tudo do canal num lugar só (as mesmas abas do SMS): Visão geral (números conectados e conta),
 * Mensagens (o modelo de cada ação da plataforma), Modelos (criar, ver, editar, excluir, sincronizar), Envios com
 * falha e Conexão (credenciais, teste e webhook; salvas e testadas pelas rotas de Integrações, com a mesma validação e
 * cifra).
 */
class WhatsAppController extends Controller
{
    use ListsFailedSends;

    public function __construct(protected WhatsAppService $whatsapp) {}

    public function index(Request $request): Response
    {
        $integration = Integration::where('type', 'whatsapp')->first();
        $templates = WhatsappTemplate::with('actions')->orderBy('name')->orderBy('language')->get();
        $month = now()->startOfMonth();
        $monthly = WhatsappMessage::where('created_at', '>=', $month)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $credentials = $this->whatsapp->credentials();

        return Inertia::render('Superadmin/WhatsApp/Index', [
            'tab' => $request->input('tab', 'overview'),
            // Método de conexão em uso (um por vez, 15/12/2026): a Cloud API da Meta ou o número conectado por QR Code.
            'method' => $this->whatsapp->method(),
            'qr' => WhatsAppQrController::presented($this->whatsapp->qr()),
            // Texto comum na Cloud API com a conversa aberta (15/12/2026): ligado ou não e quantas conversas estão abertas.
            'sessionText' => ['enabled' => app(ConversationWindows::class)->enabled(), 'open' => app(ConversationWindows::class)->count()],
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
                'month_total' => (int) $monthly->except(['skipped', 'canceled'])->sum(),
                'delivered' => (int) (($monthly['delivered'] ?? 0) + ($monthly['read'] ?? 0)),
                'read' => (int) ($monthly['read'] ?? 0),
                'failed' => (int) $monthly->only(['failed', 'uncertain'])->sum(),
                'skipped' => (int) $monthly->only(['skipped', 'canceled'])->sum(),
                'approved' => $templates->where('status', 'APPROVED')->count(),
                'pending' => $templates->where('status', 'PENDING')->count(),
                'templates' => $templates->where('status', '!=', 'DELETED')->count(),
            ],
            'variables' => collect(WhatsAppActions::VARIABLES)->map(fn ($v, $key) => ['key' => $key] + $v)->values(),
            'languages' => collect(TemplateBuilder::LANGUAGES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'recommended' => collect(WhatsAppActions::recommended())->map(fn ($r, $name) => ['name' => $name, 'label' => $r['label'], 'category' => $r['category'], 'exists' => $templates->contains(fn ($t) => $t->name === $name && $t->status !== 'DELETED')])->values()
                ->push(['name' => WhatsAppService::SIGNING_FLOW, 'label' => 'Confirmação da assinatura pelo WhatsApp (Flow)', 'category' => 'FLOW', 'exists' => (bool) $this->whatsapp->action('signing_whatsapp')?->option('flow_id')])
                ->push(['name' => WhatsAppService::SIGNING_FLOW_DOCUMENT, 'label' => 'Confirmação com a foto do documento pessoal (Flow)', 'category' => 'FLOW', 'exists' => (bool) $this->whatsapp->action('signing_whatsapp')?->option('flow_document_id')]),
            'linkBase' => WhatsAppActions::linkBase(),
            'failures' => fn () => $this->failures($request),
            'failureFilters' => $this->failureFilters($request),
            'appName' => config('app.name'),
        ]);
    }

    /**
     * Aba Envios com falha: as mensagens que a Meta recusou (com o código e o texto do erro) ou não confirmou, ou que nem
     * saíram, no período, com a ação, o destino mascarado e a conta.
     *
     * @return array{meta: array<string, int>, data: list<array<string, mixed>>}
     */
    protected function failures(Request $request): array
    {
        $filters = $this->failureFilters($request);
        $since = $this->failureSince($filters['period']);
        $page = WhatsappMessage::with('account:id,name')->whereIn('status', $filters['failure'] === 'skipped' ? ['skipped', 'canceled'] : ['failed', 'uncertain'])
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('id')->paginate(25)->withQueryString();

        return ['meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()], 'data' => collect($page->items())->map(fn (WhatsappMessage $m) => [
            'id' => $m->id,
            'at' => ($m->failed_at ?? $m->created_at)?->toIso8601String(),
            'action_label' => WhatsAppActions::label($m->action),
            'template' => $m->template_name,
            'to' => Phone::mask($m->to),
            'account' => $m->account ? ['id' => $m->account->id, 'name' => $m->account->name] : null,
            'code' => $m->error_code,
            'error' => $m->error,
        ])->values()->all()];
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
            'flow_id' => ! empty($def['replies']) ? (string) $a?->option('flow_id', '') : null,
            'flow_document_id' => ! empty($def['replies']) ? (string) $a?->option('flow_document_id', '') : null,
            'document' => ! empty($def['document']),
            'ready' => $status['ready'],
            'issues' => $status['issues'],
            'warnings' => $a?->template && ! $this->whatsapp->qrMode() ? TemplateSchema::warnings($a->template, $def['category']) : [],
            // Texto comum (o do QR Code e o da conversa aberta na Cloud API; null: a ação só sai pelo modelo), com o texto
            // editável (o editado ou o padrão), o padrão para restaurar e as variáveis que a ação oferece.
            'text_preview' => PlainTexts::preview($key, $a?->option('text')),
            'text_template' => PlainTexts::supports($key) ? ($a?->option('text') ?: PlainTexts::default($key)) : null,
            'text_default' => PlainTexts::default($key),
            'text_variables' => array_map(fn ($k) => ['key' => $k, 'label' => PlainTexts::VARIABLES[$k]['label']], PlainTexts::variables($key)),
            'text_examples' => PlainTexts::values(PlainTexts::examples()),
            'text_required' => PlainTexts::required($key),
            'suggested' => $this->whatsapp->suggest($key)?->id,
            'sent_month' => WhatsappMessage::where('action', $key)->where('created_at', '>=', now()->startOfMonth())->whereNotIn('status', ['failed', 'skipped', 'canceled'])->count(),
            // Modelos que podem ser escolhidos: códigos aceitam autenticação e também utilidade (com aviso da regra da
            // Meta); avisos não aceitam modelo de autenticação (que só envia código).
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

    /** Webhook automático: endereço e campos no app (com ID e segredo do app), inscrição do app na conta e fim do desvio no número. */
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
            if ($client->phoneNumberId() && ($other = $client->clearNumberOverride(route('webhooks.whatsapp')))) {
                $done[] = 'número de volta ao ODSign (os eventos iam para '.(parse_url($other, PHP_URL_HOST) ?: 'outro endereço').')';
            }
        } catch (MetaApiException $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->whatsapp->refreshSnapshot($client);

        return back()->with('success', 'Webhook: '.implode('; ', $done).'.');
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
            $data = ['name' => $editing->name, 'language' => $editing->language, 'category' => $editing->category === 'AUTHENTICATION' ? 'AUTHENTICATION' : 'UTILITY'] + $data;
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
        // Assinatura pelo WhatsApp: os Flows de confirmação (CPF e aceite; com a foto do documento) também vão pela
        // integração, publicados na hora.
        $flow = null;
        $signing = WhatsappAction::find('signing_whatsapp');
        if (! $signing?->option('flow_id') || ! $signing->option('flow_document_id')) {
            try {
                $this->whatsapp->ensureSigningFlow();
                $flow = ' · Flows de confirmação publicados';
            } catch (MetaApiException $e) {
                $errors[] = WhatsAppService::SIGNING_FLOW.': '.$e->getMessage();
                Log::warning('Meta recusou o Flow de confirmação da assinatura pelo WhatsApp', ['error' => $e->getMessage()]);
            }
        }
        $msg = ($created ? count($created).' modelo(s) enviado(s) para análise' : 'Nenhum modelo novo').($linked ? " · {$linked} ação(ões) configurada(s)" : '').$flow.'.';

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
            'flow_id' => ['nullable', 'string', 'regex:/^\d{5,30}$/'],
            'flow_document_id' => ['nullable', 'string', 'regex:/^\d{5,30}$/'],
            'text' => ['nullable', 'string', 'max:'.PlainTexts::MAX_LENGTH],
        ], ['flow_id.regex' => 'Informe o ID numérico do Flow, como aparece no WhatsApp Manager.', 'flow_document_id.regex' => 'Informe o ID numérico do Flow, como aparece no WhatsApp Manager.']);
        // Texto comum (QR Code e conversa aberta): igual ao padrão, guarda vazio (acompanha as melhorias do padrão).
        $text = trim(str_replace("\r\n", "\n", (string) ($data['text'] ?? '')));
        if ($request->has('text') && $text !== '') {
            abort_unless(PlainTexts::supports($action), 422);
            if ($problem = PlainTexts::problem($action, $text)) {
                throw ValidationException::withMessages(['text' => $problem]);
            }
            $text = $text === PlainTexts::default($action) ? '' : $text;
        }
        $a = WhatsappAction::firstOrNew(['action' => $action]);
        $template = isset($data['template_id']) ? WhatsappTemplate::find($data['template_id']) : null;
        $mapping = array_filter($data['mapping'] ?? [], fn ($v) => $v !== null && $v !== '');
        if ($template && ! $mapping) {
            $mapping = TemplateSchema::autoMapping($template, $def['variables']);
        }
        $active = $request->has('active') ? (bool) $data['active'] : $a->active;
        if ($active && $template) {
            $problems = TemplateSchema::issues($template, $def['category'], $def['variables'], $mapping, $def);
            if ($problems) {
                throw ValidationException::withMessages(['mapping' => $problems[0]]);
            }
        }
        // No WhatsApp por QR Code a ação sai como mensagem comum: liga sem modelo (o modelo só vale na Cloud API).
        if ($active && ! $template && ! $this->whatsapp->qrMode()) {
            throw ValidationException::withMessages(['template_id' => 'Escolha o modelo antes de ligar a ação.']);
        }
        if ($active && $this->whatsapp->qrMode() && ! PlainTexts::supports($action)) {
            throw ValidationException::withMessages(['active' => 'Esta ação não sai pelo WhatsApp por QR Code.']);
        }
        $a->fill([
            'whatsapp_template_id' => $template?->id,
            'active' => $active,
            'mapping' => $template ? $mapping : null,
            'options' => $this->actionOptions($request, $a, $action, $def, $data, $text),
        ]);
        $a->save();
        $this->whatsapp->forget();
        $status = $this->whatsapp->status($action);

        return back()->with('success', $status['ready'] ? 'Ação salva e pronta para enviar.' : 'Ação salva. '.($status['issues'][0] ?? ''));
    }

    /**
     * Opções da ação: a confirmação obrigatória do celular, os Flows da assinatura pelo WhatsApp e o texto comum.
     * Só muda o que veio no pedido.
     *
     * @param  array<string, mixed>  $def
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    protected function actionOptions(Request $request, WhatsappAction $a, string $action, array $def, array $data, string $text): ?array
    {
        $options = $a->options ?? [];
        if ($action === 'phone_verification') {
            $options['required'] = (bool) ($data['required'] ?? $a->option('required', true));
        }
        if (! empty($def['replies'])) {
            foreach (['flow_id', 'flow_document_id'] as $f) {
                if ($request->has($f)) {
                    $options[$f] = $data[$f] ?? null;
                }
            }
        }
        if ($request->has('text')) {
            $options['text'] = $text;
        }

        return array_filter($options, fn ($v) => $v !== null && $v !== '') ?: null;
    }

    /**
     * Liga ou desliga o texto comum com a conversa aberta na Cloud API. Desligado, nada do que chega é guardado, e
     * desligar apaga as conversas registradas.
     */
    public function sessionText(Request $request, ConversationWindows $windows)
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        Setting::logged('WhatsApp › Texto comum com a conversa aberta', fn () => $windows->enable((bool) $data['enabled']));

        return back()->with('success', $data['enabled']
            ? 'Texto comum com a conversa aberta ligado: vale para quem escrever ao número a partir de agora.'
            : 'Texto comum com a conversa aberta desligado: as ações voltam a sair só pelos modelos.');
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
        // Detalhe da Meta só do envio deste teste (sem pegar o erro de um teste anterior quando nem chegou a enviar).
        $before = (int) WhatsappMessage::max('id');
        try {
            // Modelos com documento: o PDF de exemplo; botões de resposta com um payload que não casa com nenhuma assinatura.
            $extras = array_filter([
                'document' => ! empty($def['document']) && ! $this->whatsapp->qrMode() && $this->whatsapp->action($action)?->template
                    ? ['id' => $this->whatsapp->client()->uploadMedia(ExamplePdf::make(), 'application/pdf', 'exemplo.pdf'), 'filename' => 'exemplo.pdf'] : null,
                'replies' => ! empty($def['replies']) ? array_map(fn () => 'odsign_teste', $def['replies']) : null,
            ]);
            $message = $this->whatsapp->sendNow($action, (string) Phone::normalize($data['phone']), $values, ['user_id' => $request->user()->id], test: true, extras: $extras);
        } catch (RuntimeException $e) {
            $detail = WhatsappMessage::where('id', '>', $before)->where('action', $action)->where('user_id', $request->user()->id)->latest('id')->value('error');

            return back()->withErrors(['phone' => $detail ?: $e->getMessage()]);
        }

        return back()->with('success', ($message->provider ?? 'cloud') === 'cloud' && ! $message->template_name
            ? 'Mensagem de teste enviada como texto comum: a conversa com este celular está aberta.' : 'Mensagem de teste enviada.');
    }
}
