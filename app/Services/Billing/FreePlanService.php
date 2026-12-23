<?php

namespace App\Services\Billing;

use App\Jobs\SendPlanEndNotice;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\AccountAlerts;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Plano gratuito de entrada (o Starter, "Experimente grátis"; decisão de 13/11/2026): só no cadastro, uma vez por conta, por
 * Plan::freeDays() dias (accounts.free_until, gravado pelo modelo e nunca refeito). No fim, ou a conta já contratou um plano
 * pago ou é suspensa até contratar (Account::suspendAwaitingPlan): o administrador entra só para contratar e, ao pagar, a
 * conta reativa sozinha; com o Starter ela não volta. Aqui (billing:free-plans) saem a suspensão, à meia-noite de Brasília,
 * e, às 9h, o aviso REMIND_DAYS antes do fim e o de encerramento, pelo sino e por e-mail, uma vez cada. Até o agendador
 * rodar, a conta vencida já não envia nada (Account::freeEnded em Account::limit). Conta da operação e com cortesia ou
 * assinatura paga em vigor ficam de fora.
 */
class FreePlanService
{
    /** O aviso de fim sai quando faltam estes dias (contando o último). */
    public const REMIND_DAYS = 3;

    /** @return array{reminded: int, ended: int} */
    public function sweep(bool $endOnly = false): array
    {
        $today = Dates::today();
        $reminded = $endOnly ? 0 : $this->remind($today);

        // Toda conta ativa no gratuito depois dos dias grátis é suspensa, também a que volta a ele depois (o Starter não
        // reativa); o aviso de encerramento sai uma vez.
        $ended = 0;
        Account::where('status', 'active')->whereDate('free_until', '<', $today)
            ->whereHas('plan', fn ($q) => $q->where('price', '<=', 0))->pluck('id')
            ->each(function (int $id) use (&$ended) {
                $ended += $this->end($id) ? 1 : 0;
            });

        return ['reminded' => $reminded, 'ended' => $ended];
    }

    /** Suspende a conta até contratar, conferindo de novo com ela travada: um plano pode ter sido pago enquanto a rotina roda. */
    protected function end(int $accountId): bool
    {
        if (! app(BillingService::class)->confirmOrder($accountId)) {
            return false;
        }
        [$account, $first] = DB::transaction(function () use ($accountId) {
            Account::lockForBilling($accountId);
            $account = Account::with('plan')->find($accountId);
            if ($account?->status !== 'active' || ! $account->freeEnded()) {
                return [null, false];
            }
            $first = ! $account->free_ended_at;
            if ($first) {
                $account->forceFill(['free_ended_at' => now()])->saveQuietly();
            }
            $account->suspendAwaitingPlan('free');

            return [$account, $first];
        });
        if (! $account) {
            return false;
        }
        ActivityLog::record('free_ended', $account, ['plan' => $account->plan?->name, 'until' => $account->free_until?->toDateString()], 'Período grátis do plano '.$account->plan?->name.' terminou sem um plano pago: conta suspensa até contratar', true);
        if ($first) {
            SendPlanEndNotice::morning('freeEnded', $account);
            // Funil: o período grátis acabou sem plano pago.
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($account, 'cancelamento', 'gratis'));
        }

        return true;
    }

    protected function remind(string $today): int
    {
        $reminded = 0;
        Account::where('status', 'active')->whereNull('free_reminded_at')
            ->whereDate('free_until', '>=', $today)
            ->whereDate('free_until', '<=', Carbon::parse($today)->addDays(self::REMIND_DAYS - 1)->toDateString())
            ->with('plan')->get()
            ->each(function (Account $account) use (&$reminded) {
                // Em teste grátis (outro plano) ou pagando: o aviso dos dias grátis não se aplica.
                if (! $account->onFreePlan() || $account->freeExempt()) {
                    return;
                }
                $account->forceFill(['free_reminded_at' => now()])->saveQuietly();
                app(AccountAlerts::class)->freeEnding($account);
                $reminded++;
            });

        return $reminded;
    }
}
