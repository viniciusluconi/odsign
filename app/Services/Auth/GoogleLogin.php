<?php

namespace App\Services\Auth;

use App\Http\Controllers\Auth\LoginController;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\SignupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quem entra com o Google (docs/estrategia-login.md, seção 4.3):
 *
 * - "sub" já vinculado: entra no usuário do vínculo (o e-mail trocado no Google não muda o do ODSign);
 * - sem vínculo, com o e-mail de um usuário que nunca entrou (convite de administrador): vincula e troca a senha por uma
 *   aleatória, para só o dono do e-mail ficar com o acesso;
 * - sem vínculo, com o e-mail de um usuário que já entrou: confirma uma vez com a senha atual ou o código por SMS. Isso
 *   barra a conta criada antes com o e-mail de outra pessoa (o cadastro não confirma o e-mail) e o domínio de empresa
 *   que expirou e foi comprado por outra pessoa (mesmo e-mail, outro "sub");
 * - sem usuário com o e-mail: cadastro com nome e e-mail preenchidos (celular e código por SMS continuam);
 * - e-mail não confirmado pelo Google, Superadmin, conta suspensa e Entrar com o Google desligado: recusa.
 */
class GoogleLogin
{
    public const LOGIN = 'login';

    public const CONFIRM = 'confirm';

    public const SIGNUP = 'signup';

    public const REFUSE = 'refuse';

    /** @return array{0: string, 1: User|null, 2: string|null} [resultado, usuário, mensagem da recusa] */
    public function resolve(GoogleProfile $profile): array
    {
        if (! $profile->emailVerified) {
            return [self::REFUSE, null, 'O Google não confirmou este e-mail. Entre com o e-mail e a senha.'];
        }
        $identity = UserIdentity::where('provider', UserIdentity::GOOGLE)->where('subject', $profile->subject)->first();
        if ($identity) {
            $user = User::find($identity->user_id);
            if (! $user) {
                return [self::REFUSE, null, 'Não encontramos a conta ligada a este Google. Fale com o suporte.'];
            }

            return ($refusal = $this->refusal($user)) ? [self::REFUSE, $user, $refusal] : [self::LOGIN, $user, null];
        }
        $user = User::withTrashed()->where('email', $profile->email)->first();
        if (! $user) {
            return app(SignupService::class)->available()
                ? [self::SIGNUP, null, null]
                : [self::REFUSE, null, 'Não encontramos uma conta com '.$profile->email.'. Fale com o administrador da sua empresa.'];
        }
        if ($user->trashed()) {
            return [self::REFUSE, null, 'Este e-mail pertence a uma conta excluída. Fale com o suporte.'];
        }
        if ($refusal = $this->refusal($user)) {
            return [self::REFUSE, $user, $refusal];
        }
        if ($user->identities()->where('provider', UserIdentity::GOOGLE)->exists()) {
            // Já tem outro Google vinculado: o vínculo antigo continua valendo, este não entra.
            return [self::REFUSE, $user, 'Esta conta já está ligada a outra conta do Google. Entre com ela ou com a senha.'];
        }
        if ($user->last_login_at === null) {
            $this->link($user, $profile, fresh: true);

            return [self::LOGIN, $user, null];
        }

        return [self::CONFIRM, $user, null];
    }

    /** Motivo para não entrar (ou null): Superadmin, conta suspensa ou bloqueada, funcionalidade desligada. */
    public function refusal(User $user): ?string
    {
        return match (true) {
            (bool) $user->is_superadmin => 'O Superadmin entra só com e-mail e senha.',
            $user->status === 'blocked' => 'Usuário bloqueado.',
            ! $user->canSignIn() => LoginController::NOTICES[$user->signInRefusal() ?? 'suspensa'] ?? LoginController::NOTICES['suspensa'],
            ! feature('login.google', $user) => 'Entrar com o Google não está liberado para a sua conta. Entre com o e-mail e a senha.',
            default => null,
        };
    }

    /**
     * Vincula o Google ao usuário. $fresh (convite que nunca entrou): a senha vira aleatória e as sessões caem, para só o
     * dono do e-mail ficar com o acesso (dá para criar uma senha em Esqueci minha senha).
     */
    public function link(User $user, GoogleProfile $profile, bool $fresh = false): UserIdentity
    {
        return DB::transaction(function () use ($user, $profile, $fresh) {
            $identity = UserIdentity::create([
                'user_id' => $user->id,
                'provider' => UserIdentity::GOOGLE,
                'subject' => $profile->subject,
                'email' => $profile->email,
                'hosted_domain' => $profile->hostedDomain,
                'linked_at' => now(),
                'last_used_at' => now(),
            ]);
            $changes = ['email_verified_at' => $user->email_verified_at ?? now()];
            if ($fresh) {
                $changes += ['password' => Str::random(40), 'remember_token' => Str::random(60)];
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $user->forceFill($changes)->saveQuietly();
            ActivityLog::record('google_linked', $user, [], $user->activityLabel().' ('.$profile->email.')', system: true);

            return $identity;
        });
    }

    public function touch(User $user): void
    {
        $user->identities()->where('provider', UserIdentity::GOOGLE)->update(['last_used_at' => now()]);
    }
}
