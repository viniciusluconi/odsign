<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\Concerns\ListsFailedSends;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\SmsAction;
use App\Models\SmsMessage;
use App\Services\Sms\PhoneOtpService;
use App\Services\Sms\SmsActions;
use App\Services\Sms\SmsMaisClient;
use App\Services\Sms\SmsProviders;
use App\Services\Sms\SmsService;
use App\Services\Sms\SmsText;
use App\Support\Dates;
use App\Support\ListPage;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Superadmin › SMS, com tudo do canal num lugar só (as mesmas abas do WhatsApp): Visão geral (provedores, ordem,
 * liga/desliga, pausa e saldo), Mensagens (o texto de cada ação da plataforma), Histórico, Envios com
 * falha e Conexão (credenciais e webhook de cada provedor, salvas e testadas pelas rotas de Integrações, com a mesma
 * validação, cifra e teste). A Comtele, que leva só os códigos da conta, fica fora da ordem de envio.
 */
class SmsController extends Controller
{
    use ListsFailedSends;

    public function __construct(protected SmsService $sms) {}

    public function index(Request $request): Response
    {
        $start = Dates::monthStart();
        // toBase(): no Collection do Eloquent, except() filtra por chave primária (estes grupos não têm id) e zerava o mês.
        $monthly = SmsMessage::where('created_at', '>=', $start)->selectRaw('status, count(*) as total, sum(segments) as parts')->groupBy('status')->get()->toBase()->keyBy('status');
        $fallback = SmsMessage::where('created_at', '>=', $start)->whereNotNull('attempts')->whereNotIn('status', ['failed', 'skipped', 'canceled'])->get(['id', 'provider', 'attempts'])->filter->usedFallback()->count();

        return Inertia::render('Superadmin/Sms/Index', [
            'tab' => $request->input('tab', 'overview'),
            'providers' => $this->providerRows($this->sms->providers()->order()),
            // Comtele, a reserva dos códigos da conta (aba Conexão): fora da ordem de envio.
            'comtele' => $this->providerRows([SmsProviders::OTP])[0],
            'stripAccents' => $this->sms->stripAccents(),
            'actions' => fn () => $this->actions(),
            'messages' => fn () => $this->messages($request),
            'filters' => ['status' => $request->input('status', 'all'), 'action' => $request->input('action'), 'provider' => $request->input('provider'), 'q' => (string) $request->input('q', '')],
            'failures' => fn () => $this->failures($request),
            'failureFilters' => $this->failureFilters($request),
            'kpis' => [
                'month_total' => (int) $monthly->except(['skipped'])->sum('total'),
                'month_parts' => (int) $monthly->except(['skipped', 'failed', 'canceled'])->sum('parts'),
                'delivered' => (int) (($monthly['delivered']->total ?? 0) + ($monthly['read']->total ?? 0)),
                'failed' => (int) ($monthly['failed']->total ?? 0),
                'skipped' => (int) ($monthly['skipped']->total ?? 0),
                'uncertain' => SmsMessage::where('status', 'uncertain')->count(),
                'fallback' => $fallback,
                'replies' => SmsMessage::where('replied_at', '>=', $start)->count(),
            ],
            'variables' => collect(SmsActions::VARIABLES)->map(fn ($v, $key) => ['key' => $key] + $v)->values(),
            'examples' => SmsActions::examples(),
            'groups' => SmsActions::GROUPS,
            'appName' => config('app.name'),
        ]);
    }

