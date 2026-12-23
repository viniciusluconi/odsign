<?php

namespace App\Services\Auth;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Troca do e-mail de login em Meu perfil (janela Alterar e-mail, 03/12/2026): o e-mail é também o canal da recuperação
 * de senha, então o endereço novo só vale depois que a pessoa digita o código de 6 dígitos enviado a ele (CODE_MINUTES
 * minutos, MAX_ATTEMPTS tentativas, uso único). O código fica no cache, preso à marca do pedido (HMAC do e-mail atual,
 * do pendente e do momento): cancelar ou pedir outra troca invalida o código já enviado. O e-mail atual não recebe aviso
 * (decisão do dono). Os links dos pedidos antigos (rota assinada email.confirm) seguem valendo até vencer.
 * Quem pede já confirmou a senha (App\Support\RecentPassword) e nunca é o "acessar como".
 */
class EmailChanges
{
    public const HOURS = 24;

    /** Intervalo mínimo entre dois pedidos da mesma pessoa, em segundos. */
    public const COOLDOWN = 60;

    /** Validade do código enviado ao endereço novo, em minutos. */
    public const CODE_MINUTES = 30;

    /** Tentativas erradas antes de o código deixar de valer. */
    public const MAX_ATTEMPTS = 5;

    protected static function codeKey(User $user): string
    {
        return 'email-change-code:'.$user->getKey();
    }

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

    /** Guarda o endereço novo e envia o código para ele. Falso quando um pedido acabou de sair (COOLDOWN): nada é enviado. */
    public function request(User $user, string $email): bool
    {
        $key = 'email-change:'.$user->getKey();
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return false;
        }
        RateLimiter::hit($key, self::COOLDOWN);
        $user->forceFill(['pending_email' => $email, 'pending_email_at' => now()])->save();
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put(self::codeKey($user), ['hash' => hash_hmac('sha256', $code, (string) config('app.key')), 'stamp' => self::stamp($user), 'attempts' => 0], now()->addMinutes(self::CODE_MINUTES));
        ActivityLog::record('email_change_requested', $user, [], $user->activityLabel().' ('.$user->email.' → '.$email.')');
        $app = (string) config('app.name');
        $minutes = self::CODE_MINUTES;
        $this->notifier->plainNow(
            $email,
            "{$code} é o código para confirmar o seu novo e-mail — {$app}",
            'Confirme o seu novo e-mail',
            [
                "Olá, {$user->name}.",
                "Você pediu para trocar o e-mail de login do {$app} para {$email}. Digite o código abaixo na janela Alterar e-mail.",
                "Até lá, o login continua no e-mail atual. O código vale por {$minutes} minutos e só pode ser usado uma vez.",
            ],
            null,
            null,
            'Se você não pediu esta troca, ignore este e-mail: nada muda sem o código.',
            ['icon' => 'codigo', 'code' => $code, 'lead' => "Digite o código para usar este endereço no login. Ele vale por {$minutes} minutos.", 'noteTitle' => 'Não foi você?', 'validUntil' => now()->addMinutes($minutes)->getTimestamp()],
        );

        return true;
    }

    /**
     * Confirma pelo código: 'ok' (e-mail trocado), 'wrong' (código errado, ainda com tentativas), 'invalid' (sem pedido,
     * vencido, substituído ou sem tentativas) ou 'taken' (o endereço passou a ser de outra pessoa; a troca é desfeita).
     */
    public function confirmCode(User $user, string $code): string
    {
        $entry = Cache::get(self::codeKey($user));
        if (! $user->pending_email || ! is_array($entry) || ! hash_equals((string) $entry['stamp'], self::stamp($user))) {
            return 'invalid';
        }
        if (! hash_equals((string) $entry['hash'], hash_hmac('sha256', $code, (string) config('app.key')))) {
            $entry['attempts'] = (int) $entry['attempts'] + 1;
            if ($entry['attempts'] >= self::MAX_ATTEMPTS) {
                Cache::forget(self::codeKey($user));

                return 'invalid';
            }
            Cache::put(self::codeKey($user), $entry, $user->pending_email_at?->copy()->addMinutes(self::CODE_MINUTES) ?? now());

            return 'wrong';
        }
        Cache::forget(self::codeKey($user));

        return $this->apply($user);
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

        return $this->apply($user);
    }

    /** Troca o e-mail pelo pendente: 'ok' ou 'taken' (o endereço passou a ser de outra pessoa; a troca é desfeita). */
    protected function apply(User $user): string
    {
        return DB::transaction(function () use ($user) {
            $email = (string) $user->pending_email;
            if (User::query()->where('email', $email)->whereKeyNot($user->getKey())->lockForUpdate()->exists()) {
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
        Cache::forget(self::codeKey($user));
        ActivityLog::record('email_change_canceled', $user, [], $user->activityLabel().' ('.$email.')');
    }

    /** Endereço pendente que ainda vale (some sozinho da tela quando o código vence). */
    public static function pending(User $user): ?string
    {
        return $user->pending_email && ! $user->pending_email_at?->copy()->addMinutes(self::CODE_MINUTES)->isPast() ? $user->pending_email : null;
    }
}
