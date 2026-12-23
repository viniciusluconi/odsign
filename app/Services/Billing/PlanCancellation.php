<?php

namespace App\Services\Billing;

use App\Jobs\CancelAsaasSubscription;
use App\Jobs\SendPlanEndNotice;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\ReferralReward;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Cancelamento do plano pelo próprio cliente, quando ele quiser (Configurações › Plano e cobrança › Cancelar plano, só
 * administradores), e o desfazer até o último dia.
 *
 * Cancelar: a cobrança recorrente para na hora. No Asaas a assinatura fica inativa (deixa de gerar cobranças) e as
 * cobranças em aberto dela são excluídas: a próxima mensalidade já existe, porque o Asaas a gera 40 dias antes do
 * vencimento, e uma vencida sai junto. As avulsas da conta, que aqui também ficam ligadas à assinatura, continuam valendo.
 * O plano segue, com todos os recursos, até o vencimento do período já pago (ends_at, inclusive); com a mensalidade
 * vencida e não paga, até o dia do cancelamento. Inativa, e não removida, para o desfazer manter a mesma assinatura (e o
 * cartão dela).
 *
 * Desfazer (até ends_at): a mesma assinatura volta a ativa com o próximo vencimento de sempre (ends_at, ou hoje). Se o
 * Asaas recusar a reativação (mudar o vencimento de assinatura no cartão exige a tokenização habilitada na conta Asaas;
 * ou a assinatura foi removida), entra uma assinatura nova com o mesmo valor e o mesmo vencimento, e quem pagava no
 * cartão passa a receber as cobranças com o link para pagar (cartão, Pix ou boleto).
 *
 * Agendador (billing:canceled-plans): às 9h de Brasília, exclui alguma cobrança em aberto que tenha sobrado na assinatura
 * inativa e avisa REMIND_DAYS antes do fim; à meia-noite do dia seguinte ao último, encerra: a assinatura sai do Asaas e a
 * conta vai para o plano gratuito se os dias grátis dela ainda valerem nesse dia; senão, só o envio para até contratar um plano
 * (Account::suspendAwaitingPlan, motivo "canceled").
 *
 * Avisos: a confirmação do cancelamento e do desfazer (sino para os outros administradores, e-mail para todos, como
 * comprovante, e o sino da equipe de cobranças), o fim chegando e o fim.
 */
class PlanCancellation
{
    /** O aviso de fim sai quando faltam estes dias (contando o último). */
    public const REMIND_DAYS = 3;

    /** Situações das cobranças em aberto da assinatura, excluídas ao cancelar (a filtragem por situação é documentada). */
    protected const OPEN_REMOTE = ['PENDING', 'OVERDUE'];

