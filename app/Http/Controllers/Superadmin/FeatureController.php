<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\Concerns\AppliesFeatureOverrides;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Review\AppModuleReviewCatalog;
use App\Services\Review\ModuleReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeatureController extends Controller
{
    use AppliesFeatureOverrides;

    public function index(Request $request, FeatureManager $fm): Response
    {
        $fm->sync();
        $counts = FeatureOverride::selectRaw('feature_key, scope, count(*) as c')->groupBy('feature_key', 'scope')->get()->groupBy('feature_key');

        return Inertia::render('Superadmin/Features', [
            'features' => Feature::orderBy('area')->orderBy('name')->get()->map(fn (Feature $f) => [
                'key' => $f->key, 'name' => $f->name, 'area' => $f->area, 'enabled' => $f->default_enabled,
                'overrides' => ($counts[$f->key] ?? collect())->pluck('c', 'scope'),
            ]),
            'tab' => $request->input('tab', 'app'),
            // Quem pode mudar o quê: as do app com o módulo Planos, os módulos do Superadmin com o módulo Equipe.
            'can' => ['app' => feature('superadmin.plans', $request->user()), 'superadmin' => feature('superadmin.team', $request->user())],
            // Revisão de módulo pela IA: só para quem tem o módulo Sistema (altera o código local).
            'reviews' => fn () => feature('superadmin.system', $request->user()) ? [
                'modules' => app(ModuleReviewService::class)->overview(),
                // Módulos do app sem chave de funcionalidade (aba Outros módulos): só revisão, sem liga/desliga.
                'others' => AppModuleReviewCatalog::list(),
                'blockers' => app(ModuleReviewService::class)->blockers(),
            ] : null,
        ]);
    }

    /**
     * Padrão global ou ajuste de uma pessoa. Módulos do Superadmin (`superadmin.*`) só com o módulo Equipe; funcionalidades
     * do app só com o módulo Planos (a rota é de todo o Superadmin: sem esta conferência, um membro com perfil restrito se
     * dava qualquer módulo). Ninguém tira o próprio acesso à Equipe.
     */
    public function update(Request $request, FeatureManager $fm)
    {
        $data = $request->validate([
            'key' => ['required', 'exists:features,key'],
            'enabled' => ['nullable', 'boolean'],
            'scope' => ['nullable', 'in:global,user'],
            'user_id' => ['nullable', 'required_if:scope,user', 'exists:users,id'],
            'value' => ['nullable', 'required_if:scope,user', 'in:on,off,inherit'],
        ]);
        $me = $request->user();
        $key = $data['key'];
        $module = self::moduleFor($key);
        abort_unless(feature($module, $me), 403, self::DENIED[$module]);

        if (($data['scope'] ?? 'global') === 'user') {
            $target = User::findOrFail($data['user_id']);
            if ($key === 'superadmin.team' && $target->id === $me->id && $data['value'] !== 'on') {
                return back()->with('error', 'Você não pode remover o seu próprio acesso à Equipe.');
            }
            $this->applyOverrides($target, [$key => $data['value']], $fm);
        } else {
            $enabled = (bool) ($data['enabled'] ?? false);
            // Desligar o padrão da Equipe tira o módulo de quem não tem ajuste próprio, inclusive de quem desliga.
            if ($key === 'superadmin.team' && ! $enabled && $fm->explain($key, $me)['level'] !== 'user') {
                return back()->with('error', 'Você perderia o próprio acesso à Equipe. Dê o módulo a você em Equipe Superadmin antes de desligar o padrão.');
            }
            Feature::where('key', $key)->update(['default_enabled' => $enabled]);
            ActivityLog::record('feature_toggled', null, ['key' => $key, 'enabled' => $enabled], $key);
        }
        $fm->flush();

        return back()->with('success', 'Funcionalidade atualizada.');
    }

    /** Mensagem da recusa por módulo. */
    public const DENIED = [
        'superadmin.team' => 'Os módulos do Superadmin só mudam com o módulo Equipe.',
        'superadmin.plans' => 'As funcionalidades do app só mudam com o módulo Planos.',
    ];

    /** Módulo que libera mudar a chave: Equipe para os módulos do Superadmin, Planos para as do app. */
    public static function moduleFor(string $key): string
    {
        $area = Feature::where('key', $key)->value('area');

        return str_starts_with($key, 'superadmin.') || $area === 'superadmin' ? 'superadmin.team' : 'superadmin.plans';
    }

    /**
     * "N por plano, conta, usuário" de Funcionalidades: quem tem um ajuste próprio desta chave e o que ele diz, com o link
     * para a página onde o ajuste é mudado (o plano em Planos, a conta e a pessoa nas próprias páginas).
     */
    public function overrides(Request $request, string $key): JsonResponse
    {
        abort_unless(Feature::where('key', $key)->exists(), 404);
        $me = $request->user();
        $rows = FeatureOverride::where('feature_key', $key)->orderBy('scope')->orderBy('scope_id')->limit(500)->get()->groupBy('scope');
        $names = [
            'plan' => Plan::withTrashed()->whereIn('id', ($rows['plan'] ?? collect())->pluck('scope_id'))->pluck('name', 'id'),
            'account' => Account::withTrashed()->whereIn('id', ($rows['account'] ?? collect())->pluck('scope_id'))->pluck('name', 'id'),
            'user' => User::withTrashed()->whereIn('id', ($rows['user'] ?? collect())->pluck('scope_id'))->get(['id', 'name', 'email', 'is_superadmin'])->keyBy('id'),
        ];
        $can = ['plan' => feature('superadmin.plans', $me), 'account' => feature('superadmin.accounts', $me), 'user' => feature('superadmin.users', $me), 'team' => feature('superadmin.team', $me)];
        $out = [];
        foreach (['plan', 'account', 'user'] as $scope) {
            foreach ($rows[$scope] ?? [] as $o) {
                $person = $scope === 'user' ? ($names['user'][$o->scope_id] ?? null) : null;
                $url = match ($scope) {
                    'plan' => $can['plan'] ? route('superadmin.plans.index') : null,
                    'account' => $can['account'] ? route('superadmin.accounts.show', ['account' => $o->scope_id, 'tab' => 'features']) : null,
                    default => $person?->is_superadmin ? ($can['team'] ? route('superadmin.team.index', ['user' => $o->scope_id]) : null) : ($can['user'] ? route('superadmin.users.show', $o->scope_id) : null),
                };
                $out[] = [
                    'scope' => $scope,
                    'id' => (int) $o->scope_id,
                    'name' => $scope === 'user' ? ($person?->name ?? 'Usuário #'.$o->scope_id) : ($names[$scope][$o->scope_id] ?? ($scope === 'plan' ? 'Plano #' : 'Conta #').$o->scope_id),
                    'detail' => $person?->email,
                    'enabled' => (bool) $o->enabled,
                    'url' => $url,
                ];
            }
        }

        return response()->json(['key' => $key, 'items' => $out]);
    }
}
