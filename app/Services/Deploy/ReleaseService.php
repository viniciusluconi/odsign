<?php

namespace App\Services\Deploy;

use App\Models\AppRelease;
use App\Models\User;
use App\Support\Dates;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Troca de versão do aplicativo. O painel não tem acesso ao Docker: ele grava o pedido em
 * storage/app/deploy/requests e o agente no host (scripts/deploy-agent.sh, via systemd) faz o
 * redeploy de todos os containers e devolve status/log em storage/app/deploy/status.
 */
class ReleaseService
{
    public const SEMVER = '/^\d{1,4}\.\d{1,4}\.\d{1,4}$/';

    public function __construct(protected ?string $baseDir = null, protected ?string $versionFile = null) {}

    public function dir(string $sub = ''): string
    {
        return ($this->baseDir ?? storage_path('app/deploy')).($sub !== '' ? '/'.$sub : '');
    }

    public function currentVersion(): string
    {
        return trim((string) @file_get_contents($this->versionFile ?? base_path('VERSION'))) ?: '1.0.0';
    }

    /** A versão foi ao ar pelo painel (e não à mão, no servidor). */
    public function deployedByPanel(string $version): bool
    {
        return AppRelease::where('version', $version)->where('status', 'success')->exists();
    }

    public function agentInstalled(): bool
    {
        return is_file($this->dir('agent-installed'));
    }

    /** @param  string[]  $changes */
    public function request(User $user, string $version, string $notes, array $changes): AppRelease
    {
        $current = $this->currentVersion();
        if (! preg_match(self::SEMVER, $version)) {
            throw ValidationException::withMessages(['version' => 'Use o formato MAIOR.MENOR.CORREÇÃO (ex.: 1.0.1).']);
        }
        if (version_compare($version, $current, '<=')) {
            throw ValidationException::withMessages(['version' => "A nova versão deve ser maior que a atual ({$current})."]);
        }
        $this->sync();
        if (AppRelease::whereIn('status', ['pending', 'running'])->exists()) {
            throw ValidationException::withMessages(['version' => 'Já existe uma troca de versão em andamento.']);
        }

        $release = AppRelease::create([
            'version' => $version,
            'previous_version' => $current,
            'notes' => trim($notes),
            'changes' => array_values($changes),
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        File::ensureDirectoryExists($this->dir('requests'));
        File::put($this->dir("requests/{$release->id}.changelog.md"), $this->changelogEntry($release));
        // O arquivo .version é o gatilho do agente: escrito por último, depois do changelog.
        File::put($this->dir("requests/{$release->id}.version"), $version."\n");

        return $release;
    }

    public function cancel(AppRelease $release): void
    {
        $this->sync();
        $release->refresh();
        if ($release->status !== 'pending') {
            throw ValidationException::withMessages(['version' => 'Só é possível cancelar antes de o agente iniciar.']);
        }
        File::delete([$this->dir("requests/{$release->id}.version"), $this->dir("requests/{$release->id}.changelog.md")]);
        $release->update(['status' => 'canceled', 'finished_at' => now()]);
    }

    /** Lê status/log escritos pelo agente para os pedidos em aberto. */
    public function sync(): void
    {
        foreach (AppRelease::whereIn('status', ['pending', 'running'])->get() as $release) {
            $statusFile = $this->dir("status/{$release->id}.status");
            if (! is_file($statusFile)) {
                continue;
            }
            $status = trim((string) file_get_contents($statusFile));
            if (! in_array($status, ['running', 'success', 'failed'], true)) {
                continue;
            }
            $log = @file_get_contents($this->dir("status/{$release->id}.log"));
            $release->fill([
                'status' => $status,
                'log' => $log === false ? $release->log : mb_substr($log, -200_000),
                'started_at' => $release->started_at ?? now(),
                'finished_at' => $status === 'running' ? null : ($release->finished_at ?? now()),
            ])->save();
        }
    }

    public function changelogEntry(AppRelease $release): string
    {
        $lines = ["## [{$release->version}] — ".Dates::date($release->created_at), '', '### Notas da revisão', '', $release->notes, '', '### Alterações realizadas', ''];
        foreach ($release->changes as $c) {
            $lines[] = '- '.$c;
        }

        return implode("\n", $lines)."\n";
    }
}
