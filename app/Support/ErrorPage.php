<?php

namespace App\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Páginas de erro das telas em português (Pages/Error.vue), no lugar das páginas em inglês do Laravel: link de
 * assinatura inválido ou expirado, sessão vencida, acesso negado, falha e manutenção. API e pedidos JSON seguem com as
 * respostas de bootstrap/app.php. Com APP_DEBUG ligado, o 500 continua com a página de depuração.
 */
final class ErrorPage
{
    public const STATUSES = [403, 404, 410, 419, 429, 500, 503];

    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        $status = $response->getStatusCode();
        if (! in_array($status, self::STATUSES, true) || $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
            return $response;
        }
        if ($status === 500 && config('app.debug')) {
            return $response;
        }
        // Formulário enviado com a sessão vencida: volta para a tela com o aviso, sem perder a página.
        if ($status === 419 && $request->header('X-Inertia')) {
            return back()->with('error', 'Sua sessão expirou. Recarregue a página e tente de novo.');
        }

        try {
            return Inertia::render('Error', ['status' => $status, 'message' => self::message($e)])
                ->toResponse($request)
                ->setStatusCode($status);
        } catch (Throwable) {
            return $response; // a própria página não montou (ex.: build ausente): fica a resposta original
        }
    }

    /** Só o texto que o app escreveu num abort(); nunca nomes internos (model, rota) nem as frases do Laravel. */
    private static function message(Throwable $e): ?string
    {
        if (! $e instanceof HttpExceptionInterface || $e->getPrevious() instanceof ModelNotFoundException) {
            return null;
        }
        $message = trim($e->getMessage());
        if ($message === '' || str_starts_with($message, 'The route') || str_contains($message, '\\') || $message === 'Service Unavailable') {
            return null;
        }

        return $message;
    }
}
