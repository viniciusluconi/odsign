<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ActivityLog extends Model
{
    protected $table = 'activity_log';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    /** Fora do registro automático (LogsActivity): o que tem registro próprio (duas etapas, troca de e-mail) e o que o app grava sozinho. */
    public const SKIPPED = [
        'updated_at', 'last_login_at', 'remember_token', 'tokens_valid_after', 'firebase_uid', 'firebase_synced_at', 'pending_email', 'pending_email_at',
        'two_factor_method', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step', 'two_factor_firebase_id',
    ];

    /** Só o nome do campo no registro, nunca o valor. */
    public const SECRET = ['password', 'credentials', 'secret', 'secret_hash', 'events_secret', 'token_hash'];

    protected static bool $paused = false;

    /** Roda $callback sem registrar nada: o que ele grava não é uma ação de ninguém. */
    public static function withoutRecording(callable $callback): mixed
    {
        $before = self::$paused;
        self::$paused = true;
        try {
            return $callback();
        } finally {
            self::$paused = $before;
        }
    }

    /** $system: ação automática do sistema, sem autor, mesmo dentro da sessão de alguém (ex.: a volta para a IA). */
    public static function record(string $action, ?Model $target = null, array $changes = [], ?string $description = null, bool $system = false): void
    {
        if (self::$paused) {
            return;
        }

        try {
            $user = $system ? null : auth()->user();
            static::create([
                'user_id' => $user?->id,
                'impersonator_id' => ! $system && session()->has('impersonator_id') ? session('impersonator_id') : null,
                // A própria conta quando ela é o alvo (ex.: suspensa pelo agendador ou reativada pela baixa do Superadmin):
                // sem isso o registro ia para a conta de quem agiu, ou para nenhuma, e sumia do histórico da conta.
                'account_id' => ($target instanceof Account ? $target->getKey() : $target?->account_id) ?? Tenant::id() ?? $user?->account_id,
                'action' => $action,
                'target_type' => $target ? class_basename($target) : null,
                'target_id' => $target?->getKey(),
                // A coluna guarda 255: acima disso o PostgreSQL recusaria o registro inteiro.
                'description' => Str::limit($description ?? ($target && method_exists($target, 'activityLabel') ? $target->activityLabel() : ''), 254, '…') ?: null,
                'changes' => $changes ?: null,
                'ip' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Nunca interromper a operação principal por falha de log.
        }
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
