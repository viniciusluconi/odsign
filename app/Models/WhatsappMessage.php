<?php

namespace App\Models;

use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cada mensagem enviada (ou ignorada) pelo WhatsApp da plataforma; a situação chega pelo webhook da Meta. */
class WhatsappMessage extends Model
{
    public const STATUS_LABELS = [
        'queued' => 'Na fila',
        'accepted' => 'Aceita pela Meta',
        'sent' => 'Enviada',
        'delivered' => 'Entregue',
        'read' => 'Lida',
        'failed' => 'Falhou',
        'skipped' => 'Não enviada',
    ];

    /** Ordem de avanço: um status antigo que chega atrasado pelo webhook não faz a mensagem "voltar". */
    public const PROGRESS = ['queued' => 0, 'accepted' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4];

    protected $fillable = ['account_id', 'user_id', 'recipient_id', 'envelope_id', 'whatsapp_signing_id', 'action', 'provider', 'template_name', 'language', 'to', 'wa_id', 'wamid', 'status', 'counts_quota', 'error_code', 'error', 'pricing_category', 'pricing_type', 'billable', 'sent_at', 'delivered_at', 'read_at', 'failed_at'];

    protected $casts = ['counts_quota' => 'boolean', 'billable' => 'boolean', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime', 'failed_at' => 'datetime'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    /** Assinatura pelo WhatsApp a que a mensagem pertence (pedido com o PDF, Flow de confirmação ou botões de motivo). */
    public function signing(): BelongsTo
    {
        return $this->belongsTo(WhatsappSigning::class, 'whatsapp_signing_id');
    }

    /** Mensagens que contam na cota mensal do plano da conta (as que falharam ou não saíram não contam). */
    public function scopeCountingQuota(Builder $q, int $accountId): Builder
    {
        return $q->where('account_id', $accountId)->where('counts_quota', true)
            ->whereNotIn('status', ['failed', 'skipped'])->where('created_at', '>=', Dates::monthStart());
    }
}
