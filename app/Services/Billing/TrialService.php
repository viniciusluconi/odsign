<?php

namespace App\Services\Billing;

use App\Jobs\SendPlanEndNotice;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\AccountAlerts;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Teste grátis dos planos (Superadmin › Planos, "Teste grátis (dias)"; 0 = o plano não oferece teste): sem cartão e sem
 * cobrança, um por conta, para quem ainda não assina um plano pago.
 *
 * Começa em Configurações › Plano e cobrança ("Testar grátis por X dias") ou sozinho no fim do cadastro público (o plano
 * escolhido no site ou, sem ele, o plano do cadastro). A conta passa na hora para o plano, com os limites e as
 * funcionalidades dele, numa assinatura "trial" até o último dia (trial_ends_at, contando o dia em que começou). Assinar
 * (contratação online paga) encerra o teste; sem assinatura, o agendador (billing:trials) avisa os administradores
 * REMIND_DAYS dias antes e, no dia seguinte ao último, devolve a conta ao plano gratuito de entrada (o Starter) se os dias
 * grátis dela ainda estiverem valendo (ele vale só no cadastro, sem renovação). Senão, só o envio para até contratar um
 * plano pago (Account::suspendAwaitingPlan; nada é enviado mesmo antes, Account::trialEnded). Com os dias grátis
 * encerrados não há teste: é contratar um plano pago.
 */
class TrialService
{
    /** O aviso de fim sai quando faltam estes dias (contando o último). */
    public const REMIND_DAYS = 3;

    /**
     * O que impede a conta de testar o plano agora (null = pode). Conta nova (fim do cadastro) já nasce no plano do
     * cadastro, que pode ser o próprio plano do teste ou um pago sem assinatura: essas duas regras não valem para ela.
     */
    public function blocker(Account $account, Plan $plan, bool $newAccount = false): ?string
    {
        if (! $plan->hasTrial() || ! $plan->selfServiceAvailable()) {
            return 'Este plano não oferece teste grátis.';
        }

        return $this->accountBlocker($account, $newAccount)
            ?? (! $newAccount && (int) $account->plan_id === (int) $plan->id ? 'Sua conta já está neste plano.' : null);
    }

    /** A parte da conta (vale para qualquer plano): ativa, sem teste anterior e sem plano pago ou cortesia em vigor. */
    public function accountBlocker(Account $account, bool $newAccount = false): ?string
    {
        if ($account->awaitingPlan()) {
            return 'Para voltar a enviar, contrate um dos planos pagos.';
        }
        if ($account->status !== 'active') {
            return 'A conta não está ativa.';
        }
        if ($account->freeEnded()) {
            return 'Seus dias grátis terminaram: para continuar, contrate um dos planos pagos.';
        }
        if ($account->hadTrial()) {
            return 'Sua conta já usou o teste grátis. Para continuar com um plano pago, é só contratar.';
        }
        $current = $account->subscription()->first();
        $paidPlan = ! $newAccount && $account->plan?->chargeable() && ($account->plan->usage_based || $account->plan->effectivePrice() > 0);
        if ($paidPlan || ($current && ($current->courtesy || $current->status === 'courtesy' || $current->effectiveValue() > 0))) {
            return 'O teste grátis é para quem ainda não assina um plano pago.';
        }

        return null;
    }

    /** Último dia do teste que começasse hoje (o primeiro dia conta). */
    public static function endsAt(Plan $plan): string
    {
        return Carbon::parse(Dates::today())->addDays(max(1, (int) $plan->trial_days) - 1)->toDateString();
    }

