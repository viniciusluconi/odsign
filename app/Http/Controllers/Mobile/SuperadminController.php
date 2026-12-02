<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\SearchController;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\User;
use App\Services\Superadmin\AccountSignals;
use App\Services\Superadmin\TodayBoard;
use App\Services\SystemInfo;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Painel Super Administrador do app do iPhone (02/12/2026, docs/modulos/app-ios.md): resumo, contas, usuários,
 * atendimento e saúde do servidor, só para o Superadmin completo (middleware app.superadmin). Sem valores em dinheiro,
 * sem plano à venda e sem exclusão: o que mexe em preço, cobrança, integrações e equipe fica no Superadmin do site.
 */
class SuperadminController extends Controller
{
    /** Resumo: os indicadores do painel Hoje sem os de dinheiro e o que precisa de atenção. */
    public function summary(Request $request, TodayBoard $board): JsonResponse
    {
        $me = $request->user();
        $kpis = collect($board->kpis($me))->reject(fn ($k) => ! empty($k['money']))
            ->map(fn ($k) => ['key' => $k['key'], 'label' => $k['label'], 'value' => (int) $k['value'], 'detail' => $k['detail']])->values();
        $attention = collect($board->attention($me))
            ->map(fn ($a) => ['key' => $a['key'], 'label' => $a['label'], 'count' => (int) $a['count'], 'detail' => str_contains((string) $a['detail'], 'R$') ? null : $a['detail'], 'tone' => $a['tone']])->values();
        $today = now()->startOfDay();

        return response()->json(['data' => [
            'kpis' => $kpis,
            'attention' => $attention,
            'totals' => [
                'accounts' => Account::count(),
                'accounts_suspended' => Account::where('status', 'suspended')->count(),
                'users' => User::where('is_superadmin', false)->count(),
                'envelopes_today' => Envelope::withoutGlobalScopes()->where('is_template', false)->where('sent_at', '>=', $today)->count(),
                'envelopes_month' => Envelope::withoutGlobalScopes()->where('is_template', false)->where('sent_at', '>=', now()->startOfMonth())->count(),
                'signups_today' => Account::where('created_at', '>=', $today)->count(),
            ],
        ]]);
    }

    /** Uso do servidor (CPU, memória e disco), o mesmo do Dashboard. */
    public function health(SystemInfo $system): JsonResponse
    {
        return response()->json(['data' => $system->resources() + ['failed_jobs' => DB::table('failed_jobs')->count()]]);
    }

    public function accounts(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:all,active,suspended']]);
        $q = Account::with('plan:id,name')->withCount('users')
            ->withCount(['envelopes as envelopes_month' => fn ($e) => $e->withoutGlobalScopes()->where('is_template', false)->where('sent_at', '>=', now()->startOfMonth())]);
        if (in_array($data['view'] ?? 'all', ['active', 'suspended'], true)) {
            $q->where('status', $data['view']);
        }
        if (($s = trim((string) ($data['q'] ?? ''))) !== '') {
            SearchController::accountQuery($s, true, $q);
        }

        return $this->page($q->latest()->paginate(25), fn (Account $a) => $this->accountRow($a));
    }

    public function account(int $account): JsonResponse
    {
        return response()->json(['data' => $this->accountDetail($this->findAccount($account))]);
    }

    /** Suspender ou reativar (o mesmo do site: Superadmin › Clientes › Contas). */
    public function accountStatus(Request $request, int $account): JsonResponse
    {
        $a = $this->findAccount($account);
        $data = $request->validate(['status' => ['required', 'in:active,suspended']]);
        if ($data['status'] === 'suspended' && $a->id === $request->user()->account_id) {
            throw ValidationException::withMessages(['status' => 'Você não pode suspender a sua própria conta.']);
        }
        $a->update(['status' => $data['status'], 'suspended_at' => $data['status'] === 'suspended' ? ($a->suspended_at ?? now()) : null]);

        return response()->json(['data' => $this->accountDetail($a->refresh()), 'message' => $data['status'] === 'suspended' ? 'Conta suspensa.' : 'Conta reativada.']);
    }

