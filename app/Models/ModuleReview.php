<?php

namespace App\Models;

use App\Services\Notifications\PlatformAlerts;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revisão pela IA de um item do catálogo (funcionalidade, outro módulo, integração ou área da interface) no código
 * local: busca problemas, corrige, roda as verificações e registra a integridade na documentação. "Na fila" espera a
 * vez (uma revisão roda por vez; a próxima começa sozinha quando a atual termina). Ver App\Services\Review.
 */
class ModuleReview extends Model
{
    public const STATUSES = [
        'queued' => 'Na fila',
        'running' => 'Em andamento',
        'integro' => 'Íntegro',
        'nao_integro' => 'Não íntegro',
        'error' => 'Erro',
        'canceled' => 'Cancelada',
    ];

    /** Status que contam para o intervalo de 1 hora entre revisões do mesmo módulo. */
    public const COOLDOWN_STATUSES = ['integro', 'nao_integro'];

    public const COOLDOWN_MINUTES = 60;

    /** Tamanho máximo do log (caracteres finais mantidos). */
    public const LOG_MAX = 300_000;

    protected $fillable = ['feature_key', 'ai_choice', 'status', 'summary', 'findings', 'changed_files', 'checks', 'log', 'usage', 'model', 'requested_by', 'cancel_requested', 'heartbeat_at', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return [
            'ai_choice' => 'array',
            'findings' => 'array',
            'changed_files' => 'array',
            'checks' => 'array',
            'usage' => 'array',
            'cancel_requested' => 'boolean',
            'heartbeat_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Terminou (concluída, interrompida por erro ou pelo tempo): aviso no sino de quem pediu.
        static::updated(function (ModuleReview $r) {
            if ($r->wasChanged('status') && $r->getOriginal('status') === 'running') {
                app(PlatformAlerts::class)->reviewFinished($r);
            }
        });
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isRunning(): bool
    {
        return $this->status === 'running';
    }

    public function isQueued(): bool
    {
        return $this->status === 'queued';
    }

    /** Momento a partir do qual o módulo pode ser revisado de novo (null = já pode). */
    public function availableAt(): ?CarbonInterface
    {
        if (! in_array($this->status, self::COOLDOWN_STATUSES, true) || ! $this->finished_at) {
            return null;
        }
        $at = $this->finished_at->copy()->addMinutes(self::COOLDOWN_MINUTES);

        return $at->isFuture() ? $at : null;
    }

    public function appendLog(string $line): void
    {
        $this->log = mb_substr(($this->log ?? '').'['.now()->format('H:i:s').'] '.$line."\n", -self::LOG_MAX);
    }

    /**
     * Acrescenta ao log direto no banco, sem ler antes, e renova o sinal de vida. Na revisão pela assinatura
     * o processo da revisão e o servidor MCP escrevem ao mesmo tempo: ler, concatenar e salvar perderia linhas.
     */
    public function appendLogNow(string $line): void
    {
        $entry = '['.now()->format('H:i:s').'] '.$line."\n";
        $now = now();
        $db = $this->getConnection();
        $table = $db->getQueryGrammar()->wrapTable($this->getTable());
        [$concat, $tail, $length] = match ($db->getDriverName()) {
            'mysql', 'mariadb' => ["CONCAT(COALESCE(log, ''), ?)", 'RIGHT(log, ?)', 'CHAR_LENGTH(log)'],
            'sqlite' => ["COALESCE(log, '') || ?", 'substr(log, -?)', 'length(log)'],
            default => ["COALESCE(log, '') || ?", 'RIGHT(log, ?)', 'length(log)'],
        };

        $db->update("update {$table} set log = {$concat}, heartbeat_at = ? where id = ?", [$entry, $now, $this->getKey()]);
        // Mantém só o fim do log (com folga, para não reescrever a cada linha).
        $db->update("update {$table} set log = {$tail} where id = ? and {$length} > ?", [self::LOG_MAX, $this->getKey(), self::LOG_MAX + 50_000]);

        $this->forceFill(['log' => mb_substr(($this->log ?? '').$entry, -self::LOG_MAX), 'heartbeat_at' => $now]);
        $this->syncOriginalAttributes(['log', 'heartbeat_at']);
    }
}
