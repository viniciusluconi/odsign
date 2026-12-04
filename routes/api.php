<?php

use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\EnvelopeApiController;
use App\Http\Controllers\Api\PublicSiteController;
use App\Http\Controllers\Api\TemplateApiController;
use App\Http\Controllers\Mobile;
use App\Http\Controllers\Superadmin;
use App\Http\Middleware\SiteApiKey;
use App\Services\Billing\PlanCatalog;
use Illuminate\Support\Facades\Route;

// API REST própria (ver docs/openapi.yaml). Autenticação: Bearer token pessoal (Configurações › API) ou o access token
// de um aplicativo conectado (OAuth, só com os escopos autorizados), sempre de uma conta.
Route::prefix('v1')->middleware(['auth.token:personal,oauth', 'throttle:api'])->name('api.')->group(function () {
    Route::get('/account', [AccountApiController::class, 'show'])->middleware('scope:account:read')->name('account.show');
    Route::get('/envelopes', [EnvelopeApiController::class, 'index'])->middleware('scope:envelopes:read')->name('envelopes.index');
    Route::post('/envelopes', [EnvelopeApiController::class, 'store'])->middleware('scope:envelopes:write')->name('envelopes.store');
    Route::get('/envelopes/{envelope}', [EnvelopeApiController::class, 'show'])->middleware('scope:envelopes:read')->name('envelopes.show');
    Route::post('/envelopes/{envelope}/send', [EnvelopeApiController::class, 'send'])->middleware('scope:envelopes:write')->name('envelopes.send');
    Route::post('/envelopes/{envelope}/resend', [EnvelopeApiController::class, 'resend'])->middleware('scope:envelopes:write')->name('envelopes.resend');
    Route::post('/envelopes/{envelope}/void', [EnvelopeApiController::class, 'void'])->middleware('scope:envelopes:write')->name('envelopes.void');
    Route::get('/envelopes/{envelope}/audit-events', [EnvelopeApiController::class, 'audit'])->middleware('scope:envelopes:read')->name('envelopes.audit');
    Route::get('/envelopes/{envelope}/documents/{kind}', [EnvelopeApiController::class, 'download'])->middleware('scope:documents:read')->name('envelopes.download');

    // Modelos (roadmap v3, P0.1): listar e detalhar modelos da conta e criar um envelope a partir de um modelo.
    Route::get('/templates', [TemplateApiController::class, 'index'])->middleware('scope:envelopes:read')->name('templates.index');
    Route::get('/templates/{template}', [TemplateApiController::class, 'show'])->middleware('scope:envelopes:read')->name('templates.show');
    Route::post('/templates/{template}/envelopes', [TemplateApiController::class, 'storeEnvelope'])->middleware('scope:envelopes:write')->name('templates.envelopes.store');
});

