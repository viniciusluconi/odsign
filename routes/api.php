<?php

use App\Http\Controllers\Api\AccountApiController;
use App\Http\Controllers\Api\AtendeToolsController;
use App\Http\Controllers\Api\EnvelopeApiController;
use App\Http\Controllers\Api\PublicSiteController;
use App\Http\Controllers\Api\TemplateApiController;
use App\Http\Controllers\Mobile;
use App\Http\Controllers\Superadmin;
use App\Http\Middleware\EnsureAppVersion;
use App\Http\Middleware\SendOnce;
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

// Site e central de ajuda (ficam fora deste app): os dados das páginas e o contrato OpenAPI, abertos; o Fale conosco, os links
// curtos grátis e a medição, só com a chave do site (X-Site-Key). Ver PublicSiteController.
Route::get('/public/site', [PublicSiteController::class, 'site'])->middleware('throttle:120,1')->name('api.public.site');
Route::get('/openapi.json', [PublicSiteController::class, 'openApi'])->defaults('format', 'json')->middleware('throttle:60,1')->name('api.openapi.json');
Route::get('/openapi.yaml', [PublicSiteController::class, 'openApi'])->defaults('format', 'yaml')->middleware('throttle:60,1')->name('api.openapi.yaml');
Route::prefix('public/site')->middleware(SiteApiKey::class)->name('api.public.site.')->group(function () {
    Route::post('/contact', [PublicSiteController::class, 'contact'])->middleware('throttle:site-api-contact')->name('contact');
    Route::post('/links', [PublicSiteController::class, 'link'])->middleware('throttle:site-api-links')->name('links');
    Route::post('/metrics', [PublicSiteController::class, 'metrics'])->name('metrics');
});

// Ferramentas do assistente de IA do atendimento no Libredesk (docs/integracoes/atendimento.md): nascem desligadas (404).
Route::prefix('atende/ferramentas')->middleware('throttle:240,1')->name('support.atende.')->group(function () {
    Route::get('/', [AtendeToolsController::class, 'index'])->name('tools');
    Route::post('/{name}', [AtendeToolsController::class, 'call'])->where('name', '[a-z_]{1,60}')->name('call');
});

// Serviço da CLI do Superadmin no host (docs/modulos/cli.md): confere se a pessoa ainda pode estar no terminal e avisa quem entrou
// e saiu. Só com a assinatura da chave do instalador; sem a CLI instalada, tudo é recusado.
Route::post('/cli', [Superadmin\CliController::class, 'event'])->middleware('throttle:240,1')->name('cli.event');

