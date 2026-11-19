<?php

namespace Tests\Feature;

use App\Jobs\AnswerWhatsAppReply;
use App\Models\Integration;
use App\Models\WhatsappReply;
use App\Services\Ai\AnthropicService;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\SupportAssistant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Fila própria da IA: a resposta às mensagens recebidas no WhatsApp (AnswerWhatsAppReply, pela IA ou automática) vai
 * para a fila "assistant", atendida só pelo worker queue-assistant do docker-compose.yml, para e-mails e envios da fila
 * default não esperarem a IA (até 1 min por resposta). O retry_after das filas fica acima do tempo limite de todos os
 * jobs e workers: abaixo dele, um job ainda em execução seria entregue a outro worker e rodaria duas vezes. E o
 * stop_grace_period de cada worker fica acima do job mais longo das filas dele: ao recriar ou reiniciar o container, o
 * worker termina o job em andamento antes de sair (com o padrão de 10 s do Docker, o job seria cortado no meio).
 */
class AssistantQueueTest extends TestCase
{
    protected const SECRET = 'segredo-do-app';

    /** Folga mínima entre o tempo limite de um job e o retry_after (o Laravel pede alguns segundos). */
    protected const MARGIN_SECONDS = 10;

    /** Tempo limite do queue:work sem --timeout. */
    protected const WORKER_DEFAULT_TIMEOUT = 60;

    /** Espera do Docker sem stop_grace_period, entre o pedido para parar e o fim forçado do container. */
    protected const DOCKER_DEFAULT_GRACE = '10s';

