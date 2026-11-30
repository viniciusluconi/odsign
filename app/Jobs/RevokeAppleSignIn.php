<?php

namespace App\Jobs;

use App\Models\UserIdentity;
use App\Services\Auth\AppleSignIn;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Revoga na Apple o Iniciar sessão com a Apple de um usuário excluído (App Store, regra 5.1.1(v); AppleSignIn::revoke).
 * Depois de revogado, o token guardado no vínculo é apagado. Sem credenciais da integração, tenta de novo pela fila.
 */
class RevokeAppleSignIn implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [60, 600, 3600, 21600];

    public int $timeout = 60;

    public function __construct(public int $identityId) {}

    public function handle(AppleSignIn $apple): void
    {
        $identity = UserIdentity::find($this->identityId);
        if (! $identity || $identity->provider !== UserIdentity::APPLE || ! $identity->secret) {
            return;
        }
        $apple->revoke($identity->secret);
        $identity->forceFill(['secret' => null])->save();
    }
}
