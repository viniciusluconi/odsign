<?php

namespace App\Services;

use App\Models\User;
use App\Services\WhatsApp\WhatsAppSigning;

/**
 * Modos de envio (12/12/2026): o envio padrão (link pessoal), dos botões Enviar documento, e o Aceite via WhatsApp (tudo
 * no chat, pelo Flow), do item próprio no menu lateral, que cria o envelope com `mode=whatsapp`. Sem janela de escolha
 * (a de 12/12/2026, com os cartões e o interruptor da IA, saiu no mesmo dia): o Preencher com IA fica em Preparar.
 */
class SendModes
{
    /** Modos de assinatura aceitos no envelopes.store. */
    public const MODES = ['link', 'whatsapp'];

    public function __construct(protected WhatsAppSigning $whatsapp) {}

    /**
     * Disponibilidade de cada modo para o menu lateral (o código diz se o item some, tem cadeado ou só avisa).
     *
     * @return array{modes: list<array{key: string, available: bool, reason: string|null, code: string|null}>}
     */
    public function state(User $user): array
    {
        return ['modes' => array_map(fn (string $mode) => ['key' => $mode] + $this->availability($user, $mode), self::MODES)];
    }

    /** @return array{available: bool, reason: string|null, code: string|null} */
    public function availability(User $user, string $mode): array
    {
        return match ($mode) {
            'whatsapp' => $this->whatsapp->availability($user->account),
            'link' => ['available' => true, 'reason' => null, 'code' => null],
            default => ['available' => false, 'reason' => 'Forma de envio desconhecida.', 'code' => 'off'],
        };
    }
}
