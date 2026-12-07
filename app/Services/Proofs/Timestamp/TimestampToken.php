<?php

namespace App\Services\Proofs\Timestamp;

use App\Services\Proofs\ProofException;
use App\Support\Der;

/** Resposta RFC 3161 lida (TimeStampResp + TSTInfo). Só dados públicos. */
final class TimestampToken
{
    public const STATUS = [0 => 'granted', 1 => 'grantedWithMods', 2 => 'rejection', 3 => 'waiting', 4 => 'revocationWarning', 5 => 'revocationNotification'];

    public const FAIL_INFO = [0 => 'badAlg', 2 => 'badRequest', 5 => 'badDataFormat', 14 => 'timeNotAvailable', 15 => 'unacceptedPolicy', 16 => 'unacceptedExtension', 17 => 'addInfoNotAvailable', 25 => 'systemFailure'];

    /** @param list<string> $failInfo */
    public function __construct(
        public readonly string $response,
        public readonly int $status,
        public readonly ?string $statusText,
        public readonly array $failInfo,
        public readonly ?string $token = null,
        public readonly ?int $version = null,
        public readonly ?string $policyOid = null,
        public readonly ?string $hashAlgorithmOid = null,
        public readonly ?string $digest = null,
        public readonly ?string $serialHex = null,
        public readonly ?string $genTimeRaw = null,
        public readonly ?\DateTimeImmutable $genTime = null,
        public readonly ?string $nonceHex = null,
        public readonly ?string $signerCertificate = null,
    ) {}

    public function granted(): bool
    {
        return in_array($this->status, [0, 1], true);
    }

    public static function parse(string $response): self
    {
        try {
            $root = Der::parse($response);
            $parts = Der::children($root['content']);
            $statusInfo = Der::children($parts[0]['content'] ?? '');
            $status = Der::intValue($statusInfo[0]['content'] ?? "\x02");
            $text = null;
            $fail = [];
            foreach (array_slice($statusInfo, 1) as $n) {
                if ($n['tag'] === 0x30) {
                    $text = implode(' ', array_map(fn ($s) => Der::string($s), Der::children($n['content'])));
                } elseif ($n['tag'] === 0x03) {
                    $fail = self::failBits($n['content']);
                }
            }
            if (! isset($parts[1])) {
                return new self($response, $status, $text, $fail);
            }

            $token = $parts[1]['raw'];
            $ci = Der::children($parts[1]['content']);
            if (Der::decodeOid($ci[0]['content']) !== Der::OID_SIGNED_DATA) {
                throw new \UnexpectedValueException('o token não é SignedData');
            }
            $sd = Der::children(Der::children($ci[1]['content'])[0]['content']);
            $encap = Der::children($sd[2]['content']);
            if (Der::decodeOid($encap[0]['content']) !== Der::OID_TST_INFO) {
                throw new \UnexpectedValueException('o conteúdo do token não é TSTInfo');
            }
            $octet = Der::children($encap[1]['content'])[0];
            $tstDer = $octet['constructed'] ? implode('', array_map(fn ($c) => $c['content'], Der::children($octet['content']))) : $octet['content'];
            $certificates = [];
            foreach (array_slice($sd, 3) as $n) {
                if ($n['tag'] === 0xA0) {
                    $certificates = Der::children($n['content']);
                }
            }
            $signer = self::signerCertificateFrom($certificates, end($sd));

            $tst = Der::children(Der::parse($tstDer)['content']);
            $imprint = Der::children($tst[2]['content']);
            $alg = Der::children($imprint[0]['content']);
            $nonce = null;
            foreach (array_slice($tst, 5) as $n) {
                if ($n['tag'] === 0x02) {
                    $nonce = Der::intHex($n['content']);
                }
            }
            if ($tst[4]['tag'] !== 0x18) {
                throw new \UnexpectedValueException('genTime ausente');
            }

            return new self(
                response: $response,
                status: $status,
                statusText: $text,
                failInfo: $fail,
                token: $token,
                version: Der::intValue($tst[0]['content']),
                policyOid: Der::decodeOid($tst[1]['content']),
                hashAlgorithmOid: Der::decodeOid($alg[0]['content']),
                digest: $imprint[1]['content'],
                serialHex: Der::intHex($tst[3]['content']),
                genTimeRaw: $tst[4]['content'],
                genTime: Der::generalizedTime($tst[4]['content']),
                nonceHex: $nonce,
                signerCertificate: $signer,
            );
        } catch (\Throwable $e) {
            if ($e instanceof ProofException) {
                throw $e;
            }

            throw new ProofException('Resposta da autoridade de carimbo do tempo ilegível ('.$e->getMessage().').');
        }
    }

    /**
     * Certificado de quem assinou: o emissor e a série do SignerInfo (o token pode trazer a cadeia toda, em qualquer
     * ordem). Sem correspondência, o primeiro.
     *
     * @param  list<array<string, mixed>>  $certificates
     * @param  array<string, mixed>  $signerInfos
     */
    protected static function signerCertificateFrom(array $certificates, array $signerInfos): ?string
    {
        $info = $signerInfos['tag'] === 0x31 ? (Der::children($signerInfos['content'])[0] ?? null) : null;
        $sid = $info ? (Der::children($info['content'])[1] ?? null) : null;
        if ($sid && $sid['tag'] === 0x30) {
            foreach ($certificates as $c) {
                $tbs = Der::children(Der::children($c['content'])[0]['content']);
                $at = $tbs[0]['tag'] === 0xA0 ? 1 : 0; // versão explícita (v3)
                if ($tbs[$at + 2]['raw'].$tbs[$at]['raw'] === $sid['content']) {
                    return $c['raw'];
                }
            }
        }

        return $certificates[0]['raw'] ?? null;
    }

    /** @return list<string> */
    protected static function failBits(string $bitString): array
    {
        $bytes = substr($bitString, 1);
        $out = [];
        for ($i = 0, $n = strlen($bytes) * 8; $i < $n; $i++) {
            if (ord($bytes[intdiv($i, 8)]) & (0x80 >> ($i % 8))) {
                $out[] = self::FAIL_INFO[$i] ?? "bit{$i}";
            }
        }

        return $out;
    }

    /** Nome da TSA a partir do certificado que assinou o token. */
    public function signerName(): ?string
    {
        if (! $this->signerCertificate) {
            return null;
        }
        $info = @openssl_x509_parse(Der::derToPem($this->signerCertificate));
        $s = $info['subject'] ?? [];

        return trim(($s['O'] ?? '').(isset($s['OU']) ? ' · '.(is_array($s['OU']) ? implode(', ', $s['OU']) : $s['OU']) : '').(isset($s['CN']) ? ' ('.$s['CN'].')' : '')) ?: null;
    }

    public function signerFingerprint(): ?string
    {
        return $this->signerCertificate ? hash('sha256', $this->signerCertificate) : null;
    }
}
