<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $q = User::with('account:id,name');
        $view = $request->input('view', 'all');
        match ($view) {
            'deleted' => $q->onlyTrashed(),
            'blocked' => $q->where('status', 'blocked'),
            'superadmins' => $q->where('is_superadmin', true),
            default => null,
        };
        if ($s = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"));
        }
        if ($acc = $request->input('account')) {
            $q->where('account_id', $acc);
        }
        $page = $q->latest()->paginate(25)->withQueryString();

        return Inertia::render('Superadmin/Users/Index', [
            'users' => [
                'data' => collect($page->items())->map(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'status' => $u->status, 'is_superadmin' => $u->is_superadmin,
                    'account_id' => $u->account_id, 'account' => $u->account?->name, 'last_login_at' => $u->last_login_at?->toIso8601String(), 'deleted' => (bool) $u->deleted_at,
                ]),
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            ],
            'accounts' => Account::orderBy('name')->get(['id', 'name']),
            'roles' => User::ROLES,
            'filters' => ['q' => $request->input('q', ''), 'view' => $view, 'account' => $request->input('account')],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'account_id' => ['required', 'exists:accounts,id'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', Password::defaults()],
            'is_superadmin' => ['boolean'],
        ]);
        User::create($data + ['status' => 'active', 'email_verified_at' => now()]);

        return back()->with('success', 'Usuário criado.');
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'account_id' => ['required', 'exists:accounts,id'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'status' => ['required', 'in:active,blocked'],
            'is_superadmin' => ['boolean'],
            'password' => ['nullable', Password::defaults()],
        ]);
        if ($user->id === $request->user()->id && (! ($data['is_superadmin'] ?? true) || $data['status'] !== 'active')) {
            return back()->with('error', 'Você não pode remover seu próprio acesso de Superadmin.');
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        if ($data['status'] === 'blocked') {
            $this->killSessions($user);
        }

        return back()->with('success', 'Usuário atualizado.');
    }

    public function sendReset(User $user)
    {
        PasswordBroker::sendResetLink(['email' => $user->email]);

        return back()->with('success', "Link de redefinição enviado para {$user->email}.");
    }

    public function logoutSessions(User $user)
    {
        $this->killSessions($user);

        return back()->with('success', 'Sessões encerradas.');
    }

    protected function block(User $user): void
    {
        $user->update(['status' => 'blocked']);
        $this->killSessions($user);
    }

    protected function killSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'Você não pode excluir a si mesmo.');
        $this->killSessions($user);
        $user->delete();

        return back()->with('success', 'Usuário excluído.')->with('undo', ['url' => route('superadmin.users.restore', $user->id), 'label' => 'Desfazer']);
    }

    public function restore(User $user)
    {
        $user->restore();

        return back()->with('success', 'Usuário restaurado.');
    }

    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['block', 'unblock', 'delete', 'restore', 'move', 'logout'])],
            'ids' => ['required', 'array'],
            'account_id' => ['nullable', 'required_if:action,move', 'exists:accounts,id'],
        ]);
        $ids = collect($data['ids'])->reject(fn ($id) => (int) $id === $request->user()->id);
        $n = 0;
        foreach (User::withTrashed()->whereIn('id', $ids)->get() as $u) {
            match ($data['action']) {
                'block' => $this->block($u),
                'unblock' => $u->update(['status' => 'active']),
                'delete' => $u->delete(),
                'restore' => $u->restore(),
                'move' => $u->update(['account_id' => $data['account_id']]),
                'logout' => $this->killSessions($u),
            };
            $n++;
        }

        return back()->with('success', "{$n} usuário(s) atualizado(s).")
            ->with('undo', $data['action'] === 'delete' ? ['url' => route('superadmin.users.bulk'), 'label' => 'Desfazer', 'data' => ['action' => 'restore', 'ids' => $ids->values()]] : null);
    }
}
