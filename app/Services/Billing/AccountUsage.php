<?php

namespace App\Services\Billing;

use App\Models\Account;
use App\Models\SmsMessage;
use App\Models\WhatsappMessage;
use App\Support\Dates;
use App\Support\EnvelopeQuota;

/**
 * Plano, situação e uso do mês de uma conta, numa fonte só: Plano e cobrança (CheckoutController::show), a tela de
 * consentimento dos aplicativos e o GET /api/v1/account. Limites de Account::limit (null = ilimitado, 0 = não
 * incluído, e zerados quando a conta precisa contratar).
 */
class AccountUsage
{
    /** Situações do plano, como aparecem nas telas e na API. */
    public const STATUS_LABELS = [
        'active' => 'Ativo',
        'trial' => 'Em teste grátis',
        'free' => 'Gratuito',
        'free_ended' => 'Período grátis encerrado',
        'canceled' => 'Cancelado',
        'overdue' => 'Pagamento em atraso',
        'awaiting_plan' => 'Aguardando plano',
        'suspended' => 'Suspensa',
    ];

    /** @return array{envelopes: array{used: int, limit: int|null}, users: array{used: int, limit: int|null}, whatsapp: array{used: int, limit: int|null}, sms: array{used: int, limit: int|null}} */
    public function usage(Account $account): array
    {
        $month = Dates::monthStart();

        return [
            'envelopes' => ['used' => EnvelopeQuota::sentSince($account->id, $month), 'limit' => $account->limit('max_envelopes_month')],
            'users' => ['used' => $account->users()->count(), 'limit' => $account->limit('max_users')],
            'whatsapp' => ['used' => WhatsappMessage::countingQuota($account->id)->count(), 'limit' => $account->limit('max_whatsapp_month')],
            'sms' => ['used' => SmsMessage::countingQuota($account->id)->count(), 'limit' => $account->limit('max_sms_month')],
        ];
    }

    /**
     * Situação do plano: ativo, em teste até, gratuito até, cancelado (com acesso até), em atraso, aguardando plano ou
     * suspensa (com os envios parados por atraso, `suspended` com o rótulo próprio); `until` é a data pura ("aaaa-mm-dd") do fim do teste, dos dias grátis ou do acesso do plano cancelado.
     *
     * @return array{status: string, status_label: string, until: string|null}
     */
    public function status(Account $account): array
    {
        $sub = $account->subscription;
        [$status, $until] = match (true) {
            $account->awaitingPlan() => ['awaiting_plan', null],
            $account->status !== 'active' => ['suspended', null],
            $sub?->status === 'trial' => ['trial', $sub->trial_ends_at?->toDateString()],
            (bool) $sub?->canceledButActive() => ['canceled', $sub->ends_at?->toDateString()],
            $account->free_until !== null && $account->onFreePlan() && ! $account->freeExempt() => [$account->freeEnded() ? 'free_ended' : 'free', $account->free_until->toDateString()],
            $sub?->status === 'overdue' => ['overdue', null],
            default => ['active', null],
        };

        return ['status' => $status, 'status_label' => $account->pausedForDebt() ? 'Envios parados: cobrança vencida' : self::STATUS_LABELS[$status], 'until' => $until];
    }

    /**
     * Resumo do plano para quem vai conectar um aplicativo (tela de consentimento): nome, ciclo, situação e o uso do mês.
     *
     * @return array<string, mixed>|null
     */
    public function summary(Account $account): ?array
    {
        $account->loadMissing('plan');
        if (! $account->plan) {
            return null;
        }

        return [
            'name' => $account->plan->name,
            'cycle' => $account->plan->cycle,
            'free' => (float) $account->plan->price <= 0,
        ] + $this->status($account) + ['usage' => $this->usage($account)];
    }
}
