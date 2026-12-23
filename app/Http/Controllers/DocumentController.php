<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\NeedsAccount;
use App\Models\Document;
use App\Models\Envelope;
use App\Services\DraftVersion;
use App\Services\EnvelopeService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Support\DocumentUploads;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller implements HasMiddleware
{
    use NeedsAccount;

    public function __construct(protected EnvelopeService $service) {}

    public function store(Request $request, Envelope $envelope, DraftVersion $versions)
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

        return $request->wantsJson() ? response()->json([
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
