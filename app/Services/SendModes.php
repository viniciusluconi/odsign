<?php

namespace App\Services;

use App\Models\User;
use App\Services\Ai\AiReadings;
use App\Services\WhatsApp\WhatsAppSigning;

/**
 * Janela do Enviar documento (12/12/2026): duas escolhas separadas. Como a pessoa assina, um cartão por canal (link
 * pessoal, como sempre; WhatsApp, tudo no chat pelo Flow) e, dentro de cada cartão, quem preenche os dados (interruptor
 * Preencher com IA, o envio com IA de sempre). Um canal novo é mais uma entrada em MODES, com a IA já valendo.
 */
class SendModes
{
    /** Canais de assinatura, na ordem dos cartões. */
    public const MODES = ['link', 'whatsapp'];

    public function __construct(protected AiReadings $ai, protected WhatsAppSigning $whatsapp) {}

    /**
     * O que a janela mostra: cada cartão (disponível ou o motivo), a IA e a última escolha do usuário.
     *
     * @return array{modes: list<array{key: string, available: bool, reason: string|null}>, ai: array<string, mixed>, last: array{mode: string, ai: array<string, bool>}}
     */
    public function state(User $user): array
    {
        return [
            'modes' => array_map(fn (string $mode) => ['key' => $mode] + $this->availability($user, $mode), self::MODES),
            'ai' => $this->ai->state($user),
            'last' => $this->last($user),
        ];
    }

    /** @return array{available: bool, reason: string|null} */
    public function availability(User $user, string $mode): array
    {
        return match ($mode) {
            'whatsapp' => $this->whatsapp->availability($user->account),
            'link' => ['available' => true, 'reason' => null],
            default => ['available' => false, 'reason' => 'Forma de envio desconhecida.'],
        };
    }

    /** @return array{mode: string, ai: array<string, bool>} */
    public function last(User $user): array
    {
        $saved = (array) ($user->send_choice ?? []);
        $mode = in_array($saved['mode'] ?? null, self::MODES, true) ? $saved['mode'] : 'link';
        $ai = [];
        foreach (self::MODES as $m) {
            $ai[$m] = (bool) ($saved['ai'][$m] ?? false);
        }

        return ['mode' => $mode, 'ai' => $ai];
    }

    /** Guarda o cartão e a posição do interruptor dele (os dos outros cartões ficam como estavam). */
    public function remember(User $user, string $mode, bool $ai): void
    {
        $last = $this->last($user);
        $last['mode'] = $mode;
        $last['ai'][$mode] = $ai;
        $user->forceFill(['send_choice' => $last])->save();
    }
}
