<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\ModuleReview;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use App\Services\FeatureManager;
use App\Services\Git\GitRepository;
use App\Services\Review\AppModuleReviewCatalog;
use App\Services\Review\CheckRunner;
use App\Services\Review\IntegrationReviewCatalog;
use App\Services\Review\InterfaceReviewCatalog;
use App\Services\Review\ReviewAgent;
use App\Services\Review\ReviewCatalog;
use App\Services\Review\ReviewMcpServer;
use App\Services\Review\ReviewTarget;
use App\Services\Review\ReviewTools;
use App\Services\Review\ReviewWorkspace;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class ModuleReviewTest extends TestCase
{
    protected string $tmp;

    protected string $repo;

    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        app(FeatureManager::class)->sync();
        $this->sa = User::factory()->superadmin()->create();
        $this->actingAs($this->sa);

        // Projeto de mentira: repositório git na main com alguns arquivos.
        $this->tmp = sys_get_temp_dir().'/ods-review-'.uniqid();
        $this->repo = "{$this->tmp}/repo";
        File::ensureDirectoryExists("{$this->repo}/app");
        File::ensureDirectoryExists("{$this->repo}/scripts");
        File::put("{$this->repo}/app/Contatos.php", "<?php\n// feature('contacts')\nreturn 1;\n");
        File::put("{$this->repo}/scripts/deploy-agent.sh", "#!/bin/sh\n");
        File::put("{$this->repo}/.env", "APP_KEY=segredo\n");
        File::put("{$this->repo}/.gitignore", ".env\n");
        File::put("{$this->repo}/CLAUDE.md", "# Regras\n");
        $this->sh('git init -q -b main && git config user.email t@t && git config user.name T && git add . && git commit -qm inicial');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    protected function sh(string $cmd): void
    {
        $res = Process::path($this->repo)->run($cmd);
        $this->assertTrue($res->successful(), $res->errorOutput());
    }

    protected function workspace(): ReviewWorkspace
    {
        return new ReviewWorkspace($this->repo, "{$this->tmp}/state");
    }

    /** Verificações falsas: resultado fixo por verificação, guarda o que foi pedido. */
    protected function checks(array $fail = []): CheckRunner
    {
        File::ensureDirectoryExists("{$this->tmp}/review");
        File::put("{$this->tmp}/review/checks-agent-installed", 'x');

        return new class($fail, "{$this->tmp}/review") extends CheckRunner
        {
            public array $ran = [];

            public function __construct(public array $fail, string $dir)
            {
                parent::__construct(null, $dir);
            }

            public function run(string $check, ?string $filter = null): array
            {
                $this->ran[] = $check;
                // cada verificação listada falha uma vez (simula a IA corrigindo depois)
                $ok = ! in_array($check, $this->fail, true);
                $this->fail = array_values(array_diff($this->fail, [$check]));

                return ['ok' => $ok, 'output' => $ok ? 'ok' : "{$check} quebrou"];
            }
        };
    }

    /** Agente com o modelo roteirizado: cada item é a lista de chamadas de ferramenta de um turno. */
    protected function agent(array $turns, CheckRunner $checks): ReviewAgent
    {
        return new class(new AnthropicService('sk-ant-x'), $this->workspace(), $checks, $turns) extends ReviewAgent
        {
            public array $sent = [];

            public function __construct(AnthropicService $ai, ReviewWorkspace $w, CheckRunner $c, public array $turns)
            {
                parent::__construct($ai, $w, $c);
            }

            protected function callModel(array $messages): array
            {
                $this->sent[] = end($messages);
                $calls = array_shift($this->turns) ?? [];
                $tools = [];
                foreach ($calls as $i => [$name, $input]) {
                    $tools[] = ['id' => 'tu_'.count($this->sent).'_'.$i, 'name' => $name, 'input' => $input];
                }

                return [
                    'content' => array_map(fn ($t) => ['type' => 'tool_use'] + $t, $tools) ?: [['type' => 'text', 'text' => 'pensando']],
                    'stop' => $tools ? 'tool_use' : 'end_turn',
                    'tools' => $tools,
                    'text' => '',
                    'usage' => ['input' => 100, 'output' => 10, 'cache_read' => 50, 'cache_write' => 0],
                ];
            }
        };
    }

    protected function review(string $key = 'contacts'): ModuleReview
    {
        return ModuleReview::create(['feature_key' => $key, 'status' => 'running', 'requested_by' => $this->sa->id, 'started_at' => now(), 'heartbeat_at' => now()]);
    }

    public function test_workspace_blocks_paths_outside_project_secrets_and_host_scripts(): void
    {
        $ws = $this->workspace();
        foreach (['../fora.txt', '.env', 'vendor/x.php', 'storage/logs/a.log', '.git/config'] as $p) {
            try {
                $ws->read($p);
                $this->fail("Deveria bloquear {$p}");
            } catch (RuntimeException) {
                $this->assertTrue(true);
            }
        }
        $this->expectExceptionMessage('somente leitura');
        $ws->write('scripts/deploy-agent.sh', 'rm -rf /');
    }

    public function test_workspace_edits_track_originals_and_diff(): void
    {
        $ws = $this->workspace();
        $this->assertStringContainsString('app/Contatos.php', $ws->listFiles());
        $this->assertStringNotContainsString('.env', $ws->listFiles());
        $this->assertStringContainsString("2\t// feature('contacts')", $ws->read('app/Contatos.php'));
        $this->assertStringContainsString('app/Contatos.php:2', $ws->search('feature\\(', '', '*.php'));

        $ws->edit('app/Contatos.php', 'return 1;', 'return 2;');
        $ws->write('docs/modulos/contacts.md', "# Contatos\n");
        $this->assertSame(['app/Contatos.php', 'docs/modulos/contacts.md'], $ws->changedFiles());
        $this->assertStringContainsString('+return 2;', $ws->diff('app/Contatos.php'));

        // Voltar ao conteúdo original tira o arquivo da lista; o estado sobrevive a uma nova instância.
        $ws->edit('app/Contatos.php', 'return 2;', 'return 1;');
        $this->assertSame(['docs/modulos/contacts.md'], $this->workspace()->changedFiles());

        $this->expectExceptionMessage('aparece 2 vezes');
        $ws->write('app/Dup.php', "a\na\n");
        $ws->edit('app/Dup.php', 'a', 'b');
    }

    public function test_agent_only_concludes_integro_after_checks_pass_and_integrity_is_documented(): void
    {
        $checks = $this->checks(fail: ['eslint']);
        $finish = ['finish', ['status' => 'integro', 'summary' => 'Corrigi o retorno.', 'findings' => [['title' => 'Retorno errado', 'severity' => 'alta', 'file' => 'app/Contatos.php', 'fixed' => true]]]];
        $agent = $this->agent([
            [['read_file', ['path' => 'app/Contatos.php']]],
            [['edit_file', ['path' => 'app/Contatos.php', 'old_string' => 'return 1;', 'new_string' => 'return 2;']], ['write_file', ['path' => 'scripts/deploy-agent.sh', 'content' => 'x']]],
            [$finish], // recusado: sem registro em docs/modulos
            [['write_file', ['path' => 'docs/modulos/contacts.md', 'content' => "# Contatos\n\n## Integridade\n- Íntegro\n"]]],
            [$finish], // recusado: eslint falhou
            [$finish], // aceito
        ], $checks);

        $review = $agent->run($this->review())->fresh();

        $this->assertSame('integro', $review->status);
        $this->assertSame('Corrigi o retorno.', $review->summary);
        $this->assertSame(['app/Contatos.php', 'docs/modulos/contacts.md'], $review->changed_files);
        $this->assertTrue($review->findings[0]['fixed']);
        $this->assertTrue(collect($review->checks)->every(fn ($c) => $c['ok']));
        $this->assertSame(6, $review->usage['turns']);
        $this->assertNotNull($review->finished_at);
        $this->assertStringContainsString('return 2;', File::get("{$this->repo}/app/Contatos.php"));
        $this->assertSame("#!/bin/sh\n", File::get("{$this->repo}/scripts/deploy-agent.sh"));
        // as recusas voltaram para a IA como erro de ferramenta, com o motivo
        $this->assertStringContainsString('Registro de integridade ausente', json_encode($agent->sent[3], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('eslint quebrou', json_encode($agent->sent[5], JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, collect($checks->ran)->filter(fn ($c) => $c === 'build')->count());
        // nada de commit: o histórico continua com um único commit
        $this->assertSame('1', trim(Process::path($this->repo)->run('git rev-list --count HEAD')->output()));
    }

    public function test_agent_refuses_nao_integro_before_accepting_it(): void
    {
        $nao = ['finish', ['status' => 'nao_integro', 'summary' => 'Depende de credencial externa.', 'findings' => []]];
        $agent = $this->agent([[$nao], [$nao], [$nao]], $this->checks());

        $review = $agent->run($this->review())->fresh();

        $this->assertSame('nao_integro', $review->status);
        $this->assertSame(3, $review->usage['turns']);
        $this->assertStringContainsString('não aceita', json_encode($agent->sent[1], JSON_UNESCAPED_UNICODE));
    }

    public function test_agent_stops_when_canceled_and_nudges_when_model_stops_without_finish(): void
    {
        $review = $this->review();
        // turno sem ferramenta → pede para continuar; no segundo turno o usuário cancela
        $agent = new class(new AnthropicService('sk-ant-x'), $this->workspace(), $this->checks(), $review) extends ReviewAgent
        {
            public array $sent = [];

            public function __construct(AnthropicService $ai, ReviewWorkspace $w, CheckRunner $c, public ModuleReview $r)
            {
                parent::__construct($ai, $w, $c);
            }

            protected function callModel(array $messages): array
            {
                $this->sent[] = end($messages);
                if (count($this->sent) === 2) {
                    ModuleReview::whereKey($this->r->id)->update(['cancel_requested' => true]);
                }

                return ['content' => [['type' => 'text', 'text' => 'ok']], 'stop' => 'end_turn', 'tools' => [], 'text' => 'ok', 'usage' => []];
            }
        };

        $result = $agent->run($review)->fresh();
        $this->assertSame('canceled', $result->status);
        $this->assertStringContainsString('chame a ferramenta finish', json_encode($agent->sent[1], JSON_UNESCAPED_UNICODE));
        $this->assertCount(2, $agent->sent);
    }

    /** Servidor MCP da revisão, como o odsign:review-mcp monta (no real, outro processo). */
    protected function mcpServer(ModuleReview $review, CheckRunner $checks): ReviewMcpServer
    {
        return new ReviewMcpServer($review, new ReviewTools($review, ReviewTarget::find($review->feature_key), $this->workspace(), $checks));
    }

    /** @return array<string, mixed> resultado de tools/call */
    protected function mcpCall(ReviewMcpServer $server, string $name, array $arguments): array
    {
        return $server->handle(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])['result'];
    }

    /** Linha do stream-json do Claude Code. */
    protected function event(array $event): string
    {
        return json_encode($event, JSON_UNESCAPED_UNICODE);
    }

    protected function initEvent(string $status = 'connected'): string
    {
        return $this->event(['type' => 'system', 'subtype' => 'init', 'claude_code_version' => '2.1.311', 'mcp_servers' => [['name' => ReviewMcpServer::NAME, 'status' => $status]]]);
    }

    protected function subscriptionAi(): AnthropicService
    {
        return new AnthropicService('sk-ant-api-nao-usar', 'claude-sonnet-5-5', 'low', 'subscription', 'sk-ant-oat01-token');
    }

    public function test_effort_chosen_in_settings_is_used_as_is_and_old_requests_keep_the_minimum(): void
    {
        $effort = function (?array $choice) {
            $agent = new ReviewAgent($this->subscriptionAi(), $this->workspace(), $this->checks());
            $review = $this->review();
            $review->ai_choice = $choice;
            (fn () => $this->review = $review)->call($agent);

            return (fn () => $this->effort())->call($agent);
        };

        $this->assertSame('low', $effort(['connection' => 'claude', 'model' => 'claude-sonnet-5-5', 'effort' => 'low']));
        $this->assertSame(ReviewAgent::MIN_EFFORT, $effort(['connection' => 'claude', 'model' => 'claude-sonnet-5-5']));
        $this->assertSame(ReviewAgent::MIN_EFFORT, $effort(null));
    }

    public function test_mcp_server_handshake_lists_and_calls_review_tools(): void
    {
        $review = $this->review();
        $server = $this->mcpServer($review, $this->checks());

        $init = $server->handle(['jsonrpc' => '2.0', 'id' => 0, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => [], 'clientInfo' => ['name' => 'claude-code']]]);
        $this->assertSame('2025-11-25', $init['result']['protocolVersion']);
        $this->assertSame(ReviewMcpServer::NAME, $init['result']['serverInfo']['name']);
        $this->assertStringContainsString('"capabilities":{"tools":{}}', $server->encode($init));
        $older = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2099-01-01']]);
        $this->assertSame(ReviewMcpServer::PROTOCOL_VERSIONS[0], $older['result']['protocolVersion']);
        $this->assertNull($server->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));
        $this->assertSame(-32601, $server->handle(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'server/discover'])['error']['code']);
        $this->assertSame(-32700, $server->handleLine('isto não é json')['error']['code']);
        $this->assertStringContainsString('"result":{}', $server->encode($server->handle(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'ping'])));

        $tools = $server->handle(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/list'])['result']['tools'];
        $this->assertSame(['list_files', 'read_file', 'search', 'write_file', 'edit_file', 'delete_file', 'review_diff', 'run_check', 'finish'], array_column($tools, 'name'));
        $this->assertSame('object', $tools[0]['inputSchema']['type']);
        $this->assertSame(['status', 'summary', 'findings'], $tools[8]['inputSchema']['required']);

        $read = $this->mcpCall($server, 'read_file', ['path' => 'app/Contatos.php']);
        $this->assertFalse($read['isError']);
        $this->assertStringContainsString("2\t// feature('contacts')", $read['content'][0]['text']);
        $blocked = $this->mcpCall($server, 'write_file', ['path' => 'scripts/deploy-agent.sh', 'content' => 'x']);
        $this->assertTrue($blocked['isError']);
        $this->assertStringContainsString('somente leitura', $blocked['content'][0]['text']);
        $this->assertTrue($this->mcpCall($server, 'outra', [])['isError']);

        // As mesmas regras do laço da API: "não íntegro" recusado e "íntegro" só com o registro em docs.
        $nao = $this->mcpCall($server, 'finish', ['status' => 'nao_integro', 'summary' => 'Difícil.', 'findings' => []]);
        $this->assertTrue($nao['isError']);
        $this->assertStringContainsString('não aceita', $nao['content'][0]['text']);
        $semDoc = $this->mcpCall($server, 'finish', ['status' => 'integro', 'summary' => 'Ok.', 'findings' => []]);
        $this->assertStringContainsString('Registro de integridade ausente', $semDoc['content'][0]['text']);
        $this->assertNull($review->fresh()->finished_at);

        // Revisão cancelada: o servidor recusa novas chamadas (nada de editar depois do cancelamento).
        ModuleReview::whereKey($review->id)->update(['cancel_requested' => true]);
        $closed = $this->mcpCall($server, 'edit_file', ['path' => 'app/Contatos.php', 'old_string' => 'return 1;', 'new_string' => 'return 3;']);
        $this->assertTrue($closed['isError']);
        $this->assertStringContainsString('já foi encerrada', $closed['content'][0]['text']);
        $this->assertStringContainsString('return 1;', File::get("{$this->repo}/app/Contatos.php"));
        $this->assertStringContainsString('→ read_file app/Contatos.php', $review->fresh()->log);
    }

    public function test_mcp_server_speaks_line_delimited_json_rpc_over_streams(): void
    {
        $server = $this->mcpServer($this->review(), $this->checks());
        $in = fopen('php://memory', 'r+');
        fwrite($in, $this->event(['jsonrpc' => '2.0', 'id' => 0, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']])."\n");
        fwrite($in, $this->event(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])."\n\n");
        fwrite($in, $this->event(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])."\n");
        fwrite($in, $this->event(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'list_files', 'arguments' => ['path' => 'app']]])."\n");
        rewind($in);
        $out = fopen('php://memory', 'r+');

        $server->serve($in, $out);
        rewind($out);
        $lines = array_map(fn ($l) => json_decode($l, true), array_filter(explode("\n", stream_get_contents($out))));

        $this->assertSame([0, 1, 2], array_column($lines, 'id'));
        $this->assertSame('2025-06-18', $lines[0]['result']['protocolVersion']);
        $this->assertCount(9, $lines[1]['result']['tools']);
        $this->assertStringContainsString('app/Contatos.php', $lines[2]['result']['content'][0]['text']);
    }

    public function test_subscription_review_runs_claude_code_with_mcp_tools_and_finishes_through_them(): void
    {
        $checks = $this->checks(fail: ['eslint']);
        $review = $this->review();
        Process::fake(['*claude*' => function (PendingProcess $p) use ($review, $checks) {
            // O que a IA faz pelas ferramentas MCP, no processo do servidor (odsign:review-mcp).
            $server = $this->mcpServer(ModuleReview::find($review->id), $checks);
            $this->assertFalse($this->mcpCall($server, 'edit_file', ['path' => 'app/Contatos.php', 'old_string' => 'return 1;', 'new_string' => 'return 2;'])['isError']);
            $this->mcpCall($server, 'write_file', ['path' => 'docs/modulos/contacts.md', 'content' => "# Contatos\n\n## Integridade\n- Íntegro\n"]);
            $finish = ['status' => 'integro', 'summary' => 'Corrigi o retorno pela assinatura.', 'findings' => [['title' => 'Retorno errado', 'severity' => 'alta', 'fixed' => true]]];
            $refused = $this->mcpCall($server, 'finish', $finish);
            $this->assertTrue($refused['isError']);
            $this->assertStringContainsString('eslint quebrou', $refused['content'][0]['text']);
            $this->assertFalse($this->mcpCall($server, 'finish', $finish)['isError']);

            $usage = ['input_tokens' => 100, 'output_tokens' => 10, 'cache_read_input_tokens' => 50, 'cache_creation_input_tokens' => 5];

            return Process::describe()
                ->output($this->initEvent())
                ->output($this->event(['type' => 'assistant', 'message' => ['id' => 'msg_1', 'content' => [['type' => 'text', 'text' => 'Vou começar pelas rotas do módulo.']], 'usage' => $usage]]))
                ->output($this->event(['type' => 'assistant', 'message' => ['id' => 'msg_1', 'content' => [['type' => 'tool_use', 'id' => 'tu_1', 'name' => ReviewMcpServer::toolName('read_file'), 'input' => ['path' => 'app/Contatos.php']]], 'usage' => $usage]]))
                ->output($this->event(['type' => 'user', 'message' => ['content' => [['type' => 'tool_result', 'tool_use_id' => 'tu_1', 'content' => 'ok']]]]))
                ->output($this->event(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'num_turns' => 5, 'result' => 'Revisão concluída.']))
                ->iterations(5); // cada linha chega com o processo vivo (a conversa segue aberta)
        }]);

        $result = (new ReviewAgent($this->subscriptionAi(), $this->workspace(), $checks))->run($review);

        $this->assertSame('integro', $result->status);
        $this->assertSame('Corrigi o retorno pela assinatura.', $result->summary);
        $this->assertSame(['app/Contatos.php', 'docs/modulos/contacts.md'], $result->changed_files);
        $this->assertTrue(collect($result->checks)->every(fn ($c) => $c['ok']));
        // Uso somado por mensagem (o stream repete a mensagem a cada bloco; contada uma vez).
        $this->assertSame(['input' => 100, 'output' => 10, 'cache_read' => 50, 'cache_write' => 5, 'turns' => 1], $result->usage);
        $this->assertStringNotContainsString('pedido para continuar', $result->log);
        $this->assertStringContainsString('return 2;', File::get("{$this->repo}/app/Contatos.php"));
        // Log com as duas fontes: o andamento do CLI (este processo) e as ferramentas (servidor MCP).
        foreach (['pela assinatura Claude', 'conectado às ferramentas da revisão', 'IA: Vou começar pelas rotas do módulo.', '→ edit_file app/Contatos.php', 'Conclusão "íntegro" recusada', 'Concluída: Íntegro.'] as $line) {
            $this->assertStringContainsString($line, $result->log);
        }

        Process::assertRan(function (PendingProcess $p) use ($review) {
            $cmd = $p->command;
            $flag = fn (string $f) => $cmd[array_search($f, $cmd, true) + 1] ?? null;
            $this->assertSame('claude', $cmd[0]);
            $this->assertSame('stream-json', $flag('--output-format'));
            $this->assertSame('stream-json', $flag('--input-format'));
            $this->assertContains('--verbose', $cmd);
            $this->assertSame('claude-sonnet-5-5', $flag('--model'));
            $this->assertSame(ReviewAgent::MIN_EFFORT, $flag('--effort'));
            $this->assertSame('', $flag('--tools'));
            $this->assertContains('--strict-mcp-config', $cmd);
            $this->assertContains('--no-session-persistence', $cmd);
            $this->assertNotContains('--safe-mode', $cmd); // desligaria o servidor do --mcp-config
            $this->assertSame('dontAsk', $flag('--permission-mode'));
            $this->assertSame((string) ReviewAgent::MAX_TURNS, $flag('--max-turns'));
            $mcp = json_decode($flag('--mcp-config'), true)['mcpServers'][ReviewMcpServer::NAME];
            $this->assertSame('stdio', $mcp['type']);
            $this->assertSame([base_path('artisan'), 'odsign:review-mcp', (string) $review->id], $mcp['args']);
            $allowed = explode(',', $flag('--allowedTools'));
            $this->assertCount(9, $allowed);
            $this->assertContains('mcp__odsign-review__finish', $allowed);
            $this->assertStringContainsString('mcp__odsign-review__finish', $flag('--system-prompt'));
            $first = json_decode($this->firstInput($p), true);
            $this->assertSame('user', $first['type']);
            $this->assertStringContainsString('Revise o módulo "', $first['message']['content']);
            $this->assertSame('sk-ant-oat01-token', $p->environment['CLAUDE_CODE_OAUTH_TOKEN']);
            $this->assertFalse($p->environment['ANTHROPIC_API_KEY']);
            $this->assertSame((string) (ReviewAgent::MAX_MINUTES * 60_000), $p->environment['MCP_TOOL_TIMEOUT']);

            return true;
        });
    }

    /** Primeira mensagem escrita na entrada (stream-json) do CLI. */
    protected function firstInput(PendingProcess $p): string
    {
        foreach ($p->input as $chunk) {
            if ($chunk !== '') {
                return $chunk;
            }
        }

        return '';
    }

    public function test_subscription_review_asks_to_continue_in_the_same_conversation_until_finish(): void
    {
        $checks = $this->checks();
        $review = $this->review();
        $result = fn (string $text) => $this->event(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'result' => $text]);
        Process::fake(['*claude*' => fn () => Process::describe()
            ->output($this->initEvent())
            ->output($result('Encontrei o problema, vou corrigir depois.'))
            ->output($this->initEvent())
            ->output($result('Pronto.'))
            ->iterations(4)]);

        // A "IA" responde ao pedido para continuar: corrige, documenta e conclui pelas ferramentas MCP.
        $agent = new class($this->subscriptionAi(), $this->workspace(), $checks, fn () => $this->mcpServer(ModuleReview::find($review->id), $checks)) extends ReviewAgent
        {
            public array $nudges = [];

            public function __construct(AnthropicService $ai, ReviewWorkspace $w, CheckRunner $c, public \Closure $server)
            {
                parent::__construct($ai, $w, $c);
            }

            protected function nudge(int $attempt): string
            {
                $this->nudges[] = $message = parent::nudge($attempt);
                $server = ($this->server)();
                foreach ([
                    ['edit_file', ['path' => 'app/Contatos.php', 'old_string' => 'return 1;', 'new_string' => 'return 2;']],
                    ['write_file', ['path' => 'docs/modulos/contacts.md', 'content' => "# Contatos\n\n## Integridade\n- Íntegro\n"]],
                    ['finish', ['status' => 'integro', 'summary' => 'Concluí depois do pedido para continuar.', 'findings' => []]],
                ] as [$name, $args]) {
                    $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]]);
                }

                return $message;
            }
        };

        $done = $agent->run($review);

        $this->assertSame('integro', $done->status);
        $this->assertSame('Concluí depois do pedido para continuar.', $done->summary);
        $this->assertCount(1, $agent->nudges); // depois do finish, o segundo "result" fecha a conversa
        $this->assertStringContainsString('mcp__odsign-review__finish', $agent->nudges[0]);
        $this->assertStringContainsString('pedido para continuar (1/'.ReviewAgent::CLI_MAX_NUDGES.')', $done->log);
        $this->assertSame(1, substr_count($done->log, 'conectado às ferramentas da revisão'));
        Process::assertRanTimes(fn ($p) => str_contains($p->command[0], 'claude'), 1); // uma sessão só
    }

    public function test_subscription_review_gives_up_after_the_continue_limit(): void
    {
        $lines = [$this->initEvent()];
        for ($i = 0; $i <= ReviewAgent::CLI_MAX_NUDGES; $i++) {
            $lines[] = $this->event(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'result' => "Parei {$i}."]);
        }
        Process::fake(['*claude*' => fn () => Process::describe()->output(implode("\n", $lines))->iterations(1)]);

        $done = (new ReviewAgent($this->subscriptionAi(), $this->workspace(), $this->checks()))->run($this->review());

        $this->assertSame('nao_integro', $done->status);
        $this->assertStringContainsString('mesmo depois de '.ReviewAgent::CLI_MAX_NUDGES.' pedido(s) para continuar', $done->summary);
        $this->assertStringContainsString('Parei '.ReviewAgent::CLI_MAX_NUDGES.'.', $done->summary);
        $this->assertSame(ReviewAgent::CLI_MAX_NUDGES, substr_count($done->log, 'pedido para continuar ('));
    }

    public function test_subscription_review_ending_without_finish_or_with_cli_errors(): void
    {
        $runs = [
            // A IA parou sem chamar finish.
            fn () => Process::describe()->output($this->initEvent())->output($this->event(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'result' => 'Terminei a análise.'])),
            // Token recusado.
            fn () => Process::describe()->output($this->initEvent())
                ->output($this->event(['type' => 'assistant', 'is_api_error_message' => true, 'message' => ['id' => 'x', 'model' => '<synthetic>', 'content' => [['type' => 'text', 'text' => 'Failed to authenticate.']], 'usage' => ['input_tokens' => 0]]]))
                ->output($this->event(['type' => 'result', 'subtype' => 'success', 'is_error' => true, 'result' => 'Failed to authenticate. API Error: 401 OAuth access token is invalid.']))->exitCode(1),
            // Limite de passos do CLI.
            fn () => Process::describe()->output($this->initEvent())->output($this->event(['type' => 'result', 'subtype' => 'error_max_turns', 'is_error' => true])),
            // O servidor MCP não subiu: encerra sem esperar a IA.
            fn () => Process::describe()->output($this->initEvent('failed'))->iterations(5),
            // CLI ausente.
            fn () => Process::describe()->errorOutput('sh: 1: claude: not found')->exitCode(127),
        ];
        Process::fake(['*claude*' => function () use (&$runs) {
            return array_shift($runs)();
        }]);

        $expect = [
            ['nao_integro', 'sem chamar finish'],
            ['error', 'claude setup-token'],
            ['nao_integro', 'Limite de '.ReviewAgent::MAX_TURNS.' passos'],
            ['error', 'não iniciou'],
            ['error', 'não está instalado'],
        ];
        foreach ($expect as [$status, $needle]) {
            $review = (new ReviewAgent($this->subscriptionAi(), $this->workspace(), $this->checks()))->run($this->review());
            $this->assertSame($status, $review->status, $needle);
            $this->assertStringContainsString($needle, $review->summary);
            $this->assertNotNull($review->finished_at);
        }
        $this->assertStringContainsString('Terminei a análise.', ModuleReview::orderBy('id')->first()->summary);
        $auth = ModuleReview::orderBy('id')->skip(1)->first();
        $this->assertStringContainsString('Claude Code: Failed to authenticate.', $auth->log);
        $this->assertStringNotContainsString('IA: Failed', $auth->log);
        $this->assertStringNotContainsString('sk-ant-oat01-token', ModuleReview::pluck('summary')->implode(' ').ModuleReview::pluck('log')->implode(' '));
    }

    public function test_subscription_review_stops_claude_code_on_cancel_and_deadline(): void
    {
        $review = $this->review();
        Process::fake(['*claude*' => function () use ($review) {
            ModuleReview::whereKey($review->id)->update(['cancel_requested' => true]);

            return Process::describe()->output($this->initEvent())->iterations(50);
        }]);
        $ai = $this->subscriptionAi();
        $result = (new ReviewAgent($ai, $this->workspace(), $this->checks()))->run($review);
        $this->assertSame('canceled', $result->status);
        $this->assertStringContainsString('cancelada pelo usuário', $result->summary);

        $late = $this->review();
        Process::fake(['*claude*' => function () {
            $this->travel(ReviewAgent::MAX_MINUTES + 1)->minutes();

            return Process::describe()->output($this->initEvent())->iterations(50);
        }]);
        $result = (new ReviewAgent($ai, $this->workspace(), $this->checks()))->run($late);
        $this->assertSame('nao_integro', $result->status);
        $this->assertStringContainsString('Tempo máximo', $result->summary);
    }

    protected function bindServices(?string $key = 'sk-ant-x', string $branch = 'main'): void
    {
        if ($branch !== 'main') {
            $this->sh("git checkout -q -b {$branch}");
        }
        $this->app->instance(AnthropicService::class, new AnthropicService($key));
        $this->app->instance(GitRepository::class, new GitRepository($this->repo));
        $this->app->instance(CheckRunner::class, $this->checks());
    }

    public function test_reviews_page_lists_items_and_queues_while_one_runs(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();

        $this->get(route('superadmin.reviews.index'))->assertOk()->assertInertia(fn ($p) => $p
            ->component('Superadmin/Reviews/Index')
            ->where('blockers', [])->where('reviews', [])->where('queue', [])
            ->where('categories.0.key', 'interface')
            ->where('items.0.key', 'ui.components')
            ->where('tab', 'interface'));

        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHas('success', 'Revisão de Contatos iniciada.');
        $review = ModuleReview::sole();
        $this->assertSame(['contacts', 'running', $this->sa->id], [$review->feature_key, $review->status, $review->requested_by]);
        Process::assertRan(fn ($p) => str_contains(implode(' ', (array) $p->command), "odsign:review-module {$review->id}"));

        // Com uma em andamento, a próxima entra na fila (e não dispara outro processo).
        $this->post(route('superadmin.reviews.store'), ['key' => 'templates'])->assertSessionHas('success', 'Modelos entrou na fila: a revisão começa sozinha quando a atual terminar.');
        $queued = ModuleReview::where('feature_key', 'templates')->sole();
        $this->assertSame('queued', $queued->status);
        $this->assertNull($queued->started_at);
        Process::assertRanTimes(fn ($p) => str_contains(implode(' ', (array) $p->command), 'odsign:review-module'), 1);
        $this->post(route('superadmin.reviews.store'), ['key' => 'templates'])->assertSessionHasErrors(['review' => 'Modelos já está na fila.']);
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHasErrors(['review' => 'A revisão de Contatos já está em andamento.']);

        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p
            ->where('queue.0.key', 'contacts')->where('queue.0.status', 'running')->where('queue.0.position', 0)
            ->where('queue.1.key', 'templates')->where('queue.1.status', 'queued')->where('queue.1.position', 1)
            ->where('reviews.contacts.status', 'running')
            ->missing('reviews.templates'));

        $this->getJson(route('superadmin.reviews.show', $review))->assertOk()->assertJsonPath('status', 'running')->assertJsonPath('name', 'Contatos')->assertJsonPath('category', 'app');
        $this->getJson(route('superadmin.reviews.show', $queued))->assertOk()->assertJsonPath('status', 'queued')->assertJsonPath('position', 1);

        // Cancelar: a que roda para no próximo passo; a da fila sai dela.
        $this->post(route('superadmin.reviews.cancel', $review))->assertSessionHas('success');
        $this->assertTrue($review->fresh()->cancel_requested);
        $this->post(route('superadmin.reviews.cancel', $queued))->assertSessionHas('success', 'Revisão tirada da fila.');
        $this->assertModelMissing($queued);
        $this->assertDatabaseHas(ActivityLog::class, ['action' => 'module_review_dequeued', 'description' => 'templates']);
    }

    public function test_one_hour_cooldown_after_finishing_and_last_review_column_data(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();
        $this->travelTo(now()->setTime(10, 0));
        ModuleReview::create(['feature_key' => 'contacts', 'status' => 'integro', 'started_at' => now()->subMinutes(30), 'finished_at' => now()->subMinutes(20), 'findings' => [
            ['title' => 'Corrigido', 'severity' => 'alta', 'fixed' => true], ['title' => 'Para decidir', 'severity' => 'baixa', 'fixed' => false],
        ]]);

        $day = now('America/Sao_Paulo')->format('d/m/Y'); // 10:00 UTC = 07:00 em Brasília, no mesmo dia
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p
            ->where('reviews.contacts.status', 'integro')
            ->where('reviews.contacts.last_review_at', "{$day} 06:40")
            ->where('reviews.contacts.available_at_label', "{$day} 07:40")
            ->where('reviews.contacts.findings', 2)
            ->where('reviews.contacts.pending', 1)
            ->where('reviews.contacts.pending_major', 0)
            ->where('averageMinutes', 10));
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHasErrors(['review' => "Revisão de Contatos feita há pouco: a próxima pode começar a partir de {$day} 07:40."]);

        $this->travel(41)->minutes();
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHas('success');

        // erro de infraestrutura não bloqueia por 1 hora
        ModuleReview::query()->update(['status' => 'error', 'finished_at' => now()]);
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHas('success');
    }

    public function test_prerequisites_and_stale_reviews(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices(key: null, branch: 'feature-x');
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p->has('blockers', 2));
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHasErrors('review');
        // Só a assinatura (sem API key) também serve para a revisão.
        $this->app->instance(AnthropicService::class, new AnthropicService(null, null, null, 'subscription', 'sk-ant-oat01-x'));
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p->has('blockers', 1));
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHasErrors(['review' => 'A revisão roda só na branch main local (branch atual: feature-x).']);

        $stale = ModuleReview::create(['feature_key' => 'templates', 'status' => 'running', 'heartbeat_at' => now()->subHour()]);
        $this->get(route('superadmin.reviews.index'));
        $this->assertSame('error', $stale->fresh()->status);
        $this->assertSame(0, ModuleReview::where('status', 'running')->count());
    }

    public function test_queue_runs_one_at_a_time_and_moves_when_a_review_ends(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();
        $launched = fn (ModuleReview $r) => fn ($p) => str_contains(implode(' ', (array) $p->command), "odsign:review-module {$r->id}");

        // Revisão completa da interface: a primeira começa, as outras esperam na ordem do pedido.
        $keys = array_column(InterfaceReviewCatalog::list(), 'key');
        $this->post(route('superadmin.reviews.store'), ['keys' => $keys])->assertSessionHas('success', '5 revisões pedidas: a primeira já começou e as outras seguem na fila, uma por vez.');
        $reviews = ModuleReview::orderBy('id')->get();
        $this->assertSame($keys, $reviews->pluck('feature_key')->all());
        $this->assertSame(['running', 'queued', 'queued', 'queued', 'queued'], $reviews->pluck('status')->all());
        Process::assertRan($launched($reviews[0]));
        $this->assertDatabaseHas(ActivityLog::class, ['action' => 'module_review_started', 'description' => 'ui.components']);
        $this->assertSame(4, ActivityLog::where('action', 'module_review_queued')->count());

        // O comando da revisão, ao terminar (dando certo ou não), começa a próxima da fila.
        $reviews[0]->update(['status' => 'integro', 'finished_at' => now()]);
        $this->artisan('odsign:review-module', ['review' => $reviews[0]->id])->assertExitCode(1);
        $this->assertSame('running', $reviews[1]->fresh()->status);
        $this->assertNotNull($reviews[1]->fresh()->started_at);
        Process::assertRan($launched($reviews[1]));

        // Interrompida (sem sinal de vida): a visita à página encerra como erro e a fila anda.
        $reviews[1]->forceFill(['heartbeat_at' => now()->subHour()])->save();
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p->where('queue.0.key', 'ui.app')->where('queue.0.status', 'running')->has('queue', 3));
        $this->assertSame('error', $reviews[1]->fresh()->status);

        // Fila parada por pré-requisito: espera e volta a andar quando resolvido.
        $reviews[2]->update(['status' => 'canceled', 'finished_at' => now()]);
        $this->sh('git checkout -q -b outra');
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p->has('queue', 2)->where('queue.0.status', 'queued')->has('blockers', 1));
        $this->sh('git checkout -q main');
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p->where('queue.0.key', 'ui.signing')->where('queue.0.status', 'running'));

        // Esvaziar a fila tira só as que esperam.
        $this->delete(route('superadmin.reviews.queue.clear'))->assertSessionHas('success', '1 revisão saiu da fila. A que está em andamento continua.');
        $this->assertSame(['running'], ModuleReview::whereIn('status', ['running', 'queued'])->pluck('status')->all());
        $this->assertDatabaseHas(ActivityLog::class, ['action' => 'module_review_queue_cleared', 'description' => '1 revisão']);
    }

    public function test_reviewing_a_list_skips_what_is_running_queued_or_in_cooldown(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();
        ModuleReview::create(['feature_key' => 'ui.app', 'status' => 'integro', 'started_at' => now()->subMinutes(20), 'finished_at' => now()->subMinutes(5)]);
        ModuleReview::create(['feature_key' => 'contacts', 'status' => 'running', 'started_at' => now(), 'heartbeat_at' => now()]);

        $this->post(route('superadmin.reviews.store'), ['keys' => array_column(InterfaceReviewCatalog::list(), 'key')])
            ->assertSessionHas('success', '4 revisões na fila: começam sozinhas, uma por vez, quando a atual terminar. 1 item ficou de fora (em andamento, na fila ou revisado há menos de 1 hora).');
        $this->assertSame(['ui.components', 'ui.superadmin', 'ui.signing', 'ui.access'], ModuleReview::where('status', 'queued')->orderBy('id')->pluck('feature_key')->all());
        Process::assertNothingRan();

        $this->post(route('superadmin.reviews.store'), ['keys' => ['ui.app', 'contacts']])->assertSessionHasErrors('review');
        $this->post(route('superadmin.reviews.store'), ['keys' => ['contacts', 'nao-existe']])->assertSessionHasErrors('keys.1');
        $this->post(route('superadmin.reviews.store'), [])->assertSessionHasErrors(['key', 'keys']);
    }

    public function test_history_filters_and_links_open_the_review(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();
        $a = ModuleReview::create(['feature_key' => 'integration.asaas', 'status' => 'integro', 'requested_by' => $this->sa->id, 'started_at' => now()->subMinutes(90), 'finished_at' => now()->subMinutes(60), 'changed_files' => ['a.php', 'b.php'], 'findings' => [['title' => 'x', 'severity' => 'alta', 'fixed' => true], ['title' => 'y', 'severity' => 'media', 'fixed' => false]]]);
        $b = ModuleReview::create(['feature_key' => 'contacts', 'status' => 'nao_integro', 'started_at' => now()->subMinutes(30), 'finished_at' => now()->subMinutes(10)]);
        $running = ModuleReview::create(['feature_key' => 'templates', 'status' => 'running', 'started_at' => now(), 'heartbeat_at' => now()]);
        ModuleReview::create(['feature_key' => 'ui.app', 'status' => 'queued']);

        // A da fila fica de fora do histórico (com uma em andamento, ela continua esperando).
        $this->get(route('superadmin.reviews.index', ['tab' => 'history']))->assertInertia(fn ($p) => $p
            ->where('tab', 'history')
            ->where('history.meta.total', 3)
            ->where('history.data.0.id', $running->id)->where('history.data.0.status', 'running')->where('history.data.0.minutes', null)
            ->where('history.data.1.id', $b->id)->where('history.data.1.category', 'app')
            ->where('history.data.2.id', $a->id)->where('history.data.2.category', 'integrations')->where('history.data.2.minutes', 30)
            ->where('history.data.2.changed_files', 2)->where('history.data.2.findings', 2)->where('history.data.2.pending', 1)->where('history.data.2.pending_major', 1)->where('history.data.2.requested_by', $this->sa->name));
        Process::assertNothingRan();
        $this->get(route('superadmin.reviews.index', ['categoria' => 'integrations']))->assertInertia(fn ($p) => $p->where('history.meta.total', 1)->where('historyFilter.category', 'integrations'));
        $this->get(route('superadmin.reviews.index', ['categoria' => 'app']))->assertInertia(fn ($p) => $p->where('history.meta.total', 2)->where('history.data.1.key', 'contacts'));
        $this->get(route('superadmin.reviews.index', ['item' => 'contacts']))->assertInertia(fn ($p) => $p->where('history.meta.total', 1)->where('historyFilter.item', 'contacts'));

        // Aviso do sino e link direto: a página abre a gaveta da revisão; aberto no navegador, o JSON leva à página.
        $this->get(route('superadmin.reviews.index', ['revisao' => $a->id]))->assertInertia(fn ($p) => $p->where('open', ['id' => $a->id, 'key' => 'integration.asaas']));
        $this->get(route('superadmin.reviews.show', $a))->assertRedirect(route('superadmin.reviews.index', ['revisao' => $a->id]));
        $this->getJson(route('superadmin.reviews.show', $a))->assertJsonPath('name', 'Asaas (cobranças)')->assertJsonPath('category', 'integrations');
    }

    public function test_other_app_modules_are_listed_and_reviewed_like_features(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();

        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p
            ->where('items', fn ($items) => collect($items)->where('category', 'others')->pluck('key')->all() === array_column(AppModuleReviewCatalog::list(), 'key'))
            ->where('items', fn ($items) => collect($items)->firstWhere('key', 'module.proofs')['name'] === 'Provas do envelope concluído'));

        $this->post(route('superadmin.reviews.store'), ['key' => 'module.site'])->assertSessionHas('success');
        $review = ModuleReview::sole();
        $this->assertSame(['module.site', 'running'], [$review->feature_key, $review->status]);
        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p->where('reviews', fn ($m) => ($m['module.site']['status'] ?? null) === 'running'));
        $this->post(route('superadmin.reviews.store'), ['key' => 'module.inexistente'])->assertSessionHasErrors('key');
        // A antiga aba Outros módulos de Funcionalidades leva para cá.
        $this->get(route('superadmin.features.index', ['tab' => 'others']))->assertRedirect(route('superadmin.reviews.index', ['tab' => 'others']));
    }

    public function test_agent_reviews_app_module_with_its_scope_and_integrity_doc(): void
    {
        $finish = ['finish', ['status' => 'integro', 'summary' => 'Cadastro conferido.', 'findings' => []]];
        $agent = $this->agent([
            [$finish], // recusado: falta docs/modulos/cadastro-publico.md
            [['write_file', ['path' => 'docs/modulos/cadastro-publico.md', 'content' => "# Cadastro público\n\n## Integridade\n- Íntegro\n"]]],
            [$finish],
        ], $this->checks());

        $review = $agent->run($this->review('module.signup'))->fresh();

        $this->assertSame('integro', $review->status);
        $this->assertSame(['docs/modulos/cadastro-publico.md'], $review->changed_files);
        $prompt = json_encode($agent->sent[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Revise o módulo \"Cadastro público\"', $prompt);
        $this->assertStringContainsString('SignupService', $prompt);
        $this->assertStringContainsString('Outros módulos', $prompt);
    }

    public function test_review_requires_system_module(): void
    {
        $member = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.system', 'scope' => 'user', 'scope_id' => $member->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->actingAs($member)->get(route('superadmin.reviews.index'))->assertForbidden();
        $this->actingAs($member)->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertForbidden();
        $this->actingAs($member)->delete(route('superadmin.reviews.queue.clear'))->assertForbidden();
        // As revisões saíram de Funcionalidades e de Integrações.
        $this->actingAs($this->sa)->get(route('superadmin.features.index'))->assertInertia(fn ($p) => $p->missing('reviews'));
        $this->actingAs($this->sa)->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->missing('reviews'));
    }

    public function test_integrations_are_reviewed_from_the_reviews_page_except_anthropic(): void
    {
        Process::fake(['*odsign:review-module*' => Process::result()]);
        $this->bindServices();

        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p
            ->where('items', fn ($items) => collect($items)->where('category', 'integrations')->pluck('key')->all() === IntegrationReviewCatalog::keys())
            ->where('items', fn ($items) => collect($items)->firstWhere('key', 'integration.asaas')['doc'] === 'docs/integracoes/asaas.md'));

        $this->post(route('superadmin.reviews.store'), ['key' => 'integration.anthropic'])->assertSessionHasErrors('key');
        $this->post(route('superadmin.reviews.store'), ['key' => 'integration.inexistente'])->assertSessionHasErrors('key');
        $this->assertSame(0, ModuleReview::count());

        $this->post(route('superadmin.reviews.store'), ['key' => 'integration.asaas'])->assertSessionHas('success');
        $review = ModuleReview::sole();
        $this->assertSame('integration.asaas', $review->feature_key);
        Process::assertRan(fn ($p) => str_contains(implode(' ', (array) $p->command), "odsign:review-module {$review->id}"));

        $this->get(route('superadmin.reviews.index'))->assertInertia(fn ($p) => $p
            ->where('reviews', fn ($r) => ($r['integration.asaas']['status'] ?? null) === 'running')
            ->where('queue.0.key', 'integration.asaas'));
        // Uma revisão por vez, entre módulos e integrações: a outra espera na fila.
        $this->post(route('superadmin.reviews.store'), ['key' => 'contacts'])->assertSessionHas('success');
        $this->assertSame('queued', ModuleReview::where('feature_key', 'contacts')->value('status'));

        // Intervalo de 1 hora também vale para a integração.
        $review->update(['status' => 'integro', 'finished_at' => now()]);
        $this->post(route('superadmin.reviews.store'), ['key' => 'integration.asaas'])->assertSessionHasErrors('review');
        $this->post(route('superadmin.reviews.store'), ['key' => 'integration.s3'])->assertSessionHas('success');
    }

    public function test_agent_reviews_integration_with_specific_scope_and_integrity_doc(): void
    {
        $finish = ['finish', ['status' => 'integro', 'summary' => 'Webhook do Asaas conferido.', 'findings' => []]];
        $agent = $this->agent([
            [$finish], // recusado: falta docs/integracoes/asaas.md
            [['write_file', ['path' => 'docs/integracoes/asaas.md', 'content' => "# Asaas\n\n## Integridade\n- Íntegra\n"]]],
            [$finish],
        ], $this->checks());

        $review = $agent->run($this->review('integration.asaas'))->fresh();

        $this->assertSame('integro', $review->status);
        $this->assertSame(['docs/integracoes/asaas.md'], $review->changed_files);
        $prompt = json_encode($agent->sent[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Revise a integração \"Asaas (cobranças)\"', $prompt);
        $this->assertStringContainsString('AsaasClient', $prompt);
        $this->assertStringContainsString('handleWebhook', $prompt);
        $this->assertStringContainsString('docs/integracoes/asaas.md', $prompt);
        $this->assertStringContainsString('docs/integracoes/asaas.md', json_encode($agent->sent[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function test_agent_reviews_interface_area_with_design_prompt_and_scope_files(): void
    {
        File::ensureDirectoryExists("{$this->repo}/resources/js/Layouts");
        File::put("{$this->repo}/resources/js/Layouts/SuperadminLayout.vue", "<template>\n<div />\n</template>\n");
        $finish = ['finish', ['status' => 'integro', 'summary' => 'Painel conferido.', 'findings' => [['title' => 'Cópia do círculo de ícone', 'severity' => 'baixa', 'fixed' => true]]]];
        $agent = $this->agent([
            [$finish], // recusado: falta docs/interface/painel-superadmin.md
            [['write_file', ['path' => 'docs/interface/painel-superadmin.md', 'content' => "# Painel Superadmin\n\n## Integridade\n- Íntegra\n"]]],
            [$finish],
        ], $this->checks());

        $review = $agent->run($this->review('ui.superadmin'))->fresh();

        $this->assertSame('integro', $review->status);
        $this->assertSame(['docs/interface/painel-superadmin.md'], $review->changed_files);
        $prompt = json_encode($agent->sent[0], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Revise a interface do ODSign na área \"Painel Superadmin\"', $prompt);
        $this->assertStringContainsString('resources/js/Layouts/SuperadminLayout.vue (3 linhas)', $prompt);
        $this->assertStringContainsString('O que conferir', $prompt);
        $this->assertStringContainsString('docs/interface/painel-superadmin.md', json_encode($agent->sent[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $system = (fn () => $this->systemPrompt())->call($agent);
        $this->assertStringContainsString('designer de produto e engenheiro de frontend', $system);
        $this->assertStringContainsString('Você não vê as telas', $system);
        $this->assertStringContainsString('docs/interface/painel-superadmin.md', $system);
    }

    public function test_missing_target_ends_the_review_as_error_right_away(): void
    {
        $review = $this->agent([], $this->checks())->run($this->review('ui.nao-existe'))->fresh();

        $this->assertSame('error', $review->status);
        $this->assertNotNull($review->finished_at);
        $this->assertStringContainsString('não existe mais no catálogo', $review->summary);
    }

    public function test_review_targets_cover_modules_and_integrations(): void
    {
        $module = ReviewTarget::find('superadmin.integrations');
        $this->assertSame(['module', 'docs/modulos/superadmin-integrations.md'], [$module->kind, $module->docPath]);
        $this->assertContains('superadmin:integrations', $module->terms);

        foreach (IntegrationReviewCatalog::TARGETS as $type => $t) {
            $target = ReviewTarget::find("integration.{$type}");
            $this->assertTrue($target->isIntegration());
            $this->assertSame($t['doc'] ?? "docs/integracoes/{$type}.md", $target->docPath);
            $this->assertFileExists(base_path($target->docPath), 'o registro de integridade da integração já existe');
            $this->assertStringContainsString('Métodos e arquivos', $target->guidance);
            $this->assertStringContainsString('Aplicações', $target->guidance);
            $this->assertStringContainsString('O que conferir', $target->guidance);
        }
        $this->assertSame('docs/integracoes/selo-icp-brasil.md', ReviewTarget::find('integration.icp_seal')->docPath);
        // Continuar com o Google: registro em docs/integracoes/google.md e pontos de partida pelas classes do fluxo.
        $google = ReviewTarget::find('integration.google');
        $this->assertSame(['Google (Continuar com o Google)', 'docs/integracoes/google.md'], [$google->name, $google->docPath]);
        $this->assertContains('GoogleOAuth', $google->terms);
        $this->assertStringContainsString('LoginHandoffs::complete', $google->guidance);

        // Módulos do app sem chave de funcionalidade (aba Outros módulos).
        foreach (AppModuleReviewCatalog::TARGETS as $name => $t) {
            $target = ReviewTarget::find("module.{$name}");
            $this->assertSame(['module', "module.{$name}", "docs/modulos/{$t['doc']}.md"], [$target->kind, $target->key, $target->docPath]);
            $this->assertFalse($target->isIntegration());
            $this->assertStringContainsString('Métodos e arquivos', $target->guidance);
            $this->assertStringContainsString('Aplicações', $target->guidance);
            $this->assertStringContainsString('O que conferir', $target->guidance);
            $this->assertNotSame('', $t['description']);
        }
        $this->assertSame(['module.proofs', 'module.site', 'module.signup', 'module.checkout', 'module.notifications'], array_column(AppModuleReviewCatalog::list(), 'key'));

        // Interface (UI/UX): na ordem da revisão completa, com o escopo, as pastas (que existem) e o registro em docs/interface.
        $this->assertSame(['ui.components', 'ui.superadmin', 'ui.app', 'ui.signing', 'ui.access'], array_column(InterfaceReviewCatalog::list(), 'key'));
        foreach (InterfaceReviewCatalog::TARGETS as $name => $t) {
            $target = ReviewTarget::find("ui.{$name}");
            $this->assertSame(['interface', "docs/interface/{$t['doc']}.md", 'a interface', 'íntegra'], [$target->kind, $target->docPath, $target->noun(), $target->intact()]);
            $this->assertTrue($target->isInterface());
            $this->assertSame('interface', ReviewTarget::category($target->key));
            $this->assertStringContainsString('Arquivos e componentes', $target->guidance);
            $this->assertStringContainsString('Telas e fluxos', $target->guidance);
            $this->assertStringContainsString('O que conferir', $target->guidance);
            foreach ($target->paths as $path) {
                $this->assertFileExists(base_path($path), "o escopo de ui.{$name} aponta para um caminho que existe");
            }
        }
        $this->assertSame(['app', 'superadmin', 'others', 'integrations'], [ReviewTarget::category('contacts'), ReviewTarget::category('superadmin.team'), ReviewTarget::category('module.site'), ReviewTarget::category('integration.s3')]);

        // Catálogo da página: categorias na ordem das abas e todos os itens revisáveis.
        $this->assertSame(['interface', 'app', 'superadmin', 'others', 'integrations'], array_column(ReviewCatalog::categories(), 'key'));
        $items = collect(ReviewCatalog::items());
        $this->assertSame(['interface', 'app', 'superadmin', 'others', 'integrations'], $items->pluck('category')->unique()->values()->all());
        $this->assertSame(count(FeatureManager::CATALOG) + count(InterfaceReviewCatalog::TARGETS) + count(AppModuleReviewCatalog::TARGETS) + count(IntegrationReviewCatalog::TARGETS), $items->count());
        $items->each(fn ($i) => $this->assertNotNull(ReviewTarget::find($i['key']), $i['key']));
        $this->assertSame('Equipe', $items->firstWhere('key', 'superadmin.team')['name']);
        $this->assertNull(ReviewTarget::find('module.nao-existe'));
        $this->assertNull(ReviewTarget::find('integration.anthropic'));
        $this->assertNull(ReviewTarget::find('nao-existe'));
    }
}
