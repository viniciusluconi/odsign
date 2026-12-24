<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma leitura do documento pela IA (Preencher com IA): conta no limite do mês da conta e guarda o uso e o custo estimado.
 * Nunca guarda nada do documento nem da resposta (as sugestões ficam em envelopes.ai_extraction até o envio e, nos apps, só até
 * o aparelho recebê-las: UploadedReadings).
 */
class AiReading extends Model
{
    use HasNumericKey;

    protected $guarded = ['id'];

    protected $casts = ['cost_usd' => 'float'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }

    /**
     * A IA respondeu: o uso, o custo estimado e quantas pessoas ela sugeriu (nunca quem são).
     *
     * @param  array{result: array<string, mixed>, model: string, input_tokens: int, output_tokens: int, pages: int, pages_sent: int}  $out
     */
    public function finish(array $out, string $asked, float $started): void
    {
        [$in, $price] = config("ai.prices.{$out['model']}") ?? config("ai.prices.{$asked}") ?? [0, 0];
        $this->update([
            'status' => 'done', 'model' => $out['model'], 'pages' => $out['pages'], 'pages_sent' => $out['pages_sent'],
            'input_tokens' => $out['input_tokens'], 'output_tokens' => $out['output_tokens'],
            'cost_usd' => round(($out['input_tokens'] * $in + $out['output_tokens'] * $price) / 1_000_000, 6),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'suggested' => count($out['result']['recipients']),
        ]);
    }
}
