<?php

namespace App\Models;

use App\Jobs\SyncAsaasCustomer;
use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanLimits;
use App\Services\Billing\UsageBilling;
use App\Services\WebhookDispatcher;
use App\Support\Dates;
use App\Support\RowLock;
use App\Support\TaxId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;

class Account extends Model
{
    use HasFactory, HasNumericKey, LogsActivity;

    /** Chave em settings: teste grátis encerrado sem plano gratuito para onde voltar ({plan_id, at}; TrialService::end). */
    public const TRIAL_ENDED = 'trial_ended';

    /**
     * Chave em settings: envios parados porque os dias grátis, o teste ou o plano cancelado acabaram sem um plano pago
     * ({reason: free|trial|canceled|refunded, plan, at}). Voltam quando um plano é pago.
     */
    public const AWAITING_PLAN = 'awaiting_plan';

    /** Conta da operação (com Superadmin): fora das regras de cobrança, como na suspensão por atraso. */
    protected ?bool $operator = null;

    protected $fillable = ['name', 'document', 'email', 'status', 'plan_id', 'partner_id', 'custom_limits', 'settings', 'asaas_customer_id', 'suspended_at'];

    protected $casts = ['custom_limits' => 'array', 'settings' => 'array', 'suspended_at' => 'datetime', 'free_until' => 'date', 'free_reminded_at' => 'datetime', 'free_ended_at' => 'datetime'];

    protected static function booted(): void
    {
        // CPF ou CNPJ só com os caracteres que contam, para a busca do Superadmin (o documento fica como foi digitado).
        static::saving(function (Account $account) {
            if ($account->isDirty('document') || ($account->document && $account->document_digits === null)) {
                $account->document_digits = TaxId::normalize($account->document) ?: null;
            }
        });
        // Período grátis: a primeira vez que a conta entra no plano gratuito de entrada (no cadastro), ganha os dias dele a
        // partir do dia. free_until nunca é refeito: o gratuito não renova, nem voltando a ele depois.
        static::saving(function (Account $account) {
            if ($account->free_until || ! $account->plan_id || ! $account->isDirty('plan_id')) {
                return;
            }
            $plan = Plan::query()->find($account->plan_id);
            if ($plan?->freeLimited()) {
                $account->free_until = self::freeUntilFrom(Dates::today(), $plan->freeDays());
            }
        });
        // Aplicativos conectados (OAuth) são avisados quando o plano, os limites ou a situação da conta mudam.
        static::updated(function (Account $account) {
            if ($account->wasChanged(['plan_id', 'status', 'custom_limits'])) {
                app(WebhookDispatcher::class)->accountChanged($account);
            }
        });
        // O cliente do Asaas acompanha os dados de cobrança da conta, de onde quer que eles mudem.
        static::updated(function (Account $account) {
            if ($account->asaas_customer_id && $account->wasChanged(['name', 'document', 'email'])) {
                rescue(fn () => Bus::dispatch(new SyncAsaasCustomer($account->id)));
            }
        });
    }

    /**
     * Trava a conta até o fim da transação: pagamento, pedido, plano e suspensão dela mudam um de cada vez. Vem antes de travar
     * ou mudar a assinatura e a cobrança, para duas operações nunca esperarem uma pela outra.
     */
    public static function lockForBilling(int $id): void
    {
        RowLock::on(static::query()->whereKey($id))->value('id');
    }

    /** Último dia de um período de $days dias que começa em $start (aaaa-mm-dd), contando o primeiro. */
    public static function freeUntilFrom(string $start, int $days): string
    {
        return Carbon::parse($start)->addDays(max(1, $days) - 1)->toDateString();
    }

