<?php

namespace Tests\Feature;

use App\Models\AppRelease;
use App\Models\Integration;
use App\Models\User;
use App\Services\Ai\AiReadingFailed;
use App\Services\Ai\TextWriter;
use App\Services\Deploy\ReleaseService;
use App\Services\Git\GitRepository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/** As faíscas do modal Alterar versão (docs/superadmin.md): o texto sai dos commits feitos desde a versão no ar. */
class ReleaseNotesAiTest extends TestCase
{
    protected string $dir;

    /** @var list<array{model: string, effort: string, system: string, content: string}> */
    protected array $asked = [];

    /** @var array<string, mixed>|\Throwable */
    protected array|\Throwable $answer = ['notes' => ' Convites mais rápidos. '];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ods-notas-'.uniqid();
        mkdir($this->dir);
        $this->git('init', '-q', '-b', 'main');
        file_put_contents("{$this->dir}/VERSION", "1.0.0\n");
        $this->commit('Trabalho da versão 1.0.0');
        $this->app->instance(GitRepository::class, new GitRepository($this->dir));
        $this->app->instance(ReleaseService::class, new ReleaseService("{$this->dir}/deploy", "{$this->dir}/VERSION"));

        $ask = function (array $call): array {
            $this->asked[] = $call;

            return $this->answer instanceof \Throwable ? throw $this->answer : $this->answer;
        };
        $this->app->instance(TextWriter::class, new class($ask) implements TextWriter
        {
            public function __construct(protected \Closure $ask) {}

            public function write(string $apiKey, string $model, string $effort, string $system, string $content, array $schema, int $timeout): array
            {
                return ($this->ask)(compact('model', 'effort', 'system', 'content'));
            }
        });
        Integration::updateOrCreate(['type' => 'anthropic'], ['active' => true, 'credentials' => ['api_key' => 'sk-ant-teste']]);
        $this->actingAs(User::factory()->superadmin()->create());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    protected function git(string ...$args): void
    {
        Process::path($this->dir)->run(['git', '-c', 'user.name=Fulana', '-c', 'user.email=fulana@exemplo.test', '-c', 'commit.gpgsign=false', ...$args])->throw();
    }

    protected function commit(string $message): void
    {
        file_put_contents("{$this->dir}/arquivo-".uniqid().'.txt', $message);
        $this->git('add', '-A');
        $this->git('commit', '-q', '-m', $message);
    }

    protected function write(string $field = 'notes')
    {
        return $this->postJson(route('superadmin.system.releases.write'), ['field' => $field]);
    }

    public function test_each_field_is_written_from_the_commits_after_the_version_without_people(): void
    {
        $this->commit("Convite sai na hora\n\nDetalhe com contato@exemplo.test.\n\nCo-Authored-By: Beltrano <beltrano@exemplo.test>");

        $this->write()->assertOk()->assertExactJson(['text' => 'Convites mais rápidos.']);
        $this->assertSame(['claude-sonnet-5-6', 'medium'], [$this->asked[0]['model'], $this->asked[0]['effort']]);
        $this->assertStringContainsString('notas da revisão', $this->asked[0]['system']);
        $this->assertStringContainsString('Convite sai na hora', $this->asked[0]['content']);
        $this->assertStringNotContainsString('Trabalho da versão', $this->asked[0]['content']);
        foreach (['Fulana', 'Beltrano', '@exemplo.test'] as $person) {
            $this->assertStringNotContainsString($person, $this->asked[0]['content']);
        }

        // Uma por linha, sem o marcador, como o campo pede.
        $this->answer = ['changes' => ['- Convite na hora', "Lembrete\nno prazo", ' ']];
        $this->write('changes')->assertOk()->assertExactJson(['text' => "Convite na hora\nLembrete no prazo"]);
        $this->assertDatabaseHas('activity_log', ['action' => 'system_release_ai', 'description' => 'Alterações realizadas']);
    }

    public function test_the_commit_that_brings_the_panel_version_counts_as_new_work(): void
    {
        $this->write()->assertJsonValidationErrors(['notes' => 'Nenhum commit novo desde a versão 1.0.0.']);

        // Na troca pelo painel, o agente muda o VERSION depois do deploy, e ele entra no commit seguinte.
        AppRelease::create(['version' => '1.0.1', 'previous_version' => '1.0.0', 'notes' => 'n', 'changes' => ['c'], 'status' => 'success']);
        $this->commit('Já publicado na 1.0.1');
        file_put_contents("{$this->dir}/VERSION", "1.0.1\n");
        $this->write()->assertJsonValidationErrors(['notes' => 'Nenhum commit novo desde a versão 1.0.1.']);
        $this->commit('Novidade depois da 1.0.1');

        $this->write()->assertOk();
        $this->assertStringContainsString('Novidade depois da 1.0.1', $this->asked[0]['content']);
        $this->assertStringNotContainsString('Já publicado', $this->asked[0]['content']);
    }

    public function test_a_failure_becomes_the_message_of_the_field(): void
    {
        $this->commit('Algo novo');
        $this->answer = new AiReadingFailed('Sem resposta da API da Anthropic (tempo esgotado ou falha de conexão).');
        $this->write('changes')->assertUnprocessable()->assertJsonValidationErrors(['changes' => 'Sem resposta da API']);
        $this->answer = ['notes' => ''];
        $this->write()->assertJsonValidationErrors(['notes' => 'escreva à mão']);
        $this->write('version')->assertJsonValidationErrors('field');
        $this->assertDatabaseMissing('activity_log', ['action' => 'system_release_ai']);
    }

    public function test_the_sparks_need_the_integration_and_the_system_module(): void
    {
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->where('system.releaseAi', true));
        Integration::where('type', 'anthropic')->update(['active' => false]);
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->where('system.releaseAi', false));
        $this->write()->assertJsonValidationErrors(['notes' => 'Ligue a Anthropic']);
        $this->assertSame([], $this->asked);

        $this->actingAs(User::factory()->create());
        $this->write()->assertForbidden();
    }
}
