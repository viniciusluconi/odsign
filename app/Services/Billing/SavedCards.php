<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\SavedCard;
use App\Models\UsageInvoice;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * O cartão da fatura do uso: os dados vão direto ao Asaas, que devolve um código no lugar deles, sem cobrar nada. Aqui ficam só o código
 * (cifrado), a bandeira e os 4 últimos dígitos. Um por conta; o novo entra no lugar do anterior e já cobra o que estiver em aberto.
 */
class SavedCards
{
    public const FAILED = 'Não foi possível guardar o cartão agora. Nada foi alterado nem cobrado: tente de novo em alguns minutos.';

    public function __construct(protected BillingService $billing, protected ?AsaasClient $asaas = null)
    {
        $this->asaas ??= AsaasClient::fromConfig();
    }

    public static function of(Account $account): ?SavedCard
    {
        return SavedCard::where('account_id', $account->id)->first();
    }

    /**
     * @param  array{creditCard: array<string, string>, creditCardHolderInfo: array<string, string>}  $card
     *
     * @throws RuntimeException com a mensagem para a pessoa
     */
    public function save(Account $account, array $card, string $ip): SavedCard
    {
        if (! $this->asaas->configured()) {
            throw new RuntimeException('O cadastro do cartão está indisponível no momento. Fale com o suporte.');
        }

        return Cache::lock('saved-card:'.$account->id, 120)->block(10, function () use ($account, $card, $ip) {
            try {
                $customer = $this->billing->ensureCustomer($account->refresh());
                $saved = $this->asaas->tokenizeCard($card + ['customer' => $customer, 'remoteIp' => $ip]);
            } catch (AsaasRequestException $e) {
                // 400 é do cartão ou do titular, e a frase do Asaas diz o quê; o resto não é com a pessoa.
                throw new RuntimeException($e->status === 400 ? 'O cartão não foi aceito. '.mb_substr($e->getMessage(), mb_strlen('Asaas: ')) : self::FAILED, 0, $e);
            }
            $token = $saved['creditCardToken'] ?? null;
            if (! is_string($token) || $token === '') {
                throw new RuntimeException(self::FAILED);
            }
            $row = SavedCard::updateOrCreate(['account_id' => $account->id], [
                'asaas_customer_id' => $customer, 'token' => $token,
                'brand' => is_string($saved['creditCardBrand'] ?? null) ? mb_substr($saved['creditCardBrand'], 0, 30) : null,
                'last4' => mb_substr((string) preg_replace('/\D/', '', (string) ($saved['creditCardNumber'] ?? '')), -4) ?: null,
            ]);
            ActivityLog::record('card_saved', $account, ['card' => $row->label()], 'Cartão guardado para as faturas do uso: '.$row->label());
            app(UsageCharging::class)->retryWithNewCard($account);

            return $row;
        });
    }

    /** O que impede tirar o cartão (null = pode): enquanto há o que cobrar nele. */
    public function needed(Account $account): ?string
    {
        return match (true) {
            UsageBilling::onUsage($account) && ! $account->awaitingPlan(), is_array($account->setting(UsageBilling::NEXT)) => 'O Pague pelo uso precisa de um cartão. Para trocar, cadastre outro no lugar.',
            (bool) ($account->setting(UsageBilling::OVERAGE_MARK)['on'] ?? false) => 'Desligue o excedente antes de remover o cartão.',
            UsageInvoice::where('account_id', $account->id)->where('status', 'open')->exists() => 'Há uma fatura em aberto. Pague antes de remover o cartão.',
            default => null,
        };
    }

    /** @throws RuntimeException com a mensagem para a pessoa */
    public function remove(Account $account): void
    {
        if ($why = $this->needed($account)) {
            throw new RuntimeException($why);
        }
        if ($card = self::of($account)) {
            $card->delete();
            ActivityLog::record('card_removed', $account, ['card' => $card->label()], 'Cartão das faturas do uso removido: '.$card->label());
        }
    }
}
