<?php

namespace App\Services\Sms;

use App\Models\SmsCode;
use App\Services\Verification\VerificationCodes;
use App\Support\AuthDomain;

/**
 * Códigos de 6 dígitos enviados por SMS: cadastro público, confirmação do celular, recuperação de senha, entrar sem a
 * senha e autenticação do signatário. Mesmas regras dos códigos do WhatsApp (VerificationCodes), em tabela própria.
 */
class SmsCodes extends VerificationCodes
{
    /** Finalidade do código => ação do SMS que envia o texto. */
    public const PURPOSES = ['signup' => 'signup_verification', 'phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code', 'login' => 'login_code'];

    /** Ações cujo código é digitado no endereço do login (as outras, no app: celular e assinatura). */
    public const LOGIN_ACTIONS = ['signup_verification', 'password_reset', 'login_code'];

    public function __construct(protected SmsService $sms) {}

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

    protected function hashPrefix(): string
    {
        return 'sms|';
    }

    protected function deliver(string $action, string $phone, array $values, array $context): void
    {
        // SMS é curto: a pessoa é chamada pelo primeiro nome.
        $values['nome'] = SmsService::firstName($values['nome'] ?? '');
        $this->sms->sendNow($action, $phone, $values + ['minutos' => (string) self::TTL_MINUTES], $context + ['origin' => self::origin($action)]);
    }

    /** Endereço onde o código é digitado, para a linha "@host #código" do SMS (SmsService::compose). */
    public static function origin(string $action): ?string
    {
        $host = in_array($action, self::LOGIN_ACTIONS, true) ? AuthDomain::host() : null;

        return $host ?? (parse_url((string) config('app.url'), PHP_URL_HOST) ?: null);
    }
}
