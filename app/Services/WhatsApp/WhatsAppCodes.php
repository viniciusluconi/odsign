<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappCode;
use App\Services\Verification\VerificationCodes;
use Illuminate\Database\Eloquent\Model;

/**
 * Códigos de 6 dígitos enviados pelo WhatsApp (modelo de autenticação da Meta): confirmação do celular,
 * recuperação de senha, autenticação do signatário e verificação em duas etapas (11/12/2026, App\Services\Auth\TwoFactor). Regras (HMAC, 10 min, 5 tentativas, reenvio a cada 60 s,
 * 5 por hora) em VerificationCodes, as mesmas do SMS.
 */
class WhatsAppCodes extends VerificationCodes
{
    /** Finalidade do código => ação do WhatsApp que envia o modelo. */
    public const PURPOSES = ['phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code', 'two_factor' => 'two_factor_code'];

    public function __construct(protected WhatsAppService $whatsapp) {}

    /**
     * Envia sem o intervalo de reenvio, mantendo o limite por hora: só para quem não tem código valendo (o anterior já
     * foi usado, como no login logo depois de ativar a verificação em duas etapas, TwoFactor::sendWhatsAppIfNone).
     *
     * @param  array<string, mixed>  $context
     */
    public function sendFirst(string $purpose, Model $subject, string $phone, array $context = []): Model
    {
        return $this->pending($purpose, $subject) ?? $this->issue($purpose, $subject, $phone, $context, [], false);
    }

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
