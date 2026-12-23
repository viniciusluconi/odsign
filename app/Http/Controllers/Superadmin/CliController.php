<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Host\CliGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Superadmin › CLI (docs/modulos/cli.md): a página do terminal do root, o ingresso da conexão e os avisos do serviço do host. */
class CliController extends Controller
{
    public function __construct(protected CliGateway $cli) {}

    /**
     * Sempre numa carga completa, e nunca por uma visita do Inertia: a política de conteúdo, que só deixa rodar o JavaScript do
     * próprio app na página em que a senha do root é digitada, vale para o documento inteiro.
     */
    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('superadmin.cli'));
        }
        $nonce = Vite::useCspNonce();
        $socket = ($request->isSecure() ? 'wss' : 'ws').'://'.$request->getHttpHost();
        $response = Inertia::render('Superadmin/Cli', ['state' => $this->cli->state(), 'path' => CliGateway::PATH, 'version' => CliGateway::VERSION])->toResponse($request);
        $response->headers->add([
            // Estilos soltos: o terminal e os componentes os escrevem nos elementos. O wasm é o das imagens no terminal (SIXEL).
            'Content-Security-Policy' => "default-src 'none'; script-src 'self' 'nonce-{$nonce}' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; "
                ."connect-src 'self' {$socket}; worker-src 'self' blob:; manifest-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cache-Control' => 'no-store, private',
        ]);

        return $response;
    }

    public function ticket(Request $request): JsonResponse
    {
        abort_unless($this->cli->state() === 'ready', 409, 'O serviço da CLI não está instalado neste servidor.');

        return response()->json(['ticket' => $this->cli->ticket($request)], 200, ['Cache-Control' => 'no-store, private']);
    }

    /** Conferências e avisos do serviço do host, assinados com a chave do instalador (routes/api.php). */
    public function event(Request $request): JsonResponse
    {
        $message = $this->cli->read($request);
        abort_unless($message, 403);
        // Uma vez só: o serviço repete com o mesmo código o aviso que ficou sem resposta, e o que já entrou não entra de novo.
        $seen = 'cli:event:'.$message['code'];
        abort_unless(Cache::add($seen, true, now()->addHour()), 409);
        $user = User::find($message['user']);
        if ($message['event'] === 'check') {
            return response()->json(['ok' => $user && $this->cli->allows($user, $message['session'])]);
        }
        abort_unless($user && in_array($message['event'], CliGateway::EVENTS, true), 422);
        $this->cli->record($user, $message['event'], $message['data']);

        return response()->json(['ok' => true]);
    }
}
