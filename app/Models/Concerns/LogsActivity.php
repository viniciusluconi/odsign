<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;

/** Registra automaticamente criação, alteração, exclusão e restauração no activity_log. */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(fn ($m) => ActivityLog::record('created', $m));
        static::updated(function ($m) {
            $changes = collect($m->getChanges())->except(['updated_at', 'remember_token', 'password', 'credentials', 'last_login_at'])->all();
            if ($changes) {
                ActivityLog::record('updated', $m, $changes);
            }
        });
        static::deleted(fn ($m) => ActivityLog::record('deleted', $m));
        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($m) => ActivityLog::record('restored', $m));
        }
    }

    public function activityLabel(): string
    {
        return (string) ($this->name ?? $this->subject ?? $this->email ?? $this->getKey());
    }
}
