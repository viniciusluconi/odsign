<?php

namespace App\Services\Auth;

use App\Models\FeatureOverride;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\PhoneVerification;
use App\Services\Verification\VerificationCodes;
use App\Support\Phone;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Timebox;
use RuntimeException;

/**
 * Entrar com o celular (24/12/2026, docs/modulos/login-telefone.md): o número confirmado da conta no lugar do e-mail, sem
 * senha, com o código pelo WhatsApp ou por SMS (ação login_code dos dois canais). Funcionalidade `login.phone`, que nasce
 * desligada.
 *
 * Vale no site (LoginController) e nas telas dos apps (Mobile\AuthController).
 *
 * Quem pede vê sempre a mesma resposta: número sem conta, não confirmado, confirmado em mais de uma conta ou de quem não
 * pode entrar assim não recebe nada, e a tela não diz.
 *
 * Quem usa o código pelo WhatsApp nas duas etapas entra só com este código, sem o segundo no mesmo celular (coversSecondStep),
 * o Superadmin inclusive. Com o app autenticador, o Superadmin o digita depois do código, e as demais pessoas não entram por
 * aqui.
 */
class PhoneLogin
{
    public const FEATURE = 'login.phone';

    /** Ação dos dois canais e finalidade do código. */
    public const ACTION = 'login_code';

    public const PURPOSE = 'login';

    /** Códigos para o mesmo número por hora, somando os canais, exista ou não a conta. */
    public const PER_PHONE_HOUR = 8;

    /** Pedidos de código para entrar por conexão (IP) e hora, no site e nos apps, existindo ou não a conta. */
    public const PER_CONNECTION_HOUR = 10;

    /** Tempo mínimo de um código recusado: a conferência, só feita quando há conta, não aparece na espera. */
    protected const REFUSAL_MICROSECONDS = 700_000;

    public function __construct(protected PhoneVerification $verification, protected FeatureManager $features) {}

    /** Canais prontos, com o WhatsApp primeiro (o padrão); dito o número, só os que chegam a ele. @return list<string> */
    public function channels(?string $phone = null): array
    {
        return $phone === null ? $this->verification->channels(self::ACTION) : $this->verification->channelsTo($phone, self::ACTION);
    }

    /** A tela de entrada aceita o celular (ninguém identificado ainda), como LoginController::smsOffered. */
    public function offered(): bool
    {
        return ($this->features->enabledForAccount(self::FEATURE, null)
            || FeatureOverride::where('feature_key', self::FEATURE)->whereIn('scope', ['account', 'user'])->where('enabled', true)->exists())
            && $this->channels() !== [];
    }

    public function allowed(User $user): bool
    {
        if (! $user->isActive() || ! $user->phone || ! $user->phone_verified_at || ! feature(self::FEATURE, $user)) {
            return false;
        }

        return $this->fitsSecondStep($user);
    }

    /** Falta só confirmar o celular para a pessoa entrar com ele: é o que o convite do Início e a tela de confirmar prometem. */
    public function promises(User $user): bool
    {
        return ! $user->phone_verified_at && feature(self::FEATURE, $user) && $this->channels() !== [] && $this->fitsSecondStep($user);
    }

    /** O Superadmin sem as duas etapas ativas entra antes com a senha, para ativar. */
    protected function fitsSecondStep(User $user): bool
    {
        return $user->is_superadmin ? ! TwoFactor::missing($user) : (! TwoFactor::enabled($user) || self::coversSecondStep($user));
    }

    /**
     * O código recebido aqui já vale pelas duas etapas: a segunda seria outro código no mesmo celular (24/12/2026). Só para
     * quem usa o WhatsApp nelas; o app autenticador continua sendo pedido.
     */
    public static function coversSecondStep(User $user): bool
    {
        return TwoFactor::method($user) === TwoFactor::WHATSAPP;
    }

    /** O dono do número confirmado; null também quando mais de uma conta o confirmou (entra pelo e-mail). */
    public function user(string $phone): ?User
    {
        $users = User::whereIn('phone', self::variants($phone))->whereNotNull('phone_verified_at')->limit(2)->get();
        $user = $users->count() === 1 ? $users->first() : null;

        return $user && $this->allowed($user) ? $user : null;
    }

