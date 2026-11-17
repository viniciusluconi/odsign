<?php

namespace App\Services\Superadmin;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\BillingService;
use App\Services\Billing\FreePlanService;
use App\Services\Billing\TrialService;
use App\Support\Dates;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Situação comercial das contas, a mesma nos filtros de Clientes, no painel Hoje e no cabeçalho da conta: em teste, teste
 * ou dias grátis acabando, aguardando plano, inadimplente, cortesia, plano cancelado e perto do limite de envelopes do
 * mês. Cada filtro aqui é a lista para onde o painel leva, com a mesma contagem.
 */
class AccountSignals
{
    /** Filtros comerciais de Clientes (além de Todas, Ativas, Suspensas e Lixeira). */
    public const VIEWS = [
        'trial' => 'Em teste',
        'ending' => 'Teste ou dias grátis acabando',
        'awaiting_plan' => 'Aguardando plano',
        'overdue' => 'Inadimplentes',
        'courtesy' => 'Cortesia',
        'canceled' => 'Plano cancelado',
        'near_limit' => 'Perto do limite',
    ];

    /** Uso de envelopes do mês, sobre o limite, a partir do qual a conta está perto do limite (o aviso de 80% do plano). */
    public const NEAR_LIMIT = 0.8;

    /** @var list<int>|null */
    protected ?array $nearLimit = null;

    /** Último dia (aaaa-mm-dd) que ainda conta como "acabando": hoje e os próximos dias do aviso (3 dias, contando hoje). */
    public static function endingUntil(int $days): string
    {
        return Carbon::parse(Dates::today())->addDays($days - 1)->toDateString();
    }

    /** Aplica o filtro comercial à consulta de contas. */
    public function apply(Builder $q, string $view): Builder
    {
        $today = Dates::today();

        return match ($view) {
            'trial' => $q->whereIn('id', Subscription::where('status', 'trial')->select('account_id')),
            'ending' => $q->where(fn ($w) => $w
                ->whereIn('id', Subscription::where('status', 'trial')->whereDate('trial_ends_at', '>=', $today)->whereDate('trial_ends_at', '<=', self::endingUntil(TrialService::REMIND_DAYS))->select('account_id'))
                ->orWhere(fn ($f) => $f->where('status', 'active')->whereDate('free_until', '>=', $today)->whereDate('free_until', '<=', self::endingUntil(FreePlanService::REMIND_DAYS))
                    ->whereIn('plan_id', self::freePlanIds())
                    ->whereDoesntHave('users', fn ($u) => $u->where('is_superadmin', true)))),
            'awaiting_plan' => $q->where('status', 'suspended')->whereNotNull('settings->'.Account::AWAITING_PLAN),
            // A suspensão automática só acontece (e só continua) com cobrança vencida: ela já entra aqui.
            'overdue' => $q->where(fn ($w) => $w
                ->whereIn('id', Subscription::where('status', 'overdue')->select('account_id'))
                ->orWhereIn('id', self::countingOverdue()->select('account_id'))),
            'courtesy' => $q->whereIn('id', Subscription::where(fn ($c) => $c->where('status', 'courtesy')->orWhere(fn ($x) => $x->where('courtesy', true)->whereNotIn('status', ['pending', 'canceled'])))->select('account_id')),
            'canceled' => $q->whereIn('id', Subscription::whereNotNull('canceled_at')->whereIn('status', ['active', 'overdue'])->select('account_id')),
            'near_limit' => $q->whereIn('id', $this->nearLimitIds() ?: [0]),
            default => $q,
        };
    }

    /** @return array<string, int> contagem de cada filtro comercial (contas não excluídas) */
    public function counts(): array
    {
        return collect(self::VIEWS)->map(fn ($label, $view) => $this->apply(Account::query(), $view)->count())->all();
    }

    /** Planos gratuitos de entrada (preço zero, menos o Interno da operação). @return list<int> */
    public static function freePlanIds(): array
    {
        return Plan::withTrashed()->where('price', '<=', 0)->where('name', '<>', PlanCatalogSeeder::PROTECTED)->pluck('id')->all();
    }

