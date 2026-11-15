<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma linha da planilha do envio em massa: as pessoas de cada papel do modelo e o envelope criado para elas. */
class EnvelopeBatchRow extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'Na fila',
        'sent' => 'Enviado',
        'failed' => 'Não enviado',
        'canceled' => 'Cancelado',
    ];

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'line' => 'integer'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(EnvelopeBatch::class, 'envelope_batch_id');
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class)->withTrashed();
    }
}
