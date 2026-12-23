<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fatura do uso de um mês: uma por conta, mês e tipo (Pague pelo uso ou excedente), com a cópia da quantidade, das faixas e dos
 * preços. Fechada, os números não mudam mais: só a situação e a cobrança (payment_id), que é uma avulsa como as outras.
 */
class UsageInvoice extends Model
{
    use HasNumericKey, LogsActivity;

    /** carried: abaixo do mínimo, o valor foi para a fatura seguinte; free: só envelopes grátis; waived: perdoada pela equipe. */
    public const STATUS_LABELS = ['open' => 'Em aberto', 'paid' => 'Paga', 'carried' => 'Acumulada', 'free' => 'Sem cobrança', 'waived' => 'Dispensada'];

    /** O que a fatura cobrou, congelado ao fechar. */
    public const FROZEN = ['account_id', 'kind', 'month', 'envelopes', 'free', 'lines', 'amount', 'carried', 'total'];

    /** result: o que houve na última tentativa no cartão: sent (sem resposta ainda), review (em análise), declined, no_card. */
    protected $fillable = [...self::FROZEN, 'status', 'carried_to_id', 'payment_id', 'closed_at', 'attempts', 'doubts', 'result', 'attempted_at', 'next_attempt_at'];

    protected $casts = ['month' => 'date', 'envelopes' => 'integer', 'free' => 'integer', 'lines' => 'array', 'amount' => 'decimal:2', 'carried' => 'decimal:2', 'total' => 'decimal:2', 'closed_at' => 'datetime',
        'attempts' => 'integer', 'doubts' => 'integer', 'attempted_at' => 'datetime', 'next_attempt_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (UsageInvoice $invoice) {
            if ($invoice->isDirty(self::FROZEN)) {
                throw new \LogicException('Fatura fechada não muda.');
            }
        });
    }

    /** A fatura acompanha a situação da cobrança dela, na mesma transação (BillingService::settlePayment). */
    public static function follow(Payment $payment): void
    {
        $status = match ($payment->status) {
            'received' => 'paid', 'canceled', 'refunded' => 'waived', default => 'open',
        };
        self::where('payment_id', $payment->id)->where('status', '<>', $status)->first()
            ?->update(['status' => $status] + ($status === 'open' ? [] : ['result' => null, 'next_attempt_at' => null]));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(UsageRecord::class);
    }

    /** "Pague pelo uso: envelopes de dezembro de 2026", na cobrança e nas telas. */
    public function description(): string
    {
        return ($this->kind === UsageRecord::OVERAGE ? 'Excedente' : 'Pague pelo uso').': envelopes de '.$this->month->locale('pt_BR')->translatedFormat('F \d\e Y');
    }

    public function activityLabel(): string
    {
        return ($this->kind === UsageRecord::OVERAGE ? 'Fatura do excedente de ' : 'Fatura do uso de ').$this->month->format('m/Y');
    }
}
