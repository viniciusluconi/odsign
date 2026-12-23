<?php

namespace App\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Páginas de erro das telas em português (Pages/Error.vue), no lugar das páginas em inglês do Laravel: link de
 * assinatura inválido ou expirado, sessão vencida, acesso negado, falha e manutenção. A ação que falha ou é recusada (um
 * formulário, o Assinar) volta para a tela de onde saiu, com o aviso: a página de erro ficaria no endereço da ação, que não
 * abre de novo.
 * A API, os apps e as chamadas que a própria tela faz (JSON) levam a mesma frase. Com APP_DEBUG ligado, o 500 continua com
 * a página de depuração.
 */
final class ErrorPage
{
    public const STATUSES = [403, 404, 405, 410, 413, 419, 429, 500, 503];

    /** Recusas de uma ação da tela, que voltam para ela com o aviso. */
    private const ACTIONS = [409, 413, 419, 422, 429, 500, 503];

    /** Pedido acima de SendingCapabilities::MAX_TOTAL_MB (a mesma frase dos proxies: docker/nginx e docker/waf). */
    public const TOO_LARGE = 'O envio passa de 30 MB. Escolha arquivos menores ou envie menos arquivos por vez.';

    /** O que a pessoa lê quando o app não escreveu a própria mensagem. */
    private const MESSAGES = [
        401 => 'Sua sessão expirou. Entre de novo para continuar.',
        403 => 'Você não tem permissão para fazer isso.',
        404 => 'O que você procura não existe mais. Atualize a página.',
        405 => 'Este endereço não abre direto. Volte à página anterior e tente de novo.',
        409 => 'Não foi possível concluir. Atualize a página e tente de novo.',
        410 => 'Este link não vale mais.',
        413 => self::TOO_LARGE,
        419 => 'Sua sessão expirou. Recarregue a página e tente de novo.',
        422 => 'Não foi possível concluir. Atualize a página e tente de novo.',
        429 => 'Muitas tentativas. Aguarde um minuto e tente de novo.',
        500 => 'Não foi possível concluir agora por um erro interno. Tente de novo em alguns minutos.',
        503 => 'O ODSign está passando por uma atualização. Tente de novo em alguns minutos.',
    ];

    /** Frases do Laravel e do Symfony, em inglês, que não chegam a ninguém. */
    private const FRAMEWORK = '/^(?:The .+|No query results .+|Too Many Attempts\.|CSRF token mismatch\.|This action is unauthorized\.|Unauthenticated\.|Invalid signature\.|Service Unavailable|Server Error|Not Found|Forbidden|Unauthorized)$/';

    /** Salvar ou enviar em Preparar com a sessão vencida: o login no lugar da tela perderia tudo o que a pessoa digitou. */
    public static function keepsScreen(Request $request): bool
    {
        return $request->header('X-Inertia') && $request->routeIs('envelopes.update');
    }

    public static function sessionEnded(): JsonResponse
    {
        return response()->json(['message' => self::MESSAGES[401]], 401);
    }

    public static function respond(Response $response, Throwable $e, Request $request): Response
    {
        if ($e instanceof AuthenticationException && self::keepsScreen($request)) {
            return self::sessionEnded();
        }
        $status = $response->getStatusCode();
        if ($response instanceof JsonResponse && ! $request->header('X-Inertia')) {
            $data = (array) $response->getData(true);

            return isset(self::MESSAGES[$status]) && self::own($data['message'] ?? null) === null ? $response->setData(['message' => self::MESSAGES[$status]] + $data) : $response;
        }
        $message = $e instanceof HttpExceptionInterface && ! $e->getPrevious() instanceof ModelNotFoundException ? self::own($e->getMessage()) : null;
        $shown = ! $request->is('api/*') && ! ($status === 500 && config('app.debug'));
        if ($shown && $request->header('X-Inertia') && ! $request->isMethod('GET') && (in_array($status, self::ACTIONS, true) || $e instanceof PlanLocked)) {
            // Recusado antes de a sessão abrir (pedido maior que o PHP aceita, manutenção), o aviso se perderia na volta: vai a própria
            // resposta, que a tela mostra (httpException em app.ts), com a frase no lugar da página em inglês do Laravel: a tela aberta
            // antes de uma troca de versão a abre numa janela. 303: o navegador volta sempre com GET.
            $message ??= self::MESSAGES[$status];

            return $request->hasSession() ? back(303)->with('error', $message) : $response->setContent('<p>'.e($message).'</p>');
        }
        if (! $shown || ! in_array($status, self::STATUSES, true) || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
            return $response;
        }

        try {
            $outsidePlan = $e instanceof PlanLocked && $e->outsidePlan;

            return Inertia::render('Error', ['status' => $status, 'message' => $message, 'outsidePlan' => $outsidePlan, 'plansUrl' => $outsidePlan && $request->user()?->isAdmin() ? route('settings.plan') : null])
                ->toResponse($request)
                ->setStatusCode($status);
        } catch (Throwable) {
            return $response; // a própria página não montou (ex.: build ausente): fica a resposta original
        }
    }

    /** Só o texto que o app escreveu num abort(); nunca nomes internos (model, rota) nem as frases do Laravel. */
    private static function own(mixed $message): ?string
    {
        $message = is_string($message) ? trim($message) : '';

        return $message === '' || str_contains($message, '\\') || preg_match(self::FRAMEWORK, $message) ? null : $message;
    }
}
