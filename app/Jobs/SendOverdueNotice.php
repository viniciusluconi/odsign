<?php

namespace App\Jobs;

use App\Models\Payment;
use App\Services\Notifications\AccountAlerts;
use App\Support\Dates;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Bus;

/**
 * Aviso (sino e e-mail) da cobrança vencida: os envios da conta vão parar ou já pararam. A rotina roda à meia-noite de Brasília; o
 * aviso espera a manhã e não sai se, nesse meio tempo, a cobrança foi paga.
 */
class SendOverdueNotice implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public function __construct(public int $paymentId) {}

    /** Às 9h de Brasília; depois disso, na hora. */
    public static function morning(Payment $payment): void
    {
        $nine = now(Dates::tz())->setTime(9, 0);
        rescue(fn () => Bus::dispatch((new self($payment->id))->afterCommit()->delay($nine->isFuture() ? $nine : null)));
    }

    public function handle(AccountAlerts $alerts): void
    {
        $payment = Payment::with('account')->find($this->paymentId);
        if ($payment?->account && $payment->status === 'overdue' && $payment->isOwed() && ! $payment->account->blocked()) {
            $alerts->overdueLimit($payment);
        }
    }
}
