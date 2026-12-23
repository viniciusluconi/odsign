<?php

namespace App\Models;

use App\Support\Dates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * Documento assinado de um envelope que foi excluído (23/12/2026): só o SHA-256 e a data da conclusão, sem o envelope, a conta nem
 * nome de ninguém. Quem assinou e tem o PDF verdadeiro lê na verificação pública que ele foi concluído no ODSign naquela data, em
 * vez de "não encontrado ou alterado". Vale para o que é excluído desde então, por YEARS anos da conclusão (Política de
 * privacidade, seção 9).
 */
class ErasedDocument extends Model
{
    use MassPrunable;

    public const YEARS = 10;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'sha256';

    protected $keyType = 'string';

    protected $guarded = [];

    public function prunable(): Builder
    {
        return static::whereDate('completed_on', '<', now()->subYears(self::YEARS)->toDateString());
    }

    /** @param  Builder<Envelope>  $envelopes  os que vão ser excluídos, na mesma transação */
    public static function remember(Builder $envelopes): void
    {
        $envelopes->where('status', 'completed')->whereNotNull('final_sha256')->whereNotNull('completed_at')->with('sender:id,timezone')
            ->select(['id', 'sender_id', 'final_sha256', 'completed_at'])
            // A data impressa na trilha, no fuso de quem enviou.
            ->chunkById(500, fn (Collection $chunk) => static::insertOrIgnore($chunk->map(fn (Envelope $e) => [
                'sha256' => $e->final_sha256, 'completed_on' => $e->completed_at->copy()->timezone($e->sender?->timezone ?: Dates::tz())->toDateString(),
            ])->all()));
    }
}
