<?php

namespace App\Services\Pdf;

use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfParser\Type\PdfArray;
use setasign\Fpdi\PdfParser\Type\PdfBoolean;
use setasign\Fpdi\PdfParser\Type\PdfDictionary;
use setasign\Fpdi\PdfParser\Type\PdfHexString;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObject;
use setasign\Fpdi\PdfParser\Type\PdfIndirectObjectReference;
use setasign\Fpdi\PdfParser\Type\PdfName;
use setasign\Fpdi\PdfParser\Type\PdfNull;
use setasign\Fpdi\PdfParser\Type\PdfNumeric;
use setasign\Fpdi\PdfParser\Type\PdfStream;
use setasign\Fpdi\PdfParser\Type\PdfString;
use setasign\Fpdi\PdfParser\Type\PdfToken;
use setasign\Fpdi\PdfParser\Type\PdfType;
use setasign\Fpdi\PdfReader\PdfReader;

/**
 * O que os leitores de PDF desenham por cima da página: campos de formulário preenchidos, textos, marcações, carimbos e
 * desenhos (anotações), e as camadas desligadas, que eles escondem. O documento assinado é montado com o conteúdo de cada
 * página, sem as anotações: sem juntá-las à página antes (PdfService::prepare), um valor preenchido num campo sumia do
 * documento final, embora quem assina o visse na tela (22/12/2026).
 *
 * O qpdf junta à página a aparência que cada anotação traz. A que falta (campo preenchido por programa que deixa o desenho
 * para o leitor, marcação sem aparência) é escrita aqui antes, numa atualização incremental do arquivo: a que o qpdf gera
 * corta o texto de várias linhas e perde o alinhamento. Nenhum byte do conteúdo original muda.
 */
class PageAnnotations
{
    /** Marcações que os leitores desenham mesmo sem aparência. */
    protected const MARKUP = ['FreeText', 'Highlight', 'Underline', 'StrikeOut', 'Squiggly', 'Square', 'Circle', 'Line', 'PolyLine', 'Polygon', 'Ink'];

    /** Tudo o que um PDF pode trazer por cima da página, fora os links e os campos. */
    public const TYPES = [...self::MARKUP, 'Text', 'Popup', 'Stamp', 'Caret', 'FileAttachment', 'Redact', 'Sound', 'Movie', 'Screen', 'RichMedia', 'Watermark', '3D'];

    /** Sem desenho a juntar à página, ficam no arquivo: links e campos em branco. O resto sai (comentários, anexos, sons), e o oculto também. */
    protected const KEPT = ['Link', 'Widget'];

    /** Bits de /F que tiram a anotação da tela: oculta e só para impressão. */
    protected const HIDDEN = 2 | 32;

    /** O bit "invisível" só esconde um tipo que o leitor não conhece; nestes, a tela o ignora. */
    protected const INVISIBLE = 1;

    protected const KNOWN = [...self::MARKUP, ...self::KEPT, 'Text', 'Stamp', 'Caret', 'FileAttachment', 'Sound', 'Screen', 'RichMedia'];

    /** Arquivo embutido, no PDF que o qpdf escreveu: a ligação para o conteúdo dele (/EF) e as listas de quem o cita (/AF). */
    public const EMBEDDED = '~/EF (?:<<[^<>]*>>|\d+ \d+ R)|/AF (?:\[ ?(?:\d+ \d+ R ?)+\]|\d+ \d+ R)~';

    protected const MULTILINE = 1 << 12;

    protected const PASSWORD = 1 << 13;

    protected const RADIO = 1 << 15;

    protected const PUSH_BUTTON = 1 << 16;

    protected const COMB = 1 << 24;

    /** Respiro do texto dentro do campo, em pontos. */
    protected const PAD = 2.0;

    /** Bytes de 0x80 a 0x9F e o 0xA0 da PDFDocEncoding que não são os do Latin-1. */
    protected const PDF_DOC = ["\x80" => '•', "\x81" => '†', "\x82" => '‡', "\x83" => '…', "\x84" => '—', "\x85" => '–', "\x86" => 'ƒ', "\x87" => '⁄', "\x88" => '‹', "\x89" => '›', "\x8A" => '−', "\x8B" => '‰', "\x8C" => '„', "\x8D" => '“', "\x8E" => '”', "\x8F" => '‘', "\x90" => '’', "\x91" => '‚', "\x92" => '™', "\x93" => 'ﬁ', "\x94" => 'ﬂ', "\x95" => 'Ł', "\x96" => 'Œ', "\x97" => 'Š', "\x98" => 'Ÿ', "\x99" => 'Ž', "\x9A" => 'ı', "\x9B" => 'ł', "\x9C" => 'œ', "\x9D" => 'š', "\x9E" => 'ž', "\x9F" => '', "\xA0" => '€'];

    /** Há anotação visível a juntar à página. */
    public bool $visible = false;

    /** Há comentário, anexo ou outra anotação que a tela não mostra: não vai no arquivo que quem assina recebe. */
    public bool $notes = false;

    /** Há camada desligada: fica de fora do documento final, como na tela. */
    public bool $hiddenLayers = false;

    /** O conteúdo de alguma página usa uma compressão que o FPDI copia sem os parâmetros: a página sairia em branco. */
    public bool $recompress = false;

    /**
     * O que está no arquivo não pode aparecer inteiro na página: valor de campo com caractere que a fonte não desenha
     * (ideograma, emoji) ou formulário dinâmico do Adobe (XFA), que nos outros leitores só mostra um aviso.
     */
    public bool $incomplete = false;

    protected PdfParser $parser;

    protected PdfDictionary $catalog;

    protected ?PdfDictionary $form = null;

    /** O formulário manda o leitor desenhar os campos (as aparências guardadas podem estar velhas). */
    protected bool $regenerate = false;

