<?php

namespace App\Services\Proofs\Seal;

use App\Services\Proofs\OpenSsl;
use App\Support\Der;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Cadeia até uma raiz oficial da ICP-Brasil e situação de revogação (LCR de cada nível), conferidas pelo
 * `openssl verify`. Intermediárias ausentes do PFX são buscadas pelo AIA (caIssuers). Âncoras: só as raízes
 * de resources/certs/icp-brasil; a raiz de desenvolvimento entra apenas fora de produção e marca o resultado.
 */
class ChainValidator
{
    public const ERRORS = [
        2 => 'não foi possível obter o certificado da AC emissora',
        3 => 'não foi possível obter a LCR (lista de certificados revogados)',
        9 => 'certificado ainda não é válido',
        10 => 'certificado expirado',
        11 => 'a LCR ainda não é válida',
        12 => 'a LCR está vencida',
        18 => 'certificado autoassinado, fora das raízes da ICP-Brasil',
        19 => 'cadeia termina em uma raiz fora das raízes oficiais da ICP-Brasil',
        20 => 'não foi possível chegar a uma raiz oficial da ICP-Brasil',
        21 => 'a cadeia está incompleta',
        23 => 'certificado revogado',
        24 => 'certificado de AC inválido na cadeia',
        26 => 'finalidade do certificado não permitida',
        28 => 'certificado recusado',
    ];

    /** Códigos do OpenSSL para LCR ausente, ainda não válida e vencida: a revogação não foi confirmada, nem negada. */
    protected const STALE_CRL = [3, 11, 12];

    public function __construct(protected OpenSsl $openssl, protected CertificateInspector $inspector) {}

    public static function devTrustAllowed(): bool
    {
        return ! app()->environment('production');
    }

