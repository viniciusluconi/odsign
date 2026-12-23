<?php

namespace App\Services\Proofs\Seal;

use App\Support\Der;

/**
 * Assinatura PAdES (ETSI EN 319 142, perfil baseline B-B: SubFilter ETSI.CAdES.detached, CMS SignedData
 * destacado com SHA-256, atributos assinados content-type, message-digest e signing-certificate-v2, sem
 * signing-time — a hora declarada vai em /M) acrescentada como atualização incremental: os bytes do PDF original
 * ficam intactos e a assinatura cobre o arquivo inteiro, exceto o próprio /Contents.
 */
class PadesSigner
{
    public function __construct(protected CertificateInspector $inspector) {}

    /**
     * @param  array{name?: string, reason?: string, location?: string, contact?: string}  $info
     * @param  list<string>  $extraSignedAttributes  atributos assinados adicionais já codificados (Attribute DER)
     */
    public function sign(string $pdf, SealCredential $credential, array $info = [], ?\DateTimeInterface $at = null, array $extraSignedAttributes = []): string
    {
        $doc = new PdfStructure($pdf);
        $root = $doc->trailerRef('Root') ?? throw new \UnexpectedValueException('PDF sem /Root.');
        $rootDict = $doc->objectDict($root[0]);
        if (PdfStructure::topLevelValue($rootDict, 'AcroForm')) {
            throw new \UnexpectedValueException('O PDF já tem formulário (AcroForm); o comprovante não deveria ter.');
        }
        $page = $doc->firstPage();
        $pageDict = $doc->objectDict($page);

        $size = max($doc->size(), max(array_keys($doc->offsets) ?: [0]) + 1);
        $sigNum = $size;
        $widgetNum = $size + 1;
        $formNum = $size + 2;
        $apNum = $size + 3;
        $newSize = $size + 4;
        $at = $at ? \DateTimeImmutable::createFromInterface($at) : new \DateTimeImmutable;
        $utc = $at->setTimezone(new \DateTimeZone('UTC'));

        $hexLen = 2 * (int) config('proofs.seal.signature_size', 24576);
        $byteRangePlaceholder = '[0 0000000000 0000000000 0000000000]';
        $objects = [];
        $objects[$sigNum] = '<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached /ByteRange '.$byteRangePlaceholder
            .' /Contents <'.str_repeat('0', $hexLen).'>'
            .' /M (D:'.$utc->format('YmdHis')."+00'00')"
            // DocMDP no próprio dicionário (formato recomendado pelo VALIDAR do ITI): P=2 permite só preencher e assinar.
            .' /Reference [<< /Type /SigRef /TransformMethod /DocMDP /TransformParams << /Type /TransformParams /P 2 /V /1.2 >> >>]'
            .(isset($info['name']) ? ' /Name '.self::text($info['name']) : '')
            .(isset($info['reason']) ? ' /Reason '.self::text($info['reason']) : '')
            .(isset($info['location']) ? ' /Location '.self::text($info['location']) : '')
            .(isset($info['contact']) ? ' /ContactInfo '.self::text($info['contact']) : '')
            .' >>';
        // Selo invisível, com aparência vazia (/AP) para leitores e validadores que a exigem em todo widget.
        $objects[$widgetNum] = "<< /Type /Annot /Subtype /Widget /FT /Sig /T (Selo ODSign) /V {$sigNum} 0 R /F 132 /Rect [0 0 0 0] /P {$page} 0 R /AP << /N {$apNum} 0 R >> >>";
        $objects[$apNum] = "<< /Type /XObject /Subtype /Form /BBox [0 0 0 0] /Length 0 >>\nstream\n\nendstream";
        $objects[$formNum] = "<< /Fields [{$widgetNum} 0 R] /SigFlags 3 >>";
        $objects[$root[0]] = self::addEntry($rootDict, "/AcroForm {$formNum} 0 R");

        $annots = PdfStructure::topLevelValue($pageDict, 'Annots');
        if (! $annots) {
            $objects[$page] = self::addEntry($pageDict, "/Annots [{$widgetNum} 0 R]");
        } else {
            $value = substr($pageDict, $annots[0], $annots[1] - $annots[0]);
            if (str_starts_with($value, '[')) {
                $objects[$page] = substr($pageDict, 0, $annots[0])."[{$widgetNum} 0 R ".substr($value, 1).substr($pageDict, $annots[1]);
            } elseif (preg_match('/^(\d+)\s+\d+\s+R/', $value, $m)) {
                $arr = trim($doc->objectBody((int) $m[1]));
                $objects[(int) $m[1]] = "[{$widgetNum} 0 R ".substr($arr, 1);
            }
        }

        // Atualização incremental montada à parte: o arquivo, que pode ter dezenas de MB, só é copiado uma vez, no fim.
        $length = strlen($pdf);
        $tail = str_ends_with($pdf, "\n") ? '' : "\n";
        ksort($objects);
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = $length + strlen($tail);
            $gen = $num === $root[0] ? $root[1] : 0;
            $tail .= "{$num} {$gen} obj\n{$body}\nendobj\n";
        }
        $xref = $length + strlen($tail);
        $tail .= "xref\n";
        $nums = array_keys($offsets);
        for ($i = 0, $n = count($nums); $i < $n;) {
            $j = $i;
            while ($j + 1 < $n && $nums[$j + 1] === $nums[$j] + 1) {
                $j++;
            }
            $tail .= $nums[$i].' '.($j - $i + 1)."\n";
            for ($k = $i; $k <= $j; $k++) {
                $gen = $nums[$k] === $root[0] ? $root[1] : 0;
                $tail .= sprintf("%010d %05d n\r\n", $offsets[$nums[$k]], $gen);
            }
            $i = $j + 1;
        }
        $id = PdfStructure::topLevelValue($doc->trailer, 'ID');
        $infoRef = $doc->trailerRef('Info');
        $tail .= "trailer\n<< /Size {$newSize} /Root {$root[0]} {$root[1]} R"
            .($infoRef ? " /Info {$infoRef[0]} {$infoRef[1]} R" : '')
            .($id ? ' /ID '.substr($doc->trailer, $id[0], $id[1] - $id[0]) : '')
            ." /Prev {$doc->startxref} >>\nstartxref\n{$xref}\n%%EOF\n";

