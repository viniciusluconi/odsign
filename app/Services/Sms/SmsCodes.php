<?php

namespace App\Services\Sms;

use App\Models\SmsCode;
use App\Services\Verification\VerificationCodes;
use Illuminate\Database\Eloquent\Model;

/**
 * Códigos de 6 dígitos enviados por SMS: a porta de entrada das duas famílias. Os da conta (entrar, confirmar o celular e
 * nova senha) saem do PhoneOtpService; o de quem assina (`signing`), daqui, só pela SMS Mais. Todos são gerados e conferidos
 * no ODSign, com as regras dos códigos do WhatsApp (VerificationCodes), em tabela própria. Até 25/12/2026, o Firebase
 * também os enviava (docs/integracoes/firebase-auth.md).
 */
class SmsCodes extends VerificationCodes
{
    /** Finalidade do código => ação do SMS que envia o texto. */
    public const PURPOSES = PhoneOtpService::PURPOSES + ['signing' => 'signing_code'];

    public function __construct(protected SmsService $sms, protected PhoneOtpService $otp) {}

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

    public function ttl(string $purpose): int
    {
        return PhoneOtpService::handles($purpose) ? $this->otp->ttl($purpose) : parent::ttl($purpose);
    }

    public function send(string $purpose, Model $subject, string $phone, array $context = [], array $values = []): Model
    {
        return PhoneOtpService::handles($purpose)
            ? $this->otp->send($purpose, $subject, $phone, $context, $values)
            : parent::send($purpose, $subject, $phone, $context, $values);
    }
}