    /** Parceiro que indicou a conta (programa de parceiros; gravado no cadastro pelo código do link). */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** Indicações feitas por esta conta (programa Indique e ganhe). */
    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_account_id');
    }

    /** A indicação pela qual esta conta se cadastrou, se houver. */
    public function referredBy(): HasOne
    {
        return $this->hasOne(Referral::class, 'referred_account_id');
    }

    /** Recompensas da indicação desta conta (como quem indicou ou como indicada). */
    public function referralRewards(): HasMany
    {
        return $this->hasMany(ReferralReward::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function envelopes(): HasMany
    {
        return $this->hasMany(Envelope::class);
    }

    /**
     * Assinatura em vigor: a mais recente que não está aguardando o 1º pagamento da contratação online nem cancelada.
     * Pedido cancelado (substituído ou desistido) nunca vale: com id maior, ele escondia a assinatura em vigor, que então
     * não era cancelada (aqui e no Asaas) ao trocar de plano e seguia cobrando.
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(['id' => 'max'], fn ($q) => $q->whereNotIn('status', ['pending', 'canceled']));
    }

    /** Pedido da contratação online aguardando o 1º pagamento (BillingService::checkout); o plano só muda ao pagar. */
    public function pendingSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('status', 'pending'));
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Já usou o teste grátis de algum plano (um por conta, encerrado ou não). */
    public function hadTrial(): bool
    {
        return Subscription::where('account_id', $this->id)->whereNotNull('trial_ends_at')->exists();
    }

    /**
     * Limite efetivo: personalizado da conta > plano > ilimitado (null). Com os envios parados, os envelopes ficam em 0; o
     * WhatsApp e o SMS continuam valendo para o que já saiu: quem ainda vai assinar segue recebendo o convite e o código.
     */
    public function limit(string $key): ?int
    {
        if ($key === 'max_envelopes_month' && $this->sendingPaused()) {
            return 0;
        }
        $custom = $this->custom_limits[$key] ?? null;
        if ($custom !== null && $custom !== '') {
            return (int) $custom;
        }
        if ($key === 'max_envelopes_month' && $this->mustSubscribe()) {
            return 0;
        }
        $limit = $this->plan?->{$key};
        // Pague pelo uso: o plano não tem limite, e a conta nova tem um teto até pagar a primeira fatura.
        if ($key === 'max_envelopes_month' && UsageBilling::onUsage($this)) {
            return UsageBilling::cap($this);
        }
        // O plano ficou com um limite menor: quem já paga segue com o de antes até renovar.
        $kept = (int) $this->subscription?->plan_id === (int) $this->plan_id ? ($this->subscription?->keptLimits() ?? []) : [];

        return array_key_exists($key, $kept) ? PlanLimits::larger($limit, $kept[$key]) : $limit;
    }

    /**
     * Teste grátis encerrado sem assinatura e sem plano gratuito para onde voltar: a conta continua no plano do teste (entra,
     * vê e baixa tudo, e quem já recebeu um envelope termina de assinar), mas não envia envelopes novos.
     * Deixa de valer sozinho quando uma assinatura entra em vigor (contratação paga, Superadmin) ou o plano muda.
     */
    public function trialEnded(): bool
    {
        $ended = $this->setting(self::TRIAL_ENDED);

        return is_array($ended) && (int) ($ended['plan_id'] ?? 0) === (int) $this->plan_id && ! $this->subscription;
    }

    /** No plano gratuito de entrada, que tem os dias grátis (o Interno, da operação, não conta). */
    public function onFreePlan(): bool
    {
        return (bool) $this->plan?->freeLimited();
    }

    /** Conta da operação: tem um usuário Superadmin (nunca é pausada nem suspensa pelas regras de cobrança). */
    public function operatorAccount(): bool
    {
        return $this->operator ??= $this->users()->where('is_superadmin', true)->exists();
    }

    /** Fora do limite dos dias grátis: conta da operação ou com cortesia (ou assinatura paga) em vigor. */
    public function freeExempt(): bool
    {
        $sub = $this->subscription;

        return ($sub && ($sub->courtesy || $sub->status === 'courtesy' || $sub->effectiveValue() > 0)) || $this->operatorAccount();
    }

    /**
     * Período grátis encerrado: no plano gratuito depois de free_until (ele não renova). O agendador suspende a conta
     * (suspendAwaitingPlan); até ele rodar, nada novo é enviado (limit).
     */
    public function freeEnded(): bool
    {
        if (! $this->free_until || $this->free_until->toDateString() >= Dates::today() || ! $this->onFreePlan()) {
            return false;
        }

        return ! $this->freeExempt();
    }

    /** Dias que faltam do período grátis, contando hoje (último dia = 1); null sem período grátis. */
    public function freeDaysLeft(): ?int
    {
        return $this->free_until ? max(0, (int) Carbon::parse(Dates::today())->diffInDays($this->free_until, false) + 1) : null;
    }

    /** Precisa assinar um plano pago para voltar a enviar: teste grátis, período grátis ou plano cancelado encerrado. */
    public function mustSubscribe(): bool
    {
        return $this->trialEnded() || $this->trialExpired() || $this->freeEnded() || $this->canceledPlanEnded();
    }

    /** Teste grátis que já passou do último dia: o agendador o encerra (TrialService); até ele rodar, nada novo é enviado (limit). */
    public function trialExpired(): bool
    {
        $sub = $this->subscription;

        return $sub?->status === 'trial' && $sub->trial_ends_at && $sub->trial_ends_at->toDateString() < Dates::today();
    }

    /**
     * Plano cancelado pelo cliente que já passou do último dia (ends_at): o agendador encerra (PlanCancellation); até ele
     * rodar, nada novo é enviado (limit).
     */
    public function canceledPlanEnded(): bool
    {
        $sub = $this->subscription;

        return (bool) ($sub?->canceledButActive() && $sub->ends_at && $sub->ends_at->toDateString() < Dates::today());
    }

    /** Envios parados à espera de um plano pago; ao pagar, voltam sozinhos. */
    public function awaitingPlan(): bool
    {
        return $this->status === 'suspended' && is_array($this->setting(self::AWAITING_PLAN));
    }

    /** Envios parados por cobrança vencida (BillingService::suspendOverdue); quitada, voltam sozinhos. */
    public function pausedForDebt(): bool
    {
        return $this->status === 'suspended' && $this->suspended_at && $this->setting(BillingService::SUSPENSION_MARK) === $this->suspended_at->toIso8601String();
    }

    /**
     * Só o envio para (decisão de 23/12/2026): sem plano em dia, as pessoas entram, veem e baixam tudo, quem já recebeu um
     * envelope termina de assinar, e o administrador paga ou contrata. A conta suspensa pela equipe (sem marca) fica fechada.
     */
    public function sendingPaused(): bool
    {
        return $this->pausedForDebt() || $this->awaitingPlan();
    }

    /** Suspensa pela equipe (Superadmin): ninguém entra, e a API e os apps param. */
    public function blocked(): bool
    {
        return $this->status !== 'active' && ! $this->sendingPaused();
    }

    /** O que dizer a quem tenta enviar com os envios parados. */
    public function pausedMessage(): string
    {
        return $this->pausedForDebt()
            ? 'Os envios da conta estão parados porque há uma cobrança vencida. Para voltar a enviar envelopes, um administrador da conta precisa pagar em Configurações › Plano e cobrança.'
            : mb_ucfirst($this->planEndReason()).'. Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.';
    }

    /** Por que a conta precisa contratar um plano, no meio da frase: "os envios estão parados porque o teste grátis terminou". */
    public function planEndReason(): string
    {
        $awaiting = $this->awaitingPlan() ? $this->setting(self::AWAITING_PLAN) : [];
        $reason = $awaiting['reason'] ?? match (true) {
            $this->trialEnded(), $this->trialExpired() => 'trial',
            $this->canceledPlanEnded() => 'canceled',
            default => 'free',
        };

        return match ($reason) {
            'trial' => 'o teste grátis terminou',
            'refunded' => 'o pagamento do plano '.($awaiting['plan'] ?? $this->plan?->name).' foi estornado',
            'usage' => 'o Pague pelo uso foi cancelado',
            'canceled' => 'o plano '.($awaiting['plan'] ?? $this->plan?->name).' foi cancelado e o período pago terminou',
            default => 'o período grátis terminou',
        };
    }

    /**
     * Para os envios até contratar um plano pago: fim do período grátis ($reason free), do teste sem assinatura (trial) ou do
     * plano cancelado pelo cliente (canceled).
     */
    public function suspendAwaitingPlan(string $reason): void
    {
        $at = now()->startOfSecond();
        $this->update([
            'status' => 'suspended',
            'suspended_at' => $at,
            'settings' => array_merge($this->settings ?? [], [self::AWAITING_PLAN => ['reason' => $reason, 'plan' => $this->plan?->name, 'at' => $at->toIso8601String()]]),
        ]);
    }

    /**
     * Suspensa ou reativada pela equipe (Superadmin): as marcas das suspensões automáticas, por falta de plano e por atraso,
     * saem junto. Sem isso, um pagamento reativaria a conta que a equipe suspendeu. A que já está assim não muda, nem no lote: a
     * que está só com os envios parados ainda volta quando pagar (para fechá-la, a equipe reativa e suspende).
     */
    public function setStatusByTeam(bool $active): void
    {
        if ($this->status === ($active ? 'active' : 'suspended')) {
            return;
        }
        $this->update([
            'status' => $active ? 'active' : 'suspended',
            'suspended_at' => $active ? null : now(),
            'settings' => Arr::except($this->settings ?? [], [self::AWAITING_PLAN, BillingService::SUSPENSION_MARK]),
        ]);
    }

    /** Plano pago (ou cortesia) em vigor: solta os envios de quem aguardava um plano. Devolve se reativou. */
    public function reactivateWithPlan(): bool
    {
        if (! $this->awaitingPlan()) {
            return false;
        }
        $settings = $this->settings ?? [];
        unset($settings[self::AWAITING_PLAN]);
        $this->update(['status' => 'active', 'suspended_at' => null, 'settings' => $settings]);

        return true;
    }

    /**
     * No log de atividades, o documento vai com parte oculta, a coluna de busca dele (uma cópia) não aparece e, das
     * configurações, vai só o que mudou: elas guardam também a origem do cadastro.
     */
    public function activityChanges(array $changes): array
    {
        unset($changes['document_digits']);
        if (array_key_exists('settings', $changes)) {
            [$before, $now] = [$this->getOriginal('settings') ?? [], $this->settings ?? []];
            $changed = array_filter(array_keys($before + $now), fn ($key) => ($before[$key] ?? null) !== ($now[$key] ?? null));
            $changes['settings'] = array_replace(array_fill_keys($changed, null), Arr::only($now, $changed));
        }

        return isset($changes['document']) ? array_replace($changes, ['document' => TaxId::mask($changes['document'])]) : $changes;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }
}
