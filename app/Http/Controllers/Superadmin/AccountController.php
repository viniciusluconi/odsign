<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\Concerns\CustomersShell;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\FeatureManager;
use App\Services\PhoneVerification;
use App\Support\Phone;
use App\Support\SignupOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    use CustomersShell;

    public function index(Request $request): Response
    {
        $monthStart = now()->startOfMonth();
        $q = Account::with('plan')->withCount('users')
            ->withMax('users as last_activity_at', 'last_login_at')
            ->withCount(['envelopes as envelopes_month' => fn ($e) => $e->withoutGlobalScopes()->where('is_template', false)->where('sent_at', '>=', $monthStart)]);
        $view = $request->input('view', 'all');
        if ($view === 'deleted') {
            $q->onlyTrashed();
        } elseif (in_array($view, ['active', 'suspended'], true)) {
            $q->where('status', $view);
        }
        if ($s = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('document', 'like', "%{$s}%"));
        }
        if ($plan = $request->input('plan')) {
            $q->where('plan_id', $plan);
        }
        $sort = $request->input('sort', 'recent');
        match ($sort) {
            'name' => $q->orderBy('name'),
            'users' => $q->orderByDesc('users_count'),
            'activity' => $q->orderByDesc('last_activity_at'),
            default => $q->latest(),
        };
        $page = $q->paginate(25)->withQueryString();

        return Inertia::render('Superadmin/Customers/Index', $this->shell($request) + [
            'tab' => 'accounts',
            'accounts' => [
                'data' => collect($page->items())->map(fn (Account $a) => [
                    'id' => $a->id, 'name' => $a->name, 'document' => $a->document, 'email' => $a->email, 'status' => $a->status,
                    'plan' => $a->plan?->name, 'plan_id' => $a->plan_id, 'users_count' => $a->users_count, 'envelopes_month' => (int) $a->envelopes_month,
                    'last_activity_at' => $a->last_activity_at ? Carbon::parse($a->last_activity_at)->toIso8601String() : null,
                    'custom_limits' => $a->custom_limits ?? (object) [], 'created_at' => $a->created_at?->toIso8601String(), 'deleted' => (bool) $a->deleted_at,
                ]),
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            ],
            'plans' => Plan::orderBy('name')->get(['id', 'name']),
            'filters' => ['q' => $request->input('q', ''), 'view' => $view, 'plan' => $request->input('plan'), 'sort' => $sort],
            'counts' => [
                'all' => Account::count(),
                'active' => Account::where('status', 'active')->count(),
                'suspended' => Account::where('status', 'suspended')->count(),
                'deleted' => Account::onlyTrashed()->count(),
            ],
        ]);
    }

    public function show(Request $request, Account $account, FeatureManager $features): Response
    {
        $account->load(['plan', 'subscription', 'payments' => fn ($q) => $q->latest('due_date')->limit(12)]);
        $overrides = FeatureOverride::where('scope', 'account')->where('scope_id', $account->id)->pluck('enabled', 'feature_key');
        $sentMonth = Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', now()->startOfMonth())->count();
        $sentTotal = Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)->whereNotNull('sent_at')->count();
        $storageBytes = DB::table('documents')->join('envelopes', 'envelopes.id', '=', 'documents.envelope_id')->where('envelopes.account_id', $account->id)->sum('documents.size');
        $users = User::withTrashed()->where('account_id', $account->id)->orderByDesc('role')->orderBy('name')->get();
        $admin = $users->first(fn ($u) => $u->role === 'admin' && ! $u->deleted_at && ! $u->is_superadmin);

        return Inertia::render('Superadmin/Accounts/Show', $this->shell($request) + [
            'account' => [
                'id' => $account->id, 'name' => $account->name, 'document' => $account->document, 'email' => $account->email, 'status' => $account->status,
                'plan' => $account->plan?->name, 'plan_id' => $account->plan_id, 'custom_limits' => $account->custom_limits ?? (object) [], 'deleted' => (bool) $account->deleted_at,
                'created_at' => $account->created_at?->toIso8601String(), 'suspended_at' => $account->suspended_at?->toIso8601String(),
                'subscription' => $account->subscription ? ['status' => $account->subscription->status, 'status_label' => Subscription::STATUS_LABELS[$account->subscription->status] ?? $account->subscription->status, 'value' => (float) $account->subscription->effectiveValue(), 'next_due_date' => $account->subscription->next_due_date?->toDateString(), 'trial_ends_at' => $account->subscription->trial_ends_at?->toDateString(), 'canceled_at' => $account->subscription->canceled_at?->toIso8601String(), 'ends_at' => $account->subscription->ends_at?->toDateString()] : null,
                // Teste grátis encerrado sem assinatura e sem plano gratuito: envios pausados até assinar.
                'trial_ended' => $account->trialEnded(),
                // Dias grátis do plano de entrada (só no cadastro, sem renovação) e se já terminaram.
                'free_until' => $account->free_until?->toDateString(),
                'free_ended' => $account->freeEnded(),
                // Suspensa aguardando um plano pago (fim dos dias grátis ou do teste): reativa ao contratar.
                'awaiting_plan' => $account->awaitingPlan(),
                'admin_id' => $admin?->id,
                // Cadastro público: campanha (UTM) e endereço de onde a pessoa veio (SignupOrigin), para medir anúncios.
                'signup_origin' => SignupOrigin::label($account->settings['signup']['origin'] ?? null),
            ],
            'usage' => [
                'users' => $users->whereNull('deleted_at')->count(),
                'max_users' => $account->limit('max_users'),
                'envelopes_month' => $sentMonth,
                'envelopes_total' => $sentTotal,
                'max_envelopes_month' => $account->limit('max_envelopes_month'),
                'storage_mb' => round($storageBytes / 1048576, 1),
                'whatsapp_month' => WhatsappMessage::countingQuota($account->id)->count(),
                'max_whatsapp_month' => $account->limit('max_whatsapp_month'),
                'sms_month' => SmsMessage::countingQuota($account->id)->count(),
                'max_sms_month' => $account->limit('max_sms_month'),
            ],
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'phone_verified' => (bool) $u->phone_verified_at, 'avatar_url' => $u->avatarUrl(), 'role' => $u->role, 'status' => $u->status, 'is_superadmin' => $u->is_superadmin,
                'account_id' => $u->account_id, 'last_login_at' => $u->last_login_at?->toIso8601String(), 'deleted' => (bool) $u->deleted_at,
            ]),
            'payments' => $account->payments->map(fn ($p) => ['id' => $p->id, 'value' => (float) $p->value, 'due_date' => $p->due_date?->toDateString(), 'status' => $p->status]),
            'features' => Feature::where('area', 'app')->orderBy('name')->get()->map(fn ($f) => ['key' => $f->key, 'name' => $f->name, 'override' => $overrides[$f->key] ?? null, 'effective' => $features->enabled($f->key, $admin ?? $users->first())]),
            'activity' => ActivityLog::with('user:id,name,avatar_path')->where('account_id', $account->id)->latest('created_at')->limit(30)->get()->map(fn ($l) => $this->activityRow($l)),
            'plans' => Plan::orderBy('name')->get(['id', 'name']),
            'roles' => User::ROLES,
            'tab' => $request->input('tab', 'overview'),
        ]);
    }

    protected function rules(?Account $account = null): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'plan_id' => ['nullable', 'exists:plans,id'],
            'status' => ['nullable', 'in:active,suspended'],
            'custom_limits' => ['nullable', 'array'],
            'custom_limits.max_users' => ['nullable', 'integer', 'min:0'],
            'custom_limits.max_envelopes_month' => ['nullable', 'integer', 'min:0'],
            'custom_limits.max_whatsapp_month' => ['nullable', 'integer', 'min:0'],
            'custom_limits.max_sms_month' => ['nullable', 'integer', 'min:0'],
            'features' => ['nullable', 'array'],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules() + [
            'admin_name' => ['nullable', 'string', 'max:150'],
            'admin_email' => ['nullable', 'required_with:admin_name', 'email', 'unique:users,email'],
            'admin_password' => ['nullable', 'required_with:admin_email', Password::defaults()],
            // Celular do administrador: exigido quando a confirmação pelo WhatsApp é obrigatória para usar o app.
            'admin_phone' => ['nullable', app(PhoneVerification::class)->required() ? 'required_with:admin_email' : 'nullable', 'string', 'max:30', Phone::rule()],
        ], [], ['admin_phone' => 'celular do administrador']);
        DB::transaction(function () use ($data) {
            $account = Account::create(collect($data)->only(['name', 'document', 'email', 'plan_id', 'custom_limits'])->all() + ['status' => 'active']);
            if (! empty($data['admin_email'])) {
                User::create(['account_id' => $account->id, 'name' => $data['admin_name'] ?: $data['admin_email'], 'email' => $data['admin_email'], 'phone' => $data['admin_phone'] ?? null, 'password' => $data['admin_password'], 'role' => 'admin', 'status' => 'active', 'email_verified_at' => now()]);
            }
        });

        return back()->with('success', 'Conta criada.');
    }

    public function update(Request $request, Account $account, FeatureManager $features)
    {
        $data = $request->validate($this->rules($account));
        $limits = collect($data['custom_limits'] ?? [])->filter(fn ($v) => $v !== null && $v !== '')->all();
        $account->update(collect($data)->only(['name', 'document', 'email', 'plan_id'])->all() + ['custom_limits' => $limits ?: null] + (isset($data['status']) ? ['status' => $data['status']] : []));

        if (isset($data['features'])) {
            foreach ($data['features'] as $key => $value) {
                if ($value === null || $value === 'inherit') {
                    FeatureOverride::where(['feature_key' => $key, 'scope' => 'account', 'scope_id' => $account->id])->delete();
                } else {
                    FeatureOverride::updateOrCreate(['feature_key' => $key, 'scope' => 'account', 'scope_id' => $account->id], ['enabled' => filter_var($value, FILTER_VALIDATE_BOOLEAN)]);
                }
            }
            $features->flush();
        }

        return back()->with('success', 'Conta atualizada.');
    }

    public function toggleStatus(Account $account)
    {
        $suspend = $account->status === 'active';
        $account->update(['status' => $suspend ? 'suspended' : 'active', 'suspended_at' => $suspend ? now() : null]);

        return back()->with('success', $suspend ? 'Conta suspensa.' : 'Conta reativada.');
    }

    public function destroy(Request $request, Account $account)
    {
        abort_if($account->id === $request->user()->account_id, 422, 'Você não pode excluir a sua própria conta.');
        $account->delete();

        return back()->with('success', 'Conta excluída.')->with('undo', ['url' => route('superadmin.accounts.restore', $account->id), 'label' => 'Desfazer']);
    }

    public function restore(Account $account)
    {
        $account->restore();

        return back()->with('success', 'Conta restaurada.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate(['action' => ['required', Rule::in(['suspend', 'activate', 'delete', 'restore'])], 'ids' => ['required', 'array']]);
        $ids = collect($data['ids'])->reject(fn ($id) => (int) $id === $request->user()->account_id);
        $q = Account::withTrashed()->whereIn('id', $ids);
        $n = 0;
        foreach ($q->get() as $a) {
            match ($data['action']) {
                'suspend' => $a->update(['status' => 'suspended', 'suspended_at' => now()]),
                'activate' => $a->update(['status' => 'active', 'suspended_at' => null]),
                'delete' => $a->delete(),
                'restore' => $a->restore(),
            };
            $n++;
        }

        return back()->with('success', "{$n} conta(s) atualizada(s).")
            ->with('undo', $data['action'] === 'delete' ? ['url' => route('superadmin.accounts.bulk'), 'label' => 'Desfazer', 'data' => ['action' => 'restore', 'ids' => $ids->values()]] : null);
    }
}
