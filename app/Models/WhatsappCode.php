<?php

namespace App\Models;

use App\Models\Concerns\PrunesCodes;
use App\Services\WhatsApp\WhatsAppCodes;
use Illuminate\Database\Eloquent\Model;

/** Código de verificação enviado pelo WhatsApp (guardado só como hash); `via` = sms quando a reserva por SMS entrou no lugar. */
class WhatsappCode extends Model
{
    use PrunesCodes;

    protected $fillable = ['purpose', 'subject_type', 'subject_id', 'phone', 'code_hash', 'via', 'attempts', 'expires_at', 'consumed_at'];

    protected $casts = ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'attempts' => 'integer'];

    public function usable(): bool
    {
        return ! $this->consumed_at && $this->expires_at->isFuture() && $this->attempts < WhatsAppCodes::MAX_ATTEMPTS;
    }
}
