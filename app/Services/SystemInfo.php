<?php

namespace App\Services;

use App\Services\Host\HostAgent;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\StorageError;
use App\Support\Dates;
use App\Support\Hosting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class SystemInfo
{
    public function health(): array
    {
        $db = $this->check(fn () => DB::connection()->getPdo() && true);
        $cache = $this->check(function () {
            Cache::put('health', 1, 5);

            return Cache::get('health') === 1;
        });
        $redis = config('database.redis.default.host') && extension_loaded('redis') && in_array('redis', [config('cache.default'), config('queue.default'), config('session.driver')], true)
            ? $this->check(fn () => (bool) Redis::connection()->ping())
            : ['ok' => null, 'error' => 'não utilizado'];
        $storage = $this->check(function () {
            // Pelo Flysystem do disco de documentos: o disco usa `throw => false` e esconderia o motivo da falha (aqui
            // traduzido e sem credenciais). O arquivo de teste não fica no bucket.
            try {
                $driver = app(DocumentStorage::class)->disk()->getDriver();
                $driver->write('health.txt', 'ok');
                $ok = $driver->read('health.txt') === 'ok';
                $driver->delete('health.txt');
            } catch (\Throwable $e) {
                throw new \RuntimeException(StorageError::describe($e));
            }

            return $ok;
        });

        return [
            'database' => $db + ['driver' => config('database.default')],
            'cache' => $cache + ['driver' => config('cache.default')],
            'redis' => $redis,
            'storage' => $storage + ['disk' => app(DocumentStorage::class)->diskName()],
            'queue' => $this->queue() + ['driver' => config('queue.default'), 'pending' => $this->safe(fn () => DB::table('jobs')->count()), 'failed' => $this->safe(fn () => DB::table('failed_jobs')->count())],
            'scheduler' => $this->scheduler(),
        ];
    }

    /** Minutos que um trabalho pronto pode esperar na fila, e que o agendador pode ficar sem rodar, antes de virar problema. */
    public const QUEUE_LATE = 10;

    public const SCHEDULER_LATE = 5;

    /** Chave do cache com a hora da última volta do agendador (bootstrap/app.php, a cada minuto). */
    public const SCHEDULER_SEEN = 'system:scheduler';

    /**
     * A fila anda? O trabalho pronto há mais tempo diz, em qualquer uma das filas (App\Support\Queues): convites, avisos e
     * conclusões esperam na default, as provas e os lotes na slow e os webhooks na webhooks. O que um processo pegou e abandonou
     * (morto no meio) volta a estar pronto no fim da reserva, e também conta.
     *
     * @return array{ok: bool|null, error: string|null}
     */
    public function queue(): array
    {
        $connection = (array) config('queue.connections.'.config('queue.default'));
        if (($connection['driver'] ?? null) !== 'database') {
            return ['ok' => true, 'error' => null];
        }
        $now = now()->getTimestamp();
        $reserve = (int) ($connection['retry_after'] ?? 90);
        try {
            $oldest = DB::table('jobs')->where('available_at', '<=', $now)->where(fn ($q) => $q->whereNull('reserved_at')->orWhere('reserved_at', '<=', $now - $reserve))
                ->selectRaw("queue, case when reserved_at is null then available_at else reserved_at + {$reserve} end as ready_at")->orderBy('ready_at')->first();
        } catch (\Throwable) {
            return ['ok' => false, 'error' => 'O banco não respondeu.'];
        }
        $late = $oldest ? intdiv($now - (int) $oldest->ready_at, 60) : 0;

        return $late >= self::QUEUE_LATE
            ? ['ok' => false, 'error' => "Parada ou atrasada: há trabalho esperando há {$late} min na fila {$oldest->queue}."]
            : ['ok' => true, 'error' => null];
    }

    /** O agendador roda? Sem ele não saem lembretes, prazos, expirações nem as limpezas. @return array{ok: bool|null, error: string|null} */
    public function scheduler(): array
    {
        $seen = (int) $this->safe(fn () => Cache::get(self::SCHEDULER_SEEN));
        if (! $seen) {
            return ['ok' => null, 'error' => 'Ainda sem registro.'];
        }
        $late = intdiv(max(0, now()->getTimestamp() - $seen), 60);

        return $late >= self::SCHEDULER_LATE
            ? ['ok' => false, 'error' => "Parado: a última volta foi há {$late} min."]
            : ['ok' => true, 'error' => null];
    }

    public function details(): array
    {
        $root = base_path();

        return [
            'app_version' => app(Deploy\ReleaseService::class)->currentVersion(),
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'maintenance' => app()->isDownForMaintenance(),
            'disk_free_gb' => ($f = @disk_free_space($root)) ? round($f / 1073741824, 1) : null,
            'disk_total_gb' => ($t = @disk_total_space($root)) ? round($t / 1073741824, 1) : null,
            'load' => function_exists('sys_getloadavg') ? array_map(fn ($v) => round($v, 2), sys_getloadavg() ?: []) : null,
            'memory' => $this->memory(),
            'qpdf' => (bool) PdfService::qpdf(),
            'hosting' => Hosting::shared() ? 'shared' : 'docker',
            'gotenberg' => (bool) config('services.gotenberg.url'),
        ];
    }

    protected function memory(): ?array
    {
        $info = @file_get_contents('/proc/meminfo');
        if (! $info) {
            return null;
        }
        preg_match('/MemTotal:\s+(\d+)/', $info, $t);
        preg_match('/MemAvailable:\s+(\d+)/', $info, $a);

        return isset($t[1], $a[1]) ? ['total_mb' => round($t[1] / 1024), 'available_mb' => round($a[1] / 1024)] : null;
    }

    /**
     * Uso atual de CPU, RAM e disco da máquina (VPS), com histórico curto em cache
     * para os gráficos do painel. Uma amostra nova a cada ~5 s, no máximo 60 pontos.
     */
    public function resources(): array
    {
        $history = Cache::get('system:resources', []);
        $last = end($history) ?: null;
        if (! $last || now()->getTimestamp() - $last['t'] >= 4) {
            $history[] = $this->sampleResources();
            $history = array_slice($history, -60);
            Cache::put('system:resources', $history, 3600);
        }
        $current = end($history);

        return [
            'cpu' => ['percent' => $current['cpu'], 'cores' => $this->cpuCores(), 'load' => function_exists('sys_getloadavg') ? array_map(fn ($v) => round($v, 2), sys_getloadavg() ?: []) : null],
            'memory' => ['percent' => $current['mem'], 'used_mb' => $current['mem_used_mb'], 'total_mb' => $current['mem_total_mb']],
            'disk' => ['percent' => $current['disk'], 'used_gb' => $current['disk_used_gb'], 'total_gb' => $current['disk_total_gb']],
            'network' => ['rx_bps' => $current['rx'] ?? null, 'tx_bps' => $current['tx'] ?? null, 'rx_total' => $current['rx_total'] ?? null, 'tx_total' => $current['tx_total'] ?? null, 'interface' => $current['iface'] ?? null, 'host' => $current['net_host'] ?? false],
            'history' => array_map(fn ($h) => ['t' => $h['t'], 'cpu' => $h['cpu'], 'mem' => $h['mem'], 'disk' => $h['disk'], 'rx' => $h['rx'] ?? null, 'tx' => $h['tx'] ?? null], $history),
        ];
    }

    protected function sampleResources(): array
    {
        $mem = $this->memory();
        $memUsed = $mem ? $mem['total_mb'] - $mem['available_mb'] : null;
        $root = base_path();
        $total = @disk_total_space($root) ?: null;
        $free = @disk_free_space($root) ?: null;
        $used = $total && $free !== null ? $total - $free : null;

        return [
            't' => now()->getTimestamp(),
            ...$this->networkRates(),
            'cpu' => $this->cpuPercent(),
            'mem' => $mem && $mem['total_mb'] ? round($memUsed / $mem['total_mb'] * 100, 1) : null,
            'mem_used_mb' => $memUsed,
            'mem_total_mb' => $mem['total_mb'] ?? null,
            'disk' => $total ? round($used / $total * 100, 1) : null,
            'disk_used_gb' => $used !== null ? round($used / 1073741824, 1) : null,
            'disk_total_gb' => $total ? round($total / 1073741824, 1) : null,
        ];
    }

    /** % de CPU pelo delta de /proc/stat entre a leitura anterior (em cache) e a atual. */
    protected function cpuPercent(): ?float
    {
        $now = $this->cpuTimes();
        if (! $now) {
            return null;
        }
        $prev = Cache::get('system:cpu-times');
        if (! $prev || $prev['at'] < microtime(true) - 60) {
            usleep(250_000);
            $prev = $now;
            $now = $this->cpuTimes();
        }
        Cache::put('system:cpu-times', $now, 300);
        $total = $now['total'] - $prev['total'];
        $idle = $now['idle'] - $prev['idle'];

        return $total > 0 ? round(max(0, min(100, (1 - $idle / $total) * 100)), 1) : 0.0;
    }

    protected function cpuTimes(): ?array
    {
        $line = @file('/proc/stat')[0] ?? null;
        if (! $line || ! str_starts_with($line, 'cpu ')) {
            return null;
        }
        $v = array_map('intval', preg_split('/\s+/', trim(substr($line, 4))));
        // user nice system idle iowait irq softirq steal (guest já está contido em user)
        $v = array_slice(array_pad($v, 8, 0), 0, 8);

        return ['total' => array_sum($v), 'idle' => $v[3] + $v[4], 'at' => microtime(true)];
    }

    /**
     * Tráfego de rede em bytes/s pelo delta dos contadores. Dentro do Docker, /proc/net/dev só
     * enxerga o container; por isso o compose monta a rede do host em /host/proc-net (somente leitura).
     */
    protected function networkRates(): array
    {
        $host = is_readable('/host/proc-net/dev');
        $dir = $host ? '/host/proc-net' : '/proc/net';
        $now = $this->netCounters($dir);
        if (! $now) {
            return [];
        }
        $prev = Cache::get('system:net-bytes');
        Cache::put('system:net-bytes', $now, 300);
        $rate = null;
        if ($prev && $prev['iface'] === $now['iface'] && ($dt = $now['at'] - $prev['at']) > 0 && $dt < 120) {
            // contador zerado (reboot) resulta em delta negativo: trata como 0
            $rate = fn ($k) => round(max(0, $now[$k] - $prev[$k]) / $dt);
        }

        return [
            'rx' => $rate ? $rate('rx') : null,
            'tx' => $rate ? $rate('tx') : null,
            'rx_total' => $now['rx'],
            'tx_total' => $now['tx'],
            'iface' => $now['iface'],
            'net_host' => $host,
        ];
    }

    /** Contadores da interface da rota padrão (ou soma das interfaces físicas, se não houver). */
    protected function netCounters(string $dir): ?array
    {
        $dev = @file($dir.'/dev');
        if (! $dev) {
            return null;
        }
        $ifaces = [];
        foreach (array_slice($dev, 2) as $line) {
            [$name, $data] = array_pad(explode(':', $line, 2), 2, '');
            $v = preg_split('/\s+/', trim($data));
            if (count($v) >= 9) {
                $ifaces[trim($name)] = ['rx' => (int) $v[0], 'tx' => (int) $v[8]];
            }
        }
        $default = null;
        foreach (array_slice(@file($dir.'/route') ?: [], 1) as $line) {
            $c = preg_split('/\s+/', trim($line));
            if (($c[1] ?? null) === '00000000' && isset($ifaces[$c[0]])) {
                $default = $c[0];
                break;
            }
        }
        if ($default) {
            $pick = [$default => $ifaces[$default]];
        } else {
            $pick = array_filter($ifaces, fn ($k) => ! preg_match('/^(lo|docker|br-|veth|virbr|cni|flannel|tun|tap)/', $k), ARRAY_FILTER_USE_KEY);
        }
        if (! $pick) {
            return null;
        }

        return [
            'iface' => implode('+', array_keys($pick)),
            'rx' => array_sum(array_column($pick, 'rx')),
            'tx' => array_sum(array_column($pick, 'tx')),
            'at' => microtime(true),
        ];
    }

    protected function cpuCores(): ?int
    {
        $stat = @file_get_contents('/proc/stat');

        return $stat ? (preg_match_all('/^cpu\d+\s/m', $stat) ?: null) : null;
    }

    /**
     * Detalhes da máquina (VPS). Dentro do Docker, SO e nome do host viriam do container; por isso o
     * compose monta /etc/hostname, /etc/hosts e /etc/os-release do host em /host/etc (somente leitura).
     * Uptime, kernel e CPU vêm de /proc (globais); IPs, da rede do host em /host/proc-net.
     */
    public function vps(): array
    {
        // A chave muda quando o agente de host grava um novo estado (nome do host/DNS alterados pelo painel).
        $static = Cache::remember('system:vps:'.app(HostAgent::class)->stateMtime(), 600, function () {
            $hostEtc = is_readable('/host/etc/os-release');
            $os = $this->osRelease($hostEtc ? '/host/etc/os-release' : '/etc/os-release');
            $netDir = is_readable('/host/proc-net/fib_trie') ? '/host/proc-net' : '/proc/net';
            $iface = $this->netCounters($netDir)['iface'] ?? null;
            preg_match('/^Linux version (\S+)/', (string) @file_get_contents('/proc/version'), $k);
            preg_match('/^model name\s*:\s*(.+)$/m', (string) @file_get_contents('/proc/cpuinfo'), $cpu);

            return [
                'hostname' => $this->hostname($hostEtc),
                'os' => $os ? $os.($hostEtc ? '' : ' (container)') : null,
                'kernel' => isset($k[1]) ? 'Linux '.$k[1] : null,
                'cpu' => isset($cpu[1]) ? trim(preg_replace('/\s+/', ' ', $cpu[1])) : null,
                'cores' => $this->cpuCores(),
                'ipv4' => $this->publicIpv4($netDir),
                'ipv6' => $iface && ! str_contains($iface, '+') ? $this->globalIpv6($netDir, $iface) : null,
                'dns' => $this->dnsServers(),
            ];
        });
        $uptime = (float) explode(' ', (string) @file_get_contents('/proc/uptime'))[0];

        return $static + ['uptime_seconds' => $uptime > 0 ? (int) $uptime : null];
    }

    /**
     * Servidores DNS do host. O resolv.conf do container aponta para o DNS interno do Docker, então lê o do
     * systemd-resolved do host (montado em /host/resolve, diretório para acompanhar as regravações) ou, sem a
     * montagem, o último estado gravado pelo agente de host.
     *
     * @return string[]
     */
    protected function dnsServers(): array
    {
        preg_match_all('/^nameserver\s+(\S+)/m', (string) @file_get_contents('/host/resolve/resolv.conf'), $m);
        $servers = array_values(array_filter($m[1] ?? [], fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)));

        return $servers ?: (app(HostAgent::class)->state()['dns'] ?? []);
    }

    protected function osRelease(string $file): ?string
    {
        preg_match('/^PRETTY_NAME="?([^"\n]+)"?/m', (string) @file_get_contents($file), $m);

        return $m[1] ?? null;
    }

    /** Nome completo (FQDN) do host: /etc/hostname + o nome com domínio em /etc/hosts. */
    protected function hostname(bool $hostEtc): ?string
    {
        $short = trim((string) @file_get_contents($hostEtc ? '/host/etc/hostname' : '/etc/hostname')) ?: gethostname() ?: null;
        if (! $short || ! $hostEtc) {
            return $short;
        }
        foreach (@file('/host/etc/hosts') ?: [] as $line) {
            $names = preg_split('/\s+/', trim(preg_replace('/#.*/', '', $line)));
            array_shift($names);
            if (in_array($short, $names, true)) {
                foreach ($names as $n) {
                    if (str_starts_with($n, $short.'.')) {
                        return $n;
                    }
                }
            }
        }

        return $short;
    }

    /** Primeiro IPv4 público local do host (fib_trie lista os endereços "/32 host LOCAL"). */
    protected function publicIpv4(string $dir): ?string
    {
        preg_match_all('/\|-- (\d+\.\d+\.\d+\.\d+)\n\s+\/32 host LOCAL/', (string) @file_get_contents($dir.'/fib_trie'), $m);
        foreach (array_unique($m[1] ?? []) as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }

        return null;
    }

    /** IPv6 global (escopo 00) da interface principal. */
    protected function globalIpv6(string $dir, string $iface): ?string
    {
        foreach (@file($dir.'/if_inet6') ?: [] as $line) {
            $c = preg_split('/\s+/', trim($line));
            if (count($c) >= 6 && $c[5] === $iface && $c[3] === '00' && ($bin = @hex2bin($c[0]))) {
                return inet_ntop($bin) ?: null;
            }
        }

        return null;
    }

    /**
     * Últimas linhas de erro do log da aplicação, só do ambiente atual: o mesmo arquivo pode ter linhas de outro
     * ambiente (ex.: "testing.ERROR" de uma suíte rodada no checkout de produção), que não são erros desta instalação.
     */
    public function recentErrors(int $limit = 15): array
    {
        $env = preg_quote(app()->environment(), '/');
        $errors = collect();
        foreach (self::logFiles() as $file) {
            $fh = fopen($file, 'r');
            fseek($fh, max(0, filesize($file) - 200_000));
            preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[^\]]*)\]\s+'.$env.'\.(ERROR|CRITICAL|ALERT|EMERGENCY):\s+(.{0,300})/m', (string) stream_get_contents($fh), $m, PREG_SET_ORDER);
            fclose($fh);
            $errors = $errors->concat(array_reverse($m));
            if ($errors->count() >= $limit) {
                break;
            }
        }

        return $errors->take($limit)->map(fn ($x) => ['at' => $this->logTime($x[1]), 'level' => $x[2], 'message' => $x[3]])->values()->all();
    }

    /** @return list<string> o log da aplicação, um arquivo só (single) ou um por dia (daily), do mais novo para o mais antigo */
    protected static function logFiles(): array
    {
        return collect(glob(storage_path('logs/laravel*.log')) ?: [])->sortByDesc(fn (string $f) => [filemtime($f), $f])->values()->all();
    }

    /** Esvazia o log da aplicação (fonte de "Últimos erros"). */
    public function clearErrors(): void
    {
        foreach (self::logFiles() as $file) {
            file_put_contents($file, '');
        }
    }

    /** Horário do log (gravado no fuso do PHP, UTC) em dd/mm/aaaa HH:mm:ss no fuso de exibição. */
    protected function logTime(string $raw): string
    {
        try {
            return Dates::dateTime(Carbon::parse($raw, config('app.timezone')), true);
        } catch (\Throwable) {
            return $raw;
        }
    }

    protected function check(callable $fn): array
    {
        try {
            return ['ok' => (bool) $fn(), 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    protected function safe(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (\Throwable) {
            return null;
        }
    }
}
