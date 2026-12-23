<?php

namespace App\Services\Billing;

use App\Jobs\CancelAsaasPayment;
use App\Jobs\CancelAsaasSubscription;
use App\Jobs\SendOverdueNotice;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageInvoice;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use App\Support\TaxId;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Assinaturas e cobranças. Quando o Asaas está configurado, espelha as operações lá;
 * sem ele, funciona localmente (cobranças registradas manualmente).
 */
class BillingService
{
    /** Evento do webhook → status local (eventos fora da lista usam o status da cobrança no Asaas). */
    public const EVENT_STATUS = [
        'PAYMENT_RECEIVED' => 'received',
        'PAYMENT_CONFIRMED' => 'received',
        'PAYMENT_OVERDUE' => 'overdue',
        'PAYMENT_DELETED' => 'canceled',
        'PAYMENT_REFUNDED' => 'refunded',
        'PAYMENT_RECEIVED_IN_CASH_UNDONE' => 'pending',
    ];

    /** Status da cobrança no Asaas → status local (os demais, como estorno em andamento ou contestação, não mudam o local). */
    public const REMOTE_STATUS = [
        'PENDING' => 'pending',
        'AWAITING_RISK_ANALYSIS' => 'pending',
        'RECEIVED' => 'received',
        'CONFIRMED' => 'received',
        'RECEIVED_IN_CASH' => 'received',
        'DUNNING_RECEIVED' => 'received',
        'OVERDUE' => 'overdue',
        'DUNNING_REQUESTED' => 'overdue',
        'REFUNDED' => 'refunded',
        'DELETED' => 'canceled',
    ];

    /** Contestação da compra no cartão: a cobrança segue paga aqui até o banco decidir, e a equipe é avisada. */
    protected const DISPUTED = ['CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE'];

    /** Chave em accounts.settings que marca os envios parados por atraso (só ela é desfeita sozinha ao quitar). */
    public const SUSPENSION_MARK = 'billing_suspended_at';

