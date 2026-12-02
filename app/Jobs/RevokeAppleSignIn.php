<?php

namespace App\Jobs;

use App\Services\Auth\AppleSignIn;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Revoga na Apple o Iniciar sessão com a Apple de um usuário excluído (App Store, regra 5.1.1(v); AppleSignIn::revoke).
 * A exclusão é definitiva (02/12/2026) e o vínculo sai com o usuário: o job leva o refresh token, cifrado na fila. Sem
 * credenciais da integração, tenta de novo pela fila.
 */
class RevokeAppleSignIn implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 600, 3600, 21600];

    public int $timeout = 60;

    public function __construct(public string $refreshToken) {}

    public function handle(AppleSignIn $apple): void
    {
        $apple->revoke($this->refreshToken);
    }
}
