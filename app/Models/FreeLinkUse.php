<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Quantos links grátis do site já saíram para uma rede ou um navegador (App\Services\Links\FreeLinks): só o HMAC de um ou do outro, sem o link
 * nem o destino. A linha sai quando a conta recomeça.
 */
class FreeLinkUse extends Model
{
    use MassPrunable;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['key', 'used', 'expires_at'];

    protected $casts = ['used' => 'integer', 'expires_at' => 'datetime'];

    /** O prazo acabou: a conta recomeça do zero. */
    public function expired(): bool
    {
        return $this->expires_at <= now();
    }

    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }
}
