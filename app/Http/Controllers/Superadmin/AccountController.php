<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\Superadmin\Concerns\AppliesFeatureOverrides;
use App\Http\Controllers\Superadmin\Concerns\CustomersShell;
use App\Http\Controllers\Superadmin\Concerns\ExplainsFeatures;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Billing\AccountUsage;
use App\Services\Erasure;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Services\PhoneVerification;
use App\Services\Superadmin\AccountSignals;
use App\Services\Superadmin\UsageOverview;
use App\Support\Dates;
use App\Support\ListPage;
use App\Support\Phone;
use App\Support\ShortLink;
use App\Support\SignupOrigin;
use App\Support\TaxId;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    use AppliesFeatureOverrides, CustomersShell, ExplainsFeatures;

    public function index(Request $request, AccountSignals $signals): Response
    {
        $monthStart = Dates::monthStart();
        $q = Account::with(['plan', 'subscription'])->withCount('users')
            ->withMax('users as last_activity_at', 'last_login_at')
            ->withCount(['envelopes as envelopes_month' => fn ($e) => $e->withoutGlobalScopes()->where('is_template', false)->where('sent_at', '>=', $monthStart)]);
        $view = $request->input('view', 'all');
        if (in_array($view, ['active', 'suspended'], true)) {
            $q->where('status', $view);
        } elseif (isset(AccountSignals::VIEWS[$view])) {
            $signals->apply($q, $view);
        } else {
            $view = 'all';
        }
        // Nome, e-mail de cobrança, CPF/CNPJ (só os caracteres que contam) e o nome, o e-mail e o celular das pessoas.
        if (($s = trim((string) $request->input('q'))) !== '') {
            SearchController::accountQuery(mb_substr($s, 0, 100), true, $q);
        }
        if ($plan = $request->integer('plan')) {
            $q->where('plan_id', $plan);
        }
        $sort = $request->input('sort', 'recent');
        match ($sort) {
            'name' => $q->orderBy('name'),
            'users' => $q->orderByDesc('users_count'),
            // Quem nunca teve atividade fica no fim. Só o PostgreSQL começaria pelos vazios, e o MySQL não conhece o NULLS LAST.
            'activity' => $q->orderByRaw('last_activity_at desc'.(DB::connection()->getDriverName() === 'pgsql' ? ' nulls last' : '')),
            default => $q->latest(),
        };
        $page = ListPage::of($q->latest('id'));

        return Inertia::render('Superadmin/Customers/Index', $this->shell($request) + [
            'tab' => 'accounts',
            'accounts' => [
                'data' => collect($page->items())->map(fn (Account $a) => [
                    'id' => $a->id, 'name' => $a->name, 'document' => $a->document, 'email' => $a->email, 'status' => $a->status,
                    'plan' => $a->plan?->name, 'plan_id' => $a->plan_id, 'users_count' => $a->users_count, 'envelopes_month' => (int) $a->envelopes_month,
                    'last_activity_at' => $a->last_activity_at ? Carbon::parse($a->last_activity_at)->toIso8601String() : null,
                    'custom_limits' => $a->custom_limits ?? (object) [], 'created_at' => $a->created_at?->toIso8601String(),
                    'situation' => AccountSignals::situation($a),
                ]),
                'meta' => ListPage::meta($page),
            ],
            'plans' => self::planOptions(),
            'filters' => ['q' => $request->input('q', ''), 'view' => $view, 'plan' => $request->input('plan'), 'sort' => $sort],
            'counts' => [
                'all' => Account::count(),
                'active' => Account::where('status', 'active')->count(),
                'suspended' => Account::where('status', 'suspended')->count(),
                ...$signals->counts(),
            ],
            'signalViews' => AccountSignals::VIEWS,
        ]);
    }

    public function show(Request $request, Account $account, FeatureManager $features): Response
    {
        $me = $request->user();
        $account->load(['plan', 'subscription.plan', 'payments' => fn ($q) => $q->with(['subscription:id,status,plan_id', 'subscription.plan:id,name'])->latest('due_date')->limit(24)]);
        $month = AccountUsage::envelopes($account);
        $sentTotal = Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)->whereNotNull('sent_at')->count();
        $storageBytes = DB::table('documents')->join('envelopes', 'envelopes.id', '=', 'documents.envelope_id')->where('envelopes.account_id', $account->id)->sum('documents.size');
        $users = User::query()->where('account_id', $account->id)->orderByDesc('role')->orderBy('name')->get()->each->setRelation('account', $account);
        $admin = $users->first(fn ($u) => $u->role === 'admin' && ! $u->is_superadmin && $u->status === 'active');
        $sub = $account->subscription;
        $billing = feature('superadmin.billing', $me);
        $activity = ActivityLog::with('user:id,name,avatar_path')->where('account_id', $account->id)->latest('created_at')->limit(30)->get();

        return Inertia::render('Superadmin/Accounts/Show', $this->shell($request) + [
            'account' => [
                'id' => $account->id, 'name' => $account->name, 'document' => $account->document, 'email' => $account->email, 'status' => $account->status,
                'plan' => $account->plan?->name, 'plan_id' => $account->plan_id, 'custom_limits' => $account->custom_limits ?? (object) [],
                'created_at' => $account->created_at?->toIso8601String(), 'suspended_at' => $account->suspended_at?->toIso8601String(),
                'subscription' => $sub ? [
                    'status' => $sub->status, 'status_label' => Subscription::STATUS_LABELS[$sub->status] ?? $sub->status, 'value' => (float) $sub->effectiveValue(),
                    'next_due_date' => $sub->next_due_date?->toDateString(), 'trial_ends_at' => $sub->trial_ends_at?->toDateString(), 'canceled_at' => $sub->canceled_at?->toIso8601String(), 'ends_at' => $sub->ends_at?->toDateString(),
                    // Para a gaveta de assinatura (Trocar plano) já abrir com o que está em vigor.
                    'plan_id' => $sub->plan_id, 'discount' => (float) $sub->discount, 'courtesy' => (bool) $sub->courtesy, 'billing_type' => $sub->billing_type, 'cycle' => $sub->plan?->cycle,
                ] : null,
                // Receita por mês da assinatura paga (o anual dividido por 12), com os descontos.
                'mrr' => $sub && in_array($sub->status, ['active', 'overdue'], true) && $sub->effectiveValue() > 0 ? round($sub->plan?->cycle === 'yearly' ? $sub->effectiveValue() / 12 : $sub->effectiveValue(), 2) : null,
                // Situação com o motivo (da suspensão, ou o que pede atenção comercial).
                'situation' => AccountSignals::situation($account),
                'last_access_at' => $users->max('last_login_at')?->toIso8601String(),
                // Teste grátis encerrado sem assinatura e sem plano gratuito: envios pausados até assinar.
                'trial_ended' => $account->trialEnded(),
                // Dias grátis do plano de entrada (só no cadastro, sem renovação) e se já terminaram.
                'free_until' => $account->free_until?->toDateString(),
                'free_ended' => $account->freeEnded(),
                // Estender os dias grátis: no plano gratuito de entrada (também suspensa no fim deles).
                'can_extend_free' => (bool) $account->free_until && $account->onFreePlan(),
                // Suspensa aguardando um plano pago (fim dos dias grátis ou do teste): reativa ao contratar.
                'awaiting_plan' => $account->awaitingPlan(),
                'admin_id' => $admin?->id,
                'admin' => $admin ? ['id' => $admin->id, 'name' => $admin->name, 'email' => $admin->email, 'refusal' => ImpersonationController::refusal($admin)] : null,
                // Cadastro público: campanha (UTM) e endereço de onde a pessoa veio (SignupOrigin), para medir anúncios.
                'signup_origin' => SignupOrigin::label($account->settings['signup']['origin'] ?? null),
            ],
            'usage' => [
                'users' => $users->count(),
                'max_users' => $account->limit('max_users'),
                'envelopes_month' => $month['used'],
                'envelopes_total' => $sentTotal,
                'max_envelopes_month' => $month['limit'],
                'storage_mb' => round($storageBytes / 1048576, 1),
                'whatsapp_month' => WhatsappMessage::countingQuota($account->id)->count(),
                'max_whatsapp_month' => $account->limit('max_whatsapp_month'),
                'sms_month' => SmsMessage::countingQuota($account->id)->count(),
                'max_sms_month' => $account->limit('max_sms_month'),
                // Links curtos: só com o domínio curto no ar.
                'links' => ShortLink::domain() !== null ? app(ShortUrls::class)->standing($account) : null,
            ],
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'phone_verified' => (bool) $u->phone_verified_at, 'avatar_url' => $u->avatarUrl(), 'role' => $u->role, 'status' => $u->status, 'is_superadmin' => $u->is_superadmin,
                'account_id' => $u->account_id, 'last_login_at' => $u->last_login_at?->toIso8601String(), 'impersonate_refusal' => ImpersonationController::refusal($u),
            ]),
            'payments' => $account->payments->map(fn (Payment $p) => BillingController::paymentRow($p->setRelation('account', $account))),
            // Por que cada funcionalidade vale o que vale para a conta (ajuste da conta, plano ou padrão global).
            // Nunca `features`: a página trocaria a prop compartilhada, e o menu do membro mostraria todos os módulos.
            'featureRows' => $this->featureRows($account, $features),
            'activity' => $activity->map(fn ($l) => $this->activityRow($l)),
            // Linha do tempo única: o log e as cobranças da conta.
            'timeline' => $this->timeline($account, $activity),
            'plans' => self::planOptions(),
            // Gaveta de assinatura (Trocar plano, Dar cortesia), só com o módulo Cobranças.
            'subscriptionPlans' => $billing ? Plan::assignable()->map(fn (Plan $p) => $p->only(['id', 'name', 'price', 'discount_pct', 'cycle'])) : [],
            // Pague pelo uso e excedente; null para quem nunca pagou por envelope.
            'usageBilling' => app(UsageOverview::class)->account($account),
            'roles' => User::ROLES,
            'tab' => $request->input('tab', 'overview'),
        ]);
    }

    /**
     * Linha do tempo da conta: o log (o que foi feito nela e por ela) e as cobranças (criada, paga, vencida, cancelada), do mais
     * novo para o mais antigo.
     *
     * @return list<array<string, mixed>>
     */
    protected function timeline(Account $account, Collection $activity): array
    {
        $items = $activity->map(fn (ActivityLog $l) => ['kind' => 'log', 'id' => 'log-'.$l->id, 'at' => $l->created_at?->toIso8601String()] + $this->activityRow($l))->all();
        foreach ($account->payments as $p) {
            $when = $p->status === 'received' ? ($p->paid_at ?? $p->updated_at) : ($p->status === 'pending' ? $p->created_at : $p->updated_at);
            $items[] = [
                'kind' => 'payment', 'id' => 'pay-'.$p->id, 'at' => $when?->toIso8601String(),
                'title' => 'Cobrança de R$ '.number_format((float) $p->value, 2, ',', '.').': '.mb_strtolower(Payment::STATUS_LABELS[$p->status] ?? $p->status),
                'detail' => trim(($p->description ? $p->description.' · ' : '').'vence '.Dates::date($p->due_date?->toDateString())),
                'tone' => match ($p->status) {
                    'received' => 'success', 'overdue' => 'danger', 'pending' => 'warning', default => 'neutral',
                },
            ];
        }
        usort($items, fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        return array_slice($items, 0, 40);
    }

    /**
     * Estender o teste grátis (trial_ends_at da assinatura em teste) ou os dias grátis do plano de entrada (free_until):
     * soma os dias ao último dia (ou a hoje, se já passou), refaz o aviso de fim e grava os dias e o motivo no log. A
     * conta suspensa no fim dos dias grátis volta a funcionar.
     */
    public function extend(Request $request, Account $account)
    {
        $data = $request->validate([
            'type' => ['required', 'in:trial,free'],
            'days' => ['required', 'integer', 'min:1', 'max:90'],
            'reason' => ['required', 'string', 'max:200'],
        ], [], ['days' => 'dias', 'reason' => 'motivo']);
        $today = Carbon::parse(Dates::today());
        $from = fn (?Carbon $end) => ($end && $end->toDateString() >= $today->toDateString() ? $end->copy() : $today->copy()->subDay())->addDays((int) $data['days'])->toDateString();

        if ($data['type'] === 'trial') {
            $sub = $account->subscription;
            if ($sub?->status !== 'trial') {
                return back()->with('error', 'A conta não está em teste grátis.');
            }
            $until = $from($sub->trial_ends_at);
            $sub->update(['trial_ends_at' => $until, 'trial_reminded_at' => null]);
            ActivityLog::record('trial_extended', $account, ['dias' => (int) $data['days'], 'até' => $until, 'motivo' => $data['reason']], 'Teste grátis do plano '.$sub->plan?->name.' até '.Dates::date($until));

            return back()->with('success', 'Teste grátis estendido até '.Dates::date($until).'.');
        }

        if (! $account->free_until || ! $account->onFreePlan()) {
            return back()->with('error', 'A conta não está nos dias grátis do plano de entrada.');
        }
        $until = $from($account->free_until);
        $settings = $account->settings ?? [];
        $reactivate = $account->awaitingPlan() && ($settings[Account::AWAITING_PLAN]['reason'] ?? null) === 'free';
        if ($reactivate) {
            unset($settings[Account::AWAITING_PLAN]);
        }
        $account->forceFill(['free_until' => $until, 'free_reminded_at' => null, 'free_ended_at' => null] + ($reactivate ? ['status' => 'active', 'suspended_at' => null, 'settings' => $settings] : []))->save();
        ActivityLog::record('free_extended', $account, ['dias' => (int) $data['days'], 'até' => $until, 'motivo' => $data['reason']] + ($reactivate ? ['reativada' => true] : []), 'Dias grátis até '.Dates::date($until));

        return back()->with('success', 'Dias grátis estendidos até '.Dates::date($until).($reactivate ? '; a conta voltou a funcionar.' : '.'));
    }

    /** Para filtrar e mostrar o plano; a conta nova não começa no Pague pelo uso (usage_based). @return Collection<int, array<string, mixed>> */
    protected static function planOptions(): Collection
    {
        return Plan::orderBy('name')->get()->map(fn (Plan $p) => ['id' => $p->id, 'name' => $p->name, 'usage_based' => (bool) $p->usage_based]);
    }

    /** @return array<string, string> os limites próprios com o nome da tela, nas mensagens de erro */
    protected static function limitNames(): array
    {
        return Arr::prependKeysWith(Plan::LIMITS, 'custom_limits.');
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'document' => ['nullable', 'string', 'max:30', TaxId::rule()],
            'email' => ['nullable', 'email:filter', 'max:190'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'custom_limits' => ['nullable', 'array'],
            ...Arr::prependKeysWith(array_fill_keys(array_keys(Plan::LIMITS), ['nullable', 'integer', 'min:0', 'max:'.Plan::MAX_LIMIT]), 'custom_limits.'),
            'features' => ['nullable', 'array'],
        ];
    }

    public function store(Request $request)
    {
        $request->filled('admin_email') && $request->merge(['admin_email' => $request->string('admin_email', '', true)->trim()->lower()->value()]);
        $data = $request->validate($this->rules() + [
            'admin_name' => ['nullable', 'string', 'max:150'],
            'admin_email' => ['nullable', 'required_with:admin_name', 'email:filter', 'max:190', 'unique:users,email'],
            'admin_password' => ['nullable', 'required_with:admin_email', Password::defaults()],
            // Celular do administrador: exigido quando a confirmação pelo WhatsApp é obrigatória para usar o app.
            'admin_phone' => ['nullable', app(PhoneVerification::class)->required() ? 'required_with:admin_email' : 'nullable', 'string', 'max:30', Phone::rule()],
        ], [], self::limitNames() + ['admin_phone' => 'celular do administrador']);
        if (! empty($data['plan_id']) && Plan::find($data['plan_id'])?->usage_based) {
            throw ValidationException::withMessages(['plan_id' => 'O Pague pelo uso é ativado pelo próprio cliente, com o cartão dele. Escolha outro plano.']);
        }
        DB::transaction(function () use ($data) {
            $data['document'] = filled($data['document'] ?? null) ? TaxId::format($data['document']) : null;
            $account = Account::create(collect($data)->only(['name', 'document', 'email', 'plan_id', 'custom_limits'])->all() + ['status' => 'active']);
            if (! empty($data['admin_email'])) {
                User::create(['account_id' => $account->id, 'name' => $data['admin_name'] ?: $data['admin_email'], 'email' => $data['admin_email'], 'phone' => Phone::normalize($data['admin_phone'] ?? null), 'password' => $data['admin_password'], 'role' => 'admin', 'status' => 'active', 'email_verified_at' => now()]);
            }
        });

        return back()->with('success', 'Conta criada.');
    }

    /**
     * Cadastro, limites próprios e funcionalidades da conta: só o que veio no pedido. O plano muda só pela assinatura
     * (BillingController::subscribe) e a situação, por Suspender e Reativar.
     */
    public function update(Request $request, Account $account, FeatureManager $features)
    {
        // O CPF ou CNPJ errado que já estava na conta não impede de mudar o resto: só o que muda é conferido.
        $same = TaxId::normalize($request->string('document')->value()) === TaxId::normalize($account->document);
        $rules = ($same ? ['document' => ['nullable', 'string', 'max:30']] : []) + $this->rules();
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:150']] + collect($rules)->except('plan_id')->all(), [], self::limitNames());
        $changes = collect($data)->only(['name', 'document', 'email'])->all();
        if (! $same && filled($changes['document'] ?? null)) {
            $changes['document'] = TaxId::format($changes['document']);
        }
        if ($request->has('custom_limits')) {
            $changes['custom_limits'] = collect($data['custom_limits'] ?? [])->filter(fn ($v) => $v !== null && $v !== '')->all() ?: null;
        }
        $account->update($changes);

        // Só as funcionalidades do app: um ajuste de conta num módulo do Superadmin (`superadmin.*`) valeria para a equipe
        // inteira da conta da operação.
        if (isset($data['features'])) {
            $valid = Feature::where('area', 'app')->pluck('key')->all();
            $this->applyOverrides($account, collect($data['features'])->only($valid)->map(fn ($v) => self::overrideValue($v))->all(), $features);
        }

        return back()->with('success', 'Conta atualizada.');
    }

    /**
     * Suspender ou Reativar, conforme a situação que a tela mostrava: numa página aberta há tempo, o botão nunca faz o
     * contrário do que diz.
     */
    public function setStatus(Request $request, Account $account)
    {
        $to = $request->input('status');
        if (! in_array($to, ['active', 'suspended'], true)) {
            return back()->with('error', 'Nada mudou: recarregue a página e tente de novo.');
        }
        // Quem já está assim não muda: a suspensa por atraso enquanto a página estava aberta ainda volta quando pagar.
        if ($account->status === $to) {
            return back()->with('success', $to === 'active' ? 'A conta já estava ativa.' : ($account->sendingPaused() ? 'Os envios da conta já estavam parados · ' : 'A conta já estava suspensa · ').AccountSignals::suspensionReason($account));
        }
        $account->setStatusByTeam($to === 'active');

        return back()->with('success', $to === 'active' ? 'Conta reativada.' : 'Conta suspensa.');
    }

    /** Exclusão definitiva da conta, com tudo o que é dela (Erasure::account). */
    public function destroy(Request $request, Account $account, Erasure $erasure)
    {
        abort_if($account->id === $request->user()->account_id, 422, 'Você não pode excluir a sua própria conta.');
        try {
            $erasure->account($account, $request->boolean('forgive_usage'));
        } catch (ValidationException $e) {
            return back()->with('error', "A conta {$account->name} não foi excluída. ".$e->validator->errors()->first());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', "A conta {$account->name} não foi excluída por uma falha, e nada dela foi apagado. Tente de novo em alguns minutos.");
        }

        return redirect()->route('superadmin.accounts.index')->with('success', "Conta {$account->name} excluída.");
    }

    public function bulk(Request $request, Erasure $erasure)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['suspend', 'activate', 'delete'])], 'ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $ids = collect($data['ids'])->reject(fn ($id) => (int) $id === $request->user()->account_id);
        $q = Account::query()->whereIn('id', $ids);
        $n = 0;
        $refused = [];
        $failed = 0;
        foreach ($q->get() as $a) {
            try {
                match ($data['action']) {
                    'suspend' => $a->setStatusByTeam(false),
                    'activate' => $a->setStatusByTeam(true),
                    'delete' => $erasure->account($a),
                };
                $n++;
            } catch (ValidationException $e) {
                $refused[] = "{$a->name}: ".$e->validator->errors()->first();
            } catch (\Throwable $e) {
                // Uma conta que falha não para as outras, e continua inteira.
                report($e);
                $failed++;
            }
        }
        $msg = $data['action'] === 'delete' ? "{$n} conta(s) excluída(s)." : "{$n} conta(s) atualizada(s).";
        // O motivo das três primeiras: a mensagem precisa caber na tela.
        $msg .= $refused ? ' '.count($refused).' não foi(ram) excluída(s). '.implode(' ', array_slice($refused, 0, 3)) : '';

        return back()->with($failed || $refused ? 'error' : 'success', $msg.($failed ? " {$failed} não mudou(aram) por uma falha: tente de novo em alguns minutos." : ''));
    }
}
