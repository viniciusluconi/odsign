<?php

namespace App\Services\WhatsApp;

use App\Models\WhatsappCode;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\Qr\QrUnavailable;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Códigos de 6 dígitos enviados pelo WhatsApp (modelo de autenticação da Meta): confirmação do celular,
 * recuperação de senha, autenticação do signatário, verificação em duas etapas (11/12/2026, App\Services\Auth\TwoFactor)
 * e entrar com o celular (24/12/2026, App\Services\Auth\PhoneLogin). Regras (HMAC, 10 min, 5 tentativas, reenvio a cada 60 s,
 * 5 por hora) em VerificationCodes, as mesmas do SMS.
 *
 * Com o WhatsApp por QR Code (15/12/2026), o código que não sai pelo número nem pela Cloud API (QrUnavailable) vai, o
 * mesmo código, por SMS quando a finalidade tem SMS (celular, senha, signatário e entrar) e o celular é do Brasil; na verificação em duas etapas, que não
 * tem SMS, a pessoa tenta de novo ou usa um código de recuperação. O código continua conferido aqui, e o registro guarda por
 * onde ele saiu: a tela, a trilha e a evidência da assinatura dizem esse canal (sentVia).
 */
class WhatsAppCodes extends VerificationCodes
{
    /** Finalidade do código => ação do WhatsApp que envia o modelo. */
    public const PURPOSES = ['phone' => 'phone_verification', 'password' => 'password_reset', 'signing' => 'signing_code', 'two_factor' => 'two_factor_code', 'login' => 'login_code'];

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

    public function sentVia(string $purpose, Model $subject): string
    {
        return $this->query($purpose, $subject)->latest('id')->first()?->via ?: 'whatsapp';
    }

    protected function issue(string $purpose, Model $subject, string $phone, array $context, array $values, bool $cooldown = true): Model
    {
        $row = parent::issue($purpose, $subject, $phone, $context, $values, $cooldown);
        if ($this->via !== 'whatsapp') {
            $row->update(['via' => $this->via]);
        }

        return $row;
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

    /** Canal por onde saiu o último código desta instância: whatsapp ou sms (reserva do QR Code). */
    public string $via = 'whatsapp';

    protected function deliver(string $action, string $phone, array $values, array $context): void
    {
        $this->via = 'whatsapp';
        try {
            $this->whatsapp->sendNow($action, $phone, $values, $context);
        } catch (QrUnavailable $e) {
            $sms = app(SmsService::class);
            if (! in_array($action, SmsCodes::PURPOSES, true) || ! $sms->ready($action) || ! SmsService::reaches($phone)) {
                throw $action === 'two_factor_code'
                    ? new RuntimeException('Não foi possível enviar o código pelo WhatsApp agora. Tente de novo em instantes ou use um código de recuperação.')
                    : $e;
            }
            $values['nome'] = SmsService::firstName($values['nome'] ?? '');
            $sms->sendNow($action, $phone, $values + ['minutos' => (string) self::TTL_MINUTES], $context);
            $this->via = 'sms';
        }
    }
}
