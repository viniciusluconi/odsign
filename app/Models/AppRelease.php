<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use App\Services\Notifications\PlatformAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pedido de troca de versão + redeploy (executado pelo agente no host, scripts/deploy-agent.sh). */
class AppRelease extends Model
{
    use HasNumericKey;

    public const STATUSES = ['pending' => 'Aguardando agente', 'running' => 'Em andamento', 'success' => 'Concluído', 'failed' => 'Falhou (revertido)', 'canceled' => 'Cancelado'];

    protected $fillable = ['version', 'previous_version', 'notes', 'changes', 'status', 'log', 'requested_by', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Publicada ou revertida (o agente grava a situação e ReleaseService::sync lê): aviso no sino de quem pediu.
        static::updated(function (AppRelease $r) {
            if ($r->wasChanged('status')) {
                app(PlatformAlerts::class)->releaseFinished($r);
            }
        });
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['pending', 'running'], true);
    }
}
