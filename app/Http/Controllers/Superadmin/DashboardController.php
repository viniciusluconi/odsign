<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Superadmin\TodayBoard;
use App\Services\SystemInfo;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Painel Hoje: indicadores curtos e o que precisa de atenção, conforme os módulos de quem vê (TodayBoard). Uso da VPS,
     * saúde, versões e as ações do sistema ficam no Dashboard (módulo Sistema).
     */
    public function __invoke(Request $request, TodayBoard $board): Response
    {
        $me = $request->user();

        return Inertia::render('Superadmin/Dashboard', [
            'kpis' => $board->kpis($me),
            'attention' => $board->attention($me),
        ]);
    }

    /** Amostra de CPU/RAM/disco consultada periodicamente pelo painel. */
    public function resources(SystemInfo $system): JsonResponse
    {
        return response()->json($system->resources());
    }

    /**
     * Grupos de ações do log (filtro em pílulas). Todo código de ActivityLog::record entra num grupo (o ActivityLabelsTest
     * confere); "prefixo*" vale para os códigos montados com uma parte variável ('system_'.$action).
     */
    public const ACTIVITY_TYPES = [
        'changes' => ['created', 'updated', 'restored', 'feature_toggled', 'feature_override', 'permissions_updated', 'user_moved', 'ai_requested', 'ai_suggested'],
        'deletes' => ['deleted', 'account_deletion_requested'],
        'access' => ['login', 'logout', 'sessions_ended', 'impersonate_start', 'impersonate_stop', 'impersonate_expired', 'envelope_downloaded', 'google_linked', 'google_unlinked', 'two_factor_enabled', 'two_factor_disabled', 'two_factor_codes', 'two_factor_recovery_used', 'apple_linked', 'oauth_connected', 'oauth_disconnected', 'user_invited', 'password_link_sent', 'email_change_requested', 'email_changed', 'email_change_canceled', 'support_identity', 'support_action', 'cli_*'],
        'commercial' => [
            'signup', 'signup_plan_changed', 'checkout_started', 'checkout_uncertain', 'checkout_expired', 'checkout_paid', 'checkout_paid_after_cancel', 'plan_canceled', 'plan_resumed', 'plan_ended', 'plan_refunded', 'plan_change_scheduled', 'plan_change_undone', 'plan_change_applied', 'payment_method_changed',
            'usage_started', 'usage_scheduled', 'usage_canceled', 'usage_declined', 'usage_forgiven', 'usage_waived', 'overage_on', 'overage_off', 'card_saved', 'card_removed',
            'trial_started', 'trial_ended', 'trial_extended', 'free_ended', 'free_extended', 'suspended_overdue', 'reactivated_paid', 'reactivated_plan', 'coupon_redeemed', 'referral_*', 'marketing_spend_updated', 'marketing_click_ids', 'ad_tracking_changed', 'site_page_published',
        ],
        'system' => [
            'system_*', 'setting_changed', 'channel_resumed', 'channel_disconnected', 'git_commit', 'git_push', 'git_pull', 'module_review_started', 'module_review_queued', 'module_review_canceled', 'module_review_dequeued', 'module_review_queue_cleared', 'host_hostname', 'host_dns', 'short_link_blocked', 'short_link_unblocked',
            'seal_certificate_installed', 'seal_certificate_replaced', 'seal_certificate_removed', 'job_retried', 'job_discarded', 'proof_reissued', 'app_min_version',
        ],
    ];

    /** Só o que a equipe do Superadmin fez (autores com is_superadmin, também os que saíram da equipe depois não). */
    public static function whereTeam(Builder $q): Builder
    {
        return $q->whereIn('user_id', User::query()->where('is_superadmin', true)->select('id'));
    }

    /** Filtra pelos códigos do grupo (exatos e "prefixo*"). */
    public static function whereType(Builder $q, string $type): Builder
    {
        $codes = self::ACTIVITY_TYPES[$type] ?? [];
        $exact = array_values(array_filter($codes, fn ($c) => ! str_ends_with($c, '*')));
        $prefixes = array_map(fn ($c) => rtrim($c, '*'), array_filter($codes, fn ($c) => str_ends_with($c, '*')));

        // O "_" do prefixo também é curinga no LIKE; nenhum outro código começa com o mesmo texto.
        return $q->where(fn ($w) => $w->whereIn('action', $exact ?: [''])->when($prefixes, fn ($w) => collect($prefixes)->each(fn ($p) => $w->orWhereLike('action', $p.'%'))));
    }

    public function activity(Request $request): Response
    {
        $period = $request->input('period', '7d');
        $since = match ($period) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };
        $actorId = $request->integer('actor') ?: $request->integer('user');
        $actor = $actorId ? User::query()->find($actorId, ['id', 'name']) : null;
        $account = $request->integer('account') ? Account::query()->find($request->integer('account'), ['id', 'name']) : null;
        $base = function () use ($request, $since, $actor, $account) {
            $q = ActivityLog::query();
            if ($since) {
                $q->where('created_at', '>=', $since);
            }
            if (($s = trim((string) $request->input('q'))) !== '') {
                $q->where(fn ($w) => $w->whereLike('action', "%{$s}%")->orWhereLike('description', "%{$s}%")->orWhereLike('target_type', "%{$s}%")->orWhereLike('ip', "%{$s}%"));
            }
            // Quem fez (?actor=, o link "Ver atividade" da Equipe; ?user= dos links antigos) e a conta (?account=).
            if ($actor) {
                $q->where('user_id', $actor->id);
            }
            if ($account) {
                $q->where('account_id', $account->id);
            }

            return $q;
        };
        $type = $request->input('type', 'all');
        $q = $base()->with('user:id,name,email,avatar_path')->latest('created_at')->latest('id');
        if (isset(self::ACTIVITY_TYPES[$type])) {
            self::whereType($q, $type);
        } elseif ($type === 'impersonated') {
            $q->whereNotNull('impersonator_id');
        } elseif ($type === 'team') {
            self::whereTeam($q);
        }
        $page = ListPage::of($q, 50);
        // Alvos que são da equipe: a página deles é a Equipe, e não a de Usuários.
        $team = User::query()->where('is_superadmin', true)->whereIn('id', collect($page->items())->where('target_type', 'User')->pluck('target_id')->filter(fn ($id) => ctype_digit((string) $id)))->pluck('id')->all();
        $actors = ActivityLog::whereNotNull('user_id')->where('created_at', '>=', now()->subDays(30))->distinct()->count('user_id');

        return Inertia::render('Superadmin/Activity', [
            'logs' => ['data' => collect($page->items())->map(fn ($l) => $this->row($l) + ['target_team' => $l->target_type === 'User' && in_array((int) $l->target_id, $team, true)]), 'meta' => ListPage::meta($page)],
            'filters' => ['q' => $request->input('q', ''), 'type' => $type, 'period' => $period, 'actor' => $actor?->id, 'actor_name' => $actor?->name, 'account' => $account?->id, 'account_name' => $account?->name],
            'counts' => [
                'all' => $base()->count(),
                ...collect(self::ACTIVITY_TYPES)->map(fn ($codes, $type) => self::whereType($base(), $type)->count())->all(),
                'impersonated' => $base()->whereNotNull('impersonator_id')->count(),
                'team' => self::whereTeam($base())->count(),
            ],
            'kpis' => [
                'today' => ActivityLog::where('created_at', '>=', now()->startOfDay())->count(),
                'week' => ActivityLog::where('created_at', '>=', now()->subDays(7))->count(),
                'deletes_week' => ActivityLog::where('action', 'deleted')->where('created_at', '>=', now()->subDays(7))->count(),
                'impersonations_30d' => ActivityLog::where('action', 'impersonate_start')->where('created_at', '>=', now()->subDays(30))->count(),
                'actors_30d' => $actors,
            ],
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
