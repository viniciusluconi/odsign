<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Models\AiReading;
use App\Services\Ai\AiReadingFailed;
use App\Services\Ai\AiReadings;
use App\Services\Ai\RecipientExtractor;
use App\Services\Ai\UploadedReadings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Preencher com IA nos apps do celular: lê os documentos que o app mandou antes do envio e guarda as sugestões até ele buscar
 * (UploadedReadings). Como ExtractRecipients: fila padrão, uma tentativa, e nada do documento no banco nem no log.
 */
class ReadUploadedDocuments implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $readingId)
    {
        // O tempo da leitura e mais um minuto para buscar os documentos e juntar as páginas (ver ExtractRecipients).
        $this->timeout = (int) config('ai.timeout', 60) + 60;
    }

    public function handle(RecipientExtractor $extractor, UploadedReadings $uploads): void
    {
        $reading = AiReading::find($this->readingId);
        if (! $reading || $reading->status !== 'pending') {
            return;
        }
        $integration = AiReadings::integration();
        $started = microtime(true);
        try {
            $documents = $uploads->take($reading) ?? throw new AiReadingFailed('Leitura cancelada no app antes de começar.');
            if (! $integration) {
                throw new AiReadingFailed('Integração Anthropic desligada.');
            }
            $out = $extractor->read($documents, $reading->account_id, (string) $integration->credential('api_key'), AiReadings::model($integration));
        } catch (\Throwable $e) {
            $reading->fill(['duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
            $this->giveUp($reading, $uploads, AiReadingFailed::reason($e));

            return;
        }
        $reading->finish($out, AiReadings::model($integration), $started);
        $uploads->store($reading, ['status' => 'done', 'finished_at' => now()->toIso8601String()] + $out['result']);
        // Só a contagem: o log de atividades nunca leva nomes nem dados lidos do documento.
        ActivityLog::record('ai_suggested', $reading->account, ['suggested' => count($out['result']['recipients'])], 'Destinatários sugeridos pela IA, no app do celular', system: true);
    }

    /** O processo da fila parou no meio da leitura: o motivo fica registrado, e o app segue no preenchimento manual. */
    public function failed(?\Throwable $e): void
    {
        $reading = AiReading::find($this->readingId);
        if ($reading?->status === 'pending') {
            $this->giveUp($reading, app(UploadedReadings::class), 'A fila parou antes de a leitura terminar.');
        }
    }

    protected function giveUp(AiReading $reading, UploadedReadings $uploads, string $reason): void
    {
        Log::warning('Preencher com IA nos apps: leitura falhou', ['reading' => $reading->id, 'error' => Str::limit($reason, 300)]);
        $reading->update(['status' => 'failed', 'error' => Str::limit($reason, 500)]);
        $uploads->store($reading, ['status' => 'failed', 'error' => RecipientExtractor::GENERIC_ERROR]);
    }
}
