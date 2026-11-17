<?php

namespace App\Support;

use App\Models\Envelope;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Planilha CSV de envelopes (Excel em português: ponto e vírgula e BOM do UTF-8), a mesma na lista de envelopes e nos
 * Relatórios. Carregue `recipients` e `sender` antes.
 */
class EnvelopeCsv
{
    /** @param  iterable<Envelope>  $rows */
    public static function download(iterable $rows, string $prefix = 'envelopes'): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Assunto', 'Situação', 'Categoria', 'Remetente', 'Destinatários', 'Enviado em', 'Concluído em', 'Última alteração'], ';');
            foreach ($rows as $e) {
                fputcsv($out, [$e->id, $e->subject, $e->statusLabel(), $e->category, $e->sender?->name, $e->recipients->map(fn ($r) => "{$r->name} <{$r->email}>")->implode(', '),
                    Dates::dateTime($e->sent_at), Dates::dateTime($e->completed_at), Dates::dateTime($e->updated_at)], ';');
            }
            fclose($out);
        }, $prefix.'-'.now(Dates::tz())->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
