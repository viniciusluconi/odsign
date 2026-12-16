<?php

namespace App\Models;

use App\Services\Firebase\FirebaseMirror;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vínculo de login externo (Google ou Apple): achado pelo identificador do provedor, nunca pelo e-mail. `secret` guarda,
 * cifrado, o refresh token da Apple, revogado quando a conta é excluída (AppleSignIn, RevokeAppleSignIn).
 */
class UserIdentity extends Model
{
    public const GOOGLE = 'google';

    public const APPLE = 'apple';

    protected $fillable = ['user_id', 'provider', 'subject', 'email', 'hosted_domain', 'linked_at', 'last_used_at', 'secret'];

    protected $hidden = ['secret'];

    protected $casts = ['linked_at' => 'datetime', 'last_used_at' => 'datetime', 'secret' => 'encrypted'];

    /** Vínculo novo, trocado ou desfeito: a cópia no Firebase leva os provedores (FirebaseMirror). */
    protected static function booted(): void
    {
        $sync = static function (UserIdentity $identity): void {
            if ($user = User::find($identity->user_id)) {
                app(FirebaseMirror::class)->queue($user);
            }
        };
        static::created($sync);
        static::deleted($sync);
        static::updated(function (UserIdentity $identity) use ($sync) {
            if ($identity->wasChanged(['subject', 'email', 'provider'])) {
                $sync($identity);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
