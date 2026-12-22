<?php

namespace Tests\Support;

/**
 * PDF de teste escrito à mão, para as páginas terem exatamente o que se quer conferir: campos, anotações, camadas, folhas
 * giradas ou recortadas. Só dados fictícios.
 */
final class SamplePdf
{
    /** @var array<int, string> */
    private array $objects = [1 => '', 2 => ''];

    /** @var list<int> */
    private array $pages = [];

    /** @var array<string, string> entradas a mais do catálogo */
    public array $catalog = [];

    public readonly int $font;

    public function __construct()
    {
        $this->font = $this->add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
    }

    public function add(string $body): int
    {
        $this->objects[] = $body;

        return array_key_last($this->objects);
    }

    public function stream(string $data, string $dict = ''): int
    {
        return $this->add("<< {$dict} /Length ".strlen($data)." >>\nstream\n{$data}\nendstream");
    }

    /** Aparência de uma anotação (desenho de $w × $h). */
    public function drawing(string $ops, float $w, float $h): int
    {
        return $this->stream($ops, "/Type /XObject /Subtype /Form /BBox [0 0 {$w} {$h}] /Resources << /Font << /F1 {$this->font} 0 R >> >>");
    }

    /**
     * @param  string|list<int>  $content  operadores da página ou os números dos fluxos dela
     * @param  list<string|int>  $annots  dicionários (diretos na página) ou números de objetos
     * @param  string  $extra  entradas a mais da página (/Rotate, /CropBox…)
     */
    public function page(string|array $content, float $w = 595.28, float $h = 841.89, array $annots = [], string $extra = '', string $resources = ''): self
    {
        $streams = is_array($content) ? $content : [$this->stream($content)];
        $contents = count($streams) === 1 ? "{$streams[0]} 0 R" : '['.implode(' ', array_map(fn ($n) => "{$n} 0 R", $streams)).']';
        $list = $annots ? '/Annots ['.implode(' ', array_map(fn ($a) => is_int($a) ? "{$a} 0 R" : $a, $annots)).']' : '';
        $box = str_contains($extra, '/MediaBox') ? '' : "/MediaBox [0 0 {$w} {$h}]";
        $this->pages[] = $this->add("<< /Type /Page /Parent 2 0 R {$box} /Resources << /Font << /F1 {$this->font} 0 R >> {$resources} >> /Contents {$contents} {$list} {$extra} >>");

        return $this;
    }

    /** Página de contrato: título e cláusulas até o pé, com a margem dada, e o que vier em $more. */
    public static function contract(float $w = 595.28, float $h = 841.89, float $margin = 71, string $more = '', float $size = 10): string
    {
        $ops = self::text($margin, $h - $margin, 'CONTRATO DE PRESTAÇÃO DE SERVIÇOS', $size * 1.2);
        for ($y = $h - $margin - $size * 2, $n = 1; $y > $margin; $y -= $size * 1.5, $n++) {
            $ops .= self::text($margin, $y, mb_substr("Cláusula {$n}ª. As partes ajustam o objeto, o preço e o prazo deste contrato, na forma da lei civil e deste ajuste.", 0, max(3, (int) (($w - 2 * $margin) / ($size * .47)))), $size);
        }

        return $ops.$more;
    }

    public static function text(float $x, float $y, string $text, float $size = 10): string
    {
        return "BT /F1 {$size} Tf {$x} {$y} Td (".addcslashes((string) mb_convert_encoding($text, 'Windows-1252', 'UTF-8'), '()\\').") Tj ET\n";
    }

    /** Texto em UTF-16, como os programas gravam os valores com acentos. */
    public static function string(string $text): string
    {
        return '<FEFF'.bin2hex((string) mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')).'>';
    }

    public function bytes(): string
    {
        $this->objects[1] = '<< /Type /Catalog /Pages 2 0 R '.implode(' ', array_map(fn ($k, $v) => "/{$k} {$v}", array_keys($this->catalog), $this->catalog)).' >>';
        $this->objects[2] = '<< /Type /Pages /Count '.count($this->pages).' /Kids ['.implode(' ', array_map(fn ($n) => "{$n} 0 R", $this->pages)).'] >>';
        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $table = "0000000000 65535 f \n";
        ksort($this->objects);
        foreach ($this->objects as $n => $body) {
            $table .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= "{$n} 0 obj\n{$body}\nendobj\n";
        }
        $size = count($this->objects) + 1;
        $start = strlen($pdf);

        return $pdf."xref\n0 {$size}\n{$table}trailer\n<< /Size {$size} /Root 1 0 R >>\nstartxref\n{$start}\n%%EOF\n";
    }
}
