<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\LoginHandoffs;
use App\Services\Firebase\FirebaseSessions;
use App\Services\Firebase\FirebaseUnavailable;
use App\Support\ErrorPage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sessão do site pelo Firebase (FirebaseSessions, Fase 2): numa sessão aberta pelo cookie do Firebase, o cookie é
 * conferido a cada pedido. Sem ele, vencido, cortado (Encerrar sessões, bloqueio) ou de outra pessoa, a sessão termina
 * e a pessoa volta ao login. No "acessar como", o cookie é o do Superadmin que acessa. Quando a sessão do Laravel expira
 * antes do cookie, ela é reaberta pelo LoginHandoffs::resume. Sessões abertas sem o Firebase (antes da Fase 2, ou com
 * a funcionalidade desligada) passam ao cookie do Firebase na primeira página que a pessoa abre com a funcionalidade
 * ligada (FirebaseSessions::adopt, Fase 5), fora do "acessar como"; se o Firebase falha, seguem como antes.
 */
class FirebaseSession
{
    public function __construct(protected FirebaseSessions $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }
        $session = $request->session();
        $cookie = $request->cookie(FirebaseSessions::COOKIE);
        $cookie = is_string($cookie) ? $cookie : null;
        $uid = $session->get(FirebaseSessions::SESSION_KEY);
        $guard = Auth::guard('web');

        try {
            $owner = $cookie !== null && ((is_string($uid) && $uid !== '') || ! $guard->check()) ? $this->sessions->owner($cookie) : null;
        } catch (FirebaseUnavailable) {
            // O Google não responde e não há como conferir o cookie agora: vale a sessão do site, até a próxima página.
            return $next($request);
        }

        if (is_string($uid) && $uid !== '') {
            $expected = $session->has('impersonator_id') ? User::find($session->get('impersonator_id')) : $guard->user();
            if (! $owner || ! $expected || ! $owner->is($expected) || $owner->firebase_uid !== $uid) {
                return $this->end($request);
            }
        } elseif ($cookie !== null && ! $guard->check()) {
            if ($owner && $this->sessions->wanted($owner)) {
                app(LoginHandoffs::class)->resume($request, $owner);
            } else {
                $this->sessions->close($request);
            }
        } elseif ($request->isMethod('GET') && ! $session->has('impersonator_id') && $guard->check()) {
            $this->sessions->adopt($request, $guard->user(), $guard->getRecallerName());
        }

        return $next($request);
    }

    protected function end(Request $request): Response
    {
        $this->sessions->close($request);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => 'Sua sessão terminou. Entre de novo.'], 401);
        }
        if (ErrorPage::keepsScreen($request)) {
            return ErrorPage::sessionEnded();
        }

        // Página inteira, como o Sair (LoginController::destroy): as telas do Superadmin com o HMR deixam de valer.
        return Inertia::location(route('login', ['aviso' => 'expirou']));
    }
}
