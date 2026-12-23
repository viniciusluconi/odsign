<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\AiReading;
use App\Models\Envelope;
use App\Services\Ai\AiReadingFailed;
use App\Services\Ai\AiReadings;
use App\Services\Ai\RecipientExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Preencher com IA: lê o documento do envelope e grava as sugestões de destinatários em envelopes.ai_extraction, que
 * Preparar consulta a cada 1,5 s. Fila padrão (a pessoa espera na tela) e uma tentativa só: falhou, a tela cai no
 * preenchimento manual. Nunca grava o texto do documento nem a resposta bruta, nem no log.
 */
class ExtractRecipients implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $readingId)
    {
        // O tempo da leitura e mais um minuto para buscar os documentos e juntar as páginas: o limite do job encerra o processo da
        // fila, então a leitura desiste sempre antes dele.
        $this->timeout = (int) config('ai.timeout', 60) + 60;
    }

    public function handle(RecipientExtractor $extractor): void
    {
        $reading = AiReading::find($this->readingId);
        if (! $reading || $reading->status !== 'pending') {
            return;
        }
        $envelope = Envelope::withoutGlobalScopes()->find($reading->envelope_id);
        // Envelope excluído ou enviado enquanto a leitura esperava: nada a ler (e nada a gravar nele).
        if (! $envelope || ! $envelope->isDraft() || ($envelope->ai_extraction['reading_id'] ?? null) !== $reading->id) {
            $reading->update(['status' => 'failed', 'error' => 'Envelope enviado ou excluído antes da leitura.']);

            return;
        }
        $integration = AiReadings::integration();
        $started = microtime(true);
        try {
            if (! $integration) {
                throw new AiReadingFailed('Integração Anthropic desligada.');
            }
            $out = $extractor->extract($envelope, (string) $integration->credential('api_key'), AiReadings::model($integration));
        } catch (\Throwable $e) {
            $reading->fill(['duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
            $this->giveUp($reading, $envelope, $e instanceof AiReadingFailed ? $e->getMessage() : 'Erro inesperado: '.class_basename($e));

            return;
        }

        [$in, $outPrice] = config("ai.prices.{$out['model']}") ?? config('ai.prices.'.AiReadings::model($integration)) ?? [0, 0];
        $reading->update([
            'status' => 'done', 'model' => $out['model'], 'pages' => $out['pages'], 'pages_sent' => $out['pages_sent'],
            'input_tokens' => $out['input_tokens'], 'output_tokens' => $out['output_tokens'],
            'cost_usd' => round(($out['input_tokens'] * $in + $out['output_tokens'] * $outPrice) / 1_000_000, 6),
            'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            'suggested' => count($out['result']['recipients']),
        ]);
        $this->store($envelope, $reading, ['status' => 'done', 'finished_at' => now()->toIso8601String()] + $out['result']);
        // Só a contagem: o log de atividades nunca leva nomes nem dados lidos do documento.
        ActivityLog::record('ai_suggested', $envelope, ['suggested' => count($out['result']['recipients'])], 'Destinatários sugeridos pela IA', system: true);
    }

    /** O processo da fila parou no meio da leitura: o motivo fica registrado, e a tela segue no preenchimento manual. */
    public function failed(?\Throwable $e): void
    {
        $reading = AiReading::find($this->readingId);
        $envelope = $reading ? Envelope::withoutGlobalScopes()->find($reading->envelope_id) : null;
        if ($envelope && $reading->status === 'pending') {
            $this->giveUp($reading, $envelope, 'A fila parou antes de a leitura terminar.');
        }
    }

    protected function giveUp(AiReading $reading, Envelope $envelope, string $reason): void
    {
        Log::warning('Preencher com IA: leitura falhou', ['reading' => $reading->id, 'envelope' => $envelope->id, 'error' => Str::limit($reason, 300)]);
        $reading->update(['status' => 'failed', 'error' => Str::limit($reason, 500)]);
        $this->store($envelope, $reading, ['status' => 'failed', 'error' => RecipientExtractor::GENERIC_ERROR]);
    }

    /** Grava o resultado se o envelope ainda espera esta leitura (outra pode ter começado, ou ele pode ter saído). */
    protected function store(Envelope $envelope, AiReading $reading, array $extraction): void
    {
        $fresh = Envelope::withoutGlobalScopes()->find($envelope->id);
        if ($fresh && $fresh->isDraft() && ($fresh->ai_extraction['reading_id'] ?? null) === $reading->id) {
            $fresh->forceFill(['ai_extraction' => ['reading_id' => $reading->id] + $extraction])->save();
        }
    }
}
