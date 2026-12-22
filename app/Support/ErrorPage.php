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
 * assinatura inválido ou expirado, sessão vencida, acesso negado, falha e manutenção. A ação que falha (um formulário, o
 * Assinar) volta para a tela de onde saiu, com o aviso: a página de erro ficaria no endereço da ação, que não abre de novo.
 * As chamadas que a própria tela faz (JSON) levam a mesma frase. A API segue com as respostas de bootstrap/app.php. Com
 * APP_DEBUG ligado, o 500 continua com a página de depuração.
 */
final class ErrorPage
{
    public const STATUSES = [403, 404, 405, 410, 419, 429, 500, 503];

    /** O que a pessoa lê quando o app não escreveu a própria mensagem. */
    private const MESSAGES = [
        403 => 'Você não tem permissão para fazer isso.',
        404 => 'O que você procura não existe mais. Atualize a página.',
        405 => 'Este endereço não abre direto. Volte à página anterior e tente de novo.',
        410 => 'Este link não vale mais.',
        419 => 'Sua sessão expirou. Recarregue a página e tente de novo.',
        429 => 'Muitas tentativas. Aguarde um minuto e tente de novo.',
        500 => 'Não foi possível concluir agora por um erro interno. Tente de novo em alguns minutos.',
        503 => 'O ODSign está passando por uma atualização. Tente de novo em alguns minutos.',
    ];

    /** Frases do Laravel e do Symfony, que não vão para a tela. */
    private const FRAMEWORK = '/^(?:The .+|No query results .+|Too Many Attempts\.|CSRF token mismatch\.|This action is unauthorized\.|Invalid signature\.|Service Unavailable|Server Error|Not Found|Forbidden|Unauthorized)$/';

    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        $status = $response->getStatusCode();
        if (! in_array($status, self::STATUSES, true) || $request->is('api/*') || ($status === 500 && config('app.debug'))) {
            return $response;
        }
        $message = self::message($e);
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return $response instanceof JsonResponse ? $response->setData(['message' => $message ?? self::MESSAGES[$status]] + (array) $response->getData(true)) : $response;
        }
        if ($request->header('X-Inertia') && ! $request->isMethod('GET') && in_array($status, [419, 429, 500, 503], true)) {
            return back(303)->with('error', $message ?? self::MESSAGES[$status]); // 303: o navegador volta sempre com GET
        }

        try {
            return Inertia::render('Error', ['status' => $status, 'message' => $message])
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

        return $message === '' || str_contains($message, '\\') || preg_match(self::FRAMEWORK, $message) ? null : $message;
    }
}