    /** O arquivo tem camadas. */
    protected bool $layers = false;

    /** @var list<int> objetos das camadas desligadas */
    protected array $off = [];

    protected int $next = 1;

    /** @var array<int, string> número do objeto => texto do objeto novo ou regravado */
    protected array $objects = [];

    /** @var array<string, array{cw: array<int, int>, object: int|null}> */
    protected array $fonts = [];

    /**
     * Lê as anotações de um PDF já normalizado (xref clássica). Lança a exceção do FPDI quando o arquivo não pode ser lido.
     *
     * $asShown: só o que a tela de assinatura (pdf.js) mostrou do arquivo como ele foi guardado. Nos envelopes enviados antes
     * de 22/12/2026, o que ela não desenhava (campo e texto sem aparência nem /NeedAppearances) não pode surgir depois no
     * documento assinado.
     */
    public function __construct(protected string $path, protected bool $asShown = false)
    {
        $this->parser = new PdfParser(StreamReader::createByFile($path));
        $reader = new PdfReader($this->parser);
        $this->catalog = $this->parser->getCatalog();
        $trailer = $this->parser->getCrossReference()->getTrailer();
        $this->next = max(1, (int) $this->number($this->get($trailer, 'Size')));
        $form = $this->get($this->catalog, 'AcroForm');
        $this->form = $form instanceof PdfDictionary ? $form : null;
        $need = $this->form ? $this->get($this->form, 'NeedAppearances') : null;
        $this->regenerate = $need instanceof PdfBoolean && $need->value;
        $dynamic = $this->get($this->catalog, 'NeedsRendering');
        $this->incomplete = $dynamic instanceof PdfBoolean && $dynamic->value;
        $this->layers($trailer);
        $this->attachments($trailer);

        for ($i = 1, $count = $reader->getPageCount(); $i <= $count; $i++) {
            $page = $reader->getPage($i);
            $this->page($page->getPageObject(), $page->getPageDictionary());
        }
        if ($this->visible && $this->regenerate) {
            $form = clone $this->form;
            unset($form->value['NeedAppearances']);
            $this->replace($this->catalog, 'AcroForm', $form, $trailer->value['Root']);
        }
    }

    /** Há algo a acertar para a página importada ficar igual à da tela. */
    public function pending(): bool
    {
        return $this->visible || $this->notes || $this->hiddenLayers || $this->recompress;
    }

    /** O arquivo com as aparências que faltavam (o mesmo, quando não faltava nenhuma). */
    public function contents(): string
    {
        $pdf = (string) file_get_contents($this->path);
        if (! $this->objects || ! preg_match_all('/startxref\s+(\d+)/', $pdf, $m)) {
            return $this->withoutFiles($pdf);
        }
        ksort($this->objects);
        $pdf = rtrim($pdf)."\n";
        $table = '';
        foreach ($this->objects as $number => $body) {
            $table .= sprintf("%d 1\n%010d 00000 n \n", $number, strlen($pdf));
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }
        $trailer = clone $this->parser->getCrossReference()->getTrailer();
        $trailer->value['Size'] = PdfNumeric::create($this->next);
        $trailer->value['Prev'] = PdfNumeric::create((int) end($m[1]));
        $start = strlen($pdf);

        return $this->withoutFiles($pdf."xref\n{$table}trailer\n".$this->write($trailer)."\nstartxref\n{$start}\n%%EOF\n");
    }

    // ---------------------------------------------------------------- leitura das páginas

    protected function page(PdfIndirectObject $object, PdfDictionary $page): void
    {
        $contents = $this->get($page, 'Contents');
        $this->recompress = $this->recompress || ($contents instanceof PdfStream && isset($contents->value->value['DecodeParms']));
        $annots = $this->get($page, 'Annots');
        if (! $annots instanceof PdfArray) {
            return;
        }
        $list = clone $annots;
        $moved = false;
        foreach ($annots->value as $i => $entry) {
            $annot = $this->resolve($entry);
            if (! $annot instanceof PdfDictionary) {
                continue;
            }
            $type = $this->name($this->get($annot, 'Subtype'));
            $flags = (int) $this->number($this->get($annot, 'F'));
            // Oculta, numa camada desligada ou a janela de um comentário: não é conteúdo da página.
            $shown = $type !== 'Popup' && ! $this->inHiddenLayer($annot) && ! ($flags & (in_array($type, self::KNOWN, true) ? self::HIDDEN : self::HIDDEN | self::INVISIBLE));
            $new = match (true) {
                ! $shown => null,
                $type === 'Widget' => $this->field($annot),
                in_array($type, self::MARKUP, true) && ! $this->appearance($annot) => $this->markup($annot, (string) $type),
                default => null,
            };
            if ($shown && $flags & self::INVISIBLE && ($new || $this->appearance($annot))) {
                $new = clone ($new ?? $annot); // o qpdf não leva para a página a anotação com esse bit
                $new->value['F'] = PdfNumeric::create($flags & ~self::INVISIBLE);
            }
            if ($new) {
                if ($entry instanceof PdfIndirectObjectReference) {
                    $this->objects[$entry->value] = $this->write($new);
                } else {
                    $list->value[$i] = PdfIndirectObjectReference::create($this->add($this->write($new)), 0);
                    $moved = true;
                }
            }
            $drawn = $shown && ($new || $this->appearance($annot) !== null);
            $this->visible = $this->visible || $drawn;
            if (! $drawn && (! $shown || ! in_array($type, self::KEPT, true))) {
                unset($list->value[$i]);
                if ($entry instanceof PdfIndirectObjectReference) {
                    $this->objects[$entry->value] = 'null'; // outras partes do arquivo também apontam para ela
                }
                $this->notes = $moved = true;
            }
        }
        if ($moved) {
            $this->replace($page, 'Annots', $list, PdfIndirectObjectReference::create($object->objectNumber, $object->generationNumber));
        }
    }

