<?php

namespace App\Jobs;

use App\Models\Account;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Services\Billing\UsageBilling;
use App\Services\Notifications\AccountAlerts;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Aviso do aumento de preço do uso, 30 dias antes (Termos, 5.3), aos administradores das contas a que ele pesa: sem $accountId, uma tarefa
 * por conta. Repetir não avisa de novo, e a tabela excluída no meio do caminho não é anunciada.
 */
class AnnounceUsagePrices implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $priceId, public ?int $accountId = null) {}

    public function handle(UsageBilling $billing, AccountAlerts $alerts): void
    {
        $price = UsagePrice::find($this->priceId);
        $before = $price?->previous();
        if (! $before || $price->started()) {
            return;
        }
        if (! $this->accountId) {
            Account::query()->where(fn ($w) => $w->whereHas('plan', fn ($p) => $p->where('usage_based', true))->orWhereIn('id', fn ($q) => $q->select('account_id')->from('saved_cards')))
                ->orderBy('id')->pluck('id')->each(fn (int $id) => self::dispatch($this->priceId, $id));

            return;
        }
        $account = Account::with(['plan', 'subscription'])->find($this->accountId);
        $kind = match (true) {
            ! $account => null,
            UsageBilling::onUsage($account), is_array($account->setting(UsageBilling::NEXT)) => UsageRecord::USAGE,
            $billing->overageOn($account) => UsageRecord::OVERAGE,
            default => null,
        };
        if ($kind && $price->dearerThan($before, $kind)) {
            $alerts->usagePrices($account, $price, $kind);
        }
    }
}
