<?php

namespace App\Services\Proofs;

use App\Models\Envelope;
use App\Models\EnvelopeCertificate;
use App\Models\EnvelopeProof;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use Illuminate\Support\Facades\DB;

/**
 * Comprovante de conclusão sem o selo. Sai na conclusão, quando o carimbo do tempo e o selo ainda estão na fila, e é gerado de novo
 * quando eles se resolvem e não há selo a caminho: o comprovante publicado diz a situação de verdade (o selado já sai com ela e
 * nunca é regravado). Cada versão tem o próprio arquivo, e todas são reconhecidas na verificação pública.
 */
class CompletionCertificate
{
    public function __construct(protected PdfService $pdf, protected DocumentStorage $storage) {}

    /** Gera e grava o comprovante de agora. Devolve o caminho, que leva o SHA-256 do arquivo. */
    public function write(Envelope $envelope): string
    {
        $bytes = $this->pdf->certificate($envelope);

        return $this->storage->put("envelopes/{$envelope->account_id}/{$envelope->id}/comprovante-".substr(hash('sha256', $bytes), 0, 16).'.pdf', $bytes);
    }

    /**
     * Uma prova foi emitida ou falhou de vez: o comprovante sem selo passa a dizer isso. Com o selo emitido ou ainda na fila, nada
     * muda aqui. O dos envelopes concluídos antes de 22/12/2026 (certificate.pdf) fica como foi entregue.
     */
    public function refresh(EnvelopeProof $settled): void
    {
        $envelope = Envelope::withoutGlobalScopes()->find($settled->envelope_id);
        $seal = $envelope?->proof('seal');
        if (! $envelope || $envelope->status !== 'completed' || ! preg_match('#/comprovante-[0-9a-f]{16}\.pdf$#', (string) $envelope->certificate_path) || in_array($seal?->status, ['issued', 'pending'], true)) {
            return;
        }
        $path = $this->write($envelope);
        DB::transaction(function () use ($envelope, $path) {
            Envelope::withoutGlobalScopes()->whereKey($envelope->id)->lockForUpdate()->first();
            // Selo emitido enquanto o comprovante era gerado: o publicado é o selado.
            if (! EnvelopeProof::withoutGlobalScopes()->where('envelope_id', $envelope->id)->where('kind', 'seal')->where('status', 'issued')->exists()) {
                $envelope->forceFill(['certificate_path' => $path])->saveQuietly();
            }
        });
    }

    /**
     * Registra o SHA-256 do comprovante entregue. Uma falha do banco aqui não impede o download.
     */
    public static function remember(Envelope $envelope, string $bytes): void
    {
        rescue(fn () => EnvelopeCertificate::query()->insertOrIgnore(['sha256' => hash('sha256', $bytes), 'envelope_id' => $envelope->id, 'created_at' => now()]));
    }

    /** Envelope concluído a que pertence o comprovante com este SHA-256. */
    public static function find(string $sha256): ?Envelope
    {
        $id = rescue(fn () => EnvelopeCertificate::query()->whereKey($sha256)->value('envelope_id'));

        return $id ? Envelope::query()->where('status', 'completed')->find($id) : null;
    }
}
