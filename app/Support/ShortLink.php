<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\Notifier;
use Illuminate\Support\Facades\Route;

/**
 * Links curtos do app, montados só aqui (docs/modulos/links-curtos.md). Com o domínio curto (config('site.short_domain'), ods.li) no ar e o
 * interruptor do Superadmin ligado, saem por ele; sem um dos dois, pelo endereço do app ou do site, como sempre foi:
 *
 * - assinatura: ods.li/s/{token} ou APP_URL/s/{token}: o próprio token aleatório do link pessoal (11 caracteres, ver Recipient::TOKEN_LENGTH).
 *   Nada fica guardado: o endereço só leva a APP_URL/assinar/{token}, e o banco continua só com o hash do token.
 * - indicação e parceiro: ods.li/i/{código} e ods.li/p/{código}, ou o endereço do site com o parâmetro.
 * - verificação: sempre a verificação pública do contrato final (verificar.odsign.com.br/{sha256}, config('site.verify_domain')): é o que fica
 *   impresso no comprovante, por anos. A tela também aceita o código curto (os primeiros 60 bits do SHA-256 em base62, 11 caracteres) de
 *   comprovantes antigos.
 *
 * Os links que os clientes criam ficam na raiz do mesmo domínio (App\Services\Links\ShortUrls).
 */
final class ShortLink
{
    /** Setting do interruptor de Superadmin › Configurações gerais: '1' põe os links do app no domínio curto. */
    public const SETTING = 'links.short_domain';

    public const ALPHABET = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Caracteres do código de verificação (62^11 > 2^60). */
    public const VERIFY_LENGTH = 11;

    /** Dígitos hexadecimais do SHA-256 cobertos pelo código de verificação (60 bits). */
    public const VERIFY_HEX = 15;

    /**
     * O domínio curto que o app atende (ods.li); null quando não há. As rotas dele precisam existir: com o cache de rotas de antes do
     * SHORT_DOMAIN, montar um link falharia no meio de um envio.
     */
    public static function domain(): ?string
    {
        $domain = mb_strtolower(trim((string) config('site.short_domain')));

        return $domain !== '' && Route::has('short.signing') ? $domain : null;
    }

    /**
     * Os links do app saem pelo domínio curto? O domínio no ar não basta: o interruptor separa "ele responde" de "os links saem por ele" e,
     * num problema com o domínio, devolve os próximos ao endereço do app na hora. Os que já saíram continuam abrindo.
     */
    public static function on(): bool
    {
        return self::domain() !== null && Setting::get(self::SETTING, '0') === '1';
    }

    /** Link pessoal de assinatura, para mandar a quem assina. */
    public static function signing(string $token): string
    {
        return Notifier::url(self::on() ? 'short.signing' : 'signing.short', $token);
    }

    /** O começo do link pessoal, sem o token: a parte fixa do botão dos modelos do WhatsApp. */
    public static function signingBase(): string
    {
        $placeholder = str_repeat('0', 11);

        return substr(Notifier::url('short.signing', $placeholder), 0, -strlen($placeholder));
    }

    /** Link de indicação da conta (Indique e ganhe); $target: o endereço completo no site. */
    public static function referral(string $code, string $target): string
    {
        return self::on() ? Notifier::url('short.referral', $code) : $target;
    }

    /** Link de um parceiro; $target: o endereço completo no site. */
    public static function partner(string $code, string $target): string
    {
        return self::on() ? Notifier::url('short.partner', $code) : $target;
    }

    /** Link criado por um cliente (ods.li/{código}); null sem o domínio curto. */
    public static function to(string $code): ?string
    {
        return self::domain() !== null ? Notifier::url('short.open', $code) : null;
    }

    /** Link da verificação pública do contrato final (SHA-256 em hexadecimal). */
    public static function verify(string $sha256): string
    {
        return Notifier::url('verify.show', $sha256);
    }

    /** Código curto da verificação: os 15 primeiros dígitos hexadecimais do hash em base62, com 11 caracteres. */
    public static function verifyCode(string $sha256): string
    {
        $n = (int) hexdec(substr(strtolower($sha256), 0, self::VERIFY_HEX));
        $code = '';
        do {
            $code = self::ALPHABET[$n % 62].$code;
            $n = intdiv($n, 62);
        } while ($n > 0);

        return str_pad($code, self::VERIFY_LENGTH, '0', STR_PAD_LEFT);
    }

    /** Início do SHA-256 (15 dígitos hexadecimais) de um código de verificação; null se o código não é válido. */
    public static function verifyPrefix(string $code): ?string
    {
        if (preg_match('/^[0-9A-Za-z]{'.self::VERIFY_LENGTH.'}$/', $code) !== 1) {
            return null;
        }
        $n = 0;
        foreach (str_split($code) as $char) {
            $digit = strpos(self::ALPHABET, $char);
            if ($n > intdiv(PHP_INT_MAX - $digit, 62)) {
                return null;
            }
            $n = $n * 62 + $digit;
        }

        return $n < (1 << (4 * self::VERIFY_HEX)) ? sprintf('%0'.self::VERIFY_HEX.'x', $n) : null;
    }
}
