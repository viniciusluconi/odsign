<?php

namespace App\Services\Superadmin;

use App\Models\Account;
use App\Models\EnvelopeProof;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Support\Dates;
use App\Support\SuperadminModules;
use Illuminate\Support\Facades\DB;

/**
 * Painel Hoje do Superadmin: indicadores curtos (MRR, contas pagantes, testes ativos, cadastros em 7 dias) e "Precisa de
 * atenção", só com os itens maiores que zero e que a pessoa pode ver pelos módulos, cada um levando à lista já filtrada
 * (com a mesma contagem, quando a lista tem o filtro).
 */
class TodayBoard
{
    public function __construct(protected AccountSignals $signals) {}

    /** @return list<array{key: string, label: string, value: float|int, detail: string|null, href: string|null, money?: bool}> */
    public function kpis(User $me): array
    {
        $billing = feature('superadmin.billing', $me);
        $accounts = feature('superadmin.accounts', $me);
        $out = [];
        if ($billing || $accounts) {
            // Em vigor e pagas (sem cortesia, teste nem pedido aguardando pagamento), com o desconto; o anual dividido por 12.
            $paid = Subscription::with('plan:id,cycle')->whereIn('status', ['active', 'overdue'])->get()->filter(fn (Subscription $s) => $s->effectiveValue() > 0);
            if ($billing) {
                $mrr = $paid->sum(fn (Subscription $s) => $s->plan?->cycle === 'yearly' ? $s->effectiveValue() / 12 : $s->effectiveValue());
                $out[] = ['key' => 'mrr', 'label' => 'Receita recorrente', 'value' => round($mrr, 2), 'money' => true, 'detail' => 'por mês, com os descontos', 'href' => route('superadmin.billing.index', ['tab' => 'subscriptions'])];
            }
            $out[] = ['key' => 'paying', 'label' => 'Contas pagantes', 'value' => $paid->pluck('account_id')->unique()->count(), 'detail' => 'com assinatura paga', 'href' => $billing ? route('superadmin.billing.index', ['tab' => 'subscriptions']) : null];
            $trials = Subscription::where('status', 'trial')->count();
            $out[] = ['key' => 'trials', 'label' => 'Testes ativos', 'value' => $trials, 'detail' => 'teste grátis de plano pago', 'href' => $accounts ? route('superadmin.accounts.index', ['view' => 'trial']) : null];
        }
        if ($accounts) {
            $out[] = ['key' => 'signups', 'label' => 'Cadastros', 'value' => Account::where('created_at', '>=', now()->subDays(7))->count(), 'detail' => 'contas novas em 7 dias', 'href' => route('superadmin.accounts.index', ['sort' => 'recent'])];
        }

        return $out;
    }

