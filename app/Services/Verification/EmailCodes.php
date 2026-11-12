<?php

namespace App\Services\Verification;

use App\Models\EmailCode;
use App\Services\Notifier;

/**
 * Códigos de 6 dígitos enviados por e-mail: token de assinatura (forma de autenticação "Token por e-mail", pedido na
 * hora de assinar) e confirmação de identidade no atendimento pelo WhatsApp (o usuário digita no chat o código que
 * chegou no e-mail da conta). Mesmas regras dos códigos do SMS e do WhatsApp (VerificationCodes), em tabela própria; o
 * e-mail sai na hora (não pela fila) para a pessoa saber se o código não pôde ser enviado.
 */
class EmailCodes extends VerificationCodes
{
    /** Finalidade do código => modelo do e-mail. */
    public const PURPOSES = ['signing' => 'signing_code', 'support' => 'support_code'];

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
        $action === 'support_code' ? $this->notifier->supportCode($phone, $values) : $this->notifier->signingCode($phone, $values);
    }
}
