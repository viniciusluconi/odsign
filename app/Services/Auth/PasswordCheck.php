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
 * Firebase e no ODSign, de onde ela sai: a do ODSign vale sozinha quando o Firebase não responde ou quando a cópia dele
 * ainda não recebeu a senha trocada (a cópia é regravada na hora). Sem a funcionalidade, a conferência de sempre. Só
 * usuários ativos.
 */
class PasswordCheck
{
    public function __construct(protected FirebaseAuth $firebase, protected LoginAttempts $attempts) {}

    /**
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws RuntimeException muitas tentativas (LoginAttempts ou o Firebase) ou usuário desativado no Firebase
     */
    public function user(array $credentials, string $feature): ?User
    {
        [$email, $ip] = [$credentials['email'], request()->ip()];
        if ($wait = $this->attempts->blocked($email, $ip)) {
            throw new RuntimeException($wait);
        }
        $user = $this->check($credentials, $feature);
        $user ? $this->attempts->succeeded($email, $ip) : $this->attempts->failed($email, $ip);

        return $user;
    }

    /** @param  array{email: string, password: string}  $credentials */
    protected function check(array $credentials, string $feature): ?User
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
        // Trocada a senha, só a nova entra, mesmo que a cópia do Firebase ainda não a tenha recebido.
        if ($local && $uid !== null && $uid === $candidate->firebase_uid) {
            // Quem tem o app autenticador no Firebase: a segunda etapa que ele pediu segue para o TwoFactor.
            if ($this->firebase->pending) {
                request()->attributes->set(TwoFactor::PENDING_ATTRIBUTE, $this->firebase->pending);
            }

            return $candidate;
        }
        if ($local) {
            $this->resync($candidate, $credentials['password']);

            return $candidate;
        }

        return null;
    }

    /**
     * A cópia do Firebase ainda não tem a senha certa: regrava agora. Quem tem o app autenticador no Firebase não pode ser
     * reimportado (o Firebase recusa a importação de TOTP), então a senha vai pelo accounts:update.
     */
    protected function resync(User $user, #[\SensitiveParameter] string $password): void
    {
        if ((string) $user->two_factor_firebase_id === '') {
            SyncFirebaseUser::dispatchSync($user->id);

            return;
        }
        try {
            $this->firebase->update((string) $user->firebase_uid, ['password' => $password]);
        } catch (RuntimeException $e) {
            Log::warning('Firebase: senha da cópia não foi regravada', ['user' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    protected function viaFirebase(User $user, string $feature): bool
    {
        return (bool) $user->firebase_uid && feature($feature, $user) && $this->firebase->configured() && $this->firebase->apiKey() !== null;
    }
}
