<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Token pessoal da API REST (Configurações › API): criar e revogar entram no log de atividades (o uso não, é silencioso). */
class ApiToken extends Model
{
    use LogsActivity;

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
