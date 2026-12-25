<?php

namespace App\Services\Sms;

use App\Models\SmsCode;
use App\Services\Verification\VerificationCodes;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Códigos da conta por SMS gerados, guardados e conferidos aqui (25/12/2026, docs/integracoes/sms.md): entrar, confirmar o
 * celular e nova senha, com PHONE_OTP_PROVIDER=comtele. O provedor só leva o texto (SmsProviders::route: a Comtele na Rota
 * Premium e, se ela recusar ou estiver fora do ar, a SMS Mais, com o mesmo código), e trocá-lo não muda nada daqui. Com
 * PHONE_OTP_PROVIDER=firebase, os códigos voltam ao Firebase; os que já saíram continuam valendo nos dois sentidos
 * (SmsCodes, a porta de entrada dos dois caminhos).
 *
 * 6 dígitos sorteados (random_int), só o HMAC-SHA-256 guardado, 5 tentativas e uso único, como nos outros canais
 * (VerificationCodes). Daqui: valem 5 minutos; cada número recebe um a cada 60 s e no máximo PER_PHONE_HOUR por hora; cada
 * conexão pede no máximo PER_CONNECTION_HOUR por hora; e só o último código do número vale.
 *
 * O código de quem assina um envelope não passa por aqui (SmsCodes, finalidade `signing`).
 */
class PhoneOtpService extends VerificationCodes
{
    /** Finalidade do código => ação do SMS (liga/desliga em Superadmin › SMS › Mensagens). */
    public const PURPOSES = ['phone' => 'phone_verification', 'login' => 'login_code', 'password' => 'password_reset'];

    public const TTL_MINUTES = 5;

    /** Códigos para o mesmo número por hora, somando as finalidades. */
    public const PER_PHONE_HOUR = 5;

    /** Códigos pedidos pela mesma conexão (IP) por hora: um escritório inteiro costuma sair pelo mesmo endereço. */
    public const PER_CONNECTION_HOUR = 20;

    /** Texto do SMS, o mesmo em toda finalidade: com acentos e tudo, cabe num SMS só. */
    public const TEXT = '{{app}}: seu código é {{codigo}}';

    public function __construct(protected SmsService $sms) {}

    /** A rota nova está ligada (PHONE_OTP_PROVIDER=comtele, lido a cada pedido). */
    public static function on(): bool
    {
        return strtolower(trim((string) config('services.phone_otp.provider'))) === SmsProviders::OTP;
    }

    /** O código desta finalidade sai daqui. */
    public static function handles(string $purpose): bool
    {
        return isset(self::PURPOSES[$purpose]) && self::on();
    }

    /** O SMS desta ação leva um código da conta (também na reserva do WhatsApp por QR Code, WhatsAppCodes). */
    public static function sends(string $action): bool
    {
        return in_array($action, self::PURPOSES, true) && self::on();
    }

    /**
     * O texto com a última linha "@dominio #codigo": o iPhone só sugere o código no site do domínio, nos subdomínios e nos
     * aplicativos associados a ele (developer.apple.com, "Enabling AutoFill for domain-bound SMS codes").
     */
    public static function text(): string
    {
        $domain = trim((string) config('services.phone_otp.domain'));

        return self::TEXT.(preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $domain) ? "\n@{$domain} #{{codigo}}" : '');
    }

    protected function purposes(): array
    {
        return self::PURPOSES;
    }

    protected function model(): string
    {
        return SmsCode::class;
    }

    protected function channel(): string
    {
        return 'sms';
    }

    /** O mesmo do SmsCodes, que confere os códigos dos dois. */
    protected function hashPrefix(): string
    {
        return 'sms|';
    }

    protected function deliver(string $action, string $phone, array $values, array $context): void
    {
        $this->sms->sendNow($action, $phone, $values + ['minutos' => (string) self::TTL_MINUTES], $context);
    }

    /**
     * Gera, guarda e envia. O intervalo e os limites do número e da conexão vêm antes dos da pessoa (VerificationCodes::guard)
     * e só contam o que saiu: se nenhum provedor aceitar, dá para pedir de novo na hora.
     */
    public function send(string $purpose, Model $subject, string $phone, array $context = [], array $values = []): Model
    {
        // Celular antigo gravado sem o nono dígito é o mesmo número.
        $number = Phone::fromWaId($phone);
        $wait = 'sms-otp:wait:'.hash('sha256', $number);
        $limits = $this->hourlyLimits($number);
        // O intervalo é contado antes de enviar, para dois pedidos ao mesmo tempo não mandarem dois SMS.
        if (RateLimiter::hit($wait, self::RESEND_SECONDS) > 1) {
            throw new RuntimeException('Aguarde '.max(1, RateLimiter::availableIn($wait)).' s para pedir um novo código.');
        }
        foreach ($limits as $key) {
            RateLimiter::hit($key, 3600);
        }
        try {
            $row = parent::send($purpose, $subject, $phone, $context, $values);
        } catch (RuntimeException $e) {
            RateLimiter::clear($wait);
            foreach ($limits as $key) {
                RateLimiter::decrement($key, 3600);
            }

            throw $e;
        }
        // O texto não diz para que é o código: só o último que chegou ao número vale, seja qual for a finalidade.
        SmsCode::whereIn('phone', array_unique([$phone, $number]))->whereIn('purpose', array_keys(self::PURPOSES))
            ->whereNull('consumed_at')->whereKeyNot($row->getKey())->update(['consumed_at' => now()]);

        return $row;
    }

    /**
     * Confere os limites por hora do número e da conexão; o send() os conta.
     *
     * @return list<string> chaves do RateLimiter a contar
     *
     * @throws RuntimeException mensagem para a pessoa
     */
    protected function hourlyLimits(string $number): array
    {
        $keys = ['sms-otp:phone:'.hash('sha256', $number)];
        if (RateLimiter::tooManyAttempts($keys[0], self::PER_PHONE_HOUR)) {
            throw new RuntimeException('Muitos códigos pedidos para este número. Tente de novo em uma hora.');
        }
        if ($ip = request()->ip()) {
            $keys[] = 'sms-otp:ip:'.$ip;
            if (RateLimiter::tooManyAttempts($keys[1], self::PER_CONNECTION_HOUR)) {
                throw new RuntimeException('Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora.');
            }
        }

        return $keys;
    }
}
