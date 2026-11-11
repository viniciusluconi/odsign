<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prova emitida para um envelope concluído: `timestamp` (carimbo do tempo FreeTSA, RFC 3161, sobre os bytes do
 * contrato final) ou `seal` (selo eletrônico ICP-Brasil do ODSign, PAdES, sobre o comprovante). Uma de cada por
 * envelope; `subject_sha256` é sempre o SHA-256 do contrato final. Só vira "issued" depois de verificada.
 */
class EnvelopeProof extends Model
{
    use BelongsToAccount;

    public const KINDS = ['timestamp' => 'Carimbo do tempo (FreeTSA)', 'seal' => 'Selo eletrônico ICP-Brasil'];

    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
        'issued_at' => 'datetime',
        'verified_at' => 'datetime',
        'last_attempt_at' => 'datetime',
        'next_attempt_at' => 'datetime',
    ];

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }

    public function sealCertificate(): BelongsTo
    {
        return $this->belongsTo(SealCertificate::class);
    }

    public function isIssued(): bool
    {
        return $this->status === 'issued' && $this->path && $this->verified_at;
    }

    public function meta(string $key, mixed $default = null): mixed
    {
        return data_get($this->meta ?? [], $key, $default);
    }
}
