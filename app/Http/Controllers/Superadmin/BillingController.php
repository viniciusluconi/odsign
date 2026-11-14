<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\BillingReminders;
use App\Services\Billing\BillingService;
use App\Services\IntegrationConfigurator;
use App\Services\Notifier;
use App\Services\Sms\SmsService;
use App\Support\Dates;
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
        // Mês corrente no fuso de exibição (paid_at fica em UTC): o pagamento das 22h do dia 31 não entra no mês seguinte.
        $monthStart = now(Dates::tz())->startOfMonth()->utc();
        $mrr = Subscription::with('plan')->whereIn('status', ['active', 'overdue'])->get()
            ->sum(fn (Subscription $s) => $s->plan?->cycle === 'yearly' ? $s->effectiveValue() / 12 : $s->effectiveValue());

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
            // Em vigor, pedidos aguardando pagamento e testes grátis (sem cobrança, até trial_ends_at).
            'subscriptions' => Subscription::with(['account:id,name', 'plan:id,name,cycle'])->whereIn('status', ['active', 'overdue', 'courtesy', 'pending', 'trial'])->latest()->get()->map(fn (Subscription $s) => [
                'id' => $s->id, 'account' => $s->account?->name, 'account_id' => $s->account_id, 'plan' => $s->plan?->name, 'plan_id' => $s->plan_id, 'status' => $s->status,
                'status_label' => Subscription::STATUS_LABELS[$s->status] ?? $s->status, 'value' => (float) $s->value, 'discount' => (float) $s->discount,
                'effective' => $s->effectiveValue(), 'courtesy' => $s->courtesy, 'billing_type' => $s->billing_type, 'next_due_date' => $s->next_due_date?->toDateString(), 'asaas' => (bool) $s->asaas_subscription_id,
                'trial_ends_at' => $s->trial_ends_at?->toDateString(),
                // Cancelada pelo cliente: sem renovação, com o plano até ends_at.
                'canceled_at' => $s->canceled_at?->toIso8601String(), 'ends_at' => $s->ends_at?->toDateString(),
            ]),
            'accounts' => Account::orderBy('name')->get(['id', 'name']),
            // Com o desconto do plano, que a nova assinatura já traz preenchido.
            'plans' => Plan::where('active', true)->orderBy('price')->get(['id', 'name', 'price', 'discount_pct', 'cycle']),
            // Situação efetiva (painel ou .env), a mesma que o BillingService e o agendador usam.
            'asaasActive' => AsaasClient::fromConfig()->configured(),
            'overdueDays' => (int) config('services.asaas.overdue_days', 0),
            // Lembretes por SMS (antes do vencimento e em atraso): configuração e situação das ações de SMS.
            'reminders' => BillingReminders::settings() + (function () {
                $sms = app(SmsService::class);
                $month = now()->startOfMonth();

                return [
                    'sms_configured' => $sms->configured(),
                    'before_ready' => $sms->status('billing_reminder'),
                    'overdue_ready' => $sms->status('billing_overdue'),
                    'sent_month' => SmsMessage::whereIn('action', ['billing_reminder', 'billing_overdue'])->where('created_at', '>=', $month)->whereNotIn('status', ['failed', 'skipped', 'canceled'])->count(),
                    'skipped_month' => SmsMessage::whereIn('action', ['billing_reminder', 'billing_overdue'])->where('created_at', '>=', $month)->where('status', 'skipped')->count(),
                ];
            })(),
            'filters' => ['status' => $request->input('status'), 'account' => $request->input('account')],
            'stats' => [
                'mrr' => round($mrr, 2),
                'overdue_count' => Payment::where('status', 'overdue')->count(),
                'overdue_value' => (float) Payment::where('status', 'overdue')->sum('value'),
                'received_month' => (float) Payment::where('status', 'received')->where('paid_at', '>=', $monthStart)->sum('value'),
                'received_month_count' => Payment::where('status', 'received')->where('paid_at', '>=', $monthStart)->count(),
                'pending_value' => (float) Payment::where('status', 'pending')->sum('value'),
                'subscriptions' => Subscription::whereIn('status', ['active', 'overdue'])->count(),
                'courtesy' => Subscription::where('status', 'courtesy')->count(),
            ],
            'counts' => Payment::when($request->input('account'), fn ($q, $acc) => $q->where('account_id', $acc))
                ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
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
            'next_due_date' => ['required', 'date', 'after_or_equal:'.Dates::today()],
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
            'due_date' => ['required', 'date', 'after_or_equal:'.Dates::today()],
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
        $notifier->plain($to, 'Sua cobrança '.config('app.name'), 'Cobrança disponível', [], 'Pagar agora', $payment->invoice_url, null, [
            'icon' => 'lembrete',
            'lead' => 'Sua cobrança do '.config('app.name').' está disponível para pagamento.',
            'details' => [
                ['label' => 'Valor', 'value' => 'R$ '.number_format((float) $payment->value, 2, ',', '.')],
                ['label' => 'Vencimento', 'value' => (string) Dates::date($payment->due_date?->toDateString())],
            ],
        ]);

        return back()->with('success', "Link reenviado para {$to}.");
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['overdue_days' => ['required', 'integer', 'min:0', 'max:120']]);
        $i = Integration::firstOrNew(['type' => 'asaas']);
        $i->credentials = array_merge($i->credentials ?? [], ['overdue_days' => $data['overdue_days']]);
        $i->save();
        app(IntegrationConfigurator::class)->apply();

        return back()->with('success', $data['overdue_days'] ? "Suspensão automática após {$data['overdue_days']} dias de atraso." : 'Suspensão automática desligada.');
    }

    public function reminders(Request $request)
    {
        $data = $request->validate([
            'before_enabled' => ['required', 'boolean'],
            'before_days' => ['array', 'max:5'],
            'before_days.*' => ['integer', 'min:1', 'max:30'],
            'overdue_enabled' => ['required', 'boolean'],
            'overdue_days' => ['array', 'max:6'],
            'overdue_days.*' => ['integer', 'min:1', 'max:60'],
        ], [], ['before_days.*' => 'dias antes do vencimento', 'overdue_days.*' => 'dias de atraso']);
        if ($data['before_enabled'] && empty($data['before_days'])) {
            return back()->withErrors(['before_days' => 'Escolha ao menos um dia antes do vencimento.']);
        }
        if ($data['overdue_enabled'] && empty($data['overdue_days'])) {
            return back()->withErrors(['overdue_days' => 'Escolha ao menos um dia de atraso.']);
        }
        BillingReminders::save(['before_enabled' => $data['before_enabled'], 'before_days' => array_map('intval', $data['before_days'] ?? []), 'overdue_enabled' => $data['overdue_enabled'], 'overdue_days' => array_map('intval', $data['overdue_days'] ?? [])]);

        return back()->with('success', 'Lembretes por SMS salvos.');
    }
}
