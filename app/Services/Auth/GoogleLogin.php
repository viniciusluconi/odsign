<?php

namespace App\Services\Auth;

use App\Http\Controllers\Auth\LoginController;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\SignupService;
use Illuminate\Database\UniqueConstraintViolationException;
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

    /** O usuário já tem outro Google vinculado (outro "sub"): o vínculo antigo continua valendo. */
    public const OTHER_GOOGLE = 'Esta conta já está ligada a outra conta do Google. Entre com ela ou com a senha.';

    /** Este Google ("sub") já está ligado a outro usuário. */
    public const TAKEN = 'Esta conta do Google já está ligada a outro usuário. Continue com o Google de novo para entrar nele.';

    /**
     * @param  bool  $retry  dois retornos ao mesmo tempo: quem perde a corrida pelo índice único decide de novo (uma vez)
     * @return array{0: string, 1: User|null, 2: string|null} [resultado, usuário, mensagem da recusa]
     */
    public function resolve(GoogleProfile $profile, bool $retry = true): array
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
            return [self::REFUSE, $user, self::OTHER_GOOGLE];
        }
        if ($user->last_login_at === null) {
            if (! $this->link($user, $profile, fresh: true)) {
                // Outro retorno gravou o vínculo antes (índice único): decide de novo pelo que ficou gravado.
                return $retry ? $this->resolve($profile, false) : [self::REFUSE, $user, self::TAKEN];
            }

            return [self::LOGIN, $user, null];
        }

        return [self::CONFIRM, $user, null];
    }

    /**
     * Depois da confirmação (senha atual ou código por SMS) de uma conta já usada: confere tudo de novo, porque a conta
     * pode ter mudado no meio (bloqueio, outro Google vinculado, este Google ligado a outro usuário), e vincula. Devolve a
     * mensagem da recusa ou null (pode entrar).
     */
    public function confirm(User $user, GoogleProfile $profile): ?string
    {
        if ($refusal = $this->refusal($user)) {
            return $refusal;
        }
        if ($this->linkedSubject($user) === null) {
            $this->link($user, $profile);
        }

        return match ($this->linkedSubject($user)) {
            $profile->subject => null,
            null => self::TAKEN,
            default => self::OTHER_GOOGLE,
        };
    }

    protected function linkedSubject(User $user): ?string
    {
        return $user->identities()->where('provider', UserIdentity::GOOGLE)->value('subject');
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
     *
     * Devolve null, sem mudar nada, quando os índices únicos de user_identities recusam: este Google já ligado a outro
     * usuário ou este usuário já ligado a outro Google (dois retornos ao mesmo tempo). Nunca vira erro 500.
     */
    public function link(User $user, GoogleProfile $profile, bool $fresh = false): ?UserIdentity
    {
        try {
            return $this->createLink($user, $profile, $fresh);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    protected function createLink(User $user, GoogleProfile $profile, bool $fresh): UserIdentity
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
