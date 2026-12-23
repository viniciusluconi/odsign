<?php

namespace App\Services\Pdf;

use App\Support\Hosting;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Onde cada página de um PDF tem conteúdo, para o carimbo e as rubricas saírem só no espaço em branco (22/12/2026). O
 * Ghostscript desenha as páginas em cinza a 36 dpi, com as camadas como na tela, e a leitura é por contagem de pixels: nada do texto é lido nem
 * guardado, e as imagens somem com close(). Sem o Ghostscript (opcional na hospedagem compartilhada), open() devolve null. O que
 * não deu para ler nunca conta como em branco (23/12/2026).
 * Sem espaço em branco no pé da página, cover() diz onde o carimbo pode ir por cima de uma imagem ou de um fundo de cor, nunca
 * de um texto nem de uma linha do documento.
 */
class PageInk
{
    protected const DPI = 36;

    /**
     * Diferença de cinza que conta como conteúdo. Na página digital, em que metade ou mais tem exatamente a cor do papel, até um fio
     * claro ou um texto cinza-claro conta; na digitalizada, o papel tem ruído.
     */
    protected const CONTRAST = 8;

    protected const SCAN_CONTRAST = 20;

    /** Fundo mais escuro que isto não é espaço em branco: a letra do ODSign não se leria nele. */
    protected const DARKEST_PAPER = 160;

    /** Pixels isolados aceitos num espaço em branco de documento escaneado (sujeira). */
    protected const SCAN_SPECKS = 1;

    /** @var array{page: int, w: int, h: int, data: string, ink: list<string>, contrast: int, specks: int}|null a última página lida */
    protected ?array $current = null;

    /** As páginas já foram desenhadas também sem o texto e sem as imagens (cover)? */
    protected bool $layers = false;

    protected function __construct(protected string $dir, protected string $pdf, protected int $seconds) {}

    /** Caminho do Ghostscript, ou null quando o servidor não tem. */
    public static function ghostscript(): ?string
    {
        return Hosting::canSpawn() ? Hosting::binary(config('services.ghostscript.binary'), 'gs') : null;
    }

    /** @param  int  $seconds  o que não for desenhado neste tempo fica sem leitura */
    public static function open(string $pdf, int $seconds = 120): ?self
    {
        $gs = self::ghostscript();
        if (! $gs) {
            return null;
        }
        $dir = sys_get_temp_dir().'/odr'.bin2hex(random_bytes(8));
        File::makeDirectory($dir, 0700);
        $ink = new self($dir, $pdf, $seconds);
        $ink->draw($gs, '%d.pgm');

        return $ink;
    }

