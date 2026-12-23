<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Procura pelo nome (pessoas, envelopes pelo assunto e modelos): todas as palavras digitadas, em qualquer ordem, sem
 * diferença de acentos nem de maiúsculas ("jose silva" acha "José da Silva"), e com % e _ valendo como texto. O PostgreSQL e o SQLite não ignoram acentos no like: as letras
 * acentuadas viram a letra simples dos dois lados. No MySQL, a collation da tabela (_ci) já ignora. O apóstrofo
 * tipográfico (D’Ávila) vira o do teclado.
 */
class NameSearch
{
    private const ACCENTED = 'áàâãäåéèêëíìîïóòôõöúùûüýÿçñÁÀÂÃÄÅÉÈÊËÍÌÎÏÓÒÔÕÖÚÙÛÜÝŸÇÑ’‘';

    private const SIMPLE = 'aaaaaaeeeeiiiiooooouuuuyycnaaaaaaeeeeiiiiooooouuuuyycn\'\'';

    /** Palavras do texto que entram na procura: um nome não tem mais que isso, e o texto vem da URL. */
    private const WORDS = 12;

    /** O texto que veio no pedido, até 100 letras e só com o que o banco lê: a URL pode trazer qualquer byte ou uma lista. */
    public static function typed(Request $request, string $key = 'q'): string
    {
        $text = $request->input($key);

        return is_scalar($text) ? trim(mb_substr(str_replace("\0", '', mb_scrub((string) $text)), 0, 100)) : '';
    }

    /** Só os registros em que a coluna tem todas as palavras de `$text`. */
    public static function apply(Builder $q, string $text, string $column = 'name'): void
    {
        $sql = self::column($q, $column);
        foreach (array_slice(explode(' ', self::simple($text)), 0, self::WORDS) as $word) {
            $q->whereRaw("{$sql} like ? escape '!'", ['%'.self::escape($word).'%']);
        }
    }

    /** Antes, os nomes que começam com o texto; depois, os que têm uma palavra que começa com ele; por fim, os outros. */
    public static function rank(Builder $q, string $text, string $column = 'name'): void
    {
        $sql = self::column($q, $column);
        $like = self::escape(self::simple($text)).'%';
        $q->orderByRaw("case when {$sql} like ? escape '!' then 0 when {$sql} like ? escape '!' then 1 else 2 end", [$like, '% '.$like]);
    }

    /** O texto digitado em minúsculas, sem acentos e com um espaço só entre as palavras. */
    private static function simple(string $text): string
    {
        return mb_strtolower(strtr(Str::squish($text), self::map()));
    }

    private static function escape(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }

    /** @return array<string, string> */
    private static function map(): array
    {
        return array_combine(mb_str_split(self::ACCENTED), str_split(self::SIMPLE));
    }

    private static function column(Builder $q, string $column): string
    {
        $name = $q->getGrammar()->wrap($column);

        return match ($q->getConnection()->getDriverName()) {
            'pgsql' => "translate(lower({$name}), '".self::ACCENTED."', '".str_replace("'", "''", self::SIMPLE)."')",
            // O SQLite (testes) não tem translate, e o lower dele só alcança as letras sem acento.
            'sqlite' => array_reduce(array_keys($map = self::map()), fn (string $sql, string $letter) => "replace({$sql}, '{$letter}', '".str_replace("'", "''", $map[$letter])."')", "lower({$name})"),
            default => "replace(replace(lower({$name}), '’', ''''), '‘', '''')",
        };
    }
}
