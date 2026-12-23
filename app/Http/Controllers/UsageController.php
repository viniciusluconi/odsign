<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\User;
use App\Services\Billing\AsaasRequestException;
use App\Services\Billing\BillingService;
use App\Services\Billing\SavedCards;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageCharging;
use App\Services\Billing\UsagePlan;
use App\Support\Dates;
use App\Support\TaxId;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Pague pelo uso e excedente em Configurações › Plano e cobrança (só administradores): ativar, cancelar, ligar o excedente, cadastrar o
 * cartão e pagar a fatura recusada. As regras ficam em UsagePlan, SavedCards e UsageCharging; o que a tela mostra, em UsageScreens.
 */
class UsageController extends Controller
{
    /** POST /configuracoes/plano/uso: ativa, com o cartão já guardado e os preços que a pessoa viu. */
    public function activate(Request $request, UsagePlan $plan): RedirectResponse
    {
        $account = $this->account($request);
        $data = $request->validate(['price_id' => ['required', 'integer'], 'accept' => ['accepted']], ['accept.accepted' => 'Autorize a cobrança no cartão para ativar.'], ['price_id' => 'tabela de preços']);

        return $this->done(function () use ($account, $request, $plan, $data) {
            if ((int) $data['price_id'] !== UsagePrice::forMonth(UsageBilling::monthOf(now()))->id) {
                throw new RuntimeException('Os preços mudaram. Confira os novos antes de ativar.');
            }
            $until = $plan->activate($account, $this->user($request));
            $starts = $until ? Carbon::parse($until)->addDay()->toDateString() : null;

            return $starts
                ? 'Pronto: o Pague pelo uso começa em '.Dates::date($starts).'. Até lá, você continua com o plano atual, que já está pago.'
                : 'Pague pelo uso ativado. Nada foi cobrado agora: a fatura fecha no dia 1º de cada mês.';
        });
    }

    /** POST /configuracoes/plano/uso/cancelar */
    public function leave(Request $request, UsagePlan $plan): RedirectResponse
    {
        $account = $this->account($request);

        return $this->done(function () use ($account, $request, $plan) {
            $fallback = $plan->leave($account, $this->user($request));

            return 'Pague pelo uso cancelado. '.($fallback ? 'Sua conta está agora no plano '.$fallback->name.'.' : 'O envio de envelopes está parado até você contratar um plano.').' O que já foi enviado sai na fatura do dia 1º.';
        });
    }

    /** POST /configuracoes/plano/excedente */
    public function overage(Request $request, UsagePlan $plan): RedirectResponse
    {
        $account = $this->account($request);
        $data = $request->validate([
            'on' => ['required', 'boolean'],
            'price_id' => [Rule::requiredIf($request->boolean('on')), 'nullable', 'integer'],
        ], [], ['on' => 'excedente', 'price_id' => 'tabela de preços']);

        return $this->done(function () use ($account, $request, $plan, $data) {
            if ($data['on'] && (int) $data['price_id'] !== UsagePrice::forMonth(UsageBilling::monthOf(now()))->id) {
                throw new RuntimeException('O preço do excedente mudou. Confira o novo antes de ligar.');
            }
            $plan->overage($account, (bool) $data['on'], $this->user($request));

            return $data['on'] ? 'Excedente ligado: depois do limite do plano, os envios continuam, cobrados por envelope.' : 'Excedente desligado: ao chegar ao limite do plano, os envios param até o mês seguinte.';
        });
    }