    /**
     * Conta o pedido no limite do número, igual para o que existe e o que não existe.
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    public function hit(string $phone): void
    {
        $key = 'login-phone:'.hash('sha256', $phone);
        if (RateLimiter::tooManyAttempts($key, self::PER_PHONE_HOUR)) {
            throw new RuntimeException('Muitos códigos pedidos para este número. Tente de novo em uma hora ou entre com o e-mail.');
        }
        RateLimiter::hit($key, 3600);
    }

    /**
     * Conta o pedido no limite da conexão, igual para o que existe e o que não existe.
     *
     * @param  string  $instead  a outra forma de entrar que a mensagem oferece
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    public function hitConnection(?string $ip, string $instead = 'o e-mail e a senha'): void
    {
        $key = 'login-sms:'.($ip ?: 'sem-ip');
        if (RateLimiter::tooManyAttempts($key, self::PER_CONNECTION_HOUR)) {
            throw new RuntimeException("Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora ou entre com {$instead}.");
        }
        RateLimiter::hit($key, 3600);
    }

    /** O canal pedido, se estiver pronto e chegar ao número (para fora do Brasil, só o WhatsApp); senão, o padrão. */
    public function channel(?string $wanted, string $phone): string
    {
        return (string) ($this->verification->pick($wanted, self::ACTION, $phone) ?? $this->verification->pick($wanted, self::ACTION));
    }

    /** Envia o código a quem pode entrar com o número. Nada diz se saiu: a falha fica no histórico do Superadmin. */
    public function send(string $phone, string $channel): void
    {
        $user = $this->user($phone);
        if (! $user || ! in_array($channel, $this->channels(), true)) {
            return;
        }
        try {
            $this->codes($channel)->send(self::PURPOSE, $user, (string) $user->phone, ['account_id' => $user->account_id, 'user_id' => $user->id], ['nome' => $user->name]);
        } catch (RuntimeException) {
            // Intervalo de reenvio, limite ou envio: o código anterior, se houver, continua valendo.
            return;
        }
        // Só o último código vale: o do outro canal deixa de valer quando este sai.
        $this->codes($channel === 'sms' ? 'whatsapp' : 'sms')->cancel(self::PURPOSE, $user);
    }

    /**
     * Confere o código e devolve a pessoa e a forma de entrar (LoginHandoffs::METHODS); null quando não vale, seja qual for
     * o motivo.
     *
     * @return array{0: User, 1: string}|null
     */
    public function verify(string $phone, string $code): ?array
    {
        return app(Timebox::class)->call(function (Timebox $box) use ($phone, $code) {
            $user = $this->user($phone);
            $channel = $user ? collect(['whatsapp', 'sms'])->first(fn (string $c) => $this->codes($c)->pending(self::PURPOSE, $user) !== null) : null;
            if (! $user || ! $channel) {
                return null;
            }
            try {
                $row = $this->codes($channel)->verify(self::PURPOSE, $user, $code);
            } catch (RuntimeException) {
                return null;
            }
            // O código vale só no celular que o recebeu (número trocado depois do envio).
            if ((string) $row->getAttribute('phone') !== (string) $user->phone) {
                return null;
            }
            $box->returnEarly();

            // Pelo WhatsApp, o código pode ter saído por SMS (reserva do QR Code, WhatsAppCodes).
            $method = $channel === 'whatsapp' && $row->getAttribute('via') !== 'sms' ? 'whatsapp' : 'sms';

            return [$user, $method];
        }, self::REFUSAL_MICROSECONDS);
    }

    protected function codes(string $channel): VerificationCodes
    {
        return $this->verification->codes($channel);
    }

    /** O número e, no celular brasileiro, a forma com ou sem o nono dígito (contas antigas). @return list<string> */
    protected static function variants(string $phone): array
    {
        $without = preg_match('/^55([1-9][1-9])9([6-9]\d{7})$/', $phone, $m) ? '55'.$m[1].$m[2] : $phone;

        return array_values(array_unique([$phone, Phone::fromWaId($phone), $without]));
    }
}
