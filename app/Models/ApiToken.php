<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiToken extends Model
{
    protected $fillable = ['user_id', 'name', 'token_hash', 'last_used_at'];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{0: self, 1: string} token salvo e valor em texto (exibido uma única vez) */
    public static function issue(User $user, string $name): array
    {
        $plain = 'ods_'.Str::random(48);

        return [static::create(['user_id' => $user->id, 'name' => $name, 'token_hash' => hash('sha256', $plain)]), $plain];
    }
}
