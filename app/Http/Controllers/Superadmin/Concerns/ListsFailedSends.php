<?php

namespace App\Http\Controllers\Superadmin\Concerns;

use App\Support\Dates;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Aba Envios com falha de Superadmin › WhatsApp e › SMS: os mesmos filtros nos dois canais. `failure`: as que o provedor
 * recusou (failed, padrão) ou as que nem saíram (skipped: cota do plano, ação sem modelo, provedor desligado...);
 * `period`: os do Log de atividades mais o mês dos indicadores (o cartão "no mês" leva a ele), padrão 30 dias.
 */
trait ListsFailedSends
{
    /** @return array{failure: string, period: string} */
    protected function failureFilters(Request $request): array
    {
        $period = (string) $request->input('period');

        return [
            'failure' => $request->input('failure') === 'skipped' ? 'skipped' : 'failed',
            'period' => in_array($period, ['today', '7d', '30d', 'month', 'all'], true) ? $period : '30d',
        ];
    }

    /** Início do período (null: todo o período). "Hoje" é o dia de Brasília; o mês é o mesmo dos indicadores. */
    protected function failureSince(string $period): ?Carbon
    {
        return match ($period) {
            'today' => now(Dates::tz())->startOfDay()->utc(),
            '7d' => now()->subDays(7),
            'month' => now()->startOfMonth(),
            'all' => null,
            default => now()->subDays(30),
        };
    }
}
