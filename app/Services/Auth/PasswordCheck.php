<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/** Quem o e-mail e a senha identificam, no site e nos apps, com o limite de tentativas (LoginAttempts). Só usuários ativos. */
class PasswordCheck
{
    public function __construct(protected LoginAttempts $attempts) {}

    /**
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws RuntimeException muitas tentativas
     */
    public function user(array $credentials): ?User
    {
        [$email, $ip] = [$credentials['email'], request()->ip()];
        if ($wait = $this->attempts->blocked($email, $ip)) {
            throw new RuntimeException($wait);
        }
        $guard = Auth::guard('web');
        $user = $guard->validate($credentials + ['status' => 'active']) ? $guard->getLastAttempted() : null;
        $user ? $this->attempts->succeeded($email, $ip) : $this->attempts->failed($email, $ip);

        return $user;
    }
}