    /** Cobranças vencidas que contam como inadimplência (a de pedido não pago fica fora, como na suspensão automática). */
    protected static function countingOverdue(): Builder
    {
        return Payment::where('status', 'overdue')->where(fn ($q) => $q->whereNull('subscription_id')->orWhereHas('subscription', fn ($s) => $s->where('status', '<>', 'pending')));
    }

    /**
     * Contas que já usaram NEAR_LIMIT do limite de envelopes do mês (limite efetivo: o próprio da conta ou o do plano; as
     * pausadas, com limite 0, ficam fora). Calculado em PHP: o limite próprio fica no JSON custom_limits.
     *
     * @return list<int>
     */
    public function nearLimitIds(): array
    {
        if ($this->nearLimit !== null) {
            return $this->nearLimit;
        }
        $used = self::envelopesThisMonth();
        if (! $used) {
            return $this->nearLimit = [];
        }

        return $this->nearLimit = Account::with(['plan', 'subscription'])->whereIn('id', array_keys($used))->get()
            ->filter(function (Account $a) use ($used) {
                $limit = $a->limit('max_envelopes_month');

                return $limit !== null && $limit > 0 && $used[$a->id] >= self::NEAR_LIMIT * $limit;
            })
            ->pluck('id')->values()->all();
    }

    /** @return array<int, int> envelopes enviados no mês por conta */
    public static function envelopesThisMonth(): array
    {
        return Envelope::withoutGlobalScopes()->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', now()->startOfMonth())
            ->selectRaw('account_id, count(*) as c')->groupBy('account_id')->pluck('c', 'account_id')->map(fn ($c) => (int) $c)->all();
    }

    /**
     * Situação da conta como a lista e o cabeçalho mostram: rótulo, tom e o motivo (da suspensão ou, ativa, o que pede
     * atenção comercial). Espera a conta com plan e subscription carregados.
     *
     * @return array{label: string, tone: string, reason: string|null}
     */
    public static function situation(Account $a): array
    {
        if ($a->trashed()) {
            return ['label' => 'Excluída', 'tone' => 'neutral', 'reason' => null];
        }
        if ($a->status === 'suspended') {
            return ['label' => 'Suspensa', 'tone' => 'danger', 'reason' => self::suspensionReason($a)];
        }
        $sub = $a->relationLoaded('subscription') ? $a->subscription : null;
        $reason = match (true) {
            $sub?->status === 'trial' => 'em teste até '.Dates::date($sub->trial_ends_at?->toDateString()),
            $sub?->status === 'overdue' => 'inadimplente',
            (bool) $sub?->canceledButActive() => 'plano cancelado, até '.Dates::date($sub->ends_at?->toDateString()),
            $sub && ($sub->status === 'courtesy' || $sub->courtesy) => 'cortesia',
            $a->mustSubscribe() => 'envios pausados até assinar',
            $a->free_until !== null && $a->onFreePlan() && ! $a->freeEnded() => 'dias grátis até '.Dates::date($a->free_until->toDateString()),
            default => null,
        };

        return ['label' => 'Ativa', 'tone' => 'success', 'reason' => $reason];
    }

    /** Por que a conta está suspensa: aguardando plano (e por quê), inadimplência ou à mão pela equipe. */
    public static function suspensionReason(Account $a): string
    {
        $awaiting = $a->setting(Account::AWAITING_PLAN);
        if (is_array($awaiting)) {
            return match ($awaiting['reason'] ?? null) {
                'free' => 'aguardando plano: fim dos dias grátis',
                'trial' => 'aguardando plano: fim do teste grátis',
                'canceled' => 'aguardando plano: fim do plano cancelado',
                default => 'aguardando plano',
            };
        }
        if ($a->suspended_at && $a->setting(BillingService::SUSPENSION_MARK) === $a->suspended_at->toIso8601String()) {
            return 'inadimplência (automática)';
        }

        return 'pela equipe';
    }
}