    /** Começa o teste: assinatura "trial" sem cobrança e a conta no plano na hora. */
    public function start(Account $account, Plan $plan, bool $newAccount = false): Subscription
    {
        // Dois cliques (ou duas abas) não abrem dois testes.
        return Cache::lock('trial-start:'.$account->id, 10)->block(5, function () use ($account, $plan, $newAccount) {
            $account->refresh();
            if ($reason = $this->blocker($account, $plan, $newAccount)) {
                throw new RuntimeException($reason);
            }
            $ends = self::endsAt($plan);
            $previous = $account->plan;
            $sub = DB::transaction(function () use ($account, $plan, $ends, $previous) {
                $sub = Subscription::create([
                    'account_id' => $account->id,
                    'plan_id' => $plan->id,
                    // Volta para o plano de antes só quando ele é gratuito (o teste é para quem não assina um pago).
                    'previous_plan_id' => $previous && (int) $previous->id !== (int) $plan->id && $previous->effectivePrice() <= 0 ? $previous->id : null,
                    'status' => 'trial',
                    'value' => 0,
                    'discount' => 0,
                    'courtesy' => false,
                    'billing_type' => 'UNDEFINED',
                    'trial_ends_at' => $ends,
                ]);
                $settings = $account->settings ?? [];
                unset($settings[Account::TRIAL_ENDED]);
                $account->update(['plan_id' => $plan->id, 'settings' => $settings]);

                return $sub;
            });
            ActivityLog::record('trial_started', $account, ['plan' => $plan->name, 'days' => (int) $plan->trial_days, 'until' => $ends], 'Teste grátis do plano '.$plan->name.' até '.Dates::date($ends));
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($account, 'teste_iniciado', 'teste'));

            return $sub;
        });
    }

    /**
     * Plano para onde a conta volta no fim do teste: o de antes (gratuito e ainda existente) ou o plano gratuito à venda
     * (o padrão do cadastro), só se os dias grátis da conta ainda valerem no dia seguinte ao último do teste (o gratuito não
     * renova). Null = a conta precisa assinar.
     */
    public function fallbackPlan(Subscription $sub): ?Plan
    {
        $on = max(Dates::today(), $sub->trial_ends_at ? $sub->trial_ends_at->copy()->addDay()->toDateString() : Dates::today());

        return self::freePlanFor(Account::query()->find($sub->account_id), $on, (int) $sub->plan_id, $sub->previous_plan_id);
    }

    /**
     * Plano gratuito para onde a conta pode ir no dia $on, saindo do plano $leaving (fim do teste grátis ou do plano
     * cancelado): só com os dias grátis da conta ainda valendo nesse dia. O de antes, se informado e gratuito, ou o plano
     * gratuito à venda (o padrão do cadastro). Null = a conta precisa assinar.
     */
    public static function freePlanFor(?Account $account, string $on, int $leaving, ?int $previousPlanId = null): ?Plan
    {
        if (! $account?->free_until || $account->free_until->toDateString() < $on) {
            return null;
        }
        $previous = $previousPlanId ? Plan::find($previousPlanId) : null;
        if ($previous && (int) $previous->id !== $leaving && $previous->effectivePrice() <= 0) {
            return $previous;
        }
        $free = Plan::where('active', true)->where('price', '<=', 0)->orderByDesc('is_public')->orderBy('sort_order')->orderBy('id')->get()
            ->first(fn (Plan $p) => $p->freeLimited());

        return $free && (int) $free->id !== $leaving ? $free : null;
    }

    /**
     * Agendador (billing:trials): à meia-noite de Brasília, o encerramento dos testes que acabaram ontem ou antes; às 9h,
     * também o aviso de fim para os que acabam em até REMIND_DAYS dias (uma vez por teste, e nunca no dia em que ele começou).
     *
     * @return array{reminded: int, ended: int}
     */
    public function sweep(bool $endOnly = false): array
    {
        $today = Dates::today();
        $reminded = $endOnly ? 0 : $this->remind($today);
        $ended = 0;
        Subscription::where('status', 'trial')->whereDate('trial_ends_at', '<', $today)->pluck('id')
            ->each(function (int $id) use (&$ended) {
                $ended += $this->end($id) ? 1 : 0;
            });

        return ['reminded' => $reminded, 'ended' => $ended];
    }

    protected function remind(string $today): int
    {
        $startOfToday = Carbon::createFromFormat('Y-m-d', $today, Dates::tz())->startOfDay()->utc();
        $reminded = 0;
        Subscription::where('status', 'trial')->whereNull('trial_reminded_at')
            ->whereDate('trial_ends_at', '>=', $today)
            ->whereDate('trial_ends_at', '<=', Carbon::parse($today)->addDays(self::REMIND_DAYS - 1)->toDateString())
            ->where('created_at', '<', $startOfToday)
            ->with(['account', 'plan'])->get()
            ->each(function (Subscription $sub) use (&$reminded) {
                // Marcado antes do aviso: uma vez por teste, mesmo que o e-mail falhe.
                $sub->update(['trial_reminded_at' => now()]);
                if ($sub->account) {
                    app(AccountAlerts::class)->trialEnding($sub->account, $sub, $this->fallbackPlan($sub));
                    $reminded++;
                }
            });

        return $reminded;
    }

    /**
     * Fim do teste sem assinatura: a assinatura "trial" é cancelada e a conta volta ao plano gratuito ou, sem nenhum, fica
     * no plano do teste sem envios novos até assinar. Conta que mudou de plano durante o teste (o Superadmin, por exemplo)
     * só tem o teste cancelado.
     */
    public function end(int $subscriptionId): bool
    {
        $accountId = (int) Subscription::whereKey($subscriptionId)->value('account_id');
        if (! app(BillingService::class)->confirmOrder($accountId)) {
            return false;
        }
        $result = DB::transaction(function () use ($subscriptionId, $accountId) {
            Account::lockForBilling($accountId);
            $sub = Subscription::find($subscriptionId);
            if (! $sub || $sub->status !== 'trial') {
                return null;
            }
            $sub->update(['status' => 'canceled']);
            $account = Account::query()->find($sub->account_id);
            if (! $account || (int) $account->plan_id !== (int) $sub->plan_id) {
                return [$sub, $account, null, false];
            }
            $fallback = $this->fallbackPlan($sub);
            if ($fallback) {
                $account->update(['plan_id' => $fallback->id]);
            } else {
                $account->update(['settings' => array_merge($account->settings ?? [], [Account::TRIAL_ENDED => ['plan_id' => $sub->plan_id, 'at' => now()->toIso8601String()]])]);
                // Sem plano gratuito para voltar: envios parados até contratar (os da conta da operação nunca param).
                if (! $account->operatorAccount()) {
                    $account->suspendAwaitingPlan('trial');
                }
            }

            return [$sub, $account, $fallback, true];
        });
        if (! $result) {
            return false;
        }
        [$sub, $account, $fallback, $applied] = $result;
        if ($account && $applied) {
            $plan = $sub->plan;
            ActivityLog::record('trial_ended', $account, ['plan' => $plan?->name, 'fallback' => $fallback?->name], 'Teste grátis do plano '.$plan?->name.' encerrado: '.($fallback ? 'a conta voltou ao plano '.$fallback->name : 'envios parados até contratar um plano pago'), true);
            SendPlanEndNotice::morning('trialEnded', $account, $sub, $fallback);
            // Funil: o teste acabou sem assinatura.
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($account, 'cancelamento', 'teste:'.$sub->id));
        }

        return true;
    }
}
