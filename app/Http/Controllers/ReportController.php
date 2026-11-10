<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $days = in_array((int) $request->input('days'), [7, 30, 90, 365], true) ? (int) $request->input('days') : 30;
        $from = now()->subDays($days)->startOfDay();
        $q = Envelope::envelopes()->where('created_at', '>=', $from);
        if (! $request->user()->isAdmin()) {
            $q->where('sender_id', $request->user()->id);
        }

        $byStatus = (clone $q)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $completed = (clone $q)->where('status', 'completed')->whereNotNull('sent_at')->get(['sent_at', 'completed_at']);
        $avgHours = $completed->count() ? round($completed->avg(fn ($e) => $e->sent_at->diffInMinutes($e->completed_at)) / 60, 1) : null;
        $sent = (clone $q)->whereNotNull('sent_at')->count();

        $daily = (clone $q)->whereNotNull('sent_at')->get(['sent_at', 'status'])
            ->groupBy(fn ($e) => $e->sent_at->format('Y-m-d'))
            ->map(fn ($g) => ['sent' => $g->count(), 'completed' => $g->where('status', 'completed')->count()]);

        $series = collect(range($days - 1, 0))->map(function ($i) use ($daily) {
            $d = now()->subDays($i)->format('Y-m-d');

            return ['date' => $d, 'sent' => $daily[$d]['sent'] ?? 0, 'completed' => $daily[$d]['completed'] ?? 0];
        });

        return Inertia::render('Reports/Index', [
            'days' => $days,
            'totals' => [
                'sent' => $sent,
                'completed' => (int) ($byStatus['completed'] ?? 0),
                'in_progress' => (int) (($byStatus['sent'] ?? 0) + ($byStatus['delivered'] ?? 0) + ($byStatus['correct'] ?? 0)),
                'declined' => (int) ($byStatus['declined'] ?? 0),
                'voided' => (int) ($byStatus['voided'] ?? 0),
                'expired' => (int) ($byStatus['expired'] ?? 0),
                'drafts' => (int) ($byStatus['created'] ?? 0),
                'completion_rate' => $sent ? round(($byStatus['completed'] ?? 0) / $sent * 100) : null,
                'avg_hours' => $avgHours,
            ],
            'series' => $series->values(),
        ]);
    }
}
