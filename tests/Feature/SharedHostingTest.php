<?php

namespace Tests\Feature;

use App\Models\ModuleReview;
use App\Models\User;
use App\Services\Host\HostAgent;
use App\Services\Pdf\DocumentConverter;
use App\Services\Pdf\PdfService;
use App\Services\Review\CheckRunner;
use App\Services\Review\ModuleReviewService;
use App\Support\Hosting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Hospedagem compartilhada (HOSTING=shared, docs/hostinger.md): as filas e o agente pelo agendador, os binários pela
 * pasta do usuário, as verificações de frontend direto com o Node dela, o host da Hostinger só para leitura e o agente
 * de troca de versão (scripts/hostinger/agent.sh) e o backup (scripts/hostinger/backup-db.sh) no protocolo da VPS.
 */
class SharedHostingTest extends TestCase
{
    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir().'/odsign-shared-'.uniqid();
        File::ensureDirectoryExists($this->tmp);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    /** Script executável de mentira em $this->tmp (o "binário" da pasta do usuário). */
    protected function fakeBinary(string $name, string $body = 'exit 0'): string
    {
        $path = "{$this->tmp}/bin/{$name}";
        File::ensureDirectoryExists(dirname($path));
        File::put($path, "#!/bin/sh\n{$body}\n");
        chmod($path, 0755);

        return $path;
    }

    /** @return list<string> */
    protected function scheduledCommands(): array
    {
        $this->artisan('schedule:list')->assertSuccessful();

        return array_map(fn ($event) => (string) $event->command, app(Schedule::class)->events());
    }

    public function test_shared_hosting_runs_both_queues_the_agent_and_the_backup_from_the_scheduler(): void
    {
        config(['hosting.mode' => 'shared', 'hosting.queue_max_time' => 50]);
        $commands = $this->scheduledCommands();

        $default = array_filter($commands, fn ($c) => str_contains($c, 'queue:work') && ! str_contains($c, '--queue=assistant'));
        $assistant = array_filter($commands, fn ($c) => str_contains($c, 'queue:work') && str_contains($c, '--queue=assistant'));
        $this->assertNotEmpty($default);
        $this->assertNotEmpty($assistant);
        $this->assertStringContainsString('--max-time=50', reset($default));
        $this->assertStringContainsString('--tries=3', reset($default));
        $this->assertStringContainsString('--timeout=160', reset($assistant));
        $this->assertNotEmpty(array_filter($commands, fn ($c) => str_contains($c, 'scripts/hostinger/agent.sh')));
        $this->assertNotEmpty(array_filter($commands, fn ($c) => str_contains($c, 'scripts/hostinger/backup-db.sh')));
    }

    public function test_docker_keeps_workers_and_agents_out_of_the_scheduler(): void
    {
        config(['hosting.mode' => 'docker']);
        $commands = $this->scheduledCommands();

        $this->assertSame([], array_values(array_filter($commands, fn ($c) => str_contains($c, 'queue:work') || str_contains($c, 'scripts/hostinger'))));
        $this->assertNotEmpty(array_filter($commands, fn ($c) => str_contains($c, 'proofs:sweep')));
    }

    public function test_binaries_come_from_an_absolute_path_or_the_path(): void
    {
        $qpdf = $this->fakeBinary('qpdf');
        $this->assertSame($qpdf, Hosting::binary($qpdf, 'qpdf'));
        $this->assertNull(Hosting::binary("{$this->tmp}/bin/nao-existe", 'qpdf'));
        File::put("{$this->tmp}/bin/sem-permissao", 'x');
        $this->assertNull(Hosting::binary("{$this->tmp}/bin/sem-permissao", 'qpdf'));
        $this->assertNotNull(Hosting::binary(null, 'sh'));
        $this->assertNull(Hosting::binary('', 'odsign-binario-que-nao-existe'));
    }

    public function test_php_cli_comes_from_the_env_on_shared_hosting(): void
    {
        config(['hosting.php' => '/opt/alt/php83/usr/bin/php']);
        $this->assertSame('/opt/alt/php83/usr/bin/php', Hosting::php());
        config(['hosting.php' => null]);
        $this->assertSame(PHP_BINARY, Hosting::php());
    }