    /** @return array<string, array{der: string, dev: bool}> impressão SHA-256 => raiz */
    public function anchors(): array
    {
        $out = [];
        $dirs = [[config('proofs.seal.roots_dir'), false]];
        if (self::devTrustAllowed()) {
            $dirs[] = [config('proofs.seal.dev_roots_dir'), true];
        }
        foreach ($dirs as [$dir, $dev]) {
            foreach (glob(rtrim((string) $dir, '/').'/*.{crt,cer,pem,der}', GLOB_BRACE) ?: [] as $file) {
                $raw = (string) file_get_contents($file);
                foreach (str_contains($raw, '-----BEGIN') ? Der::pemBlocks($raw) : [$raw] as $der) {
                    if (@openssl_x509_parse(Der::derToPem($der))) {
                        $out[hash('sha256', $der)] = ['der' => $der, 'dev' => $dev];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $pool  certificados DER disponíveis (cadeia do PFX ou do CMS)
     * @param  bool  $fetchIssuers  buscar intermediárias ausentes pelo AIA. Desligado na verificação de arquivos de
     *                              terceiros (página pública): os endereços viriam de um certificado escolhido por quem enviou o arquivo.
     * @return array{ok: bool, error: string|null, transient: bool, chain: list<array{subject: string, fingerprint: string}>,
     *   root: string|null, development: bool, revocation: string, revocation_error: string|null, intermediates: list<string>}
     *   transient: a AC não respondeu ou ainda não publicou a LCR nova; vale tentar de novo
     */
    public function validate(string $leaf, array $pool = [], bool $checkRevocation = true, ?int $atTime = null, bool $fetchIssuers = true): array
    {
        $anchors = $this->anchors();
        $result = ['ok' => false, 'error' => null, 'transient' => false, 'chain' => [], 'root' => null, 'development' => false, 'revocation' => 'not_checked', 'revocation_error' => null, 'intermediates' => []];
        if (! $anchors) {
            $result['error'] = 'Raízes da ICP-Brasil ausentes no servidor (resources/certs/icp-brasil).';

            return $result;
        }

        // Monta a cadeia: emissor de cada certificado entre o PFX, as raízes ou o AIA.
        $chain = [$leaf];
        $pool = array_values(array_filter($pool, fn ($d) => ! isset($anchors[hash('sha256', $d)])));
        $root = null;
        $unreachable = null;
        $current = $this->inspector->inspect($leaf);
        for ($depth = 0; $depth < 8; $depth++) {
            foreach ($anchors as $fp => $a) {
                if ($this->issuedBy($current, $a['der'])) {
                    $root = $a + ['fp' => $fp];
                    break 2;
                }
            }
            if ($current['self_signed']) {
                break;
            }
            $issuer = null;
            foreach ($pool as $cand) {
                if ($this->issuedBy($current, $cand)) {
                    $issuer = $cand;
                    break;
                }
            }
            if (! $issuer && $fetchIssuers) {
                foreach ($current['ca_issuers'] as $url) {
                    $found = $this->fetchCertificates($url);
                    $unreachable = $found === null ? $url : $unreachable;
                    foreach ($found ?? [] as $cand) {
                        if ($this->issuedBy($current, $cand)) {
                            $issuer = $cand;
                            break 2;
                        }
                    }
                }
            }
            if (! $issuer || in_array($issuer, $chain, true)) {
                break;
            }
            $chain[] = $issuer;
            $current = $this->inspector->inspect($issuer);
        }
        $intermediates = array_slice($chain, 1);
        $result['intermediates'] = $intermediates;
        foreach ($chain as $der) {
            $i = $this->inspector->inspect($der);
            $result['chain'][] = ['subject' => (string) ($i['subject']['commonName'] ?? $i['subject_name']), 'fingerprint' => $i['fingerprint']];
        }
        if (! $root) {
            $result['transient'] = $unreachable !== null;
            $result['error'] = $unreachable
                ? "Não foi possível baixar o certificado da AC emissora ({$unreachable})."
                : 'A cadeia do certificado não chega a uma raiz oficial da ICP-Brasil.';

            return $result;
        }
        $rootInfo = $this->inspector->inspect($root['der']);
        $result['chain'][] = ['subject' => (string) ($rootInfo['subject']['commonName'] ?? $rootInfo['subject_name']), 'fingerprint' => $root['fp']];
        $result['root'] = (string) ($rootInfo['subject']['commonName'] ?? $rootInfo['subject_name']);
        $result['development'] = $root['dev'];

        // LCR de cada nível abaixo da raiz (folha e intermediárias).
        $crls = $checkRevocation ? $this->crls($chain) : [];
        [$code, $level, $reason] = is_string($crls) ? [null, null, null] : $this->verify($leaf, $intermediates, $root['der'], $crls, $atTime);
        if (in_array($code, self::STALE_CRL, true)) {
            // A LCR guardada em cache venceu: a AC já pode ter publicado a seguinte.
            $crls = $this->crls($chain, fresh: true);
            [$code, $level, $reason] = is_string($crls) ? [null, null, null] : $this->verify($leaf, $intermediates, $root['der'], $crls, $atTime);
        }
        if (is_string($crls) || in_array($code, self::STALE_CRL, true)) {
            $result['transient'] = true;
            $result['revocation'] = 'unknown';
            $result['revocation_error'] = is_string($crls) ? $crls : ucfirst(self::ERRORS[$code]).' (nível '.$level.'). A AC ainda não publicou a lista atual.';
            $result['error'] = 'Situação de revogação não confirmada: '.$result['revocation_error'];

            return $result;
        }
        if ($code === 0) {
            $result['ok'] = true;
            $result['revocation'] = $checkRevocation ? 'good' : 'not_checked';

            return $result;
        }
        if ($code === 23) {
            $result['revocation'] = 'revoked';
        }
        $result['error'] = 'Cadeia recusada: '.$reason.($level !== null ? ' (nível '.$level.')' : '').'.';

        return $result;
    }

    /**
     * LCR de cada certificado da cadeia, em DER, ou o motivo de não ter alguma.
     *
     * @param  list<string>  $chain
     * @return list<string>|string
     */
    protected function crls(array $chain, bool $fresh = false): array|string
    {
        $crls = [];
        foreach ($chain as $der) {
            $i = $this->inspector->inspect($der);
            $crl = null;
            foreach ($i['crl_urls'] as $url) {
                if ($crl = $this->fetchCrl($url, $fresh)) {
                    break;
                }
            }
            if (! $crl) {
                return $i['crl_urls']
                    ? 'Não foi possível baixar a LCR de '.($i['subject']['commonName'] ?? 'um certificado da cadeia').' ('.implode(', ', $i['crl_urls']).').'
                    : 'O certificado '.($i['subject']['commonName'] ?? '').' não informa onde está a LCR.';
            }
            $crls[] = $crl;
        }

        return $crls;
    }

    /**
     * `openssl verify` da folha até a raiz, com as LCRs quando há.
     *
     * @param  list<string>  $intermediates
     * @param  list<string>  $crls
     * @return array{0: int|null, 1: string|null, 2: string} código do OpenSSL (0 = válida), nível da cadeia e motivo
     */
    protected function verify(string $leaf, array $intermediates, string $root, array $crls, ?int $atTime): array
    {
        $res = $this->openssl->withTempDir(function (string $dir) use ($leaf, $intermediates, $root, $crls, $atTime) {
            file_put_contents("{$dir}/leaf.pem", Der::derToPem($leaf));
            file_put_contents("{$dir}/anchor.pem", Der::derToPem($root));
            $args = ['verify', '-CAfile', "{$dir}/anchor.pem", '-purpose', 'any'];
            if ($intermediates) {
                file_put_contents("{$dir}/chain.pem", implode('', array_map(fn ($d) => Der::derToPem($d), $intermediates)));
                array_push($args, '-untrusted', "{$dir}/chain.pem");
            }
            if ($crls) {
                file_put_contents("{$dir}/crls.pem", implode('', array_map(fn ($d) => Der::derToPem($d, 'X509 CRL'), $crls)));
                array_push($args, '-crl_check_all', '-CRLfile', "{$dir}/crls.pem");
            }
            if ($atTime) {
                array_push($args, '-attime', (string) $atTime);
            }
            $args[] = "{$dir}/leaf.pem";

            return $this->openssl->run($args);
        });
        $out = $res['stdout'].$res['stderr'];
        if ($res['code'] === 0 && str_contains($out, ': OK')) {
            return [0, null, ''];
        }
        $code = preg_match('/error (\d+) at (\d+) depth/', $out, $m) ? (int) $m[1] : null;

        return [$code, $m[2] ?? null, self::ERRORS[$code] ?? OpenSsl::reason($out)];
    }

    /** O certificado $child foi emitido por $issuer (nome e assinatura conferidos). */
    protected function issuedBy(array $child, string $issuer): bool
    {
        $i = $this->inspector->inspect($issuer);
        if ($i['subject_raw'] !== $child['issuer_raw']) {
            return false;
        }
        $key = @openssl_pkey_get_public(Der::derToPem($issuer));

        return $key && openssl_x509_verify(Der::derToPem($child['der']), $key) === 1;
    }

    /** Certificados de um endereço AIA (DER, PEM ou PKCS#7); null quando ele não responde. @return list<string>|null */
    protected function fetchCertificates(string $url): ?array
    {
        $body = $this->fetch($url, 'aia');
        if ($body === null) {
            return null;
        }
        if (str_contains($body, '-----BEGIN CERTIFICATE-----')) {
            return Der::pemBlocks($body);
        }
        if (@openssl_x509_parse(Der::derToPem($body))) {
            return [$body];
        }
        $res = $this->openssl->run(['pkcs7', '-inform', str_contains($body, '-----BEGIN PKCS7') ? 'PEM' : 'DER', '-print_certs'], $body);

        return $res['code'] === 0 ? Der::pemBlocks($res['stdout']) : [];
    }

    protected function fetchCrl(string $url, bool $fresh = false): ?string
    {
        $body = $this->fetch($url, 'crl', $fresh);
        if ($body === null) {
            return null;
        }
        $der = self::crlDer($body);
        try {
            Der::parse($der);
        } catch (\Throwable) {
            return null;
        }

        return $der;
    }

    protected static function crlDer(string $body): string
    {
        return str_contains($body, '-----BEGIN X509 CRL-----') ? (Der::pemBlocks($body, 'X509 CRL')[0] ?? '') : $body;
    }

    /**
     * As datas da LCR: a emissão e, quando ela diz, o vencimento (nextUpdate).
     *
     * @return list<int>|null null quando não é uma LCR (uma página de manutenção que responde 200, por exemplo)
     */
    protected static function crlDates(string $body): ?array
    {
        try {
            $fields = Der::children(Der::children(Der::parse(self::crlDer($body))['content'])[0]['content']);
            $dates = array_filter($fields, fn (array $f) => in_array($f['tag'], [0x17, 0x18], true));

            return array_map(fn (array $f) => (int) \DateTimeImmutable::createFromFormat($f['tag'] === 0x17 ? 'ymdHis\Z' : 'YmdHis\Z', $f['content'], new \DateTimeZone('UTC'))->getTimestamp(), array_values($dates)) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function fetch(string $url, string $kind, bool $fresh = false): ?string
    {
        if (! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $key = "proofs:seal:{$kind}:".hash('sha256', $url);
        $cached = $fresh ? null : Cache::get($key);
        if (is_string($cached)) {
            return base64_decode($cached);
        }
        $body = $this->download($url);
        if ($kind !== 'crl') {
            $body === null || Cache::put($key, base64_encode($body), 60 * 1440);

            return $body;
        }
        $dates = $body === null ? null : self::crlDates($body);
        if ($dates === null) {
            // A última LCR baixada vale até o vencimento dela, e a autoridade fora do ar não deixa o documento sem selo. Por
            // alguns minutos, o próximo selo nem tenta de novo.
            $last = Cache::get("{$key}:last");
            is_string($last) && Cache::put($key, $last, 300);

            return is_string($last) ? base64_decode($last) : null;
        }
        $left = ($dates[1] ?? null) === null ? null : $dates[1] - time();
        $seconds = 60 * (int) config('proofs.seal.crl_cache_minutes', 60);
        if (($seconds = $left === null ? $seconds : min($seconds, $left)) > 0) {
            Cache::put($key, base64_encode($body), $seconds);
            $left && Cache::put("{$key}:last", base64_encode($body), $left);
        }

        return $body;
    }

    protected function download(string $url): ?string
    {
        try {
            $res = Http::timeout(max(1, (int) config('proofs.seal.http_timeout', 15)))->connectTimeout(5)->get($url);
        } catch (\Throwable) {
            return null;
        }

        return $res->successful() && $res->body() !== '' && strlen($res->body()) <= 20 * 1024 * 1024 ? $res->body() : null;
    }
}
