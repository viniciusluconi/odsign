<?php

namespace App\Models;

use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $table = 'activity_log';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    /** $system: ação automática do sistema, sem autor, mesmo dentro da sessão de alguém (ex.: a volta para a IA). */
    public static function record(string $action, ?Model $target = null, array $changes = [], ?string $description = null, bool $system = false): void
    {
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
                'description' => $description ?? ($target && method_exists($target, 'activityLabel') ? $target->activityLabel() : null),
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
        return $this->belongsTo(User::class)->withTrashed();
    }
}