    /**
     * Provedores com situação, saldo, webhook e as credenciais mascaradas, na ordem pedida.
     *
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    protected function providerRows(array $keys): array
    {
        $providers = $this->sms->providers();
        $month = SmsMessage::where('created_at', '>=', Dates::monthStart())->whereNotNull('provider')->whereNotIn('status', ['failed', 'skipped', 'canceled', 'queued'])
            ->selectRaw('provider, count(*) as total')->groupBy('provider')->pluck('total', 'provider');
        $rows = [];
        foreach ($keys as $i => $key) {
            $client = $providers->client($key);
            $integration = SmsProviders::PROVIDERS[$key]['integration'];
            $saved = IntegrationController::presented($integration);
            $rows[] = [
                'key' => $key,
                'label' => SmsProviders::label($key),
                'position' => $i + 1,
                'integration' => $integration,
                'enabled' => $providers->enabled($key),
                'configured' => $client->configured(),
                'has_key' => $client->hasKey(),
                'source' => $providers->source($key),
                'env_available' => IntegrationController::envFallback()[$integration] ?? false,
                'active' => $saved['active'],
                'credentials' => $saved['credentials'],
                'last_test_ok' => $saved['last_test_ok'],
                'last_error' => $saved['last_error'],
                'tested_at' => $saved['last_tested_at'],
                'paused' => $providers->paused($key),
                'snapshot' => $this->sms->snapshot($key),
                'max_chars' => $client->maxChars(),
                'lookup' => $client->supportsLookup(),
                'month' => (int) ($month[$key] ?? 0),
                'webhook' => [
                    'url' => $this->sms->webhookUrl($key),
                    'last_event_at' => Setting::get(SmsService::WEBHOOK_KEYS[$key]),
                ],
                'sandbox' => $client instanceof SmsMaisClient && $client->sandbox(),
                'long_sms' => $client instanceof SmsMaisClient && $client->longSms(),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    protected function actions(): array
    {
        // Limite de tamanho do primeiro provedor (SMS Mais sem SMS longo: 160) e se há outro para os textos maiores.
        $route = $this->sms->providers()->route();
        $first = array_key_first($route);
        $max = $first ? $route[$first]->maxChars() : null;
        $other = collect($route)->except($first)->contains(fn ($c) => $c->maxChars() === null);

        return collect(SmsActions::ACTIONS)->map(function ($def, $key) use ($first, $max, $other) {
            $row = $this->actionRow($key, $def);
            $row['length_note'] = $max !== null && mb_strlen($row['preview']) > $max
                ? ($other ? 'Com mais de '.$max.' caracteres, sai pela reserva ('.SmsProviders::label($first).' sem SMS longo contratado).' : 'Com mais de '.$max.' caracteres, a '.SmsProviders::label($first).' recusa (SMS longo não contratado) e não há reserva pronta.')
                : null;

            return $row;
        })->values()->all();
    }

    /** @return array<string, mixed> */
    protected function actionRow(string $key, array $def): array
    {
        $a = $this->sms->action($key);
        $status = $this->sms->status($key);
        [$preview] = $this->sms->compose($key, SmsActions::examples($key));
        $own = PhoneOtpService::sends($key);

        return [
            'key' => $key,
            'group' => $def['group'],
            'group_label' => SmsActions::GROUPS[$def['group']],
            'label' => $def['label'],
            'description' => $def['description'],
            'variables' => $def['variables'],
            'required' => $def['required'] ?? [],
            'quota' => $def['quota'],
            'fallback' => isset($def['fallback']) ? (SmsActions::get($def['fallback'])['label'] ?? null) : null,
            'active' => (bool) $a?->active,
            'required_option' => (bool) $a?->option('required', false),
            'body' => $a?->body,
            'default' => $def['default'],
            'text' => $a?->text() ?? $def['default'],
            // Código da conta: a última linha entra sozinha, os acentos ficam e o texto precisa caber num SMS (updateAction).
            'last_line' => $own ? PhoneOtpService::lastLine() : '',
            'keeps_accents' => $own,
            'max_chars' => $own ? SmsMaisClient::MAX_CHARS : null,
            'minutes' => SmsActions::minutes($key),
            'preview' => $preview,
            'measure' => SmsText::measure($preview),
            'ready' => $status['ready'],
            'issues' => $status['issues'],
            'sent_month' => SmsMessage::where('action', $key)->where('created_at', '>=', Dates::monthStart())->whereNotIn('status', ['failed', 'skipped', 'canceled'])->count(),
        ];
    }