    public function test_pdfs_are_normalized_by_the_qpdf_of_the_user_folder(): void
    {
        // qpdf --decrypt --object-streams=disable --compress-streams=y <entrada> <saída>
        config(['services.qpdf.binary' => $this->fakeBinary('qpdf', 'cp "$4" "$5"')]);
        $in = "{$this->tmp}/entrada.pdf";
        File::put($in, "%PDF-1.4\n%%EOF\n");

        $out = app(PdfService::class)->normalize($in);

        $this->assertNotSame($in, $out);
        $this->assertFileEquals($in, $out);
        @unlink($out);
    }

    public function test_without_qpdf_the_pdf_is_used_as_sent(): void
    {
        config(['services.qpdf.binary' => "{$this->tmp}/bin/qpdf-ausente"]);
        $in = "{$this->tmp}/entrada.pdf";
        File::put($in, "%PDF-1.4\n%%EOF\n");

        $this->assertNull(PdfService::qpdf());
        $this->assertSame($in, app(PdfService::class)->normalize($in));
    }

    public function test_libreoffice_comes_from_the_configured_path(): void
    {
        $soffice = $this->fakeBinary('AppRun');
        $converter = new class(app(PdfService::class)) extends DocumentConverter
        {
            public function binary(): ?string
            {
                return $this->soffice();
            }
        };

        config(['services.libreoffice.binary' => $soffice]);
        $this->assertSame($soffice, $converter->binary());
        config(['services.libreoffice.binary' => "{$this->tmp}/bin/sem-libreoffice"]);
        $this->assertNull($converter->binary());
    }

