<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vínculo de login externo (Google): achado pelo identificador do provedor, nunca pelo e-mail. */
class UserIdentity extends Model
{
    public const GOOGLE = 'google';

    protected $fillable = ['user_id', 'provider', 'subject', 'email', 'hosted_domain', 'linked_at', 'last_used_at'];

    protected $casts = ['linked_at' => 'datetime', 'last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