    public function __construct(protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    public function ensureCustomer(Account $account): ?string
    {
        if (! $this->asaas->configured()) {
            return null;
        }
        if ($account->asaas_customer_id) {
            return $account->asaas_customer_id;
        }
        $customer = $this->asaas->createCustomer(self::customerData($account) + ['externalReference' => (string) $account->id]);
        $id = $this->remoteId($customer);
        $account->update(['asaas_customer_id' => $id]);

        return $id;
    }

    /**
     * Leva os dados atuais da conta ao cliente do Asaas: as cobranças saem no nome e no documento dele e chegam ao e-mail
     * dele. Trocados na conta, vão pela fila (SyncAsaasCustomer); na página de pagamento, na hora, porque sem o documento o
     * Asaas não gera a cobrança.
     *
     * @throws AsaasRequestException
     */
    public function syncCustomer(Account $account): void
    {
        if ($account->asaas_customer_id && $this->asaas->configured()) {
            $this->asaas->updateCustomer($account->asaas_customer_id, self::customerData($account));
        }
    }

    /** @return array<string, string> só o que está preenchido: campo vazio aqui não apaga o de lá */
    protected static function customerData(Account $account): array
    {
        return array_filter(['name' => $account->name, 'cpfCnpj' => TaxId::normalize($account->document), 'email' => $account->email]);
    }

    /**
     * Cria ou troca a assinatura da conta para o plano informado (Superadmin › Cobranças). A que tem cobrança nasce como
     * pedido e só entra em vigor, no lugar da anterior, depois que o Asaas confirma. Recusada, nada muda; sem resposta, ela
     * fica como pedido e é conferida pela referência antes de criar outra.
     *
     * @throws RuntimeException com a mensagem para a equipe
     */
    public function subscribe(Account $account, Plan $plan, array $opts = []): Subscription
    {
        if ($plan->usage_based) {
            throw new RuntimeException('O Pague pelo uso é ativado pelo próprio cliente, em Plano e cobrança, com o cartão dele.');
        }

        return $this->locked($account, fn () => $this->defineSubscription($account->refresh(), $plan, $opts),
            'Há outra cobrança desta conta sendo gerada. Aguarde um instante e confira em Cobranças antes de tentar de novo.');
    }

    protected function defineSubscription(Account $account, Plan $plan, array $opts): Subscription
    {
        $courtesy = (bool) ($opts['courtesy'] ?? false);
        $discount = (float) ($opts['discount'] ?? 0);
        $billingType = $opts['billing_type'] ?? 'UNDEFINED';
        $nextDue = $opts['next_due_date'] ?? Carbon::parse(Dates::today())->addDays(7)->toDateString();
        $value = (float) $plan->price;
        $charge = ! $courtesy && $value - $discount > 0 && $this->asaas->configured();
        // Pedido em aberto da conta: o cliente pode ter acabado de pagar, ou ele é a tentativa anterior daqui, sem resposta.
        if ($pending = $account->pendingSubscription()->first()) {
            $known = $this->confirmPending($pending);
            if (in_array($pending->status, ['active', 'overdue'], true)) {
                throw new RuntimeException('O pedido do plano '.$pending->plan?->name.' acabou de ser pago e já está ativo. Confira a conta antes de trocar.');
            }
            if (! $known && $charge) {
                throw new RuntimeException(self::NO_ANSWER);
            }
        }
        // Cliente antes de mexer no banco: se falhar, nada local foi alterado.
        $customer = $charge ? $this->ensureCustomer($account) : null;
        $sub = $account->subscription()->create([
            'plan_id' => $plan->id,
            'status' => $charge ? 'pending' : ($courtesy ? 'courtesy' : 'active'),
            'value' => $value,
            'discount' => $discount,
            'courtesy' => $courtesy,
            'billing_type' => $billingType,
            'next_due_date' => $nextDue,
        ]);
        if ($charge) {
            try {
                $this->createRemote($sub, [
                    'customer' => $customer,
                    'billingType' => $billingType,
                    'value' => round($value - $discount, 2),
                    'nextDueDate' => $nextDue,
                    'cycle' => $plan->cycle === 'yearly' ? 'YEARLY' : 'MONTHLY',
                    'description' => "Plano {$plan->name}",
                ]);
            } catch (AsaasUncertainException) {
                throw new RuntimeException(self::NO_ANSWER);
            }
        }
        DB::transaction(function () use ($account, $plan, $sub, $pending, $charge, $courtesy) {
            Account::lockForBilling($account->id);
            if ($charge) {
                $sub->update(['status' => 'active']);
            }
            $account->update(['plan_id' => $plan->id]);
            // O pedido em aberto e a assinatura anterior (e qualquer outra em vigor: uma por conta) só saem depois que a nova
            // foi aceita: se o Asaas recusar, tudo continua como estava, aqui e lá.
            if ($pending?->refresh()->status === 'pending') {
                $this->dropOrder($pending);
                $this->removeLater($pending);
            }
            $this->retireOthers($account, $sub);
            // Conta suspensa aguardando um plano (fim do período grátis ou do teste): plano pago ou cortesia reativa. Com o
            // plano gratuito de entrada, não: ele vale só no cadastro.
            if (($courtesy || $plan->effectivePrice() > 0) && $account->reactivateWithPlan()) {
                ActivityLog::record('reactivated_plan', $account, ['plan' => $plan->name], 'Reativada com o plano '.$plan->name);
            }
        });

        return $sub;
    }

    /** Resposta à equipe quando o Asaas não respondeu e não dá para saber se a cobrança foi criada. */
    public const NO_ANSWER = 'Não tivemos resposta do Asaas. Confira em Cobranças antes de tentar de novo.';

    /**
     * Uma operação de cobrança da conta por vez: o segundo clique, a outra aba ou a equipe esperam a primeira terminar.
     * 150 s cobrem a chamada do cartão (60 s), a criação do cliente e as conferências antes dela.
     */
    protected function locked(Account $account, \Closure $fn, string $busy): mixed
    {
        try {
            return Cache::lock(self::CHECKOUT_LOCK.$account->id, 150)->block((int) config('services.asaas.checkout_lock_wait', 10), $fn);
        } catch (LockTimeoutException) {
            throw new RuntimeException($busy);
        }
    }

    /**
     * Cria no Asaas a assinatura do pedido, com a referência "sub:ID", e grava o id. Recusada, o pedido sai. Sem resposta,
     * ela pode ter sido criada: procura na hora e, sem achar, o pedido fica para ser conferido (reconcile).
     *
     * @throws AsaasUncertainException não se sabe se ela foi criada
     */
    protected function createRemote(Subscription $sub, array $payload): void
    {
        $payload['externalReference'] = 'sub:'.$sub->id;
        try {
            $remote = isset($payload['creditCard']) ? $this->asaas->createCardSubscription($payload) : $this->asaas->createSubscription($payload);
        } catch (AsaasUncertainException $e) {
            if (rescue(fn () => $this->linkRemote($sub), false, false)) {
                return;
            }
            throw $e;
        } catch (\Throwable $e) {
            $sub->delete();
            throw $e;
        }
        // Só o id: o token do cartão que o Asaas devolve é descartado.
        $sub->update(['asaas_subscription_id' => $remote['id']]);
    }

    /**
     * A assinatura tem o id do Asaas? Sem ele (a resposta da criação se perdeu), procura lá pela referência "sub:ID" no
     * cliente da conta e grava.
     *
     * @throws AsaasRequestException sem resposta: não dá para saber
     */
    public function linkRemote(Subscription $sub): bool
    {
        $sub->refresh();
        $customer = $sub->account?->asaas_customer_id;
        if ($sub->asaas_subscription_id || ! $customer || ! $this->asaas->configured()) {
            return (bool) $sub->asaas_subscription_id;
        }
        $remote = $this->asaas->subscriptionsByReference($customer, 'sub:'.$sub->id)->first();
        if ($remote) {
            $sub->update(['asaas_subscription_id' => $remote['id']]);
        }

        return $remote !== null;
    }

    /**
     * Uma assinatura em vigor por conta: as outras (a anterior ou uma duplicada que tenha sobrado) são canceladas aqui e,
     * pela fila, no Asaas. Pedidos pendentes seguem com cancelPending.
     */
    protected function retireOthers(Account $account, Subscription $keep): void
    {
        Subscription::where('account_id', $account->id)->whereKeyNot($keep->id)->whereNotIn('status', ['pending', 'canceled'])->get()
            ->each(function (Subscription $other) {
                $other->update(['status' => 'canceled']);
                $this->removeLater($other);
            });
    }

    /**
     * Tira a assinatura ou a cobrança do Asaas pela fila, que tenta de novo até ele confirmar e, com a integração desligada,
     * espera ela voltar. Uma falha aqui nunca desfaz o pagamento ou a troca que chamou: a próxima cobrança da assinatura a tira
     * (stopStray).
     */
    public function removeLater(Subscription|Payment $gone): void
    {
        $customer = $gone->account?->asaas_customer_id;
        $job = $gone instanceof Payment ? CancelAsaasPayment::of($gone, $customer) : CancelAsaasSubscription::of($gone, $customer);
        if ($job) {
            rescue(fn () => Bus::dispatch($job));
        }
    }

    /**
     * Assinatura cancelada aqui sai do Asaas: na hora e, se ele não confirmar ou a integração estiver desligada, pela fila, que
     * continua tentando. Devolve se ela já saiu.
     */
    public function cancelRemote(Subscription $sub): bool
    {
        $job = CancelAsaasSubscription::of($sub, $sub->account?->asaas_customer_id);
        try {
            $job?->handle($this->asaas);
        } catch (\Throwable $e) {
            report($e);
            $this->removeLater($sub);

            return false;
        }

        return true;
    }

    /** Formas de pagamento da contratação online (página de pagamento do app). */
    public const CHECKOUT_TYPES = ['CREDIT_CARD', 'PIX', 'BOLETO'];

    /**
     * Contratação online (Configurações › Plano e cobrança › pagamento): cria a assinatura no Asaas como pedido
     * "pendente", com a 1ª cobrança vencendo hoje, na forma escolhida na página de pagamento do app:
     * - PIX / BOLETO: o app mostra o QR Code ou a linha digitável da 1ª cobrança (pixFor / boletoFor);
     * - CREDIT_CARD: dados do cartão e do titular vão direto ao Asaas nesta chamada (sem tokenização) e nunca são
     *   gravados aqui nem o token devolvido pelo Asaas. O Asaas valida o cartão e já cobra a 1ª mensalidade.
     * O plano da conta só muda quando essa cobrança é paga (activatePending); até lá a assinatura atual continua
     * valendo. Sem Asaas configurado não há contratação online (não haveria como cobrar).
     *
     * Cupom de desconto (Coupons): conferido antes de mexer em qualquer coisa e de novo, sob a trava do cupom, na hora de
     * criar o pedido (o limite de usos conta os pedidos de outras contas aguardando pagamento). Ele incide sobre o preço já
     * com o desconto do plano, fica gravado no pedido (coupon_id, coupon_discount) e o uso só conta quando o pagamento é
     * confirmado (activatePending).
     *
     * Um pedido por conta de cada vez: tudo roda sob a trava `checkout:ID da conta`, então dois envios simultâneos (clique
     * duplo, duas abas) não criam dois pedidos nem duas assinaturas no Asaas; o segundo espera o primeiro e reaproveita o
     * Pix/boleto dele (ou o substitui), ou recebe "aguarde" se o primeiro ainda não terminou.
     *
     * @param  array{creditCard: array<string, string>, creditCardHolderInfo: array<string, string>}|null  $card
     * @param  float|null  $shown  o valor que a pessoa viu e confirmou: se não for mais o do plano, nada é feito
     * @return array{0: Subscription, 1: Payment|null} o pedido e a 1ª cobrança (null se o Asaas ainda não a gerou:
     *                                                 chega pelo webhook)
     *
     * @throws AsaasUncertainException sem resposta do Asaas: o pedido fica aguardando conferência (reconcile)
     * @throws OrderPaidException o pedido anterior já tinha sido pago: o plano dele está ativo e nada mais foi cobrado
     * @throws PriceChangedException o preço mudou com a página de pagamento aberta
     * @throws CouponException cupom que não pode ser usado (mensagem para a pessoa)
     */
    public function checkout(Account $account, Plan $plan, string $billingType = 'UNDEFINED', ?array $card = null, ?string $remoteIp = null, ?string $couponCode = null, ?array $origin = null, ?float $shown = null): array
    {
        // Relida dentro da trava: o cliente do Asaas (e o documento) pode ter sido gravado pelo envio anterior.
        return $this->locked($account, fn () => $this->createOrder($account->refresh(), $plan, $billingType, $card, $remoteIp, $couponCode, $origin, $shown),
            'Estamos gerando a cobrança do pedido anterior. Aguarde um instante e confira em Plano e cobrança antes de tentar de novo.');
    }

    /** Trava das cobranças por conta (locked). */
    public const CHECKOUT_LOCK = 'checkout:';

    /** @return array{0: Subscription, 1: Payment|null} */
    protected function createOrder(Account $account, Plan $plan, string $billingType, ?array $card, ?string $remoteIp, ?string $couponCode, ?array $origin, ?float $shown): array
    {
        if (! $this->asaas->configured()) {
            throw new RuntimeException('A contratação online está indisponível no momento. Fale com o suporte.');
        }
        if (! $plan->selfServiceAvailable()) {
            throw new RuntimeException('Este plano não está disponível para contratação online.');
        }
        if (! in_array($billingType, [...self::CHECKOUT_TYPES, 'UNDEFINED'], true)) {
            throw new RuntimeException('Forma de pagamento inválida.');
        }
        if ($billingType === 'CREDIT_CARD' && (! $card || ! $remoteIp)) {
            throw new RuntimeException('Informe os dados do cartão.');
        }
        // Consultas novas (não a relação já carregada): o pedido pode ter mudado desde que a conta foi lida. No teste grátis
        // do plano, contratar o mesmo plano é justamente o que encerra o teste.
        $current = $account->subscription()->first();
        if ((int) $account->plan_id === (int) $plan->id && $current && ! in_array($current->status, ['canceled', 'trial'], true)) {
            throw new RuntimeException('Sua conta já está neste plano.');
        }
        // O plano menor não se paga agora. O pedido dele feito antes desta regra (23/12/2026) ainda pode ser pago.
        if (app(PlanChange::class)->available($account, $plan) && (int) $account->pendingSubscription()->first()?->plan_id !== (int) $plan->id) {
            throw new RuntimeException('O plano '.$plan->name.' é menor que o seu: ele começa no próximo vencimento, sem pagar nada agora. Escolha-o em Plano e cobrança para confirmar.');
        }
        if (! TaxId::valid($account->document)) {
            throw new RuntimeException('Informe o CPF ou CNPJ da conta para gerar a cobrança.');
        }
        // Cupom: conferido antes de substituir um pedido em aberto (recusado, nada muda). A conferência final é na trava.
        $coupon = trim((string) $couponCode) !== '' ? app(Coupons::class)->check((string) $couponCode, $account, $plan) : null;
        $quote = Coupons::quote($plan, $coupon);
        if ($shown !== null && abs($shown - $quote['value']) >= 0.005) {
            throw new PriceChangedException($quote['value'], $coupon !== null);
        }
        if ($pending = $account->pendingSubscription()->first()) {
            // O que ficou sem resposta do Asaas é conferido antes de tudo.
            $checked = ! $pending->asaas_subscription_id;
            if ($checked) {
                $this->replaceable($pending);
            }
            // Mesmo plano, mesma forma (Pix ou boleto), mesmo cupom e mesmo valor (o desconto do plano pode ter mudado) com
            // cobrança em aberto: reaproveita em vez de gerar outra. O pedido já vencido há dias dá lugar a um novo.
            if ($pending->status === 'pending' && ! self::expired($pending) && $billingType !== 'CREDIT_CARD' && (int) $pending->plan_id === (int) $plan->id && $pending->billing_type === $billingType
                && (int) $pending->coupon_id === (int) $coupon?->id && abs($pending->effectiveValue() - $quote['value']) < 0.005) {
                $open = $this->firstPayment($pending);
                if ($open && in_array($open->status, ['pending', 'overdue'], true)) {
                    return [$pending, $open];
                }
            }
            if (! $checked) {
                $this->replaceable($pending);
            }
            // Um pedido em aberto por vez: trocar de plano, de ciclo ou de forma antes de pagar substitui o anterior.
            if ($pending->status === 'pending' && $this->cancelPending($pending) === null) {
                $this->replaceable($pending);
            }
        }

        $customer = $this->ensureCustomer($account);
        // Desconto do plano (Superadmin › Planos) e do cupom: a assinatura guarda o preço de tabela, o desconto total e a
        // parte do cupom, e o Asaas recebe o valor final, que vale em todas as renovações.
        $list = $quote['list'];
        $discount = $quote['discount'];
        $value = $quote['value'];
        $due = self::firstDue($billingType);
        $order = [
            'account_id' => $account->id,
            'plan_id' => $plan->id,
            'status' => 'pending',
            'value' => $list,
            'discount' => $discount,
            'coupon_id' => $coupon?->id,
            'coupon_discount' => $quote['coupon_discount'],
            'courtesy' => false,
            'billing_type' => $billingType,
            'next_due_date' => $due,
            // De onde veio a contratação (o link /contratar/{plano} com campanha), para atribuir a compra.
            'origin' => $origin,
        ];
        $sub = $coupon ? $this->createWithCoupon($coupon, $account, $plan, $order) : Subscription::create($order);
        $notes = array_filter([
            $quote['plan_discount'] > 0 ? "{$plan->discount_pct}% de desconto" : null,
            $coupon ? "cupom {$coupon->code} de {$coupon->discount_pct}%" : null,
        ]);
        try {
            $this->createRemote($sub, [
                'customer' => $customer,
                'billingType' => $billingType,
                'value' => $value,
                'nextDueDate' => $due,
                'cycle' => $plan->cycle === 'yearly' ? 'YEARLY' : 'MONTHLY',
                'description' => "Plano {$plan->name}".($notes ? ' ('.implode(', ', $notes).')' : ''),
            ] + ($card && $billingType === 'CREDIT_CARD' ? ['creditCard' => $card['creditCard'], 'creditCardHolderInfo' => $card['creditCardHolderInfo'], 'remoteIp' => $remoteIp] : []));
        } catch (AsaasUncertainException $e) {
            ActivityLog::record('checkout_uncertain', $account, ['plan' => $plan->name, 'value' => $value], 'Contratação online sem resposta do Asaas (conferindo): '.$plan->name);
            throw $e;
        }
        ActivityLog::record('checkout_started', $account, array_filter(['plan' => $plan->name, 'value' => $value, 'billing_type' => $billingType, 'coupon' => $coupon?->code]),
            'Contratação online iniciada: '.$plan->name.($coupon ? ' (cupom '.$coupon->code.')' : ''));
        ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($account, 'checkout_iniciado', 'sub:'.$sub->id, ConversionTracker::cents($value)));

        return [$sub, $this->firstPayment($sub)];
    }

