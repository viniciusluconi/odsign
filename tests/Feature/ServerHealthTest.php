<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\IntegrationConfigurator;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Pdf\DocumentConverter;
use App\Services\Pdf\PageInk;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Services\SystemInfo;
use App\Support\Queues;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** O servidor diz quando algo parou, e um serviço que não responde nunca segura o site. */
class ServerHealthTest extends TestCase
{
    public function test_storage_that_does_not_answer_fails_in_seconds(): void
    {
        $disk = IntegrationConfigurator::s3Disk(['bucket' => 'docs', 'key' => 'k', 'secret' => 's', 'endpoint' => 'http://127.0.0.1:1']);
        foreach ([$disk, config('filesystems.disks.s3')] as $config) {
            $this->assertLessThanOrEqual(5, $config['http']['connect_timeout']);
            $this->assertLessThanOrEqual(10, $config['http']['curl'][CURLOPT_LOW_SPEED_TIME]);
            $this->assertSame(1, $config['retries']);
        }

        // Um "S3" que aceita a conexão e nunca responde. A espera de verdade é de 10 s por tentativa; aqui, 1 s.
        $mute = proc_open([PHP_BINARY, '-r', '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n"; $c = []; while (true) { if ($x = @stream_socket_accept($s, 30)) { $c[] = $x; } }'], [1 => ['pipe', 'w']], $pipes);
        try {
            $disk['endpoint'] = 'http://'.trim((string) fgets($pipes[1]));
            $disk['http']['curl'][CURLOPT_LOW_SPEED_TIME] = 1;
            $disk['http']['read_timeout'] = 1;
            config(['filesystems.disks.s3' => $disk + ['throw' => false], 'filesystems.documents' => 's3']);
            Storage::forgetDisk('s3');
            $start = microtime(true);
            foreach (['get' => ['x.pdf'], 'put' => ['x.pdf', 'conteúdo']] as $method => $args) {
                try {
                    app(DocumentStorage::class)->{$method}(...$args);
                    $this->fail('Sem resposta do armazenamento, a operação não pode dar certo.');
                } catch (DocumentStorageException) {
                }
            }
            $this->assertLessThan(30, microtime(true) - $start);
        } finally {
            proc_terminate($mute, 9);
            proc_close($mute);
        }
    }

    public function test_stopped_queue_and_scheduler_show_as_a_problem(): void
    {
        config(['queue.default' => 'database']);
        $info = app(SystemInfo::class);
        $job = fn (int $minutes, ?int $reserved = null, string $queue = 'default') => DB::table('jobs')->insert(['queue' => $queue, 'payload' => '{}', 'attempts' => 0, 'reserved_at' => $reserved, 'available_at' => now()->subMinutes($minutes)->getTimestamp(), 'created_at' => now()->getTimestamp()]);

        Cache::forever(SystemInfo::SCHEDULER_SEEN, now()->getTimestamp());
        $job(3);
        $job(-30); // agendado para depois
        $job(40, now()->getTimestamp()); // em andamento
        $this->assertTrue($info->health()['queue']['ok']);
        $this->assertTrue($info->health()['scheduler']['ok']);
        $this->artisan('system:check')->assertExitCode(0);

        // Em qualquer fila: a dos webhooks é a última da vez, e parada também aparece.
        foreach ([Queues::CODES, 'default', Queues::SLOW, Queues::WEBHOOKS] as $queue) {
            $job(11, null, $queue);
            $this->assertFalse($info->health()['queue']['ok']);
            $this->assertSame(4, $info->health()['queue']['pending']);
            $this->artisan('system:check')->expectsOutputToContain("há trabalho esperando há 11 min na fila {$queue}")->assertExitCode(1);
            DB::table('jobs')->where('available_at', '<=', now()->subMinutes(11)->getTimestamp())->whereNull('reserved_at')->delete();
        }
        DB::table('jobs')->delete();

        // Pego por um processo que morreu no meio: conta desde o fim da reserva, quando volta a estar pronto.
        $reserve = config('queue.connections.database.retry_after');
        $job(60, now()->getTimestamp() - $reserve - 9 * 60);
        $this->assertTrue($info->health()['queue']['ok']);
        $job(60, now()->getTimestamp() - $reserve - 11 * 60);
        $this->artisan('system:check')->expectsOutputToContain('há trabalho esperando há 11 min na fila default')->assertExitCode(1);
        DB::table('jobs')->delete();

        $this->travel(6)->minutes();
        $this->assertFalse($info->health()['scheduler']['ok']);
        $this->artisan('system:check')->expectsOutputToContain('a última volta foi há 6 min')->assertExitCode(1);

        // O agendador volta a rodar e grava a hora.
        $this->artisan('schedule:run');
        $this->assertTrue($info->health()['scheduler']['ok']);
    }

