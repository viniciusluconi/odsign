<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Support\SupportMcp;
use App\Services\Support\SupportToolDenied;
use App\Services\Support\SupportTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Servidor MCP do atendimento (Streamable HTTP, sem sessão nem eventos): só as ferramentas de SupportTools, para o Chatwoot
 * da equipe. Desligado, responde 404, como se não existisse.
 */
class SupportMcpController extends Controller
{
    /** Revisões do protocolo aceitas na conexão, da mais nova para a mais antiga. */
    protected const VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    public function __invoke(Request $request, SupportTools $tools): JsonResponse|Response
    {
        abort_unless(SupportMcp::enabled(), 404, 'Endpoint não encontrado.');
        if (! SupportMcp::accepts($request->bearerToken())) {
            return response()->json(['message' => 'Não autenticado.'], 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        $method = $request->json('method');
        $id = $request->json('id');
        if (! is_string($method)) {
            return $this->error($id, -32600, 'Pedido inválido.');
        }
        if ($id === null) {
            return response()->noContent(202);
        }

        return match ($method) {
            'initialize' => $this->result($id, [
                'protocolVersion' => in_array($request->json('params.protocolVersion'), self::VERSIONS, true) ? $request->json('params.protocolVersion') : self::VERSIONS[0],
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => 'ODSign Atendimento', 'version' => '1.0.0'],
            ]),
            'ping' => $this->result($id, (object) []),
            'tools/list' => $this->result($id, ['tools' => SupportTools::definitions()]),
            'tools/call' => $this->call($id, $tools, $request->json('params.name'), $request->json('params.arguments')),
            default => $this->error($id, -32601, 'Método não encontrado.'),
        };
    }

    protected function call(mixed $id, SupportTools $tools, mixed $name, mixed $arguments): JsonResponse
    {
        if (! in_array($name, array_column(SupportTools::definitions(), 'name'), true)) {
            return $this->error($id, -32602, 'Ferramenta desconhecida.');
        }
        try {
            $text = json_encode($tools->run($name, is_array($arguments) ? $arguments : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            return $this->result($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => false]);
        } catch (SupportToolDenied $e) {
            return $this->result($id, ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true]);
        }
    }

    protected function result(mixed $id, mixed $result): JsonResponse
    {
        return $this->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    protected function error(mixed $id, int $code, string $message): JsonResponse
    {
        return $this->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }

    /** @param  array<string, mixed>  $data */
    protected function json(array $data): JsonResponse
    {
        return response()->json($data, 200, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