    /** O campo com a aparência que falta, ou null quando a dele já vale. */
    protected function field(PdfDictionary $annot): ?PdfDictionary
    {
        $type = $this->name($this->inherited($annot, 'FT'));
        $flags = (int) $this->number($this->inherited($annot, 'Ff'));
        if ($type === 'Btn') {
            return $flags & self::PUSH_BUTTON ? null : $this->checkbox($annot, (bool) ($flags & self::RADIO));
        }
        if (! in_array($type, ['Tx', 'Ch'], true) || (! $this->regenerate && ($this->asShown || $this->appearance($annot)))) {
            return null; // assinatura digital anterior e campos com a aparência em dia
        }
        $text = $this->value($annot, $type);
        if ($flags & self::PASSWORD) {
            $text = str_repeat('*', mb_strlen($text));
        }
        [$w, $h, $matrix] = $this->fieldBox($annot);
        $ops = $this->fieldFrame($annot, $w, $h);
        if ($text === '' && $ops === '' && ! $this->appearance($annot)) {
            return null; // campo vazio: nada a desenhar
        }
        $da = $this->text($this->inherited($annot, 'DA') ?? $this->get($this->form, 'DA'));
        $align = (int) $this->number($this->inherited($annot, 'Q') ?? $this->get($this->form, 'Q'));
        $cells = $flags & self::COMB ? (int) $this->number($this->inherited($annot, 'MaxLen')) : 0;
        [$draw, $fonts] = $this->textBox($text, $w, $h, $da, $align, (bool) ($flags & self::MULTILINE), $cells);

        return $this->withAppearance($annot, [0, 0, $w, $h], $ops.$draw, $fonts, $matrix);
    }

    /**
     * Caixa de seleção e botão de opção: vale o desenho que o arquivo escolhe (/AS), como em todos os leitores, mesmo que o valor do
     * campo diga outra coisa; sem a escolha, ou quando ela não é o nome de nenhum desenho, o do valor. A caixa que vem sem desenho ganha
     * o contorno dela e, marcada, um visto; o botão, só quando o arquivo diz como ele é (/MK).
     *
     * Num envelope antigo, a tela segue o valor do grupo nos botões que o formulário manda redesenhar, deixa vazia a caixa com a escolha
     * errada e não mostra o botão sem desenho.
     */
    protected function checkbox(PdfDictionary $annot, bool $radio): ?PdfDictionary
    {
        $state = $this->get($annot, 'AS');
        $value = $this->inherited($annot, 'V');
        $drawings = $this->get($this->get($annot, 'AP'), 'N');
        if ($drawings instanceof PdfDictionary && $drawings->value) {
            $redrawn = $radio && $this->asShown && $this->regenerate;
            if (! $redrawn && ($this->name($state) === 'Off' || $this->drawing($drawings, $state) !== null)) {
                return null;
            }
            $value = $state && $this->asShown && ! $radio ? null : $value;
            $annot = clone $annot;
            $annot->value['AS'] = PdfName::create($this->drawing($drawings, $value) ?? 'Off');

            return $annot;
        }
        if ($drawings instanceof PdfStream || ($radio && ($this->asShown || ! $this->get($annot, 'MK')))) {
            return null;
        }
        [$w, $h, $matrix] = $this->fieldBox($annot);
        $frame = $this->fieldFrame($annot, $w, $h);
        if (in_array($this->text($state ?? ($radio ? null : $value)), ['', 'Off'], true)) { // o valor do grupo não diz qual dos botões é
            return $frame === '' ? null : $this->withAppearance($annot, [0, 0, $w, $h], $frame, [], $matrix);
        }
        $tick = $this->ops('0 0 0 RG %s w 1 J 1 j %s %s m %s %s l %s %s l S', max(1, $h / 10), $w * .22, $h * .5, $w * .42, $h * .28, $w * .78, $h * .74);

        return $this->withAppearance($annot, [0, 0, $w, $h], $frame.$tick, [], $matrix);
    }

