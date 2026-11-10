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

    public static function record(string $action, ?Model $target = null, array $changes = [], ?string $description = null): void
    {
        try {
            $user = auth()->user();
            static::create([
                'user_id' => $user?->id,
                'impersonator_id' => session()->has('impersonator_id') ? session('impersonator_id') : null,
                'account_id' => $target?->account_id ?? Tenant::id() ?? $user?->account_id,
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
