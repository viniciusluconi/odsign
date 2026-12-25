<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\Plan;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Services\Links\ShortUrls;
use App\Support\Dates;
use App\Support\TaxId;
use Illuminate\Support\Carbon;

/**
 * O que o cliente vê do Pague pelo uso e do excedente: Plano e cobrança, o contador do menu lateral e a faixa do Início. Só leitura, e
 * nada muda nas telas de quem não tem nenhum dos dois (cada método devolve null).
 */
class UsageScreens
{
    /** Dias antes do fechamento em que a faixa do Início avisa, e por quantos dias a fatura pronta fica nela. */
    public const CLOSING_DAYS = 3;

    public const READY_DAYS = 3;

    protected const INVOICES = 24;

    public function __construct(protected UsageBilling $billing, protected UsagePlan $plan, protected ShortUrls $links) {}

    /**
     * Configurações › Plano e cobrança. $open: a pessoa escolheu o Pague pelo uso no site, e a janela de ativar já abre.
     *
     * @return array<string, mixed>|null
     */
    public function page(Account $account, bool $open = false): ?array
    {
        if (! UsageBilling::installed()) {
            return null;
        }
        $on = $this->active($account);
        $offered = $this->billing->offered(UsageBilling::USAGE, $account) && UsagePlan::plan();
        $overage = $this->billing->offered(UsageBilling::OVERAGE, $account);
        $invoices = UsageInvoice::with('payment')->where('account_id', $account->id)->latest('month')->latest('id')->limit(self::INVOICES)->get();
        if (! $on && ! $offered && ! $overage && $invoices->isEmpty()) {
            return null;
        }
        $month = UsageBilling::monthOf(now());
        $price = UsagePrice::forMonth($month);
        $blocker = $offered && ! $on ? $this->plan->blocker($account) : null;
        $scheduled = is_array($account->setting(UsageBilling::NEXT)) ? $account->subscription : null;
        $overageOn = $this->billing->overageOn($account);
        $card = SavedCards::of($account);
        $current = $this->billing->estimate($account);
        $links = $this->links->offered($account);
        $fallback = $on ? TrialService::freePlanFor($account, Dates::today(), (int) $account->plan_id) : null;

        return [
            'on' => $on,
            'offered' => (bool) $offered,
            'blocker' => $blocker,
            'open' => $open && $offered && ! $on && ! $blocker,
            // De um plano com mensalidade, o uso começa no dia seguinte ao último já pago: marcado (starts_on) ou se ativar agora (would_start).
            'starts_on' => $scheduled?->ends_at?->addDay()->toDateString(),
            'would_start' => ! $on && ! $scheduled ? $this->wouldStart($account) : null,
            'price' => ['id' => $price->id, 'free_envelopes' => $price->free_envelopes, 'tiers' => $price->tiers, 'overage' => (float) $price->overage_price, 'minimum' => (float) $price->minimum] + self::linkPrices($links ? $price : null),
            // O último mês com envelopes grátis; null: já acabaram.
            'free_until' => ($last = $this->lastFreeMonth($account, $price)) >= $month ? $last : null,
            'next_price' => $this->nextPrice($month, $links),
            'cap' => $on ? $account->limit('max_envelopes_month') : UsageBilling::cap($account),
            'closes_on' => Carbon::parse($month)->addMonth()->toDateString(),
            'current' => $on || $current['extras'] || $this->billing->charged($account) ? $current : null,
            'balance' => $this->billing->balance($account),
            'overage' => $overage || $overageOn ? [
                'on' => $overageOn,
                'blocker' => $overageOn ? null : $this->plan->overageBlocker($account),
                'cap' => UsageBilling::cap($account),
                'current' => $this->billing->estimate($account, UsageRecord::OVERAGE),
            ] : null,
            'card' => $card ? ['label' => $card->label(), 'needed' => app(SavedCards::class)->needed($account)] : null,
            'needs_document' => ! TaxId::valid($account->document),
            // Para onde a conta vai ao cancelar; null: os envios param até contratar.
            'fallback' => $fallback?->name,
            // O que muda nos finais personalizados dos links curtos ao cancelar; null: nada.
            'links_after' => $on ? $this->links->customsAfter($account, $fallback) : null,
            'cheaper' => $this->cheaper($account),
            'invoices' => $invoices->map(fn (UsageInvoice $i) => $this->invoice($i))->all(),
        ];
    }

