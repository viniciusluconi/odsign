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

    protected function __construct(protected string $dir) {}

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
        $ink = new self($dir);
        // DOINTERPOLATE: a imagem de um documento digitalizado é reduzida pela média, e um fio fino não some.
        $process = new Process([$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dUseCropBox', '-dPrinted=false', '-dDOINTERPOLATE', '-sDEVICE=pgmraw', '-r'.self::DPI,
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', "-sOutputFile={$dir}/%d.pgm", $pdf], null, ['TMPDIR' => $dir], null, $seconds); // o que ele guarda no meio do caminho some com a pasta
        try {
            $process->run();
        } catch (\Throwable) {
            // As páginas que ele chegou a desenhar servem; as outras ficam sem leitura.
        }

        return $ink;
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
        $left = max(0, (int) floor($x / $pageWidth * $p['w']));
        $right = min($p['w'], (int) ceil(($x + $w) / $pageWidth * $p['w']));
        $top = max(0, (int) floor($y / $pageHeight * $p['h']));
        $bottom = min($p['h'], (int) ceil(($y + $h) / $pageHeight * $p['h']));
        $region = '';
        for ($row = $top; $row < $bottom && $right > $left; $row++) {
            $region .= substr($p['data'], $row * $p['w'] + $left, $right - $left);
        }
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
        $raw = is_file($file = "{$this->dir}/{$page}.pgm") ? (string) file_get_contents($file) : '';
        // PGM binário: "P5", comentários, largura, altura e o maior valor (255), e então um byte por pixel.
        if (! preg_match('/^P5\s+(?:#[^\n]*\n\s*)*(\d+)\s+(\d+)\s+255\s/', $raw, $m)) {
            return null;
        }
        [$w, $h] = [(int) $m[1], (int) $m[2]];
        $data = substr($raw, strlen($m[0]));
        if ($w < 1 || $h < 1 || strlen($data) < $w * $h) {
            return null;
        }
        $levels = count_chars($data, 1);
        $paper = (int) array_search(max($levels), $levels, true);
        $digital = max($levels) >= $w * $h / 2;
        $contrast = $digital ? self::CONTRAST : self::SCAN_CONTRAST;
        $ink = array_map('chr', array_filter(array_keys($levels), fn (int $level) => $level < max(self::DARKEST_PAPER, $paper - $contrast)));

        return $this->current = ['page' => $page, 'w' => $w, 'h' => $h, 'data' => $data, 'ink' => array_values($ink), 'contrast' => $contrast, 'specks' => $digital ? 0 : self::SCAN_SPECKS];
    }
}
