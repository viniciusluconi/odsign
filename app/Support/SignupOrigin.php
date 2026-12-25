<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * De onde veio o cadastro (e a contratação): a campanha (utm_source, utm_medium, utm_campaign, utm_term, utm_content e
 * utm_id), o clique do anúncio, a página de entrada (lp, domínio e caminho, sem a consulta), o domínio de onde a pessoa veio
 * (src), o momento da chegada (ts), quem a trouxe (parceiro, indicacao, cupom) e o endereço de onde chegou à entrada do
 * cadastro (ref, domínio e caminho).
 *
 * Do clique fica guardado só o que tem uso: o gclid, que identifica a conversão no Google Ads, ou, nos outros anúncios, o nome
 * da plataforma, que o relatório Origem conta. O código de clique da Meta e o da Microsoft nunca são guardados.
 *
 * Tudo viaja pela URL, sem cookie nem armazenamento no navegador: o site repassa os parâmetros da página de entrada nos
 * próprios links (resources/js/site/campaign.ts, que acrescenta lp, src e ts uma vez, na primeira página), o /cadastro do
 * site, o /contratar/{plano} e o /cadastro do app levam os parâmetros adiante e a tela do cadastro guarda a origem na
 * sessão até o cadastro começar (signups.origin); com a conta criada, ela fica em accounts.settings.signup.origin
 * (SignupService::complete) e aparece no Superadmin e no relatório Origem. Nada de IP, navegador, URL de referência com a
 * consulta ou histórico de navegação.
 */
final class SignupOrigin
{
    /** Parâmetros de campanha aceitos, sem o prefixo utm_. */
    public const UTM = ['source', 'medium', 'campaign', 'term', 'content', 'id'];

    /** Identificadores de clique que seguem na URL (o valor é opaco, só letras, números, _ e -). */
    public const CLICK = ['gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid'];

    /** De qual plataforma é cada identificador de clique. */
    public const CLICK_PLATFORM = ['gclid' => 'google', 'gbraid' => 'google', 'wbraid' => 'google', 'fbclid' => 'meta', 'msclkid' => 'microsoft'];

    /** Códigos de quem trouxe a pessoa (parâmetro da URL => chave guardada), com a regra dos códigos de cupom. */
    public const CODES = ['parceiro' => 'partner', 'indicacao' => 'referral', 'cupom' => 'coupon'];

    /** Sessão do app: a origem até o cadastro começar. */
    public const SESSION = 'signup.origin';

    /**
     * Ajuste do Superadmin que liga a gravação do clique de anúncio (click()). Desligado por padrão: o identificador é dado
     * novo da origem e só passa a ser guardado depois de publicada a Política de privacidade que o descreve (2.11).
     * Desligado, ele segue na URL, mas nada dele é guardado.
     */
    public const CLICK_IDS_SETTING = 'marketing.click_ids';

