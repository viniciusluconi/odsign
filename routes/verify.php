<?php

use App\Http\Controllers\RobotsController;
use App\Http\Controllers\VerifyController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Verificação pública no domínio próprio (config('site.verify_domain'), verificar.odsign.com.br), registrada em
 * bootstrap/app.php com o grupo 'web' (a página é Inertia e o envio do PDF passa pelo CSRF e pelo ScanUploads). Os
 * endereços antigos (APP_URL/verificar/{hash}, impressos nos PDFs já emitidos) redirecionam para cá (routes/web.php).
 * Sem o domínio (VERIFY_DOMAIN vazio), as mesmas rotas ficam em APP_URL/verificar, sem o robots.txt e o "pega-tudo".
 */

$ownDomain = filled(config('site.verify_domain'));

if ($ownDomain) {
    Route::get('/robots.txt', [RobotsController::class, 'verify'])->name('verify.robots');
}
// Verificação de arquivo enviado (público): confere carimbo e selo com o OpenSSL sobre até 30 MB; limitado por IP.
Route::post('/', [VerifyController::class, 'check'])->middleware('throttle:20,1')->name('verify.check');
// Hash SHA-256 (64 dígitos) ou o código curto de comprovantes antigos (11 caracteres).
Route::get('/{hash?}', [VerifyController::class, 'show'])->where('hash', '[0-9A-Za-z]{11}|[0-9A-Fa-f]{64}')->name('verify.show');

// Nenhuma outra tela do app responde neste domínio: o resto (logo, favicon, entrar) vai ao mesmo caminho no APP_URL.
if ($ownDomain) {
    Route::any('/{any}', fn (Request $request, string $any) => Inertia::location(rtrim((string) config('app.url'), '/').'/'.$any.($request->getQueryString() ? '?'.$request->getQueryString() : '')))
        ->where('any', '.*')->name('verify.fallback');
}