    public function test_the_team_hears_about_the_stopped_queue_from_outside_the_app(): void
    {
        $team = User::factory()->create(['is_superadmin' => true]);

        $this->artisan('odsign:security-alert', ['event' => 'queue'])->assertSuccessful();

        $this->assertSame(1, UserNotification::where('user_id', $team->id)->where('type', 'platform.security')->count());
        $this->assertStringContainsString('system:check', File::get(base_path('scripts/security-monitor.sh')));
    }

    /** Um aviso que o app não aceita (fora do ar, ou da versão anterior, que não o conhece) não cala os seguintes. */
    public function test_a_refused_alert_does_not_hide_the_failed_backup(): void
    {
        $dir = sys_get_temp_dir().'/monitor-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$dir}/bin");
        $docker = 'case "$*" in *"security-alert queue"*) exit 2 ;; *system:check*) exit 1 ;; *security-alert*) echo "aviso: ${*: -1}" ;; *"ps -q"*) echo abc ;; *inspect*) echo 127.0.0.1 ;; esac';
        foreach (['docker' => $docker, 'curl' => 'case "$*" in *http_code*) printf 403 ;; esac', 'systemctl' => '[[ $* != *is-failed* ]]', 'journalctl' => '', 'logger' => ''] as $name => $body) {
            File::put("{$dir}/bin/{$name}", "#!/bin/bash\n{$body}\n");
            chmod("{$dir}/bin/{$name}", 0700);
        }
        try {
            $run = Process::env(['PATH' => "{$dir}/bin:".getenv('PATH'), 'ODSIGN_SECURITY_STATE' => $dir, 'ODSIGN_HOST_FIREWALL' => 'none'])->run(['bash', base_path('scripts/security-monitor.sh')]);

            $this->assertSame([0, "aviso: backup\n"], [$run->exitCode(), $run->output()], $run->errorOutput());
            // Só o que chegou espera um dia para ser repetido.
            $this->assertSame(["{$dir}/alert-backup"], glob("{$dir}/alert-*"));
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** O domínio curto parado: os links que já saíram não abrem. Sem o domínio no .env, nada é conferido. */
    public function test_the_team_hears_that_the_short_domain_stopped(): void
    {
        $dir = sys_get_temp_dir().'/monitor-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$dir}/bin");
        $docker = 'case "$*" in *security-alert*) echo "aviso: ${*: -1}" ;; *"ps -q"*) echo abc ;; *inspect*) echo 127.0.0.1 ;; esac';
        foreach (['docker' => $docker, 'curl' => 'case "$*" in *http_code*) printf 403 ;; *https://ods.li/robots.txt*) exit 22 ;; esac', 'systemctl' => '[[ $* != *is-failed* ]]', 'journalctl' => '', 'logger' => ''] as $name => $body) {
            File::put("{$dir}/bin/{$name}", "#!/bin/bash\n{$body}\n");
            chmod("{$dir}/bin/{$name}", 0700);
        }
        $monitor = fn () => Process::path($dir)->env(['PATH' => "{$dir}/bin:".getenv('PATH'), 'ODSIGN_SECURITY_STATE' => $dir, 'ODSIGN_HOST_FIREWALL' => 'none'])
            ->run(['bash', base_path('scripts/security-monitor.sh')])->throw()->output();
        try {
            $this->assertSame("aviso: backup\n", $monitor());
            File::put("{$dir}/.env", "SHORT_DOMAIN=\n");
            $this->assertSame('', $monitor());
            File::put("{$dir}/.env", "APP_URL=https://app.odsign.test\nSHORT_DOMAIN=\"ods.li\"\n");
            $this->assertSame("aviso: short_domain\n", $monitor());
            $this->assertArrayHasKey('short_domain', PlatformAlerts::SECURITY_EVENTS);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_every_foreign_key_has_an_index(): void
    {
        $missing = [];
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            $indexes = collect(Schema::getIndexes($table['name']));
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                if (! $indexes->contains(fn (array $i) => array_slice($i['columns'], 0, count($key['columns'])) === $key['columns'])) {
                    $missing[] = $table['name'].'.'.implode('+', $key['columns']);
                }
            }
        }

        $this->assertSame([], $missing, 'O PostgreSQL não cria o índice da chave estrangeira: crie na migração.');
    }

    public function test_new_version_migrates_before_the_new_code_answers(): void
    {
        $root = sys_get_temp_dir().'/odsign-deploy-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists("{$root}/storage/app/deploy/requests");
        try {
            File::put("{$root}/VERSION", "1.0.0\n");
            File::put("{$root}/.env", "APP_VERSION=1.0.0\n");
            File::put("{$root}/docker-compose.yml", "services: {}\n");
            File::put("{$root}/CHANGELOG.md", "# Histórico de versões\n");
            File::put("{$root}/storage/app/deploy/requests/3.version", "1.0.1\n");

            Process::env(['ODSIGN_ROOT' => $root, 'ODSIGN_LOCK_DIR' => "{$root}/lock", 'DEPLOY_DRY_RUN' => '1'])->run(['bash', base_path('scripts/deploy-agent.sh')])->throw();

            $log = File::get("{$root}/storage/app/deploy/status/3.log");
            $this->assertSame('success', trim(File::get("{$root}/storage/app/deploy/status/3.status")), $log);
            $migrate = strpos($log, 'artisan migrate --force');
            $this->assertNotFalse($migrate);
            $this->assertGreaterThan($migrate, (int) strpos($log, 'up -d'));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_worker_does_not_start_without_the_integrations(): void
    {
        config(['database.connections.fora' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x']]);
        $default = config('database.default');
        $argv = $_SERVER['argv'];
        config(['database.default' => 'fora']);
        try {
            // No site, uma falha do banco aqui não pode virar erro em todas as páginas.
            app(IntegrationConfigurator::class)->apply();

            $_SERVER['argv'] = ['artisan', 'queue:work'];
            $this->expectException(\Throwable::class);
            app(IntegrationConfigurator::class)->apply();
        } finally {
            $_SERVER['argv'] = $argv;
            config(['database.default' => $default]);
        }
    }

    /** Depois da troca de versão não há registro do agendador: a contagem começa na primeira conferência, e a falta aparece em minutos. */
    public function test_a_scheduler_that_never_came_back_and_a_dead_database_are_not_fine(): void
    {
        Cache::forget(SystemInfo::SCHEDULER_SEEN);
        $this->artisan('system:check')->assertExitCode(0);
        $this->travel(5)->minutes();
        $this->artisan('system:check')->expectsOutputToContain('a última volta foi há 5 min')->assertExitCode(1);

        $this->artisan('schedule:run');
        $database = config('database.default');
        config(['queue.default' => 'database', 'database.default' => 'fora', 'database.connections.fora' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 9, 'database' => 'x', 'username' => 'x', 'password' => 'x']]);
        $this->artisan('system:check')->expectsOutputToContain('O banco não respondeu.')->assertExitCode(1);
        config(['database.default' => $database]);
    }

    /** O Ghostscript e o LibreOffice guardam pedaços do documento enquanto trabalham: na pasta do pedido, que é apagada também quando eles não terminam. */
    public function test_document_tools_keep_their_scraps_in_the_folder_that_is_deleted(): void
    {
        $tmp = sys_get_temp_dir();
        $tool = "{$tmp}/ferramenta-".bin2hex(random_bytes(6));
        File::put($tool, "#!/bin/sh\necho trecho > \"\$TMPDIR/pedaco\"\necho \"\$TMPDIR\" >> {$tool}.log\nexit 1\n");
        File::put($pdf = "{$tool}.pdf", 'Contrato');
        chmod($tool, 0700);
        config(['services.ghostscript.binary' => $tool, 'services.libreoffice.binary' => $tool, 'services.gotenberg.url' => null]);
        try {
            $ink = PageInk::open($pdf);
            $this->assertFalse($ink->knows(1), 'a página que não pôde ser lida não conta como em branco');
            $ink->close();
            try {
                app(DocumentConverter::class)->toPdf(new UploadedFile($pdf, 'contrato.txt', null, null, true));
                $this->fail('A conversão deveria falhar.');
            } catch (\RuntimeException $e) {
                $this->assertSame(DocumentConverter::FAILED, $e->getMessage());
            }

            $dirs = file("{$tool}.log", FILE_IGNORE_NEW_LINES);
            $this->assertStringStartsWith("{$tmp}/odr", $dirs[0]);
            $this->assertStringStartsWith("{$tmp}/odc", $dirs[1]);
            $this->assertSame([], array_values(array_filter($dirs, 'file_exists')));
        } finally {
            File::delete([$tool, "{$tool}.log", $pdf]);
        }
    }

    public function test_old_leftovers_are_cleaned_every_hour(): void
    {
        config(['cache.default' => 'database']);
        DB::table('cache')->insert([['key' => 'vencida', 'value' => 'x', 'expiration' => now()->subHour()->getTimestamp()], ['key' => 'vale', 'value' => 'x', 'expiration' => now()->addHour()->getTimestamp()]]);
        foreach (['velha' => 31, 'nova' => 2] as $uuid => $days) {
            DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()->subDays($days)]);
        }
        $old = array_map(fn (string $prefix) => tempnam(sys_get_temp_dir(), $prefix), ['odt', 'odp', 'odj']);
        $new = [tempnam(sys_get_temp_dir(), 'odt'), tempnam(sys_get_temp_dir(), 'ca_dompdf_img_'), tempnam(sys_get_temp_dir(), 'php')];
        // Os do DomPDF levam a foto do documento pessoal e a selfie sem cifra; o php*, o arquivo de um envio que parou no meio.
        foreach (['__tcpdf_', 'ca_dompdf_img_', 'bg_dompdf_img_', 'cpdf_img_', 'cpdf_subset_', 'dompdf-font-', 'php', 'php1c9k2f7a'] as $prefix) {
            $old[] = tempnam(sys_get_temp_dir(), $prefix);
        }
        foreach ($old as $file) {
            touch($file, now()->subHours(4)->getTimestamp());
        }
        // Cada contêiner tem o próprio /tmp, e a limpeza roda no do agendador: os quatro do PHP dividem um volume (queue-fast copia a queue).
        $compose = File::get(base_path('docker-compose.yml'));
        foreach (['app', 'queue', 'scheduler'] as $service) {
            $this->assertMatchesRegularExpression('/\n  '.$service.':( &queue)?\n(    .*\n)*?      - temporarios:\/tmp\n/', $compose, $service);
        }
        try {
            $this->artisan('system:prune')->assertSuccessful();

            $this->assertSame(['vale'], DB::table('cache')->whereIn('key', ['vencida', 'vale'])->pluck('key')->all());
            $this->assertSame(['nova'], DB::table('failed_jobs')->pluck('uuid')->all());
            $this->assertSame([], array_values(array_filter($old, 'file_exists')));
            $this->assertSame($new, array_values(array_filter($new, 'file_exists')));
        } finally {
            array_map(fn (string $file) => @unlink($file), [...$old, ...$new]);
        }
    }
}