    /** O contador do pé do menu lateral (administrador). @return array{kind: string, envelopes: int, amount: float}|null */
    public function menu(Account $account): ?array
    {
        $kind = match (true) {
            $this->active($account) => UsageRecord::USAGE, $this->billing->overageOn($account) => UsageRecord::OVERAGE, default => null,
        };
        if (! $kind) {
            return null;
        }

        return ['kind' => $kind, 'envelopes' => $this->billing->estimate($account, $kind)['envelopes']];
    }

    /**
     * A faixa do Início: cartão recusado, fatura pronta, fatura perto de fechar ou, por último, um plano mensal que sai mais barato.
     * Com os envios parados, a faixa do plano já diz o que fazer.
     *
     * @return array<string, mixed>|null
     */
    public function banner(Account $account): ?array
    {
        if (! UsageBilling::involved($account) || ! UsageBilling::installed() || $account->sendingPaused()) {
            return null;
        }
        $invoices = UsageInvoice::with('payment')->where('account_id', $account->id)->where('total', '>', 0)->whereIn('status', ['open', 'paid'])->latest('id')->limit(6)->get();
        $card = SavedCards::of($account)?->label();
        if ($failed = $invoices->first(fn (UsageInvoice $i) => $i->status === 'open' && in_array($i->result, ['declined', 'no_card'], true))) {
            return ['kind' => 'declined', 'card' => $card] + $this->invoice($failed);
        }
        $recent = Dates::local(now())->startOfDay()->subDays(self::READY_DAYS - 1)->utc();
        if ($ready = $invoices->first(fn (UsageInvoice $i) => $i->status === 'open' || $i->closed_at->gte($recent))) {
            return ['kind' => 'ready', 'card' => $card] + $this->invoice($ready);
        }
        $month = UsageBilling::monthOf(now());
        $closes = Carbon::parse($month)->addMonth();
        $days = (int) Carbon::parse(Dates::today())->diffInDays($closes);
        $usage = $days <= self::CLOSING_DAYS ? $this->menu($account) : null;
        $estimate = $usage ? $this->billing->estimate($account, $usage['kind']) : null;
        if ($usage && ($usage['envelopes'] > 0 || $estimate['extras'])) {
            return ['kind' => 'closing', 'days' => $days, 'month' => $month, 'closes_on' => $closes->toDateString(), 'card' => $card, 'minimum' => (float) UsagePrice::forMonth($month)->minimum,
                'carried' => $this->billing->balance($account)['carried']] + ['usage' => $usage + ['amount' => $estimate['amount'], 'extras' => $estimate['extras']]];
        }

        return ($cheaper = $this->cheaper($account)) ? ['kind' => 'cheaper'] + $cheaper : null;
    }

    /**
     * O plano mensal à venda que sairia mais barato neste mês, com os envelopes já enviados (os links curtos ficam fora da conta: o plano tem
     * limite de links). Só nas telas: comparar preços é promocional, e aviso assim não sai por mensagem nem pelo sino, que vai ao iPhone.
     *
     * @return array{plan_id: int, plan: string, price: float, cost: float, envelopes: int}|null
     */
    public function cheaper(Account $account): ?array
    {
        $usage = $this->active($account);
        if (! $usage && ! $this->billing->overageOn($account)) {
            return null;
        }
        $estimate = $this->billing->estimate($account, $usage ? UsageRecord::USAGE : UsageRecord::OVERAGE);
        $envelopes = round($estimate['amount'] - array_sum(array_column($estimate['extras'], 'amount')), 2);
        [$sent, $cost] = [$estimate['envelopes'], $envelopes];
        if (! $usage && ($sub = $account->subscription)) {
            $sent += $this->billing->standing($account)['sent'];
            $cost += $sub->plan?->cycle === 'yearly' ? $sub->effectiveValue() / 12 : $sub->effectiveValue();
        }
        if ($envelopes <= 0) {
            return null;
        }
        $plan = Plan::where('active', true)->where('is_public', true)->where('cycle', 'monthly')->get()
            ->filter(fn (Plan $p) => $p->id !== $account->plan_id && $p->selfServiceAvailable() && ($p->max_envelopes_month === null || $p->max_envelopes_month >= $sent) && $p->effectivePrice() < $cost)
            ->sortBy(fn (Plan $p) => $p->effectivePrice())->first();

        return $plan ? ['plan_id' => $plan->id, 'plan' => $plan->name, 'price' => $plan->effectivePrice(), 'cost' => round($cost, 2), 'envelopes' => $sent] : null;
    }

