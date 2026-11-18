<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Troca do e-mail de login em Meu perfil: o e-mail é também o canal da recuperação de senha, então o endereço novo só
 * vale depois que a pessoa abre o link enviado a ele (rota assinada email.confirm, HOURS horas, uso único). A marca do
 * link vem do e-mail atual, do pendente e do momento do pedido (HMAC com a chave do app): confirmar, cancelar ou pedir
 * outra troca invalida os links já enviados. O e-mail atual recebe o aviso do pedido, para quem não pediu poder reagir.
 * Quem pede já confirmou a senha (App\Support\RecentPassword) e nunca é o "acessar como".
 */
class EmailChanges
{
    public const HOURS = 24;

    /** Intervalo mínimo entre dois pedidos da mesma pessoa, em segundos. */
    public const COOLDOWN = 60;

    public function __construct(protected Notifier $notifier) {}

    public static function stamp(User $user): string
    {
        $data = implode('|', ['email-change', $user->getKey(), mb_strtolower((string) $user->email), mb_strtolower((string) $user->pending_email), (string) $user->pending_email_at?->getTimestamp()]);

        return substr(hash_hmac('sha256', $data, (string) config('app.key')), 0, 32);
    }

    public static function url(User $user): string
    {
        return Notifier::signedUrl('email.confirm', now()->addHours(self::HOURS), ['user' => $user->getKey(), 'stamp' => self::stamp($user)]);
    }

    /** Guarda o endereço novo e envia o link para ele. Falso quando um pedido acabou de sair (COOLDOWN): nada é enviado. */
    public function request(User $user, string $email): bool
    {
        $key = 'email-change:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return false;
        }
        RateLimiter::hit($key, self::COOLDOWN);
        $user->forceFill(['pending_email' => $email, 'pending_email_at' => now()])->save();
        ActivityLog::record('email_change_requested', $user, [], $user->activityLabel().' ('.$user->email.' → '.$email.')');
        $app = (string) config('app.name');
        $hours = self::HOURS;
        $this->notifier->plainNow(
            $email,
            "Confirme o seu novo e-mail — {$app}",
            'Confirme o seu novo e-mail',
            [
                "Olá, {$user->name}.",
                "Você pediu para trocar o e-mail de login do {$app} para {$email}.",
                "Para concluir, confirme pelo botão abaixo. Até lá, o login continua no e-mail atual. O link vale por {$hours} horas e só pode ser usado uma vez.",
            ],
            'Confirmar novo e-mail',
            self::url($user),
            'Se você não pediu esta troca, ignore este e-mail: nada muda sem a confirmação.',
            ['icon' => 'codigo', 'lead' => "Confirme o endereço para usá-lo no login. O link vale por {$hours} horas.", 'noteTitle' => 'Não foi você?'],
        );
        $this->notifier->plain(
            $user->email,
            "Pedido de troca do e-mail de login — {$app}",
            'Pedido de troca do e-mail de login',
            [
                "Olá, {$user->name}.",
                "Recebemos um pedido para trocar o e-mail de login da sua conta no {$app} para ".self::mask($email).'.',
                'A troca só acontece depois da confirmação pelo link enviado ao endereço novo. Até lá, o login continua neste e-mail.',
            ],
            null,
            null,
            'Se não foi você, entre no '.$app.', cancele a troca em Meu perfil e troque a sua senha.',
            ['icon' => 'codigo', 'lead' => 'A troca só vale depois da confirmação pelo endereço novo.', 'noteTitle' => 'Não foi você?'],
        );

        return true;
    }

    /**
     * Confirma pelo link: 'ok' (e-mail trocado), 'invalid' (link usado, vencido ou substituído) ou 'taken' (o endereço
     * passou a ser de outra pessoa depois do pedido; a troca é desfeita).
     */
    public function confirm(User $user, string $stamp): string
    {
        if (! $user->pending_email || $user->status !== 'active' || ! hash_equals(self::stamp($user), $stamp)
            || $user->pending_email_at?->copy()->addHours(self::HOURS)->isPast()) {
            return 'invalid';
        }

        return DB::transaction(function () use ($user) {
            $email = (string) $user->pending_email;
            if (User::withTrashed()->where('email', $email)->whereKeyNot($user->getKey())->lockForUpdate()->exists()) {
                $user->forceFill(['pending_email' => null, 'pending_email_at' => null])->save();

                return 'taken';
            }
            $old = $user->email;
            $user->forceFill(['email' => $email, 'pending_email' => null, 'pending_email_at' => null])->save();
            ActivityLog::record('email_changed', $user, [], $user->activityLabel().' ('.$old.' → '.$email.')');

            return 'ok';
        });
    }

    public function cancel(User $user): void
    {
        if (! $user->pending_email) {
            return;
        }
        $email = $user->pending_email;
        $user->forceFill(['pending_email' => null, 'pending_email_at' => null])->save();
        ActivityLog::record('email_change_canceled', $user, [], $user->activityLabel().' ('.$email.')');
    }

    /** Endereço pendente que ainda vale (some sozinho da tela quando o link vence). */
    public static function pending(User $user): ?string
    {
        return $user->pending_email && ! $user->pending_email_at?->copy()->addHours(self::HOURS)->isPast() ? $user->pending_email : null;
    }

    /** j***@empresa.com.br: o aviso ao e-mail atual não entrega o endereço novo inteiro. */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
