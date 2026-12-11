<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Assinatura pelo WhatsApp de um destinatário, para um PDF (o SHA-256 do arquivo enviado na conversa): a mídia na Meta, o
 * clique em Assinar e a confirmação pelo Flow. Sem escopo de conta: o webhook da Meta chega sem ninguém logado, como em
 * WhatsappMessage.
 */
class WhatsappSigning extends Model
{
    /** A Meta guarda a mídia por 30 dias; depois de 25, o lembrete sobe o PDF de novo. */
    public const MEDIA_DAYS = 25;

    protected $fillable = ['account_id', 'envelope_id', 'recipient_id', 'pdf_sha256', 'filename', 'media_id', 'media_uploaded_at', 'status', 'read_at', 'clicked_at', 'click_wamid', 'click_from', 'click_profile', 'flow_token_hash', 'flow_message_id', 'confirmed_at', 'confirm_wamid', 'declined_at'];

    protected $casts = ['media_uploaded_at' => 'datetime', 'read_at' => 'datetime', 'clicked_at' => 'datetime', 'confirmed_at' => 'datetime', 'declined_at' => 'datetime'];

    protected $hidden = ['flow_token_hash'];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(Recipient::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }

    /** Código curto do PDF enviado (os 12 primeiros caracteres do SHA-256), no texto do modelo e na trilha. */
    public function shortHash(): string
    {
        return strtoupper(substr($this->pdf_sha256, 0, 12));
    }

    public function mediaValid(): bool
    {
        return $this->media_id && $this->media_uploaded_at && $this->media_uploaded_at->gt(now()->subDays(self::MEDIA_DAYS));
    }
}
