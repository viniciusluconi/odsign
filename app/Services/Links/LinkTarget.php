<?php

namespace App\Services\Links;

use App\Support\ShortLink;
use Illuminate\Validation\ValidationException;

/**
 * O destino de um link curto: confere e arruma o que a pessoa digitou. Só entra um endereço público da internet (http ou https, com domínio);
 * ficam fora o número de IP, a rede interna, usuário e senha no endereço, os outros encurtadores e o próprio domínio curto. O que vem depois do
 * "?" e do "#" fica como veio.
 */
final class LinkTarget
{
    /** Maior endereço que vira link curto. */
    public const MAX = 2048;

    /** @throws ValidationException no campo `url`, com o que a pessoa precisa mudar */
    public static function of(?string $typed): string
    {
        $url = trim((string) $typed);
        if ($url === '') {
            self::refuse('Digite o endereço que o link curto vai abrir.');
        }
        if (preg_match('/[\s\x00-\x1F\x7F]/u', $url) !== 0 || str_contains($url, '\\')) {
            self::refuse('O endereço não pode ter espaços. Copie o link inteiro da barra do navegador.');
        }
        if (! preg_match('#^https?://#i', $url)) {
            // "loja.com.br:8080" parece ter um esquema, e "javascript:" não leva barras.
            if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) || preg_match('#^(?:javascript|vbscript|data|file|blob|about|intent|mailto|tel|sms|whatsapp):#i', $url)) {
                self::refuse('Use o endereço de uma página da internet, que começa com http ou https.');
            }
            $url = 'https://'.ltrim($url, '/');
        }
        $parts = parse_url($url);
        if (! is_array($parts) || blank($parts['host'] ?? null)) {
            self::refuse('Este endereço não está completo. Confira e tente de novo.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            self::refuse('O endereço não pode ter usuário e senha.');
        }
        $host = self::host((string) $parts['host']);
        $rest = ($parts['path'] ?? '').(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
        // Letra com acento, aspas e sinais que o navegador trocaria sozinho já ficam como vão no endereço.
        $rest = preg_replace_callback('/[^\x21-\x7E]|["<>^`{|}]/', fn (array $m) => rawurlencode($m[0]), $rest);
        $url = strtolower($parts['scheme']).'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '').$rest;
        if (strlen($url) > self::MAX) {
            self::refuse('Este endereço é longo demais: o limite é de '.number_format(self::MAX, 0, ',', '.').' letras.');
        }

        return $url;
    }

    /** O domínio em minúsculas e, com acento, na forma que a internet usa (xn--). */
    protected static function host(string $host): string
    {
        $host = rtrim(mb_strtolower($host), '.');
        if (preg_match('/[^\x00-\x7F]/', $host)) {
            $host = (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
        }
        $label = '[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?';
        // O último pedaço tem letras: assim o número de IP, em qualquer forma, não passa por domínio.
        if (strlen($host) > 253 || ! preg_match('/^(?:'.$label.'\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])$/', $host)) {
            self::refuse(preg_match('/^[\d.x:a-f\[\]]+$/', $host) ? 'Use o endereço com o nome do site, e não com o número de IP.' : 'Este endereço não está completo. Confira e tente de novo.');
        }
        if (in_array(substr(strrchr($host, '.'), 1), (array) config('links.internal'), true)) {
            self::refuse('Este endereço só abre dentro de uma rede. Use o de uma página da internet.');
        }
        if (self::within($host, array_filter([ShortLink::domain(), mb_strtolower((string) config('site.short_domain'))]))) {
            self::refuse('Este já é um link curto.');
        }
        // O link pessoal de assinatura não é guardado em lugar nenhum: aqui, ele ficaria.
        if (self::within($host, [mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))])) {
            self::refuse('Os links do '.config('app.name').' não precisam de link curto. O de quem vai assinar está em Copiar link, na página do envelope.');
        }
        if (self::within($host, (array) config('links.shorteners'))) {
            self::refuse('Este endereço é de outro encurtador. Use o endereço final da página.');
        }

        return $host;
    }

    /** O domínio é um dos da lista ou está abaixo de um deles. @param  list<string>  $domains */
    public static function within(string $host, array $domains): bool
    {
        return array_any($domains, fn (string $d) => $d !== '' && ($host === $d || str_ends_with($host, '.'.$d)));
    }

    protected static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['url' => $message]);
    }
}