    /**
     * Cria o pedido com cupom sob a trava do cupom, conferindo de novo (o limite de usos conta os pedidos de outras contas
     * aguardando pagamento): dois pedidos ao mesmo tempo não passam do limite. A chamada ao Asaas fica fora da trava.
     *
     * @throws CouponException
     */
    protected function createWithCoupon(Coupon $coupon, Account $account, Plan $plan, array $order): Subscription
    {
        try {
            return Cache::lock('coupon:'.$coupon->id, 10)->block(5, function () use ($coupon, $account, $plan, $order) {
                app(Coupons::class)->check(Coupon::query()->find($coupon->id) ?? $coupon, $account, $plan);

                return Subscription::create($order);
            });
        } catch (LockTimeoutException) {
            throw new RuntimeException('Muitas contratações com este cupom agora. Tente de novo em instantes.');
        }
    }

    /**
     * O pedido em aberto pode dar lugar a outro? Confere no Asaas antes, em qualquer forma: o Pix ou o boleto pode já ter
     * sido pago com o webhook atrasado, e aí o plano dele é ativado e nada mais é cobrado.
     *
     * @throws OrderPaidException ele já foi pago
     * @throws RuntimeException com o motivo para a pessoa
     */
    protected function replaceable(Subscription $pending): void
    {
        $known = $this->confirmPending($pending);
        if (in_array($pending->status, ['active', 'overdue'], true)) {
            throw new OrderPaidException($pending);
        }
        if ($pending->status === 'pending' && ! $known) {
            throw new RuntimeException($pending->asaas_subscription_id
                ? 'Não conseguimos conferir agora se o pedido anterior já foi pago. Tente de novo em alguns minutos: nada é cobrado duas vezes.'
                : self::waiting($pending));
        }
        if ($pending->billing_type === 'CREDIT_CARD' && self::cardInReview($pending, $this->firstPayment($pending))) {
            throw new RuntimeException('O pagamento no cartão ainda está sendo confirmado pela operadora. Aguarde alguns minutos antes de tentar de novo.');
        }
    }

    /** Minutos em que a operadora ainda pode aprovar a cobrança no cartão. */
    public const CARD_MINUTES = 10;

    /** O pedido no cartão, com a 1ª cobrança dele, ainda está com a operadora: trocar agora cancelaria uma que vai ser aprovada. */
    public static function cardInReview(Subscription $order, ?Payment $first): bool
    {
        return $order->status === 'pending' && $order->billing_type === 'CREDIT_CARD' && $first?->status === 'pending' && $order->created_at?->gt(now()->subMinutes(self::CARD_MINUTES));
    }

    /**
     * 1ª cobrança do pedido (a mais antiga que não foi cancelada). Sem ela aqui, ou com `$refresh`, espelha antes as do Asaas.
     * Falta de rede não impede nada: devolve o que houver aqui.
     */
    public function firstPayment(Subscription $sub, bool $refresh = false): ?Payment
    {
        $local = fn () => $sub->payments()->where('status', '<>', 'canceled')->orderBy('due_date')->orderBy('id')->first();
        if (! $refresh && ($payment = $local())) {
            return $payment;
        }
        $this->syncPayments($sub);

        return $local();
    }