    protected function messages(Request $request): array
    {
        $q = SmsMessage::with(['account:id,name', 'user:id,name', 'recipient:id,name'])->latest('id');
        match ($request->input('status', 'all')) {
            'delivered' => $q->whereIn('status', ['delivered', 'read']),
            'failed' => $q->where('status', 'failed'),
            'skipped' => $q->whereIn('status', ['skipped', 'canceled']),
            'pending' => $q->whereIn('status', ['queued', 'accepted', 'sent']),
            'uncertain' => $q->where('status', 'uncertain'),
            'replied' => $q->whereNotNull('replied_at'),
            default => null,
        };
        if ($action = $request->input('action')) {
            $q->where('action', $action);
        }
        $provider = (string) $request->input('provider');
        if (isset(SmsProviders::PROVIDERS[$provider]) || $provider === 'firebase') {
            $q->where('provider', $provider);
        }
        if (($search = trim((string) $request->input('q', ''))) !== '') {
            $digits = preg_replace('/\D+/', '', $search);
            $q->where(fn ($w) => $w->when($digits !== '', fn ($w) => $w->orWhereLike('to', "%{$digits}%"))
                ->orWhereHas('account', fn ($a) => $a->whereLike('name', "%{$search}%"))
                ->orWhereLike('body', "%{$search}%"));
        }
        $page = ListPage::of($q);
        $lookup = collect(SmsProviders::PROVIDERS)->map(fn ($d, $key) => $this->sms->providers()->client($key)->supportsLookup())->all();

        return ['meta' => ListPage::meta($page), 'data' => collect($page->items())->map(fn (SmsMessage $m) => [
            'id' => $m->id,
            'created_at' => $m->created_at?->toIso8601String(),
            'action' => $m->action,
            'action_label' => SmsActions::label($m->action),
            'to' => Phone::format($m->to),
            'who' => $m->recipient?->name ?? $m->user?->name,
            'account' => $m->account ? ['id' => $m->account->id, 'name' => $m->account->name] : null,
            'body' => $m->body,
            'segments' => $m->segments,
            'provider' => $m->provider,
            'provider_label' => $m->provider ? SmsProviders::label($m->provider) : null,
            'fallback' => $m->usedFallback(),
            'attempts' => collect($m->attempts ?? [])->map(fn ($a) => ['provider' => SmsProviders::label($a['provider'] ?? null), 'at' => $a['at'] ?? null, 'outcome' => $a['outcome'] ?? null, 'detail' => $a['detail'] ?? null])->values(),
            'can_check' => $m->provider !== null && ($lookup[$m->provider] ?? false) && in_array($m->status, ['uncertain', 'accepted', 'sent'], true),
            'status' => $m->status,
            'status_label' => SmsMessage::STATUS_LABELS[$m->status] ?? $m->status,
            'provider_status' => $m->provider_status,
            'status_detail' => $m->status_detail,
            'error' => $m->error,
            'counts_quota' => $m->countsTowardQuota(),
            'reply' => $m->reply,
            'replied_at' => $m->replied_at?->toIso8601String(),
            'sent_at' => $m->sent_at?->toIso8601String(),
            'delivered_at' => $m->delivered_at?->toIso8601String(),
        ])->values()];
    }

