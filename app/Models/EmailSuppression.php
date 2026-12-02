<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Endereço que não recebe e-mails da plataforma (devolução permanente, devoluções seguidas ou bloqueio manual). */
class EmailSuppression extends Model
{
    protected $fillable = ['email', 'reason', 'detail', 'bounce_count', 'last_event_at', 'suppressed_until', 'active'];

    protected $casts = ['bounce_count' => 'integer', 'last_event_at' => 'datetime', 'suppressed_until' => 'datetime', 'active' => 'boolean'];
}
