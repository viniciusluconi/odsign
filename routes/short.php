<?php

use App\Services\Notifier;
use Illuminate\Support\Facades\Route;

/*
 * Domínio curto dos links da assinatura (config('site.short_domain'), ex.: ods.li), registrado em bootstrap/app.php
 * com o grupo 'short' (sem sessão nem cookies). Só redireciona para o app; formatos em App\Support\ShortLink.
 */

Route::get('/', fn () => redirect()->away(filled(config('site.domain')) ? 'https://'.config('site.domain') : rtrim((string) config('app.url'), '/')))->name('home');
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('robots');

// Verificação pública: o código (início do SHA-256 em base62) é resolvido pela tela de verificação do app.
Route::get('/v/{code}', fn (string $code) => redirect()->away(Notifier::url('verify.show', $code)))
    ->where('code', '[0-9A-Za-z]{11}')->name('verify');

// Link pessoal de assinatura: o próprio token (11 caracteres; os antigos, de 40, continuam valendo até expirar).
Route::get('/{token}', fn (string $token) => redirect()->away(Notifier::url('signing.show', $token)))
    ->where('token', '[A-Za-z0-9]{11,80}')->middleware('throttle:signing')->name('signing');

Route::any('/{any}', fn () => abort(404))->where('any', '.*')->name('fallback');
