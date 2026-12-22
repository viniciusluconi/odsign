<?php

namespace App\Jobs;

use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Notifications\AccountAlerts;
use App\Support\Dates;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

/**
 * Aviso (sino e e-mail) de que o plano cancelado, o teste grátis ou os dias grátis terminaram. A conta muda à meia-noite de
 * Brasília, quando acaba o último dia; o aviso espera a manhã e não sai se nesse meio tempo ela contratou um plano.
 */
class SendPlanEndNotice implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    /** @param  string  $notice  planEnded, trialEnded ou freeEnded (AccountAlerts) */
    public function __construct(public string $notice, public int $accountId, public ?int $subscriptionId = null, public ?int $fallbackId = null) {}

    /** Às 9h de Brasília; depois disso, na hora. */
    public static function morning(string $notice, Account $account, ?Subscription $sub = null, ?Plan $fallback = null): void
    {
        $nine = now(Dates::tz())->setTime(9, 0);
        $job = (new self($notice, $account->id, $sub?->id, $fallback?->id))->delay($nine->isFuture() ? $nine : null);
        rescue(fn () => Bus::dispatch($job));
    }

    public function handle(AccountAlerts $alerts): void
    {
        $account = Account::find($this->accountId);
        $fallback = $this->fallbackId ? Plan::find($this->fallbackId) : null;
        if (! $account || ! ($fallback ? (int) $account->plan_id === (int) $fallback->id : $account->awaitingPlan())) {
            return;
        }
        $sub = $this->subscriptionId ? Subscription::find($this->subscriptionId) : null;
        match (true) {
            $this->notice === 'freeEnded' => $alerts->freeEnded($account),
            ! $sub => null,
            $this->notice === 'trialEnded' => $alerts->trialEnded($account, $sub, $fallback),
            default => $alerts->planEnded($account, $sub, $fallback),
        };
    }
}