    public static function clickIdsEnabled(): bool
    {
        try {
            return Setting::get(self::CLICK_IDS_SETTING, '0') === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Parâmetros para seguir na URL até a tela do cadastro: os do pedido e o ref, o que já veio na URL ou, na primeira
     * entrada, o endereço de onde a pessoa chegou (de outro site, o navegador manda só o domínio). Quem chega direto ao
     * app com um parâmetro de campanha (sem passar pelo site) ganha aqui a página de entrada e o momento da chegada.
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
        foreach (self::CLICK as $key) {
            if (($value = self::clickId($request->query($key))) !== null) {
                $query[$key] = $value;
            }
        }
        foreach (self::CODES as $param => $key) {
            if (($value = self::code($request->query($param))) !== null) {
                $query[$param] = $value;
            }
        }
        $lp = is_string($request->query('lp')) ? self::path($request->query('lp')) : null;
        $src = is_string($request->query('src')) ? self::domain($request->query('src')) : null;
        $ts = is_string($request->query('ts')) ? self::moment($request->query('ts')) : null;
        if ($query && ! $lp) {
            // Entrada direta no app (anúncio para /cadastro ou /contratar): a página de entrada é esta.
            $lp = self::path($request->getHost().$request->getPathInfo());
            $ts ??= now()->utc()->format('Y-m-d\TH:i:s\Z');
            $src ??= self::domain((string) self::referrer($request->headers->get('referer')));
        }
        $query += array_filter(['lp' => $lp, 'src' => $src, 'ts' => $ts]);
        if ($ref = self::ref($request)) {
            $query['ref'] = $ref;
        }

        return $query;
    }

    /**
     * Origem do pedido, para guardar, ou null quando ele não traz nenhuma.
     *
     * @return array<string, mixed>|null
     */
    public static function fromRequest(Request $request): ?array
    {
        return self::fromQuery(self::query($request));
    }

    /**
     * A origem a partir dos parâmetros já limpos de query().
     *
     * @param  array<string, string>  $query
     * @return array<string, mixed>|null
     */
    public static function fromQuery(array $query): ?array
    {
        $utm = [];
        foreach (self::UTM as $key) {
            if (isset($query['utm_'.$key])) {
                $utm[$key] = $query['utm_'.$key];
            }
        }
        $click = self::click($query);
        $codes = [];
        foreach (self::CODES as $param => $key) {
            if (isset($query[$param])) {
                $codes[$key] = $query[$param];
            }
        }
        $origin = array_filter(['utm' => $utm ?: null, 'click' => $click ?: null] + $codes + [
            'lp' => $query['lp'] ?? null, 'src' => $query['src'] ?? null, 'ts' => $query['ts'] ?? null, 'ref' => $query['ref'] ?? null,
        ]);

        return self::meaningful($origin) ? $origin : null;
    }

    /**
     * Guarda na sessão a origem desta entrada. Vale a última campanha: uma entrada sem campanha (navegação pelo site, só
     * com o ref ou a página de entrada) não apaga a campanha guardada antes.
     */
    public static function remember(Request $request): void
    {
        $origin = self::fromRequest($request);
        if (! $origin) {
            return;
        }
        $stored = self::stored($request);
        if (! self::campaign($origin) && $stored && self::campaign($stored)) {
            return;
        }
        $request->session()->put(self::SESSION, $origin + ['at' => now()->toIso8601String()]);
    }

    /**
     * Origem guardada nesta sessão, limpa de novo.
     *
     * @return array<string, mixed>|null
     */
    public static function stored(Request $request): ?array
    {
        return self::normalize($request->session()->get(self::SESSION));
    }

    /**
     * Origem lida de onde ela fica guardada (sessão, cadastro, conta ou pedido): só as chaves e os valores aceitos.
     *
     * @return array<string, mixed>|null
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
        $click = self::click(is_array($origin['click'] ?? null) ? $origin['click'] : []);
        $codes = [];
        foreach (self::CODES as $key) {
            if (($value = self::code($origin[$key] ?? null)) !== null) {
                $codes[$key] = $value;
            }
        }
        $at = is_string($origin['at'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.+\-Z]+$/', $origin['at']) ? $origin['at'] : null;
        $clean = array_filter(['utm' => $utm ?: null, 'click' => $click ?: null] + $codes + [
            'lp' => is_string($origin['lp'] ?? null) ? self::path($origin['lp']) : null,
            'src' => is_string($origin['src'] ?? null) ? self::domain($origin['src']) : null,
            'ts' => is_string($origin['ts'] ?? null) ? self::moment($origin['ts'], false) : null,
            'ref' => is_string($origin['ref'] ?? null) ? self::refValue($origin['ref']) : null,
            'at' => $at,
        ]);

        return self::meaningful($clean) ? $clean : null;
    }

    /** Tem algo além do momento: campanha, clique, código, página de entrada, domínio de referência ou ref. */
    protected static function meaningful(array $origin): bool
    {
        return (bool) array_intersect_key($origin, array_flip(['utm', 'click', 'partner', 'referral', 'coupon', 'lp', 'src', 'ref']));
    }

    /** Tem campanha: UTM, clique de anúncio ou código de parceiro, indicação ou cupom. */
    public static function campaign(?array $origin): bool
    {
        return (bool) array_intersect_key($origin ?? [], array_flip(['utm', 'click', 'partner', 'referral', 'coupon']));
    }

    /**
     * O clique de anúncio como fica guardado: {gclid} ou, sem ele, {platform}. Aceita também a origem guardada antes, com o
     * identificador de cada plataforma, que passa a valer só pelo nome dela.
     *
     * @param  array<string, mixed>  $given
     * @return array{gclid?: string, platform?: string}
     */
    protected static function click(array $given): array
    {
        if (! self::clickIdsEnabled()) {
            return [];
        }
        foreach (self::CLICK_PLATFORM as $key => $platform) {
            if (($id = self::clickId($given[$key] ?? null)) !== null) {
                return $key === 'gclid' ? ['gclid' => $id] : ['platform' => $platform];
            }
        }
        $platform = $given['platform'] ?? null;

        return in_array($platform, self::CLICK_PLATFORM, true) ? ['platform' => $platform] : [];
    }

    /** Plataforma do clique de anúncio da origem (google, meta ou microsoft), ou null. */
    public static function clickPlatform(?array $origin): ?string
    {
        return isset($origin['click']['gclid']) ? 'google' : ($origin['click']['platform'] ?? null);
    }

    /** Texto curto e simples (letras, números, espaço e . _ - +), até 100 caracteres; qualquer outra coisa: null. */
    public static function clean(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value !== '' && preg_match('/^[\pL\pN _.\-+]{1,100}$/u', $value) ? $value : null;
    }

    /** Identificador de clique: letras, números, _ e -, até 512 caracteres. */
    public static function clickId(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^[A-Za-z0-9_-]{1,512}$/', $value) ? $value : null;
    }

    /** Código de parceiro, indicação ou cupom: a regra dos códigos de cupom, em maiúsculas. */
    public static function code(mixed $value): ?string
    {
        $value = is_string($value) ? mb_strtoupper(trim($value)) : '';

        return preg_match(Coupon::CODE_PATTERN, $value) ? $value : null;
    }

    /** Página como "dominio/caminho", sem esquema, consulta nem fragmento, até 190 caracteres. */
    public static function path(string $value): ?string
    {
        return self::refValue($value);
    }

    /** Só o domínio (google.com, chatgpt.com), sem esquema, caminho nem porta; os do próprio ODSign não contam. */
    public static function domain(string $value): ?string
    {
        $value = mb_strtolower(trim($value));
        $host = (string) (parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST) ?? '');
        if ($host === '' || ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host) || strlen($host) > 100) {
            return null;
        }

