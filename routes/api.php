<?php

use App\Http\Controllers\Api\EnvelopeApiController;
use App\Services\Site\PlanCatalog;
use Illuminate\Support\Facades\Route;

// API REST própria (ver docs/openapi.yaml). Autenticação: Bearer token pessoal (Configurações › API), sempre de uma conta.
Route::prefix('v1')->middleware(['auth.token', 'throttle:api'])->name('api.')->group(function () {
    Route::get('/envelopes', [EnvelopeApiController::class, 'index'])->name('envelopes.index');
    Route::post('/envelopes', [EnvelopeApiController::class, 'store'])->name('envelopes.store');
    Route::get('/envelopes/{envelope}', [EnvelopeApiController::class, 'show'])->name('envelopes.show');
    Route::post('/envelopes/{envelope}/send', [EnvelopeApiController::class, 'send'])->name('envelopes.send');
    Route::post('/envelopes/{envelope}/resend', [EnvelopeApiController::class, 'resend'])->name('envelopes.resend');
    Route::post('/envelopes/{envelope}/void', [EnvelopeApiController::class, 'void'])->name('envelopes.void');
    Route::get('/envelopes/{envelope}/audit-events', [EnvelopeApiController::class, 'audit'])->name('envelopes.audit');
    Route::get('/envelopes/{envelope}/documents/{kind}', [EnvelopeApiController::class, 'download'])->name('envelopes.download');
});

// Catálogo público de planos (mesmos dados do site odsign.com.br/planos, vindos de Superadmin › Planos).
Route::get('/public/plans', fn (PlanCatalog $catalog) => response()->json($catalog->toArray(), 200, ['Cache-Control' => 'public, max-age=60'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
    ->middleware('throttle:60,1')->name('api.public.plans');
