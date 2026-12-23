<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\Plan;
use App\Models\Subscription;
use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;

/**
 * Limite de um plano mudado no Superadmin (decisão de 23/12/2026): o maior vale na hora para todos; o menor, para quem já paga, só na
 * renovação. Até lá, a assinatura guarda o limite de antes (subscriptions.kept_limits: {limits: {chave: valor}, until: aaaa-mm-dd}),
 * que Account::limit usa. No gratuito, no teste e na cortesia, vale na hora.
 */
class PlanLimits
{
    /** Assinaturas pagas em dia no plano, com dias já pagos. */
    protected static function paying(Plan $plan): Builder
    {
        return Subscription::query()->with('account')->where('plan_id', $plan->id)->whereIn('status', ['active', 'overdue'])->where('courtesy', false)
            ->whereHas('account', fn (Builder $a) => $a->where('plan_id', $plan->id));
    }

    /** Até quando vai o que a conta já pagou: o dia da renovação ou, no plano cancelado, o seguinte ao último. */
    protected static function until(Subscription $sub): ?string
    {
        $until = $sub->canceled_at ? $sub->ends_at?->copy()->addDay()->toDateString() : $sub->paidUntil();

        return $sub->effectiveValue() > 0 && $until > Dates::today() ? $until : null;
    }

    /**
     * Quantas contas cada limite do plano alcança (fora as que têm limite próprio), e quantas delas já pagam, para a tela dizer antes de
     * salvar.
     *
     * @return array<string, array{accounts: int, paying: int}>
     */
    public static function reach(Plan $plan): array
    {
        $accounts = Account::where('plan_id', $plan->id)->get(['id', 'custom_limits']);
        $paying = $accounts->isEmpty() ? [] : self::paying($plan)->get()->filter(fn (Subscription $s) => self::until($s))->pluck('account_id')->flip()->all();

        return collect(Plan::LIMITS)->map(function ($label, string $key) use ($accounts, $paying) {
            $own = $accounts->reject(fn (Account $a) => ($a->custom_limits[$key] ?? '') !== '' && $a->custom_limits[$key] !== null);

            return ['accounts' => $own->count(), 'paying' => $own->filter(fn (Account $a) => isset($paying[$a->id]))->count()];
        })->all();
    }

    /**
     * Depois de salvar o plano: guarda o limite de antes para quem já paga, no que ficou menor. Duas mudanças antes da mesma renovação
     * mantêm o maior.
     *
     * @param  array<string, int|null>  $before  os limites do plano antes de salvar (null = ilimitado)
     * @return int assinaturas que seguem com o limite de antes até renovar
     */
    public static function lowered(Plan $plan, array $before): int
    {
        $lower = collect($before)->filter(fn (?int $was, string $key) => $plan->{$key} !== null && ($was === null || $plan->{$key} < $was));
        if ($lower->isEmpty()) {
            return 0;
        }

        return self::paying($plan)->get()->filter(function (Subscription $sub) use ($lower) {
            if (! $until = self::until($sub)) {
                return false;
            }
            $kept = $sub->keptLimits();
            foreach ($lower as $key => $was) {
                $kept[$key] = array_key_exists($key, $kept) ? self::larger($kept[$key], $was) : $was;
            }

            return $sub->update(['kept_limits' => ['limits' => $kept, 'until' => $until]]);
        })->count();
    }

    /** O maior dos dois limites (null = ilimitado). */
    public static function larger(?int $a, ?int $b): ?int
    {
        return $a === null || $b === null ? null : max($a, $b);
    }
}