        return self::own($host) ? null : $host;
    }

    /** Domínio do próprio ODSign (o site, a central, o app ou o domínio curto). */
    public static function own(string $host): bool
    {
        $host = mb_strtolower($host);
        $base = mb_strtolower((string) config('site.domain'));
        $own = array_filter([$base, mb_strtolower((string) config('site.docs_domain')), mb_strtolower((string) config('site.short_domain')), mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))]);

        return in_array($host, $own, true) || ($base !== '' && str_ends_with($host, '.'.$base));
    }

    /**
     * Momento da chegada em UTC ("2026-11-18T14:03:05Z"), nunca no futuro. $fresh: vindo agora na URL, não vale um de
     * mais de 90 dias (link antigo salvo); o já guardado vale sempre.
     */
    public static function moment(string $value, bool $fresh = true): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,3})?)?Z$/', trim($value))) {
            return null;
        }
        try {
            $at = CarbonImmutable::parse(trim($value))->utc();
        } catch (\Throwable) {
            return null;
        }
        if ($at->greaterThan(now()->addMinutes(10)) || ($fresh && $at->lessThan(now()->subDays(90)))) {
            return null;
        }

        return $at->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * De onde a pessoa chegou: o ref da URL (já limpo numa etapa anterior) ou o Referer do navegador, só domínio e
     * caminho (self::referrer). O próprio app não conta: são a navegação dentro do próprio cadastro.
     */
    public static function ref(Request $request): ?string
    {
        $ref = $request->query('ref');
        $value = is_string($ref) && $ref !== '' ? self::refValue($ref) : self::referrer($request->headers->get('referer'));
        if (! $value) {
            return null;
        }
        $own = array_filter([mb_strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))]);

        return in_array(explode('/', $value)[0], $own, true) ? null : $value;
    }

    /**
     * De onde a pessoa veio (o Referer): só o domínio e o caminho, sem a consulta (que pode ter dados pessoais ou
     * tokens de outros sites).
     */
    public static function referrer(?string $value): ?string
    {
        $parts = parse_url(trim((string) $value));
        $domain = mb_strtolower((string) ($parts['host'] ?? ''));
        if ($domain === '' || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || ! preg_match('/^[a-z0-9.\-]+$/', $domain)) {
            return null;
        }
        $path = (string) ($parts['path'] ?? '');

        return mb_substr($domain.(preg_match('#^/[A-Za-z0-9/_.\-]*$#', $path) && $path !== '/' ? rtrim($path, '/') : ''), 0, 190);
    }

    /** O ref como ele viaja ("dominio/caminho", sem esquema), limpo pela mesma regra do Referer. */
    protected static function refValue(string $ref): ?string
    {
        return self::referrer('https://'.ltrim((string) preg_replace('#^[a-z][a-z0-9+.\-]*://#i', '', trim($ref)), '/'));
    }

    /** Resumo para as telas: "google · cpc · contadores-sp · clique do Google · de google.com" (só o que existir). */
    public static function label(mixed $origin): ?string
    {
        $origin = self::normalize($origin);
        if (! $origin) {
            return null;
        }
        $parts = array_values($origin['utm'] ?? []);
        if ($platform = self::clickPlatform($origin)) {
            $parts[] = 'clique do '.['google' => 'Google Ads', 'meta' => 'anúncio da Meta', 'microsoft' => 'Microsoft Ads'][$platform];
        }
        foreach (['partner' => 'parceiro', 'referral' => 'indicação', 'coupon' => 'cupom'] as $key => $name) {
            if (isset($origin[$key])) {
                $parts[] = "{$name} {$origin[$key]}";
            }
        }
        if (isset($origin['lp'])) {
            $parts[] = 'entrou por '.$origin['lp'];
        }
        if (isset($origin['src'])) {
            $parts[] = 'vindo de '.$origin['src'];
        } elseif (isset($origin['ref'])) {
            $parts[] = 'de '.$origin['ref'];
        }

        return implode(' · ', $parts);
    }
}
