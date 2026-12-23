<?php

namespace App\Services\Proofs\Seal;

use App\Services\Proofs\OpenSsl;
use App\Support\Der;

/**
 * Confere o selo PAdES de um PDF: integridade (resumo e assinatura do CMS sobre o ByteRange), cobertura do
 * arquivo inteiro (nada acrescentado depois do selo), atributos CAdES (signing-certificate-v2 da folha) e
 * cadeia do signatário até uma raiz oficial da ICP-Brasil na data declarada do selo.
 */
class PadesVerifier
{
    /** Certificados do CMS considerados para montar a cadeia (folha à parte). */
    public const MAX_POOL = 16;

    /** Bytes gravados por vez ao conferir a integridade. */
    protected const CHUNK = 4 * 1024 * 1024;

    public function __construct(protected OpenSsl $openssl, protected CertificateInspector $inspector, protected ChainValidator $chains) {}

    /**
     * @return array{signed: bool, valid: bool, integrity: bool, covers_whole_file: bool, chain: bool, profile: bool,
     *   development: bool, signer: array|null, signed_at: string|null, sub_filter: string|null, errors: list<string>}
     */
    public function verify(string $pdf, bool $checkRevocation = false): array
    {
        $r = ['signed' => false, 'valid' => false, 'integrity' => false, 'covers_whole_file' => false, 'chain' => false, 'profile' => false, 'development' => false, 'signer' => null, 'signed_at' => null, 'sub_filter' => null, 'errors' => []];
        if (! preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            $r['errors'][] = 'O arquivo não tem selo (assinatura digital).';

            return $r;
        }
        $r['signed'] = true;
        $last = end($all);
        [$b0, $b1, $b2, $b3] = [(int) $last[1][0], (int) $last[2][0], (int) $last[3][0], (int) $last[4][0]];
        $len = strlen($pdf);
        if ($b0 !== 0 || $b1 <= 0 || $b2 <= $b1 || $b2 > $len || ($pdf[$b1] ?? '') !== '<' || ($pdf[$b2 - 1] ?? '') !== '>') {
            $r['errors'][] = 'Intervalo assinado (ByteRange) inconsistente: o arquivo foi alterado.';

            return $r;
        }
        $r['covers_whole_file'] = $b2 + $b3 === $len;
        if (! $r['covers_whole_file']) {
            $r['errors'][] = $b2 + $b3 < $len ? 'O arquivo recebeu alterações depois do selo.' : 'Intervalo assinado maior que o arquivo: o arquivo foi alterado.';
        }
        $dictStart = strrpos($pdf, '<<', $b1 - 2 - $len);
        $dict = $dictStart !== false ? substr($pdf, $dictStart, $b1 - $dictStart) : '';
        $r['sub_filter'] = preg_match('/\/SubFilter\s*\/([A-Za-z0-9.]+)/', $dict, $sf) ? $sf[1] : null;
        $r['signed_at'] = preg_match('/\/M\s*\(D:(\d{14})([+\-Z])?(\d{2})?\'?(\d{2})?\'?\)/', substr($pdf, $dictStart ?: 0, $b2 - ($dictStart ?: 0) + 400), $mm)
            ? self::pdfDate($mm)
            : null;

        $cmsHex = substr($pdf, $b1 + 1, $b2 - $b1 - 2);
        $cmsBin = ctype_xdigit($cmsHex) ? (string) hex2bin($cmsHex) : '';
        try {
            $cms = Der::read($cmsBin)['raw'];
        } catch (\Throwable) {
            $r['errors'][] = 'Conteúdo da assinatura ilegível.';

            return $r;
        }
        // 1) Integridade: assinatura e resumo, sem confiar em cadeia nenhuma.
        $integrity = $this->openssl->withTempDir(function (string $dir) use ($cms, $pdf, $b1, $b2, $b3) {
            file_put_contents("{$dir}/sig.der", $cms);
            // O conteúdo assinado vai em partes: um documento de dezenas de MB não é copiado inteiro na memória.
            $data = fopen("{$dir}/data.bin", 'wb');
            foreach ([[0, $b1], [$b2, $b3]] as [$from, $length]) {
                for ($i = 0; $i < $length; $i += self::CHUNK) {
                    fwrite($data, substr($pdf, $from + $i, min(self::CHUNK, $length - $i)));
                }
            }
            fclose($data);
            $res = $this->openssl->run(['cms', '-verify', '-binary', '-inform', 'DER', '-in', "{$dir}/sig.der", '-content', "{$dir}/data.bin", '-noverify', '-signer', "{$dir}/signer.pem", '-out', "{$dir}/out.bin"]);

            return $res + ['signer' => is_file("{$dir}/signer.pem") ? (string) file_get_contents("{$dir}/signer.pem") : null];
        });
        $r['integrity'] = $integrity['code'] === 0;
        if (! $r['integrity']) {
            $r['errors'][] = 'O conteúdo assinado não confere com o selo: o arquivo foi alterado.';
        }
        $signerDer = $integrity['signer'] ? (Der::pemBlocks($integrity['signer'])[0] ?? null) : null;
        $pool = $this->certificates($cms);
        $signerDer ??= $pool[0] ?? null;
        if (! $signerDer) {
            $r['errors'][] = 'O selo não traz o certificado do signatário.';

            return $r;
        }
        $leaf = $this->inspector->inspect($signerDer);
        $r['signer'] = ['subject_name' => $leaf['subject_name'], 'cnpj' => $leaf['cnpj'], 'issuer_name' => $leaf['issuer_name'], 'serial_hex' => $leaf['serial_hex'], 'fingerprint' => $leaf['fingerprint'], 'not_before' => $leaf['not_before']->format(DATE_ATOM), 'not_after' => $leaf['not_after']->format(DATE_ATOM), 'policy_oids' => $leaf['policy_oids']];

        // 2) Perfil PAdES/CAdES: SubFilter, signing-certificate-v2 da folha e sem signing-time.
        $attrs = $this->signedAttributes($cms);
        $essOk = isset($attrs[Der::OID_SIGNING_CERT_V2]) && str_contains($attrs[Der::OID_SIGNING_CERT_V2], hash('sha256', $signerDer, true));
        $r['profile'] = $r['sub_filter'] === 'ETSI.CAdES.detached' && $essOk && ! isset($attrs[Der::OID_SIGNING_TIME]);
        if (! $r['profile']) {
            $r['errors'][] = 'O selo não segue o perfil PAdES esperado (ETSI.CAdES.detached com signing-certificate-v2).';
        }

        // 3) Cadeia até a raiz oficial na data declarada do selo, só com os certificados do próprio CMS (o selo do
        // ODSign leva as intermediárias): nada de AIA, cujos endereços viriam do arquivo enviado na página pública
        // (requisições a endereços internos escolhidos por terceiros). Poucos certificados bastam para uma cadeia.
        $at = $r['signed_at'] ? strtotime($r['signed_at']) : null;
        $others = array_slice(array_values(array_filter($pool, fn ($d) => $d !== $signerDer)), 0, self::MAX_POOL);
        $chain = $this->chains->validate($signerDer, $others, $checkRevocation, $at ?: null, false);
        $r['chain'] = $chain['ok'];
        $r['development'] = $chain['development'];
        $r['chain_path'] = $chain['chain'];
        if (! $chain['ok']) {
            $r['errors'][] = (string) $chain['error'];
        }
        $r['valid'] = $r['integrity'] && $r['covers_whole_file'] && $r['profile'] && $r['chain'];

        return $r;
    }

