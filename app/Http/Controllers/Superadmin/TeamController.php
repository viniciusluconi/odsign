<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Equipe interna (usuários com is_superadmin): quem acessa o painel e a quais módulos.
 * As permissões por módulo são overrides de usuário das funcionalidades `superadmin.*`.
 */
class TeamController extends Controller
{
    public const MODULES = [
        'superadmin.accounts' => ['Contas', 'Criar, editar, suspender e excluir contas de clientes.'],
        'superadmin.users' => ['Usuários', 'Gerenciar usuários dos clientes, senhas e sessões.'],
        'superadmin.support' => ['Atendimento', 'Conversas do WhatsApp, do app e do site e o assistente de IA.'],
        'superadmin.plans' => ['Planos', 'Preços, limites e funcionalidades dos planos.'],
        'superadmin.billing' => ['Cobranças', 'Assinaturas, cobranças avulsas e Asaas.'],
        'superadmin.integrations' => ['Integrações', 'Credenciais de Asaas, S3, e-mail e webhooks; WhatsApp e SMS da plataforma.'],
        'superadmin.system' => ['Sistema', 'Saúde da VPS, ações de manutenção e versões.'],
        'superadmin.team' => ['Equipe', 'Conceder e revogar acesso de Superadmin.'],
    ];

    public function index(Request $request): Response
    {
        $team = User::where('is_superadmin', true)->with('account:id,name')->orderBy('name')->get();
        $sessions = DB::table('sessions')->whereIn('user_id', $team->pluck('id'))->selectRaw('user_id, count(*) as c')->groupBy('user_id')->pluck('c', 'user_id');

        return Inertia::render('Superadmin/Team/Index', [
            'members' => $team->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'avatar_url' => $u->avatarUrl(), 'status' => $u->status, 'account' => $u->account?->name,
                'last_login_at' => $u->last_login_at?->toIso8601String(), 'created_at' => $u->created_at?->toIso8601String(),
                'sessions' => (int) ($sessions[$u->id] ?? 0), 'me' => $u->id === $request->user()->id,
                'modules' => collect(self::MODULES)->keys()->mapWithKeys(fn ($k) => [$k => feature($k, $u)]),
            ]),
            'modules' => collect(self::MODULES)->map(fn ($m, $k) => ['key' => $k, 'name' => $m[0], 'description' => $m[1]])->values(),
            'stats' => [
                'members' => $team->count(),
                'active_7d' => $team->filter(fn ($u) => $u->last_login_at && $u->last_login_at->gte(now()->subDays(7)))->count(),
                'impersonations_30d' => ActivityLog::where('action', 'impersonate_start')->where('created_at', '>=', now()->subDays(30))->count(),
            ],
            'selected' => $request->integer('user') ?: null,
        ]);
    }

    /** Busca usuários comuns para promover. */
    public function candidates(Request $request): JsonResponse
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2) {
            return response()->json([]);
        }

        return response()->json(User::where('is_superadmin', false)->where('status', 'active')
            ->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"))
            ->with('account:id,name')->orderBy('name')->limit(8)->get()
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'avatar_url' => $u->avatarUrl(), 'account' => $u->account?->name]));
    }

    public function store(Request $request, FeatureManager $fm)
    {
        $modules = ['modules' => ['nullable', 'array'], 'modules.*' => ['string']];
        if ($request->filled('user_id')) {
            $data = $request->validate(['user_id' => ['required', 'exists:users,id']] + $modules);
            $user = User::findOrFail($data['user_id']);
            abort_if($user->is_superadmin, 422, 'Este usuário já faz parte da equipe.');
            $user->update(['is_superadmin' => true]);
            $msg = "{$user->name} agora faz parte da equipe.";
        } else {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:150'],
                'email' => ['required', 'email', 'max:190', 'unique:users,email'],
                'phone' => ['nullable', 'string', 'max:30', Phone::rule()],
                'password' => ['required', Password::defaults()],
            ] + $modules, [], ['phone' => 'celular']);
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'password' => $data['password'], 'account_id' => $request->user()->account_id,
                'role' => 'admin', 'status' => 'active', 'is_superadmin' => true, 'email_verified_at' => now(),
            ]);
            $msg = 'Superadmin criado.';
        }
        $this->sync($user, $data['modules'] ?? array_keys(self::MODULES), $fm);

        return back()->with('success', $msg);
    }

    public function permissions(Request $request, User $user, FeatureManager $fm)
    {
        abort_unless($user->is_superadmin, 404);
        $data = $request->validate(['modules' => ['present', 'array'], 'modules.*' => ['string']]);
        if ($user->id === $request->user()->id && ! in_array('superadmin.team', $data['modules'], true)) {
            return back()->with('error', 'Você não pode remover o seu próprio acesso à Equipe.');
        }
        $this->sync($user, $data['modules'], $fm);
        ActivityLog::record('permissions_updated', $user, ['modules' => array_values(array_intersect($data['modules'], array_keys(self::MODULES)))]);

        return back()->with('success', 'Permissões atualizadas.');
    }

    public function revoke(Request $request, User $user, FeatureManager $fm)
    {
        abort_if($user->id === $request->user()->id, 422, 'Você não pode revogar o seu próprio acesso.');
        abort_unless($user->is_superadmin, 404);
        $user->update(['is_superadmin' => false]);
        FeatureOverride::where('scope', 'user')->where('scope_id', $user->id)->whereIn('feature_key', array_keys(self::MODULES))->delete();
        $fm->flush();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return back()->with('success', "Acesso de Superadmin revogado de {$user->name}.");
    }

    /** Grava um override explícito (ligado/desligado) para cada módulo. */
    protected function sync(User $user, array $enabled, FeatureManager $fm): void
    {
        foreach (array_keys(self::MODULES) as $key) {
            FeatureOverride::updateOrCreate(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $user->id], ['enabled' => in_array($key, $enabled, true)]);
        }
        $fm->flush();
    }
}
