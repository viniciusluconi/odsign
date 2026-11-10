<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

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
            $disk = Storage::disk(config('filesystems.documents', 'local'));
            $disk->put('health.txt', 'ok');

            return $disk->get('health.txt') === 'ok';
        });

        return [
            'database' => $db + ['driver' => config('database.default')],
            'cache' => $cache + ['driver' => config('cache.default')],
            'redis' => $redis,
            'storage' => $storage + ['disk' => config('filesystems.documents', 'local')],
            'queue' => ['ok' => true, 'driver' => config('queue.default'), 'pending' => $this->safe(fn () => DB::table('jobs')->count()), 'failed' => $this->safe(fn () => DB::table('failed_jobs')->count())],
        ];
    }

    public function details(): array
    {
        $root = base_path();

        return [
            'app_version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: '1.0.0',
            'laravel' => app()->version(),
            'php' => PHP_VERSION,
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'maintenance' => app()->isDownForMaintenance(),
            'disk_free_gb' => ($f = @disk_free_space($root)) ? round($f / 1073741824, 1) : null,
            'disk_total_gb' => ($t = @disk_total_space($root)) ? round($t / 1073741824, 1) : null,
            'load' => function_exists('sys_getloadavg') ? array_map(fn ($v) => round($v, 2), sys_getloadavg() ?: []) : null,
            'memory' => $this->memory(),
            'qpdf' => (bool) trim((string) @shell_exec('command -v qpdf 2>/dev/null')),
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

    /** Últimas linhas de erro do log da aplicação. */
    public function recentErrors(int $limit = 15): array
    {
        $file = storage_path('logs/laravel.log');
        if (! is_file($file)) {
            return [];
        }
        $size = filesize($file);
        $fh = fopen($file, 'r');
        fseek($fh, max(0, $size - 200_000));
        $chunk = stream_get_contents($fh);
        fclose($fh);
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[^\]]*)\]\s+\w+\.(ERROR|CRITICAL|ALERT|EMERGENCY):\s+(.{0,300})/m', $chunk, $m, PREG_SET_ORDER);

        return collect($m)->reverse()->take($limit)->map(fn ($x) => ['at' => $x[1], 'level' => $x[2], 'message' => $x[3]])->values()->all();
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
