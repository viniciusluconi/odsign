<?php

namespace App\Support;

use App\Models\Envelope;
use App\Models\Recipient;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Planilha CSV de envelopes, a mesma na lista de envelopes e nos Relatórios: todos os do filtro, sem limite de linhas. */
class EnvelopeCsv
{
    /** Envelopes lidos por vez: a memória não cresce com o tamanho da planilha. */
    private const CHUNK = 500;

    /** @param  Builder<Envelope>  $query  os envelopes já filtrados e na ordem da planilha */
    public static function download(Builder $query, string $prefix = 'envelopes'): StreamedResponse
    {
        // Quais são, agora, com a conta e a permissão do pedido; as linhas saem depois, já fora dele, e só por estes ids.
        $ids = $query->toBase()->pluck('id');

        return Csv::download(
            $prefix.'-'.now(Dates::tz())->format('Ymd-His').'.csv',
            ['ID', 'Assunto', 'Situação', 'Categoria', 'Remetente', 'Destinatários', 'Enviado em', 'Concluído em', 'Última alteração'],
            function () use ($ids) {
                $limit = (int) ini_get('max_execution_time');
                foreach ($ids->chunk(self::CHUNK) as $chunk) {
                    // O tempo do pedido recomeça a cada bloco: uma conta grande não fica com a planilha pela metade.
                    if ($limit > 0) {
                        set_time_limit($limit);
                    }
                    $envelopes = Envelope::withoutGlobalScopes()->with(['recipients', 'sender'])->whereIn('id', $chunk)->get()->keyBy('id');
                    foreach ($chunk as $id) {
                        if ($e = $envelopes->get($id)) {
                            yield self::row($e);
                        }
                    }
                }
            },
        );
    }

    /** @return list<string|null> */
    private static function row(Envelope $e): array
    {
        return [$e->id, $e->subject, $e->statusLabel(), $e->category, $e->sender?->name, $e->recipients->map(fn (Recipient $r) => "{$r->name} <{$r->contactLabel()}>")->implode(', '),
            Dates::dateTime($e->sent_at), Dates::dateTime($e->completed_at), Dates::dateTime($e->updated_at)];
    }
}
