<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Senha confirmada há pouco: trocar o e-mail de login ou o celular confirmado (os canais de recuperação da senha e do
 * código por SMS) pede a senha atual. Depois de confirmada, vale por SECONDS segundos na sessão, para o reenvio do código
 * ou uma segunda troca não pedirem de novo. Mesma chave da sessão do password.confirm do Laravel.
 */
final class RecentPassword
{
    public const SECONDS = 900;

    public const KEY = 'auth.password_confirmed_at';

    public static function fresh(Request $request): bool
    {
        return time() - (int) $request->session()->get(self::KEY, 0) < self::SECONDS;
    }

    /** Confere a senha atual (campo current_password), a não ser que ela tenha sido confirmada há pouco. */
    public static function require(Request $request): void
    {
        if (self::fresh($request)) {
            return;
        }
        $password = (string) $request->input('current_password', '');
        if ($password === '' || ! $request->user() || ! auth()->guard()->getProvider()->validateCredentials($request->user(), ['password' => $password])) {
            throw ValidationException::withMessages(['current_password' => $password === '' ? 'Confirme com a sua senha atual.' : 'Senha atual incorreta.']);
        }
        $request->session()->put(self::KEY, time());
    }
}