    /**
     * Espelha aqui as cobranças da assinatura no Asaas, com tudo o que elas mudam: o webhook pode ainda não ter chegado, e a
     * que já foi paga ativa o plano. Devolve se deu para saber.
     */
    protected function syncPayments(Subscription $sub): bool
    {
        if (! $sub->asaas_subscription_id || ! $this->asaas->configured()) {
            return false;
        }
        try {
            $list = $this->asaas->subscriptionPayments($sub->asaas_subscription_id)['data'] ?? [];
        } catch (\Throwable $e) {
            // Ela não existe mais lá: não há cobrança nenhuma a espelhar, e não adianta esperar por outra resposta.
            return $e instanceof AsaasRequestException && $e->status === 404;
        }
        // As pagas por último: é o pagamento que ativa o plano, e as mensalidades que venceram antes dele precisam já estar aqui
        // para saírem junto, em vez de virarem dívida.
        $list = collect(is_array($list) ? $list : [])->filter(fn ($data) => is_array($data))
            ->sortBy(fn (array $data) => (self::REMOTE_STATUS[self::text($data, 'status')] ?? null) === 'received');
        try {
            foreach ($list as $data) {
                $this->handleWebhook(['event' => 'PAYMENT_CREATED', 'payment' => $data + ['subscription' => $sub->asaas_subscription_id]]);
            }
        } catch (\Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }

    /** Link da página de pagamento do Asaas da cobrança em aberto do pedido (pedidos antigos, "cliente escolhe"). */
    public function firstInvoiceUrl(Subscription $sub): ?string
    {
        $payment = $this->firstPayment($sub);

        return $payment && in_array($payment->status, ['pending', 'overdue'], true) ? $payment->invoice_url : null;
    }

    /**
     * Atualiza o pedido pendente a partir do Asaas (chamado pela página de pagamento enquanto espera): no máximo a cada
     * 15 s por pedido, para funcionar mesmo sem o webhook (ou com ele atrasado).
     */
    public function refreshPending(Subscription $sub): void
    {
        if ($sub->status !== 'pending') {
            return;
        }
        if (! $sub->asaas_subscription_id) {
            $this->reconcile($sub);

            return;
        }
        if (Cache::add('asaas-refresh:'.$sub->id, 1, 15)) {
            $this->firstPayment($sub, true);
        }
    }

    /** Minutos até aceitar que um pedido sem resposta não chegou ao Asaas, quando ele diz que não o conhece. */
    public const CONFIRM_MINUTES = 3;

    /**
     * Pedido que ficou sem resposta do Asaas (sem id remoto): procura a assinatura lá pela referência. Achou → grava o id e
     * espelha a cobrança (que pode ativar o plano). Não achou alguns minutos depois → o pedido não chegou ao Asaas e é
     * descartado (nada foi cobrado). Sem resposta de novo, espera.
     */
    public function reconcile(Subscription $sub): void
    {
        if ($sub->status !== 'pending' || $sub->asaas_subscription_id || ! $this->asaas->configured()) {
            return;
        }
        try {
            $found = $this->linkRemote($sub);
        } catch (\Throwable) {
            return;
        }
        if ($found) {
            $this->syncPayments($sub);
        } elseif ($sub->created_at?->lt(now()->subMinutes(self::CONFIRM_MINUTES))) {
            $sub->update(['status' => 'canceled']);
        }
    }

    /**
     * Confere no Asaas o pedido em aberto antes de mexer nele: acha o que ficou sem resposta e espelha as cobranças, o que o
     * ativa se ele já foi pago (o webhook pode estar atrasado). Devolve se deu para saber.
     */
    public function confirmPending(Subscription $pending): bool
    {
        if (! $this->asaas->configured()) {
            return true;
        }
        if (! $pending->asaas_subscription_id) {
            $this->reconcile($pending);
            if ($pending->refresh()->status !== 'pending' || ! $pending->asaas_subscription_id) {
                return $pending->status !== 'pending';
            }
        }
        $known = $this->syncPayments($pending);
        $pending->refresh();

        return $known;
    }

    /**
     * Antes de uma rotina suspender a conta por falta de plano: o pedido em aberto pode já ter sido pago, com o aviso do Asaas
     * perdido, e aí ele entra em vigor. Devolve se deu para saber; senão, a rotina tenta de novo no dia seguinte.
     */
    public function confirmOrder(int $accountId): bool
    {
        $order = Subscription::where('account_id', $accountId)->where('status', 'pending')->latest('id')->first();

        return ! $order || ($this->asaas->configured() && $this->confirmPending($order));
    }

    /** Dias, depois do vencimento da 1ª cobrança, até o pedido não pago sair. */
    public const ORDER_DAYS = 7;

    /** Pedido que já devia ter saído: não é mais reaproveitado, e a rotina o cancela (sweepOrders). */
    public static function expired(Subscription $order): bool
    {
        return $order->status === 'pending' && ($order->next_due_date ?? $order->created_at)->toDateString() < self::expiryLimit();
    }

    protected static function expiryLimit(): string
    {
        return Carbon::parse(Dates::today())->subDays(self::ORDER_DAYS)->toDateString();
    }

    /**
     * Rotina de hora em hora (billing:pending-orders). O que ficou sem resposta do Asaas é conferido de novo, e também o pedido
     * vencido e o da conta suspensa: se já foi pago, com o aviso perdido, o plano entra em vigor. O que venceu há mais de
     * ORDER_DAYS sai, aqui e lá: a assinatura dele geraria uma cobrança por mês de um plano que a pessoa nunca teve. Sem resposta
     * do Asaas, fica para a próxima vez.
     *
     * @return array{found: int, expired: int}
     */
    public function sweepOrders(): array
    {
        $done = ['found' => 0, 'expired' => 0];
        if (! $this->asaas->configured()) {
            return $done;
        }
        Subscription::where('status', 'pending')->where(fn ($q) => $q->whereNull('asaas_subscription_id')->orWhereNull('next_due_date')->orWhereDate('next_due_date', '<', Dates::today())
            ->orWhereHas('account', fn ($a) => $a->where('status', 'suspended')))
            ->orderBy('id')->get()->each(function (Subscription $order) use (&$done) {
                rescue(function () use ($order, &$done) {
                    $unanswered = ! $order->asaas_subscription_id;
                    $known = $this->confirmPending($order);
                    $done['found'] += $unanswered && $order->asaas_subscription_id ? 1 : 0;
                    if ($known && self::expired($order) && $this->cancelPending($order) !== null) {
                        ActivityLog::record('checkout_expired', $order->account, ['plan' => $order->plan?->name], 'Pedido do plano '.$order->plan?->name.' cancelado: a cobrança venceu e não foi paga em '.self::ORDER_DAYS.' dias', true);
                        $done['expired']++;
                    }
                });
            });
        Payment::unconfirmed()->orderBy('id')->get()->each(function (Payment $payment) use (&$done) {
            $done['found'] += rescue(fn () => $this->linkPayment($payment), false, false) ? 1 : 0;
        });

        return $done;
    }

    /** Por que ainda não dá para trocar nem cancelar um pedido que ficou sem resposta do Asaas. */
    public static function waiting(Subscription $pending): string
    {
        return $pending->billing_type === 'CREDIT_CARD'
            ? 'Ainda estamos confirmando o pagamento no cartão com a operadora. Aguarde um minuto e tente de novo.'
            : 'O sistema de pagamentos ainda não respondeu ao seu pedido. Aguarde um minuto e tente de novo: nada é cobrado duas vezes.';
    }

    /** QR Code Pix da cobrança (imagem PNG em base64, copia e cola e validade); null se o Asaas não responder. */
    public function pixFor(Payment $payment): ?array
    {
        if (! $payment->asaas_payment_id || ! $this->asaas->configured()) {
            return null;
        }
        $key = 'asaas-pix:'.$payment->asaas_payment_id.':'.$payment->value.':'.$payment->due_date?->toDateString();
        if ($cached = Cache::get($key)) {
            return $cached;
        }
        try {
            $qr = $this->asaas->pixQrCode($payment->asaas_payment_id);
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($qr['payload'] ?? null) || $qr['payload'] === '') {
            return null;
        }
        $data = [
            'image' => is_string($qr['encodedImage'] ?? null) ? $qr['encodedImage'] : null,
            'payload' => $qr['payload'],
            'expires_at' => is_string($qr['expirationDate'] ?? null) ? $qr['expirationDate'] : null,
        ];
        Cache::put($key, $data, 600);

        return $data;
    }

    /** Linha digitável e PDF do boleto da cobrança; null se o Asaas não responder. */
    public function boletoFor(Payment $payment): ?array
    {
        if (! $payment->asaas_payment_id || ! $this->asaas->configured()) {
            return null;
        }
        $key = 'asaas-boleto:'.$payment->asaas_payment_id.':'.$payment->value.':'.$payment->due_date?->toDateString();
        if ($cached = Cache::get($key)) {
            return $cached;
        }
        try {
            $line = $this->asaas->identificationField($payment->asaas_payment_id);
            $remote = $this->asaas->getPayment($payment->asaas_payment_id);
        } catch (\Throwable) {
            return null;
        }
        if (! is_string($line['identificationField'] ?? null) || $line['identificationField'] === '') {
            return null;
        }
        $data = [
            'line' => $line['identificationField'],
            'pdf_url' => is_string($remote['bankSlipUrl'] ?? null) ? $remote['bankSlipUrl'] : null,
        ];
        Cache::put($key, $data, 3600);

        return $data;
    }

    /**
     * Desiste do pedido em aberto, com as cobranças dele, aqui e no Asaas. Devolve se o Asaas já confirmou (false: a fila
     * continua tentando), ou null se o pedido não estava mais em aberto: pago nesse instante, ele já vale.
     */
    public function cancelPending(Subscription $sub): ?bool
    {
        $canceled = DB::transaction(function () use ($sub) {
            Account::lockForBilling($sub->account_id);
            if ($sub->refresh()->status !== 'pending') {
                return false;
            }
            $this->dropOrder($sub);

            return true;
        });

        return $canceled ? $this->cancelRemote($sub) : null;
    }

    protected function dropOrder(Subscription $sub): void
    {
        $sub->update(['status' => 'canceled']);
        $sub->payments()->whereIn('status', ['pending', 'overdue'])->update(['status' => 'canceled']);
    }

    /**
     * O que acompanha um pagamento sem poder impedi-lo (aviso, medição, cupom, indicação): num ponto de retorno próprio, uma
     * falha vai para o log e o pagamento segue. A consulta no fim acha também a falha que o próprio serviço engoliu: no
     * PostgreSQL, sem voltar ao ponto de retorno, ela desfaria a transação inteira.
     */
    protected function aside(\Closure $fn): void
    {
        rescue(fn () => DB::transaction(function () use ($fn) {
            $fn();
            DB::select('select 1');
        }));
    }

    /**
     * Grava a situação nova da cobrança e tudo o que ela muda (pedido ativado, assinatura e conta em dia ou em atraso,
     * avisos, medição e indicação), dentro da transação de quem chamou: ou vale inteiro, ou a próxima entrega do Asaas refaz.
     * Repetido, não muda nada; a cobrança já paga cujo pedido não chegou a ser ativado é terminada aqui.
     */
    protected function settlePayment(Payment $payment, string $to, array $changes = [], bool $stray = false): void
    {
        $from = $payment->status;
        $changed = $to !== $from;
        $payment->fill($changes);
        // Pagamento do que a conta não devia: pedido trocado ou cancelado, plano já encerrado, cobrança cancelada.
        $owed = ! $stray && in_array($from, ['pending', 'overdue'], true) && ($payment->isOneOff() || $payment->isOwed());
        $payment->fill(['status' => $to])->save();
        // A fatura do uso é uma avulsa: a situação dela muda junto, ou nada muda.
        if ($changed && $payment->isOneOff() && UsageBilling::installed()) {
            UsageInvoice::follow($payment);
        }
        $order = $to === 'received' ? $this->activatePending($payment, $changed) : null;
        if ($changed || $order) {
            $this->aside(fn () => $this->trackPayment($payment, $to));
        }
        if ($changed && $to === 'received' && ! $order) {
            $this->aside(fn () => app(AccountAlerts::class)->paymentConfirmed($payment));
            // Paga no plano cancelado e ainda em vigor, a mensalidade estende o plano; a de outra assinatura não vale por nada.
            if (! $owed && ($stray || ! $payment->subscription?->canceledButActive())) {
                $this->aside(fn () => $this->reviewPayment($payment));
            }
        }
        if ($changed || $order) {
            $this->aside(fn () => $this->trackReferral($payment, $to));
        }
        if ($changed && $to === 'refunded') {
            $plan = $this->endRefunded($payment);
            $this->aside(fn () => app(PlatformAlerts::class)->paymentReversed($payment, 'refunded', $plan));
        }
        if ($to === 'overdue') {
            $payment->subscription()->where('status', 'active')->first()?->update(['status' => 'overdue']);
            $this->aside(fn () => app(AccountAlerts::class)->paymentOverdue($payment));
        } elseif ($from === 'overdue' || $to === 'received') {
            $this->settle($payment);
        }
        // Última consulta da transação: se algo antes a tivesse desfeito em silêncio, isto falha e o Asaas entrega de novo.
        $payment->refresh();
    }

    /**
     * 1ª cobrança do pedido paga: ele vira a assinatura em vigor, a anterior (e qualquer outra) e os outros pedidos em aberto
     * são cancelados aqui e, pela fila, no Asaas, e a conta passa para o plano contratado. Os pedidos e os pagamentos da conta
     * chegam ao mesmo plano em qualquer ordem.
     *
     * Pedido já trocado ou cancelado e pago mesmo assim (o boleto pago no banco, o Pix no mesmo instante): se a conta não tem
     * outro plano pago, ele vale pelo período pago, sem renovação, porque a assinatura dele saiu do Asaas; a pessoa pode
     * renovar por Desfazer cancelamento. Devolve o pedido ativado (o aviso "plano ativado" já diz que o pagamento foi
     * confirmado), ou null.
     */
    protected function activatePending(Payment $payment, bool $justPaid): ?Subscription
    {
        $sub = $payment->subscription()->first();
        $account = $sub?->account;
        $late = $account && $justPaid && $sub->status === 'canceled' && $this->neverValid($sub, $payment) && ! $this->hasPaidPlan($account);
        if (! $account || ($sub->status !== 'pending' && ! $late)) {
            return null;
        }
        $this->retireOthers($account, $sub);
        // Outro pedido da conta ainda aguardando pagamento perde o sentido e nunca vira uma segunda assinatura cobrando. Só o de
        // outro plano, feito no lugar deste, continua: é o que a pessoa escolheu por último, e pagá-lo troca o plano.
        Subscription::where('account_id', $account->id)->where('status', 'pending')->whereKeyNot($sub->id)->when($late, fn ($q) => $q->where('plan_id', $sub->plan_id))->get()->each(function (Subscription $other) {
            $this->dropOrder($other);
            $this->removeLater($other);
        });
        // Mensalidade do pedido que venceu antes de o plano valer não é devida: sai, e a próxima é a que está em aberto.
        $open = $sub->payments()->whereKeyNot($payment->id)->whereIn('status', ['pending', 'overdue'])->orderBy('due_date')->get();
        [$before, $open] = $open->partition(fn (Payment $p) => $p->due_date->toDateString() < Dates::today());
        $before->each(function (Payment $old) {
            $old->update(['status' => 'canceled']);
            $this->removeLater($old);
        });
        $until = $late ? self::nextDue(max(Dates::today(), $payment->due_date->toDateString()), $sub->plan?->cycle) : null;
        $sub->update(['status' => 'active', 'next_due_date' => $until ?? $open->first()?->due_date ?? $sub->next_due_date]
            + ($late ? ['canceled_at' => now(), 'ends_at' => $until] : []));
        $account->update(['plan_id' => $sub->plan_id]);
        if ($late) {
            $this->removeLater($sub);
        }
        ActivityLog::record('checkout_paid', $account, array_filter(['plan' => $sub->plan?->name, 'until' => $until]), $late
            ? 'Pagamento de um pedido já cancelado: plano '.$sub->plan?->name.' ativo até '.Dates::date($until).', sem renovação'
            : 'Plano ativado após o pagamento: '.$sub->plan?->name);
        // Cupom: o uso conta agora, com o pagamento confirmado.
        $this->aside(fn () => app(Coupons::class)->redeem($sub));
        // Suspensa aguardando um plano (fim do período grátis ou do teste): o pagamento reativa a conta.
        if ($account->reactivateWithPlan()) {
            ActivityLog::record('reactivated_plan', $account, ['plan' => $sub->plan?->name], 'Reativada após contratar o plano '.$sub->plan?->name, true);
        }
        // Sino: "plano ativado" para os administradores da conta e "plano contratado" para a equipe de cobranças.
        $this->aside(fn () => app(AccountAlerts::class)->planActivated($account, $sub->plan, $sub->id, $until));
        $this->aside(fn () => app(PlatformAlerts::class)->checkoutPaid($account, $sub->plan, $sub->id, (float) $payment->value, $sub->coupon()->value('code')));

        return $sub;
    }

    /**
     * Estorno total da mensalidade que paga o período em curso: o plano termina na hora, aqui e no Asaas, e a conta volta ao
     * gratuito, se os dias grátis ainda valerem, ou para de enviar até contratar (decisão de 23/12/2026). O estorno de uma
     * mensalidade antiga, de uma avulsa ou de um plano que não está mais em vigor não muda nada. Devolve o plano que terminou.
     */
    protected function endRefunded(Payment $payment): ?string
    {
        $sub = $payment->subscription()->with('plan')->first();
        $account = $sub?->account;
        if (! $account || $payment->isOneOff() || ! in_array($sub->status, ['active', 'overdue'], true)
            || $sub->payments()->whereKeyNot($payment->id)->whereNull('asaas_reference')->where('status', 'received')->whereDate('due_date', '>', $payment->due_date)->exists()) {
            return null;
        }
        $sub->update(['status' => 'canceled']);
        $sub->openFees()->update(['status' => 'canceled']);
        $this->removeLater($sub);
        if ((int) $account->plan_id !== (int) $sub->plan_id) {
            return $sub->plan?->name;
        }
        $fallback = TrialService::freePlanFor($account, Dates::today(), (int) $sub->plan_id);
        if ($fallback) {
            $account->update(['plan_id' => $fallback->id]);
            $this->reactivateIfClear($account);
        } elseif (! $account->operatorAccount()) {
            $account->suspendAwaitingPlan('refunded');
        }
        ActivityLog::record('plan_refunded', $account, ['plan' => $sub->plan?->name, 'payment' => $payment->id, 'value' => (float) $payment->value, 'fallback' => $fallback?->name],
            'Plano '.$sub->plan?->name.' encerrado pelo estorno do pagamento: '.($fallback ? 'a conta foi para o plano '.$fallback->name : 'envios parados até contratar um plano'), true);
        $this->aside(fn () => app(AccountAlerts::class)->planEnded($account, $sub, $fallback, refunded: true));

        return $sub->plan?->name;
    }

    /** Pedido da contratação online que nunca chegou a valer: este é o primeiro pagamento dele (a avulsa não conta). */
    protected function neverValid(Subscription $sub, Payment $payment): bool
    {
        return $sub->canceled_at === null && in_array($sub->billing_type, self::CHECKOUT_TYPES, true) && ! $payment->isOneOff()
            && ! $sub->payments()->whereIn('status', ['received', 'refunded'])->whereKeyNot($payment->id)->exists();
    }

    /** Plano pago (ou cortesia) em vigor na conta. */
    protected function hasPaidPlan(Account $account): bool
    {
        $sub = $account->subscription()->first();

        return $sub && ($sub->courtesy || $sub->status === 'courtesy' || $sub->effectiveValue() > 0);
    }

    /** Dinheiro recebido que não liberou nada: fica no log da conta e no sino da equipe de cobranças, para devolver ou acertar. */
    protected function reviewPayment(Payment $payment): void
    {
        $sub = $payment->subscription;
        $plan = $sub?->plan?->name;
        $of = match (true) {
            $payment->isOneOff() => 'de uma cobrança já cancelada',
            ! $sub => 'de um pedido que não existe mais',
            $sub->status === 'canceled' => 'do plano '.$plan.', já cancelado',
            default => 'de uma cobrança já cancelada',
        };
        ActivityLog::record('checkout_paid_after_cancel', $payment->account, ['plan' => $plan, 'payment' => $payment->id, 'value' => (float) $payment->value], 'Pagamento '.$of.', para devolver ou acertar com o cliente', true);
        app(PlatformAlerts::class)->paymentToReview($payment, $of);
    }

    /**
     * Funil (relatório Origem e conversões): o 1º pagamento da conta, as renovações (cobranças de assinatura depois da
     * primeira; as avulsas não contam) e os estornos, com o valor.
     */
    protected function trackPayment(Payment $payment, string $to): void
    {
        $account = $payment->account;
        if (! $account || ! in_array($to, ['received', 'refunded'], true)) {
            return;
        }
        $tracker = app(ConversionTracker::class);
        $value = ConversionTracker::cents($payment->value);
        if ($to === 'refunded') {
            $tracker->record($account, 'estorno', 'pay:'.$payment->id, $value);
        } elseif ($this->isFirstPaid($payment)) {
            $tracker->record($account, 'pagamento_1', 'primeiro', $value, $payment->paid_at);
        } elseif ($payment->isFee()) {
            $tracker->record($account, 'renovacao', 'pay:'.$payment->id, $value, $payment->paid_at);
        }
    }

    /**
     * Programa de indicação (Referrals): a 1ª mensalidade paga da conta concede o mês grátis às duas contas, já com o plano
     * ativado; o estorno dela revoga o que não foi usado. A avulsa paga antes não conta nem gasta a vez.
     */
    protected function trackReferral(Payment $payment, string $to): void
    {
        if (in_array($to, ['received', 'refunded'], true)) {
            app(Referrals::class)->paymentChanged($payment->fresh() ?? $payment, $to, $to === 'received' && $payment->isFee() && $this->isFirstPaid($payment, feesOnly: true));
        }
    }

    protected function isFirstPaid(Payment $payment, bool $feesOnly = false): bool
    {
        return ! Payment::where('account_id', $payment->account_id)->whereIn('status', ['received', 'refunded'])->whereKeyNot($payment->id)
            ->when($feesOnly, fn ($q) => $q->whereNull('asaas_reference'))->exists();
    }

    /**
     * Cobrança avulsa. Recusada pelo Asaas, ela não é criada aqui. Sem resposta, fica com a referência com que foi mandada
     * ("pay:ID"): criar a mesma de novo confere essa antes, em vez de gerar outra, também quando o aviso do Asaas já a confirmou.
     *
     * @throws RuntimeException com a mensagem para a equipe
     */
    public function oneOff(Account $account, float $value, string $dueDate, string $description, string $billingType = 'UNDEFINED'): Payment
    {
        return $this->locked($account, function () use ($account, $value, $dueDate, $description, $billingType) {
            $customer = $this->asaas->configured() ? $this->ensureCustomer($account) : null;
            $data = ['value' => round($value, 2), 'due_date' => Carbon::parse($dueDate)->toDateString(), 'description' => $description, 'billing_type' => $billingType];
            // A que ficou sem resposta: já confirmada, pelo aviso do Asaas ou pela rotina, ou ainda não.
            $lost = "one-off-unanswered:{$account->id}:".hash('xxh128', (string) json_encode($data));
            $payment = $customer ? $account->payments()->whereNotNull('asaas_payment_id')->where('status', '<>', 'canceled')->find(Cache::get($lost))
                ?? $account->payments()->unconfirmed()->latest('id')->get()->first(fn (Payment $p) => (float) $p->value === $data['value']
                    && $p->due_date->toDateString() === $data['due_date'] && $p->description === $description && $p->billing_type === $billingType) : null;
            if ($payment && $this->confirmPayment($payment)) {
                Cache::forget($lost);

                return $payment;
            }
            $payment ??= DB::transaction(function () use ($account, $data, $customer) {
                $new = $account->payments()->create($data + ['subscription_id' => $account->subscription()->first()?->id, 'status' => 'pending']);
                $customer && $new->update(['asaas_reference' => 'pay:'.$new->id]);

                return $new;
            });
            if (! $customer) {
                return $payment;
            }
            try {
                $remote = $this->asaas->createPayment([
                    'customer' => $customer,
                    'billingType' => $billingType,
                    'value' => $data['value'],
                    'dueDate' => $data['due_date'],
                    'description' => $description,
                    'externalReference' => $payment->asaas_reference,
                ]);
            } catch (AsaasUncertainException) {
                if (rescue(fn () => $this->linkPayment($payment), false, false)) {
                    return $payment;
                }
                Cache::put($lost, $payment->id, now()->addDay());
                throw new RuntimeException(self::NO_ANSWER);
            } catch (\Throwable $e) {
                $payment->delete();
                throw $e;
            }
            $payment->update(['asaas_payment_id' => $remote['id'], 'invoice_url' => $remote['invoiceUrl'] ?? null]);
            Cache::forget($lost);

            return $payment;
        }, 'Há outra cobrança desta conta sendo gerada. Aguarde um instante e confira em Cobranças antes de tentar de novo.');
    }

    /** A avulsa tem o id do Asaas? Sem ele, procura lá pela referência e grava. @throws AsaasRequestException sem resposta */
    protected function linkPayment(Payment $payment): bool
    {
        $payment->refresh();
        $customer = $payment->account?->asaas_customer_id;
        if (! $payment->isUnconfirmed() || ! $customer) {
            return (bool) $payment->asaas_payment_id;
        }
        $remote = $this->asaas->paymentByReference($customer, $payment->asaas_reference);
        if ($remote) {
            $payment->update(['asaas_payment_id' => $remote['id'], 'invoice_url' => $remote['invoiceUrl'] ?? null]);
        }

        return $remote !== null;
    }

    /**
     * Avulsa que ficou sem resposta do Asaas: ela existe lá? Devolve a resposta, quando há certeza.
     *
     * @throws RuntimeException ainda não dá para saber (sem resposta de novo, ou mandada há poucos minutos)
     */
    public function confirmPayment(Payment $payment): bool
    {
        if (! $payment->isUnconfirmed() || ! $this->asaas->configured()) {
            return (bool) $payment->asaas_payment_id;
        }
        try {
            $found = $this->linkPayment($payment);
        } catch (AsaasRequestException) {
            throw new RuntimeException(self::NO_ANSWER);
        }
        if (! $found && $payment->created_at?->gt(now()->subMinutes(self::CONFIRM_MINUTES))) {
            throw new RuntimeException('O Asaas ainda não confirmou esta cobrança. Aguarde alguns minutos e tente de novo.');
        }

        return $found;
    }

    /** Devolve se o Asaas também ficou em dia: com a integração desligada, a cobrança só sai de lá quando ela voltar. */
    public function cancelPayment(Payment $payment): bool
    {
        if (! in_array($payment->status, ['pending', 'overdue'], true)) {
            throw new RuntimeException('Só cobranças pendentes ou vencidas podem ser canceladas.');
        }
        $this->confirmPayment($payment);
        $done = $this->asaas->configured() || ! $payment->inAsaas();
        if ($done && $payment->asaas_payment_id) {
            $this->asaas->removePayment($payment->asaas_payment_id);
        } elseif (! $done) {
            $this->removeLater($payment);
        }
        $this->settleNow($payment, 'canceled');

        return $done;
    }

    /** Devolve se o Asaas também ficou em dia: com a integração desligada, a cobrança segue em aberto lá. */
    public function markPaid(Payment $payment): bool
    {
        if (! in_array($payment->status, ['pending', 'overdue'], true)) {
            throw new RuntimeException('Só cobranças pendentes ou vencidas podem ser marcadas como pagas.');
        }
        $this->confirmPayment($payment);
        $done = $this->asaas->configured() || ! $payment->inAsaas();
        if ($done && $payment->asaas_payment_id) {
            $this->asaas->receiveInCash($payment->asaas_payment_id, (float) $payment->value);
        }
        $this->settleNow($payment, 'received', ['paid_at' => now()]);

        return $done;
    }

    /** A equipe cancelou a cobrança ou deu baixa nela (o webhook do Asaas pode ter chegado antes, e aí já está feito). */
    protected function settleNow(Payment $payment, string $to, array $changes = []): void
    {
        DB::transaction(function () use ($payment, $to, $changes) {
            Account::lockForBilling($payment->account_id);
            if (in_array($payment->refresh()->status, ['pending', 'overdue'], true)) {
                $this->settlePayment($payment, $to, $changes);
            }
        });
    }

    /**
     * Processa o webhook do Asaas (eventos PAYMENT_*). Idempotente: o mesmo evento entregue de novo, ou fora
     * de ordem, não duplica a cobrança nem faz o status voltar (ex.: paga → vencida). Eventos desconhecidos
     * ou incompletos são ignorados sem erro (o Asaas pausa a fila quando recebe erros).
     */
    public function handleWebhook(array $payload): void
    {
        $event = is_string($payload['event'] ?? null) ? $payload['event'] : '';
        $data = $payload['payment'] ?? null;
        if (! str_starts_with($event, 'PAYMENT_') || ! is_array($data) || ! is_string($data['id'] ?? null) || $data['id'] === '') {
            return;
        }

        // Entregas simultâneas da mesma cobrança não criam duas cópias.
        Cache::lock('asaas-webhook:'.$data['id'], 30)->block(15, fn () => $this->applyPaymentEvent($event, $data));
    }

    /** Trava (24 h) do registro de avisos recusados. */
    protected const REFUSED = 'asaas-webhook-refused';

    /**
     * O Asaas avisou e foi recusado pelo token. Se a cobrança é daqui, os pagamentos pararam de entrar (o token foi trocado só
     * num dos lados, ou a integração está desligada): uma linha no log e um aviso à equipe, no máximo uma vez por dia. O que
     * não é de nenhuma conta, como o pedido de um estranho, não deixa nada.
     */
    public function webhookRefused(array $payload): void
    {
        $data = is_array($payload['payment'] ?? null) ? $payload['payment'] : [];
        if (self::text($data, 'id') === '' || Cache::has(self::REFUSED)) {
            return;
        }
        $account = $this->accountOf($data);
        if ($account === null || ! Cache::add(self::REFUSED, 1, now()->addDay())) {
            return;
        }
        $off = ! config('services.asaas.webhook_token');
        Log::warning('Webhook do Asaas recusado: '.($off ? 'não há token configurado aqui' : 'o token não é o configurado aqui').'. Os pagamentos não estão entrando.', ['account' => $account]);
        app(PlatformAlerts::class)->asaas('webhook', now()->toDateString(), ['off' => $off]);
    }

    protected function applyPaymentEvent(string $event, array $data): void
    {
        // O estorno de uma parte não muda a cobrança: ela segue paga, e a equipe é avisada.
        $partial = $event === 'PAYMENT_PARTIALLY_REFUNDED';
        $target = $partial ? null : (self::EVENT_STATUS[$event] ?? self::REMOTE_STATUS[self::text($data, 'status')] ?? null);
        $reversed = $partial ? 'partial' : (in_array(self::text($data, 'status'), self::DISPUTED, true) ? 'disputed' : null);
        // Excluída lá, a não ser que o evento diga que ela foi paga: o boleto pago no banco pode chegar depois da exclusão.
        if (($data['deleted'] ?? false) === true && $target !== 'received') {
            $target = 'canceled';
        }
        DB::transaction(function () use ($event, $data, $target, $reversed) {
            if (! $accountId = $this->accountOf($data)) {
                return;
            }
            Account::lockForBilling($accountId);
            $sub = $this->findSubscription($data);
            $payment = Payment::where('asaas_payment_id', $data['id'])->first() ?? $this->linkLocalPayment($data);
            $stray = $this->isStray($data, $sub);
            if ($stray) {
                if (in_array($target, ['pending', 'overdue'], true)) {
                    $this->stopStray(self::text($data, 'subscription'));
                }
                // A cobrança em aberto não é devida e está saindo de lá: só interessa o que foi pago e, da que já está aqui, a
                // exclusão e o estorno.
                if ($target !== 'received' && (! $payment || ! in_array($target, ['canceled', 'refunded'], true))) {
                    return;
                }
            }
            $payment ??= $this->mirrorPayment($data, $sub, $accountId);
            if (! $payment) {
                return;
            }

            $from = $payment->status;
            $to = $target && $this->canTransition($from, $target, $event) ? $target : $from;
            $changes = [];
            if (is_numeric($data['value'] ?? null)) {
                $changes['value'] = round((float) $data['value'], 2);
            }
            if ($due = $this->date($data['dueDate'] ?? null)) {
                $changes['due_date'] = $due;
            }
            if (self::text($data, 'invoiceUrl') !== '') {
                $changes['invoice_url'] = $data['invoiceUrl'];
            }
            if (! $payment->subscription_id && $sub && (int) $sub->account_id === (int) $payment->account_id) {
                $changes['subscription_id'] = $sub->id;
            }
            if (($data['externalReference'] ?? null) === 'pay:'.$payment->id) {
                $changes['asaas_reference'] = $data['externalReference'];
            }
            if ($to !== $from && $to === 'received') {
                $changes['paid_at'] = $this->paidAt($this->date($data['paymentDate'] ?? null) ?? $this->date($data['clientPaymentDate'] ?? null));
            } elseif ($to !== $from && in_array($to, ['pending', 'overdue'], true)) {
                $changes['paid_at'] = null;
            }
            $this->settlePayment($payment, $to, $changes, $stray);
            if ($reversed) {
                $this->aside(fn () => app(PlatformAlerts::class)->paymentReversed($payment, $reversed));
            }
            $this->trackNextDue($payment, $data);
            // Trocou para o cartão e pagou nele: as próximas mensalidades passam a sair sozinhas (PaymentMethodChange).
            if ($to === 'received' && $sub?->next_billing_type && $sub->next_billing_type === ($data['billingType'] ?? null)) {
                $sub->update(['billing_type' => $sub->next_billing_type, 'next_billing_type' => null]);
            }
            // Mensalidade nova em aberto: a recompensa da indicação que espera por ela é aplicada (pela fila).
            if ($payment->status === 'pending' && $payment->subscription_id) {
                $this->aside(fn () => app(Referrals::class)->retryPending((int) $payment->account_id));
            }
        });
    }

    /** A conta do evento: a da cobrança ou da assinatura já conhecidas ou a do cliente do Asaas. */
    protected function accountOf(array $data): ?int
    {
        $remote = self::text($data, 'subscription');
        $customer = self::text($data, 'customer');

        return Payment::where('asaas_payment_id', $data['id'])->value('account_id')
            ?? ($remote !== '' ? Subscription::where('asaas_subscription_id', $remote)->value('account_id') : null)
            ?? ($customer !== '' ? Account::where('asaas_customer_id', $customer)->value('id') : null);
    }

    /**
     * Próximo vencimento da assinatura acompanha as mensalidades geradas pelo Asaas (antes ficava no 1º vencimento para
     * sempre): mensalidade em aberto com vencimento posterior → esse vencimento; paga → um ciclo depois do vencimento
     * dela. Só avança (reentrega ou evento atrasado não volta a data) e só com cobrança que o Asaas diz ser da assinatura
     * (as avulsas também ficam ligadas a ela aqui).
     */
    protected function trackNextDue(Payment $payment, array $data): void
    {
        $sub = $payment->subscription_id ? $payment->subscription()->with('plan')->first() : null;
        if (! $sub?->asaas_subscription_id || ($data['subscription'] ?? null) !== $sub->asaas_subscription_id
            || ! in_array($sub->status, ['active', 'overdue'], true) || ! $payment->due_date) {
            return;
        }
        $due = $payment->due_date->copy();
        $next = match ($payment->status) {
            'received' => Carbon::parse(self::nextDue($due->toDateString(), $sub->plan?->cycle)),
            'pending', 'overdue' => $due,
            default => null,
        };
        if ($next && (! $sub->next_due_date || $next->gt($sub->next_due_date))) {
            $sub->update(['next_due_date' => $next->toDateString()]);
        }
        // Cancelada pelo cliente, mas uma mensalidade foi paga mesmo assim (o cartão cobrado no instante da remoção): o
        // acesso acompanha o período pago (PlanCancellation).
        if ($payment->status === 'received' && $sub->canceled_at && $sub->ends_at && $next && $next->gt($sub->ends_at)) {
            $sub->update(['ends_at' => $next->toDateString()]);
        }
    }

    /** Vencimento da 1ª cobrança de um pedido: o boleto, em 3 dias (dá tempo de pagar e compensar); cartão e Pix, hoje. */
    public static function firstDue(string $billingType): string
    {
        return Carbon::parse(Dates::today())->addDays($billingType === 'BOLETO' ? 3 : 0)->toDateString();
    }

    /** Vencimento seguinte ao do dia informado, no ciclo do plano (o fim do mês não passa para o outro). */
    public static function nextDue(string $due, ?string $cycle): string
    {
        $date = Carbon::parse($due);

        return ($cycle === 'yearly' ? $date->addYearNoOverflow() : $date->addMonthNoOverflow())->toDateString();
    }

    /**
     * Pago tem precedência: paga só muda para estornada (ou volta a pendente se a baixa em dinheiro foi desfeita);
     * estornada é final; cancelada volta com PAYMENT_RESTORED ou quando foi paga mesmo assim (o dinheiro entrou).
     */
    protected function canTransition(string $from, string $to, string $event): bool
    {
        return match ($from) {
            'received' => $to === 'refunded' || ($to === 'pending' && $event === 'PAYMENT_RECEIVED_IN_CASH_UNDONE'),
            'refunded' => false,
            'canceled' => $to === 'received' || ($event === 'PAYMENT_RESTORED' && in_array($to, ['pending', 'overdue'], true)),
            default => true,
        };
    }

    /** Cobrança criada aqui (externalReference "pay:ID") cujo webhook chegou antes de gravarmos o id do Asaas. */
    protected function linkLocalPayment(array $data): ?Payment
    {
        if (! preg_match('/^pay:(\d+)$/', self::text($data, 'externalReference'), $m)) {
            return null;
        }
        $payment = Payment::whereKey((int) $m[1])->whereNull('asaas_payment_id')->first();
        if (! $payment || ! $this->sameCustomer($payment->account, $data)) {
            return null;
        }
        $payment->update(['asaas_payment_id' => $data['id']]);

        return $payment;
    }

    /** Cobrança gerada pelo Asaas (ex.: mensalidade da assinatura) que ainda não existe aqui. */
    protected function mirrorPayment(array $data, ?Subscription $sub, int $accountId): ?Payment
    {
        $due = $this->date($data['dueDate'] ?? null);
        if (! $due || ! is_numeric($data['value'] ?? null)) {
            return null;
        }

        return Payment::create([
            'account_id' => $accountId,
            'subscription_id' => $sub?->id,
            'value' => round((float) $data['value'], 2),
            'due_date' => $due,
            'status' => 'pending',
            'billing_type' => is_string($data['billingType'] ?? null) ? $data['billingType'] : 'UNDEFINED',
            'description' => is_string($data['description'] ?? null) ? mb_substr($data['description'], 0, 255) : null,
            'invoice_url' => is_string($data['invoiceUrl'] ?? null) ? $data['invoiceUrl'] : null,
            'asaas_payment_id' => $data['id'],
        ]);
    }

    /**
     * A assinatura da cobrança, pelo id do Asaas ou, quando a resposta da criação se perdeu, pela referência "sub:ID": aí o
     * id é gravado na hora, porque é por ele que a cobrança para depois.
     */
    protected function findSubscription(array $data): ?Subscription
    {
        $remote = self::text($data, 'subscription');
        if ($remote === '') {
            return null;
        }
        if ($sub = Subscription::where('asaas_subscription_id', $remote)->first()) {
            return $sub;
        }
        $sub = preg_match('/^sub:(\d+)$/', self::text($data, 'externalReference'), $m) ? Subscription::find((int) $m[1]) : null;
        if (! $sub || ! $this->sameCustomer($sub->account, $data)) {
            return null;
        }
        if (! $sub->asaas_subscription_id) {
            $sub->update(['asaas_subscription_id' => $remote]);
        }

        return $sub;
    }

    /**
     * Cobrança de uma assinatura com a nossa referência que não vale aqui: cancelada, trocada por outra ou de um pedido que
     * não existe mais.
     */
    protected function isStray(array $data, ?Subscription $sub): bool
    {
        $remote = self::text($data, 'subscription');
        if ($remote === '') {
            return false;
        }

        return $sub
            ? $sub->status === 'canceled' || $sub->asaas_subscription_id !== $remote
            : preg_match('/^sub:\d+$/', self::text($data, 'externalReference')) && Account::where('asaas_customer_id', self::text($data, 'customer'))->exists();
    }

    /**
     * Ela segue gerando cobrança no Asaas: sai pela fila. A espera deixa terminar o que estiver no meio, como um desfazer, e
     * o job confere de novo se ela vale.
     */
    protected function stopStray(string $remote): void
    {
        if (Cache::add('asaas-stray:'.$remote, 1, 3600)) {
            CancelAsaasSubscription::dispatch($remote)->delay(now()->addMinutes(10));
        }
    }

    /** Texto do evento do Asaas; ausente ou de outro tipo, vazio. */
    protected static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }

