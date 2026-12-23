<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** Planilhas CSV que as pessoas abrem no Excel em português: ponto e vírgula e a marca do UTF-8 no começo. */
class Csv
{
    public const BOM = "\xEF\xBB\xBF";

    /**
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>|\Closure(): iterable<list<mixed>>  $rows  a função é chamada já com o arquivo saindo
     */
    public static function download(string $name, array $header, iterable|\Closure $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, self::BOM);
            self::put($out, $header);
            foreach ($rows instanceof \Closure ? $rows() : $rows as $row) {
                self::put($out, $row);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  resource  $out
     * @param  list<mixed>  $cells
     */
    public static function put($out, array $cells): void
    {
        fputcsv($out, array_map(self::cell(...), $cells), ';', escape: '');
    }

    /**
     * O Excel calcula a célula que começa com =, +, - ou @ (ou com tabulação ou quebra de linha antes): um assunto assim leva
     * um apóstrofo na frente e aparece como foi escrito. Número continua número.
     */
    private static function cell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r\n]/', $value) && ! preg_match('/^[+-]?\d[\d.,]*$/', $value) ? "'".$value : $value;
    }
}
