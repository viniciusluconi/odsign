<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Trocar o cartão ou a forma de pagamento de quem já assina (decisão de 23/12/2026), sem mudar de plano: a mesma assinatura no Asaas,
 * com o mesmo valor e vencimento.
 *
 * - Pix ou boleto: vale na hora, também para a mensalidade em aberto, inclusive a vencida.
 * - Cartão: a pessoa o informa na página de pagamento do próprio Asaas, ao pagar a próxima mensalidade em aberto; nenhum dado dele
 *   passa por aqui. Até ela pagar, a forma daqui continua a de antes (next_billing_type), com os lembretes de sempre.
 */
class PaymentMethodChange
{
    public const LABELS = ['CREDIT_CARD' => 'cartão de crédito', 'PIX' => 'Pix', 'BOLETO' => 'boleto'];

    protected const FAILED = 'Não foi possível trocar a forma de pagamento agora. Nada foi alterado: tente de novo em alguns minutos.';

    public function __construct(protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    /** A assinatura paga, com renovação, que cobra pelo Asaas, ou null. */
    public function current(Account $account): ?Subscription
    {
        $sub = $account->subscription()->with('plan')->first();

        return $sub && in_array($sub->status, ['active', 'overdue'], true) && ! $sub->canceled_at && ! $sub->courtesy && $sub->effectiveValue() > 0
            && $sub->asaas_subscription_id && $this->asaas->configured() ? $sub : null;
    }

    /** A mensalidade que se paga com o cartão novo na página do Asaas: a em aberto mais antiga. */
    public static function cardFee(Subscription $sub): ?Payment
    {
        return $sub->openFees()->whereNotNull('invoice_url')->orderBy('due_date')->orderBy('id')->first();
    }

    /**
     * @param  string  $type  CREDIT_CARD, PIX ou BOLETO
     * @return string|null a página do Asaas onde a pessoa informa o cartão; null: a troca já vale
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function to(Account $account, string $type): ?string
    {
        return Cache::lock('plan-cancel:'.$account->id, 60)->block(10, function () use ($account, $type) {
            $sub = $this->current($account->refresh()) ?? throw new RuntimeException('Não há uma assinatura paga em que trocar a forma de pagamento.');
            $card = $type === 'CREDIT_CARD';
            $fee = $card ? self::cardFee($sub) : null;
            if ($card && ! $fee) {
                throw new RuntimeException('A próxima cobrança ainda não foi gerada. Ela sai até 40 dias antes do vencimento, e aí dá para trocar o cartão.');
            }
            if ($sub->billing_type !== $type || $sub->next_billing_type) {
                try {
                    // `updatePendingPayments` leva a troca às mensalidades a vencer; a vencida muda uma a uma, antes.
                    foreach ($sub->openFees()->where('status', 'overdue')->pluck('asaas_payment_id') as $id) {
                        $this->asaas->updatePayment($id, ['billingType' => $type]);
                    }
                    $this->asaas->changeSubscription($sub->asaas_subscription_id, ['billingType' => $type, 'updatePendingPayments' => true]);
                } catch (AsaasRequestException) {
                    throw new RuntimeException(self::FAILED);
                }
                $sub->update($card ? ['next_billing_type' => $sub->billing_type === $type ? null : $type] : ['billing_type' => $type, 'next_billing_type' => null]);
                $sub->openFees()->update(['billing_type' => $type]);
            }
            ActivityLog::record('payment_method_changed', $account, ['method' => $type], ($card ? 'Foi à página do Asaas para informar o cartão' : 'Forma de pagamento trocada para '.self::LABELS[$type]).' (plano '.$sub->plan?->name.')');

            return $fee?->invoice_url;
        });
    }
}
