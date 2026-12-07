<?php

namespace App\Services\Verification;

use App\Models\EmailCode;
use App\Services\Notifier;

/**
 * Códigos de 6 dígitos enviados por e-mail: confirmação do e-mail no cadastro público (SignupService::sendCode), token de assinatura (forma de autenticação "Token por e-mail", pedido na
 * hora de assinar), confirmação de identidade no atendimento pelo WhatsApp (o usuário digita no chat o código que
 * chegou no e-mail da conta) e nova senha pelas telas do app do celular (docs/modulos/app-login.md). Mesmas regras dos códigos do SMS e do WhatsApp (VerificationCodes), em tabela própria; o
 * e-mail sai na hora (não pela fila) para a pessoa saber se o código não pôde ser enviado.
 */
class EmailCodes extends VerificationCodes
{
    /** Finalidade do código => modelo do e-mail. */
    public const PURPOSES = ['signing' => 'signing_code', 'support' => 'support_code', 'password' => 'password_code', 'signup' => 'signup_code'];

    public function __construct(protected Notifier $notifier) {}

    protected function purposes(): array
    {
        return self::PURPOSES;
    }

    protected function model(): string
    {
        return EmailCode::class;
    }

    protected function channel(): string
    {
        return 'email';
    }

    protected function destinationColumn(): string
    {
        return 'email';
    }

    protected function hashPrefix(): string
    {
        return 'email|';
    }

    protected function deliver(string $action, string $phone, array $values, array $context): void
    {
        $values += ['minutos' => (string) self::TTL_MINUTES];
        match ($action) {
            'support_code' => $this->notifier->supportCode($phone, $values),
            'password_code' => $this->notifier->passwordCode($phone, $values),
            'signup_code' => $this->notifier->signupCode($phone, $values),
            default => $this->notifier->signingCode($phone, $values),
        };
    }
}