// Catálogo público de planos (mesmos dados do site odsign.com.br/planos, vindos de Superadmin › Planos).
Route::get('/public/plans', fn (PlanCatalog $catalog) => response()->json($catalog->toArray(), 200, ['Cache-Control' => 'public, max-age=60'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
    ->middleware('throttle:60,1')->name('api.public.plans');

// Site e central de ajuda (ficam fora deste app): os dados das páginas e o contrato OpenAPI, abertos; o Fale conosco e a
// medição, só com a chave do site (X-Site-Key). Ver PublicSiteController.
Route::get('/public/site', [PublicSiteController::class, 'site'])->middleware('throttle:120,1')->name('api.public.site');
Route::get('/openapi.json', [PublicSiteController::class, 'openApi'])->defaults('format', 'json')->middleware('throttle:60,1')->name('api.openapi.json');
Route::get('/openapi.yaml', [PublicSiteController::class, 'openApi'])->defaults('format', 'yaml')->middleware('throttle:60,1')->name('api.openapi.yaml');
Route::prefix('public/site')->middleware(SiteApiKey::class)->name('api.public.site.')->group(function () {
    Route::post('/contact', [PublicSiteController::class, 'contact'])->middleware('throttle:site-api-contact')->name('contact');
    Route::post('/metrics', [PublicSiteController::class, 'metrics'])->name('metrics');
});

// App do celular (docs/modulos/app-ios.md): rotas do próprio app, fora do contrato público da API v1. O login, o
// cadastro e a nova senha são nas telas do app (docs/modulos/app-login.md); o login pelo navegador com PKCE
// (App\Services\Auth\AppLogins) segue para as versões já publicadas. Depois, o token do aparelho (auth.token:device).
Route::prefix('app')->name('mobile.')->group(function () {
    Route::post('/sessions', [Mobile\SessionController::class, 'store'])->middleware('throttle:20,1')->name('sessions.store');
    Route::get('/auth/options', [Mobile\AuthController::class, 'options'])->middleware('throttle:60,1')->name('auth.options');
    Route::post('/auth/login', [Mobile\AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
    Route::post('/auth/google', [Mobile\AuthController::class, 'google'])->middleware('throttle:20,1')->name('auth.google');
    Route::post('/auth/apple', [Mobile\AuthController::class, 'apple'])->middleware('throttle:20,1')->name('auth.apple');
    Route::post('/auth/password/code', [Mobile\AuthController::class, 'passwordCode'])->middleware('throttle:login')->name('auth.password.code');
    Route::post('/auth/password/reset', [Mobile\AuthController::class, 'passwordReset'])->middleware('throttle:10,1')->name('auth.password.reset');
    Route::post('/auth/two-factor', [Mobile\AuthController::class, 'twoFactor'])->middleware('throttle:10,1')->name('auth.two-factor');
    Route::post('/auth/two-factor/sms', [Mobile\AuthController::class, 'twoFactorSms'])->middleware('throttle:5,1')->name('auth.two-factor.sms');
    Route::post('/signup', [Mobile\SignupController::class, 'start'])->middleware('throttle:10,1')->name('signup.start');
    Route::post('/signup/details', [Mobile\SignupController::class, 'details'])->middleware('throttle:10,1')->name('signup.details');
    Route::post('/signup/resend', [Mobile\SignupController::class, 'resend'])->middleware('throttle:10,1')->name('signup.resend');
    Route::post('/signup/verify', [Mobile\SignupController::class, 'verify'])->middleware('throttle:10,1')->name('signup.verify');
    Route::middleware(['auth.token:device', 'throttle:api'])->group(function () {
        Route::delete('/sessions/current', [Mobile\SessionController::class, 'destroy'])->name('sessions.destroy');
        Route::get('/me', [Mobile\AccountController::class, 'me'])->name('me');
        Route::put('/device', [Mobile\AccountController::class, 'device'])->name('device');
        Route::get('/home', [Mobile\AccountController::class, 'home'])->name('home');
        Route::get('/recipients', [Mobile\AccountController::class, 'recipients'])->name('recipients');
        Route::post('/account-deletion', [Mobile\AccountController::class, 'requestDeletion'])->middleware('throttle:5,1')->name('account-deletion');
        Route::get('/envelopes', [Mobile\EnvelopeController::class, 'index'])->name('envelopes.index');
        Route::post('/envelopes', [Mobile\EnvelopeController::class, 'store'])->middleware('throttle:20,1')->name('envelopes.store');
        Route::get('/envelopes/{envelope}', [Mobile\EnvelopeController::class, 'show'])->name('envelopes.show');
        Route::post('/envelopes/{envelope}/send', [Mobile\EnvelopeController::class, 'send'])->name('envelopes.send');
        Route::post('/envelopes/{envelope}/resend', [Mobile\EnvelopeController::class, 'resend'])->name('envelopes.resend');
        Route::post('/envelopes/{envelope}/void', [Mobile\EnvelopeController::class, 'void'])->name('envelopes.void');
        Route::post('/envelopes/{envelope}/sign', [Mobile\EnvelopeController::class, 'sign'])->name('envelopes.sign');
        Route::get('/envelopes/{envelope}/audit-events', [Mobile\EnvelopeController::class, 'audit'])->name('envelopes.audit');
        Route::get('/envelopes/{envelope}/documents/{document}', [Mobile\EnvelopeController::class, 'document'])->name('envelopes.document');
        Route::get('/envelopes/{envelope}/files/{kind}', [Mobile\EnvelopeController::class, 'file'])->name('envelopes.file');
        Route::get('/notifications', [Mobile\NotificationController::class, 'index'])->name('notifications.index');
        Route::get('/notifications/summary', [Mobile\NotificationController::class, 'summary'])->name('notifications.summary');
        Route::post('/notifications/seen', [Mobile\NotificationController::class, 'seen'])->name('notifications.seen');
        Route::post('/notifications/update', [Mobile\NotificationController::class, 'update'])->name('notifications.update');
        // Painel Super Administrador do app do iPhone (02/12/2026): só o Superadmin completo; o Atendimento usa os mesmos
        // endpoints JSON do chat do site (WhatsAppChatController).
        Route::middleware('app.superadmin')->prefix('superadmin')->name('superadmin.')->group(function () {
            Route::get('/summary', [Mobile\SuperadminController::class, 'summary'])->name('summary');
            Route::get('/health', [Mobile\SuperadminController::class, 'health'])->name('health');
            Route::get('/accounts', [Mobile\SuperadminController::class, 'accounts'])->name('accounts.index');
            Route::get('/accounts/{account}', [Mobile\SuperadminController::class, 'account'])->whereNumber('account')->name('accounts.show');
            Route::post('/accounts/{account}/status', [Mobile\SuperadminController::class, 'accountStatus'])->whereNumber('account')->name('accounts.status');
            Route::get('/users', [Mobile\SuperadminController::class, 'users'])->name('users.index');
            Route::get('/users/{user}', [Mobile\SuperadminController::class, 'user'])->whereNumber('user')->name('users.show');
            Route::post('/users/{user}/status', [Mobile\SuperadminController::class, 'userStatus'])->whereNumber('user')->name('users.status');
            Route::post('/users/{user}/password-link', [Mobile\SuperadminController::class, 'passwordLink'])->whereNumber('user')->middleware('throttle:10,1')->name('users.password-link');
            Route::post('/users/{user}/sessions/end', [Mobile\SuperadminController::class, 'endUserSessions'])->whereNumber('user')->name('users.sessions.end');
            Route::get('/support/conversations', [Superadmin\WhatsAppChatController::class, 'index'])->name('support.index');
            Route::get('/support/conversations/{conversation}', [Superadmin\WhatsAppChatController::class, 'show'])->name('support.show');
            Route::post('/support/conversations/{conversation}/messages', [Superadmin\WhatsAppChatController::class, 'send'])->name('support.send');
            // Áudio e arquivos do Atendimento no app (02/12/2026): envio com legenda e o arquivo de uma mensagem (in-{id} ou
            // out-{id}) para tocar ou abrir, com o token do aparelho.
            Route::post('/support/conversations/{conversation}/media', [Superadmin\WhatsAppChatController::class, 'media'])->middleware('throttle:20,1')->name('support.media');
            Route::get('/support/conversations/{conversation}/files/{item}', [Superadmin\WhatsAppChatController::class, 'file'])->where('item', '(in|out)-[0-9]+')->name('support.file');
            Route::post('/support/conversations/{conversation}/take', [Superadmin\WhatsAppChatController::class, 'take'])->name('support.take');
            Route::post('/support/conversations/{conversation}/release', [Superadmin\WhatsAppChatController::class, 'release'])->name('support.release');
        });
    });
});
