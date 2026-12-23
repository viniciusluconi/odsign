<?php

namespace App\Models\Concerns;

use App\Models\ActivityLog;

/**
 * Registra automaticamente criação, alteração e exclusão (definitiva) no activity_log: quem, quando e o que mudou. De senha,
 * chave, token e hash fica só o nome do campo, nunca o valor (ActivityLog::SECRET).
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(fn ($m) => ActivityLog::record('created', $m));
        static::updated(function ($m) {
            $changes = collect($m->getChanges())->except(ActivityLog::SKIPPED)
                ->map(fn ($value, $field) => in_array($field, ActivityLog::SECRET, true) ? 'alterado' : $value)->all();
            // O modelo diz melhor o que mudou ou oculta parte de um valor (ex.: o CPF ou CNPJ do contato).
            if ($changes && method_exists($m, 'activityChanges')) {
                $changes = $m->activityChanges($changes);
            }
            if ($changes) {
                ActivityLog::record('updated', $m, $changes);
            }
        });
        static::deleted(function ($m) {
            ActivityLog::record('deleted', $m);
            ActivityLog::forget($m);
        });
    }

    public function activityLabel(): string
    {
        return (string) ($this->name ?? $this->subject ?? $this->email ?? $this->getKey());
    }
}
