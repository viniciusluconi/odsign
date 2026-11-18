<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use App\Services\Ai\ReleaseNotesGenerator;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AnthropicIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->superadmin()->create());
    }

    public function test_integration_saves_key_masked_and_validates_model(): void
    {
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => ['api_key' => 'sk-ant-segredo-1234', 'model' => 'gpt-4']])->assertSessionHasErrors('credentials.model');

        $this->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => ['api_key' => 'sk-ant-segredo-1234', 'model' => null]])->assertSessionHas('success');
        $i = Integration::where('type', 'anthropic')->first();
        $this->assertSame('sk-ant-segredo-1234', $i->credential('api_key'));
        $this->assertSame(AnthropicService::DEFAULT_MODEL, $i->credential('model'));
        $this->assertSame('medium', $i->credential('effort'));
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['credentials' => ['effort' => 'turbo']])->assertSessionHasErrors('credentials.effort');
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => ['effort' => 'high']])->assertSessionHas('success');

        $this->get(route('superadmin.integrations.index', ['tab' => 'anthropic']))->assertInertia(fn ($p) => $p
            ->where('integrations.anthropic.credentials.api_key', '••••1234')
            ->has('anthropicModels', count(AnthropicService::MODELS))->has('anthropicEfforts', 5));

        $ai = AnthropicService::fromIntegration();
        $this->assertTrue($ai->configured());
        $this->assertSame('claude-opus-5-5', $ai->model());
        $this->assertSame('high', $ai->effort());
        $this->assertSame('medium', (new AnthropicService('k', null, 'invalido'))->effort());
        $this->get(route('superadmin.system.dashboard'))->assertInertia(fn ($p) => $p->where('system.ai.configured', true));
    }

    public function test_generate_requires_configured_integration(): void
    {
        $this->app->instance(AnthropicService::class, new AnthropicService(null));
        $this->postJson(route('superadmin.system.releases.generate'), ['kind' => 'notes'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Integrações'));
        $this->postJson(route('superadmin.system.releases.generate'), ['kind' => 'outro'])->assertJsonValidationErrors('kind');
    }

    public function test_generate_sends_git_context_and_cleans_list(): void
    {
        $dir = sys_get_temp_dir().'/ods-git-'.uniqid();
        mkdir($dir);
        Process::path($dir)->run('git init -q && git config user.email t@t && git config user.name T');
        file_put_contents("$dir/app.txt", "versão 1\n");
        Process::path($dir)->run('git add . && git commit -qm "Primeira funcionalidade"');
        file_put_contents("$dir/app.txt", "versão 2 com busca\n");
        file_put_contents("$dir/novo.txt", "x\n");
        file_put_contents("$dir/composer.lock", "{}\n");

        $fake = new class('sk-ant-x', 'claude-sonnet-5-5') extends AnthropicService
        {
            public array $calls = [];

            public function complete(string $system, string $prompt, int $maxTokens = 16000): string
            {
                $this->calls[] = compact('system', 'prompt');

                return "- Busca nova\n2. Correção de layout\n\n• Ajuste geral";
            }
        };
        $this->app->instance(AnthropicService::class, $fake);
        $this->app->bind(ReleaseNotesGenerator::class, fn ($app, $params) => new ReleaseNotesGenerator($params['ai'], $dir));

        $this->postJson(route('superadmin.system.releases.generate'), ['kind' => 'changes', 'version' => '1.0.1', 'notes' => 'Resumo escrito'])
            ->assertOk()
            ->assertJsonPath('text', "Busca nova\nCorreção de layout\nAjuste geral")
            ->assertJsonPath('model', 'claude-sonnet-5-5');

        $prompt = $fake->calls[0]['prompt'];
        $this->assertStringContainsString('Primeira funcionalidade', $prompt);
        $this->assertStringContainsString('versão 2 com busca', $prompt);
        $this->assertStringContainsString('novo.txt', $prompt);
        $this->assertStringContainsString('Resumo escrito', $prompt);
        $this->assertStringNotContainsString('composer.lock', $prompt);
        $this->assertStringContainsString('uma alteração por linha', $fake->calls[0]['system']);
    }

    public function test_integration_saves_subscription_mode_and_token_masked(): void
    {
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => ['mode' => 'outro']])->assertSessionHasErrors('credentials.mode');
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => [
            'mode' => 'subscription', 'oauth_token' => 'sk-ant-oat01-segredo-9876', 'api_key' => 'sk-ant-api-5555',
        ]])->assertSessionHas('success');

        $this->get(route('superadmin.integrations.index', ['tab' => 'anthropic']))->assertInertia(fn ($p) => $p
            ->where('integrations.anthropic.credentials.mode', 'subscription')
            ->where('integrations.anthropic.credentials.oauth_token', '••••9876')
            ->has('anthropicModes', 2));

        // Reenviar o valor mascarado mantém o token.
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['credentials' => ['oauth_token' => '••••9876']]);
        $this->assertSame('sk-ant-oat01-segredo-9876', Integration::where('type', 'anthropic')->first()->credential('oauth_token'));

        $ai = AnthropicService::fromIntegration();
        $this->assertSame('subscription', $ai->mode());
        $this->assertTrue($ai->configured());

        $onlySubscription = new AnthropicService(null, null, null, 'subscription', 'sk-ant-oat01-x');
        $this->assertTrue($onlySubscription->configured());
        $this->assertFalse((new AnthropicService('sk-ant-api', null, null, 'subscription'))->configured());
        $this->assertSame('api', (new AnthropicService('k', null, null, 'invalido'))->mode());
    }

    public function test_pasted_tokens_lose_inner_whitespace_but_passwords_keep_it(): void
    {
        // Token colado de um terminal que quebrou a linha: espaços/quebra no meio.
        $this->put(route('superadmin.integrations.update', 'anthropic'), ['active' => true, 'credentials' => [
            'mode' => 'subscription', 'oauth_token' => "sk-ant-oat01-abc  def\n-ghi", 'api_key' => 'sk-ant-api03-x y',
        ]])->assertSessionHas('success');
        $i = Integration::where('type', 'anthropic')->first();
        $this->assertSame('sk-ant-oat01-abcdef-ghi', $i->credential('oauth_token'));
        $this->assertSame('sk-ant-api03-xy', $i->credential('api_key'));

        $this->put(route('superadmin.integrations.update', 'mail'), ['credentials' => ['driver' => 'smtp', 'password' => 'frase com espaços', 'username' => 'eu']])->assertSessionHas('success');
        $this->assertSame('frase com espaços', Integration::where('type', 'mail')->first()->credential('password'));

        // Token já salvo com espaços (antes da correção): usado sem eles.
        Process::fake(['*' => Process::result(json_encode(['subtype' => 'success', 'is_error' => false, 'result' => 'ok']))]);
        $i->update(['credentials' => ['mode' => 'subscription', 'oauth_token' => 'sk-ant-oat01-abc  def']]);
        $this->assertSame('ok', AnthropicService::fromIntegration()->complete('s', 'p'));
        Process::assertRan(fn (PendingProcess $p) => $p->environment['CLAUDE_CODE_OAUTH_TOKEN'] === 'sk-ant-oat01-abcdef');
        $this->assertFalse((new AnthropicService(null, null, null, 'subscription', "  \n"))->configured());
    }

    public function test_subscription_mode_runs_claude_code_cli_isolated(): void
    {
        Process::fake(['*' => Process::result(json_encode(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'result' => 'Texto gerado']))]);

        $ai = new AnthropicService('sk-ant-api-nao-usar', 'claude-sonnet-5-5', 'high', 'subscription', 'sk-ant-oat01-token');
        $this->assertSame('Texto gerado', $ai->complete('Instruções do sistema', 'Diff enorme aqui'));

        Process::assertRan(function (PendingProcess $p) {
            $cmd = $p->command;
            $this->assertIsArray($cmd);
            $this->assertSame('claude', $cmd[0]);
            $this->assertContains('-p', $cmd);
            $flag = fn (string $f) => $cmd[array_search($f, $cmd, true) + 1] ?? null;
            $this->assertSame('json', $flag('--output-format'));
            $this->assertSame('claude-sonnet-5-5', $flag('--model'));
            $this->assertSame('high', $flag('--effort'));
            $this->assertSame('Instruções do sistema', $flag('--system-prompt'));
            $this->assertSame('', $flag('--tools'));
            $this->assertContains('--safe-mode', $cmd);
            $this->assertContains('--no-session-persistence', $cmd);
            $this->assertNotContains('--json-schema', $cmd);
            $this->assertNotContains('Diff enorme aqui', $cmd);
            $this->assertSame('Diff enorme aqui', $p->input);
            $this->assertSame('sk-ant-oat01-token', $p->environment['CLAUDE_CODE_OAUTH_TOKEN']);
            $this->assertFalse($p->environment['ANTHROPIC_API_KEY']);
            $this->assertFalse($p->environment['CLAUDE_CODE_EFFORT_LEVEL']);

            return true;
        });
    }

    public function test_subscription_json_uses_schema_and_structured_output(): void
    {
        Process::fake(['*' => Process::sequence()
            ->push(Process::result(json_encode(['subtype' => 'success', 'is_error' => false, 'result' => '', 'structured_output' => ['commits' => [['message' => 'Ajuste']]]])))
            ->push(Process::result(json_encode(['subtype' => 'success', 'is_error' => false, 'result' => "```json\n{\"commits\": []}\n```"])))]);

        $ai = new AnthropicService(null, null, null, 'subscription', 'sk-ant-oat01-token');
        $schema = ['type' => 'object', 'properties' => ['commits' => ['type' => 'array']], 'required' => ['commits']];
        $this->assertSame(['commits' => [['message' => 'Ajuste']]], $ai->json('Sistema', 'Prompt', $schema));
        // Sem structured_output, aceita o JSON devolvido como texto.
        $this->assertSame(['commits' => []], $ai->json('Sistema', 'Prompt', $schema));

        Process::assertRan(fn (PendingProcess $p) => json_decode($p->command[array_search('--json-schema', $p->command, true) + 1], true) === $schema);
    }

    public function test_subscription_errors_are_explained_without_leaking_token(): void
    {
        $ai = new AnthropicService(null, null, null, 'subscription', 'sk-ant-oat01-secreto');

        Process::fake(['*' => Process::result(json_encode(['subtype' => 'success', 'is_error' => true, 'result' => 'Invalid API key · Please run /login (401)']), exitCode: 1)]);
        $this->assertThrowsMessage(fn () => $ai->complete('s', 'p'), 'claude setup-token');

        Process::fake(['*' => Process::result('', 'sh: 1: claude: not found', 127)]);
        $this->assertThrowsMessage(fn () => $ai->complete('s', 'p'), 'não está instalado');

        Process::fake(['*' => Process::result('', 'falhou com sk-ant-oat01-secreto', 2)]);
        try {
            $ai->complete('s', 'p');
            $this->fail('Deveria falhar.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('sk-ant-oat01-secreto', $e->getMessage());
        }

        // O cliente da API não é usado pela assinatura; sem API key, explica o que falta.
        $this->assertThrowsMessage(fn () => $ai->client(), 'API key');
    }

    public function test_connection_test_uses_subscription(): void
    {
        Process::fake(['*' => Process::result(json_encode(['subtype' => 'success', 'is_error' => false, 'result' => 'ok']))]);
        Integration::create(['type' => 'anthropic', 'active' => true, 'credentials' => ['mode' => 'subscription', 'oauth_token' => 'sk-ant-oat01-t', 'model' => 'claude-opus-5-5']]);

        $this->post(route('superadmin.integrations.test', 'anthropic'))->assertSessionHas('success', 'Conectado: Claude Opus 5.5 disponível pela assinatura (Claude Code).');
        $this->assertTrue(Integration::where('type', 'anthropic')->first()->last_test_ok);
    }

    protected function assertThrowsMessage(callable $fn, string $needle): void
    {
        try {
            $fn();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString($needle, $e->getMessage());

            return;
        }
        $this->fail("Esperava exceção com \"{$needle}\".");
    }
}