    public function __construct(protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    /** A assinatura que o cliente pode cancelar agora: paga (não cortesia, teste nem pedido) e ainda com renovação. */
    public function cancelable(Account $account): ?Subscription
    {
        $sub = $account->subscription()->with('plan')->first();
        if (! $sub || ! in_array($sub->status, ['active', 'overdue'], true) || $sub->canceled_at || $sub->courtesy || $sub->effectiveValue() <= 0) {
            return null;
        }

        return $sub;
    }

    /** Direito de arrependimento de quem contrata pela internet (Código de Defesa do Consumidor, art. 49). */
    public const WITHDRAWAL_DAYS = 7;

    /** Até quando dá para pedir o valor de volta: 7 dias do primeiro pagamento da assinatura (a renovação não conta); null: já passou. */
    public static function withdrawalUntil(Subscription $sub): ?string
    {
        $paid = $sub->payments()->whereNull('asaas_reference')->where('status', 'received')->orderBy('due_date')->orderBy('id')->first()?->paid_at;
        $until = Dates::local($paid)?->copy()->addDays(self::WITHDRAWAL_DAYS)->toDateString();

        return $until && $until >= Dates::today() ? $until : null;
    }

    /** A assinatura cancelada que ainda dá para desfazer: em vigor, até o último dia (ends_at, inclusive). */
    public function resumable(Account $account): ?Subscription
    {
        $sub = $account->subscription()->with('plan')->first();
        if (! $sub?->canceledButActive() || ! $sub->ends_at || $sub->ends_at->toDateString() < Dates::today()) {
            return null;
        }

        return $sub;
    }

    /**
     * Último dia com o plano se cancelar hoje: o próximo vencimento (o período pago vai até ele). Com a mensalidade vencida
     * e não paga, o próximo vencimento já passou (é o dela) e o acesso vai até hoje; sem vencimento conhecido, também.
     */
    public static function endsAt(Subscription $sub): string
    {
        return max(Dates::today(), $sub->paidUntil() ?? Dates::today());
    }

    /** Mensalidade vencida sem pagamento (o período pago já terminou): cancelar encerra o acesso hoje. */
    public static function unpaid(Subscription $sub): bool
    {
        return ($until = $sub->paidUntil()) !== null && $until < Dates::today();
    }

    /** Vencimento da próxima cobrança ao desfazer: o de sempre (o último dia do período pago) ou, se já passou, hoje. */
    public static function resumeDue(Subscription $sub): string
    {
        return max(Dates::today(), $sub->ends_at?->toDateString() ?? Dates::today());
    }

    /**
     * Cancela a renovação. Primeiro no Asaas: se ele recusar ou não responder (e a conferência não mostrar a assinatura
     * inativa), nada muda aqui e a mensagem pede para tentar de novo. Depois, aqui: a assinatura segue em vigor até
     * ends_at, as cobranças excluídas ficam canceladas e um pedido de outro plano aguardando pagamento também. Se esse
     * pedido acabou de ser pago, o plano dele já entrou no lugar, e a pessoa confere antes de cancelar.
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function cancel(Account $account, User $by): Subscription
    {
        return Cache::lock('plan-cancel:'.$account->id, 60)->block(10, function () use ($account, $by) {
            $billing = app(BillingService::class);
            $order = $account->pendingSubscription()->first();
            if ($order && $billing->confirmPending($order) && in_array($order->status, ['active', 'overdue'], true)) {
                throw new RuntimeException('O pagamento do plano '.$order->plan?->name.' acabou de ser aprovado, e ele já está ativo no lugar do anterior. Confira antes de cancelar.');
            }
            $sub = $this->cancelable($account->fresh());
            if (! $sub) {
                throw new RuntimeException('Não há um plano pago com renovação para cancelar.');
            }
            [$deleted, $left] = $this->pauseRemote($sub);
            [$ends, $unpaid] = DB::transaction(function () use ($account, $sub, $deleted) {
                Account::lockForBilling($account->id);
                // Relida depois das chamadas ao Asaas: a mensalidade paga nesse meio tempo já passou o fim para o mês seguinte.
                $sub->refresh();
                [$ends, $unpaid] = [self::endsAt($sub), self::unpaid($sub)];
                $sub->update(['canceled_at' => now(), 'ends_at' => $ends, 'ending_reminded_at' => null] + PlanChange::cleared() + ['next_billing_type' => null]);
                $this->markCanceled($sub, $deleted);
                // O mês grátis que ia numa delas volta a esperar a próxima: se o cancelamento for desfeito, é outra cobrança.
                ReferralReward::where('status', 'pending')->whereIn('payment_id', $sub->payments()->select('id'))->update(['payment_id' => null]);

                return [$ends, $unpaid];
            });
            $account = $account->fresh();
            if ($pending = $account->pendingSubscription()->first()) {
                $billing->cancelPending($pending);
            }
            $plan = $sub->plan;
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($account, 'cancelamento', 'sub:'.$sub->id));
            ActivityLog::record('plan_canceled', $account, ['plan' => $plan?->name, 'until' => $ends, 'unpaid' => $unpaid],
                'Plano '.$plan?->name.' cancelado pelo cliente: renovação cancelada'.($sub->asaas_subscription_id ? ' (assinatura inativa no Asaas)' : '').', acesso até '.Dates::date($ends));
            if ($left !== []) {
                // Cobrança que não saiu agora: a limpeza do agendador (cleanup) tenta de novo antes do vencimento dela.
                Log::warning('Cancelamento do plano: cobranças em aberto não excluídas no Asaas', ['subscription_id' => $sub->id, 'payments' => $left]);
            }
            $sub = $sub->fresh(['plan']);
            app(AccountAlerts::class)->planCanceled($account, $sub, $by, $this->fallbackPlan($sub));
            app(PlatformAlerts::class)->planCanceled($account, $sub);

            return $sub;
        });
    }

    /**
     * Desfaz o cancelamento: a renovação volta como antes, com a próxima cobrança no vencimento de sempre. Devolve a
     * assinatura e se a próxima cobrança passa a chegar com o link para pagar (assinatura nova no lugar da do cartão).
     *
     * @return array{0: Subscription, 1: bool}
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function resume(Account $account, User $by): array
    {
        return Cache::lock('plan-cancel:'.$account->id, 60)->block(10, function () use ($account, $by) {
            $sub = $this->resumable($account->fresh());
            if (! $sub) {
                throw new RuntimeException('Não há um cancelamento para desfazer.');
            }
            $due = self::resumeDue($sub);
            $viaLink = $sub->asaas_subscription_id ? $this->resumeRemote($sub, $due) : false;
            $sub->update(['canceled_at' => null, 'ends_at' => null, 'ending_reminded_at' => null, 'next_due_date' => $due]);
            UsagePlan::forget($account);
            $plan = $sub->plan;
            ActivityLog::record('plan_resumed', $account, ['plan' => $plan?->name, 'next_due_date' => $due, 'via_link' => $viaLink],
                'Cancelamento do plano '.$plan?->name.' desfeito pelo cliente: renovação de volta, próxima cobrança em '.Dates::date($due).($viaLink ? ' (pelo link de pagamento)' : ''));
            $sub = $sub->fresh(['plan']);
            app(AccountAlerts::class)->planResumed($account->fresh(), $sub, $by, $viaLink);
            app(PlatformAlerts::class)->planResumed($account, $sub);

            return [$sub, $viaLink];
        });
    }

    /**
     * Inativa a assinatura no Asaas e exclui as cobranças em aberto dela. Devolve os ids excluídos e os que não saíram (a
     * limpeza do agendador tenta de novo). Sem Asaas (assinatura só local), não há o que fazer lá.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    protected function pauseRemote(Subscription $sub): array
    {
        $offline = 'Não foi possível falar com o sistema de pagamentos agora. Nada foi alterado: tente de novo em alguns minutos.';
        if (CancelAsaasSubscription::of($sub, $sub->account?->asaas_customer_id)) {
            $this->ensureConfigured();
        }
        try {
            // Sem o id, a resposta do Asaas pode ter se perdido na contratação: só não há o que parar se ele não a conhece.
            if (! app(BillingService::class)->linkRemote($sub)) {
                return [[], []];
            }
            $id = $sub->asaas_subscription_id;
            $open = $this->openPayments($id);
        } catch (AsaasRequestException) {
            throw new RuntimeException($offline);
        }
        try {
            // Com um plano menor marcado ou um cartão que não foi informado, o preço e a forma voltam aos de agora: são eles que o
            // desfazer traz de volta.
            $this->asaas->updateSubscription($id, ['status' => 'INACTIVE'] + ($sub->next_plan_id ? ['value' => $sub->effectiveValue(), 'description' => 'Plano '.$sub->plan?->name] : [])
                + ($sub->next_billing_type ? ['billingType' => $sub->billing_type] : []));
        } catch (\Throwable) {
            // Sem resposta ou recusa: confere se ela ficou inativa mesmo assim (ou se já não existe lá).
            $remote = $this->remote($id);
            if (($remote['status'] ?? null) !== 'INACTIVE' && ($remote['deleted'] ?? false) !== true) {
                // Nem a conferência respondeu: a renovação pode ter parado lá, com o plano valendo aqui sem cobrança nenhuma.
                $remote ?? app(PlatformAlerts::class)->asaas('cancel', $sub->id.':'.now()->toDateString(), ['account' => $sub->account?->name]);
                throw new RuntimeException('Não foi possível cancelar a cobrança recorrente agora. Nada foi alterado: tente de novo em alguns minutos.');
            }
        }

        return $this->deletePayments($open);
    }

    /**
     * Reativa a mesma assinatura com o próximo vencimento. Recusada pelo Asaas (4xx: no cartão, mudar o vencimento exige a
     * tokenização; ou a assinatura não existe mais), entra uma nova com o mesmo valor e vencimento: no cartão, com o link
     * para pagar (UNDEFINED), e aí devolve true. Sem resposta, nada muda e a pessoa tenta de novo.
     */
    protected function resumeRemote(Subscription $sub, string $due): bool
    {
        $this->ensureConfigured();
        $id = $sub->asaas_subscription_id;
        // Uma cobrança que tenha sobrado na assinatura inativa sairia em dobro com a reativação: sai antes.
        try {
            [, $left] = $this->deletePayments($this->openPayments($id));
        } catch (\Throwable) {
            $left = ['?'];
        }
        if ($left !== []) {
            throw new RuntimeException('Não foi possível desfazer o cancelamento agora. Nada foi alterado: tente de novo em alguns minutos.');
        }
        try {
            $this->asaas->updateSubscription($id, ['status' => 'ACTIVE', 'nextDueDate' => $due]);

            return false;
        } catch (\Throwable $e) {
            if (($this->remote($id)['status'] ?? null) === 'ACTIVE') {
                return false;
            }
            if (! $e instanceof AsaasRequestException || ! $e->refused()) {
                throw new RuntimeException('Não foi possível desfazer o cancelamento agora. Nada foi alterado: tente de novo em alguns minutos.');
            }
        }

        return $this->replaceRemote($sub, $due);
    }

    /**
     * Assinatura nova no Asaas no lugar da inativa (mesmo valor, ciclo e vencimento); a antiga é removida. As duas levam a
     * mesma referência: se uma tentativa anterior ficou sem resposta, a que ela criou é achada e usada, em vez de outra.
     */
    protected function replaceRemote(Subscription $sub, string $due): bool
    {
        $old = $sub->asaas_subscription_id;
        $card = $sub->billing_type === 'CREDIT_CARD';
        $type = $card || ! in_array($sub->billing_type, ['PIX', 'BOLETO'], true) ? 'UNDEFINED' : $sub->billing_type;
        $plan = $sub->plan;
        $customer = $sub->account?->asaas_customer_id;
        if (! $customer) {
            throw new RuntimeException('Não foi possível desfazer o cancelamento agora. Fale com o suporte.');
        }
        $found = fn () => $this->asaas->subscriptionsByReference($customer, 'sub:'.$sub->id)->first(fn (array $s) => $s['id'] !== $old && ($s['status'] ?? null) === 'ACTIVE');
        try {
            $new = $found() ?? $this->asaas->createSubscription([
                'customer' => $customer,
                'billingType' => $type,
                'value' => $sub->effectiveValue(),
                'nextDueDate' => $due,
                'cycle' => $plan?->cycle === 'yearly' ? 'YEARLY' : 'MONTHLY',
                'description' => 'Plano '.($plan?->name ?? ''),
                'externalReference' => 'sub:'.$sub->id,
            ]);
        } catch (AsaasUncertainException) {
            $new = rescue($found, null, false) ?? throw new RuntimeException('O sistema de pagamentos não respondeu, e o plano segue cancelado. Tente desfazer de novo em alguns minutos: nada é cobrado duas vezes.');
        } catch (\Throwable) {
            throw new RuntimeException('Não foi possível desfazer o cancelamento agora. Nada foi alterado: tente de novo em alguns minutos.');
        }
        $sub->update(['asaas_subscription_id' => $new['id'], 'billing_type' => $type]);
        // O aviso da cobrança dela pode ter chegado antes deste número, e ficado de fora como de outra assinatura.
        app(BillingService::class)->firstPayment($sub, true);
        rescue(fn () => Bus::dispatch(new CancelAsaasSubscription($old)));

        return $card;
    }

    /**
     * Ids das cobranças em aberto da assinatura no Asaas (pendentes e vencidas; as futuras ainda não geradas não aparecem).
     * Assinatura que não existe mais lá não tem nenhuma.
     *
     * @return list<string>
     */
    protected function openPayments(string $subscriptionId): array
    {
        $ids = [];
        foreach (self::OPEN_REMOTE as $status) {
            try {
                $list = $this->asaas->subscriptionPayments($subscriptionId, ['status' => $status])['data'] ?? [];
            } catch (AsaasRequestException $e) {
                $list = $e->status === 404 ? [] : throw $e;
            }
            foreach (is_array($list) ? $list : [] as $p) {
                if (is_array($p) && is_string($p['id'] ?? null) && $p['id'] !== '' && ($p['deleted'] ?? false) !== true && in_array($p['status'] ?? $status, self::OPEN_REMOTE, true)) {
                    $ids[] = $p['id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Exclui as cobranças no Asaas; a que não responder é conferida (deleted). Devolve as excluídas e as que ficaram.
     *
     * @param  list<string>  $ids
     * @return array{0: list<string>, 1: list<string>}
     */
    protected function deletePayments(array $ids): array
    {
        $deleted = [];
        $left = [];
        foreach ($ids as $pid) {
            try {
                $this->asaas->removePayment($pid);
                $deleted[] = $pid;
            } catch (\Throwable) {
                $left[] = $pid;
            }
        }

        return [$deleted, $left];
    }

    /** As cobranças excluídas no Asaas ficam canceladas aqui; sem mensalidade vencida, a assinatura volta a ativa. */
    protected function markCanceled(Subscription $sub, array $deleted): void
    {
        if ($deleted !== []) {
            $sub->payments()->whereIn('asaas_payment_id', $deleted)->whereIn('status', ['pending', 'overdue'])->update(['status' => 'canceled']);
        }
        // Inadimplente só pelas mensalidades que saíram: volta a ativa até o fim (uma avulsa vencida continua contando).
        if ($sub->status === 'overdue' && ! $sub->payments()->where('status', 'overdue')->exists()) {
            $sub->update(['status' => 'active']);
        }
    }

    /** A assinatura no Asaas (com status e deleted; a que não existe mais lá conta como removida), ou null sem resposta. */
    protected function remote(string $id): ?array
    {
        try {
            return $this->asaas->getSubscription($id);
        } catch (\Throwable $e) {
            return $e instanceof AsaasRequestException && $e->status === 404 ? ['deleted' => true] : null;
        }
    }

    protected function ensureConfigured(): void
    {
        if (! $this->asaas->configured()) {
            throw new RuntimeException('Não foi possível concluir agora: a integração de pagamentos está indisponível. Fale com o suporte.');
        }
    }

    /** Plano gratuito para onde a conta vai no fim (dias grátis ainda valendo no dia seguinte ao último); null = os envios param. */
    public function fallbackPlan(Subscription $sub): ?Plan
    {
        $on = max(Dates::today(), $sub->ends_at ? $sub->ends_at->copy()->addDay()->toDateString() : Dates::today());

        $account = Account::query()->find($sub->account_id);

        // Ou o Pague pelo uso, se foi para ele que a conta escolheu ir.
        return UsagePlan::after($account, $sub) ?? TrialService::freePlanFor($account, $on, (int) $sub->plan_id);
    }

    /**
     * Exclui as cobranças em aberto que tenham sobrado na assinatura inativa de um plano cancelado (falha no momento do
     * cancelamento). Na mesma trava do desfazer: uma reativação no meio não perde a cobrança nova.
     */
    public function cleanup(int $subscriptionId): int
    {
        $sub = Subscription::find($subscriptionId);
        if (! $sub?->asaas_subscription_id || ! $this->asaas->configured()) {
            return 0;
        }

        return (int) Cache::lock('plan-cancel:'.$sub->account_id, 60)->block(10, function () use ($subscriptionId) {
            $sub = Subscription::find($subscriptionId);
            if (! $sub?->canceledButActive() || ! $sub->asaas_subscription_id) {
                return 0;
            }
            try {
                [$deleted] = $this->deletePayments($this->openPayments($sub->asaas_subscription_id));
            } catch (\Throwable) {
                return 0;
            }
            $this->markCanceled($sub, $deleted);

            return count($deleted);
        });
    }

    /**
     * Agendador (billing:canceled-plans): à meia-noite de Brasília, o encerramento dos que acabaram ontem ou antes; às 9h,
     * também a limpeza das assinaturas inativas e o aviso de fim para os que acabam em até REMIND_DAYS dias (uma vez, e
     * nunca no dia do cancelamento, que já teve a confirmação).
     *
     * @return array{reminded: int, ended: int}
     */
    public function sweep(bool $endOnly = false): array
    {
        $today = Dates::today();
        $reminded = $endOnly ? 0 : $this->remind($today);
        $ended = 0;
        Subscription::whereNotNull('canceled_at')->whereIn('status', ['active', 'overdue'])->whereDate('ends_at', '<', $today)->pluck('id')
            ->each(function (int $id) use (&$ended) {
                $ended += $this->end($id) ? 1 : 0;
            });

        return ['reminded' => $reminded, 'ended' => $ended];
    }

    protected function remind(string $today): int
    {
        Subscription::whereNotNull('canceled_at')->whereIn('status', ['active', 'overdue'])->whereNotNull('asaas_subscription_id')
            ->whereDate('ends_at', '>=', $today)->pluck('id')
            ->each(fn (int $id) => $this->cleanup($id));

        $startOfToday = Carbon::createFromFormat('Y-m-d', $today, Dates::tz())->startOfDay()->utc();
        $reminded = 0;
        Subscription::whereNotNull('canceled_at')->whereIn('status', ['active', 'overdue'])->whereNull('ending_reminded_at')
            ->whereDate('ends_at', '>=', $today)
            ->whereDate('ends_at', '<=', Carbon::parse($today)->addDays(self::REMIND_DAYS - 1)->toDateString())
            ->where('canceled_at', '<', $startOfToday)
            ->with(['account', 'plan'])->get()
            ->each(function (Subscription $sub) use (&$reminded) {
                // Marcado antes do aviso: uma vez por cancelamento, mesmo que o e-mail falhe.
                $sub->update(['ending_reminded_at' => now()]);
                if ($sub->account) {
                    app(AccountAlerts::class)->planEnding($sub->account, $sub, $this->fallbackPlan($sub));
                    $reminded++;
                }
            });

        return $reminded;
    }

    /**
     * Fim do plano cancelado: a assinatura passa a cancelada (e sai do Asaas, onde estava inativa) e a conta vai para o
     * plano gratuito ou para de enviar até contratar (a conta da operação nunca para). Conta que já mudou de plano
     * (o Superadmin, por exemplo) só tem a assinatura encerrada.
     */
    public function end(int $subscriptionId): bool
    {
        $accountId = (int) Subscription::whereKey($subscriptionId)->value('account_id');
        if (! app(BillingService::class)->confirmOrder($accountId)) {
            return false;
        }
        $result = DB::transaction(function () use ($subscriptionId, $accountId) {
            Account::lockForBilling($accountId);
            $sub = Subscription::find($subscriptionId);
            if (! $sub || ! $sub->canceledButActive() || ! $sub->ends_at || $sub->ends_at->toDateString() >= Dates::today()) {
                return null;
            }
            $sub->update(['status' => 'canceled']);
            $account = Account::query()->find($sub->account_id);
            if (! $account || (int) $account->plan_id !== (int) $sub->plan_id) {
                return [$sub, $account, null, false];
            }
            $fallback = $this->fallbackPlan($sub);
            if ($fallback?->usage_based) {
                app(UsagePlan::class)->start($account, $fallback);
            } elseif ($fallback) {
                $account->update(['plan_id' => $fallback->id]);
            } elseif (! $account->operatorAccount()) {
                $account->suspendAwaitingPlan('canceled');
            }

            return [$sub, $account, $fallback, true];
        });
        if (! $result) {
            return false;
        }
        [$sub, $account, $fallback, $applied] = $result;
        app(BillingService::class)->removeLater($sub);
        if ($account && $applied) {
            $plan = $sub->plan;
            ActivityLog::record('plan_ended', $account, ['plan' => $plan?->name, 'until' => $sub->ends_at?->toDateString(), 'fallback' => $fallback?->name],
                'Plano cancelado '.$plan?->name.' encerrado no fim do período pago: '.($fallback ? 'a conta foi para o plano '.$fallback->name : 'envios parados até contratar um plano'), true);
            SendPlanEndNotice::morning('planEnded', $account, $sub, $fallback);
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($account, 'cancelamento', 'sub:'.$sub->id));
        }

        return true;
    }
}
