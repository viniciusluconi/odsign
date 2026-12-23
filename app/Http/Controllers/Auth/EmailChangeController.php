<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\EmailChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Link de confirmação do e-mail novo (App\Services\Auth\EmailChanges): vale sem estar logado (a pessoa pode abrir o
 * e-mail em outro aparelho). Abrir só mostra o endereço, na tela dos links de senha, e quem troca é o botão: filtros de
 * e-mail abrem os links antes da pessoa. Logada, ela volta a Meu perfil; senão, ao login com o aviso.
 */
class EmailChangeController extends Controller
{
    /** Avisos do login para quem confirma sem estar logado (LoginController::NOTICES). */
    protected const NOTICES = ['ok' => 'email', 'invalid' => 'email-invalido', 'taken' => 'email-em-uso'];

    protected const MESSAGES = [
        'ok' => 'E-mail de login trocado. Use o novo endereço para entrar.',
        'invalid' => 'O link de confirmação venceu, já foi usado ou foi substituído por um pedido mais novo. Peça a troca de novo.',
        'taken' => 'O novo e-mail passou a ser usado por outra pessoa. Peça a troca com outro endereço.',
    ];

    public function show(Request $request, int $user, string $stamp, EmailChanges $changes): Response|RedirectResponse
    {
        $target = User::query()->find($user);
        if (! $target || ! $request->hasValidRelativeSignature() || ! $changes->awaits($target, $stamp)) {
            return $this->answer($request, $target, 'invalid');
        }

        return Inertia::render('Auth/ResetPassword', ['token' => '', 'email' => $target->pending_email, 'action' => $request->getRequestUri(), 'newEmail' => true]);
    }

    public function confirm(Request $request, int $user, string $stamp, EmailChanges $changes): RedirectResponse
    {
        $target = User::query()->find($user);

        return $this->answer($request, $target, $target && $request->hasValidRelativeSignature() ? $changes->confirm($target, $stamp) : 'invalid');
    }

    protected function answer(Request $request, ?User $target, string $result): RedirectResponse
    {
        if ($target && $request->user()?->is($target)) {
            return redirect()->route('settings.profile')->with($result === 'ok' ? 'success' : 'error', self::MESSAGES[$result]);
        }

        return redirect()->route('login', ['aviso' => self::NOTICES[$result]]);
    }
}
