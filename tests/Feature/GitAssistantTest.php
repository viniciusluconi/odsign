<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use App\Services\Git\GitAssistant;
use App\Services\Git\GitRepository;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class GitAssistantTest extends TestCase
{
    protected string $tmp;

    protected string $remote;

    protected string $local;

    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sa = User::factory()->superadmin()->create(['name' => 'Ana Admin', 'email' => 'ana@odsign.test']);
        $this->actingAs($this->sa);

        // "GitHub" local: repositório bare + clone de trabalho com um commit inicial já enviado.
        $this->tmp = sys_get_temp_dir().'/ods-gitassist-'.uniqid();
        $this->remote = "{$this->tmp}/remote.git";
        $this->local = "{$this->tmp}/local";
        mkdir($this->tmp);
        $this->sh($this->tmp, "git init -q --bare -b main {$this->remote} && git clone -q {$this->remote} local");
        $this->config($this->local);
        file_put_contents("{$this->local}/app.txt", "linha 1\nlinha 2\nlinha 3\n");
        $this->sh($this->local, 'git add . && git commit -qm "Inicial" && git push -q origin main');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    protected function sh(string $dir, string $cmd): string
    {
        $res = Process::path($dir)->run($cmd);
        $this->assertTrue($res->successful(), $cmd.': '.$res->errorOutput());

        return trim($res->output());
    }

    protected function config(string $dir): void
    {
        $this->sh($dir, 'git config user.email t@t && git config user.name T && git checkout -q -B main');
    }

    /** IA falsa: devolve as respostas na ordem e guarda os prompts. */
    protected function ai(array $responses): AnthropicService
    {
        return new class('sk-ant-x', null, null, $responses) extends AnthropicService
        {
            public array $prompts = [];

            public function __construct(?string $k, ?string $m, ?string $e, public array $responses)
            {
                parent::__construct($k, $m, $e);
            }

            public function json(string $system, string $prompt, array $schema, int $maxTokens = 32000): array
            {
                $this->prompts[] = $prompt;

                return array_shift($this->responses);
            }
        };
    }

    protected function repo(): GitRepository
    {
        return new GitRepository($this->local, 'token-de-teste');
    }

    public function test_commit_groups_files_and_commits_leftovers(): void
    {
        file_put_contents("{$this->local}/app.txt", "linha 1 alterada\nlinha 2\nlinha 3\n");
        file_put_contents("{$this->local}/busca.vue", "<template>busca</template>\n");
        file_put_contents("{$this->local}/README.md", "docs\n");
        $this->sh($this->local, 'git add app.txt'); // algo já em stage não pode vazar para outro commit

        $ai = $this->ai([['commits' => [
            ['subject' => 'Adiciona busca', 'body' => 'Campo de busca novo.', 'files' => ['busca.vue', 'inexistente.php']],
            ['subject' => 'Ajusta texto do app', 'body' => '', 'files' => ['app.txt', 'busca.vue']],
        ]]]);
        $result = (new GitAssistant($this->repo(), $ai))->commit($this->sa);

        $this->assertSame(['Adiciona busca', 'Ajusta texto do app', 'Inclui demais ajustes pendentes'], array_column($result['commits'], 'message'));
        $this->assertSame([], $this->repo()->pending());
        $this->assertSame("Inclui demais ajustes pendentes\nAjusta texto do app\nAdiciona busca\nInicial", $this->sh($this->local, 'git log --pretty=format:%s'));
        $this->assertSame('busca.vue', $this->sh($this->local, 'git show --name-only --pretty=format: HEAD~2'));
        $this->assertSame('Ana Admin <ana@odsign.test>', $this->sh($this->local, 'git log -1 --pretty=format:"%an <%ae>" HEAD~1'));
        $this->assertStringContainsString('linha 1 alterada', $ai->prompts[0]);
    }

    public function test_sync_pushes_when_ahead(): void
    {
        file_put_contents("{$this->local}/novo.txt", "x\n");
        $this->sh($this->local, 'git add . && git commit -qm "Novo arquivo"');
        $this->assertSame(1, $this->repo()->aheadBehind()['ahead']);

        $result = (new GitAssistant($this->repo(), $this->ai([])))->sync();

        $this->assertSame(1, $result['pushed']);
        $this->assertSame('Novo arquivo', $this->sh($this->tmp, "git --git-dir={$this->remote} log -1 --pretty=format:%s main"));
        $this->assertNull($this->repo()->releaseBlocker());
    }

    public function test_sync_merges_remote_and_resolves_conflict_with_ai(): void
    {
        $this->pushConflictFromAnotherClone();
        file_put_contents("{$this->local}/app.txt", "linha 1 LOCAL\nlinha 2\nlinha 3\n");
        $this->sh($this->local, 'git commit -qam "Mudança local"');

        $ai = $this->ai([['content' => "linha 1 LOCAL e REMOTO\nlinha 2\nlinha 3\n", 'summary' => 'Combinei as duas mudanças.']]);
        $result = (new GitAssistant($this->repo(), $ai))->sync();

        $this->assertSame(1, $result['merged']);
        $this->assertSame([['path' => 'app.txt', 'summary' => 'Combinei as duas mudanças.']], $result['resolved']);
        $this->assertStringContainsString('<<<<<<<', $ai->prompts[0]);
        $this->assertSame("linha 1 LOCAL e REMOTO\nlinha 2\nlinha 3\n", $this->sh($this->tmp, "git --git-dir={$this->remote} show main:app.txt")."\n");
        $this->assertSame(['ahead' => 0, 'behind' => 0, 'remote' => true], $this->repo()->aheadBehind());
    }

    public function test_sync_aborts_merge_when_ai_leaves_markers(): void
    {
        $this->pushConflictFromAnotherClone();
        file_put_contents("{$this->local}/app.txt", "linha 1 LOCAL\nlinha 2\nlinha 3\n");
        $this->sh($this->local, 'git commit -qam "Mudança local"');
        $head = $this->sh($this->local, 'git rev-parse HEAD');

        $ai = $this->ai([['content' => "<<<<<<< HEAD\na\n=======\nb\n>>>>>>> origin/main\n", 'summary' => '']]);
        try {
            (new GitAssistant($this->repo(), $ai))->sync();
            $this->fail('Deveria falhar.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('merge foi desfeito', $e->getMessage());
        }
        $this->assertSame($head, $this->sh($this->local, 'git rev-parse HEAD'));
        $this->assertFileDoesNotExist("{$this->local}/.git/MERGE_HEAD");
        $this->assertSame([], $this->repo()->pending());
    }

    public function test_sync_requires_token_and_clean_tree(): void
    {
        file_put_contents("{$this->local}/app.txt", "linha 1 sem commit\nlinha 2\nlinha 3\n");
        try {
            (new GitAssistant(new GitRepository($this->local, null), $this->ai([])))->sync();
            $this->fail('Deveria exigir o token.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('token do GitHub', $e->getMessage());
        }

        try {
            (new GitAssistant($this->repo(), $this->ai([])))->sync();
            $this->fail('Deveria exigir árvore limpa.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Há alterações sem commit', $e->getMessage());
        }
        $this->assertSame("linha 1 sem commit\nlinha 2\nlinha 3\n", file_get_contents("{$this->local}/app.txt"));
        $this->assertSame('Inicial', $this->sh($this->tmp, "git --git-dir={$this->remote} log -1 --pretty=format:%s main"));
    }

    public function test_release_is_blocked_until_committed_and_pushed(): void
    {
        config(['services.github.require_sync' => true]);
        $this->app->instance(GitRepository::class, $this->repo());
        file_put_contents("{$this->local}/pendente.txt", "x\n");

        $this->getJson(route('superadmin.system.git'))->assertOk()->assertJsonPath('pending', 1)->assertJsonPath('required', true)->assertJsonPath('branch', 'main');
        $this->post(route('superadmin.system.releases.store'), ['version' => '9.0.0', 'notes' => 'n', 'changes' => 'c'])
            ->assertSessionHasErrors(['version' => 'Há 1 alteração(ões) sem commit. Use "Fazer commit" antes de alterar a versão.']);

        $this->sh($this->local, 'git add . && git commit -qm "Pendente"');
        $this->post(route('superadmin.system.releases.store'), ['version' => '9.0.0', 'notes' => 'n', 'changes' => 'c'])->assertSessionHasErrors('version');
        $this->assertStringContainsString('Push GitHub', session('errors')->first('version'));
    }

    public function test_commit_endpoint_reports_missing_ai(): void
    {
        $this->app->instance(GitRepository::class, $this->repo());
        $this->app->instance(AnthropicService::class, new AnthropicService(null));
        file_put_contents("{$this->local}/x.txt", "x\n");

        $this->postJson(route('superadmin.system.git.commit'))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Anthropic'));
    }

    public function test_token_goes_only_in_the_environment_of_authenticated_calls(): void
    {
        Process::fake();
        $repo = new GitRepository($this->local, 'ghp_segredo123');
        $header = 'Authorization: Basic '.base64_encode('x-access-token:ghp_segredo123');

        $repo->run(['ls-remote', '--heads', 'origin'], auth: true);
        $repo->run(['status']);

        Process::assertRan(fn (PendingProcess $p) => in_array('ls-remote', (array) $p->command, true)
            && ! str_contains(implode(' ', (array) $p->command), 'ghp_segredo123')
            && ! str_contains(implode(' ', (array) $p->command), base64_encode('x-access-token:ghp_segredo123'))
            && ($p->environment['GIT_CONFIG_KEY_0'] ?? null) === 'http.extraHeader'
            && ($p->environment['GIT_CONFIG_VALUE_0'] ?? null) === $header);
        Process::assertRan(fn (PendingProcess $p) => in_array('status', (array) $p->command, true) && ! isset($p->environment['GIT_CONFIG_VALUE_0']));
    }

    public function test_git_reads_the_auth_header_from_the_environment(): void
    {
        $repo = new GitRepository($this->local, 'ghp_segredo123');

        $this->assertSame('Authorization: Basic '.base64_encode('x-access-token:ghp_segredo123'), $repo->out(['config', '--get', 'http.extraHeader'], auth: true));
        $this->assertFalse($repo->run(['config', '--get', 'http.extraHeader'], check: false)->successful());
        $this->assertStringNotContainsString('ghp_segredo123', (string) file_get_contents("{$this->local}/.git/config"));
    }

    public function test_timeout_message_never_contains_the_token(): void
    {
        $repo = new GitRepository($this->local, 'ghp_segredo123');
        try {
            $repo->run(['fetch', '--upload-pack=sleep 3;:', 'origin'], auth: true, timeout: 1);
            $this->fail('Deveria estourar o tempo limite.');
        } catch (RuntimeException $e) {
            $this->assertSame('git fetch: tempo limite de 1 s esgotado (sem resposta do GitHub).', $e->getMessage());
        }
    }

    public function test_error_messages_hide_token_and_url_credentials(): void
    {
        $repo = new GitRepository($this->local, 'ghp_segredo123');

        $clean = $repo->clean("fatal: unable to access 'https://x-access-token:ghp_segredo123@github.com/org/repo.git/' (ghp_segredo123)");
        $this->assertSame("fatal: unable to access 'https://github.com/org/repo.git/' (••••)", $clean);

        $this->sh($this->local, 'git remote set-url origin https://usuario:senha@github.com/org/repo.git');
        $this->assertSame('https://github.com/org/repo.git', $repo->remoteUrl());
    }

    public function test_missing_origin_blocks_sync_and_release_with_clear_message(): void
    {
        $this->sh($this->local, 'git remote remove origin');
        $repo = $this->repo();

        $this->assertStringContainsString('não tem remote "origin"', $repo->status()['error']);
        $this->assertStringContainsString('não tem remote "origin"', $repo->releaseBlocker());
        $this->expectExceptionMessage('não tem remote "origin"');
        (new GitAssistant($repo, $this->ai([])))->sync();
    }

    public function test_detached_head_is_reported_and_not_committed(): void
    {
        $this->sh($this->local, 'git checkout -q --detach');
        file_put_contents("{$this->local}/novo.txt", "x\n");
        $repo = $this->repo();

        $this->assertStringContainsString('HEAD destacado', $repo->status()['error']);
        $this->assertFalse($repo->aheadBehind()['remote']);
        try {
            (new GitAssistant($repo, $this->ai([])))->commit($this->sa);
            $this->fail('Deveria recusar o commit.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('HEAD destacado', $e->getMessage());
        }
        $this->assertSame([['status' => '??', 'path' => 'novo.txt', 'from' => null]], $repo->pending());
    }

    public function test_commit_refuses_unresolved_conflicts_without_touching_files(): void
    {
        // Conflito de "stash pop" (sem MERGE_HEAD): o reset do commit gravaria os marcadores de conflito.
        file_put_contents("{$this->local}/app.txt", "linha 1 STASH\nlinha 2\nlinha 3\n");
        $this->sh($this->local, 'git stash -q');
        file_put_contents("{$this->local}/app.txt", "linha 1 COMMIT\nlinha 2\nlinha 3\n");
        $this->sh($this->local, 'git commit -qam "Commit"');
        Process::path($this->local)->run('git stash pop');
        $head = $this->sh($this->local, 'git rev-parse HEAD');
        $content = file_get_contents("{$this->local}/app.txt");
        $this->assertStringContainsString('<<<<<<<', $content);

        $repo = $this->repo();
        $this->assertSame(['app.txt'], $repo->conflicts());
        try {
            (new GitAssistant($repo, $this->ai([])))->commit($this->sa);
            $this->fail('Deveria recusar o commit.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('1 arquivo(s) em conflito (app.txt)', $e->getMessage());
        }
        $this->assertSame($head, $this->sh($this->local, 'git rev-parse HEAD'));
        $this->assertSame($content, file_get_contents("{$this->local}/app.txt"));
        $this->assertStringContainsString('em conflito', $repo->releaseBlocker());
    }

    public function test_interrupted_merge_blocks_commit_sync_and_release(): void
    {
        $this->pushConflictFromAnotherClone();
        file_put_contents("{$this->local}/app.txt", "linha 1 LOCAL\nlinha 2\nlinha 3\n");
        $this->sh($this->local, 'git commit -qam "Mudança local" && git fetch -q origin');
        Process::path($this->local)->run('git merge origin/main');
        $this->assertFileExists("{$this->local}/.git/MERGE_HEAD");
        $repo = $this->repo();

        $this->assertSame('merge', $repo->operationInProgress());
        foreach (['commit', 'sync'] as $action) {
            try {
                $action === 'commit' ? (new GitAssistant($repo, $this->ai([])))->commit($this->sa) : (new GitAssistant($repo, $this->ai([])))->sync();
                $this->fail("{$action} deveria ser recusado.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Há um merge em andamento', $e->getMessage());
            }
        }
        $this->assertFileExists("{$this->local}/.git/MERGE_HEAD");
        $this->assertStringContainsString('merge em andamento', $repo->releaseBlocker());
    }

    public function test_from_integration_prefers_the_active_integration_token(): void
    {
        config(['services.github.token' => null]);
        $this->assertFalse(GitRepository::fromIntegration()->hasToken());

        Integration::create(['type' => 'github', 'credentials' => ['token' => 'ghp_x'], 'active' => false]);
        $this->assertFalse(GitRepository::fromIntegration()->hasToken());

        Integration::where('type', 'github')->update(['active' => true]);
        $this->assertTrue(GitRepository::fromIntegration()->hasToken());
    }

    public function test_integration_test_uses_saved_token_and_reports_missing_origin(): void
    {
        $this->app->instance(GitRepository::class, new GitRepository($this->local, null));

        $this->post(route('superadmin.integrations.test', 'github'))->assertSessionHas('error', 'Falha: Informe o token.');

        Integration::updateOrCreate(['type' => 'github'], ['credentials' => ['token' => 'ghp_segredo123'], 'active' => false]);
        $this->post(route('superadmin.integrations.test', 'github'))->assertSessionHas('success', "Acesso confirmado a {$this->remote}.");
        $this->assertTrue(Integration::where('type', 'github')->value('last_test_ok'));

        $this->sh($this->local, 'git remote remove origin');
        $this->post(route('superadmin.integrations.test', 'github'))->assertSessionHas('error', 'Falha: O repositório não tem remote "origin".');
        $this->assertFalse(Integration::where('type', 'github')->value('last_test_ok'));
    }

    protected function pushConflictFromAnotherClone(): void
    {
        $this->sh($this->tmp, "git clone -q {$this->remote} outro");
        $this->config("{$this->tmp}/outro");
        file_put_contents("{$this->tmp}/outro/app.txt", "linha 1 REMOTO\nlinha 2\nlinha 3\n");
        $this->sh("{$this->tmp}/outro", 'git commit -qam "Mudança remota" && git push -q origin main');
    }
}