    /**
     * @return list<array{key: string, label: string, count: int, detail: string|null, href: string, tone: string, icon: string}>
     */
    public function attention(User $me): array
    {
        $startOfToday = now(Dates::tz())->startOfDay()->utc();
        $items = [];
        $add = function (bool $can, string $key, string $label, callable $count, callable $href, string $tone, string $icon, ?callable $detail = null) use (&$items) {
            if (! $can) {
                return;
            }
            $n = (int) $count();
            if ($n > 0) {
                $items[] = ['key' => $key, 'label' => $label, 'count' => $n, 'detail' => $detail ? $detail($n) : null, 'href' => $href(), 'tone' => $tone, 'icon' => $icon];
            }
        };
        $accounts = feature('superadmin.accounts', $me);
        $billing = feature('superadmin.billing', $me);
        $integrations = feature('superadmin.integrations', $me);
        $system = feature('superadmin.system', $me);

        $add(SuperadminModules::canSupport($me), 'support_waiting', 'Conversas aguardando a equipe',
            fn () => SupportConversation::where('mode', 'human')->whereNull('assigned_to')->count(),
            fn () => route('superadmin.support.index', ['fila' => 'aguardando']), 'warning', 'Headset');
        $add($billing, 'payments_overdue', 'Cobranças vencidas',
            fn () => Payment::where('status', 'overdue')->count(),
            fn () => route('superadmin.billing.index', ['status' => 'overdue']), 'danger', 'Receipt',
            fn () => 'R$ '.number_format((float) Payment::where('status', 'overdue')->sum('value'), 2, ',', '.').' em atraso');
        $add($accounts, 'accounts_overdue', 'Contas inadimplentes',
            fn () => $this->signals->apply(Account::query(), 'overdue')->count(),
            fn () => route('superadmin.accounts.index', ['view' => 'overdue']), 'danger', 'Ban',
            function () {
                $suspended = $this->signals->apply(Account::query(), 'overdue')->where('status', 'suspended')->count();

                return $suspended ? ($suspended === 1 ? '1 suspensa por inadimplência' : "{$suspended} suspensas por inadimplência") : 'nenhuma suspensa ainda';
            });
        $add($accounts, 'awaiting_plan', 'Contas aguardando plano',
            fn () => $this->signals->apply(Account::query(), 'awaiting_plan')->count(),
            fn () => route('superadmin.accounts.index', ['view' => 'awaiting_plan']), 'warning', 'Clock',
            fn () => 'suspensas até contratar um plano pago');
        $add($accounts, 'ending', 'Testes e dias grátis acabando',
            fn () => $this->signals->apply(Account::query(), 'ending')->count(),
            fn () => route('superadmin.accounts.index', ['view' => 'ending']), 'warning', 'AlarmClock',
            fn () => 'terminam em até 3 dias');
        $add($accounts, 'near_limit', 'Contas perto do limite',
            fn () => count($this->signals->nearLimitIds()),
            fn () => route('superadmin.accounts.index', ['view' => 'near_limit']), 'warning', 'BarChart3',
            fn () => '80% ou mais dos envelopes do mês');
        $add($integrations, 'whatsapp_failed', 'Falhas no WhatsApp hoje',
            fn () => WhatsappMessage::where('status', 'failed')->where(fn ($q) => $q->where('failed_at', '>=', $startOfToday)->orWhere(fn ($w) => $w->whereNull('failed_at')->where('created_at', '>=', $startOfToday)))->count(),
            fn () => route('superadmin.whatsapp.index', ['tab' => 'falhas']), 'danger', 'MessageCircle',
            fn () => 'mensagens que a Meta recusou ou não entregou');
        $add($integrations, 'sms_failed', 'Falhas no SMS hoje',
            fn () => SmsMessage::where('status', 'failed')->where('created_at', '>=', $startOfToday)->count(),
            fn () => route('superadmin.sms.index', ['tab' => 'messages', 'status' => 'failed']), 'danger', 'MessageSquareText',
            fn () => 'mensagens que os provedores recusaram');
        $add($system, 'jobs_failed', 'Jobs com falha',
            fn () => $this->safeCount(fn () => DB::table('failed_jobs')->count()),
            fn () => route('superadmin.system.dashboard').'#jobs', 'danger', 'TriangleAlert',
            fn () => 'na fila, para reprocessar ou descartar');
        $add($system, 'proofs_failed', 'Provas com falha',
            fn () => EnvelopeProof::withoutGlobalScopes()->where('status', 'failed')->count(),
            fn () => route('superadmin.system.dashboard').'#provas', 'danger', 'FileKey',
            fn () => 'carimbo do tempo ou selo de envelopes concluídos');
        $add($integrations, 'integrations_error', 'Integrações com erro',
            fn () => Integration::where('active', true)->where('last_test_ok', false)->count(),
            fn () => route('superadmin.integrations.index'), 'danger', 'Plug',
            fn () => 'o último teste falhou');

        return $items;
    }

    protected function safeCount(callable $count): int
    {
        try {
            return (int) $count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