    /** Marcação sem aparência, com o desenho que os leitores fazem dela. */
    protected function markup(PdfDictionary $annot, string $type): ?PdfDictionary
    {
        [$x1, $y1, $x2, $y2] = $this->rect($annot);
        $color = $this->get($annot, 'C');
        // Sem uma palavra sobre o contorno, a figura com cor o tem em quase todos os leitores; na tela, e na figura sem cor, não.
        $width = $this->borderWidth($annot, in_array($type, ['Square', 'Circle'], true) && ($this->asShown || ! $color) ? 0.0 : 1.0);
        $stroke = $this->color($color, true) ?? ($color instanceof PdfArray ? null : '0 0 0 RG');
        if ($type === 'FreeText') {
            if ($this->asShown) {
                return null;
            }
            $text = $this->text($this->get($annot, 'Contents'));
            if ($text === '') {
                $text = trim(html_entity_decode(strip_tags(preg_replace('#</p>|<br\s*/?>#i', "\n", $this->text($this->get($annot, 'RC'))))));
            }
            [$draw, $fonts] = $this->textBox($text, $x2 - $x1, $y2 - $y1, $this->text($this->get($annot, 'DA')), (int) $this->number($this->get($annot, 'Q')), true);
            $back = ($fill = $this->color($color, false)) ? $this->ops("{$fill} 0 0 %s %s re f", $x2 - $x1, $y2 - $y1) : '';

            return $text === '' && $back === '' ? null : $this->withAppearance($annot, [0, 0, $x2 - $x1, $y2 - $y1], $back.$draw, $fonts);
        }
        $ops = '';
        $blend = '';
        switch ($type) {
            case 'Highlight':
                $fill = $this->color($color, false) ?? ($color instanceof PdfArray ? null : '1 1 0 rg');
                foreach ($fill ? $this->quads($annot) : [] as [$qx1, $qy1, $qx2, $qy2]) {
                    $ops .= $this->ops("{$fill} %s %s %s %s re f", $qx1, $qy1, $qx2 - $qx1, $qy2 - $qy1);
                }
                $blend = 'Multiply';
                break;
            case 'Underline':
            case 'StrikeOut':
            case 'Squiggly':
                foreach ($stroke ? $this->quads($annot) : [] as [$qx1, $qy1, $qx2, $qy2]) {
                    $y = $type === 'StrikeOut' ? ($qy1 + $qy2) / 2 : $qy1 + 1.3;
                    $ops .= $this->ops("{$stroke} .6 w %s %s m", $qx1, $y);
                    for ($x = $qx1, $up = true; $type === 'Squiggly' && $x + 2 < $qx2; $up = ! $up) {
                        $ops .= $this->ops('%s %s l', $x += 2, $y + ($up ? 1.3 : 0));
                    }
                    $ops .= $this->ops('%s %s l S', $qx2, $y);
                }
                break;
            case 'Square':
            case 'Circle':
                $fill = $this->color($this->get($annot, 'IC'), false);
                $paint = $fill && $stroke && $width > 0 ? 'B' : ($fill ? 'f' : ($stroke && $width > 0 ? 'S' : 'n'));
                [$l, $b, $r, $t] = [$x1 + $width / 2, $y1 + $width / 2, $x2 - $width / 2, $y2 - $width / 2];
                $ops = trim("{$fill} {$stroke}").$this->ops(' %s w', $width);
                if ($type === 'Square') {
                    $ops .= $this->ops("%s %s %s %s re {$paint}", $l, $b, $r - $l, $t - $b);
                } else {
                    [$cx, $cy, $rx, $ry] = [($l + $r) / 2, ($b + $t) / 2, ($r - $l) / 2 * .5523, ($t - $b) / 2 * .5523];
                    $ops .= $this->ops('%s %s m %s %s %s %s %s %s c %s %s %s %s %s %s c', $l, $cy, $l, $cy + $ry, $cx - $rx, $t, $cx, $t, $cx + $rx, $t, $r, $cy + $ry, $r, $cy)
                        .$this->ops("%s %s %s %s %s %s c %s %s %s %s %s %s c h {$paint}", $r, $cy - $ry, $cx + $rx, $b, $cx, $b, $cx - $rx, $b, $l, $cy - $ry, $l, $cy);
                }
                break;
            default: // Line, PolyLine, Polygon e Ink
                $paths = $type === 'Ink' ? $this->get($annot, 'InkList') : null;
                $paths = $paths instanceof PdfArray ? array_map($this->resolve(...), $paths->value) : [$this->get($annot, $type === 'Line' ? 'L' : 'Vertices')];
                $fill = $type === 'Polygon' ? $this->color($this->get($annot, 'IC'), false) : null;
                foreach ($stroke || $fill ? $paths : [] as $path) {
                    $points = array_chunk($this->numbers($path), 2);
                    if (count($points) < 2) {
                        continue;
                    }
                    $ops .= trim("{$fill} {$stroke}").$this->ops(' %s w 1 J 1 j', $width);
                    foreach ($points as $k => $p) {
                        $ops .= $this->ops($k ? '%s %s l' : '%s %s m', $p[0], $p[1] ?? 0);
                        [$x1, $y1, $x2, $y2] = [min($x1, $p[0] - $width), min($y1, ($p[1] ?? 0) - $width), max($x2, $p[0] + $width), max($y2, ($p[1] ?? 0) + $width)];
                    }
                    $ops .= $type === 'Polygon' ? ($fill ? ($stroke ? ' b' : ' h f') : ' s') : ' S';
                }
        }

        return $ops === '' ? null : $this->withAppearance($annot, [$x1, $y1, $x2, $y2], $ops, [], null, $blend);
    }

    // ---------------------------------------------------------------- desenho

    /**
     * Texto numa caixa de $w × $h pontos, com a fonte, o tamanho e a cor do /DA: uma linha no meio da altura ou, em campo de
     * várias linhas, quebrado na largura a partir do alto; tamanho 0 encolhe até caber; $cells distribui uma letra por casa.
     *
     * @return array{0: string, 1: array<string, int>} operadores e as fontes usadas (nome => objeto)
     */
    protected function textBox(string $text, float $w, float $h, string $da, int $align, bool $multiline, int $cells = 0): array
    {
        // Acento separado da letra (textos do macOS) vira uma letra só; hífen e sinal de menos especiais, o hífen comum.
        $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}", "\t", "\u{2010}", "\u{2011}", "\u{2212}"], ["\n", "\n", "\n", "\n", '    ', '-', '-', '-'], $text);
        $text = (string) preg_replace('/[\x00-\x09\x0B-\x1F\x7F\x{200B}\x{2060}\x{FEFF}]/u', '', $multiline ? rtrim($text) : str_replace("\n", ' ', $text));
        if ($text === '' || $w <= 0 || $h <= 0) {
            return ['', []];
        }
        $style = preg_match('#/(\S*(?:bold|bd|bo))\s#i', $da.' ') ? 'b' : '';
        $size = preg_match('/(-?[\d.]+)\s+Tf/', $da, $m) ? abs((float) $m[1]) : 0.0;
        $color = preg_match_all('/(?<![\w.])((?:[\d.]+\s+){1,4}(?:g|rg|k))(?!\w)/', $da, $m) ? end($m[1]) : '0 g';
        $room = max(1.0, $w - 2 * self::PAD);
        if ($size == 0.0) {
            $size = $multiline ? 12.0 : min($h / 1.35, $cells ? $h : $room / max(.001, $this->width($text, $style)));
            // Texto que não caberia nem numa folha inteira na menor letra: direto nela, sem experimentar as outras.
            $size = $multiline && mb_strlen($text) > 40000 ? 4.0 : $size;
            while ($multiline && $size > 4 && count($this->wrap($text, $room / $size, $style)) * $size * 1.15 > $h) {
                $size -= .5;
            }
        }
        $lines = $multiline ? $this->wrap($text, $room / $size, $style) : [$text];
        // Ascendente e descendente da Arial (0,905 e 0,212 em).
        $y = $multiline ? $h - self::PAD - .905 * $size : ($h - 1.117 * $size) / 2 + .212 * $size;
        $ops = '';
        foreach ($lines as $line) {
            $pieces = $cells ? mb_str_split($line) : [$line];
            foreach ($pieces as $i => $piece) {
                $wide = $this->width($piece, $style) * $size;
                $x = match (true) {
                    $cells > 0 => ($i + .5) * $w / $cells - $wide / 2,
                    $align === 1 => ($w - $wide) / 2,
                    $align === 2 => $w - self::PAD - $wide,
                    default => self::PAD,
                };
                $ops .= $this->ops("BT /F{$style} %s Tf {$color} %s %s Td <".bin2hex(mb_convert_encoding($piece, 'UTF-16BE', 'UTF-8')).'> Tj ET', $size, $x, $y);
            }
            $y -= $size * 1.15;
        }