    /** O cliente do evento precisa ser o da conta local (nada de vincular cobrança de uma conta a outra). */
    protected function sameCustomer(?Account $account, array $data): bool
    {
        return $account && $account->asaas_customer_id && ($data['customer'] ?? null) === $account->asaas_customer_id;
    }

    protected function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? substr($value, 0, 10) : null;
    }

    /**
     * Data do pagamento informada pelo Asaas (dia no Brasil, sem hora) → instante em UTC: hoje vira agora; outro dia,
     * o início dele no fuso de exibição (gravar "aaaa-mm-dd" direto seria 00:00 UTC, o dia anterior em Brasília).
     */
    protected function paidAt(?string $date): Carbon
    {
        if (! $date || $date === Dates::today()) {
            return now();
        }

        return Carbon::createFromFormat('Y-m-d', $date, Dates::tz())->startOfDay()->utc();
    }

    protected function remoteId(array $remote): string
    {
        $id = $remote['id'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Asaas: resposta sem identificador do registro.');
        }

        return $id;
    }

    /**
     * Cobranças só locais (sem id do Asaas: registradas com a integração desligada) não recebem a situação pelo
     * webhook: pendentes com vencimento anterior a hoje (fuso de exibição) passam a vencidas aqui, e a assinatura
     * ativa delas a inadimplente, como faria o PAYMENT_OVERDUE. As do Asaas seguem só pelo webhook.
     */
    public function markLocalOverdue(): int
    {
        $count = 0;
        Payment::whereNull('asaas_payment_id')->whereNull('asaas_reference')->where('status', 'pending')->whereDate('due_date', '<', Dates::today())
            ->with('subscription')->get()
            ->each(function (Payment $p) use (&$count) {
                $p->update(['status' => 'overdue']);
                if ($p->subscription?->status === 'active') {
                    $p->subscription->update(['status' => 'overdue']);
                }
                app(AccountAlerts::class)->paymentOverdue($p);
                $count++;
            });

        return $count;
    }

    /** O aviso de que os envios vão parar sai estes dias antes, e nunca menos (decisão de 23/12/2026). */
    public const WARN_DAYS = 3;

    /**
     * Último dia para pagar antes de os envios pararem, com N dias de tolerância (services.asaas.overdue_days); null com a regra
     * desligada. A cobrança só para os envios WARN_DAYS dias depois do aviso: a que ainda não foi avisada é na próxima rotina.
     */
    public static function lastDayToPay(Payment $payment, ?int $days = null): ?string
    {
        $days ??= (int) config('services.asaas.overdue_days', 0);
        if ($days <= 0 || ! $payment->due_date) {
            return null;
        }
        $warned = $payment->overdue_warned_at ? Dates::local($payment->overdue_warned_at) : Carbon::parse(Dates::today())->addDay();

        return max($payment->due_date->copy()->addDays($days)->toDateString(), $warned->copy()->addDays(self::WARN_DAYS - 1)->toDateString());
    }

    /**
     * Rotina diária (billing:suspend-overdue): para os envios das contas com cobrança vencida há mais de N dias (0 = desligado),
     * nunca os da conta da equipe do Superadmin, e só depois do aviso, que sai WARN_DAYS dias antes. Antes, marca como vencidas as
     * cobranças só locais em atraso (markLocalOverdue), mesmo com 0.
     *
     * A cobrança que está no Asaas é conferida lá primeiro, porque o aviso do pagamento pode não ter chegado: quem pagou não é
     * parado, e quem já estava parado por atraso volta. Sem resposta, nada muda hoje, e a equipe fica sabendo se durar.
     */
    public function suspendOverdue(int $days): int
    {
        $this->markLocalOverdue();
        [$this->unanswered, $this->failure] = [0, null];
        // Vencidas antes deste dia: as que podem parar os envios, e as que faltam WARN_DAYS dias ou menos para isso.
        $limit = $days > 0 ? Carbon::parse(Dates::today())->subDays($days)->toDateString() : null;
        $soon = $limit ? min(Dates::today(), Carbon::parse($limit)->addDays(self::WARN_DAYS)->toDateString()) : null;
        $late = $soon ? Payment::where('status', 'overdue')->owed()->whereDate('due_date', '<', $soon)->distinct()->pluck('account_id') : [];
        $unconfirmed = [];
        $count = 0;
        Account::where(fn ($q) => $q->where('status', 'active')->whereIn('id', $late)->whereDoesntHave('users', fn ($u) => $u->where('is_superadmin', true)))
            ->orWhere(fn ($q) => $q->where('status', 'suspended')->whereNotNull('settings->'.self::SUSPENSION_MARK))
            ->orderBy('id')->get()
            ->each(function (Account $a) use ($days, $limit, $soon, &$unconfirmed, &$count) {
                $active = $a->status === 'active';
                $debts = $this->confirmDebts($a, $active ? $soon : null);
                if ($debts === null) {
                    $unconfirmed[] = $a->name;
                } elseif ($active && $debts->isNotEmpty()) {
                    $due = $debts->first(fn (Payment $p) => $p->overdue_warned_at && self::lastDayToPay($p, $days) < Dates::today());
                    $count += DB::transaction(fn () => $due ? $this->suspendForDebt($a, $due, $limit) : $this->warnDebt($a, $debts, $soon)) && $due ? 1 : 0;
                } elseif (! $active && $debts->isEmpty()) {
                    // Parada por atraso e sem dever mais nada: a cobrança era de um pedido cancelado, ou o plano mudou.
                    $this->reactivateIfClear($a->fresh());
                }
            });
        app(PlatformAlerts::class)->overdueUnconfirmed($unconfirmed, $this->failure);

        return $count;
    }

    /**
     * Avisa que os envios vão parar, uma vez por atraso: a data fica em cada cobrança que já conta para isso, e um e-mail e um
     * sino só, da mais antiga, saem pela manhã, se ela ainda estiver em aberto.
     *
     * @param  Collection<int, Payment>  $debts
     */
    protected function warnDebt(Account $account, Collection $debts, string $before): bool
    {
        if ($debts->contains(fn (Payment $p) => $p->overdue_warned_at !== null)) {
            return false;
        }
        Account::lockForBilling($account->id);
        $owed = $this->debts($account, $before)->whereKey($debts->modelKeys())->whereNull('overdue_warned_at')->orderBy('due_date')->orderBy('id')->get();
        if ($owed->isEmpty()) {
            return false;
        }
        $owed->each(fn (Payment $p) => $p->forceFill(['overdue_warned_at' => now()])->saveQuietly());
        SendOverdueNotice::morning($owed->first());

        return true;
    }

    /** Cobranças vencidas que a conta deve; com $before, só as que venceram antes desse dia. */
    protected function debts(Account $a, ?string $before = null): HasMany
    {
        return $a->payments()->where('status', 'overdue')->owed()->when($before, fn ($q) => $q->whereDate('due_date', '<', $before));
    }

    /**
     * A conta deve mesmo? Cada cobrança vencida que está no Asaas é conferida lá; depois delas, a que só existe aqui vale como
     * está. Na conta já parada (sem $before), a primeira que segue em aberto basta.
     *
     * @return Collection<int, Payment>|null as devidas, vencidas antes de $before; null se não deu para saber de nenhuma
     */
    protected function confirmDebts(Account $a, ?string $before): ?Collection
    {
        [$debts, $unknown] = [new Collection, false];
        foreach ($this->debts($a)->orderByRaw('asaas_payment_id is null')->orderBy('due_date')->orderBy('id')->get() as $payment) {
            $open = $payment->asaas_payment_id ? $this->openThere($payment) : true;
            // Relida: a resposta pode ter mudado a situação ou o vencimento.
            if ($open === false || ! $this->debts($a, $before)->whereKey($payment->id)->exists()) {
                continue;
            }
            if ($open === null) {
                $unknown = true;

                continue;
            }
            $debts->push($payment->refresh());
            if (! $before) {
                break;
            }
        }

        return $debts->isEmpty() && $unknown ? null : $debts;
    }

    /** Faltas de resposta seguidas até a rotina parar de perguntar no dia: cada uma espera o tempo limite inteiro. */
    protected const UNANSWERED = 3;

    protected int $unanswered = 0;

    /** Código HTTP da última conferência que falhou (0 = sem resposta); null com a integração desligada. */
    protected ?int $failure = null;

    /**
     * A cobrança vencida segue em aberto no Asaas? A resposta é gravada como o webhook gravaria, com tudo o que ela muda: paga,
     * excluída ou com outro vencimento. Null: não deu para saber.
     */
    protected function openThere(Payment $payment): ?bool
    {
        if (! $this->asaas->configured() || $this->unanswered >= self::UNANSWERED) {
            return null;
        }
        try {
            $data = $this->asaas->getPayment($payment->asaas_payment_id);
            $this->unanswered = 0;
            if (self::text($data, 'id') !== $payment->asaas_payment_id) {
                throw new RuntimeException('Asaas: a resposta não é da cobrança pedida.');
            }
            $this->handleWebhook(['event' => 'PAYMENT_UPDATED', 'payment' => $data]);
        } catch (AsaasRequestException $e) {
            // Com a chave recusada, perguntar pelas outras não adianta.
            $this->unanswered = in_array($e->status, [401, 403], true) ? self::UNANSWERED : $this->unanswered + ($e->refused() ? 0 : 1);
            $this->failure = $e->status;
            Log::warning('Cobrança em atraso sem confirmação do Asaas', ['payment' => $payment->id, 'reason' => $e->getMessage()]);

            return null;
        } catch (\Throwable $e) {
            $this->failure = 0;
            report($e);

            return null;
        }

        return ($data['deleted'] ?? false) !== true && in_array(self::REMOTE_STATUS[self::text($data, 'status')] ?? null, ['pending', 'overdue'], true);
    }

    protected function suspendForDebt(Account $account, Payment $debt, string $before): bool
    {
        Account::lockForBilling($account->id);
        // De novo, com a conta travada: ela pode ter pago, ou mudado de outro jeito, enquanto a rotina rodava.
        $a = Account::query()->whereKey($account->id)->where('status', 'active')->first();
        if (! $a || ! $this->debts($a, $before)->whereKey($debt->id)->exists()) {
            return false;
        }
        $at = now()->startOfSecond();
        $a->update([
            'status' => 'suspended',
            'suspended_at' => $at,
            'settings' => [self::SUSPENSION_MARK => $at->toIso8601String()] + Arr::except($a->settings ?? [], Account::AWAITING_PLAN),
        ]);
        ActivityLog::record('suspended_overdue', $a, [], 'Envios parados automaticamente por inadimplência');
        $this->aside(fn () => app(PlatformAlerts::class)->accountSuspended($a));
        SendOverdueNotice::morning($debt);

        return true;
    }

    /** Depois de uma cobrança vencida deixar de estar em aberto: assinatura volta a ativa e a conta é reativada se quitou tudo. */
    protected function settle(Payment $payment): void
    {
        $sub = $payment->subscription;
        if ($sub?->status === 'overdue' && ! $sub->payments()->where('status', 'overdue')->exists()) {
            $sub->update(['status' => 'active']);
        }
        $this->reactivateIfClear($payment->account);
    }

    /** Só solta os envios parados por atraso; conta suspensa manualmente pelo Superadmin continua suspensa. */
    protected function reactivateIfClear(?Account $account): void
    {
        if (! $account?->pausedForDebt()) {
            return;
        }
        if ($account->payments()->where('status', 'overdue')->owed()->exists()) {
            return;
        }
        $settings = $account->settings ?? [];
        unset($settings[self::SUSPENSION_MARK]);
        $account->update(['status' => 'active', 'suspended_at' => null, 'settings' => $settings]);
        ActivityLog::record('reactivated_paid', $account, [], 'Reativada automaticamente: não há mais cobrança vencida');
    }
}
