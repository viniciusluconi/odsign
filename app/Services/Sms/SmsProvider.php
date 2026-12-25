<?php

namespace App\Services\Sms;

/**
 * Provedor de SMS da plataforma (SmsMaisClient, ComteleClient). O SmsService escolhe o provedor de cada envio
 * (SmsProviders) e trata os desfechos; o provedor só fala com a própria API. Toda falha vira SmsException.
 */
interface SmsProvider
{
    /** Pronto para enviar (credencial e o que mais o provedor exigir). */
    public function configured(): bool;

    /** Tem a credencial principal (token ou API key), mesmo que falte outra configuração. */
    public function hasKey(): bool;

    /** Maior texto aceito, em caracteres (null: sem limite, o SMS longo sai em partes). */
    public function maxChars(): ?int;

    /** Dá para consultar a situação de um envio pelo identificador (resolve a dúvida sem reenviar). */
    public function supportsLookup(): bool;

    /**
     * Envia um SMS. $reference é o identificador único da mensagem no ODSign: volta no webhook e, na SMS Mais,
     * impede envio em dobro quando repetido. $tag aparece nos relatórios do provedor.
     *
     * @return array{request_id: string|null, note?: string|null}
     *
     * @throws SmsException
     */
    public function send(string $to, string $text, string $tag, string $reference): array;

    /**
     * Saldo e dados da conta para o painel (balance sempre presente; o resto depende do provedor).
     *
     * @return array<string, mixed>
     *
     * @throws SmsException
     */
    public function account(): array;

    /**
     * Situação de um envio pelo identificador: null quando o provedor não conhece a mensagem. `sent_at` é quando o SMS saiu do
     * provedor para a operadora; a hora da entrega só vem no webhook.
     *
     * @return array{status: string, sent_at: string|null}|null
     *
     * @throws SmsException
     */
    public function lookup(string $reference): ?array;
}