// App do celular (docs/modulos/app-ios.md): rotas do próprio app, fora do contrato público da API v1. O login, o
// cadastro e a nova senha são nas telas do app (docs/modulos/app-login.md); o login pelo navegador com PKCE
// (App\Services\Auth\AppLogins) segue para as versões já publicadas. Depois, o token do aparelho (auth.token:device).
// Versão mínima dos apps (Fase 4, AppVersions): abaixo dela, toda rota do app pede para atualizar.
Route::prefix('app')->name('mobile.')->middleware(EnsureAppVersion::class)->group(function () {
    // Antes de entrar, o limite por minuto é da rede toda, que pode ser a de um escritório; a senha errada e cada código têm
    // o próprio limite por pessoa (LoginAttempts, TwoFactor, VerificationCodes).
    Route::post('/sessions', [Mobile\SessionController::class, 'store'])->middleware('throttle:60,1')->name('sessions.store');
    Route::get('/auth/options', [Mobile\AuthController::class, 'options'])->middleware('throttle:300,1')->name('auth.options');
    Route::post('/auth/login', [Mobile\AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');
    Route::post('/auth/phone/code', [Mobile\AuthController::class, 'phoneCode'])->middleware('throttle:60,1')->name('auth.phone.code');
    Route::post('/auth/phone/verify', [Mobile\AuthController::class, 'phoneVerify'])->middleware('throttle:60,1')->name('auth.phone.verify');
    Route::post('/auth/google', [Mobile\AuthController::class, 'google'])->middleware('throttle:60,1')->name('auth.google');
    Route::post('/auth/apple', [Mobile\AuthController::class, 'apple'])->middleware('throttle:60,1')->name('auth.apple');
    Route::post('/auth/password/code', [Mobile\AuthController::class, 'passwordCode'])->middleware('throttle:login')->name('auth.password.code');
    Route::post('/auth/password/reset', [Mobile\AuthController::class, 'passwordReset'])->middleware('throttle:60,1')->name('auth.password.reset');
    Route::post('/auth/two-factor', [Mobile\AuthController::class, 'twoFactor'])->middleware('throttle:60,1')->name('auth.two-factor');
    Route::post('/auth/two-factor/whatsapp', [Mobile\AuthController::class, 'twoFactorWhatsApp'])->middleware('throttle:30,1')->name('auth.two-factor.whatsapp');
    Route::post('/signup', [Mobile\SignupController::class, 'start'])->middleware('throttle:10,1')->name('signup.start');
    Route::post('/signup/details', [Mobile\SignupController::class, 'details'])->middleware('throttle:10,1')->name('signup.details');
    Route::post('/signup/resend', [Mobile\SignupController::class, 'resend'])->middleware('throttle:10,1')->name('signup.resend');
    Route::post('/signup/verify', [Mobile\SignupController::class, 'verify'])->middleware('throttle:10,1')->name('signup.verify');
    // Antiga sessão do Firebase: só para as versões publicadas dos apps, que a esquecem (FirebaseSessionController).
    Route::post('/auth/firebase/refresh', [Mobile\FirebaseSessionController::class, 'refresh'])->middleware('throttle:300,1')->name('auth.firebase.refresh');
    Route::middleware(['auth.token:device', 'throttle:api'])->group(function () {
        Route::delete('/sessions/current', [Mobile\SessionController::class, 'destroy'])->name('sessions.destroy');
        Route::post('/auth/firebase/session', [Mobile\FirebaseSessionController::class, 'session'])->middleware('throttle:10,1')->name('auth.firebase.session');
        Route::get('/me', [Mobile\AccountController::class, 'me'])->name('me');
        Route::put('/device', [Mobile\AccountController::class, 'device'])->name('device');
        Route::get('/home', [Mobile\AccountController::class, 'home'])->name('home');
        Route::get('/recipients', [Mobile\AccountController::class, 'recipients'])->name('recipients');
        Route::post('/account-deletion', [Mobile\AccountController::class, 'requestDeletion'])->middleware('throttle:5,1')->name('account-deletion');
        Route::get('/envelopes', [Mobile\EnvelopeController::class, 'index'])->name('envelopes.index');
        Route::post('/envelopes', [Mobile\EnvelopeController::class, 'store'])->middleware(['throttle:20,1', SendOnce::class])->name('envelopes.store');
        // Preencher com IA (24/12/2026): os documentos do envelope em montagem, só para a leitura.
        Route::post('/ai-readings', [Mobile\AiReadingController::class, 'store'])->middleware('throttle:20,1')->name('ai-readings.store');
        Route::get('/ai-readings/{reading}', [Mobile\AiReadingController::class, 'show'])->name('ai-readings.show');
        Route::delete('/ai-readings/{reading}', [Mobile\AiReadingController::class, 'destroy'])->name('ai-readings.destroy');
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
        // Configurações e o menu do site no app (16/12/2026): perfil, senha, duas etapas, pastas, modelos, contatos e relatórios.
        Route::get('/profile', [Mobile\ProfileController::class, 'show'])->name('profile.show');
        Route::put('/profile', [Mobile\ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/email', [Mobile\ProfileController::class, 'requestEmail'])->middleware('throttle:20,1')->name('profile.email.request');
        Route::post('/profile/email/confirm', [Mobile\ProfileController::class, 'confirmEmail'])->middleware('throttle:20,1')->name('profile.email.confirm');
        Route::delete('/profile/email', [Mobile\ProfileController::class, 'cancelEmail'])->name('profile.email.cancel');
        Route::put('/profile/password', [Mobile\ProfileController::class, 'password'])->middleware('throttle:20,1')->name('profile.password');
        Route::post('/profile/password/link', [Mobile\ProfileController::class, 'passwordLink'])->middleware('throttle:20,1')->name('profile.password.link');
        Route::post('/two-factor/totp', [Mobile\TwoFactorController::class, 'totp'])->middleware('throttle:10,1')->name('two-factor.totp');
        Route::post('/two-factor/whatsapp', [Mobile\TwoFactorController::class, 'whatsapp'])->middleware('throttle:5,1')->name('two-factor.whatsapp');
        Route::post('/two-factor/code', [Mobile\TwoFactorController::class, 'code'])->middleware('throttle:5,1')->name('two-factor.code');
        Route::post('/two-factor/confirm', [Mobile\TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::delete('/two-factor/setup', [Mobile\TwoFactorController::class, 'cancel'])->name('two-factor.cancel');
        Route::post('/two-factor/recovery-codes', [Mobile\TwoFactorController::class, 'recoveryCodes'])->middleware('throttle:10,1')->name('two-factor.codes');
        Route::delete('/two-factor', [Mobile\TwoFactorController::class, 'destroy'])->middleware('throttle:10,1')->name('two-factor.destroy');
        Route::get('/folders', [Mobile\FolderController::class, 'index'])->name('folders.index');
        Route::get('/templates', [Mobile\TemplateController::class, 'templates'])->name('templates.index');
        Route::get('/templates/{template}', [Mobile\TemplateController::class, 'template'])->name('templates.show');
        Route::post('/templates/{template}/use', [Mobile\TemplateController::class, 'useTemplate'])->middleware(['throttle:20,1', SendOnce::class])->name('templates.use');
        Route::get('/contacts', [Mobile\ContactController::class, 'index'])->name('contacts.index');
        Route::post('/contacts', [Mobile\ContactController::class, 'store'])->name('contacts.store');
        Route::put('/contacts/{contact}', [Mobile\ContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contacts/{contact}', [Mobile\ContactController::class, 'destroy'])->name('contacts.destroy');
        Route::get('/reports', Mobile\ReportController::class)->name('reports');
    });
});
