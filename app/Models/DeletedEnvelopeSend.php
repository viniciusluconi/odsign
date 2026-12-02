<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Envio de um envelope que foi excluído de vez (02/12/2026): só a conta e a data do envio, sem nada do envelope, para
 * que o envio continue contando no limite do mês (`App\Support\EnvelopeQuota`).
 */
class DeletedEnvelopeSend extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = ['account_id', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];

    /** Só o mês corrente conta no limite: os envios de meses anteriores saem. */
    public function prunable(): Builder
    {
        return static::where('sent_at', '<', now()->subMonthNoOverflow()->startOfMonth());
    }
}