        // ByteRange: tudo menos o valor hexadecimal de /Contents (incluindo os delimitadores < >).
        $sig = $offsets[$sigNum] - $length;
        $contents = strpos($tail, '/Contents <', $sig) + strlen('/Contents ');
        $a = $length + $contents;
        $b = $a + $hexLen + 2;
        $c = $length + strlen($tail) - $b;
        $range = str_pad("[0 {$a} {$b} {$c}]", strlen($byteRangePlaceholder));
        $tail = substr_replace($tail, $range, strpos($tail, $byteRangePlaceholder, $sig), strlen($byteRangePlaceholder));

        $digest = hash_init('sha256');
        hash_update($digest, $pdf);
        hash_update($digest, substr($tail, 0, $contents));
        hash_update($digest, substr($tail, $contents + $hexLen + 2));
        $cms = $this->cms(hash_final($digest, true), $credential, $extraSignedAttributes);
        $hex = bin2hex($cms);
        if (strlen($hex) > $hexLen) {
            throw new \RuntimeException('A assinatura não coube no espaço reservado do PDF.');
        }

        return $pdf.substr_replace($tail, str_pad($hex, $hexLen, '0'), $contents + 1, $hexLen);
    }

    /** CMS SignedData destacado (CAdES-BES / PAdES B-B). */
    public function cms(string $digest, SealCredential $credential, array $extraSignedAttributes = []): string
    {
        $leaf = $this->inspector->inspect($credential->certificate);
        $essCertId = Der::seq(
            Der::octet(hash('sha256', $leaf['der'], true)),
            Der::seq(Der::seq(Der::tlv(0xA4, $leaf['issuer_raw'])), $leaf['serial_raw']),
        );
        $attrs = [
            Der::seq(Der::oid(Der::OID_CONTENT_TYPE), Der::set(Der::oid(Der::OID_DATA))),
            Der::seq(Der::oid(Der::OID_MESSAGE_DIGEST), Der::set(Der::octet($digest))),
            Der::seq(Der::oid(Der::OID_SIGNING_CERT_V2), Der::set(Der::seq(Der::seq($essCertId)))),
            ...$extraSignedAttributes,
        ];
        $signedAttrs = Der::set(...$attrs);
        $signature = $credential->sign($signedAttrs);
        $sigAlg = $credential->keyType() === OPENSSL_KEYTYPE_EC ? Der::algorithm(Der::OID_ECDSA_SHA256, false) : Der::algorithm(Der::OID_SHA256_RSA);

        $signerInfo = Der::seq(
            Der::int(1),
            Der::seq($leaf['issuer_raw'], $leaf['serial_raw']),
            Der::algorithm(Der::OID_SHA256, false),
            Der::implicit(0, $signedAttrs),
            $sigAlg,
            Der::octet($signature),
        );
        $certs = [$credential->certificate];
        foreach ($credential->chain as $der) {
            if (! $this->inspector->inspect($der)['self_signed']) {
                $certs[] = $der;
            }
        }
        $signedData = Der::seq(
            Der::int(1),
            Der::set(Der::algorithm(Der::OID_SHA256, false)),
            Der::seq(Der::oid(Der::OID_DATA)),
            Der::tlv(0xA0, implode('', array_unique($certs))),
            Der::set($signerInfo),
        );

        return Der::seq(Der::oid(Der::OID_SIGNED_DATA), Der::explicit(0, $signedData));
    }

    /** Texto PDF em UTF-16BE com BOM (acentos preservados). */
    public static function text(string $s): string
    {
        return '<FEFF'.strtoupper(bin2hex((string) mb_convert_encoding($s, 'UTF-16BE', 'UTF-8'))).'>';
    }

    protected static function addEntry(string $dict, string $entry): string
    {
        return substr($dict, 0, -2).' '.$entry.' >>';
    }
}
