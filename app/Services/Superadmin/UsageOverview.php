<?php

namespace App\Services\Superadmin;

use App\Http\Controllers\Superadmin\SearchController;
use App\Models\Account;
use App\Models\SavedCard;
use App\Models\ShortUrlRecord;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Services\Billing\UsageBilling;
use App\Support\Dates;
use App\Support\ListPage;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Superadmin › Cobranças › Pague pelo uso: as contas que pagam por envelope, as faturas e os atrasos; e o resumo na página da conta. */
class UsageOverview
{
    /** Contas, e as faturas em aberto, em atraso e todas. */
    public const VIEWS = ['accounts', 'open', 'late', 'all'];

    /** O que houve com o cartão na última tentativa (UsageInvoice::result). */
    protected const RESULTS = ['sent' => 'Sem resposta do Asaas', 'review' => 'Em análise no Asaas', 'declined' => 'Cartão recusado', 'no_card' => 'Sem cartão'];

    public function __construct(protected UsageBilling $billing) {}

    /** @return array<string, mixed>|null null antes da migration */
    public function page(Request $request): ?array
    {
        if (! UsageBilling::installed()) {
            return null;
        }
        $view = in_array($request->input('usage_view'), self::VIEWS, true) ? (string) $request->input('usage_view') : 'accounts';
        $q = mb_substr(trim((string) $request->input('usage_q')), 0, 100);
        $search = fn (Builder $query, string $column) => $query->when($q !== '', fn ($w) => $w->whereIn($column, SearchController::accountQuery($q)->select('id')));
        $invoices = fn (string $which) => $search($this->invoices($which), 'account_id');
        $list = $view === 'accounts'
            ? ListPage::of($search($this->accounts(), 'accounts.id')->with(['plan', 'subscription.plan'])->orderBy('name')->orderBy('id'), name: 'usage_page')
            : ListPage::of($invoices($view)->with(['account:id,name', 'payment'])->latest('month')->latest('id'), name: 'usage_page');
        $month = UsageRecord::whereDate('month', UsageBilling::monthOf(now()));

        return [
            'view' => $view,
            'q' => $q,
            'accounts' => $view === 'accounts' ? $this->accountRows($list->items()) : [],
            'invoices' => $view === 'accounts' ? [] : array_map(fn (UsageInvoice $i) => $this->invoice($i), $list->items()),
            'meta' => ListPage::meta($list),
            'counts' => ['accounts' => $search($this->accounts(), 'accounts.id')->count()] + collect(['open', 'late', 'all'])->mapWithKeys(fn (string $v) => [$v => $invoices($v)->count()])->all(),
            'stats' => [
                'accounts' => $this->accounts()->count(),
                'envelopes' => (clone $month)->count(),
                'open_value' => (float) $this->invoices('open')->sum('total'),
                'late_value' => (float) $this->invoices('late')->sum('total'),
                'late_count' => $this->invoices('late')->count(),
                'paid_month' => (float) UsageInvoice::where('status', 'paid')->whereHas('payment', fn ($p) => $p->where('paid_at', '>=', Dates::monthStart()))->sum('total'),
            ],
        ];
    }

    /** Resumo na página da conta; null para quem nunca pagou por envelope. @return array<string, mixed>|null */
    public function account(Account $account): ?array
    {
        if (! UsageBilling::involved($account) || ! UsageBilling::installed()) {
            return null;
        }
        $balance = $this->billing->balance($account);

        return $this->accountRows([$account])[0] + [
            'balance' => $balance,
            // Daqui para cima, excluir a conta pede cobrar ou dispensar (Erasure::account).
            'must_settle' => $balance['total'] > 0 && $balance['total'] >= (float) UsagePrice::forMonth(UsageBilling::monthOf(now()))->minimum,
        ];
    }

    /** No Pague pelo uso, com cartão para o excedente ou com envelopes ou links curtos já cobrados por unidade. */
    protected function accounts(): Builder
    {
        return Account::query()->where(fn ($w) => $w->whereHas('plan', fn ($p) => $p->where('usage_based', true))
            ->orWhereIn('id', SavedCard::select('account_id'))->orWhereIn('id', UsageRecord::select('account_id'))->orWhereIn('id', ShortUrlRecord::where('charged', true)->select('account_id')));
    }

    protected function invoices(string $view): Builder
    {
        return UsageInvoice::query()->when($view !== 'all', fn ($w) => $w->where('status', 'open'))
            ->when($view === 'late', fn ($w) => $w->whereHas('payment', fn ($p) => $p->whereDate('due_date', '<', Dates::today())));
    }

    /**
     * @param  array<int, Account>  $accounts
     * @return list<array<string, mixed>>
     */
    protected function accountRows(array $accounts): array
    {
        $ids = array_map(fn (Account $a) => $a->id, $accounts);
        $cards = SavedCard::whereIn('account_id', $ids)->get()->keyBy('account_id');
        $open = UsageInvoice::whereIn('account_id', $ids)->where('status', 'open')->selectRaw('account_id, sum(total) as total')->groupBy('account_id')->pluck('total', 'account_id');

        return array_values(array_map(function (Account $a) use ($cards, $open) {
            $usage = UsageBilling::onUsage($a);
            $overage = $this->billing->overageOn($a);
            $now = [$this->billing->estimate($a), $this->billing->estimate($a, UsageRecord::OVERAGE)];

            return [
                'id' => $a->id,
                'name' => $a->name,
                'plan' => $a->plan?->name,
                'kind' => $usage ? 'usage' : ($overage ? 'overage' : null),
                'envelopes' => $now[0]['envelopes'] + $now[1]['envelopes'],
                'extras' => $now[0]['extras'],
                'amount' => round($now[0]['amount'] + $now[1]['amount'], 2),
                'open' => (float) ($open[$a->id] ?? 0),
                'card' => $cards->get($a->id)?->label(),
                // Teto até a primeira fatura paga; no Pague pelo uso, o limite próprio da conta vale no lugar dele.
                'cap' => $usage ? $a->limit('max_envelopes_month') : ($overage ? UsageBilling::cap($a) : null),
                'paused' => $a->sendingPaused(),
            ];
        }, $accounts));
    }

    /** @return array<string, mixed> */
    protected function invoice(UsageInvoice $i): array
    {
        $due = $i->status === 'open' ? $i->payment?->due_date?->toDateString() : null;

        return [
            'id' => $i->id,
            'account' => $i->account?->name,
            'account_id' => $i->account_id,
            'kind' => $i->kind,
            'month' => $i->month->toDateString(),
            'envelopes' => $i->envelopes,
            'free' => $i->free,
            'lines' => $i->lines,
            'extras' => $i->extras ?? [],
            'carried' => (float) $i->carried,
            'total' => (float) $i->total,
            'status' => $i->status,
            'status_label' => UsageInvoice::STATUS_LABELS[$i->status] ?? $i->status,
            'result_label' => $i->status === 'open' ? (self::RESULTS[$i->result] ?? null) : null,
            'attempts' => $i->attempts,
            'attempted_at' => $i->attempted_at?->toIso8601String(),
            'next_attempt_at' => $i->status === 'open' ? $i->next_attempt_at?->toIso8601String() : null,
            'closed_at' => $i->closed_at->toIso8601String(),
            'paid_at' => $i->status === 'paid' ? $i->payment?->paid_at?->toIso8601String() : null,
            'due_date' => $due,
            'late' => $due !== null && $due < Dates::today(),
            'invoice_url' => $i->status === 'open' ? $i->payment?->invoice_url : null,
        ];
    }
}
