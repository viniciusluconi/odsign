<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mensagem recebida na caixa de envio (Mail API da Hostinger), já classificada; uma por Message-ID. */
class EmailInbound extends Model
{
    protected $fillable = ['uid', 'message_id', 'from_email', 'from_name', 'to_emails', 'subject', 'kind', 'bounce_email', 'bounce_status', 'bounce_detail', 'received_at'];

    protected $casts = ['uid' => 'integer', 'received_at' => 'datetime'];
}
