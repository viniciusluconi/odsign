<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Link para criar a senha, por e-mail: o convite de quem entra na conta (Configurações › Usuários), o "Enviar link para
 * criar nova senha" do administrador e o "Não sabe a senha atual?" de Meu perfil. É uma rota assinada do endereço do
 * login (password.create), válida por DAYS dias e de uso único: a marca na URL vem do e-mail e da senha atual (HMAC com
 * a chave do app), então criar a senha, ou trocá-la por outro caminho, invalida todos os links já enviados. Ninguém além
 * da própria pessoa vê ou define a senha. Depois de criar, a pessoa entra pelo login, como na recuperação de senha.
 */
class PasswordLinks
{
    public const DAYS = 7;

    /** Intervalo mínimo entre dois e-mails para a mesma pessoa, em segundos (cliques repetidos não enchem a caixa dela). */
    public const COOLDOWN = 60;

    public function __construct(protected Notifier $notifier) {}

    /** Marca do link: muda quando a senha (ou o e-mail) muda. */
    public static function stamp(User $user): string
    {
        $data = implode('|', ['password-link', $user->getKey(), mb_strtolower((string) $user->email), (string) $user->getAuthPassword()]);

        return substr(hash_hmac('sha256', $data, (string) config('app.key')), 0, 32);
    }

    public static function valid(User $user, string $stamp): bool
    {
        return hash_equals(self::stamp($user), $stamp);
    }

    public static function url(User $user): string
    {
        return Notifier::signedUrl('password.create', now()->addDays(self::DAYS), ['user' => $user->getKey(), 'stamp' => self::stamp($user)]);
    }

    /** Quem nunca entrou recebe o convite; quem já entrou, o link para criar nova senha. */
    public static function isInvite(User $user): bool
    {
        return $user->last_login_at === null;
    }

    /** Situação do convite na lista de usuários: enviado, vencido ou nenhum (já entrou ou nunca recebeu). */
    public static function inviteStatus(User $user): ?string
    {
        if (! self::isInvite($user) || ! $user->invited_at) {
            return null;
        }

        return $user->invited_at->copy()->addDays(self::DAYS)->isPast() ? 'expired' : 'sent';
    }

    /**
     * Envia o convite ou o link para criar nova senha e registra no log de atividades. $by: quem pediu (o administrador
     * ou a própria pessoa). Falso quando um link acabou de sair para a mesma pessoa (COOLDOWN): nada é enviado.
     */
    public function send(User $user, ?User $by = null): bool
    {
        $key = 'password-link:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return false;
        }
        RateLimiter::hit($key, self::COOLDOWN);
        $label = $user->activityLabel().' ('.$user->email.')';
        if (self::isInvite($user)) {
            $this->invite($user, $by);
            $user->forceFill(['invited_at' => now()])->saveQuietly();
            ActivityLog::record('user_invited', $user, [], $label);
        } else {
            $this->newPassword($user, $by);
            ActivityLog::record('password_link_sent', $user, [], $label);
        }

        return true;
    }

    /**
     * O endereço de um convite que ninguém aceitou mudou: o link anterior não vale mais, e o convite sai de novo, na hora, para
     * o endereço certo. Devolve o que dizer a quem corrigiu.
     */
    public function reinvite(User $user, User $by): string
    {
        if ($user->status !== 'active') {
            return 'O convite não foi enviado: desbloqueie a pessoa e envie pelo menu de ações.';
        }
        RateLimiter::clear('password-link:'.$user->getKey());
        $this->send($user, $by);

        return "Enviamos o convite para {$user->email}; o link do anterior não vale mais.";
    }

    protected function invite(User $user, ?User $by): void
    {
        $app = (string) config('app.name');
        $days = self::DAYS;
        $where = ($user->account?->name ? " na conta {$user->account->name}" : '').(isset(User::ROLES[$user->role]) ? ', com o papel '.User::ROLES[$user->role] : '');
        $who = $by && ! $by->is($user) ? $by->name : null;
        $this->notifier->plainNow(
            $user->email,
            $who ? "{$who} convidou você para o {$app}" : "Convite para o {$app}",
            "Convite para o {$app}",
            [
                "Olá, {$user->name}.",
                ($who ? "{$who} convidou você" : 'Você recebeu um convite')." para usar o {$app}{$where}.",
                "Para entrar, crie a sua senha pelo botão abaixo. Depois, entre com este e-mail ({$user->email}) e a senha que você criou.",
                "O link vale por {$days} dias e só pode ser usado uma vez. Se ele vencer, peça um novo convite ao administrador da conta.",
            ],
            'Criar minha senha',
            self::url($user),
            'Se você não esperava este convite, ignore este e-mail. Não encaminhe este e-mail nem o link para outras pessoas.',
            ['icon' => 'codigo', 'lead' => "Crie a sua senha para entrar. O link vale por {$days} dias.", 'noteTitle' => 'Não esperava este convite?'],
        );
    }

    protected function newPassword(User $user, ?User $by): void
    {
        $app = (string) config('app.name');
        $days = self::DAYS;
        $asked = $by && ! $by->is($user)
            ? "{$by->name}, administrador da conta".($user->account?->name ? " {$user->account->name}" : '').", enviou um link para você criar uma nova senha no {$app}."
            : "Você pediu um link para criar uma nova senha no {$app}.";
        $this->notifier->plainNow(
            $user->email,
            "Criar uma nova senha — {$app}",
            'Criar uma nova senha',
            [
                "Olá, {$user->name}.",
                $asked,
                "O link vale por {$days} dias e só pode ser usado uma vez. A senha atual continua valendo até você criar a nova.",
            ],
            'Criar nova senha',
            self::url($user),
            'Se você não pediu uma nova senha, ignore este e-mail: a senha atual continua valendo. Não encaminhe este e-mail nem o link para outras pessoas.',
            ['icon' => 'codigo', 'lead' => "Use o botão abaixo para escolher uma nova senha. O link vale por {$days} dias.", 'noteTitle' => 'Não foi você?'],
        );
    }
}
