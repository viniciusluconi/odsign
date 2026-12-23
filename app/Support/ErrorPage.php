<?php

namespace App\Support;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Páginas de erro das telas em português (Pages/Error.vue), no lugar das páginas em inglês do Laravel: link de
 * assinatura inválido ou expirado, sessão vencida, acesso negado, falha e manutenção. API e pedidos JSON seguem com as
 * respostas de bootstrap/app.php, com as frases do Laravel em português. Com APP_DEBUG ligado, o 500 continua com a página
 * de depuração.
 */
final class ErrorPage
{
    public const STATUSES = [403, 404, 410, 413, 419, 429, 500, 503];

    /** Pedido acima de SendingCapabilities::MAX_TOTAL_MB (a mesma frase dos proxies: docker/nginx e docker/waf). */
    public const TOO_LARGE = 'O envio passa de 30 MB. Escolha arquivos menores ou envie menos arquivos por vez.';

    /** Frases do Laravel, em inglês, que chegariam assim à API, aos apps e aos avisos das telas. */
    private const TRANSLATED = [
        'Server Error' => 'Não foi possível concluir agora por um erro interno. Tente de novo em alguns minutos.',
        'Service Unavailable' => 'O ODSign está passando por uma atualização. Tente de novo em alguns minutos.',
        'The POST data is too large.' => self::TOO_LARGE,
        'This action is unauthorized.' => 'Você não tem permissão para fazer isso.',
        'Unauthenticated.' => 'Sua sessão expirou. Entre de novo para continuar.',
        'CSRF token mismatch.' => 'Sua sessão expirou. Recarregue a página e tente de novo.',
        'Too Many Attempts.' => 'Muitas tentativas. Aguarde um minuto e tente de novo.',
    ];

    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        $status = $response->getStatusCode();
        if ($response instanceof JsonResponse && ! $request->header('X-Inertia')) {
            $data = (array) $response->getData(true);
            $message = is_string($data['message'] ?? null) ? (self::TRANSLATED[$data['message']] ?? null) : null;

            return $message ? $response->setData(['message' => $message] + $data) : $response;
        }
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
        if ($message === '' || str_starts_with($message, 'The route') || str_contains($message, '\\') || isset(self::TRANSLATED[$message])) {
            return null;
        }

        return $message;
    }
}
