<?php

namespace App\Services\Proofs\Seal;

use App\Support\Der;

/**
 * Leitura dos dados públicos de um certificado X.509 com as extensões da ICP-Brasil: CNPJ e dados do
 * responsável no subjectAltName (otherName 2.16.76.1.3.x), políticas, LCR (CRL) e AIA.
 */
class CertificateInspector
{
    /** otherName da ICP-Brasil para pessoa jurídica (DOC-ICP-04). */
    public const OID_CNPJ = '2.16.76.1.3.3';

    public const OID_RESPONSIBLE_NAME = '2.16.76.1.3.2';

    public const OID_RESPONSIBLE_DATA = '2.16.76.1.3.4';

    public const OID_CPF_DATA = '2.16.76.1.3.1';

    public static function fingerprint(string $der): string
    {
        return hash('sha256', $der);
    }

    /**
     * @return array{der: string, subject: array, issuer: array, subject_name: string|null, cnpj: string|null,
     *   issuer_name: string|null, serial_hex: string, not_before: \DateTimeImmutable, not_after: \DateTimeImmutable,
     *   fingerprint: string, policy_oids: list<string>, crl_urls: list<string>, ca_issuers: list<string>,
     *   other_names: array<string, string>, key_usage: string|null, ext_key_usage: string|null, is_ca: bool,
     *   self_signed: bool, issuer_raw: string, subject_raw: string, serial_raw: string, key_type: string}
     */
    public function inspect(string $certificate): array
    {
        $der = Der::pemToDer($certificate);
        $info = @openssl_x509_parse(Der::derToPem($der), false);
        if (! $info) {
            throw new \InvalidArgumentException('Certificado X.509 ilegível.');
        }
        $tbs = Der::children(Der::children(Der::parse($der)['content'])[0]['content']);
        $i = ($tbs[0]['tag'] === 0xA0) ? 1 : 0;
        $serialRaw = $tbs[$i]['raw'];
        $issuerRaw = $tbs[$i + 2]['raw'];
        $subjectRaw = $tbs[$i + 4]['raw'];

        $ext = [];
        foreach ($tbs as $n) {
            if ($n['tag'] === 0xA3) {
                foreach (Der::children(Der::children($n['content'])[0]['content']) as $e) {
                    $parts = Der::children($e['content']);
                    $oid = Der::decodeOid($parts[0]['content']);
                    $ext[$oid] = end($parts)['content'];
                }
            }
        }

        $otherNames = isset($ext['2.5.29.17']) ? $this->otherNames($ext['2.5.29.17']) : [];
        $policies = [];
        if (isset($ext['2.5.29.32'])) {
            foreach (Der::children(Der::parse($ext['2.5.29.32'])['content']) as $p) {
                $policies[] = Der::decodeOid(Der::children($p['content'])[0]['content']);
            }
        }
        $caIssuers = [];
        if (isset($ext['1.3.6.1.5.5.7.1.1'])) {
            foreach (Der::children(Der::parse($ext['1.3.6.1.5.5.7.1.1'])['content']) as $ad) {
                [$method, $location] = Der::children($ad['content']);
                if (Der::decodeOid($method['content']) === '1.3.6.1.5.5.7.48.2' && $location['tag'] === 0x86) {
                    $caIssuers[] = $location['content'];
                }
            }
        }
        $crls = isset($ext['2.5.29.31']) ? $this->uris(Der::parse($ext['2.5.29.31'])) : [];

        $subject = $info['subject'] ?? [];
        $issuer = $info['issuer'] ?? [];
        $cn = $this->first($subject['commonName'] ?? null);
        // Selo eletrônico (Res. CG ICP-Brasil 211/2024): CNPJ no serialNumber do DN; o otherName 2.16.76.1.3.3 segue
        // obrigatório só até 31/12/2028. e-CNPJ: no otherName.
        $serialNumber = preg_replace('/\D/', '', (string) $this->first($subject['serialNumber'] ?? null));
        $cnpj = strlen($serialNumber) === 14 ? $serialNumber : (isset($otherNames[self::OID_CNPJ]) ? preg_replace('/\D/', '', $otherNames[self::OID_CNPJ]) : null);
        if (! $cnpj && $cn && preg_match('/:(\d{14})$/', $cn, $m)) {
            $cnpj = $m[1];
        }
        // Na ICP-Brasil o CN de pessoa jurídica é "RAZÃO SOCIAL:CNPJ" (o O é "ICP-Brasil"); fora dela, o O.
        $org = $this->first($subject['organizationName'] ?? null);
        $icpPj = $cn && (preg_match('/:\d{14}$/', $cn) || strlen($serialNumber) === 14 || ($org && str_starts_with($org, 'ICP-Brasil')));
        $name = $icpPj ? preg_replace('/:\d{14}$/', '', $cn) : ($org ?? $cn);
        // Algumas raízes (v7, v13 com curva explícita) usam algoritmos que a extensão do PHP não carrega.
        $key = @openssl_pkey_get_public(Der::derToPem($der));
        $pub = $key ? (openssl_pkey_get_details($key) ?: []) : [];
        $basic = (string) ($info['extensions']['basicConstraints'] ?? '');

        return [
            'der' => $der,
            'subject' => $subject,
            'issuer' => $issuer,
            'subject_name' => $name ?: null,
            'cnpj' => $cnpj && strlen($cnpj) === 14 ? $cnpj : null,
            'issuer_name' => $this->first($issuer['commonName'] ?? null) ?? $this->first($issuer['organizationName'] ?? null),
            'serial_hex' => Der::intHex(Der::read($serialRaw)['content']),
            'not_before' => (new \DateTimeImmutable('@'.$info['validFrom_time_t'])),
            'not_after' => (new \DateTimeImmutable('@'.$info['validTo_time_t'])),
            'fingerprint' => self::fingerprint($der),
            'policy_oids' => $policies,
            'crl_urls' => array_values(array_filter($crls, fn ($u) => preg_match('#^https?://#i', $u))),
            'ca_issuers' => array_values(array_filter($caIssuers, fn ($u) => preg_match('#^https?://#i', $u))),
            'other_names' => $otherNames,
            'key_usage' => $info['extensions']['keyUsage'] ?? null,
            'ext_key_usage' => $info['extensions']['extendedKeyUsage'] ?? null,
            'is_ca' => str_contains($basic, 'CA:TRUE'),
            'self_signed' => $issuerRaw === $subjectRaw,
            'issuer_raw' => $issuerRaw,
            'subject_raw' => $subjectRaw,
            'serial_raw' => $serialRaw,
            'key_type' => match ($pub['type'] ?? null) {
                OPENSSL_KEYTYPE_RSA => 'RSA '.($pub['bits'] ?? ''),
                OPENSSL_KEYTYPE_EC => 'EC '.($pub['ec']['curve_name'] ?? ''),
                default => 'outro',
            },
        ];
    }

    /** otherName do subjectAltName: OID => texto (OCTET STRING ou string ASN.1, como na ICP-Brasil). */
    protected function otherNames(string $san): array
    {
        $out = [];
        foreach (Der::children(Der::parse($san)['content']) as $gn) {
            if ($gn['tag'] !== 0xA0) {
                continue;
            }
            $parts = Der::children($gn['content']);
            if (count($parts) < 2) {
                continue;
            }
            $oid = Der::decodeOid($parts[0]['content']);
            $value = Der::children($parts[1]['content'])[0] ?? null;
            if ($value) {
                $out[$oid] = trim(Der::string($value));
            }
        }

        return $out;
    }

    /** URIs (GeneralName [6]) em qualquer profundidade. @return list<string> */
    protected function uris(array $node): array
    {
        if ($node['tag'] === 0x86) {
            return [$node['content']];
        }
        if (! $node['constructed']) {
            return [];
        }
        $out = [];
        foreach (Der::children($node['content']) as $c) {
            array_push($out, ...$this->uris($c));
        }

        return $out;
    }

    protected function first(mixed $v): ?string
    {
        return is_array($v) ? (string) reset($v) : ($v === null ? null : (string) $v);
    }
}