    /** POST /configuracoes/plano/cartao (JSON): os dados vão direto ao Asaas, e aqui fica só o código que ele devolve (SavedCards). */
    public function card(Request $request, SavedCards $cards): JsonResponse
    {
        $account = $this->account($request);
        $data = $request->validate(['document' => [Rule::requiredIf(! TaxId::valid($account->document)), 'nullable', 'string', 'max:30', TaxId::rule()]] + CheckoutController::cardRules(true),
            CheckoutController::CARD_MESSAGES, CheckoutController::CARD_NAMES);
        // A mesma pausa da contratação: cartões recusados seguidos na conta (proteção contra teste de cartões).
        $refusals = CheckoutController::refusalsKey($account);
        if (RateLimiter::tooManyAttempts($refusals, 5)) {
            return response()->json(['message' => 'Muitos cartões recusados seguidos. Tente de novo mais tarde.'], 429);
        }
        if (! TaxId::valid($account->document)) {
            $account->update(['document' => TaxId::format($data['document'])]);
            rescue(fn () => app(BillingService::class)->syncCustomer($account->refresh()), report: false);
        }
        try {
            $card = $cards->save($account, CheckoutController::cardData($data, $this->user($request)), (string) $request->ip());
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'Já estamos guardando um cartão desta conta. Confira em instantes.'], 409);
        } catch (RuntimeException $e) {
            if ($e->getPrevious() instanceof AsaasRequestException && $e->getPrevious()->status === 400) {
                RateLimiter::hit($refusals, 3600);
            }

            return response()->json(['message' => $e instanceof \PDOException ? SavedCards::FAILED : $e->getMessage()], 422);
        }

        return response()->json(['card' => ['label' => $card->label()]]);
    }

    /** DELETE /configuracoes/plano/cartao */
    public function forgetCard(Request $request, SavedCards $cards): RedirectResponse
    {
        $account = $this->account($request);

        return $this->done(function () use ($account, $cards) {
            $cards->remove($account);

            return 'Cartão removido.';
        });
    }

    /** POST /configuracoes/plano/faturas/{invoice}/cartao: tenta de novo agora no cartão guardado. */
    public function retry(Request $request, UsageInvoice $invoice, UsageCharging $charging): RedirectResponse
    {
        $result = $this->declined($request, $invoice) ? $charging->attempt($invoice->id, now: true) : UsageCharging::PAID;

        return match ($result) {
            UsageCharging::PAID => back()->with('success', 'Pronto: a fatura está paga.'),
            UsageCharging::DECLINED => back()->with('error', 'O banco não aprovou o cartão. Cadastre outro ou pague com Pix.'),
            default => back()->with('success', 'O pagamento está sendo confirmado. A situação muda aqui em alguns minutos.'),
        };
    }

    /** POST /configuracoes/plano/faturas/{invoice}/pix (JSON): o QR Code da mesma cobrança, só depois que o cartão falhou. */
    public function pix(Request $request, UsageInvoice $invoice, UsageCharging $charging, BillingService $billing): JsonResponse
    {
        $payment = $invoice->payment;
        if (! $this->declined($request, $invoice) || ! $payment) {
            return response()->json(['message' => 'Esta fatura não está mais em aberto. Atualize a página.'], 409);
        }
        $pix = $charging->openPix($payment) ? $billing->pixFor($payment) : null;

        return $pix ? response()->json(['pix' => $pix, 'value' => (float) $payment->value]) : response()->json(['message' => 'Não foi possível gerar o Pix agora. Tente de novo em alguns minutos.'], 503);
    }

    /** A fatura é da conta e ainda espera pagamento depois de o cartão falhar? A de outra conta não existe para ela. */
    protected function declined(Request $request, UsageInvoice $invoice): bool
    {
        abort_unless((int) $invoice->account_id === (int) $this->user($request)->account_id, 404);

        return $invoice->status === 'open' && in_array($invoice->result, ['declined', 'no_card'], true);
    }

    /** Sem as tabelas, a página não existe. */
    protected function account(Request $request): Account
    {
        abort_unless(UsageBilling::installed(), 404);

        return $this->user($request)->account;
    }

    protected function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @param  \Closure(): string  $do  devolve a frase do que foi feito */
    protected function done(\Closure $do): RedirectResponse
    {
        try {
            return redirect()->route('settings.plan')->with('success', $do());
        } catch (\PDOException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            return redirect()->route('settings.plan')->with('error', $e->getMessage());
        } catch (LockTimeoutException) {
            return redirect()->route('settings.plan')->with('error', 'Estamos atualizando o plano. Confira em instantes.');
        }
    }
}