    /**
     * Aba Envios com falha: os SMS que o provedor recusou (com o motivo) ou que nem saíram (cota do plano, ação desligada,
     * nenhum provedor pronto), no período, com a ação, o destino mascarado, a conta e o provedor.
     *
     * @return array{meta: array<string, int>, data: list<array<string, mixed>>}
     */
    protected function failures(Request $request): array
    {
        $filters = $this->failureFilters($request);
        $since = $this->failureSince($filters['period']);
        $page = ListPage::of(SmsMessage::with('account:id,name')->whereIn('status', $filters['failure'] === 'skipped' ? ['skipped', 'canceled'] : ['failed'])
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->latest('id'));

        return ['meta' => ListPage::meta($page), 'data' => collect($page->items())->map(fn (SmsMessage $m) => [
            'id' => $m->id,
            'at' => ($m->failed_at ?? $m->created_at)?->toIso8601String(),
            'action_label' => SmsActions::label($m->action),
            'to' => Phone::mask($m->to),
            'account' => $m->account ? ['id' => $m->account->id, 'name' => $m->account->name] : null,
            'code' => $m->provider_status,
            'error' => $m->error ?: $m->status_detail,
            'provider' => $m->provider ? SmsProviders::label($m->provider) : null,
        ])->values()->all()];
    }

    // ---------------------------------------------------------------- provedores

    /** Saldo de todos os provedores com credencial. */
    public function refresh()
    {
        $errors = [];
        $done = 0;
        foreach (SmsProviders::PROVIDERS as $key => $def) {
            if (! $this->sms->providers()->client($key)->hasKey()) {
                continue;
            }
            $done++;
            if ($error = $this->sms->refreshSnapshot($key)['error']) {
                $errors[] = $error;
            }
        }
        if (! $done) {
            return back()->with('error', 'Conecte a SMS Mais antes de atualizar o saldo.');
        }

        return $errors ? back()->with('error', implode(' ', $errors)) : back()->with('success', 'Saldos atualizados.');
    }

    /** Ordem de envio e provedores ligados. */
    public function providers(Request $request)
    {
        $keys = SmsProviders::DEFAULT_ORDER;
        $data = $request->validate([
            'order' => ['required', 'array', 'size:'.count($keys)],
            'order.*' => ['distinct', Rule::in($keys)],
            'disabled' => ['present', 'array'],
            'disabled.*' => ['distinct', Rule::in($keys)],
        ]);
        Setting::logged('SMS › Provedores de envio', fn () => $this->sms->providers()->save($data['order'], $data['disabled']));
        $this->sms->forget();
        $ready = array_keys($this->sms->providers()->route());

        return back()->with($ready ? 'success' : 'error', $ready
            ? 'Ordem de envio salva: '.implode(' › ', array_map(fn ($k) => SmsProviders::label($k), $ready)).'.'
            : 'Ordem salva, mas nenhum provedor ligado está pronto: nenhum SMS sai até você ligar ou configurar um.');
    }

    public function resume(string $provider)
    {
        $this->sms->providers()->resume($provider);
        ActivityLog::record('channel_resumed', null, [], SmsProviders::label($provider));

        return back()->with('success', SmsProviders::label($provider).' volta para a ordem normal de envio.');
    }

    /** Consulta a situação de um SMS no provedor (sem reenviar). */
    public function check(SmsMessage $smsMessage)
    {
        try {
            $text = $this->sms->check($smsMessage);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $text);
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['strip_accents' => ['required', 'boolean']]);
        Setting::logged('SMS › Texto do SMS', fn () => Setting::put('sms.strip_accents', $data['strip_accents'] ? '1' : '0'));

