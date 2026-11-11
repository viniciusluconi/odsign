<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappCode;
use App\Services\Verification\VerificationCodes;

/**
 * Códigos de 6 dígitos enviados pelo WhatsApp (modelo de autenticação da Meta): confirmação do celular,
 * recuperação de senha e autenticação do signatário. Regras (HMAC, 10 min, 5 tentativas, reenvio a cada 60 s,
 * 5 por hora) em VerificationCodes, as mesmas do SMS.
 */
class WhatsAppCodes extends VerificationCodes
{
    /** Finalidade do código => ação do WhatsApp que envia o modelo. */
    public const PURPOSES = ['phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code'];

    public function __construct(protected WhatsAppService $whatsapp) {}

    protected function purposes(): array
    {
        return self::PURPOSES;
    }

    protected function model(): string
    {
        return WhatsappCode::class;
    }

    protected function channel(): string
    {
        return 'whatsapp';
    }

    protected function deliver(string $action, string $phone, array $values, array $context): void
    {
        $this->whatsapp->sendNow($action, $phone, $values, $context);
    }
}
