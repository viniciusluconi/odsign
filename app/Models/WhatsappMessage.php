<?php

namespace App\Models;

use App\Services\WhatsApp\WhatsAppChat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cada mensagem enviada (ou ignorada) pelo WhatsApp da plataforma; a situação chega pelo webhook da Meta. body guarda o
 * texto como a pessoa recebeu (código e links pessoais mascarados; num arquivo, a legenda), media o arquivo enviado pela
 * equipe (tipo, formato, nome, tamanho, id na Meta e a cópia cifrada) e sender_id quem escreveu no Chat; ao ser criada,
 * a mensagem entra na conversa do número (WhatsAppChat::track). to é o número ou, para quem usa nome de usuário no
 * WhatsApp e não tem número na conversa, o BSUID; wa_id guarda o BSUID quando a situação da Meta o traz.
 */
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

    protected $fillable = ['account_id', 'user_id', 'recipient_id', 'envelope_id', 'conversation_id', 'sender_id', 'action', 'template_name', 'language', 'body', 'media', 'to', 'wa_id', 'phone_number_id', 'wamid', 'status', 'counts_quota', 'error_code', 'error', 'pricing_category', 'pricing_type', 'billable', 'sent_at', 'delivered_at', 'read_at', 'failed_at'];

    protected $casts = ['media' => 'array', 'counts_quota' => 'boolean', 'billable' => 'boolean', 'sent_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime', 'failed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::created(fn (WhatsappMessage $m) => app(WhatsAppChat::class)->track($m));
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(SupportConversation::class, 'conversation_id');
    }

    /** Quem escreveu a mensagem no Chat (equipe); vazio nas automáticas e nas da IA. */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    /** Mensagens que contam na cota mensal do plano da conta (as que falharam ou não saíram não contam). */
    public function scopeCountingQuota(Builder $q, int $accountId): Builder
    {
        return $q->where('account_id', $accountId)->where('counts_quota', true)
            ->whereNotIn('status', ['failed', 'skipped'])->where('created_at', '>=', now()->startOfMonth());
    }
}
