<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccount;
use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Envio em massa: um modelo enviado para muitas pessoas a partir de uma planilha (um envelope por linha). As linhas
 * ficam em envelope_batch_rows e são enviadas pela fila, em blocos (App\Jobs\SendEnvelopeBatch).
 */
class EnvelopeBatch extends Model
{
    use BelongsToAccount, HasNumericKey;

    public const STATUS_LABELS = [
        'pending' => 'Na fila',
        'processing' => 'Enviando',
        'done' => 'Concluído',
        'canceled' => 'Cancelado',
    ];

    /** Linhas por planilha. */
    public const MAX_ROWS = 500;

    protected $guarded = ['id', 'account_id'];

    protected $casts = [
        'options' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'total' => 'integer',
        'sent' => 'integer',
        'failed' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Envelope::class, 'template_id');
    }

    /** O envio em massa é de quem o iniciou; os administradores da conta veem todos. */
    public function scopeVisibleFor(Builder $q, User $user): Builder
    {
        return $user->isAdmin() ? $q : $q->where('user_id', $user->id);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(EnvelopeBatchRow::class)->orderBy('line');
    }

    public function envelopes(): HasMany
    {
        return $this->hasMany(Envelope::class, 'batch_id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true);
    }

    /** Linhas que ainda não saíram (nem enviadas, nem com erro, nem canceladas). */
    public function pending(): int
    {
        return max(0, $this->total - $this->sent - $this->failed - (int) $this->rows()->where('status', 'canceled')->count());
    }
}
