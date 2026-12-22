<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * "Acessar como": a equipe do Superadmin entra como um usuário de cliente (só leitura nos pontos sensíveis, ver
 * docs/superadmin.md), com o motivo opcional no log, a volta para a tela de onde saiu e o fim sozinho depois de
 * MINUTES minutos (ExpireImpersonation).
 */
class ImpersonationController extends Controller
{
    /** Duração máxima de um acesso. */
    public const MINUTES = 60;

    /** Chaves da sessão: quem acessa, desde quando e a tela do Superadmin de onde saiu. */
    public const SESSION = ['impersonator_id', 'impersonation_started_at', 'impersonation_return'];

    public function start(Request $request, User $user)
    {
        $admin = $request->user();
        abort_if($user->id === $admin->id, 422);
        abort_if($user->is_superadmin, 422, 'Não é possível acessar como outro Superadmin.');
        // Quem não pode entrar também não é acessado: a sessão cairia na página seguinte, com a de quem acessa.
        if ($refusal = self::refusal($user)) {
            return back()->with('error', $refusal);
        }
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']], [], ['reason' => 'motivo']);
        $return = self::returnPath((string) url()->previous());
        ActivityLog::record('impersonate_start', $user, array_filter(['motivo' => trim((string) ($data['reason'] ?? '')) ?: null]), "{$admin->name} acessou como {$user->name}");
        Auth::login($user);
        $request->session()->put(['impersonator_id' => $admin->id, 'impersonation_started_at' => now()->toIso8601String(), 'impersonation_return' => $return]);

        return redirect()->route('home')->with('success', "Você está acessando como {$user->name}. O acesso termina sozinho em ".self::MINUTES.' minutos.');
    }

    /** Por que não dá para acessar como a pessoa agora (null: dá). */
    public static function refusal(User $user): ?string
    {
        return match ($user->signInRefusal()) {
            null => null,
            'bloqueado' => 'Usuário bloqueado: desbloqueie para acessar como ele.',
            'plano' => 'A conta está suspensa até contratar um plano: só o administrador dela entra.',
            default => 'Conta suspensa: reative a conta para acessar como quem usa.',
        };
    }

    public function stop(Request $request)
    {
        abort_unless($request->session()->has('impersonator_id'), 403);

        return self::end($request)->with('success', 'De volta ao Superadmin.');
    }

    /**
     * Encerra o acesso: volta a sessão para quem acessava e leva à tela de onde saiu (ou ao Hoje). Se quem acessava não
     * existe mais ou deixou de ser Superadmin, a sessão é encerrada (nunca fica como o usuário acessado, sem a faixa).
     */
    public static function end(Request $request, bool $expired = false): RedirectResponse
    {
        $session = $request->session();
        $id = $session->get('impersonator_id');
        $return = $session->get('impersonation_return');
        $session->forget(self::SESSION);
        if (! $id || ! ($admin = User::find($id)) || ! $admin->is_superadmin) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();

            return redirect()->route('login.start');
        }
        $user = $request->user();
        if ($expired) {
            // Fim pelo tempo: fica no log em nome de quem acessava.
            Auth::login($admin);
            ActivityLog::record('impersonate_expired', $user, ['minutos' => self::MINUTES]);
        } else {
            ActivityLog::record('impersonate_stop', $user);
            Auth::login($admin);
        }

        // Sem a tela de origem, o início do Superadmin: o Dashboard com o módulo Sistema; sem ele, o painel Hoje.
        return redirect()->to(self::returnPath((string) $return) ?? route(feature('superadmin.system', $admin) ? 'superadmin.system.dashboard' : 'superadmin.dashboard'));
    }

    /** Desde quando o acesso em andamento vale (ou null fora dele). */
    public static function startedAt(Request $request): ?Carbon
    {
        $at = $request->session()->get('impersonation_started_at');

        return $request->session()->has('impersonator_id') && is_string($at) ? Carbon::parse($at) : null;
    }

    /** Só telas do próprio Superadmin (caminho e consulta, sem outro host): nunca um redirecionamento aberto. */
    public static function returnPath(string $url): ?string
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if (! is_string($path) || ! preg_match('#^/superadmin(/|$)#', $path) || (isset($parts['host']) && $parts['host'] !== request()->getHost())) {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
