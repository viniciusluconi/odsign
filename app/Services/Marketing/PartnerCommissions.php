<?php

namespace App\Services\Marketing;

use App\Models\Account;
use App\Models\Partner;
use App\Models\Payment;
use App\Support\Dates;
use Carbon\CarbonImmutable;

/**
 * Comissão dos parceiros no mês: os pagamentos confirmados (recebidos no mês, no fuso de exibição) das contas que cada
 * parceiro trouxe, vezes o percentual dele. Estornos e cobranças em aberto não entram. O pagamento é manual.
 */
class PartnerCommissions
{
    /** @return list<array{partner_id: int, name: string, code: string, pct: float, accounts: int, paying: int, payments: int, revenue: float, commission: float}> */
    public function month(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', Dates::tz())->startOfDay();
        $end = $start->endOfMonth();
        $rows = [];
        foreach (Partner::withTrashed()->orderBy('name')->get() as $partner) {
            $accounts = Account::withTrashed()->where('partner_id', $partner->id)->pluck('id');
            $payments = $accounts->isEmpty() ? collect() : Payment::whereIn('account_id', $accounts)->where('status', 'received')
                ->whereBetween('paid_at', [$start->utc(), $end->utc()])->get(['account_id', 'value']);
            $revenue = round((float) $payments->sum('value'), 2);
            $pct = (float) $partner->commission_pct;
            $rows[] = [
                'partner_id' => $partner->id, 'name' => $partner->name, 'code' => $partner->code, 'pct' => $pct,
                'accounts' => $accounts->count(), 'paying' => $payments->pluck('account_id')->unique()->count(), 'payments' => $payments->count(),
                'revenue' => $revenue, 'commission' => round($revenue * $pct / 100, 2),
            ];
        }

        return $rows;
    }
}
