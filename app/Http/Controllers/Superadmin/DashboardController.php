<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SystemInfo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(SystemInfo $system): Response
    {
        $mrr = Subscription::with('plan')->whereIn('status', ['active', 'overdue'])->get()
            ->sum(fn (Subscription $s) => $s->plan?->cycle === 'yearly' ? $s->effectiveValue() / 12 : $s->effectiveValue());

        return Inertia::render('Superadmin/Dashboard', [
            'stats' => [
                'accounts_active' => Account::where('status', 'active')->count(),
                'accounts_suspended' => Account::where('status', 'suspended')->count(),
                'users' => User::count(),
                'mrr' => round($mrr, 2),
                'overdue_count' => Payment::where('status', 'overdue')->count(),
                'overdue_value' => (float) Payment::where('status', 'overdue')->sum('value'),
                'envelopes_month' => Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', now()->startOfMonth())->count(),
            ],
            'integrations' => collect(['asaas', 's3', 'mail', 'webhooks'])->map(function ($t) {
                $i = Integration::where('type', $t)->first();

                return ['type' => $t, 'active' => (bool) $i?->active, 'ok' => $i?->last_test_ok, 'last_error' => $i?->last_error, 'tested_at' => $i?->last_tested_at?->toIso8601String()];
            }),
            'system' => $system->health(),
            'activity' => $this->recent(10),
        ]);
    }

    public function activity(Request $request): Response
    {
        $q = ActivityLog::with('user:id,name,email')->latest('created_at');
        if ($s = $request->input('q')) {
            $q->where(fn ($w) => $w->where('action', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")->orWhere('target_type', 'like', "%{$s}%"));
        }
        $page = $q->paginate(50)->withQueryString();

        return Inertia::render('Superadmin/Activity', [
            'logs' => ['data' => collect($page->items())->map(fn ($l) => $this->row($l)), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]],
            'filters' => ['q' => $request->input('q', '')],
        ]);
    }

    protected function recent(int $n): array
    {
        return ActivityLog::with('user:id,name,email')->latest('created_at')->limit($n)->get()->map(fn ($l) => $this->row($l))->all();
    }

    protected function row(ActivityLog $l): array
    {
        return ['id' => $l->id, 'user' => $l->user?->name ?? 'Sistema', 'action' => $l->action, 'target' => trim(($l->target_type ?? '').' '.($l->description ?? '')), 'ip' => $l->ip, 'created_at' => $l->created_at?->toIso8601String(), 'changes' => $l->changes];
    }
}
