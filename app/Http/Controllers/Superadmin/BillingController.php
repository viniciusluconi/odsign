<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\BillingReminders;
use App\Services\Billing\BillingService;
use App\Services\IntegrationConfigurator;
use App\Services\Notifier;
use App\Services\Sms\SmsService;
use App\Services\Superadmin\UsageOverview;
use App\Support\Dates;
use App\Support\ListPage;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $tab = $request->input('tab', 'payments');
        $account = ($acc = $request->integer('account')) ? Account::query()->find($acc, ['id', 'name']) : null;
        $period = array_key_exists((string) $request->input('period'), self::PERIODS) ? (string) $request->input('period') : 'all';
        $q = mb_substr(trim((string) $request->input('q')), 0, 100);
        // Busca e período valem também para as contagens das pílulas (a conta, como antes).
        $filtered = function () use ($acc, $period, $q) {
            $query = Payment::query()->when($acc, fn ($w) => $w->where('account_id', $acc));
            [$from, $to] = self::periodRange($period);
            $query->when($from, fn ($w) => $w->whereDate('due_date', '>=', $from))->when($to, fn ($w) => $w->whereDate('due_date', '<=', $to));
            if ($q !== '') {
                $like = '%'.SearchController::escape($q).'%';
                $query->where(fn ($w) => $w->whereLike('asaas_payment_id', $like)->orWhereLike('description', $like)->orWhereIn('account_id', SearchController::accountQuery($q)->select('id')));
            }

            return $query;
        };
        $pq = $filtered()->with(['account:id,name,status,suspended_at,settings', 'subscription:id,status,plan_id', 'subscription.plan:id,name'])->latest('due_date')->latest('id');
        if ($st = $request->input('status')) {
            $pq->where('status', $st);
        }
        $payments = ListPage::of($pq);
        $subscriptions = $this->subscriptions($request);
        // Mês corrente no fuso de exibição (paid_at fica em UTC): o pagamento das 22h do dia 31 não entra no mês seguinte.
        $monthStart = now(Dates::tz())->startOfMonth()->utc();
        $mrr = Subscription::with('plan')->whereIn('status', ['active', 'overdue'])->get()
            ->sum(fn (Subscription $s) => $s->plan?->cycle === 'yearly' ? $s->effectiveValue() / 12 : $s->effectiveValue());

        return Inertia::render('Superadmin/Billing/Index', [
            'tab' => $tab,
            'payments' => [
                'data' => collect($payments->items())->map(fn (Payment $p) => self::paymentRow($p)),
                'meta' => ListPage::meta($payments),
            ],
            // Em vigor, pedidos aguardando pagamento e testes grátis (sem cobrança, até trial_ends_at), com busca e página.
            'subscriptions' => $subscriptions,
            // Com o desconto do plano, que a nova assinatura já traz preenchido.
            'plans' => Plan::assignable()->map(fn (Plan $p) => $p->only(['id', 'name', 'price', 'discount_pct', 'cycle'])),
            // Contas que pagam por envelope, faturas e atrasos; null antes da migration.
            'usage' => app(UsageOverview::class)->page($request),
            // Situação efetiva (painel ou .env), a mesma que o BillingService e o agendador usam.
            'asaasActive' => AsaasClient::fromConfig()->configured(),
            'overdueDays' => (int) config('services.asaas.overdue_days', 0),
            // Lembretes por SMS (antes do vencimento e em atraso): configuração e situação das ações de SMS.
            'reminders' => BillingReminders::settings() + (function () {
                $sms = app(SmsService::class);
                $month = Dates::monthStart();

                return [
                    'sms_configured' => $sms->configured(),
                    'before_ready' => $sms->status('billing_reminder'),
                    'overdue_ready' => $sms->status('billing_overdue'),
                    'sent_month' => SmsMessage::whereIn('action', ['billing_reminder', 'billing_overdue'])->where('created_at', '>=', $month)->whereNotIn('status', ['failed', 'skipped', 'canceled'])->count(),
                    'skipped_month' => SmsMessage::whereIn('action', ['billing_reminder', 'billing_overdue'])->where('created_at', '>=', $month)->where('status', 'skipped')->count(),
                ];
            })(),
            'filters' => [
                'status' => $request->input('status'), 'account' => $account?->id, 'account_name' => $account?->name, 'q' => $q, 'period' => $period,
                'sub_q' => (string) $request->input('sub_q', ''), 'sub_view' => self::subView($request),
            ],
            'periods' => self::PERIODS,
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
            'counts' => $filtered()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    /** Período das Faturas, pelo vencimento. */
    public const PERIODS = ['all' => 'Todo o período', 'month' => 'Vencem este mês', 'last_month' => 'Venceram no mês passado', 'next_30' => 'Próximos 30 dias', 'last_90' => 'Últimos 90 dias'];

    /** @return array{0: string|null, 1: string|null} de e até (aaaa-mm-dd, no fuso de exibição) */
    public static function periodRange(string $period): array
    {
        $today = Carbon::parse(Dates::today());

        return match ($period) {
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'next_30' => [$today->toDateString(), $today->copy()->addDays(30)->toDateString()],
            'last_90' => [$today->copy()->subDays(90)->toDateString(), $today->toDateString()],
            default => [null, null],
        };
    }

    /** Filtros da aba Assinaturas (além de todas em vigor). */
    public const SUB_VIEWS = ['trial', 'courtesy', 'canceled'];

    protected static function subView(Request $request): string
    {
        return in_array($request->input('sub_view'), self::SUB_VIEWS, true) ? (string) $request->input('sub_view') : 'all';
    }

    /**
     * Assinaturas em vigor, pedidos aguardando pagamento e testes, com a busca pela conta (nome, e-mail, CPF/CNPJ), os
     * filtros Teste, Cortesia e Cancelada (pelo cliente, ainda em vigor) e a paginação.
     *
     * @return array{data: mixed, meta: array<string, int>, counts: array<string, int>}
     */
    protected function subscriptions(Request $request): array
    {
        $search = mb_substr(trim((string) $request->input('sub_q')), 0, 100);
        $base = fn () => Subscription::whereIn('status', ['active', 'overdue', 'courtesy', 'pending', 'trial'])
            ->when($search !== '', fn ($w) => $w->whereIn('account_id', SearchController::accountQuery($search)->select('id')));
        $scope = fn (string $view) => fn ($q) => match ($view) {
            'trial' => $q->where('status', 'trial'),
            'courtesy' => $q->where(fn ($c) => $c->where('status', 'courtesy')->orWhere('courtesy', true)),
            'canceled' => $q->whereNotNull('canceled_at'),
            default => $q,
        };
        $view = self::subView($request);
        $page = ListPage::of($base()->where($scope($view))->with(['account:id,name', 'plan:id,name,cycle'])->latest()->latest('id'), name: 'sub_page');

        return [
            'data' => collect($page->items())->map(fn (Subscription $s) => [
                'id' => $s->id, 'account' => $s->account?->name, 'account_id' => $s->account_id, 'plan' => $s->plan?->name, 'plan_id' => $s->plan_id, 'status' => $s->status,
                'status_label' => Subscription::STATUS_LABELS[$s->status] ?? $s->status, 'value' => (float) $s->value, 'discount' => (float) $s->discount,
                'effective' => $s->effectiveValue(), 'courtesy' => $s->courtesy, 'billing_type' => $s->billing_type, 'next_due_date' => $s->next_due_date?->toDateString(), 'asaas' => (bool) $s->asaas_subscription_id,
                'unconfirmed' => $s->status === 'pending' && ! $s->asaas_subscription_id,
                'trial_ends_at' => $s->trial_ends_at?->toDateString(),
                // Cancelada pelo cliente: sem renovação, com o plano até ends_at.
                'canceled_at' => $s->canceled_at?->toIso8601String(), 'ends_at' => $s->ends_at?->toDateString(),
            ]),
            'meta' => ListPage::meta($page),
            'counts' => ['all' => $base()->count()] + collect(self::SUB_VIEWS)->mapWithKeys(fn ($v) => [$v => $base()->where($scope($v))->count()])->all(),
        ];
    }

    /**
     * Cobrança como as listas mostram (Faturas e a aba Cobranças da conta), com o que a confirmação de "Marcar como paga"
     * e "Cancelar" precisa para dizer o efeito: se é a 1ª cobrança de um pedido (o plano do pedido) e se a conta está
     * suspensa pela suspensão automática (que a baixa desfaz).
     *
     * @return array<string, mixed>
     */
    public static function paymentRow(Payment $p): array
    {
        $account = $p->account;

        return [
            'id' => $p->id, 'account' => $account?->name, 'account_id' => $p->account_id, 'value' => (float) $p->value, 'due_date' => $p->due_date?->toDateString(),
            'status' => $p->status, 'status_label' => Payment::STATUS_LABELS[$p->status] ?? $p->status, 'billing_type' => $p->billing_type,
            'description' => $p->description, 'invoice_url' => $p->invoice_url, 'asaas' => (bool) $p->asaas_payment_id,
            // Avulsa mandada ao Asaas e ainda sem resposta: não se sabe se ela existe lá.
            'unconfirmed' => $p->isUnconfirmed(),
            'order_plan' => $p->subscription?->status === 'pending' ? $p->subscription->plan?->name : null,
            'suspended_by_billing' => (bool) $account?->pausedForDebt(),
        ];
    }

    public function subscribe(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'discount' => ['nullable', 'numeric', 'min:0', 'max:'.Plan::MAX_PRICE],
            'courtesy' => ['boolean'],
            'billing_type' => ['required', 'in:UNDEFINED,PIX,BOLETO,CREDIT_CARD'],
            'next_due_date' => ['required', 'date', 'after_or_equal:'.Dates::today()],
        ], [], ['discount' => 'desconto', 'next_due_date' => 'próximo vencimento']);
        $account = Account::findOrFail($data['account_id']);
        $charging = Subscription::where('account_id', $account->id)->where('status', '<>', 'canceled')->whereNull('canceled_at')->whereNotNull('asaas_subscription_id')->exists();
        try {
            $billing->subscribe($account, Plan::findOrFail($data['plan_id']), $data);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Assinatura salva.'.self::offNote(! $charging || AsaasClient::fromConfig()->configured(), 'a assinatura anterior continua cobrando lá até você ligar.'));
    }

    /** Integração desligada e algo daqui no Asaas: a equipe lê que lá nada mudou ainda. */
    protected static function offNote(bool $done, string $text): string
    {
        return $done ? '' : ' A integração Asaas está desligada: '.$text;
    }

    public function oneOff(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'value' => ['required', 'numeric', 'min:1', 'max:'.Plan::MAX_PRICE],
            'due_date' => ['required', 'date', 'after_or_equal:'.Dates::today()],
            'description' => ['required', 'string', 'max:200'],
            'billing_type' => ['required', 'in:UNDEFINED,PIX,BOLETO,CREDIT_CARD'],
        ], [], ['value' => 'valor', 'due_date' => 'vencimento']);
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
            $done = $billing->cancelPayment($payment);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança cancelada.'.self::offNote($done, 'o link de pagamento segue valendo lá até você ligar.'));
    }

    public function markPaid(Payment $payment, BillingService $billing)
    {
        try {
            $done = $billing->markPaid($payment);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Cobrança marcada como paga.'.self::offNote($done, 'lá ela segue em aberto. Dê baixa nela também no painel do Asaas.'));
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

        return back()->with('success', $data['overdue_days'] ? "Os envios param após {$data['overdue_days']} dias de atraso." : 'Os envios não param mais por atraso.');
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
        Setting::logged('Cobranças › Lembretes por SMS', fn () => BillingReminders::save(['before_enabled' => $data['before_enabled'], 'before_days' => array_map('intval', $data['before_days'] ?? []), 'overdue_enabled' => $data['overdue_enabled'], 'overdue_days' => array_map('intval', $data['overdue_days'] ?? [])]));

        return back()->with('success', 'Lembretes por SMS salvos.');
    }
}
