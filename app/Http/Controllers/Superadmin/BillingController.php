<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\BillingService;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->input('tab', 'payments');
        $pq = Payment::with('account:id,name')->latest('due_date');
        if ($st = $request->input('status')) {
            $pq->where('status', $st);
        }
        if ($acc = $request->input('account')) {
            $pq->where('account_id', $acc);
        }
        $payments = $pq->paginate(25, ['*'], 'page')->withQueryString();
        $asaas = Integration::where('type', 'asaas')->first();

        return Inertia::render('Superadmin/Billing/Index', [
            'tab' => $tab,
            'payments' => [
                'data' => collect($payments->items())->map(fn (Payment $p) => [
                    'id' => $p->id, 'account' => $p->account?->name, 'account_id' => $p->account_id, 'value' => (float) $p->value, 'due_date' => $p->due_date?->toDateString(),
                    'status' => $p->status, 'status_label' => Payment::STATUS_LABELS[$p->status] ?? $p->status, 'billing_type' => $p->billing_type,
                    'description' => $p->description, 'invoice_url' => $p->invoice_url, 'asaas' => (bool) $p->asaas_payment_id,
                ]),
                'meta' => ['current_page' => $payments->currentPage(), 'last_page' => $payments->lastPage(), 'total' => $payments->total()],
            ],
            'subscriptions' => Subscription::with(['account:id,name', 'plan:id,name,cycle'])->whereIn('status', ['active', 'overdue', 'courtesy'])->latest()->get()->map(fn (Subscription $s) => [
                'id' => $s->id, 'account' => $s->account?->name, 'account_id' => $s->account_id, 'plan' => $s->plan?->name, 'status' => $s->status,
                'status_label' => Subscription::STATUS_LABELS[$s->status] ?? $s->status, 'value' => (float) $s->value, 'discount' => (float) $s->discount,
                'effective' => $s->effectiveValue(), 'courtesy' => $s->courtesy, 'next_due_date' => $s->next_due_date?->toDateString(), 'asaas' => (bool) $s->asaas_subscription_id,
            ]),
            'accounts' => Account::orderBy('name')->get(['id', 'name']),
            'plans' => Plan::where('active', true)->orderBy('price')->get(['id', 'name', 'price', 'cycle']),
            'asaasActive' => (bool) $asaas?->active,
            'overdueDays' => (int) ($asaas?->credential('overdue_days', 0) ?? 0),
            'filters' => ['status' => $request->input('status'), 'account' => $request->input('account')],
        ]);
    }

    public function subscribe(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'account_id' => ['required', 'exists:accounts,id'],
            'plan_id' => ['required', 'exists:plans,id'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'courtesy' => ['boolean'],
            'billing_type' => ['required', 'in:UNDEFINED,PIX,BOLETO,CREDIT_CARD'],
            'next_due_date' => ['required', 'date', 'after_or_equal:today'],
        ]);
        try {
            $billing->subscribe(Account::findOrFail($data['account_id']), Plan::findOrFail($data['plan_id']), $data);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Assinatura salva.');
    }

    public function oneOff(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'account_id' => ['required', 'exists:accounts,id'],
            'value' => ['required', 'numeric', 'min:1'],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
            'description' => ['required', 'string', 'max:200'],
            'billing_type' => ['required', 'in:UNDEFINED,PIX,BOLETO,CREDIT_CARD'],
        ]);
        try {
            $billing->oneOff(Account::findOrFail($data['account_id']), (float) $data['value'], $data['due_date'], $data['description'], $data['billing_type']);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança criada.');
    }

    public function cancel(Payment $payment, BillingService $billing)
    {
        try {
            $billing->cancelPayment($payment);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança cancelada.');
    }

    public function markPaid(Payment $payment, BillingService $billing)
    {
        try {
            $billing->markPaid($payment);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança marcada como paga.');
    }

    public function resendLink(Payment $payment, Notifier $notifier)
    {
        $to = $payment->account?->email;
        if (! $to || ! $payment->invoice_url) {
            return back()->with('error', 'Conta sem e-mail ou cobrança sem link de pagamento.');
        }
        $notifier->plain($to, 'Sua cobrança '.config('app.name'), 'Cobrança disponível', [
            'Valor: R$ '.number_format((float) $payment->value, 2, ',', '.'),
            'Vencimento: '.$payment->due_date?->format('d/m/Y'),
        ], 'Pagar agora', $payment->invoice_url);

        return back()->with('success', "Link reenviado para {$to}.");
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['overdue_days' => ['required', 'integer', 'min:0', 'max:120']]);
        $i = Integration::firstOrNew(['type' => 'asaas']);
        $i->credentials = array_merge($i->credentials ?? [], ['overdue_days' => $data['overdue_days']]);
        $i->save();

        return back()->with('success', $data['overdue_days'] ? "Suspensão automática após {$data['overdue_days']} dias de atraso." : 'Suspensão automática desligada.');
    }
}
