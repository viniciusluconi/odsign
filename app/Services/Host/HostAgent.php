<?php

namespace App\Services\Host;

use App\Models\User;
use App\Support\Hosting;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Alterações no host (nome do host e servidores DNS). O app roda num container sem privilégios: ele só grava o pedido
 * em storage/app/host/requests e o agente no host (scripts/host-agent.sh, via systemd, como root) valida de novo,
 * aplica com backup/rollback e devolve status/log em storage/app/host/status. Após cada execução o agente grava
 * storage/app/host/state com os valores atuais.
 */
class HostAgent
{
    public const OPS = ['hostname' => 'Nome do host', 'dns' => 'Servidores DNS'];

    public const STATUSES = ['pending' => 'Aguardando o servidor', 'running' => 'Aplicando', 'success' => 'Concluído', 'failed' => 'Falhou'];

    /** RFC 1123: rótulos de 1 a 63 caracteres [a-z0-9-], sem hífen nas pontas; total até 253. */
    public const HOSTNAME = '/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/';

    public const MAX_DNS = 4;

    public function __construct(protected ?string $baseDir = null) {}

    public function dir(string $sub = ''): string
    {
        return ($this->baseDir ?? storage_path('app/host')).($sub !== '' ? '/'.$sub : '');
    }

    public function installed(): bool
    {
        return is_file($this->dir('agent-installed'));
    }

    /** Valores atuais gravados pelo agente: hostname, fqdn, dns[], updated_at. */
    public function state(): array
    {
        $state = [];
        foreach (@file($this->dir('state'), FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            [$k, $v] = array_pad(explode('=', $line, 2), 2, '');
            $state[$k] = $v;
        }
        if (isset($state['dns'])) {
            $state['dns'] = array_values(array_filter(preg_split('/\s+/', trim($state['dns'])) ?: []));
        }

        return $state;
    }

    public function stateMtime(): int
    {
        return (int) @filemtime($this->dir('state'));
    }

    public function normalizeHostname(string $value): string
    {
        $host = strtolower(trim($value));
        if (! preg_match(self::HOSTNAME, $host)) {
            throw ValidationException::withMessages(['hostname' => 'Use só letras, números, hífens e pontos (ex.: app.suaempresa.com.br). Cada parte entre pontos tem até 63 caracteres e não começa nem termina com hífen.']);
        }

        return $host;
    }

    /** @return string[] */
    public function normalizeDns(array $servers): array
    {
        $servers = array_values(array_unique(array_filter(array_map(fn ($s) => trim((string) $s), $servers), fn ($s) => $s !== '')));
        if (! $servers) {
            throw ValidationException::withMessages(['servers' => 'Informe ao menos um servidor DNS.']);
        }
        if (count($servers) > self::MAX_DNS) {
            throw ValidationException::withMessages(['servers' => 'Informe no máximo '.self::MAX_DNS.' servidores DNS.']);
        }
        foreach ($servers as $i => $ip) {
            // NO_RES_RANGE recusa loopback, 0.0.0.0 e afins, que quebrariam a resolução de nomes do servidor.
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) || str_starts_with(strtolower($ip), 'fe80:')) {
                throw ValidationException::withMessages(["servers.$i" => "“{$ip}” não é um endereço IPv4 ou IPv6 válido para DNS."]);
            }
        }

        return $servers;
    }

    /** Grava o pedido para o agente. Só um pedido por vez. */
    public function request(User $user, string $op, string $value): string
    {
        abort_unless(isset(self::OPS[$op]), 404);
        if (Hosting::shared()) {
            throw ValidationException::withMessages([$op === 'dns' ? 'servers' : 'hostname' => 'Na hospedagem compartilhada, o nome do host e o DNS são da Hostinger: altere pelo hPanel.']);
        }
        if ($this->busy()) {
            throw ValidationException::withMessages([$op === 'dns' ? 'servers' : 'hostname' => 'Já há uma alteração em andamento no servidor. Aguarde ela terminar.']);
        }
        $id = (string) (int) (microtime(true) * 1000);
        File::ensureDirectoryExists($this->dir('requests'));
        File::ensureDirectoryExists($this->dir('status'));
        File::put($this->dir("status/$id.meta"), json_encode(['op' => $op, 'value' => $value, 'user' => $user->name, 'at' => now()->toIso8601String()]));
        File::put($this->dir("requests/$id.req"), "op=$op\nvalue=$value\n");

        return $id;
    }

    public function busy(): bool
    {
        return collect($this->requests())->contains(fn ($r) => in_array($r['status'], ['pending', 'running'], true));
    }

    /** Pedidos mais recentes (o primeiro é o último enviado). */
    public function requests(int $limit = 10): array
    {
        $ids = array_map(fn ($f) => basename($f, '.meta'), glob($this->dir('status/*.meta')) ?: []);
        rsort($ids, SORT_NUMERIC);

        return array_map(function (string $id) {
            $meta = json_decode((string) @file_get_contents($this->dir("status/$id.meta")), true) ?: [];
            $status = trim((string) @file_get_contents($this->dir("status/$id.status")));
            if ($status === '') {
                $status = is_file($this->dir("requests/$id.req")) ? 'pending' : 'failed';
            }

            return [
                'id' => $id,
                'op' => $meta['op'] ?? null,
                'label' => self::OPS[$meta['op'] ?? ''] ?? ($meta['op'] ?? ''),
                'value' => $meta['value'] ?? null,
                'user' => $meta['user'] ?? null,
                'at' => $meta['at'] ?? null,
                'status' => $status,
                'status_label' => self::STATUSES[$status] ?? $status,
                'log' => @file_get_contents($this->dir("status/$id.log")) ?: null,
            ];
        }, array_slice($ids, 0, $limit));
    }
}
