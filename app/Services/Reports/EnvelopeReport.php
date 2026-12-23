<?php

namespace App\Services\Reports;

use App\Models\Envelope;
use App\Models\User;
use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Os números de Relatórios (o site e o app do celular): os envelopes criados no período (7, 30, 90 ou 365 dias; 30 por
 * padrão), da conta inteira para o administrador e só os que a pessoa enviou para os demais. Os dias são os do horário de
 * Brasília, como em todas as telas.
 */
class EnvelopeReport
{
    public const PERIODS = [7, 30, 90, 365];

    public static function days(mixed $days): int
    {
        return in_array((int) $days, self::PERIODS, true) ? (int) $days : 30;
    }

    /** @return Builder<Envelope> os envelopes do período, que conta com hoje: em 7 dias, hoje e os 6 anteriores, os do gráfico */
    public static function query(User $user, int $days): Builder
    {
        $q = Envelope::envelopes()->where('created_at', '>=', now(Dates::tz())->subDays($days - 1)->startOfDay()->utc());
        if (! $user->isAdmin()) {
            $q->where('sender_id', $user->id);
        }

        return $q;
    }

    /** @return array{days: int, totals: array<string, int|float|null>, series: list<array{date: string, sent: int, completed: int}>} */
    public static function build(User $user, int $days): array
    {
        $q = self::query($user, $days);
        $byStatus = (clone $q)->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $completed = (clone $q)->where('status', 'completed')->whereNotNull('sent_at')->get(['sent_at', 'completed_at']);
        $avgHours = $completed->count() ? round($completed->avg(fn ($e) => $e->sent_at->diffInMinutes($e->completed_at)) / 60, 1) : null;
        $sent = (clone $q)->whereNotNull('sent_at')->count();

        $daily = (clone $q)->whereNotNull('sent_at')->get(['sent_at', 'status'])
            ->groupBy(fn ($e) => Dates::local($e->sent_at)->toDateString())
            ->map(fn ($g) => ['sent' => $g->count(), 'completed' => $g->where('status', 'completed')->count()]);

        $series = collect(range($days - 1, 0))->map(function ($i) use ($daily) {
            $d = now(Dates::tz())->subDays($i)->toDateString();

            return ['date' => $d, 'sent' => $daily[$d]['sent'] ?? 0, 'completed' => $daily[$d]['completed'] ?? 0];
        });

        return [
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
            'series' => $series->values()->all(),
        ];
    }
}
