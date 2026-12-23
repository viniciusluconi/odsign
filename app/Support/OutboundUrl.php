<?php

namespace App\Support;

/**
 * Proteção contra SSRF para URLs de saída cadastradas pelos clientes (webhooks): só http/https, sem usuário/senha
 * na URL e com host que resolve apenas para IPs públicos (bloqueia localhost, redes privadas, link-local e
 * metadados de nuvem como 169.254.169.254, CGNAT, faixas reservadas e de documentação, IPv6 local e mapeado).
 * A entrega fixa a conexão no IP conferido (CURLOPT_RESOLVE), para o DNS não trocar o destino depois da checagem. O endereço
 * é escrito de um jeito só (normalize) para ser guardado, conferido, fixado e chamado: assim, todos leem o mesmo destino.
 */
class OutboundUrl
{
    /**
     * Resolvedor de DNS substituível nos testes (sem rede): fn (string $host): array<int, string>.
     *
     * @var (callable(string): array<int, string>)|null
     */
    public static $resolver = null;

    /** Motivo da recusa, ou null quando a URL pode receber webhooks. */
    public static function problem(string $url): ?string
    {
        try {
            self::check($url);

            return null;
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return $e->getMessage();
        }
    }

    /**
     * A URL com o esquema e o host em minúsculas, sem o ponto final do domínio e sem o trecho depois de #.
     *
     * @throws \InvalidArgumentException não é uma URL http ou https comum
     */
    public static function normalize(string $url): string
    {
        $parts = parse_url(trim($url));
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        if (! in_array($scheme, ['http', 'https'], true) || empty($parts['host']) || ($parts['port'] ?? null) === 0) {
            throw new \InvalidArgumentException('Use uma URL http ou https.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Não inclua usuário e senha na URL.');
        }
        $host = rtrim(strtolower($parts['host']), '.');
        if (! preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9_-]+(\.[a-z0-9_-]+)*)$/D', $host)) {
            throw new \InvalidArgumentException('Não foi possível localizar o servidor da URL.');
        }

        return "{$scheme}://{$host}".(isset($parts['port']) ? ":{$parts['port']}" : '').($parts['path'] ?? '').(isset($parts['query']) ? "?{$parts['query']}" : '');
    }

    /**
     * IPs (todos públicos) do host da URL.
     *
     * @return array<int, string>
     *
     * @throws \InvalidArgumentException URL recusada (esquema, credenciais, endereço interno): não adianta tentar de novo
     * @throws \RuntimeException host que não resolve agora (pode ser falha passageira de DNS)
     */
    public static function check(string $url): array
    {
        $host = trim((string) parse_url(self::normalize($url), PHP_URL_HOST), '[]');
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            throw new \InvalidArgumentException('A URL aponta para um endereço interno ou reservado.');
        }
        $ips = self::resolve($host);
        if (! $ips) {
            throw new \RuntimeException('Não foi possível localizar o servidor da URL.');
        }
        foreach ($ips as $ip) {
            if (! self::isPublic($ip)) {
                throw new \InvalidArgumentException('A URL aponta para um endereço interno ou reservado.');
            }
        }

        return $ips;
    }

    /** @return array<int, string> */
    public static function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        if (static::$resolver) {
            return array_values(array_filter((static::$resolver)($host), 'is_string'));
        }
        $ips = @gethostbynamel($host) ?: [];
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    public static function isPublic(string $ip): bool
    {
        // IPv4 mapeado em IPv6 (::ffff:127.0.0.1) vale como o IPv4.
        if (str_starts_with(strtolower($ip), '::ffff:') && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $ip = substr($ip, 7);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }
        $bytes = (string) inet_pton($ip);

        // O que o filtro do PHP deixa passar: o multicast e, no IPv6, tudo o que não é endereço da internet (2000::/3), como as
        // faixas que levam um IPv4 dentro (::/96, 64:ff9b::/96), e o bloco de documentação 3fff::/20.
        return strlen($bytes) === 4 ? ord($bytes[0]) < 224 && ! str_starts_with($ip, '192.88.99.')
            : (ord($bytes[0]) & 0xE0) === 0x20 && ! str_starts_with(bin2hex($bytes), '3fff0');
    }

    /**
     * Opções do cliente HTTP que fixam a conexão no IP já conferido (sem nova consulta de DNS).
     *
     * @param  array<int, string>  $ips
     * @return array<string, mixed>
     */
    public static function pinOptions(string $url, array $ips): array
    {
        $parts = (array) parse_url(self::normalize($url));
        $host = (string) $parts['host'];
        if (! $ips || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || ! defined('CURLOPT_RESOLVE')) {
            return [];
        }
        $port = (int) ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80));
        $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]];
    }
}
