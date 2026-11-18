<?php

namespace App\Support;

use App\Models\Account;

/**
 * "Conte sobre você" (Primeiros passos do Início, opcional): o ramo da conta e como a pessoa conheceu o ODSign, em
 * accounts.settings.about. Usado nas jornadas do WhatsApp (segmento por ramo) e no relatório Origem (o que não deixa
 * rastro técnico, como a indicação de um colega). O cadastro não ganha campos.
 */
final class AccountProfile
{
    public const SEGMENTS = ['contabilidade' => 'Contabilidade', 'advocacia' => 'Advocacia', 'imobiliaria' => 'Imobiliária ou corretagem', 'rh' => 'RH ou departamento pessoal', 'outro' => 'Outro'];

    public const HEARD = ['google' => 'Google', 'instagram' => 'Instagram', 'indicacao' => 'Indicação de colega', 'parceiro' => 'Contador ou parceiro', 'evento' => 'Evento', 'outro' => 'Outro'];

    /** @return array{segment: ?string, segment_other: ?string, heard: ?string, heard_other: ?string}|null */
    public static function of(?Account $account): ?array
    {
        $about = $account?->settings['about'] ?? null;
        if (! is_array($about) || ! isset(self::SEGMENTS[$about['segment'] ?? ''])) {
            return null;
        }

        return [
            'segment' => $about['segment'],
            'segment_other' => is_string($about['segment_other'] ?? null) ? $about['segment_other'] : null,
            'heard' => isset(self::HEARD[$about['heard'] ?? '']) ? $about['heard'] : null,
            'heard_other' => is_string($about['heard_other'] ?? null) ? $about['heard_other'] : null,
        ];
    }

    public static function segment(?Account $account): ?string
    {
        return self::of($account)['segment'] ?? null;
    }
}
