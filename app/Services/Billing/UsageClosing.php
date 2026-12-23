<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\DeletedEnvelopeSend;
use App\Models\Envelope;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fechamento do Pague pelo uso e do excedente (billing:usage-close, todo dia às 0h05 de Brasília): uma fatura por conta, mês e tipo, com a
 * cópia da quantidade, das faixas e dos preços. Repetir não muda nada, e o dia 1º perdido (servidor parado) é fechado no dia seguinte.
 *
 * O envelope registrado depois de o mês dele fechar (o envio que terminou na virada) entra na fatura seguinte: nada fica de fora, e a
 * fatura fechada não muda. Abaixo do mínimo, o valor vai para a próxima fatura da conta, de qualquer tipo; sem envios, não há fatura.
 */
class UsageClosing
{
    public function __construct(protected UsageBilling $billing) {}

    /** @return array{closed: int, failed: int} */
    public function run(): array
    {
        $done = ['closed' => 0, 'failed' => 0];
        $current = UsageBilling::monthOf(now());
        $last = Carbon::parse($current)->subMonth()->toDateString();
        UsageRecord::whereNull('usage_invoice_id')->whereDate('month', '<', $current)->distinct()->orderBy('account_id')->pluck('account_id')
            ->each(function (int $id) use ($last, &$done) {
                // Uma conta que falha não segura as outras, e é tentada de novo no dia seguinte.
                try {
                    $done['closed'] += count($this->account($id, $last));
                    $this->audit($id, $last);
                } catch (\Throwable $e) {
                    report($e);
                    $done['failed']++;
                }
            });
        if ($done['failed']) {
            app(PlatformAlerts::class)->usage('close', Dates::today(), ['total' => $done['failed']]);
        }

        return $done;
    }

    /**
     * Fecha o que a conta tem em aberto até o mês informado, inclusive. Antes da virada, só quando a conta está saindo (Erasure).
     *
     * @return list<UsageInvoice>
     */
    public function account(int $accountId, string $through): array
    {
        return DB::transaction(function () use ($accountId, $through) {
            Account::lockForBilling($accountId);
            $account = Account::with('plan')->find($accountId);
            if (! $account) {
                return [];
            }
            $months = $this->open($accountId, $through)->distinct()->pluck('month')->map(fn ($m) => Carbon::parse($m)->toDateString())->push($through)->unique()->sort();
            $invoices = [];
            foreach ($months as $month) {
                foreach ([UsageRecord::USAGE, UsageRecord::OVERAGE] as $kind) {
                    $invoices[] = $this->close($account, $month, $kind);
                }
            }

            return array_values(array_filter($invoices));
        });
    }

    protected function open(int $accountId, string $through)
    {
        return UsageRecord::where('account_id', $accountId)->whereNull('usage_invoice_id')->whereDate('month', '<=', $through);
    }

    protected function close(Account $account, string $month, string $kind): ?UsageInvoice
    {
        $ids = $this->open($account->id, $month)->where('kind', $kind)->pluck('id');
        if ($ids->isEmpty() || UsageInvoice::where('account_id', $account->id)->where('kind', $kind)->whereDate('month', $month)->exists()) {
            return null;
        }
        $price = UsagePrice::forMonth($month);
        $sum = $kind === UsageRecord::USAGE ? $price->usage($ids->count(), $this->billing->freeIn($account, $month, $price)) : $price->overage($ids->count());
        // O que ficou abaixo do mínimo nas faturas anteriores e ainda não foi para nenhuma outra.
        $waiting = UsageInvoice::where('account_id', $account->id)->where('status', 'carried')->whereNull('carried_to_id')->get();
        $carried = $waiting->sum(fn (UsageInvoice $i) => UsagePrice::cents($i->total));
        $total = UsagePrice::cents($sum['amount']) + $carried;
        $status = match (true) {
            $total === 0 => 'free',
            $total < UsagePrice::cents($price->minimum) => 'carried',
            default => 'open',
        };
        $invoice = UsageInvoice::create([
            'account_id' => $account->id, 'kind' => $kind, 'month' => $month, 'carried' => $carried / 100, 'total' => $total / 100, 'status' => $status,
            'closed_at' => now(), 'next_attempt_at' => $status === 'open' ? UsageCharging::morning() : null,
        ] + $sum);
        $waiting->each(fn (UsageInvoice $i) => $i->update(['carried_to_id' => $invoice->id]));
        $taken = UsageRecord::whereKey($ids)->whereNull('usage_invoice_id')->update(['usage_invoice_id' => $invoice->id]);
        // A conta tem de fechar: cada envelope na fatura uma vez, grátis ou numa faixa. Senão, nada é gravado.
        if ($taken !== $ids->count() || $taken !== $sum['free'] + array_sum(array_column($sum['lines'], 'quantity'))) {
            throw new \LogicException("Fechamento do uso não confere (conta {$account->id}, {$month}, {$kind}).");
        }

        return $invoice;
    }

    /**
     * Confere com os envelopes: quem esteve no Pague pelo uso o mês inteiro tem um registro por envelope enviado. Diferença não muda a
     * fatura; a equipe é avisada.
     */
    protected function audit(int $accountId, string $month): void
    {
        $account = Account::with('plan')->find($accountId);
        $since = $account?->setting(UsageBilling::MARK)['since'] ?? null;
        $start = Carbon::parse($month, Dates::tz())->startOfDay()->utc();
        if (! $since || ! UsageBilling::onUsage($account) || Carbon::parse($since)->gt($start)) {
            return;
        }
        $end = Carbon::parse($month, Dates::tz())->addMonth()->startOfDay()->utc();
        $within = fn ($q) => $q->where('account_id', $accountId)->where('sent_at', '>=', $start)->where('sent_at', '<', $end)->count();
        $sent = $within(Envelope::withoutGlobalScopes()->where('is_template', false)) + $within(DeletedEnvelopeSend::query());
        $recorded = UsageRecord::where('account_id', $accountId)->whereDate('month', $month)->count();
        if ($sent !== $recorded) {
            app(PlatformAlerts::class)->usage('mismatch', "{$accountId}:{$month}", ['account' => $account->name, 'month' => substr($month, 0, 7), 'sent' => $sent, 'recorded' => $recorded]);
        }
    }
}
