<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Deploy\ReleaseService;
use App\Services\SystemInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Painel: uso da VPS (cards) e, para quem tem o módulo Sistema, saúde, versão, ações,
     * configurações, erros e histórico de versões. Indicadores de cada área ficam nas próprias páginas.
     */
    public function __invoke(Request $request, SystemInfo $system, ReleaseService $releases): Response
    {
        $canSystem = feature('superadmin.system', $request->user());

        return Inertia::render('Superadmin/Dashboard', [
            'resources' => $system->resources(),
            'system' => $canSystem ? SystemController::panelData($system, $releases) : null,
        ]);
    }

    /** Amostra de CPU/RAM/disco consultada periodicamente pelo painel. */
    public function resources(SystemInfo $system): JsonResponse
    {
        return response()->json($system->resources());
    }

    /** Grupos de ações do log (filtro em pílulas). */
    public const ACTIVITY_TYPES = [
        'changes' => ['created', 'updated', 'restored', 'feature_toggled', 'permissions_updated'],
        'deletes' => ['deleted'],
        'access' => ['login', 'impersonate_start', 'impersonate_stop'],
    ];

    public function activity(Request $request): Response
    {
        $period = $request->input('period', '7d');
        $since = match ($period) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };
        $base = function () use ($request, $since) {
            $q = ActivityLog::query();
            if ($since) {
                $q->where('created_at', '>=', $since);
            }
            if ($s = trim((string) $request->input('q'))) {
                $q->where(fn ($w) => $w->where('action', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")->orWhere('target_type', 'like', "%{$s}%")->orWhere('ip', 'like', "%{$s}%"));
            }
            if ($uid = $request->integer('user')) {
                $q->where('user_id', $uid);
            }

            return $q;
        };
        $type = $request->input('type', 'all');
        $q = $base()->with('user:id,name,email,avatar_path')->latest('created_at');
        if (isset(self::ACTIVITY_TYPES[$type])) {
            $q->whereIn('action', self::ACTIVITY_TYPES[$type]);
        } elseif ($type === 'impersonated') {
            $q->whereNotNull('impersonator_id');
        }
        $page = $q->paginate(50)->withQueryString();
        $actors = ActivityLog::whereNotNull('user_id')->where('created_at', '>=', now()->subDays(30))->distinct()->pluck('user_id');

        return Inertia::render('Superadmin/Activity', [
            'logs' => ['data' => collect($page->items())->map(fn ($l) => $this->row($l)), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]],
            'filters' => ['q' => $request->input('q', ''), 'type' => $type, 'period' => $period, 'user' => $request->input('user')],
            'counts' => [
                'all' => $base()->count(),
                'changes' => $base()->whereIn('action', self::ACTIVITY_TYPES['changes'])->count(),
                'deletes' => $base()->whereIn('action', self::ACTIVITY_TYPES['deletes'])->count(),
                'access' => $base()->whereIn('action', self::ACTIVITY_TYPES['access'])->count(),
                'impersonated' => $base()->whereNotNull('impersonator_id')->count(),
            ],
            'kpis' => [
                'today' => ActivityLog::where('created_at', '>=', now()->startOfDay())->count(),
                'week' => ActivityLog::where('created_at', '>=', now()->subDays(7))->count(),
                'deletes_week' => ActivityLog::where('action', 'deleted')->where('created_at', '>=', now()->subDays(7))->count(),
                'impersonations_30d' => ActivityLog::where('action', 'impersonate_start')->where('created_at', '>=', now()->subDays(30))->count(),
                'actors_30d' => $actors->count(),
            ],
            'users' => User::withTrashed()->whereIn('id', $actors)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    protected function row(ActivityLog $l): array
    {
        return [
            'id' => $l->id, 'user' => $l->user?->name ?? 'Sistema', 'user_id' => $l->user_id, 'email' => $l->user?->email, 'avatar_url' => $l->user?->avatarUrl(), 'action' => $l->action,
            'target_type' => $l->target_type, 'target_id' => $l->target_id, 'description' => $l->description, 'account_id' => $l->account_id,
            'impersonated' => (bool) $l->impersonator_id, 'ip' => $l->ip, 'created_at' => $l->created_at?->toIso8601String(), 'changes' => $l->changes,
        ];
    }
}
