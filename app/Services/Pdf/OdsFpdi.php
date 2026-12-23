<?php

namespace App\Services\Pdf;

use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfHexString;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfNumeric;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\DataStructure\Rectangle;
use setasign\Fpdi\PdfReader\PageBoundaries;
use setasign\Fpdi\Tcpdf\Fpdi;

/**
 * FPDI/TCPDF sem o texto oculto "Powered by TCPDF" que a biblioteca injeta na última página e com os erros em exceção: o padrão
 * dela é encerrar o processo no meio, com a mensagem em inglês na tela.
 */
class OdsFpdi extends Fpdi
{
    /** Endereços que viram link no documento assinado. */
    protected const LINK = '~^(?:https?://|mailto:|tel:)\S~i';

    /** Endereço de site escrito sem o http, que os leitores abrem assim mesmo. */
    protected const BARE = '~^www\.[^\s.]+\.\S~i';

    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->tcpdflink = false;
        // Uma fonte embutida inteira traz a largura de mais de 50 mil letras, o limite do FPDI para uma lista.
        PdfParser::$maxNestedObjectsCount = 1_000_000;
    }

    public function Error($msg): never
    {
        throw new \Exception('TCPDF: '.$msg);
    }

    public function importPage($pageNumber, $box = PageBoundaries::CROP_BOX, $groupXObject = true, $importExternalLinks = false)
    {
        $id = parent::importPage($pageNumber, $box, $groupXObject);
        if ($importExternalLinks) {
            $this->importedPages[$id]['externalLinks'] = $this->links((int) $pageNumber, $id);
        }

        return $id;
    }

    /**
     * Links da página para fora. De cada um, só o lugar, o endereço e o contorno: o FPDI copiaria o resto do que o arquivo traz
     * sobre ele, que pode apontar para o documento inteiro, e a TCPDF lê "%", "*" e "#" no começo do endereço como arquivo
     * embutido, script e destino interno, em vez de link. O que não é endereço de site, e-mail ou telefone fica só com o texto.
     *
     * @return list<array{rect: Rectangle, quadPoints: array<never>, uri: string, pdfObject: PdfDictionary}>
     */
    protected function links(int $number, string $id): array
    {
        $reader = $this->getPdfReader($this->currentReaderId);
        $get = function (mixed $from, string|int $key) use ($reader): ?PdfType {
            try {
                $value = PdfType::resolve($from instanceof PdfDictionary || $from instanceof PdfArray ? $from->value[$key] ?? new PdfNull : new PdfNull, $reader->getParser());
            } catch (\Exception) {
                return null; // referência quebrada: como os leitores, ignora
            }

            return $value instanceof PdfNull ? null : $value;
        };
        $numbers = fn (?PdfType $list) => $list instanceof PdfArray ? array_map(fn (int $i) => ($n = $get($list, $i)) instanceof PdfNumeric ? (float) $n->value : null, array_keys(array_slice($list->value, 0, 4))) : [];
        $array = fn (array $values) => PdfArray::create(array_map(PdfNumeric::create(...), $values));
        $dash = fn (?PdfType $list) => ($sizes = $numbers($list)) && ! in_array(null, $sizes, true) ? $array($sizes) : null;
        // A mesma conta que põe a página girada ou recortada no lugar.
        $matrix = $this->importedPages[$id]['stream']->value->value['Matrix'] ?? null;
        [$a, $b, $c, $d, $e, $f] = $matrix instanceof PdfArray ? array_map(fn (PdfNumeric $n) => (float) $n->value, $matrix->value) : [1, 0, 0, 1, 0, 0];
        $annots = $get($reader->getPage($number)->getPageDictionary(), 'Annots');
        $links = [];
        foreach ($annots instanceof PdfArray ? array_keys($annots->value) : [] as $i) {
            $annot = $get($annots, $i);
            $action = $get($annot, 'A');
            $name = fn (?PdfType $value) => $value instanceof PdfName ? $value->value : null;
            if ($name($get($annot, 'Subtype')) !== 'Link' || $get($annot, 'Dest') || $name($get($action, 'S')) !== 'URI') {
                continue;
            }
            $uri = $get($action, 'URI');
            $uri = match (true) {
                $uri instanceof PdfString => PdfString::unescape($uri->value),
                $uri instanceof PdfHexString => (string) @hex2bin((string) preg_replace('/\s/', '', $uri->value)),
                default => '',
            };
            $uri = (string) preg_replace('/^(?:\s|%20)+|\s+$/i', '', $uri); // espaço digitado na frente do endereço
            $uri = preg_match(self::BARE, $uri) ? "http://{$uri}" : $uri;
            $rect = $numbers($get($annot, 'Rect'));
            if (! preg_match(self::LINK, $uri) || count($rect) !== 4 || in_array(null, $rect, true) || $rect[0] === $rect[2] || $rect[1] === $rect[3]) {
                continue;
            }
            [$x1, $y1, $x2, $y2] = $rect;
            [$border, $color, $style] = [$get($annot, 'Border'), $numbers($get($annot, 'C')), $get($annot, 'BS')];
            $line = array_slice($numbers($border), 0, 3); // cantos e espessura; o quarto item é o traço
            $width = $get($style, 'W');
            $links[] = [
                'rect' => new Rectangle($a * $x1 + $c * $y1 + $e, $b * $x1 + $d * $y1 + $f, $a * $x2 + $c * $y2 + $e, $b * $x2 + $d * $y2 + $f),
                'quadPoints' => [],
                'uri' => str_replace('&', '&amp;', $uri), // a TCPDF desfaz ao escrever
                'pdfObject' => PdfDictionary::create(array_filter([
                    'Border' => count($line) === 3 && ! in_array(null, $line, true) ? PdfArray::create(array_filter([...$array($line)->value, $dash($get($border, 3))])) : null,
                    'BS' => $style instanceof PdfDictionary ? PdfDictionary::create(array_filter([
                        'W' => $width instanceof PdfNumeric ? $width : PdfNumeric::create(1),
                        'S' => PdfName::create($name($get($style, 'S')) ?? 'S'), // a TCPDF só escreve os que o formato tem
                        'D' => $dash($get($style, 'D')),
                    ])) : null,
                    'C' => in_array(count($color), [1, 3, 4], true) && ! in_array(null, $color, true) ? $array($color) : null,
                ])),
            ];
        }

        return $links;
    }
}