    /** Certificados do SignedData (folha primeiro quando houver só um). @return list<string> */
    protected function certificates(string $cms): array
    {
        try {
            $sd = Der::children(Der::children(Der::children(Der::parse($cms)['content'])[1]['content'])[0]['content']);
            foreach ($sd as $n) {
                if ($n['tag'] === 0xA0) {
                    return array_map(fn ($c) => $c['raw'], Der::children($n['content']));
                }
            }
        } catch (\Throwable) {
        }

        return [];
    }

    /** @return array<string, string> OID => valores (DER) dos atributos assinados */
    protected function signedAttributes(string $cms): array
    {
        try {
            $sd = Der::children(Der::children(Der::children(Der::parse($cms)['content'])[1]['content'])[0]['content']);
            $signerInfo = Der::children(end($sd)['content'])[0];
            foreach (Der::children($signerInfo['content']) as $n) {
                if ($n['tag'] === 0xA0) {
                    $out = [];
                    foreach (Der::children($n['content']) as $attr) {
                        [$oid, $values] = Der::children($attr['content']);
                        $out[Der::decodeOid($oid['content'])] = $values['content'];
                    }

                    return $out;
                }
            }
        } catch (\Throwable) {
        }

        return [];
    }

    protected static function pdfDate(array $m): string
    {
        $dt = \DateTimeImmutable::createFromFormat('YmdHis', $m[1], new \DateTimeZone('UTC'));
        if (($m[2] ?? 'Z') !== 'Z' && isset($m[3])) {
            $offset = ((int) $m[3] * 60 + (int) ($m[4] ?? 0)) * ($m[2] === '-' ? -1 : 1);
            $dt = $dt->modify(($offset >= 0 ? '-' : '+').abs($offset).' minutes');
        }

        return $dt->format(DATE_ATOM);
    }
}
