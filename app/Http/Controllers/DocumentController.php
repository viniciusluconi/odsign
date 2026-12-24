<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\NeedsAccount;
use App\Models\Document;
use App\Models\Envelope;
use App\Services\Ai\AiReadings;
use App\Services\AuditLogger;
use App\Services\DraftVersion;
use App\Services\EnvelopeService;
use App\Services\Pdf\PdfService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Support\DocumentUploads;
use App\Support\Downloads;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller implements HasMiddleware
{
    use NeedsAccount;

    public function __construct(protected EnvelopeService $service) {}

    public function store(Request $request, Envelope $envelope, DraftVersion $versions, AiReadings $ai)
    {
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        DocumentUploads::validate($request);
        $before = $versions->of($envelope);

        $docs = [];
        foreach ($request->file('files') as $file) {
            try {
                $docs[] = Presenter::document($this->service->addDocument($envelope, $file));
            } catch (DocumentStorageException $e) {
                throw ValidationException::withMessages(['files' => $e->getMessage()]);
            }
        }

        $ask = $ai->offer($envelope, $request->user());

        return $request->wantsJson() ? response()->json([
            // Preparar pergunta se a IA pode preencher quem assina.
            'ask_ai' => $ask,
            'documents' => $docs, 'subject' => $envelope->refresh()->subject,
            // O primeiro documento dá o assunto: a aba que tinha a versão de antes passa para a de agora.
            'versions' => [$before, $versions->of($envelope)],
        ]) : back();
    }

    public function show(Request $request, Envelope $envelope, Document $document, DocumentStorage $storage)
    {
        abort_unless($document->envelope_id === $envelope->id, 404);
        abort_unless($envelope->visibleTo($request->user()), 403, 'Você não tem acesso a este envelope.');

        return response($storage->get($document->pdf_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.addslashes($document->name).'"',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    /**
     * O arquivo como quem enviou mandou, só quando ele já tinha assinatura digital: é nele que ela vale. Nos outros, o Documento
     * original é o PDF que quem assina viu, e o que mais houver no arquivo (comentários, camadas) não sai.
     */
    public function uploaded(Request $request, Envelope $envelope, Document $document, DocumentStorage $storage, AuditLogger $audit)
    {
        abort_unless($document->envelope_id === $envelope->id && $document->digitally_signed, 404);
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        $bytes = $storage->get($document->original_path);
        if (! $envelope->is_template) {
            $audit->log($envelope, 'downloaded', $request->user()->name.' transferiu o documento (uploaded)');
        }

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => Downloads::disposition(Downloads::safeName($document->baseName()).'-enviado.pdf'), 'Cache-Control' => 'private, no-store']);
    }

    /**
     * Espaço em branco das páginas, para Preparar avisar antes do envio onde o carimbo e as rubricas ficam só na trilha
     * (PdfService::marginRoom). O documento guardado não muda: a conta é feita uma vez.
     */
    public function room(Request $request, Envelope $envelope, Document $document, PdfService $pdf)
    {
        abort_unless($document->envelope_id === $envelope->id, 404);
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        $key = "margin-room:2:{$document->id}:{$document->sha256}";
        $pages = Cache::get($key);
        if ($pages === null) {
            $pages = $pdf->marginRoom($envelope, $document);
            Cache::put($key, $pages, in_array(null, $pages, true) ? now()->addHour() : now()->addDays(30));
        }

        return response()->json(['pages' => $pages]);
    }

    public function reorder(Request $request, Envelope $envelope)
    {
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        // Ids numéricos (no PostgreSQL, um texto comparado à chave inteira virava erro 500).
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $this->service->reorderDocuments($envelope, $data['ids']);

        return response()->noContent();
    }

    public function destroy(Request $request, Envelope $envelope, Document $document)
    {
        abort_unless($document->envelope_id === $envelope->id, 404);
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        $this->service->removeDocument($envelope, $document);

        return $request->wantsJson() ? response()->noContent() : back();
    }
}
