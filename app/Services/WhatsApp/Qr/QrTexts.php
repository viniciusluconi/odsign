<?php

namespace App\Services\WhatsApp\Qr;

use App\Services\Verification\VerificationCodes;
use App\Services\WhatsApp\WhatsAppActions;

/**
 * Textos das mensagens comuns do WhatsApp por QR Code: os mesmos avisos dos modelos recomendados da Cloud API
 * (WhatsAppActions::recommended), com o link por extenso no lugar do botão. Curtos, secos e com o nome do ODSign e de
 * quem enviou logo no começo, para quem recebe reconhecer a mensagem (denúncia de spam é o que mais derruba um número).
 * Nada de texto promocional (regra de Canais, 07/12/2026).
 */
final class QrTexts
{
    /** Ações que o QR Code envia. A assinatura pelo WhatsApp (botões e o Flow do CPF) só existe na Cloud API. */
    public const SUPPORTED = ['phone_verification', 'password_reset', 'two_factor_code', 'signing_code', 'signing_invite', 'signing_reminder', 'envelope_completed'];

    public static function supports(string $action): bool
    {
        return in_array($action, self::SUPPORTED, true);
    }

    /** @param  array<string, string|null>  $values  variáveis da ação (WhatsAppActions::VARIABLES) */
    public static function render(string $action, array $values): string
    {
        $app = (string) config('app.name');
        $v = fn (string $k, string $default = '') => trim((string) ($values[$k] ?? '')) ?: $default;
        $hello = ($name = self::firstName($v('nome'))) ? "Olá, {$name}." : 'Olá.';
        $doc = $v('documento', 'Documento');
        $from = $v('remetente', $app);
        $company = $v('empresa');
        $by = $company && $company !== $from && $company !== $app ? "{$from} ({$company})" : $from;
        $minutes = VerificationCodes::TTL_MINUTES;
        $link = $v('link') ? self::link($v('link')) : null;
        $personal = '_Link pessoal: não encaminhe esta mensagem._';

        return match ($action) {
            'phone_verification', 'password_reset', 'two_factor_code' => "*{$v('codigo')}* é o seu código de verificação do *{$app}*. Vale por {$minutes} minutos. Não compartilhe este código com ninguém.",
            'signing_code' => "*{$v('codigo')}* é o seu código para assinar o documento *{$doc}*, enviado por {$by}, no *{$app}*. Vale por {$minutes} minutos. Não compartilhe este código com ninguém.",
            'signing_invite' => self::lines([
                "{$hello} Você recebeu o documento *{$doc}*, enviado por {$by}, para assinatura eletrônica no *{$app}*.",
                $link ? "Para revisar e assinar, acesse: {$link}" : null,
                $v('prazo') && $v('prazo') !== 'sem prazo definido' ? "Prazo: {$v('prazo')}." : null,
                $link ? $personal : null,
            ]),
            'signing_reminder' => self::lines([
                "{$hello} Lembrete: o documento *{$doc}*, enviado por {$by}, ainda aguarda a sua assinatura no *{$app}*.",
                $link ? "Para revisar e assinar, acesse: {$link}" : null,
                $v('prazo') && $v('prazo') !== 'sem prazo definido' ? "Prazo: {$v('prazo')}." : null,
                $link ? $personal : null,
            ]),
            'envelope_completed' => self::lines([
                "{$hello} O documento *{$doc}*, enviado por {$by}, foi assinado por todos os participantes no *{$app}*.",
                $link ? "Para baixar a via assinada e o certificado de conclusão, acesse: {$link}" : null,
                $link ? $personal : null,
            ]),
            default => throw new \InvalidArgumentException('Ação sem texto para o WhatsApp por QR Code.'),
        };
    }

    /** Texto com os valores de exemplo (prévia da aba Mensagens). */
    public static function preview(string $action): ?string
    {
        if (! self::supports($action)) {
            return null;
        }

        return self::render($action, collect(WhatsAppActions::VARIABLES)->map(fn ($v) => $v['example'])->all());
    }

    /** Link curto do convite (o /s/ redireciona para /assinar/). */
    public static function link(string $token): string
    {
        return rtrim((string) config('app.url'), '/').'/s/'.$token;
    }

    protected static function firstName(string $name): string
    {
        return explode(' ', trim($name))[0] ?? '';
    }

    /** @param  list<string|null>  $lines */
    protected static function lines(array $lines): string
    {
        return implode("\n\n", array_filter($lines));
    }
}