    /** Arquivos do Compose, na ordem em que o docker compose os junta (o override por cima). */
    protected const COMPOSE_FILES = ['docker-compose.yml', 'docker-compose.override.yml'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.OUT1']]])]);
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => [
            'token' => 'EAAG-TOKEN', 'waba_id' => '111', 'phone_number_id' => '222', 'app_id' => '333', 'app_secret' => self::SECRET, 'verify_token' => 'verifica-123', 'api_version' => 'v27.0',
        ]]);
        app(IntegrationConfigurator::class)->apply();
        Queue::fake();
    }

    /** Mensagem de texto recebida pelo webhook da Meta (o mesmo caminho da produção até o WhatsAppInbound). */
    protected function inbound(string $id, string $text): WhatsappReply
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => '222'],
            'contacts' => [['wa_id' => '551187654321', 'profile' => ['name' => 'Maria S.']]],
            'messages' => [['id' => $id, 'from' => '551187654321', 'timestamp' => '1800000000', 'type' => 'text', 'text' => ['body' => $text]]],
        ]]]]]]);
        $this->call('POST', route('webhooks.whatsapp'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::SECRET)], $body)->assertOk();

        return WhatsappReply::where('wamid', $id)->sole();
    }

    public function test_the_assistant_answer_goes_to_the_assistant_queue(): void
    {
        $this->app->instance(AnthropicService::class, new AnthropicService('sk-ant-x'));
        SupportAssistant::save(['enabled' => true]);
        $this->assertTrue(app(SupportAssistant::class)->active());

        $reply = $this->inbound('wamid.IN1', 'Como troco minha senha?');

        Queue::assertPushedTimes(AnswerWhatsAppReply::class, 1);
        Queue::assertPushedOn('assistant', AnswerWhatsAppReply::class, fn (AnswerWhatsAppReply $job) => $job->replyId === $reply->id
            && $job->delay !== null // espera as mensagens em sequência (SupportAssistant::DEBOUNCE_SECONDS)
            && $job->connection === null); // conexão padrão: database na produção, sync nos testes
    }

    public function test_the_automatic_answer_also_goes_to_the_assistant_queue(): void
    {
        $this->assertFalse(app(SupportAssistant::class)->active(), 'assistente desligado por padrão');

        $reply = $this->inbound('wamid.IN1', 'Oi, preciso de ajuda');

        Queue::assertPushedTimes(AnswerWhatsAppReply::class, 1);
        Queue::assertPushedOn('assistant', AnswerWhatsAppReply::class, fn (AnswerWhatsAppReply $job) => $job->replyId === $reply->id && $job->delay === null);
    }

    public function test_compose_runs_a_dedicated_worker_for_the_assistant_queue(): void
    {
        $workers = $this->composeWorkers();

        $assistant = array_values(array_filter($workers, fn (array $w) => in_array(AnswerWhatsAppReply::QUEUE, $w['queues'], true)));
        $this->assertCount(1, $assistant, 'docker-compose.yml precisa de um worker para a fila da IA (serviço queue-assistant)');
        $this->assertSame('queue-assistant', $assistant[0]['service']);
        $this->assertSame([AnswerWhatsAppReply::QUEUE], $assistant[0]['queues'], 'o worker da IA não atende outras filas');
        $this->assertContains(['default', 'slow'], array_column($workers, 'queues'), 'e-mails e envios seguem no worker da fila default');
    }

    public function test_retry_after_stays_above_every_job_and_worker_timeout(): void
    {
        $timeouts = array_column($this->composeWorkers(), 'timeout', 'service');
        foreach ($this->jobs() as $class => $job) {
            $timeouts[$class] = $job['timeout'] ?? self::WORKER_DEFAULT_TIMEOUT;
        }
        $this->assertSame(150, $timeouts[AnswerWhatsAppReply::class]);

        foreach (['database', 'redis', 'beanstalkd'] as $connection) {
            $retryAfter = (int) config("queue.connections.{$connection}.retry_after");
            foreach ($timeouts as $name => $timeout) {
                $this->assertLessThanOrEqual($retryAfter - self::MARGIN_SECONDS, $timeout, "{$name}: tempo limite de {$timeout} s sem folga para o retry_after de {$retryAfter} s ({$connection}); suba o retry_after em config/queue.php.");
            }
        }
    }

    public function test_stop_grace_period_outlasts_the_longest_job_of_each_worker(): void
    {
        $jobs = $this->jobs();
        $this->assertSame(AnswerWhatsAppReply::QUEUE, $jobs[AnswerWhatsAppReply::class]['queue'], 'vale a fila escolhida no construtor do job');

        foreach ($this->composeWorkers() as $worker) {
            // Tempo máximo de cada job das filas do worker: o do próprio job ou, sem ele, o --timeout do worker.
            $timeouts = [];
            foreach ($jobs as $class => $job) {
                if (in_array($job['queue'], $worker['queues'], true)) {
                    $timeouts[class_basename($class)] = $job['timeout'] ?? $worker['timeout'];
                }
            }
            $timeouts = $timeouts ?: ['queue:work --timeout' => $worker['timeout']];
            $longest = max($timeouts);
            $this->assertGreaterThan($longest, $worker['grace'], sprintf(
                '%s: stop_grace_period de %s s não espera o job mais longo das filas dele (%s, %d s): recriar ou reiniciar o container cortaria o job no meio. Suba o stop_grace_period no docker-compose.yml.',
                $worker['service'], $worker['grace'], array_search($longest, $timeouts, true), $longest,
            ));
        }
    }

    /** O mesmo worker nas formas que o YAML aceita para o command (texto, lista, várias linhas). */
    public static function commandForms(): array
    {
        return [
            'texto' => ['command: php artisan queue:work --queue=assistant --timeout=130'],
            'entre aspas' => ['command: "php artisan queue:work --queue=assistant --timeout=130" # comentário'],
            'opções com espaço' => ["command: 'php artisan queue:work --queue assistant --timeout 130'"],
            'lista em linha' => ['command: ["php", "artisan", "queue:work", "--queue=assistant", "--timeout=130"]'],
            'lista em linha em várias linhas' => ["command: [\n      php, artisan, queue:work,\n      '--queue=assistant', --timeout=130\n    ]"],
            'lista em itens' => ["command:\n      - php\n      - artisan\n      - queue:work # comentário\n      - \"--queue=assistant\"\n      - --timeout=130"],
            'lista em itens sem recuo' => ["command:\n    - php\n    - artisan\n    - queue:work\n    - --queue=assistant\n    - --timeout=130"],
            'texto em várias linhas' => ["command: php artisan queue:work\n      --queue=assistant\n      --timeout=130"],
            'bloco dobrado (>)' => ["command: >-\n      php artisan queue:work\n      --queue=assistant --timeout=130"],
            'bloco literal (|)' => ["command: |\n      php artisan queue:work --queue=assistant --timeout=130"],
            'dentro de sh -c' => ['command: ["sh", "-c", "php artisan queue:work --queue=assistant --timeout=130"]'],
        ];
    }

    #[DataProvider('commandForms')]
    public function test_reads_the_worker_command_in_every_yaml_form(string $command): void
    {
        $yaml = "services:\n  app:\n    command: php artisan serve\n\n  # worker da IA\n  worker:\n    image: odsign-php:dev\n    {$command}\n"
            ."    stop_grace_period: \"2m10s\" # 130 s\n    depends_on: [app]\n\nvolumes:\n  dados:\n";

        $this->assertSame([['service' => 'worker', 'queues' => ['assistant'], 'timeout' => 130, 'grace' => 130.0]], $this->composeWorkers($yaml));
    }

    public function test_the_override_replaces_the_worker_settings_and_the_docker_default_applies(): void
    {
        $base = "services:\n  queue:\n    command: php artisan queue:work --tries=3\n  queue-assistant:\n    command: php artisan queue:work --queue=assistant\n    stop_grace_period: 130s\n";
        $override = "services:\n  queue-assistant:\n    stop_grace_period: 1m\n";

        $this->assertSame([
            ['service' => 'queue', 'queues' => ['default'], 'timeout' => 60, 'grace' => 10.0],
            ['service' => 'queue-assistant', 'queues' => ['assistant'], 'timeout' => 60, 'grace' => 60.0],
        ], $this->composeWorkers($base, $override));
    }

    /**
     * Workers do Compose (sem argumentos, o docker-compose.yml e o override, se houver): serviço, filas (sem --queue, a
     * default da conexão), tempo limite do queue:work e stop_grace_period em segundos.
     *
     * @return list<array{service: string, queues: list<string>, timeout: int, grace: float}>
     */
    protected function composeWorkers(string ...$yamls): array
    {
        $files = array_filter(array_map(fn (string $file) => base_path($file), self::COMPOSE_FILES), 'is_file');
        $services = [];
        foreach ($yamls ?: array_map('file_get_contents', $files) as $yaml) {
            // Como no docker compose, o arquivo seguinte troca a chave inteira (o command não se junta ao anterior).
            foreach ($this->composeServices($yaml) as $name => $keys) {
                $services[$name] = array_replace($services[$name] ?? [], $keys);
            }
        }

        $workers = [];
        foreach ($services as $service => $keys) {
            if (! preg_match('/(?:^|\s)queue:work(\s.*)?$/s', $this->composeText($keys['command'] ?? []), $command)) {
                continue;
            }
            preg_match('/\s--queue(?:=|\s+)([^\s-]\S*)/', $command[1] ?? '', $queue);
            preg_match('/\s--timeout(?:=|\s+)(\d+)/', $command[1] ?? '', $timeout);
            $workers[] = [
                'service' => $service,
                'queues' => explode(',', $queue[1] ?? 'default'),
                'timeout' => (int) ($timeout[1] ?? self::WORKER_DEFAULT_TIMEOUT),
                'grace' => $this->seconds($this->composeText($keys['stop_grace_period'] ?? [self::DOCKER_DEFAULT_GRACE])),
            ];
        }
        $this->assertNotEmpty($workers, 'nenhum queue:work no docker-compose.yml');

        return $workers;
    }

    /**
     * Chaves de cada serviço de um arquivo do Compose, cruas: o que vem depois dos dois-pontos e as linhas seguintes
     * mais recuadas (ou, no mesmo recuo, os itens "- " e o "]" que fecha a lista). Linhas em branco e comentários ficam
     * de fora.
     *
     * @return array<string, array<string, list<string>>>
     */
    protected function composeServices(string $yaml): array
    {
        $services = [];
        $section = $service = $key = $serviceIndent = $keyIndent = null;
        foreach (preg_split('/\R/', $yaml) as $line) {
            $text = trim($line);
            $indent = strspn($line, ' ');
            if ($text === '' || $text[0] === '#') {
                continue;
            } elseif ($indent === 0) {
                $section = trim(explode(':', $text, 2)[0]);
                $service = $key = null;
            } elseif ($section !== 'services') {
                continue;
            } elseif ($indent <= ($serviceIndent ??= $indent)) {
                $service = trim(explode(':', $text, 2)[0]);
                $key = $keyIndent = null;
            } elseif ($indent <= ($keyIndent ??= $indent) && ! in_array($text[0], ['-', ']', '}'], true)) {
                [$key, $value] = explode(':', $text, 2) + [1 => ''];
                $key = trim($key);
                $services[$service][$key] = [$value];
            } elseif ($key !== null) {
                $services[$service][$key][] = $text;
            }
        }

        return $services;
    }

    /**
     * Valor cru de uma chave numa linha só e sem aspas: lista em linha ([a, "b,c"], também em várias linhas) ou em itens
     * ("- a"), bloco de texto (| ou >) ou texto, também continuado nas linhas seguintes.
     *
     * @param  list<string>  $raw
     */
    protected function composeText(array $raw): string
    {
        $inline = $this->withoutComment((string) array_shift($raw));
        $lines = array_map(fn (string $line) => $this->withoutComment($line), $raw);
        $text = match (true) {
            (bool) preg_match('/^[|>][1-9+-]*$/', $inline) => implode(' ', $raw),
            $inline === '' && str_starts_with($lines[0] ?? '', '-') => implode(' ', preg_replace('/^-\s*/', '', $lines)),
            default => trim($inline.' '.implode(' ', $lines)),
        };
        if (preg_match('/^\[(.*)\]$/s', $text, $flow)) {
            preg_match_all('/"(?:\\\\.|[^"\\\\])*"|\'(?:[^\']|\'\')*\'|[^,\s][^,]*/', $flow[1], $items);
            $text = implode(' ', array_map('trim', $items[0]));
        }

        return str_replace(['"', "'"], '', $text);
    }

    /** Linha do YAML sem o comentário do fim ("#" no começo ou depois de um espaço, fora de aspas). */
    protected function withoutComment(string $line): string
    {
        return trim((string) preg_replace_callback(
            '/"(?:\\\\.|[^"\\\\])*"|\'(?:[^\']|\'\')*\'|(?:^|\s)#.*$/',
            fn (array $m) => in_array($m[0][0], ['"', "'"], true) ? $m[0] : '',
            $line,
        ));
    }

    /** Duração do Compose em segundos ("190s", "3m10s", "500ms"; sem unidade, o docker compose recusa). */
    protected function seconds(string $duration): float
    {
        $this->assertMatchesRegularExpression('/^(\d+(\.\d+)?(h|m|s|ms|us))+$/', $duration, "stop_grace_period ilegível: {$duration}");
        preg_match_all('/(\d+(?:\.\d+)?)(h|ms|us|m|s)/', $duration, $parts, PREG_SET_ORDER);
        $unit = ['h' => 3600, 'm' => 60, 's' => 1, 'ms' => 0.001, 'us' => 0.000001];

        return (float) array_sum(array_map(fn (array $part) => (float) $part[1] * $unit[$part[2]], $parts));
    }

    /**
     * Jobs de app/Jobs: a fila (a escolhida no construtor, como em AnswerWhatsAppReply; sem ela, a default) e o tempo
     * limite próprio (null: vale o do worker).
     *
     * @return array<class-string, array{queue: string, timeout: int|null}>
     */
    protected function jobs(): array
    {
        $jobs = [];
        foreach (File::allFiles(app_path('Jobs')) as $file) {
            $class = 'App\\Jobs\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());
            if (! class_exists($class) || ! is_subclass_of($class, ShouldQueue::class) || (new ReflectionClass($class))->isAbstract()) {
                continue;
            }
            // Os construtores só guardam IDs e escolhem a fila: valores de mentira bastam para saber qual.
            $args = [];
            foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $param) {
                $type = $param->getType();
                if (! $param->isDefaultValueAvailable() && $type instanceof ReflectionNamedType && $type->isBuiltin()) {
                    $args[$param->getName()] = match ($type->getName()) {
                        'int' => 0,
                        'float' => 0.0,
                        'bool' => false,
                        'array' => [],
                        default => '',
                    };
                }
            }
            $job = app()->makeWith($class, $args);
            $jobs[$class] = ['queue' => $job->queue ?? 'default', 'timeout' => $job->timeout ?? null];
        }

        return $jobs;
    }
}
