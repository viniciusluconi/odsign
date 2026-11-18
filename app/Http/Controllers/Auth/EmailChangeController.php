<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\EmailChanges;
use App\Support\AuthDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Link de confirmação do e-mail novo (App\Services\Auth\EmailChanges): vale sem estar logado (a pessoa pode abrir o
 * e-mail em outro aparelho). Logada, volta a Meu perfil; senão, ao login com o aviso.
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

    public function confirm(Request $request, int $user, string $stamp, EmailChanges $changes): RedirectResponse
    {
        $target = User::query()->find($user);
        $result = $target && $request->hasValidRelativeSignature() ? $changes->confirm($target, $stamp) : 'invalid';
        if ($target && $request->user()?->is($target)) {
            return redirect()->route('settings.profile')->with($result === 'ok' ? 'success' : 'error', self::MESSAGES[$result]);
        }

        return redirect()->to(AuthDomain::entryUrl('login', ['aviso' => self::NOTICES[$result]]));
    }
}
