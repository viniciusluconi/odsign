<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Field;
use App\Services\AuditLogger;
use App\Services\SigningService;
use App\Services\Storage\DocumentStorage;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Experiência de assinatura pública (link seguro enviado por e-mail, sem login). */
class SigningController extends Controller
{
    public function __construct(protected SigningService $signing) {}

    public function show(string $token): Response
    {
        $r = $this->signing->resolve($token);
        $e = $this->signing->envelopeFor($r);
        $state = $this->signing->state($r);
        $needsCode = $r->access_code && ! session("signing.code.{$r->id}");

        if ($state === 'sign' && ! $needsCode) {
            $this->signing->open($r);
        }

        $user = auth()->user();
        $default = $user && $user->email === $r->email ? $user->defaultSignature() : null;

        return Inertia::render('Signing/Show', [
            'token' => $token,
            'state' => $state,
            'needsCode' => $needsCode,
            'needsConsent' => ! $r->consent_at,
            'envelope' => [
                'id' => $e->id,
                'subject' => $e->subject,
                'message' => $e->message,
                'sender' => ['name' => $e->sender?->name, 'email' => $e->sender?->email],
                'status' => $e->status,
                'void_reason' => $e->status === 'voided' ? $e->void_reason : null,
                'has_final' => (bool) $e->final_document_path,
                'expires_at' => Presenter::date($e->expires_at),
            ],
            'recipient' => [
                'id' => $r->id,
                'name' => $r->name,
                'email' => $r->email,
                'type' => $r->type,
                'initials' => mb_strtoupper(collect(preg_split('/\s+/', trim((string) $r->name)))->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(3)->implode('')),
                'private_message' => $r->private_message,
                'has_signature' => (bool) $r->signature_path,
                'signature_image' => $state === 'sign' ? $this->dataUri($r->signature_path) : null,
                'initials_image' => $state === 'sign' ? $this->dataUri($r->initials_path) : null,
            ],
            'documents' => $needsCode ? [] : $e->documents->map(fn (Document $d) => Presenter::document($d, route('signing.document', [$token, $d->id])))->values(),
            'fields' => $needsCode || $state !== 'sign' ? [] : $r->fields()->get()->map(fn (Field $f) => Presenter::field($f, true))->values(),
            'savedSignature' => $default ? ['full_name' => $default->full_name, 'initials' => $default->initials, 'type' => $default->type, 'font' => $default->font] : null,
        ]);
    }

    protected function dataUri(?string $path): ?string
    {
        try {
            return $path ? 'data:image/png;base64,'.base64_encode(app(DocumentStorage::class)->get($path)) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function accessCode(Request $request, string $token)
    {
        $r = $this->signing->resolve($token);
        $request->validate(['code' => ['required', 'string']]);
        if (! $this->signing->checkAccessCode($r, $request->input('code'))) {
            return back()->withErrors(['code' => 'Código de acesso incorreto.']);
        }
        session(["signing.code.{$r->id}" => true]);

        return redirect()->route('signing.show', $token);
    }

    public function consent(string $token)
    {
        $this->signing->consent($this->signing->resolve($token));

        return back();
    }

    public function document(string $token, Document $document, DocumentStorage $storage)
    {
        $r = $this->signing->resolve($token);
        abort_unless($document->envelope_id === $r->envelope_id, 404);
        abort_if($r->access_code && ! session("signing.code.{$r->id}"), 403);

        return response($storage->get($document->pdf_path), 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    public function field(Request $request, string $token, Field $field)
    {
        $r = $this->signing->resolve($token);
        $request->validate(['value' => ['nullable', 'string', 'max:4000']]);
        $field = $this->signing->saveField($r, $field, $request->input('value'));

        return response()->json(['id' => $field->id, 'value' => $field->value]);
    }

    public function adopt(Request $request, string $token)
    {
        $r = $this->signing->resolve($token);
        $data = $request->validate([
            'type' => ['required', 'in:style,draw,upload'],
            'full_name' => ['required', 'string', 'max:150'],
            'initials' => ['required', 'string', 'max:10'],
            'signature' => ['required', 'string'],
            'initials_image' => ['nullable', 'string'],
            'font' => ['nullable', 'string', 'max:50'],
            'remember' => ['boolean'],
        ]);
        $this->signing->consent($r);
        $this->signing->adopt($r, $data['type'], $data['signature'], $data['initials_image'] ?? null, $data['full_name'], $data['initials']);

        // Usuário logado que é o próprio destinatário pode guardar a assinatura para reutilizar.
        $user = auth()->user();
        if ($user && $user->email === $r->email && ($data['remember'] ?? true)) {
            $r->refresh();
            $user->signatures()->update(['is_default' => false]);
            $user->signatures()->create([
                'full_name' => $data['full_name'], 'initials' => $data['initials'], 'type' => $data['type'], 'font' => $data['font'] ?? null,
                'signature_path' => $r->signature_path, 'initials_path' => $r->initials_path, 'is_default' => true,
            ]);
        }

        return response()->json(['ok' => true, 'fields' => $r->fields()->get()->map(fn (Field $f) => Presenter::field($f, true))->values()]);
    }

    public function finish(string $token)
    {
        $r = $this->signing->resolve($token);
        $this->signing->finish($r);

        return redirect()->route('signing.show', $token);
    }

    public function decline(Request $request, string $token)
    {
        $r = $this->signing->resolve($token);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Informe o motivo da recusa.']);
        $this->signing->decline($r, $data['reason']);

        return redirect()->route('signing.show', $token);
    }

    public function download(string $token, string $kind, DocumentStorage $storage)
    {
        $r = $this->signing->resolve($token);
        $e = $r->envelope;
        abort_unless($e->status === 'completed' && $e->final_document_path && in_array($kind, ['final', 'certificate'], true), 404);
        app(AuditLogger::class)->log($e, 'downloaded', "{$r->name} transferiu o documento ({$kind})", $r);
        $path = $kind === 'final' ? $e->final_document_path : $e->certificate_path;
        $name = Str::slug($e->subject ?: 'documento').($kind === 'final' ? '-assinado.pdf' : '-certificado.pdf');

        return response($storage->get($path), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
    }
}
