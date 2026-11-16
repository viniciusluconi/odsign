<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Envelope;
use App\Services\EnvelopeService;
use App\Services\Pdf\DocumentConverter;
use App\Services\Storage\DocumentStorage;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    public function __construct(protected EnvelopeService $service) {}

    public function store(Request $request, Envelope $envelope)
    {
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        $exts = ['pdf', ...DocumentConverter::IMAGES, ...(feature('docx_conversion') ? DocumentConverter::OFFICE : [])];
        // Conteúdo (mimes) e nome (extensions): o conversor escolhe o caminho pela extensão do nome, então um PDF chamado
        // ".docx" não pode chegar à conversão com a funcionalidade desligada.
        $unsupported = 'Formato não suportado. Use: '.implode(', ', $exts).'.';
        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'max:25600', 'mimes:'.implode(',', $exts), 'extensions:'.implode(',', $exts)],
        ], ['files.*.mimes' => $unsupported, 'files.*.extensions' => $unsupported, 'files.*.max' => 'Arquivo acima de 25 MB.']);

        $docs = [];
        foreach ($request->file('files') as $file) {
            try {
                $docs[] = Presenter::document($this->service->addDocument($envelope, $file));
            } catch (\RuntimeException $e) {
                throw ValidationException::withMessages(['files' => $e->getMessage()]);
            }
        }

        return $request->wantsJson() ? response()->json(['documents' => $docs, 'subject' => $envelope->fresh()->subject]) : back();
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

    public function reorder(Request $request, Envelope $envelope)
    {
        abort_unless($request->user()->isAdmin() || $envelope->sender_id === $request->user()->id, 403);
        $data = $request->validate(['ids' => ['required', 'array']]);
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
