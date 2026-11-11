<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Certificado de selo eletrônico ICP-Brasil da operadora (um ativo por vez). Guarda os metadados públicos;
 * o PFX e a senha ficam cifrados com a chave do cofre do selo e só são lidos por App\Services\Proofs\Seal\SealVault.
 * Ao substituir ou remover, os segredos são apagados e o registro fica como histórico (envelopes já selados
 * continuam apontando para ele).
 */
class SealCertificate extends Model
{
    public const STATUS_LABELS = ['active' => 'Ativo', 'replaced' => 'Substituído', 'removed' => 'Removido'];

    protected $guarded = ['id'];

    /** Segredos fora de toArray/JSON, respostas da API, logs e auditoria. */
    protected $hidden = ['pfx_ciphertext', 'password_ciphertext'];

    protected $casts = [
        'policy_oids' => 'array',
        'checks' => 'array',
        'is_development' => 'boolean',
        'not_before' => 'datetime',
        'not_after' => 'datetime',
        'revocation_checked_at' => 'datetime',
        'uploaded_at' => 'datetime',
        'retired_at' => 'datetime',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function retiredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'retired_by')->withTrashed();
    }

    public static function current(): ?self
    {
        return static::where('status', 'active')->latest('id')->first();
    }

    public function hasSecrets(): bool
    {
        return (bool) $this->getRawOriginal('pfx_ciphertext') && (bool) $this->getRawOriginal('password_ciphertext');
    }

    /** Metadados públicos (tela, comprovante, auditoria). */
    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => self::STATUS_LABELS[$this->status] ?? $this->status,
            'subject_name' => $this->subject_name,
            'cnpj' => $this->cnpj,
            'issuer_name' => $this->issuer_name,
            'serial_hex' => $this->serial_hex,
            'fingerprint_sha256' => $this->fingerprint_sha256,
            'not_before' => $this->not_before?->toIso8601String(),
            'not_after' => $this->not_after?->toIso8601String(),
            'policy_oids' => $this->policy_oids ?? [],
            'profile' => $this->profile,
            'is_development' => $this->is_development,
            'key_type' => $this->key_type,
            'revocation_status' => $this->revocation_status,
            'revocation_checked_at' => $this->revocation_checked_at?->toIso8601String(),
            'uploaded_at' => $this->uploaded_at?->toIso8601String(),
            'uploaded_by' => $this->uploader?->name,
            'retired_at' => $this->retired_at?->toIso8601String(),
            'retired_by' => $this->retiredBy?->name,
            'password_configured' => $this->hasSecrets(),
        ];
    }

    public function activityLabel(): string
    {
        return 'Certificado de selo '.($this->subject_name ?? '#'.$this->id);
    }
}
