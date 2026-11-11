<?php

namespace App\Services\Proofs\Seal;

/**
 * Leitura mínima da estrutura de um PDF com tabela xref clássica (a do DomPDF): trailer, offsets dos objetos
 * (seguindo /Prev) e dicionários de objetos. Usada para acrescentar a assinatura como atualização incremental,
 * sem regravar nenhum byte do arquivo original.
 */
class PdfStructure
{
    /** @var array<int, int> número do objeto => offset */
    public array $offsets = [];

    public string $trailer = '';

    public int $startxref = 0;

    public function __construct(public readonly string $pdf)
    {
        if (! preg_match_all('/startxref\s+(\d+)\s+%%EOF/', $pdf, $m)) {
            throw new \UnexpectedValueException('PDF sem startxref.');
        }
        $this->startxref = (int) end($m[1]);
        $pos = $this->startxref;
        $seen = [];
        $first = true;
        while ($pos !== null && ! isset($seen[$pos])) {
            $seen[$pos] = true;
            if (substr($pdf, $pos, 4) !== 'xref') {
                throw new \UnexpectedValueException('PDF com xref em fluxo (não suportado sem normalização).');
            }
            $tpos = strpos($pdf, 'trailer', $pos);
            if ($tpos === false) {
                throw new \UnexpectedValueException('PDF sem trailer.');
            }
            $this->parseXref(substr($pdf, $pos + 4, $tpos - $pos - 4));
            $dictStart = strpos($pdf, '<<', $tpos);
            $dict = $this->dictAt($dictStart);
            if ($first) {
                $this->trailer = $dict;
                $first = false;
            }
            $pos = preg_match('/\/Prev\s+(\d+)/', $dict, $pm) ? (int) $pm[1] : null;
        }
    }

