<?php

namespace App\Services\Auth;

use App\Jobs\SyncFirebaseUser;
use App\Models\User;
use App\Services\Firebase\FirebaseAuth;
use App\Services\Firebase\FirebaseUnavailable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Quem o e-mail e a senha identificam, no site e nos apps. Com a entrada pelo Firebase ligada para a pessoa
 * (auth.firebase.web no site, auth.firebase.apps nos apps; docs/integracoes/firebase-auth.md), a senha é conferida no
 * Firebase; a do ODSign só vale de reserva, quando o Firebase não responde ou quando a cópia dele ainda não recebeu a
 * senha trocada (a cópia é regravada na hora). Sem a funcionalidade, a conferência de sempre. Só usuários ativos.
 */
class PasswordCheck
{
    public function __construct(protected FirebaseAuth $firebase) {}

    /**
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws RuntimeException muitas tentativas ou usuário desativado no Firebase
     */
    public function user(array $credentials, string $feature): ?User
    {
        $guard = Auth::guard('web');
        $candidate = $guard->getProvider()->retrieveByCredentials(['email' => $credentials['email'], 'status' => 'active']);
        if (! $candidate instanceof User || ! $this->viaFirebase($candidate, $feature)) {
            return $guard->validate($credentials + ['status' => 'active']) ? $guard->getLastAttempted() : null;
        }
        $local = $guard->getProvider()->validateCredentials($candidate, $credentials);
        try {
            $uid = $this->firebase->checkPassword((string) $candidate->email, $credentials['password']);
        } catch (FirebaseUnavailable $e) {
            Log::warning('Firebase: senha conferida só no ODSign', ['user' => $candidate->id, 'error' => $e->getMessage()]);

            return $local ? $candidate : null;
        }
        if ($uid !== null && $uid === $candidate->firebase_uid) {
            return $candidate;
        }
        if ($local) {
            SyncFirebaseUser::dispatchSync($candidate->id);

            return $candidate;
        }

        return null;
    }

    protected function viaFirebase(User $user, string $feature): bool
    {
        return (bool) $user->firebase_uid && feature($feature, $user) && $this->firebase->configured() && $this->firebase->apiKey() !== null;
    }
}
