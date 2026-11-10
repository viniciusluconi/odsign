<?php

namespace App\Support;

/**
 * Proteção contra SSRF para URLs de saída cadastradas pelos clientes (webhooks): só http/https, sem usuário/senha
 * na URL e com host que resolve apenas para IPs públicos (bloqueia localhost, redes privadas, link-local e
 * metadados de nuvem como 169.254.169.254, CGNAT, faixas reservadas e de documentação, IPv6 local e mapeado).
 * A entrega fixa a conexão no IP conferido (CURLOPT_RESOLVE), para o DNS não trocar o destino depois da checagem.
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
     * IPs (todos públicos) do host da URL.
     *
     * @return array<int, string>
     *
     * @throws \InvalidArgumentException URL recusada (esquema, credenciais, endereço interno): não adianta tentar de novo
     * @throws \RuntimeException host que não resolve agora (pode ser falha passageira de DNS)
     */
    public static function check(string $url): array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) || empty($parts['host'])) {
            throw new \InvalidArgumentException('Use uma URL http ou https.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Não inclua usuário e senha na URL.');
        }
        $host = strtolower(rtrim(trim((string) $parts['host'], '[]'), '.'));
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
        $host = rtrim(trim($host, '[]'), '.');
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        if ($host === '') {
            return [];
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

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) !== false;
    }

    /**
     * Opções do cliente HTTP que fixam a conexão no IP já conferido (sem nova consulta de DNS).
     *
     * @param  array<int, string>  $ips
     * @return array<string, mixed>
     */
    public static function pinOptions(string $url, array $ips): array
    {
        $parts = parse_url($url);
        $host = rtrim((string) ($parts['host'] ?? ''), '.');
        if (! $ips || $host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) || ! defined('CURLOPT_RESOLVE')) {
            return [];
        }
        $port = (int) ($parts['port'] ?? (strtolower((string) ($parts['scheme'] ?? '')) === 'https' ? 443 : 80));
        $ip = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]];
    }
}
