<?php

namespace App\Services\Review;

use App\Models\ModuleReview;
use stdClass;
use Throwable;

/**
 * Servidor MCP (JSON-RPC 2.0 por stdio, uma mensagem por linha) com as ferramentas da revisão de módulo.
 * Na conexão pela assinatura o Claude Code não expõe as chamadas de ferramenta cruas, então a revisão
 * roda o CLI apontando para este servidor (php artisan odsign:review-mcp <id>), que executa as mesmas
 * ferramentas e regras do laço da API ({@see ReviewTools}). Com a revisão encerrada (cancelada, prazo
 * ou concluída), recusa novas chamadas.
 */
class ReviewMcpServer
{
    /** Nome do servidor no --mcp-config; as ferramentas chegam ao modelo como mcp__odsign-review__<nome>. */
    public const NAME = 'odsign-review';

    /** Versões do protocolo aceitas (a primeira é a preferida quando o cliente pede outra). */
    public const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    public function __construct(protected ModuleReview $review, protected ReviewTools $tools) {}

    /**
     * Configuração stdio do servidor para o --mcp-config do Claude Code.
     *
     * @return array{type: string, command: string, args: list<string>}
     */
    public static function config(ModuleReview $review): array
    {
        return ['type' => 'stdio', 'command' => PHP_BINARY, 'args' => [base_path('artisan'), 'odsign:review-mcp', (string) $review->getKey()]];
    }

    /** Nome completo de uma ferramenta, como o Claude Code a apresenta (e como vai no --allowedTools). */
    public static function toolName(string $tool): string
    {
        return 'mcp__'.self::NAME.'__'.$tool;
    }

    /**
     * Atende até o fim da entrada.
     *
     * @param  resource  $in
     * @param  resource  $out
     */
    public function serve($in, $out): void
    {
        while (($line = fgets($in)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            if (($response = $this->handleLine($line)) !== null) {
                fwrite($out, $this->encode($response)."\n");
                fflush($out);
            }
        }
    }

    /** @return array<string, mixed>|null */
    public function handleLine(string $line): ?array
    {
        $message = json_decode($line, true);

        return is_array($message) ? $this->handle($message) : $this->error(null, -32700, 'Parse error');
    }

    /**
     * Uma mensagem JSON-RPC. Notificações (sem id) não têm resposta.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|null
     */
    public function handle(array $message): ?array
    {
        if (! array_key_exists('id', $message)) {
            return null;
        }
        $id = $message['id'];
        $method = $message['method'] ?? null;
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        if (! is_string($method)) {
            return $this->error($id, -32600, 'Invalid Request');
        }

        try {
            $result = match ($method) {
                'initialize' => [
                    'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOL_VERSIONS, true) ? $params['protocolVersion'] : self::PROTOCOL_VERSIONS[0],
                    'capabilities' => ['tools' => new stdClass],
                    'serverInfo' => ['name' => self::NAME, 'title' => 'ODSign — revisão de módulo', 'version' => '1.0.0'],
                    'instructions' => 'Ferramentas da revisão de módulo do ODSign. A revisão só termina pela ferramenta finish.',
                ],
                'ping' => new stdClass,
                'tools/list' => ['tools' => array_map(fn (array $t) => [
                    'name' => $t['name'],
                    'description' => $t['description'],
                    'inputSchema' => $t['schema'],
                ], $this->tools->definitions())],
                'tools/call' => $this->call($params),
                default => null,
            };
        } catch (Throwable $e) {
            report($e);

            return $this->error($id, -32603, 'Erro interno: '.mb_strimwidth($e->getMessage(), 0, 300, '…'));
        }

        return $result === null ? $this->error($id, -32601, "Method not found: {$method}") : ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    protected function call(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        $this->review->refresh();
        if (! $this->review->isRunning() || $this->review->finished_at || $this->review->cancel_requested) {
            return $this->text('Erro: esta revisão já foi encerrada (concluída, cancelada ou por tempo). Não chame mais ferramentas; encerre a resposta.', true);
        }

        [$content, $isError] = $this->tools->dispatch($name, $params['arguments'] ?? []);

        return $this->text($content, $isError);
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    protected function text(string $text, bool $isError): array
    {
        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError];
    }

    /** @return array<string, mixed> */
    protected function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /** @param  array<string, mixed>  $response */
    public function encode(array $response): string
    {
        // Arquivos lidos podem ter bytes fora do UTF-8: substitui em vez de falhar a resposta inteira.
        return (string) json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
