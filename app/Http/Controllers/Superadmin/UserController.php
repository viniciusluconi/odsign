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
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Auth\PasswordLinks;
use App\Services\Auth\UserSessions;
use App\Services\Erasure;
use App\Services\FeatureManager;
use App\Services\PhoneVerification;
use App\Support\Dates;
use App\Support\ListPage;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    use AppliesFeatureOverrides, CustomersShell, ExplainsFeatures;

    public function index(Request $request): Response
    {
        // A aba Usuários lista só clientes; a equipe interna fica em Superadmin › Equipe.
        $base = fn () => User::where('is_superadmin', false);
        $q = $base()->with('account:id,name,status,settings');
        $view = $request->input('view', 'all');
        match ($view) {
            'active' => $q->where('status', 'active'),
            'blocked' => $q->where('status', 'blocked'),
            'never' => $q->whereNull('last_login_at'),
            default => null,
        };
        // Nome, e-mail ou celular (só os dígitos: "(11) 98765-4321" acha 5511987654321).
        if (($s = trim((string) $request->input('q'))) !== '') {
            SearchController::userQuery(mb_substr($s, 0, 100), $q);
        }
        $account = ($acc = $request->integer('account')) ? Account::query()->find($acc, ['id', 'name']) : null;
        if ($acc) {
            $q->where('account_id', $acc);
        }
        if (($role = $request->input('role')) && isset(User::ROLES[$role])) {
            $q->where('role', $role);
        }
        $sort = $request->input('sort', 'recent');
        match ($sort) {
            'name' => $q->orderBy('name'),
            'login' => $q->orderByRaw('last_login_at is null')->orderByDesc('last_login_at'),
            default => $q->latest(),
        };
        $page = ListPage::of($q->latest('id'));

        return Inertia::render('Superadmin/Customers/Index', $this->shell($request) + [
            'tab' => 'users',
            'users' => [
                'data' => collect($page->items())->map(fn (User $u) => $this->row($u)),
                'meta' => ListPage::meta($page),
            ],
            'roles' => User::ROLES,
            // A conta do filtro (o nome para o chip); o seletor busca as contas no servidor.
            'filters' => ['q' => $request->input('q', ''), 'view' => $view, 'account' => $request->input('account'), 'account_name' => $account?->name, 'role' => $request->input('role'), 'sort' => $sort],
            'counts' => [
                'all' => $base()->count(),
                'active' => $base()->where('status', 'active')->count(),
                'blocked' => $base()->where('status', 'blocked')->count(),
                'never' => $base()->whereNull('last_login_at')->count(),
            ],
        ]);
    }

    public function show(Request $request, User $user): Response|RedirectResponse
    {
        if ($user->is_superadmin) {
            return redirect()->route('superadmin.team.index', ['user' => $user->id]);
        }
        $user->load('account:id,name,status,plan_id,settings', 'account.plan:id,name');
        $activity = ActivityLog::with('user:id,name,avatar_path')
            ->where(fn ($w) => $w->where('user_id', $user->id)->orWhere(fn ($t) => $t->where('target_type', 'User')->where('target_id', $user->id)))
            ->latest('created_at')->limit(40)->get();

        return Inertia::render('Superadmin/Users/Show', $this->shell($request) + [
            'user' => $this->row($user) + [
                'created_at' => $user->created_at?->toIso8601String(),
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'timezone' => $user->timezone,
                'plan' => $user->account?->plan?->name,
                'account_status' => $user->account ? ($user->account->blocked() ? 'suspended' : 'active') : null,
            ],
            'stats' => [
                'sessions' => DB::table('sessions')->where('user_id', $user->id)->count() + UserDevice::where('user_id', $user->id)->count(),
                'envelopes_sent' => Envelope::withoutGlobalScopes()->where('sender_id', $user->id)->where('is_template', false)->whereNotNull('sent_at')->count(),
                'envelopes_month' => Envelope::withoutGlobalScopes()->where('sender_id', $user->id)->where('is_template', false)->where('sent_at', '>=', Dates::monthStart())->count(),
            ],
            'sessions' => self::sessions($user),
            // Por que cada funcionalidade vale o que vale para a pessoa (ajuste dela, da conta, do plano ou o padrão global).
            'featureRows' => $this->featureRows($user, app(FeatureManager::class)),
            'activity' => $activity->map(fn ($l) => $this->activityRow($l)),
            'roles' => User::ROLES,
        ]);
    }

    /**
     * Onde a pessoa está conectada, do uso mais recente para o mais antigo: os navegadores e os aparelhos dos apps.
     *
     * @return list<array{id: string, app: string|null, ip: string|null, agent: string, last_activity: string|null}>
     */
    protected static function sessions(User $user): array
    {
        $browsers = DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->limit(10)->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => ['id' => substr($s->id, 0, 8), 'app' => null, 'ip' => $s->ip_address, 'agent' => Str::limit((string) $s->user_agent, 90), 'last_activity' => Carbon::createFromTimestamp($s->last_activity)->toIso8601String()]);
        $devices = UserDevice::where('user_id', $user->id)->with('token:id,last_used_at')->get()
            ->map(fn (UserDevice $d) => ['id' => 'app-'.$d->id, 'app' => $d->platform === 'android' ? 'App do Android' : 'App do iPhone', 'ip' => null, 'agent' => (string) $d->name, 'last_activity' => ($d->token?->last_used_at ?? $d->last_seen_at)?->toIso8601String()]);

        return $browsers->concat($devices)->sortByDesc('last_activity')->values()->all();
    }

    /**
     * Funcionalidades do app desta pessoa (Herdar, Ligar, Desligar). Os módulos do Superadmin (`superadmin.*`) não passam
     * por aqui: são da Equipe Superadmin (módulo Equipe), que grava a permissão de cada membro.
     */
    public function features(Request $request, User $user, FeatureManager $fm)
    {
        $data = $request->validate(['features' => ['required', 'array'], 'features.*' => ['nullable', 'in:on,off,inherit']]);
        if (collect(array_keys($data['features']))->contains(fn ($k) => str_starts_with((string) $k, 'superadmin.'))) {
            abort(403, 'Os módulos do Superadmin são ajustados em Equipe Superadmin.');
        }
        $valid = Feature::where('area', 'app')->pluck('key')->all();
        $values = collect($data['features'])->only($valid)->map(fn ($v) => self::overrideValue($v))->all();
        $this->applyOverrides($user, $values, $fm);

        return back()->with('success', 'Funcionalidades do usuário atualizadas.');
    }

    protected function row(User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'phone_verified' => (bool) $u->phone_verified_at, 'avatar_url' => $u->avatarUrl(), 'role' => $u->role, 'status' => $u->status, 'is_superadmin' => $u->is_superadmin,
            'account_id' => $u->account_id, 'account' => $u->account?->name, 'account_suspended' => (bool) $u->account?->blocked(),
            'last_login_at' => $u->last_login_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(), 'impersonate_refusal' => ImpersonationController::refusal($u),
        ];
    }

    public function store(Request $request)
    {
        $request->merge(['email' => $request->string('email', '', true)->trim()->lower()->value()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email:filter', 'max:190', 'unique:users,email'],
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'phone' => [app(PhoneVerification::class)->required() ? 'required' : 'nullable', 'string', 'max:30', Phone::rule()],
            'password' => ['required', Password::defaults()],
        ], [], ['phone' => 'celular']);
        User::create(['phone' => Phone::normalize($data['phone'] ?? null)] + $data + ['status' => 'active', 'email_verified_at' => now(), 'is_superadmin' => false]);

        return back()->with('success', 'Usuário criado.');
    }

    public function update(Request $request, User $user, UserSessions $sessions, Erasure $erasure, PasswordLinks $links)
    {
        $request->merge(['email' => $request->string('email', '', true)->trim()->lower()->value()]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', $request->string('email', '', true)->trim()->lower()->value() === $user->email ? 'string' : 'email:filter', 'max:190', Rule::unique('users')->ignore($user->id)],
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', 'in:active,blocked'],
            'is_superadmin' => ['sometimes', 'boolean'],
            'phone' => ['nullable', 'string', 'max:30', Phone::rule()],
            'password' => ['nullable', Password::defaults()],
        ], [], ['phone' => 'celular']);
        if (array_key_exists('phone', $data)) {
            $data['phone'] = Phone::normalize($data['phone']);
        }
        // Os próprios e-mail, celular e senha trocam só em Configurações, que pede a senha atual.
        if ($user->id === $request->user()->id && (mb_strtolower($data['email']) !== mb_strtolower($user->email) || ! empty($data['password'])
            || (array_key_exists('phone', $data) && $data['phone'] !== $user->phone))) {
            return back()->with('error', 'Troque o seu e-mail e o seu celular em Meu perfil e a sua senha em Segurança.');
        }
        if ($user->id === $request->user()->id && (! ($data['is_superadmin'] ?? true) || $data['status'] !== 'active')) {
            return back()->with('error', 'Você não pode remover seu próprio acesso de Superadmin.');
        }
        // Entrar na equipe e sair dela só em Equipe, com o perfil de acesso.
        unset($data['is_superadmin']);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $move = (int) $data['account_id'] !== (int) $user->account_id;
        $from = $user->account?->name;
        $invited = $user->invited_at && PasswordLinks::isInvite($user) && ! isset($data['password']);
        $heir = DB::transaction(function () use ($user, $data, $move, $erasure) {
            $heir = $move ? $erasure->moveUser($user, Account::findOrFail($data['account_id'])) : null;
            $user->update($data);

            return $heir;
        });
        // Antes de encerrar as sessões, que gravam a pessoa de novo. O convite sai com a conta nova.
        $emailChanged = $user->wasChanged('email');
        $user->unsetRelation('account');
        if ($move || isset($data['password'])) {
            $sessions->end($user);
        } elseif ($data['status'] === 'blocked') {
            $sessions->end($user, devices: false);
        }

        return back()->with('success', 'Usuário atualizado.'.($heir ? " Os envelopes e modelos ficaram em {$from}, com {$heir->name}." : '')
            .($invited && $emailChanged ? ' '.$links->reinvite($user, $request->user()) : ''));
    }

    public function sendReset(User $user)
    {
        $status = PasswordBroker::sendResetLink(['email' => $user->email]);
        if ($status === PasswordBroker::RESET_THROTTLED) {
            return back()->with('error', 'Um link acabou de ser enviado para este usuário. Aguarde um minuto para reenviar.');
        }
        if ($status !== PasswordBroker::RESET_LINK_SENT) {
            return back()->with('error', 'Não foi possível enviar o link de redefinição.');
        }
        ActivityLog::record('password_link_sent', $user);

        return back()->with('success', "Link de redefinição enviado para {$user->email}.");
    }

    public function logoutSessions(User $user, UserSessions $sessions)
    {
        $this->endSessions($user, $sessions);

        return back()->with('success', 'Sessões encerradas.');
    }

    protected function endSessions(User $user, UserSessions $sessions): void
    {
        $sessions->end($user);
        ActivityLog::record('sessions_ended', $user);
    }

    protected function block(User $user, UserSessions $sessions): void
    {
        $user->update(['status' => 'blocked']);
        $sessions->end($user, devices: false);
    }

    protected function erase(User $user, Erasure $erasure, UserSessions $sessions): void
    {
        // Os aparelhos saem com o usuário.
        $sessions->end($user, devices: false);
        $erasure->user($user, $erasure->heirFor($user));
    }

    /** Mover de conta (Erasure::moveUser). Quem já está nela não muda. */
    protected function move(User $user, Account $to, Erasure $erasure, UserSessions $sessions): void
    {
        if ((int) $user->account_id !== $to->id) {
            $erasure->moveUser($user, $to);
            $sessions->end($user);
        }
    }

    /** Exclusão definitiva: os envelopes, modelos e pastas passam para o administrador da conta (Erasure::user). */
    public function destroy(Request $request, User $user, Erasure $erasure, UserSessions $sessions)
    {
        abort_if($user->id === $request->user()->id, 422, 'Você não pode excluir a si mesmo.');
        abort_if($user->is_superadmin && ! feature('superadmin.team', $request->user()), 403, 'Superadmins são gerenciados em Equipe.');
        $heir = $erasure->heirFor($user);
        $moved = Envelope::withoutGlobalScopes()->where('sender_id', $user->id)->exists();
        try {
            $this->erase($user, $erasure, $sessions);
        } catch (ValidationException $e) {
            return back()->with('error', $e->validator->errors()->first());
        }
        $msg = $moved && $heir ? "Usuário excluído. Os envelopes e modelos passaram para {$heir->name}." : 'Usuário excluído.';

        // Excluído na própria página do usuário: "voltar" cairia num 404.
        return str_contains(url()->previous(), '/usuarios/'.$user->id)
            ? redirect()->route('superadmin.users.index')->with('success', $msg)
            : back()->with('success', $msg);
    }

    public function bulk(Request $request, Erasure $erasure, UserSessions $sessions)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['block', 'unblock', 'delete', 'move', 'logout'])],
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
            'account_id' => ['nullable', 'required_if:action,move', 'integer', 'exists:accounts,id'],
        ]);
        $ids = collect($data['ids'])->reject(fn ($id) => (int) $id === $request->user()->id);
        $to = $data['action'] === 'move' ? Account::findOrFail($data['account_id']) : null;
        $n = 0;
        $skipped = 0;
        foreach (User::query()->where('is_superadmin', false)->whereIn('id', $ids)->get() as $u) {
            try {
                match ($data['action']) {
                    'block' => $this->block($u, $sessions),
                    'unblock' => $u->update(['status' => 'active']),
                    'delete' => $this->erase($u, $erasure, $sessions),
                    'move' => $this->move($u, $to, $erasure, $sessions),
                    'logout' => $this->endSessions($u, $sessions),
                };
                $n++;
            } catch (ValidationException) {
                $skipped++;
            }
        }
        $done = ['delete' => 'excluído(s)', 'move' => 'movido(s)'][$data['action']] ?? 'atualizado(s)';

        return back()->with('success', "{$n} usuário(s) {$done}.".($skipped ? " {$skipped} com envelopes e sem outro usuário na conta não foi(ram) {$done}." : ''));
    }
}