    public function test_frontend_checks_run_here_with_the_node_of_the_hosting(): void
    {
        config(['hosting.mode' => 'shared', 'hosting.node' => $node = $this->fakeBinary('node')]);
        File::ensureDirectoryExists("{$this->tmp}/app/node_modules");
        Process::fake(['*' => Process::result('ok')]);
        $checks = new CheckRunner("{$this->tmp}/app", "{$this->tmp}/review");

        $this->assertTrue($checks->hostAgentInstalled());
        $this->assertTrue($checks->run('eslint')['ok']);

        Process::assertRan(fn ($p) => in_array('eslint', (array) $p->command, true)
            && in_array('PATH='.dirname($node).':'.(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'), (array) $p->command, true));
        // nada de pedido ao agente do host
        $this->assertSame([], glob("{$this->tmp}/review/checks/*") ?: []);
    }

    public function test_frontend_checks_install_the_dependencies_once_when_node_modules_is_missing(): void
    {
        config(['hosting.mode' => 'shared', 'hosting.node' => $this->fakeBinary('node')]);
        File::ensureDirectoryExists("{$this->tmp}/app");
        Process::fake(['*' => Process::result('ok')]);

        (new CheckRunner("{$this->tmp}/app", "{$this->tmp}/review"))->run('vue_tsc');

        Process::assertRan(fn ($p) => in_array('ci', (array) $p->command, true) && in_array('npm', (array) $p->command, true));
        Process::assertRan(fn ($p) => in_array('vue-tsc', (array) $p->command, true));
    }

    public function test_without_node_the_review_blocker_explains_the_shared_hosting_setup(): void
    {
        config(['hosting.mode' => 'shared', 'hosting.node' => "{$this->tmp}/bin/sem-node"]);
        $checks = new CheckRunner("{$this->tmp}/app", "{$this->tmp}/review");
        $this->assertFalse($checks->hostAgentInstalled());
        $this->app->instance(CheckRunner::class, $checks);

        $blockers = implode("\n", app(ModuleReviewService::class)->blockers());
        $this->assertStringContainsString('HOSTING_NODE_BIN', $blockers);
        $this->assertStringNotContainsString('install-check-agent.sh', $blockers);
    }

    public function test_review_is_launched_with_the_php_cli_of_the_hosting(): void
    {
        config(['hosting.php' => '/opt/alt/php83/usr/bin/php']);
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $review = ModuleReview::create(['feature_key' => 'contacts', 'status' => 'queued', 'requested_by' => User::factory()->superadmin()->create()->id]);

        app(ModuleReviewService::class)->launch($review);

        Process::assertRan(fn ($p) => str_contains($command = implode(' ', (array) $p->command), "odsign:review-module {$review->id}")
            && str_contains($command, "'/opt/alt/php83/usr/bin/php' artisan")
            && str_contains($command, 'command -v setsid'));
    }

    public function test_host_name_and_dns_belong_to_the_hosting_company(): void
    {
        config(['hosting.mode' => 'shared']);
        $dir = "{$this->tmp}/host";
        $this->app->instance(HostAgent::class, new HostAgent($dir));
        $this->actingAs(User::factory()->superadmin()->create());

        $this->get(route('superadmin.settings.vps'))->assertInertia(fn ($p) => $p->component('Superadmin/Settings/Vps')->where('agent.shared', true));
        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => 'app.odsign.io'])->assertSessionHasErrors('hostname');
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['1.1.1.1']])->assertSessionHasErrors('servers');
        $this->assertSame([], glob("{$dir}/requests/*") ?: []);
    }

    /** Projeto mínimo para os scripts da hospedagem (os scripts de verdade, copiados; .env e VERSION de teste). */
    protected function project(string $env = ''): string
    {
        $root = "{$this->tmp}/projeto";
        File::ensureDirectoryExists("{$root}/scripts/hostinger");
        foreach (['lib.sh', 'agent.sh', 'backup-db.sh'] as $script) {
            File::copy(base_path("scripts/hostinger/{$script}"), "{$root}/scripts/hostinger/{$script}");
        }
        File::put("{$root}/VERSION", "1.0.0\n");
        File::put("{$root}/composer.phar", "<?php\n");
        File::put("{$root}/.env", "APP_URL=https://odsign.test\nHOSTING=shared\nHOSTING_PHP_BIN=".PHP_BINARY."\nHOSTING_COMPOSER_BIN={$root}/composer.phar\n{$env}");
        File::ensureDirectoryExists("{$root}/storage/app");
        File::ensureDirectoryExists("{$root}/storage/framework");

        return $root;
    }

    public function test_agent_marks_itself_installed_and_runs_a_version_change_like_the_vps_agent(): void
    {
        $root = $this->project();
        $run = fn () => Process::env(['ODSIGN_ROOT' => $root, 'DEPLOY_DRY_RUN' => '1'])->path($root)->run(['bash', "{$root}/scripts/hostinger/agent.sh"]);

        // sem pedidos: só o sinal de que o agente roda (o painel deixa de avisar que falta o agente)
        $this->assertTrue($run()->successful());
        $this->assertFileExists("{$root}/storage/app/deploy/agent-installed");

        File::put("{$root}/storage/app/deploy/requests/7.changelog.md", "## [1.0.1]\n");
        File::put("{$root}/storage/app/deploy/requests/7.version", "1.0.1\n");
        $this->assertTrue($run()->successful());

        $this->assertSame('success', trim(File::get("{$root}/storage/app/deploy/status/7.status")));
        $log = File::get("{$root}/storage/app/deploy/status/7.log");
        $this->assertStringContainsString('Versão 1.0.0 -> 1.0.1', $log);
        $this->assertStringContainsString('composer.phar install', $log);
        $this->assertStringContainsString('artisan migrate --force', $log);
        $this->assertStringContainsString('artisan optimize', $log);
        $this->assertFileExists("{$root}/storage/app/deploy/requests/done/7.version");
        // simulação: nada muda no projeto
        $this->assertSame("1.0.0\n", File::get("{$root}/VERSION"));
    }

    public function test_agent_refuses_an_invalid_version(): void
    {
        $root = $this->project();
        File::ensureDirectoryExists("{$root}/storage/app/deploy/requests");
        File::put("{$root}/storage/app/deploy/requests/8.version", "1.0;rm -rf /\n");

        Process::env(['ODSIGN_ROOT' => $root, 'DEPLOY_DRY_RUN' => '1'])->path($root)->run(['bash', "{$root}/scripts/hostinger/agent.sh"]);

        $this->assertSame('failed', trim(File::get("{$root}/storage/app/deploy/status/8.status")));
        $this->assertStringContainsString('Versão inválida.', File::get("{$root}/storage/app/deploy/status/8.log"));
    }

    public function test_backup_reports_the_failure_where_the_panel_reads_it(): void
    {
        $root = $this->project("DB_CONNECTION=sqlite\nHOSTING_BACKUP_DIR={$this->tmp}/backups\n");

        $result = Process::env(['ODSIGN_ROOT' => $root])->path($root)->run(['bash', "{$root}/scripts/hostinger/backup-db.sh"]);

        $this->assertFalse($result->successful());
        $this->assertStringContainsString('DB_CONNECTION não é mysql', File::get("{$root}/storage/app/backup/last-error"));
        $this->assertFileDoesNotExist("{$root}/storage/app/backup/last-success");
    }
}
