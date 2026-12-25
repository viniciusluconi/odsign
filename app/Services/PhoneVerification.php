<?php

namespace App\Services;

use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;

/**
 * Confirmação do celular e códigos da conta (recuperação de senha) pelos canais da plataforma: WhatsApp e SMS.
 * A pessoa escolhe o canal quando os dois estão prontos; sem nenhum, ninguém fica preso na confirmação, que desde
 * 25/12/2026 é opcional: um convite no Início (docs/modulos/cadastro-publico.md).
 */
class PhoneVerification
{
    public const LABELS = ['whatsapp' => 'WhatsApp', 'sms' => 'SMS'];

    public function __construct(protected WhatsAppService $whatsapp, protected SmsService $sms) {}

    /** Canais prontos para a ação ("phone_verification" ou "password_reset"). @return list<string> */
    public function channels(string $action = 'phone_verification'): array
    {
        return array_values(array_filter([
            $this->whatsapp->ready($action) ? 'whatsapp' : null,
            $this->sms->ready($action) ? 'sms' : null,
        ]));
    }

    /** Os que chegam ao número (com o DDI): por SMS, só celular do Brasil. @return list<string> */
    public function channelsTo(string $phone, string $action = 'phone_verification'): array
    {
        return array_values(array_filter($this->channels($action), fn (string $c) => $c !== 'sms' || SmsService::reaches($phone)));
    }

    public function available(string $action = 'phone_verification'): bool
    {
        return $this->channels($action) !== [];
    }

    /**
     * Obrigatória antes de liberar o app: WhatsApp com a ação pronta e marcada como obrigatória, ou SMS com a ação
     * pronta e a opção "Exigir antes de liberar o app" ligada.
     */
    public function required(): bool
    {
        return $this->whatsapp->phoneVerificationRequired()
            || ($this->sms->ready('phone_verification') && (bool) $this->sms->action('phone_verification')?->option('required', false));
    }

    /** Códigos do canal (WhatsApp ou SMS). */
    public function codes(string $channel): VerificationCodes
    {
        return $channel === 'sms' ? app(SmsCodes::class) : app(WhatsAppCodes::class);
    }

    /** O código pedido pelo WhatsApp pode sair por SMS: a última reserva do número conectado por QR Code (WhatsAppCodes). */
    public function smsReserve(string $action, ?string $phone = null): bool
    {
        return $this->whatsapp->qrMode() && $this->sms->ready($action) && ($phone === null || SmsService::reaches($phone));
    }

    /** Canal válido entre os prontos (o pedido ou, sem ele, o primeiro disponível) e, dito o número, entre os que chegam a ele. */
    public function pick(?string $wanted, string $action = 'phone_verification', ?string $phone = null): ?string
    {
        $channels = $phone === null ? $this->channels($action) : $this->channelsTo($phone, $action);

        return in_array($wanted, $channels, true) ? $wanted : ($channels[0] ?? null);
    }
}
