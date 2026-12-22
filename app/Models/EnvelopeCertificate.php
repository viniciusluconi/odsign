<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * SHA-256 de um comprovante de conclusão entregue (há mais de um por envelope: ele é gerado de novo quando o carimbo ou o selo se
 * resolvem). A verificação pública procura por aqui, sem conta: quem tem o arquivo confere o envelope dele.
 */
class EnvelopeCertificate extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'sha256';

    protected $keyType = 'string';

    protected $fillable = ['sha256', 'envelope_id'];

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }
}
