<?php

use App\Http\Controllers\OAuth\TokenController;
use Illuminate\Support\Facades\Route;

/*
 * Servidor de autorização OAuth 2.0 (docs/integracoes/oauth.md), chamado pelo aplicativo de servidor a servidor: sem
 * sessão, cookie nem CSRF (grupo api, sem o prefixo /api). A autorização e a tela de consentimento ficam em
 * routes/web.php (precisam da sessão de quem autoriza).
 */
Route::post('/oauth/token', [TokenController::class, 'token'])->middleware('throttle:oauth-token')->name('oauth.token');
Route::post('/oauth/revoke', [TokenController::class, 'revoke'])->middleware('throttle:oauth-token')->name('oauth.revoke');
Route::get('/.well-known/oauth-authorization-server', [TokenController::class, 'metadata'])->middleware('throttle:60,1')->name('oauth.metadata');
