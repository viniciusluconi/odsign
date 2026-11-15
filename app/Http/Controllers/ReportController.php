<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Support\EnvelopeCsv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        [$days, $q] = $this->period($request);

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

    /**
     * Exportar CSV dos Relatórios: exatamente os envelopes contados na tela (o mesmo período, pela data de criação, e o
     * mesmo recorte: o administrador vê a conta, os demais só o que enviaram), no formato da lista de envelopes.
     */
    public function export(Request $request): StreamedResponse
    {
        [$days, $q] = $this->period($request);

        return EnvelopeCsv::download($q->with(['recipients', 'sender'])->latest()->limit(5000)->get(), "relatorio-{$days}-dias");
    }

    /**
     * Período do relatório (7, 30, 90 ou 365 dias; 30 por padrão) e os envelopes dele.
     *
     * @return array{0: int, 1: Builder<Envelope>}
     */
    protected function period(Request $request): array
    {
        $days = in_array((int) $request->input('days'), [7, 30, 90, 365], true) ? (int) $request->input('days') : 30;
        $q = Envelope::envelopes()->where('created_at', '>=', now()->subDays($days)->startOfDay());
        if (! $request->user()->isAdmin()) {
            $q->where('sender_id', $request->user()->id);
        }

        return [$days, $q];
    }
}