    public function users(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'view' => ['nullable', 'in:all,active,blocked'], 'account' => ['nullable', 'integer']]);
        $q = User::where('is_superadmin', false)->with('account:id,name,status');
        if (in_array($data['view'] ?? 'all', ['active', 'blocked'], true)) {
            $q->where('status', $data['view']);
        }
        if (! empty($data['account'])) {
            $q->where('account_id', $data['account']);
        }
        if (($s = trim((string) ($data['q'] ?? ''))) !== '') {
            SearchController::userQuery($s, $q);
        }

        return $this->page($q->latest()->paginate(25), fn (User $u) => $this->userRow($u));
    }

    public function user(int $user): JsonResponse
    {
        return response()->json(['data' => $this->userDetail($this->findUser($user))]);
    }

    /** Bloquear ou desbloquear (bloquear encerra as sessões do site e os acessos pelos apps). */
    public function userStatus(Request $request, int $user): JsonResponse
    {
        $u = $this->findUser($user);
        $data = $request->validate(['status' => ['required', 'in:active,blocked']]);
        $u->update(['status' => $data['status']]);
        if ($data['status'] === 'blocked') {
            $this->endSessions($u);
        }

        return response()->json(['data' => $this->userDetail($u->refresh()), 'message' => $data['status'] === 'blocked' ? 'Usuário bloqueado.' : 'Usuário desbloqueado.']);
    }

    public function passwordLink(int $user): JsonResponse
    {
        $u = $this->findUser($user);
        $status = PasswordBroker::sendResetLink(['email' => $u->email]);
        if ($status === PasswordBroker::RESET_THROTTLED) {
            throw ValidationException::withMessages(['email' => 'Um link acabou de ser enviado para este usuário. Aguarde um minuto para reenviar.']);
        }
        if ($status !== PasswordBroker::RESET_LINK_SENT) {
            throw ValidationException::withMessages(['email' => 'Não foi possível enviar o link de redefinição.']);
        }

        return response()->json(['message' => "Link de redefinição enviado para {$u->email}."]);
    }

    public function endUserSessions(int $user): JsonResponse
    {
        $u = $this->findUser($user);
        $this->endSessions($u);

        return response()->json(['data' => $this->userDetail($u->refresh()), 'message' => 'Sessões encerradas.']);
    }

    // ------------------------------------------------------------------ formatos

    /** @param  LengthAwarePaginator<int, mixed>  $page */
    protected function page(LengthAwarePaginator $page, callable $row): JsonResponse
    {
        return response()->json([
            'data' => collect($page->items())->map($row)->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** @return array<string, mixed> */
    protected function accountRow(Account $a): array
    {
        return [
            'id' => $a->id, 'name' => $a->name, 'email' => $a->email, 'document' => $a->document, 'status' => $a->status,
            'plan' => $a->plan?->name, 'users_count' => (int) $a->users_count, 'envelopes_month' => (int) $a->envelopes_month,
            'situation' => AccountSignals::situation($a), 'created_at' => $a->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    protected function accountDetail(Account $a): array
    {
        $a->loadMissing('plan:id,name')->loadCount('users')
            ->loadCount(['envelopes as envelopes_month' => fn ($e) => $e->withoutGlobalScopes()->where('is_template', false)->where('sent_at', '>=', now()->startOfMonth())]);
        $users = User::where('account_id', $a->id)->orderByDesc('last_login_at')->limit(20)->get();
        $lastActivity = $users->max('last_login_at');

        return $this->accountRow($a) + [
            'envelopes_total' => Envelope::withoutGlobalScopes()->where('account_id', $a->id)->where('is_template', false)->whereNotNull('sent_at')->count(),
            'last_activity_at' => $lastActivity ? Carbon::parse($lastActivity)->toIso8601String() : null,
            'suspended_at' => $a->suspended_at?->toIso8601String(),
            'users' => $users->map(fn (User $u) => $this->userRow($u->setRelation('account', $a)))->values(),
            'web_url' => route('superadmin.accounts.show', $a),
        ];
    }

    /** @return array<string, mixed> */
    protected function userRow(User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_label' => User::ROLES[$u->role] ?? $u->role,
            'status' => $u->status, 'account' => $u->account ? ['id' => $u->account->id, 'name' => $u->account->name] : null,
            'last_login_at' => $u->last_login_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    protected function userDetail(User $u): array
    {
        $u->loadMissing('account:id,name,status');

        return $this->userRow($u) + [
            'phone' => $u->phone,
            'envelopes_sent' => Envelope::withoutGlobalScopes()->where('sender_id', $u->id)->where('is_template', false)->whereNotNull('sent_at')->count(),
            'devices' => ApiToken::where('user_id', $u->id)->where('kind', 'device')->count(),
            'web_url' => route('superadmin.users.show', $u),
        ];
    }

    protected function findAccount(int $id): Account
    {
        return Account::query()->findOrFail($id);
    }

    /** Só clientes: a equipe interna é assunto do Superadmin › Equipe, no site. */
    protected function findUser(int $id): User
    {
        return User::query()->where('is_superadmin', false)->findOrFail($id);
    }

    /** As sessões do site (como o Superadmin do site) e os tokens dos aparelhos (apps). */
    protected function endSessions(User $u): void
    {
        DB::table('sessions')->where('user_id', $u->id)->delete();
        $u->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        ApiToken::where('user_id', $u->id)->where('kind', 'device')->get()->each->delete();
    }
}
