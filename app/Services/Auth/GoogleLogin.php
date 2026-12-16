<?php

namespace App\Services\Auth;

use App\Http\Controllers\Auth\LoginController;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\User;
use App\Models\UserIdentity;
use App\Services\FeatureManager;
use App\Services\Firebase\FirebaseMirror;
use App\Services\Firebase\FirebaseSessions;
use App\Services\SignupService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quem entra com o Google (docs/estrategia-login.md, seção 4.3):
 *
 * - "sub" já vinculado: entra no usuário do vínculo (o e-mail trocado no Google não muda o do ODSign);
 * - sem vínculo, com o e-mail de um usuário que nunca entrou e sem celular confirmado (convite de administrador):
 *   vincula e troca a senha por uma aleatória, para só o dono do e-mail ficar com o acesso (invited);
 * - sem vínculo, com o e-mail de um usuário que já entrou ou com celular confirmado: confirma uma vez com a senha atual
 *   ou o código por SMS. Isso barra a conta criada antes com o e-mail de outra pessoa (o cadastro só confirma o e-mail
 *   desde 07/12/2026) e o domínio de empresa que expirou e foi comprado por outra pessoa
 *   (mesmo e-mail, outro "sub");
 * - sem usuário com o e-mail: cadastro com nome e e-mail preenchidos, sem senha e sem código (07/12/2026), só com a
 *   funcionalidade ligada no padrão global;
 * - e-mail não confirmado pelo Google, conta suspensa e Entrar com o Google desligado: recusa. O Superadmin segue as
 *   mesmas regras (desde 01/12/2026; antes só entrava com e-mail e senha).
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

    /** E-mail sem conta com Entrar com o Google desligado no padrão global: não cria conta pelo Google. */
    public const SIGNUP_OFF = 'Criar a conta com o Google não está disponível. Use o cadastro com e-mail e senha.';

    /** Provedor do vínculo (user_identities.provider). Iniciar sessão com a Apple usa as mesmas regras (AppleLogin). */
    protected function provider(): string
    {
        return UserIdentity::GOOGLE;
    }

    /** Funcionalidade que libera a forma de entrar. */
    protected function feature(): string
    {
        return 'login.google';
    }

    /** Textos das recusas, com o nome do provedor. */
    protected function message(string $key): string
    {
        return match ($key) {
            'unverified' => 'O Google não confirmou este e-mail. Entre com o e-mail e a senha.',
            'lost' => 'Não encontramos a conta ligada a este Google. Fale com o suporte.',
            'signup_off' => self::SIGNUP_OFF,
            'other' => self::OTHER_GOOGLE,
            'taken' => self::TAKEN,
            'feature_off' => 'Entrar com o Google não está liberado para a sua conta. Entre com o e-mail e a senha.',
        };
    }

    /**
     * @param  bool  $retry  dois retornos ao mesmo tempo: quem perde a corrida pelo índice único decide de novo (uma vez)
     * @return array{0: string, 1: User|null, 2: string|null} [resultado, usuário, mensagem da recusa]
     */
    public function resolve(GoogleProfile $profile, bool $retry = true): array
    {
        if (! $profile->emailVerified) {
            return [self::REFUSE, null, $this->message('unverified')];
        }
        $identity = UserIdentity::where('provider', $this->provider())->where('subject', $profile->subject)->first();
        if ($identity) {
            $user = User::find($identity->user_id);
            if (! $user) {
                return [self::REFUSE, null, $this->message('lost')];
            }

            return ($refusal = $this->refusal($user)) ? [self::REFUSE, $user, $refusal] : [self::LOGIN, $user, null];
        }
        // O e-mail do Google chega em minúsculas; o do ODSign pode ter maiúsculas (Meu perfil troca só a caixa na hora). Sem
        // a comparação sem caixa, a conta existente passaria por e-mail sem conta e viraria um cadastro duplicado.
        $user = User::query()->where('email', $profile->email)->first()
            ?? User::query()->whereRaw('lower(email) = ?', [$profile->email])->first();
        if (! $user) {
            return match (true) {
                ! app(SignupService::class)->available() => [self::REFUSE, null, 'Não encontramos uma conta com '.$profile->email.'. Fale com o administrador da sua empresa.'],
                // A conta nova nasce sem ajustes: vale o padrão global da funcionalidade.
                ! $this->forNewAccounts() => [self::REFUSE, null, $this->message('signup_off')],
                default => [self::SIGNUP, null, null],
            };
        }
        if ($refusal = $this->refusal($user)) {
            return [self::REFUSE, $user, $refusal];
        }
        if ($user->identities()->where('provider', $this->provider())->exists()) {
            // Já tem outro Google (ou outra Apple) vinculado: o vínculo antigo continua valendo, este não entra.
            return [self::REFUSE, $user, $this->message('other')];
        }
        if (self::invited($user)) {
            if (! $this->link($user, $profile, fresh: true)) {
                // Outro retorno gravou o vínculo antes (índice único): decide de novo pelo que ficou gravado.
                return $retry ? $this->resolve($profile, false) : [self::REFUSE, $user, $this->message('taken')];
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
            null => $this->message('taken'),
            default => $this->message('other'),
        };
    }

    /**
     * Convite de administrador que nunca entrou: liga o Google sem confirmação. Celular confirmado sem nunca ter entrado
     * é um cadastro público de antes de 07/12/2026 (sem o e-mail confirmado) em que a pessoa não chegou a entrar: quem cadastrou conhece a senha e recebe o código por
     * SMS, então o dono do e-mail confirma como numa conta já usada (senão, quem cadastrou com o e-mail de outra pessoa
     * continuaria entrando pelo código no próprio celular).
     */
    public static function invited(User $user): bool
    {
        return $user->last_login_at === null && $user->phone_verified_at === null;
    }

    /** Entrar com o Google no padrão global (Superadmin › Funcionalidades): o que vale para a conta que vai nascer. */
    public function forNewAccounts(): bool
    {
        return app(FeatureManager::class)->enabledForAccount($this->feature(), null);
    }

    /**
     * Botão Continuar com o Google na tela de entrada (ninguém identificado ainda): integração pronta e a funcionalidade
     * ligada no padrão global ou em alguma conta ou usuário (o ajuste de plano não vale para as de base).
     */
    public function offered(): bool
    {
        return app(GoogleOAuth::class)->configured() && ($this->forNewAccounts()
            || FeatureOverride::where('feature_key', 'login.google')->whereIn('scope', ['account', 'user'])->where('enabled', true)->exists());
    }

    protected function linkedSubject(User $user): ?string
    {
        return $user->identities()->where('provider', $this->provider())->value('subject');
    }

    /** Motivo para não entrar (ou null): conta suspensa ou bloqueada, funcionalidade desligada. */
    public function refusal(User $user): ?string
    {
        return match (true) {
            $user->status === 'blocked' => 'Usuário bloqueado.',
            ! $user->canSignIn() => LoginController::NOTICES[$user->signInRefusal() ?? 'suspensa'] ?? LoginController::NOTICES['suspensa'],
            ! feature($this->feature(), $user) => $this->message('feature_off'),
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
                'provider' => $this->provider(),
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
            // Senha trocada sem eventos: a cópia no Firebase é regravada e, no vínculo do convite, as sessões caem.
            app(FirebaseMirror::class)->queue($user);
            if ($fresh) {
                app(FirebaseSessions::class)->revoke($user);
            }
            $label = $user->activityLabel().' ('.$profile->email.')';
            if ($this->provider() === UserIdentity::APPLE) {
                ActivityLog::record('apple_linked', $user, [], $label, system: true);
            } else {
                ActivityLog::record('google_linked', $user, [], $label, system: true);
            }

            return $identity;
        });
    }

    public function touch(User $user): void
    {
        $user->identities()->where('provider', $this->provider())->update(['last_used_at' => now()]);
    }
}