    /** @return array<string, mixed> */
    protected function invoice(UsageInvoice $i): array
    {
        $payment = $i->payment;
        $tried = $i->status === 'open' && $i->attempts > 0;

        return [
            'id' => $i->id,
            'kind' => $i->kind,
            'month' => $i->month->toDateString(),
            'envelopes' => $i->envelopes,
            'free' => $i->free,
            'lines' => $i->lines,
            'extras' => $i->extras ?? [],
            'amount' => (float) $i->amount,
            'carried' => (float) $i->carried,
            'total' => (float) $i->total,
            'status' => $i->status === 'open' && $payment?->status === 'overdue' ? 'overdue' : $i->status,
            'status_label' => $i->status === 'open' && $payment?->status === 'overdue' ? 'Vencida' : (UsageInvoice::STATUS_LABELS[$i->status] ?? $i->status),
            'due_date' => $payment?->due_date?->toDateString() ?? Dates::local($i->closed_at)->toDateString(),
            'paid_at' => $payment?->paid_at?->toIso8601String(),
            'result' => $i->status === 'open' ? $i->result : null,
            // Quando o cartão é cobrado (ou tentado de novo).
            'next_attempt_at' => $i->status === 'open' && in_array($i->result, [null, 'declined', 'no_card'], true) ? $i->next_attempt_at?->toIso8601String() : null,
            // Recusado o cartão, dá para tentar agora ou pagar com Pix; antes disso, a cobrança ainda vai sair sozinha.
            'payable' => $tried && in_array($i->result, ['declined', 'no_card'], true),
        ];
    }

    protected function active(Account $account): bool
    {
        return UsageBilling::onUsage($account) && ! $account->awaitingPlan();
    }

    /** O dia em que o uso começaria, se a conta tem um plano com mensalidade já pago; null: na hora. */
    protected function wouldStart(Account $account): ?string
    {
        $sub = $account->subscription;
        if (! $sub || ! in_array($sub->status, ['active', 'overdue'], true) || $sub->effectiveValue() <= 0) {
            return null;
        }

        return Carbon::parse($sub->canceled_at ? $sub->ends_at : PlanCancellation::endsAt($sub))->addDay()->toDateString();
    }

    protected function lastFreeMonth(Account $account, UsagePrice $price): string
    {
        // O mês em que o ano termina ainda é grátis por inteiro (UsageBilling::freeIn); terminando num dia 1º, o anterior.
        return Dates::local($account->created_at)->addMonthsNoOverflow($price->free_months)->subDay()->format('Y-m-01');
    }

    /** Os preços dos links curtos numa tabela; null para quem não tem os links. @return array{link: float|null, custom_link: float|null} */
    protected static function linkPrices(?UsagePrice $price): array
    {
        return ['link' => $price ? (float) $price->link_price : null, 'custom_link' => $price ? (float) $price->custom_link_price : null];
    }

    /** Preços novos já marcados, com o dia em que começam. @return array<string, mixed>|null */
    protected function nextPrice(string $month, bool $links): ?array
    {
        $next = UsagePrice::whereDate('starts_on', '>', $month)->orderBy('starts_on')->first();

        return $next ? ['starts_on' => $next->starts_on->toDateString(), 'free_envelopes' => $next->free_envelopes, 'tiers' => $next->tiers, 'overage' => (float) $next->overage_price] + self::linkPrices($links ? $next : null) : null;
    }
}