        return [$ops, ["F{$style}" => $this->font($style)]];
    }

    /**
     * Quebra o texto na largura (em medidas da fonte), sem perder nenhuma letra: a palavra maior que a linha continua na seguinte.
     *
     * @return list<string>
     */
    protected function wrap(string $text, float $max, string $style): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $chars = mb_str_split($paragraph);
            // Onde a linha começa, o último espaço dela e a largura até cada letra: cada uma é medida uma vez só.
            [$start, $space, $wide, $before] = [0, 0, 0.0, 0.0];
            foreach ($chars as $i => $char) {
                $one = $this->width($char, $style);
                $wide += $one;
                if ($char === ' ') {
                    [$space, $before] = [$i + 1, $wide]; // o espaço do fim da linha não conta na largura
                } elseif ($wide > $max && $i > $start) {
                    [$end, $used] = $space > $start ? [$space, $before] : [$i, $wide - $one];
                    $lines[] = rtrim(implode('', array_slice($chars, $start, $end - $start)));
                    [$start, $space, $wide] = [$end, $end, $wide - $used];
                }
            }
            $lines[] = rtrim(implode('', array_slice($chars, $start)));
        }

        return $lines;
    }

    /** Largura do texto na Arial, em medidas da fonte (1 = o tamanho dela). */
    protected function width(string $text, string $style): float
    {
        $widths = $this->metrics($style)['cw'];
        $sum = 0;
        foreach (mb_str_split($text) as $char) {
            $this->incomplete = $this->incomplete || ! isset($widths[mb_ord($char)]);
            $sum += $widths[mb_ord($char)] ?? 1000;
        }

        return $sum / 1000;
    }

    /** @return array{cw: array<int, int>, desc: array<string, mixed>, name: string, originalsize: int} */
    protected function metrics(string $style): array
    {
        return $this->fonts[$style] ??= (function () use ($style) {
            include resource_path("fonts/tcpdf/odsarial{$style}.php");

            return compact('cw', 'desc', 'name', 'originalsize') + ['object' => null];
        })();
    }

    /** A Arial do ODSign (PdfFont) dentro do arquivo, com o Unicode como código da letra: os acentos saem todos. */
    protected function font(string $style): int
    {
        $font = $this->metrics($style);
        if ($font['object']) {
            return $font['object'];
        }
        $file = $this->add($this->stream((string) file_get_contents(resource_path("fonts/tcpdf/odsarial{$style}.z")), "/Filter /FlateDecode /Length1 {$font['originalsize']}"));
        $glyphs = $this->add($this->stream((string) file_get_contents(resource_path("fonts/tcpdf/odsarial{$style}.ctg.z")), '/Filter /FlateDecode'));
        $descriptor = "/Type /FontDescriptor /FontName /{$font['name']} /FontFile2 {$file} 0 R";
        foreach ($font['desc'] as $key => $value) {
            $descriptor .= " /{$key} {$value}";
        }
        $widths = implode(' ', array_map(fn ($code, $width) => "{$code} [{$width}]", array_keys($font['cw']), $font['cw']));
        $cid = $this->add("<< /Type /Font /Subtype /CIDFontType2 /BaseFont /{$font['name']} /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor "
            .$this->add("<< {$descriptor} >>")." 0 R /DW 750 /W [{$widths}] /CIDToGIDMap {$glyphs} 0 R >>");
        $unicode = $this->add($this->stream("/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n1 beginbfrange\n<0000> <FFFF> <0000>\nendbfrange\nendcmap\nend\nend"));

        return $this->fonts[$style]['object'] = $this->add("<< /Type /Font /Subtype /Type0 /BaseFont /{$font['name']} /Encoding /Identity-H /DescendantFonts [{$cid} 0 R] /ToUnicode {$unicode} 0 R >>");
    }

    /**
     * A anotação com a aparência nova.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $box
     * @param  array<string, int>  $fonts
     */
    protected function withAppearance(PdfDictionary $annot, array $box, string $ops, array $fonts, ?string $matrix = null, string $blend = ''): PdfDictionary
    {
        $alpha = $this->get($annot, 'CA');
        $state = trim(($blend ? "/BM /{$blend} " : '').($alpha instanceof PdfNumeric ? $this->ops('/CA %s /ca %s', $alpha->value, $alpha->value) : ''));
        $resources = ($fonts ? '/Font << '.implode(' ', array_map(fn ($name, $object) => "/{$name} {$object} 0 R", array_keys($fonts), $fonts)).' >> ' : '')
            .($state ? "/ExtGState << /G << {$state} >> >> " : '');
        $form = $this->add($this->stream('q '.($state ? '/G gs ' : '').$ops.' Q', '/Type /XObject /Subtype /Form /BBox ['.$this->ops('%s %s %s %s', ...$box).'] '.($matrix ? "/Matrix [{$matrix}] " : '')."/Resources << {$resources}>>"));
        $annot = clone $annot;
        $annot->value['AP'] = PdfDictionary::create(['N' => PdfIndirectObjectReference::create($form, 0)]);
        unset($annot->value['AS']);
        if ($box[0] != 0 || $box[1] != 0) {
            // Marcação: o desenho usa as coordenadas da página, e a caixa pode crescer para não cortar o traço.
            $annot->value['Rect'] = PdfArray::create(array_map(PdfNumeric::create(...), $box));
        }

        return $annot;
    }

    /**
     * Largura e altura do campo e a matriz que o gira (/MK /R, nas páginas giradas).
     *
     * @return array{0: float, 1: float, 2: string|null}
     */
    protected function fieldBox(PdfDictionary $annot): array
    {
        [$x1, $y1, $x2, $y2] = $this->rect($annot);
        [$w, $h] = [$x2 - $x1, $y2 - $y1];

        return match (((int) $this->number($this->get($this->get($annot, 'MK'), 'R')) % 360 + 360) % 360) {
            90 => [$h, $w, $this->ops('0 1 -1 0 %s 0', $w)],
            180 => [$w, $h, $this->ops('-1 0 0 -1 %s %s', $w, $h)],
            270 => [$h, $w, $this->ops('0 -1 1 0 0 %s', $h)],
            default => [$w, $h, null],
        };
    }

    /** Fundo e contorno do campo (/MK). */
    protected function fieldFrame(PdfDictionary $annot, float $w, float $h): string
    {
        $look = $this->get($annot, 'MK');
        $width = $this->borderWidth($annot, 1.0);
        $back = $this->color($this->get($look, 'BG'), false);
        $line = $this->color($this->get($look, 'BC'), true);

        return ($back ? $this->ops("{$back} 0 0 %s %s re f", $w, $h) : '')
            .($line && $width > 0 ? $this->ops("{$line} %s w %s %s %s %s re S", $width, $width / 2, $width / 2, $w - $width, $h - $width) : '');
    }

    // ---------------------------------------------------------------- anexos do arquivo

    /**
     * Arquivos embutidos no PDF (uma planilha, por exemplo): a tela não os mostra, e quem assina os receberia sem saber. Os citados fora
     * da lista de anexos (numa página, num campo, na estrutura) perdem a ligação em contents(), e o qpdf não os leva.
     */
    protected function attachments(PdfDictionary $trailer): void
    {
        $this->notes = (bool) preg_match(self::EMBEDDED, (string) file_get_contents($this->path));
        $names = $this->get($this->catalog, 'Names');
        $embedded = $this->get($names, 'EmbeddedFiles') !== null;
        if (! $embedded && ! isset($this->catalog->value['AF'])) {
            return;
        }
        unset($this->catalog->value['AF'], $this->catalog->value['Collection']);
        if ($embedded) {
            $names = clone $names;
            unset($names->value['EmbeddedFiles']);
            $this->catalog->value['Names'] = $names;
        }
        $this->objects[(int) $trailer->value['Root']->value] = $this->write($this->catalog);
        $this->notes = true;
    }

    /** Tira a ligação para cada arquivo embutido, no mesmo número de bytes: o índice do PDF continua valendo. */
    protected function withoutFiles(string $pdf): string
    {
        return preg_replace_callback(self::EMBEDDED, fn (array $m) => str_pad(substr($m[0], 0, 3).' null', strlen($m[0])), $pdf) ?? $pdf;
    }

    // ---------------------------------------------------------------- camadas

    /** Camadas desligadas ou escondidas da tela: ficam todas em /OFF, a lista que todo leitor respeita. */
    protected function layers(PdfDictionary $trailer): void
    {
        $layers = $this->get($this->catalog, 'OCProperties');
        $groups = $this->get($layers, 'OCGs');
        if (! $groups instanceof PdfArray) {
            return;
        }
        $config = $this->get($layers, 'D');
        $ids = fn ($list) => $list instanceof PdfArray ? array_map(fn ($ref) => $ref instanceof PdfIndirectObjectReference ? (int) $ref->value : 0, $list->value) : [];
        $on = $ids($this->get($config, 'ON'));
        $off = $ids($this->get($config, 'OFF'));
        $base = $this->name($this->get($config, 'BaseState')) === 'OFF';
        $hidden = array_values(array_filter($groups->value, function ($group) use ($on, $off, $base) {
            $id = $group instanceof PdfIndirectObjectReference ? (int) $group->value : 0;
            $view = $this->name($this->get($this->get($this->get($this->resolve($group), 'Usage'), 'View'), 'ViewState'));

            return in_array($id, $off, true) || ($base && ! in_array($id, $on, true)) || $view === 'OFF';
        }));
        $this->layers = $groups->value !== [];
        $this->off = $ids(PdfArray::create($hidden));
        // Um grupo pode esconder o conteúdo quando as camadas estão ligadas: nenhuma precisa estar desligada.
        $pdf = (string) file_get_contents($this->path);
        $this->hiddenLayers = $hidden || preg_match('~/P /(?:AllOff|AnyOff)\b~', $pdf);
        // O Ghostscript não lê a regra escrita em /VE: o grupo passa a dizer o resultado dela, pela primeira camada do arquivo.
        preg_match_all('~\n(\d+) 0 obj\n<<[^\n]*/VE [\[\d]~', $pdf, $found);
        foreach ($groups->value ? $found[1] ?? [] : [] as $number) {
            $rule = $this->get($this->resolve(PdfIndirectObjectReference::create((int) $number, 0)), 'VE');
            if ($rule instanceof PdfArray) {
                $shows = $this->ruleShows($rule);
                $this->hiddenLayers = $this->hiddenLayers || ! $shows;
                $this->objects[(int) $number] = '<< /Type /OCMD /OCGs '.$this->write($groups->value[0]).' /P /'.($shows === in_array($ids($groups)[0], $this->off, true) ? 'AllOff' : 'AnyOn').' >>';
            }
        }
        if ($hidden && count($hidden) !== count($off)) {
            $layers = clone $layers;
            $layers->value['D'] = PdfDictionary::create(['OFF' => PdfArray::create($hidden)]);
            $this->replace($this->catalog, 'OCProperties', $layers, $trailer->value['Root']);
        }
    }

    /** A anotação está numa camada desligada, ou num grupo delas que a regra do grupo esconde? */
    protected function inHiddenLayer(PdfDictionary $annot): bool
    {
        $ref = $annot->value['OC'] ?? null;
        if (! $this->layers || ! $ref instanceof PdfType) {
            return false;
        }
        $id = fn (mixed $x) => $x instanceof PdfIndirectObjectReference ? (int) $x->value : 0;
        $group = $this->resolve($ref);
        if ($this->name($this->get($group, 'Type')) !== 'OCMD') {
            return in_array($id($ref), $this->off, true);
        }
        if (($rule = $this->get($group, 'VE')) instanceof PdfArray) {
            return ! $this->ruleShows($rule);
        }
        $member = $group->value['OCGs'] ?? null;
        $list = $this->resolve($member);
        $layers = array_filter(array_map($id, $list instanceof PdfArray ? $list->value : [$member]));
        $off = array_intersect($layers, $this->off);

        return $layers && match ($this->name($this->get($group, 'P'))) {
            'AllOn' => $off !== [],
            'AnyOff' => $off === [],
            'AllOff' => count($off) < count($layers),
            default => count($off) === count($layers),
        };
    }

    /** O resultado da regra de um grupo (/VE): And, Or ou Not de camadas e de outras regras. */
    protected function ruleShows(PdfArray $rule, int $depth = 0): bool
    {
        $operator = $this->name($this->resolve($rule->value[0] ?? null));
        foreach (array_slice($rule->value, 1) as $item) {
            $inner = $this->resolve($item);
            $shown = $inner instanceof PdfArray ? $depth > 9 || $this->ruleShows($inner, $depth + 1) : ! ($item instanceof PdfIndirectObjectReference && in_array((int) $item->value, $this->off, true));
            if ($operator === 'Not') {
                return ! $shown;
            }
            if ($shown === ($operator === 'Or')) {
                return $shown;
            }
        }

        return $operator !== 'Or';
    }

    // ---------------------------------------------------------------- valores do PDF

    protected function resolve(mixed $value): ?PdfType
    {
        try {
            $value = $value instanceof PdfType ? PdfType::resolve($value, $this->parser) : null;
        } catch (\Exception) {
            return null; // referência quebrada: como os leitores, ignora
        }

        return $value instanceof PdfNull ? null : $value;
    }

    protected function get(?PdfType $dict, string $key): ?PdfType
    {
        return $dict instanceof PdfDictionary ? $this->resolve($dict->value[$key] ?? null) : null;
    }

    /** Atributo do campo, dele ou de um dos campos acima. */
    protected function inherited(PdfDictionary $field, string $key): ?PdfType
    {
        for ($depth = 0; $field instanceof PdfDictionary && $depth < 32; $depth++) {
            if (($value = $this->get($field, $key)) !== null) {
                return $value;
            }
            $field = $this->get($field, 'Parent');
        }

        return null;
    }

    /** Aparência que vale agora: o desenho único ou o do estado atual (caixa de seleção). */
    protected function appearance(PdfDictionary $annot): ?PdfStream
    {
        $normal = $this->get($this->get($annot, 'AP'), 'N');
        if ($normal instanceof PdfDictionary) {
            $normal = $this->get($normal, (string) $this->drawing($normal, $this->get($annot, 'AS')));
        }

        return $normal instanceof PdfStream ? $normal : null;
    }

    /** Nome do desenho deste estado, como está na lista deles: o mesmo nome pode estar escrito de dois jeitos (Sim! e Sim#21). */
    protected function drawing(PdfDictionary $drawings, ?PdfType $state): ?string
    {
        foreach (array_keys($drawings->value) as $name) {
            if ($this->text(PdfName::create((string) $name)) === $this->text($state)) {
                return (string) $name;
            }
        }

        return null;
    }

    /** Valor do campo como o leitor mostra (na lista, o texto da opção e não o código dela). */
    protected function value(PdfDictionary $annot, string $type): string
    {
        $value = $this->inherited($annot, 'V');
        $chosen = array_map($this->text(...), $value instanceof PdfArray ? array_map($this->resolve(...), $value->value) : [$value]);
        $options = $type === 'Ch' ? $this->inherited($annot, 'Opt') : null;
        foreach ($options instanceof PdfArray ? $options->value : [] as $option) {
            $option = $this->resolve($option);
            if ($option instanceof PdfArray && count($option->value) > 1 && ($at = array_search($this->text($this->resolve($option->value[0])), $chosen, true)) !== false) {
                $chosen[$at] = $this->text($this->resolve($option->value[1]));
            }
        }

        return implode(', ', array_filter($chosen, fn ($text) => $text !== ''));
    }

    /** Texto em UTF-8 de um valor (texto, texto em hexadecimal, nome ou texto longo num fluxo). */
    protected function text(?PdfType $value): string
    {
        $raw = match (true) {
            $value instanceof PdfHexString => (string) hex2bin(strlen($hex = (string) preg_replace('/[^0-9a-f]/i', '', $value->value)) % 2 ? $hex.'0' : $hex),
            $value instanceof PdfString => PdfString::unescape($value->value),
            $value instanceof PdfName => PdfName::unescape($value->value),
            $value instanceof PdfStream => (string) rescue(fn () => $value->getUnfilteredStream(), '', false),
            default => '',
        };

        return match (true) {
            str_starts_with($raw, "\xFE\xFF") => (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16BE'),
            str_starts_with($raw, "\xFF\xFE") => (string) mb_convert_encoding(substr($raw, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($raw, "\xEF\xBB\xBF") => mb_scrub(substr($raw, 3), 'UTF-8'),
            default => implode('', array_map(fn ($byte) => self::PDF_DOC[$byte] ?? mb_convert_encoding($byte, 'UTF-8', 'ISO-8859-1'), $raw === '' ? [] : str_split($raw))),
        };
    }

    /** Nome como está escrito no arquivo (as chaves dos dicionários do FPDI também ficam assim). */
    protected function name(?PdfType $value): ?string
    {
        return $value instanceof PdfName ? $value->value : null;
    }

    protected function number(?PdfType $value): float
    {
        return $value instanceof PdfNumeric ? (float) $value->value : 0.0;
    }

    /** @return list<float> */
    protected function numbers(?PdfType $value): array
    {
        return $value instanceof PdfArray ? array_map(fn ($n) => $this->number($this->resolve($n)), array_values($value->value)) : [];
    }

    /** @return array{0: float, 1: float, 2: float, 3: float} esquerda, base, direita e topo */
    protected function rect(PdfDictionary $annot): array
    {
        $n = $this->numbers($this->get($annot, 'Rect')) + [0.0, 0.0, 0.0, 0.0];

        return [min($n[0], $n[2]), min($n[1], $n[3]), max($n[0], $n[2]), max($n[1], $n[3])];
    }

    /**
     * Trechos marcados (/QuadPoints), cada um como um retângulo; sem eles, a caixa da anotação.
     *
     * @return list<array{0: float, 1: float, 2: float, 3: float}>
     */
    protected function quads(PdfDictionary $annot): array
    {
        $quads = array_filter(array_chunk($this->numbers($this->get($annot, 'QuadPoints')), 8), fn ($q) => count($q) === 8);

        return $quads ? array_map(fn ($q) => [min($q[0], $q[2], $q[4], $q[6]), min($q[1], $q[3], $q[5], $q[7]), max($q[0], $q[2], $q[4], $q[6]), max($q[1], $q[3], $q[5], $q[7])], array_values($quads)) : [$this->rect($annot)];
    }

    /** Espessura do contorno: a escrita, 1 quando o arquivo diz que há contorno sem a espessura, e $default quando não diz nada. */
    protected function borderWidth(PdfDictionary $annot, float $default): float
    {
        if ($style = $this->get($annot, 'BS')) {
            $width = $this->get($style, 'W');

            return $width instanceof PdfNumeric ? (float) $width->value : 1.0;
        }
        $border = $this->get($annot, 'Border');
        $numbers = $this->numbers($border);

        return $border instanceof PdfArray ? $numbers[2] ?? ($numbers ? 1.0 : 0.0) : $default;
    }

    /** Operador da cor (cinza, RGB ou CMYK), ou null quando não há cor (lista vazia: transparente). */
    protected function color(?PdfType $value, bool $stroke): ?string
    {
        $parts = $this->numbers($value);
        $operator = [1 => 'g', 3 => 'rg', 4 => 'k'][count($parts)] ?? null;

        return $operator ? $this->ops(implode(' ', array_fill(0, count($parts), '%s')).' '.($stroke ? strtoupper($operator) : $operator), ...$parts) : null;
    }

    // ---------------------------------------------------------------- escrita

    /** Operadores do PDF com os números sem notação científica nem vírgula da localidade. */
    protected function ops(string $format, float|int ...$numbers): string
    {
        return ' '.vsprintf($format, array_map(fn ($n) => rtrim(rtrim(sprintf('%.4F', $n), '0'), '.'), $numbers));
    }

    protected function add(string $body): int
    {
        $this->objects[$this->next] = $body;

        return $this->next++;
    }

    protected function stream(string $data, string $dict = ''): string
    {
        return "<< {$dict} /Length ".strlen($data)." >>\nstream\n{$data}\nendstream";
    }

    /** Troca o valor de uma chave, no objeto dela (quando a chave aponta para um) ou no dono. */
    protected function replace(PdfDictionary $owner, string $key, PdfType $value, PdfIndirectObjectReference $at): void
    {
        $current = $owner->value[$key] ?? null;
        if ($current instanceof PdfIndirectObjectReference) {
            $this->objects[(int) $current->value] = $this->write($value);

            return;
        }
        $owner->value[$key] = $value;
        $this->objects[(int) $at->value] = $this->write($owner);
    }

    protected function write(PdfType $value): string
    {
        return match (true) {
            $value instanceof PdfIndirectObjectReference => "{$value->value} {$value->generationNumber} R",
            $value instanceof PdfDictionary => '<< '.implode(' ', array_map(fn ($key, $item) => "/{$key} ".$this->write($item), array_keys($value->value), $value->value)).' >>',
            $value instanceof PdfArray => '['.implode(' ', array_map($this->write(...), $value->value)).']',
            $value instanceof PdfString => "({$value->value})",
            $value instanceof PdfHexString => "<{$value->value}>",
            $value instanceof PdfName => "/{$value->value}",
            $value instanceof PdfBoolean => $value->value ? 'true' : 'false',
            $value instanceof PdfNumeric => trim($this->ops('%s', $value->value)),
            $value instanceof PdfToken => (string) $value->value,
            default => 'null',
        };
    }
}
