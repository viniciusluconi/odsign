<?php

namespace App\Services\Auth;

use App\Models\UserIdentity;

/**
 * Iniciar sessão com a Apple (só no app do iPhone): as mesmas regras de vínculo do Continuar com o Google
 * (GoogleLogin::resolve), com o "sub" da Apple. O e-mail pode ser o de retransmissão da Apple
 * (…@privaterelay.appleid.com), que vira o e-mail da conta quando a pessoa cria a conta assim.
 */
class AppleLogin extends GoogleLogin
{
    protected function provider(): string
    {
        return UserIdentity::APPLE;
    }

    protected function feature(): string
    {
        return 'login.apple';
    }

    protected function message(string $key): string
    {
        return match ($key) {
            'unverified' => 'A Apple não confirmou este e-mail. Entre com o e-mail e a senha.',
            'lost' => 'Não encontramos a conta ligada a esta Apple ID. Fale com o suporte.',
            'signup_off' => 'Criar a conta com a Apple não está disponível. Use o cadastro com e-mail e senha.',
            'other' => 'Esta conta já está ligada a outra Apple ID. Entre com ela ou com a senha.',
            'taken' => 'Esta Apple ID já está ligada a outro usuário. Inicie a sessão com a Apple de novo para entrar nele.',
            'feature_off' => 'Iniciar sessão com a Apple não está liberado para a sua conta. Entre com o e-mail e a senha.',
        };
    }

    public function offered(): bool
    {
        return app(AppleSignIn::class)->offered();
    }
}
