<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Verificação pública de integridade: hash SHA-256 ou upload do PDF assinado. */
class VerifyController extends Controller
{
    public function show(?string $hash = null): Response
    {
        return Inertia::render('Verify', ['result' => $hash ? $this->lookup($hash) : null, 'hash' => $hash]);
    }

    public function check(Request $request): Response
    {
        $request->validate(['file' => ['required', 'file', 'mimes:pdf', 'max:30720']]);
        $hash = hash_file('sha256', $request->file('file')->getRealPath());

        return Inertia::render('Verify', ['result' => $this->lookup($hash), 'hash' => $hash]);
    }

    protected function lookup(string $hash): array
    {
        Tenant::clear();
        $e = preg_match('/^[a-f0-9]{64}$/i', $hash) ? Envelope::withTrashed()->where('final_sha256', strtolower($hash))->with('recipients')->first() : null;

        return $e ? [
            'valid' => true,
            'envelope_id' => strtoupper($e->id),
            'subject' => $e->subject,
            'completed_at' => $e->completed_at?->toIso8601String(),
            'signers' => $e->recipients->whereIn('status', ['completed', 'signed'])->map(fn ($r) => ['name' => $r->name, 'signed_at' => $r->signed_at?->toIso8601String()])->values(),
        ] : ['valid' => false];
    }
}
