<?php

namespace App\Services\Pdf;

use App\Support\Hosting;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Onde cada página de um PDF tem conteúdo, para as rubricas saírem só no espaço em branco da margem (22/12/2026). O
 * Ghostscript desenha as páginas em cinza a 36 dpi, com as camadas como na tela, e a leitura é por contagem de pixels: nada do texto é lido nem
 * guardado, e as imagens somem com close(). Sem o Ghostscript (opcional na hospedagem compartilhada), open() devolve null.
 */
class PageInk
{
    protected const DPI = 36;

    /** Diferença mínima de cinza para o fundo da página (a cor mais comum dela) que conta como conteúdo. */
    protected const CONTRAST = 32;

    /** Pixels isolados aceitos num espaço em branco (sujeira de documento escaneado). */
    protected const SPECKS = 1;

    /** @var array{page: int, w: int, h: int, data: string, ink: list<string>}|null a última página lida */
    protected ?array $current = null;

    protected function __construct(protected string $dir) {}

    /** Caminho do Ghostscript, ou null quando o servidor não tem. */
    public static function ghostscript(): ?string
    {
        return Hosting::canSpawn() ? Hosting::binary(config('services.ghostscript.binary'), 'gs') : null;
    }

    public static function open(string $pdf): ?self
    {
        $gs = self::ghostscript();
        if (! $gs) {
            return null;
        }
        $dir = sys_get_temp_dir().'/odr'.bin2hex(random_bytes(8));
        File::makeDirectory($dir, 0700);
        $ink = new self($dir);
        $process = new Process([$gs, '-q', '-dSAFER', '-dBATCH', '-dNOPAUSE', '-dUseCropBox', '-dPrinted=false', '-sDEVICE=pgmraw', '-r'.self::DPI,
            '-dTextAlphaBits=4', '-dGraphicsAlphaBits=4', "-sOutputFile={$dir}/%d.pgm", $pdf], null, ['TMPDIR' => $dir], null, 120); // o que ele guarda no meio do caminho some com a pasta
        try {
            $code = $process->run();
        } catch (\Throwable) {
            $code = -1;
        }
        if ($code !== 0) {
            $ink->close();

            return null;
        }

        return $ink;
    }

    /**
     * O retângulo (em pontos, a partir do canto superior esquerdo da página de $pageWidth × $pageHeight) está em branco?
     * Página que não pôde ser lida conta como em branco.
     */
    public function blank(int $page, float $pageWidth, float $pageHeight, float $x, float $y, float $w, float $h): bool
    {
        $p = $this->page($page);
        if (! $p) {
            return true;
        }
        $left = max(0, (int) floor($x / $pageWidth * $p['w']));
        $right = min($p['w'], (int) ceil(($x + $w) / $pageWidth * $p['w']));
        $top = max(0, (int) floor($y / $pageHeight * $p['h']));
        $bottom = min($p['h'], (int) ceil(($y + $h) / $pageHeight * $p['h']));
        $found = 0;
        for ($row = $top; $row < $bottom && $right > $left; $row++) {
            $line = substr($p['data'], $row * $p['w'] + $left, $right - $left);
            $found += strlen($line) - strlen(str_replace($p['ink'], '', $line));
        }

        return $found <= self::SPECKS;
    }

    public function close(): void
    {
        $this->current = null;
        File::deleteDirectory($this->dir);
    }

    /** @return array{page: int, w: int, h: int, data: string, ink: list<string>}|null */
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
        $background = (int) array_search(max($levels), $levels, true);
        $ink = array_map('chr', array_filter(array_keys($levels), fn (int $level) => $level < max(128, $background - self::CONTRAST)));

        return $this->current = ['page' => $page, 'w' => $w, 'h' => $h, 'data' => $data, 'ink' => array_values($ink)];
    }
}
