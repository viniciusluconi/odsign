<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Recipient extends Model
{
    use HasFactory;

    public const TYPES = [
        'signer' => 'É necessário assinar',
        'in_person_signer' => 'Signatário presente',
        'cc' => 'Recebe uma cópia',
        'viewer' => 'É necessário ver',
    ];

    public const STATUS_LABELS = [
        'created' => 'Aguardando',
        'sent' => 'Enviado',
        'delivered' => 'Visualizado',
        'signed' => 'Assinado',
        'completed' => 'Concluído',
        'declined' => 'Recusou',
    ];

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'access_code'];

    protected $casts = [
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'consent_at' => 'datetime',
        'signed_at' => 'datetime',
        'declined_at' => 'datetime',
        'token_expires_at' => 'datetime',
    ];

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }

    public function fields(): HasMany
    {
        return $this->hasMany(Field::class);
    }

    public function needsAction(): bool
    {
        return in_array($this->type, ['signer', 'in_person_signer', 'viewer'], true);
    }

    public function isDone(): bool
    {
        return in_array($this->status, ['signed', 'completed', 'declined'], true);
    }

    /** Gera um novo link seguro (token aleatório de 40 caracteres, guardado só como hash). */
    public function issueToken(int $days = 30): string
    {
        $token = Str::random(40);
        $this->forceFill([
            'token_hash' => hash('sha256', $token),
            'token_expires_at' => now()->addDays($days),
        ])->save();

        return $token;
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->first();
    }

    public function signingUrl(string $token): string
    {
        return route('signing.show', $token);
    }
}
