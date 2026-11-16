<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entrega de um evento: a um webhook da conta (webhook_id) ou, nos eventos do aplicativo, a um aplicativo conectado
 * (oauth_connection_id, na URL de eventos do aplicativo).
 */
class WebhookDelivery extends Model
{
    protected $fillable = ['webhook_id', 'oauth_connection_id', 'event', 'payload', 'status_code', 'attempts', 'response', 'error', 'delivered_at'];

    protected $casts = ['payload' => 'array', 'delivered_at' => 'datetime'];

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class)->withTrashed();
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OauthConnection::class, 'oauth_connection_id')->withoutGlobalScopes();
    }
}
