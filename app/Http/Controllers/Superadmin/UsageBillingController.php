<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\UsageInvoice;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageCharging;
use App\Services\Billing\UsageClosing;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/** Superadmin › Cobranças › Pague pelo uso (mesma permissão de Cobranças): cobrar agora e dispensar. A lista é a UsageOverview. */
class UsageBillingController extends Controller
{
    /** Cobra uma fatura em aberto no cartão, fora da hora marcada. */
    public function charge(UsageInvoice $invoice, UsageCharging $charging): RedirectResponse
    {
        return match ($charging->attempt($invoice->id, now: true, quiet: false)) {
            UsageCharging::PAID => back()->with('success', 'Fatura paga no cartão.'),
            UsageCharging::DECLINED => back()->with('error', 'O cartão não foi aceito. A conta foi avisada e também pode pagar com Pix.'),
            UsageCharging::SKIPPED => back()->with('error', 'Esta fatura não está mais em aberto.'),
            default => back()->with('error', 'O Asaas ainda não confirmou o pagamento. O ODSign confere de novo sozinho, sem cobrar duas vezes.'),
        };
    }

    public function waive(UsageInvoice $invoice, UsageCharging $charging): RedirectResponse
    {
        try {
            $charging->waive($invoice);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Fatura dispensada: ela não será cobrada.');
    }

    /** Fecha já o uso da conta, sem esperar o dia 1º, e cobra tudo o que está em aberto: para quem vai sair. */
    public function settle(Account $account, UsageClosing $closing, UsageCharging $charging): RedirectResponse
    {
        abort_unless(UsageBilling::installed(), 404);
        $closing->account($account->id, UsageBilling::monthOf(now()));
        $results = UsageInvoice::where('account_id', $account->id)->where('status', 'open')->orderBy('id')->pluck('id')
            ->map(fn (int $id) => $charging->attempt($id, now: true, quiet: false));

        return match (true) {
            $results->isEmpty() => back()->with('success', 'Não há nada a cobrar: o valor não chega ao mínimo de uma fatura.'),
            $results->every(fn (string $r) => $r === UsageCharging::PAID) => back()->with('success', 'Uso cobrado: nada mais em aberto.'),
            $results->contains(UsageCharging::DECLINED) => back()->with('error', 'O cartão não foi aceito. A fatura segue em aberto, e a conta também pode pagar com Pix.'),
            default => back()->with('error', 'O Asaas ainda não confirmou o pagamento. O ODSign confere de novo sozinho, sem cobrar duas vezes.'),
        };
    }
}
