<?php

namespace App\Support;

use App\Services\Support\SiteSupport;
use Illuminate\Http\Request;

/**
 * De onde veio o cadastro público: a campanha (utm_source, utm_medium, utm_campaign, utm_content e utm_term) e o
 * endereço de onde a pessoa chegou à entrada do cadastro (ref: só domínio e caminho, sem a consulta). Tudo viaja pela
 * URL, sem cookie: o site repassa a UTM da página de entrada nos próprios links (resources/js/site/campaign.ts), o
 * /cadastro do site, o /contratar/{plano} e o /cadastro do app levam os parâmetros adiante e a tela do cadastro guarda a
 * origem na sessão até o cadastro começar (signups.origin); com a conta criada, ela fica em
 * accounts.settings.signup.origin (SignupService::complete) e aparece no Superadmin.
 */
final class SignupOrigin
{
    /** Parâmetros de campanha aceitos, sem o prefixo utm_. */
    public const UTM = ['source', 'medium', 'campaign', 'content', 'term'];

    /** Sessão de quem mostra a tela do cadastro (o secure. ou, sem AUTH_DOMAIN, o app): a origem até o cadastro começar. */
    public const SESSION = 'signup.origin';

    /**
     * Parâmetros para seguir na URL até a tela do cadastro: a UTM do pedido e o ref, o que já veio na URL ou, na primeira
     * entrada, o endereço de onde a pessoa chegou (de outro site, o navegador manda só o domínio).
     *
     * @return array<string, string>
     */
    public static function query(Request $request): array
    {
        $query = [];
        foreach (self::UTM as $key) {
            if (($value = self::clean($request->query('utm_'.$key))) !== null) {
                $query['utm_'.$key] = $value;
            }
        }
        if ($ref = self::ref($request)) {
            $query['ref'] = $ref;
        }

        return $query;
    }

    /**
     * Origem do pedido, para guardar, ou null quando ele não traz nenhuma.
     *
     * @return array{utm?: array<string, string>, ref?: string}|null
     */
    public static function fromRequest(Request $request): ?array
    {
        $query = self::query($request);
        $utm = [];
        foreach (self::UTM as $key) {
            if (isset($query['utm_'.$key])) {
                $utm[$key] = $query['utm_'.$key];
            }
        }
        $origin = array_filter(['utm' => $utm ?: null, 'ref' => $query['ref'] ?? null]);

        return $origin ?: null;
    }

    /**
     * Guarda na sessão a origem desta entrada. Vale a última campanha: uma entrada só com o ref (navegação pelo site sem
     * UTM) não apaga a campanha guardada antes.
     */
    public static function remember(Request $request): void
    {
        $origin = self::fromRequest($request);
        if (! $origin) {
            return;
        }
        $stored = self::stored($request);
        if (empty($origin['utm']) && ! empty($stored['utm'])) {
            return;
        }
        $request->session()->put(self::SESSION, $origin + ['at' => now()->toIso8601String()]);
    }

    /**
     * Origem guardada nesta sessão, limpa de novo.
     *
     * @return array{utm?: array<string, string>, ref?: string, at?: string}|null
     */
    public static function stored(Request $request): ?array
    {
        return self::normalize($request->session()->get(self::SESSION));
    }

    /**
     * Origem lida de onde ela fica guardada (sessão, cadastro ou conta): só as chaves e os valores aceitos.
     *
     * @return array{utm?: array<string, string>, ref?: string, at?: string}|null
     */
    public static function normalize(mixed $origin): ?array
    {
        if (! is_array($origin)) {
            return null;
        }
        $utm = [];
        $given = is_array($origin['utm'] ?? null) ? $origin['utm'] : [];
        foreach (self::UTM as $key) {
            if (($value = self::clean($given[$key] ?? null)) !== null) {
                $utm[$key] = $value;
            }
        }
        $ref = is_string($origin['ref'] ?? null) ? self::refValue($origin['ref']) : null;
        $at = is_string($origin['at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.+\-Z]+$/', $origin['at']) ? $origin['at'] : null;
        $clean = array_filter(['utm' => $utm ?: null, 'ref' => $ref, 'at' => $at]);

        return isset($clean['utm']) || isset($clean['ref']) ? $clean : null;
    }

    /** Texto curto e simples (letras, números, espaço e . _ - +), até 100 caracteres; qualquer outra coisa: null. */
    public static function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value !== '' && preg_match('/^[\pL\pN _.\-+]{1,100}$/u', $value) ? $value : null;
    }

    /**
     * De onde a pessoa chegou: o ref da URL (já limpo numa etapa anterior) ou o Referer do navegador, só domínio e
     * caminho (SiteSupport::referrer). O app e o endereço do login não contam: são a navegação dentro do próprio cadastro.
     */
    public static function ref(Request $request): ?string
    {
        $ref = $request->query('ref');
        $value = is_string($ref) && $ref !== '' ? self::refValue($ref) : SiteSupport::referrer($request->headers->get('referer'));
        if (! $value) {
            return null;
        }
        $own = array_filter([mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), mb_strtolower((string) AuthDomain::host())]);

        return in_array(explode('/', $value)[0], $own, true) ? null : $value;
    }

    /** O ref como ele viaja ("dominio/caminho", sem esquema), limpo pela mesma regra do Referer. */
    protected static function refValue(string $ref): ?string
    {
        return SiteSupport::referrer('https://'.ltrim((string) preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', trim($ref)), '/'));
    }

    /** Resumo para as telas: "youtube · video · teste-30s · de www.youtube.com" (só o que existir). */
    public static function label(mixed $origin): ?string
    {
        $origin = self::normalize($origin);
        if (! $origin) {
            return null;
        }
        $parts = array_values($origin['utm'] ?? []);
        if (isset($origin['ref'])) {
            $parts[] = 'de '.$origin['ref'];
        }

        return implode(' · ', $parts);
    }
}