        return back()->with('success', $data['strip_accents'] ? 'Os acentos serão removidos (até 160 caracteres por parte).' : 'Os acentos serão mantidos (até 70 caracteres por parte).');
    }

    // ---------------------------------------------------------------- ações

    public function updateAction(Request $request, string $action)
    {
        $def = SmsActions::get($action);
        abort_unless($def, 404);
        $data = $request->validate(['active' => ['required', 'boolean'], 'body' => ['nullable', 'string', 'max:640'], 'required' => ['sometimes', 'boolean']], [], ['body' => 'texto']);
        $body = trim((string) ($data['body'] ?? ''));
        // Igual ao padrão: guarda vazio (acompanha melhorias do texto padrão).
        if ($body === trim($def['default'])) {
            $body = '';
        }
        $text = $body !== '' ? $body : $def['default'];
        $unknown = array_diff(SmsText::variables($text), $def['variables']);
        if ($unknown) {
            return back()->withErrors(['body' => 'Variável que esta ação não oferece: {{'.implode('}}, {{', $unknown).'}}.']);
        }
        foreach ($def['required'] ?? [] as $var) {
            if ($data['active'] && ! in_array($var, SmsText::variables($text), true)) {
                return back()->withErrors(['body' => 'O texto precisa ter {{'.$var.'}}.']);
            }
        }
        // Código da conta que não coubesse num SMS seria recusado pela SMS Mais, e ninguém entraria por ele: confere com o maior nome.
        if (PhoneOtpService::sends($action)) {
            [$longest] = $this->sms->compose($action, ['nome' => str_repeat('N', 30)] + SmsActions::examples($action), PhoneOtpService::text($text));
            if (($over = mb_strlen($longest) - SmsMaisClient::MAX_CHARS) > 0) {
                return back()->withErrors(['body' => 'O código precisa caber num SMS de '.SmsMaisClient::MAX_CHARS." caracteres, com a última linha: tire {$over} do texto."]);
            }
        }
        $row = SmsAction::firstOrNew(['action' => $action]);
        $options = $row->options ?? [];
        // Confirmação do celular: "Exigir antes de liberar o app" (as demais ações não têm opções).
        if ($action === 'phone_verification' && array_key_exists('required', $data)) {
            $options['required'] = (bool) $data['required'];
        }
        $row->fill(['active' => $data['active'], 'body' => $body !== '' ? $body : null, 'options' => $options ?: null])->save();
        $this->sms->forget();

        return back()->with('success', 'Ação "'.$def['label'].'" salva.');
    }

    /** Liga todas as ações com o texto padrão (as já configuradas ficam como estão). */
    public function enableAll()
    {
        $n = 0;
        $incomplete = [];
        foreach (SmsActions::ACTIONS as $key => $def) {
            $a = SmsAction::firstOrNew(['action' => $key]);
            if ($a->exists && $a->active) {
                continue;
            }
            // Como em updateAction: sem o código ou o link no texto salvo, a mensagem não serviria a quem recebe.
            if (array_diff($def['required'] ?? [], SmsText::variables($a->text()))) {
                $incomplete[] = $def['label'];

                continue;
            }
            $a->active = true;
            $a->save();
            $n++;
        }
        $this->sms->forget();
        $done = $n ? "{$n} ação(ões) ligada(s) com o texto salvo." : ($incomplete ? 'Nenhuma ação foi ligada.' : 'Todas as ações já estavam ligadas.');

        return back()->with($incomplete ? 'error' : 'success', $done.($incomplete ? ' Falta o código ou o link no texto de: '.implode(', ', $incomplete).'.' : ''));
    }

    public function testAction(Request $request, string $action)
    {
        abort_unless(SmsActions::get($action), 404);
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()]], [], ['phone' => 'celular']);
        $values = SmsActions::examples($action);
        $values['nome'] = SmsService::firstName($request->user()->name);
        $values['codigo'] = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            $message = $this->sms->sendNow($action, (string) Phone::normalize($data['phone']), $values, ['user_id' => $request->user()->id], test: true);
        } catch (RuntimeException $e) {
            return back()->withErrors(['phone' => $e->getMessage()]);
        }
        $via = SmsProviders::label($message->provider);
        if ($message->status === 'uncertain') {
            return back()->with('error', "{$via} não respondeu a tempo: não dá para saber se o SMS de teste saiu. Ele não é reenviado por outro provedor; a situação é conferida em instantes no Histórico.");
        }

        return back()->with('success', "SMS de teste enviado pela {$via}".($message->usedFallback() ? ' (reserva)' : '').'. Confira a entrega em Histórico.');
    }
}
