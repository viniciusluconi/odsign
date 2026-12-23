<?php

namespace App\Models;

use App\Models\Concerns\PrunesCodes;
use App\Services\Verification\VerificationCodes;
use Illuminate\Database\Eloquent\Model;

/** Código de verificação enviado por e-mail (token de assinatura; guardado só como hash). */
class EmailCode extends Model
{
    use PrunesCodes;

    protected $fillable = ['purpose', 'subject_type', 'subject_id', 'email', 'code_hash', 'attempts', 'expires_at', 'consumed_at'];

    protected $casts = ['expires_at' => 'datetime', 'consumed_at' => 'datetime', 'attempts' => 'integer'];

    public function usable(): bool
    {
        return ! $this->consumed_at && $this->expires_at->isFuture() && $this->attempts < VerificationCodes::MAX_ATTEMPTS;
    }
}