    /** @param  list<string>  $options */
    protected function draw(string $gs, string $name, array $options = []): void
    {
        // DOINTERPOLATE: a imagem de um documento digitalizado é reduzida pela média, e um fio fino não some.
        $process = new Process([$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dUseCropBox', '-dPrinted=false', '-dDOINTERPOLATE', '-sDEVICE=pgmraw', '-r'.self::DPI,
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', ...$options, "-sOutputFile={$this->dir}/{$name}", $this->pdf], null, ['TMPDIR' => $this->dir], null, $this->seconds); // o que ele guarda no meio do caminho some com a pasta
        try {
            $process->run();
        } catch (\Throwable) {
            // As páginas que ele chegou a desenhar servem; as outras ficam sem leitura.
        }
    }

    /** A página pôde ser lida? */
    public function knows(int $page): bool
    {
        return $this->page($page) !== null;
    }

    /**
     * O retângulo (em pontos, a partir do canto superior esquerdo da página de $pageWidth × $pageHeight) está em branco? Um só tom, claro
     * e sem nada em cima. Página que não pôde ser lida: não.
     */
    public function blank(int $page, float $pageWidth, float $pageHeight, float $x, float $y, float $w, float $h): bool
    {
        $p = $this->page($page);
        if (! $p) {
            return false;
        }
        $region = self::region($p, $pageWidth, $pageHeight, $x, $y, $w, $h);
        if ($region === '') {
            return false;
        }
        $levels = count_chars($region, 1);
        $here = (int) array_search(max($levels), $levels, true);
        // Mais escuro que o papel, ou mais claro que o fundo daquele lugar (letra branca numa faixa de cor).
        $found = strlen($region) - strlen(str_replace($p['ink'], '', $region));
        foreach ($levels as $level => $count) {
            $found += $level > $here + $p['contrast'] ? $count : 0;
        }

        return $found <= $p['specks'];
    }

    /**
     * O carimbo pode ir por cima do que há neste retângulo (imagem, fundo de cor)? Devolve quanto desenho ele cobriria (0: um tom só),
     * para escolher o melhor lugar. Null: há texto ou linha do documento ali (tabela, borda), ou a página não pôde ser lida.
     */
    public function cover(int $page, float $pageWidth, float $pageHeight, float $x, float $y, float $w, float $h): ?int
    {
        $p = $this->page($page);
        if (! $p) {
            return null;
        }
        if (! $this->layers) {
            $this->layers = true;
            if ($gs = self::ghostscript()) {
                $this->draw($gs, 'sem-texto-%d.pgm', ['-dFILTERTEXT']);
                $this->draw($gs, 'sem-imagem-%d.pgm', ['-dFILTERIMAGE']);
            }
        }
        $region = self::region($p, $pageWidth, $pageHeight, $x, $y, $w, $h);
        $same = fn (?array $o): bool => $o && $o['w'] === $p['w'] && $o['h'] === $p['h'];
        $withoutText = self::read("{$this->dir}/sem-texto-{$page}.pgm");
        $withoutImage = self::read("{$this->dir}/sem-imagem-{$page}.pgm");
        // Sem o texto, o lugar continua igual: não há texto nele. Sem as imagens, sobra um tom contínuo (papel, faixa ou degradê): não há linha.
        if ($region === '' || ! $same($withoutText) || ! $same($withoutImage) || self::region($withoutText, $pageWidth, $pageHeight, $x, $y, $w, $h) !== $region
            || ! self::smooth(self::region($withoutImage, $pageWidth, $pageHeight, $x, $y, $w, $h), self::width($p, $pageWidth, $x, $w))) {
            return null;
        }
        $levels = count_chars($region, 1);
        $here = (int) array_search(max($levels), $levels, true);

        return array_sum(array_filter($levels, fn (int $level) => abs($level - $here) > $p['contrast'], ARRAY_FILTER_USE_KEY));
    }

    /** Nenhum pixel muda de repente para o vizinho da direita nem para o de baixo ($width: pixels por linha). */
    protected static function smooth(string $region, int $width): bool
    {
        $levels = array_values(unpack('C*', $region) ?: []);
        foreach ($levels as $i => $level) {
            if ((($i + 1) % $width && abs($level - $levels[$i + 1]) > self::CONTRAST) || (isset($levels[$i + $width]) && abs($level - $levels[$i + $width]) > self::CONTRAST)) {
                return false;
            }
        }

        return true;
    }

    /** @param  array{w: int}  $p */
    protected static function width(array $p, float $pageWidth, float $x, float $w): int
    {
        return min($p['w'], (int) ceil(($x + $w) / $pageWidth * $p['w'])) - max(0, (int) floor($x / $pageWidth * $p['w']));
    }

    /**
     * Os pixels do retângulo, uma linha depois da outra.
     *
     * @param  array{w: int, h: int, data: string}  $p
     */
    protected static function region(array $p, float $pageWidth, float $pageHeight, float $x, float $y, float $w, float $h): string
    {
        $left = max(0, (int) floor($x / $pageWidth * $p['w']));
        $right = min($p['w'], (int) ceil(($x + $w) / $pageWidth * $p['w']));
        $top = max(0, (int) floor($y / $pageHeight * $p['h']));
        $bottom = min($p['h'], (int) ceil(($y + $h) / $pageHeight * $p['h']));
        $region = '';
        for ($row = $top; $row < $bottom && $right > $left; $row++) {
            $region .= substr($p['data'], $row * $p['w'] + $left, $right - $left);
        }

        return $region;
    }

    public function close(): void
    {
        $this->current = null;
        File::deleteDirectory($this->dir);
    }

    /** @return array{page: int, w: int, h: int, data: string, ink: list<string>, contrast: int, specks: int}|null */
    protected function page(int $page): ?array
    {
        if ($this->current && $this->current['page'] === $page) {
            return $this->current;
        }
        $this->current = null;
        $read = self::read("{$this->dir}/{$page}.pgm");
        if (! $read) {
            return null;
        }
        ['w' => $w, 'h' => $h, 'data' => $data] = $read;
        $levels = count_chars($data, 1);
        $paper = (int) array_search(max($levels), $levels, true);
        $digital = max($levels) >= $w * $h / 2;
        $contrast = $digital ? self::CONTRAST : self::SCAN_CONTRAST;
        $ink = array_map('chr', array_filter(array_keys($levels), fn (int $level) => $level < max(self::DARKEST_PAPER, $paper - $contrast)));

        return $this->current = ['page' => $page, 'w' => $w, 'h' => $h, 'data' => $data, 'ink' => array_values($ink), 'contrast' => $contrast, 'specks' => $digital ? 0 : self::SCAN_SPECKS];
    }

    /** @return array{w: int, h: int, data: string}|null */
    protected static function read(string $file): ?array
    {
        $raw = is_file($file) ? (string) file_get_contents($file) : '';
        // PGM binário: "P5", comentários, largura, altura e o maior valor (255), e então um byte por pixel.
        if (! preg_match('/^P5\s+(?:#[^\n]*\n\s*)*(\d+)\s+(\d+)\s+255\s/', $raw, $m)) {
            return null;
        }
        [$w, $h] = [(int) $m[1], (int) $m[2]];
        $data = substr($raw, strlen($m[0]));
        if ($w < 1 || $h < 1 || strlen($data) < $w * $h) {
            return null;
        }

        return ['w' => $w, 'h' => $h, 'data' => $data];
    }
}
