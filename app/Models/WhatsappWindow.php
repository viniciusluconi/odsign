<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Conversa aberta com um número na Cloud API (App\Services\WhatsApp\ConversationWindows): o número só como hash e a
 * hora da última mensagem que ele mandou, nunca o conteúdo. Apagado 24 h depois.
 */
class WhatsappWindow extends Model
{
    use MassPrunable;

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['key', 'last_at'];

    protected $casts = ['last_at' => 'datetime'];

    public function prunable(): Builder
    {
        return static::where('last_at', '<', now()->subDay());
    }
}
