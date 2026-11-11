<?php

namespace App\Services\Sms;

use App\Models\SmsCode;
use App\Services\Verification\VerificationCodes;

/**
 * Códigos de 6 dígitos enviados por SMS (Comtele): cadastro público, confirmação do celular, recuperação de senha
 * e autenticação do signatário. Mesmas regras dos códigos do WhatsApp (VerificationCodes), em tabela própria.
 */
class SmsCodes extends VerificationCodes
{
    /** Finalidade do código => ação do SMS que envia o texto. */
    public const PURPOSES = ['signup' => 'signup_verification', 'phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code'];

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
        $this->sms->sendNow($action, $phone, $values + ['minutos' => (string) self::TTL_MINUTES], $context);
    }
}
