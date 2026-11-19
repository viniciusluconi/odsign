<?php

namespace App\Services\Marketing;

use App\Support\Dates;
use App\Support\SignupOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Somas por dia do site e da central de ajuda (tabela site_metrics), sem cookie e sem identificar ninguém: cada linha é
 * um dia, um tipo (view, entry, click, signup) e a combinação de host, caminho, botão, campanha (utm_source, utm_medium,
 * utm_campaign), tipo de clique de anúncio (google, meta, microsoft) e domínio de referência. Nada de IP, navegador,
 * identificador de pessoa nem a consulta da URL. Robôs e pré-carregamentos não contam. Falhar nunca quebra a página.
 */
class SiteMetrics
{
    public const KINDS = ['view', 'entry', 'click', 'signup'];

    /** Navegadores que são robôs, verificadores de link e prévias (não contam como visita). */
    protected const BOTS = '/bot|crawl|spider|slurp|bingpreview|mediapartners|facebookexternalhit|facebot|embedly|quora link|outbrain|pinterest|vkshare|w3c_validator|whatsapp|telegrambot|discordbot|slackbot|skypeuripreview|redditbot|applebot|yandex|baidu|duckduck|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|claudebot|anthropic|perplexity|ccbot|headless|lighthouse|pagespeed|pingdom|uptime|monitor|curl|wget|python|httpclient|go-http|java\/|okhttp|axios|node-fetch|libwww|scrapy|phantom|prerender|preview/i';

    /** Robô, pedido sem navegador ou pré-carregamento: não conta. */
    public static function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();
        $purpose = strtolower((string) ($request->headers->get('Sec-Purpose') ?? $request->headers->get('Purpose') ?? $request->headers->get('X-Purpose') ?? ''));

        return $agent === '' || strlen($agent) < 20 || preg_match(self::BOTS, $agent) === 1 || str_contains($purpose, 'prefetch') || str_contains($purpose, 'preview');
    }

    /**
     * Página do site ou da central respondida a um navegador: conta a vista e, quando a pessoa chegou de fora (outro site,
     * anúncio, busca) ou direto, a entrada.
     */
    public function visit(Request $request, Response $response): void
    {
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200 || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html') || self::isBot($request)) {
            return;
        }
        $dims = $this->dims($request);
        $this->add('view', $dims);
        $referer = (string) $request->headers->get('referer');
        $host = $referer !== '' ? mb_strtolower((string) parse_url($referer, PHP_URL_HOST)) : '';
        if ($host === '' || ! SignupOrigin::own($host)) {
            $this->add('entry', $dims);
        }
    }

    /** Clique num botão de chamada (data-cta) da página, enviado pelo navegador (navigator.sendBeacon). */
    public function click(Request $request, string $page, string $button, array $query): void
    {
        if (self::isBot($request)) {
            return;
        }
        $parts = parse_url($page);
        $host = mb_strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || ! SignupOrigin::own($host)) {
            return;
        }
        $this->add('click', ['host' => $host, 'path' => self::cleanPath((string) ($parts['path'] ?? '/')), 'label' => $button] + $this->campaign($query, null));
    }

    /** Cadastro iniciado (a primeira etapa do /cadastro), com a origem guardada até ali. */
    public function signupStarted(?array $origin): void
    {
        $origin = SignupOrigin::normalize($origin) ?? [];
        [$host, $path] = array_pad(explode('/', (string) ($origin['lp'] ?? ''), 2), 2, '');
        $this->add('signup', [
            'host' => $host, 'path' => $host !== '' ? self::cleanPath('/'.$path) : '',
            'source' => $origin['utm']['source'] ?? '', 'medium' => $origin['utm']['medium'] ?? '', 'campaign' => $origin['utm']['campaign'] ?? '',
            'click' => SignupOrigin::clickPlatform($origin) ?? '', 'referrer' => $origin['src'] ?? '',
        ]);
    }

    /** As dimensões de uma página pedida: host, caminho, campanha da URL, tipo de clique e domínio de referência. */
    protected function dims(Request $request): array
    {
        $referer = (string) $request->headers->get('referer');
        $host = $referer !== '' ? mb_strtolower((string) parse_url($referer, PHP_URL_HOST)) : '';

        return ['host' => mb_strtolower($request->getHost()), 'path' => self::cleanPath($request->getPathInfo())]
            + $this->campaign($request->query(), $host !== '' && ! SignupOrigin::own($host) ? $host : null);
    }

    /** Campanha e clique de anúncio de uma consulta (as regras de SignupOrigin) e o domínio de referência externo. */
    protected function campaign(array $query, ?string $referrer): array
    {
        $click = '';
        foreach (SignupOrigin::CLICK_PLATFORM as $key => $platform) {
            if (SignupOrigin::clickId($query[$key] ?? null) !== null) {
                $click = $platform;
                break;
            }
        }
        $src = is_string($query['src'] ?? null) ? SignupOrigin::domain($query['src']) : null;

        return [
            'source' => SignupOrigin::clean($query['utm_source'] ?? null) ?? '',
            'medium' => SignupOrigin::clean($query['utm_medium'] ?? null) ?? '',
            'campaign' => SignupOrigin::clean($query['utm_campaign'] ?? null) ?? '',
            'click' => $click,
            'referrer' => mb_substr((string) ($referrer ?? $src ?? ''), 0, 100),
        ];
    }

    /** Caminho sem a barra final e em minúsculas, até 190 caracteres; só os caracteres de um caminho do site. */
    public static function cleanPath(string $path): string
    {
        $path = '/'.trim(mb_strtolower($path), '/');

        return preg_match('#^/[a-z0-9/_.\-]*$#', $path) ? mb_substr($path, 0, 190) : '/';
    }

    /** Soma 1 na linha do dia (cria na primeira vez). */
    protected function add(string $kind, array $dims): void
    {
        $dims = array_merge(['host' => '', 'path' => '', 'label' => '', 'source' => '', 'medium' => '', 'campaign' => '', 'click' => '', 'referrer' => ''], $dims);
        $dims = array_map(fn ($v) => (string) $v, $dims);
        $day = now()->timezone(Dates::tz())->toDateString();
        try {
            DB::table('site_metrics')->upsert(
                [['day' => $day, 'kind' => $kind, 'key_hash' => sha1(implode("\x1f", $dims))] + $dims + ['count' => 1]],
                ['day', 'kind', 'key_hash'],
                ['count' => DB::raw('site_metrics.count + 1')],
            );
        } catch (\Throwable $e) {
            Log::warning('Não foi possível somar a métrica do site.', ['kind' => $kind, 'error' => $e->getMessage()]);
        }
    }
}