    protected function parseXref(string $table): void
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($table));
        $i = 0;
        $n = count($lines);
        while ($i < $n) {
            if (! preg_match('/^(\d+)\s+(\d+)$/', trim($lines[$i]), $h)) {
                $i++;

                continue;
            }
            [$start, $count] = [(int) $h[1], (int) $h[2]];
            $i++;
            for ($k = 0; $k < $count && $i < $n; $k++, $i++) {
                if (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])/', trim($lines[$i]), $e) && $e[3] === 'n' && ! isset($this->offsets[$start + $k])) {
                    $this->offsets[$start + $k] = (int) $e[1];
                }
            }
        }
    }

    public function trailerRef(string $key): ?array
    {
        return preg_match('/\/'.$key.'\s+(\d+)\s+(\d+)\s+R/', $this->trailer, $m) ? [(int) $m[1], (int) $m[2]] : null;
    }

    public function size(): int
    {
        return preg_match('/\/Size\s+(\d+)/', $this->trailer, $m) ? (int) $m[1] : 0;
    }

    /** Dicionário (texto "<<...>>") do objeto indireto. */
    public function objectDict(int $num): string
    {
        $off = $this->offsets[$num] ?? null;
        if ($off === null || ! preg_match('/\G\s*'.$num.'\s+\d+\s+obj\s*/', $this->pdf, $m, 0, $off)) {
            throw new \UnexpectedValueException("Objeto {$num} não encontrado.");
        }
        $start = $off + strlen($m[0]);
        if (substr($this->pdf, $start, 2) !== '<<') {
            throw new \UnexpectedValueException("Objeto {$num} não é um dicionário.");
        }

        return $this->dictAt($start);
    }

    /** Corpo bruto de um objeto que não é dicionário (ex.: array de /Annots). */
    public function objectBody(int $num): string
    {
        $off = $this->offsets[$num] ?? null;
        if ($off === null || ! preg_match('/\G\s*'.$num.'\s+\d+\s+obj\s*(.*?)\s*endobj/s', $this->pdf, $m, 0, $off)) {
            throw new \UnexpectedValueException("Objeto {$num} não encontrado.");
        }

        return $m[1];
    }

    public function dictAt(int $start): string
    {
        return substr($this->pdf, $start, self::matchingEnd($this->pdf, $start) - $start);
    }

    /** Posição logo depois do ">>" que fecha o "<<" em $start (ignora strings literais e hexadecimais). */
    public static function matchingEnd(string $s, int $start): int
    {
        $depth = 0;
        $len = strlen($s);
        for ($i = $start; $i < $len; $i++) {
            $c = $s[$i];
            if ($c === '(') {
                $paren = 1;
                for ($i++; $i < $len && $paren > 0; $i++) {
                    if ($s[$i] === '\\') {
                        $i++;
                    } elseif ($s[$i] === '(') {
                        $paren++;
                    } elseif ($s[$i] === ')') {
                        $paren--;
                    }
                }
                $i--;
            } elseif ($c === '<' && ($s[$i + 1] ?? '') === '<') {
                $depth++;
                $i++;
            } elseif ($c === '>' && ($s[$i + 1] ?? '') === '>') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    return $i + 1;
                }
            } elseif ($c === '<') {
                $close = strpos($s, '>', $i);
                $i = $close === false ? $len : $close;
            } elseif ($c === '%') {
                $eol = strcspn($s, "\r\n", $i);
                $i += $eol;
            }
        }
        throw new \UnexpectedValueException('Dicionário do PDF sem fechamento.');
    }

    /**
     * Valor bruto de uma chave no nível de cima do dicionário (null quando ausente).
     *
     * @return array{0: int, 1: int}|null início e fim do valor dentro do texto do dicionário
     */
    public static function topLevelValue(string $dict, string $key): ?array
    {
        $len = strlen($dict);
        $depth = 0;
        for ($i = 0; $i < $len; $i++) {
            $c = $dict[$i];
            if ($c === '(') {
                $paren = 1;
                for ($i++; $i < $len && $paren > 0; $i++) {
                    if ($dict[$i] === '\\') {
                        $i++;
                    } elseif ($dict[$i] === '(') {
                        $paren++;
                    } elseif ($dict[$i] === ')') {
                        $paren--;
                    }
                }
                $i--;
            } elseif ($c === '<' && ($dict[$i + 1] ?? '') === '<') {
                $depth++;
                $i++;
            } elseif ($c === '>' && ($dict[$i + 1] ?? '') === '>') {
                $depth--;
                $i++;
            } elseif ($c === '<') {
                $close = strpos($dict, '>', $i);
                $i = $close === false ? $len : $close;
            } elseif ($c === '[') {
                $depth++;
            } elseif ($c === ']') {
                $depth--;
            } elseif ($c === '/' && $depth === 1 && preg_match('/\G\/'.preg_quote($key, '/').'(?![A-Za-z0-9#._-])\s*/', $dict, $m, 0, $i)) {
                $vs = $i + strlen($m[0]);
                $ve = self::valueEnd($dict, $vs);

                return [$vs, $ve];
            }
        }

        return null;
    }

    protected static function valueEnd(string $s, int $i): int
    {
        if (substr($s, $i, 2) === '<<') {
            return self::matchingEnd($s, $i);
        }
        if ($s[$i] === '[') {
            $depth = 0;
            for ($k = $i, $len = strlen($s); $k < $len; $k++) {
                if ($s[$k] === '[') {
                    $depth++;
                } elseif ($s[$k] === ']' && --$depth === 0) {
                    return $k + 1;
                }
            }
        }
        if (preg_match('/\G\d+\s+\d+\s+R/', $s, $m, 0, $i) || preg_match('/\G[^\s\/\[\]<>()]+/', $s, $m, 0, $i) || preg_match('/\G\/[^\s\/\[\]<>()]+/', $s, $m, 0, $i)) {
            return $i + strlen($m[0]);
        }

        return $i;
    }

    /** Primeira página (desce pela árvore /Pages). */
    public function firstPage(): int
    {
        $root = $this->trailerRef('Root') ?? throw new \UnexpectedValueException('PDF sem /Root.');
        $node = $this->refIn($this->objectDict($root[0]), 'Pages');
        for ($guard = 0; $guard < 32 && $node; $guard++) {
            $dict = $this->objectDict($node);
            if (preg_match('/\/Type\s*\/Page(?![s])/', $dict)) {
                return $node;
            }
            $kids = self::topLevelValue($dict, 'Kids');
            if (! $kids || ! preg_match('/(\d+)\s+\d+\s+R/', substr($dict, $kids[0], $kids[1] - $kids[0]), $m)) {
                break;
            }
            $node = (int) $m[1];
        }
        throw new \UnexpectedValueException('Página não encontrada no PDF.');
    }

    public function refIn(string $dict, string $key): ?int
    {
        $v = self::topLevelValue($dict, $key);

        return $v && preg_match('/^(\d+)\s+\d+\s+R/', substr($dict, $v[0], $v[1] - $v[0]), $m) ? (int) $m[1] : null;
    }
}
