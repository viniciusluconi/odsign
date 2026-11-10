<?php

use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DevUiController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EnvelopeController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SigningController;
use App\Http\Controllers\Superadmin;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- instalação (uma única vez)
Route::get('/instalar', [InstallController::class, 'show'])->name('install.show');
Route::post('/instalar', [InstallController::class, 'store'])->name('install.store');

// ---------------------------------------------------------------- autenticação
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/esqueci-senha', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('/esqueci-senha', [PasswordController::class, 'sendLink'])->middleware('throttle:login')->name('password.email');
    Route::get('/redefinir-senha/{token}', [PasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/redefinir-senha', [PasswordController::class, 'reset'])->name('password.update');
});
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// ---------------------------------------------------------------- assinatura pública (link seguro, sem login)
Route::prefix('assinar/{token}')->middleware('throttle:signing')->name('signing.')->group(function () {
    Route::get('/', [SigningController::class, 'show'])->name('show');
    Route::post('/codigo', [SigningController::class, 'accessCode'])->name('code');
    Route::post('/consentimento', [SigningController::class, 'consent'])->name('consent');
    Route::get('/documentos/{document}', [SigningController::class, 'document'])->name('document');
    Route::put('/campos/{field}', [SigningController::class, 'field'])->name('field');
    Route::post('/assinatura', [SigningController::class, 'adopt'])->name('adopt');
    Route::post('/concluir', [SigningController::class, 'finish'])->name('finish');
    Route::post('/recusar', [SigningController::class, 'decline'])->name('decline');
    Route::get('/baixar/{kind}', [SigningController::class, 'download'])->name('download');
});
Route::get('/verificar/{hash?}', [VerifyController::class, 'show'])->name('verify.show');
Route::post('/verificar', [VerifyController::class, 'check'])->name('verify.check');
Route::post('/webhooks/asaas', AsaasWebhookController::class)->name('webhooks.asaas');

// ---------------------------------------------------------------- app autenticado
Route::middleware('auth')->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/voltar-superadmin', [ImpersonationController::class, 'stop'])->name('impersonate.stop');

    // Envelopes
    Route::get('/envelopes', [EnvelopeController::class, 'index'])->name('envelopes.index');
    Route::post('/envelopes', [EnvelopeController::class, 'store'])->middleware('can:send')->name('envelopes.store');
    Route::post('/envelopes/lote', [EnvelopeController::class, 'bulk'])->middleware('feature:bulk_actions')->name('envelopes.bulk');
    Route::get('/envelopes/exportar', [EnvelopeController::class, 'export'])->name('envelopes.export');
    Route::get('/envelopes/{envelope}', [EnvelopeController::class, 'show'])->withTrashed()->name('envelopes.show');
    Route::post('/envelopes/{envelope}/assinar-agora', [EnvelopeController::class, 'signNow'])->name('envelopes.sign-now');
    Route::get('/envelopes/{envelope}/preparar', [EnvelopeController::class, 'prepare'])->name('envelopes.prepare');
    Route::put('/envelopes/{envelope}', [EnvelopeController::class, 'update'])->name('envelopes.update');
    Route::get('/envelopes/{envelope}/campos', [EnvelopeController::class, 'editor'])->name('envelopes.editor');
    Route::put('/envelopes/{envelope}/campos', [EnvelopeController::class, 'saveFields'])->name('envelopes.fields');
    Route::post('/envelopes/{envelope}/enviar', [EnvelopeController::class, 'send'])->middleware('can:send')->name('envelopes.send');
    Route::post('/envelopes/{envelope}/reenviar', [EnvelopeController::class, 'resend'])->name('envelopes.resend');
    Route::post('/envelopes/{envelope}/anular', [EnvelopeController::class, 'void'])->name('envelopes.void');
    Route::post('/envelopes/{envelope}/corrigir', [EnvelopeController::class, 'correct'])->name('envelopes.correct');
    Route::post('/envelopes/{envelope}/copiar', [EnvelopeController::class, 'duplicate'])->middleware('can:send')->name('envelopes.duplicate');
    Route::post('/envelopes/{envelope}/salvar-modelo', [EnvelopeController::class, 'saveAsTemplate'])->middleware('feature:templates')->name('envelopes.save-template');
    Route::delete('/envelopes/{envelope}', [EnvelopeController::class, 'destroy'])->name('envelopes.destroy');
    Route::post('/envelopes/{envelope}/restaurar', [EnvelopeController::class, 'restore'])->withTrashed()->name('envelopes.restore');
    Route::get('/envelopes/{envelope}/baixar/{kind}', [EnvelopeController::class, 'download'])->name('envelopes.download');

    // Documentos do envelope
    Route::post('/envelopes/{envelope}/documentos', [DocumentController::class, 'store'])->name('documents.store');
    Route::put('/envelopes/{envelope}/documentos/ordem', [DocumentController::class, 'reorder'])->name('documents.reorder');
    Route::get('/envelopes/{envelope}/documentos/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::delete('/envelopes/{envelope}/documentos/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    // Modelos
    Route::middleware('feature:templates')->group(function () {
        Route::get('/modelos', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/modelos', [TemplateController::class, 'store'])->name('templates.store');
        Route::post('/modelos/{template}/usar', [TemplateController::class, 'use'])->middleware('can:send')->name('templates.use');
        Route::post('/modelos/{template}/copiar', [TemplateController::class, 'duplicate'])->name('templates.duplicate');
        Route::delete('/modelos/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
        Route::post('/modelos/{template}/restaurar', [TemplateController::class, 'restore'])->withTrashed()->name('templates.restore');
    });

    // Pastas e contatos
    Route::post('/pastas', [FolderController::class, 'store'])->middleware('feature:folders')->name('folders.store');
    Route::put('/pastas/{folder}', [FolderController::class, 'update'])->name('folders.update');
    Route::delete('/pastas/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');
    Route::middleware('feature:contacts')->group(function () {
        Route::get('/contatos', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contatos/buscar', [ContactController::class, 'search'])->name('contacts.search');
        Route::post('/contatos', [ContactController::class, 'store'])->name('contacts.store');
        Route::put('/contatos/{contact}', [ContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contatos/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
        Route::post('/contatos/{contact}/restaurar', [ContactController::class, 'restore'])->withTrashed()->name('contacts.restore');
    });

    Route::get('/relatorios', ReportController::class)->middleware('feature:reports')->name('reports.index');

    // Configurações
    Route::prefix('configuracoes')->name('settings.')->group(function () {
        Route::get('/', fn () => redirect()->route('settings.profile'));
        Route::get('/perfil', [SettingsController::class, 'profile'])->name('profile');
        Route::put('/perfil', [SettingsController::class, 'updateProfile'])->name('profile.update');
        Route::put('/senha', [SettingsController::class, 'updatePassword'])->name('password.update');
        Route::post('/assinatura', [SettingsController::class, 'saveSignature'])->name('signature.save');
        Route::middleware('can:account-admin')->group(function () {
            Route::get('/conta', [SettingsController::class, 'account'])->name('account');
            Route::put('/conta', [SettingsController::class, 'updateAccount'])->name('account.update');
            Route::get('/usuarios', [SettingsController::class, 'users'])->name('users');
            Route::post('/usuarios', [SettingsController::class, 'storeUser'])->name('users.store');
            Route::put('/usuarios/{user}', [SettingsController::class, 'updateUser'])->name('users.update');
            Route::delete('/usuarios/{user}', [SettingsController::class, 'destroyUser'])->name('users.destroy');
            Route::post('/usuarios/{user}/restaurar', [SettingsController::class, 'restoreUser'])->withTrashed()->name('users.restore');
            Route::middleware('feature:webhooks')->group(function () {
                Route::get('/webhooks', [SettingsController::class, 'webhooks'])->name('webhooks');
                Route::post('/webhooks', [SettingsController::class, 'storeWebhook'])->name('webhooks.store');
                Route::put('/webhooks/{webhook}', [SettingsController::class, 'updateWebhook'])->name('webhooks.update');
                Route::delete('/webhooks/{webhook}', [SettingsController::class, 'destroyWebhook'])->name('webhooks.destroy');
                Route::post('/webhooks/{webhook}/testar', [SettingsController::class, 'testWebhook'])->name('webhooks.test');
            });
            Route::post('/api-token', [SettingsController::class, 'createToken'])->name('token.create');
        });
    });

    // ---------------------------------------------------------------- Superadmin
    Route::prefix('superadmin')->name('superadmin.')->middleware('superadmin')->group(function () {
        Route::get('/', Superadmin\DashboardController::class)->name('dashboard');
        Route::post('/acessar-como/{user}', [ImpersonationController::class, 'start'])->name('impersonate');

        Route::middleware('superadmin:accounts')->group(function () {
            Route::get('/contas', [Superadmin\AccountController::class, 'index'])->name('accounts.index');
            Route::post('/contas', [Superadmin\AccountController::class, 'store'])->name('accounts.store');
            Route::get('/contas/{account}', [Superadmin\AccountController::class, 'show'])->withTrashed()->name('accounts.show');
            Route::put('/contas/{account}', [Superadmin\AccountController::class, 'update'])->name('accounts.update');
            Route::post('/contas/{account}/status', [Superadmin\AccountController::class, 'toggleStatus'])->name('accounts.status');
            Route::delete('/contas/{account}', [Superadmin\AccountController::class, 'destroy'])->name('accounts.destroy');
            Route::post('/contas/{account}/restaurar', [Superadmin\AccountController::class, 'restore'])->withTrashed()->name('accounts.restore');
            Route::post('/contas/lote', [Superadmin\AccountController::class, 'bulk'])->name('accounts.bulk');
        });
        Route::middleware('superadmin:users')->group(function () {
            Route::get('/usuarios', [Superadmin\UserController::class, 'index'])->name('users.index');
            Route::post('/usuarios', [Superadmin\UserController::class, 'store'])->name('users.store');
            Route::put('/usuarios/{user}', [Superadmin\UserController::class, 'update'])->withTrashed()->name('users.update');
            Route::post('/usuarios/{user}/senha-link', [Superadmin\UserController::class, 'sendReset'])->name('users.reset-link');
            Route::post('/usuarios/{user}/encerrar-sessoes', [Superadmin\UserController::class, 'logoutSessions'])->name('users.sessions');
            Route::delete('/usuarios/{user}', [Superadmin\UserController::class, 'destroy'])->name('users.destroy');
            Route::post('/usuarios/{user}/restaurar', [Superadmin\UserController::class, 'restore'])->withTrashed()->name('users.restore');
            Route::post('/usuarios/lote', [Superadmin\UserController::class, 'bulk'])->name('users.bulk');
        });
        Route::middleware('superadmin:plans')->group(function () {
            Route::get('/planos', [Superadmin\PlanController::class, 'index'])->name('plans.index');
            Route::post('/planos', [Superadmin\PlanController::class, 'store'])->name('plans.store');
            Route::put('/planos/{plan}', [Superadmin\PlanController::class, 'update'])->name('plans.update');
            Route::delete('/planos/{plan}', [Superadmin\PlanController::class, 'destroy'])->name('plans.destroy');
            Route::post('/planos/{plan}/restaurar', [Superadmin\PlanController::class, 'restore'])->withTrashed()->name('plans.restore');
        });
        Route::middleware('superadmin:billing')->group(function () {
            Route::get('/cobrancas', [Superadmin\BillingController::class, 'index'])->name('billing.index');
            Route::post('/cobrancas/assinatura', [Superadmin\BillingController::class, 'subscribe'])->name('billing.subscribe');
            Route::post('/cobrancas/avulsa', [Superadmin\BillingController::class, 'oneOff'])->name('billing.one-off');
            Route::post('/cobrancas/{payment}/cancelar', [Superadmin\BillingController::class, 'cancel'])->name('billing.cancel');
            Route::post('/cobrancas/{payment}/pagar', [Superadmin\BillingController::class, 'markPaid'])->name('billing.paid');
            Route::post('/cobrancas/{payment}/reenviar', [Superadmin\BillingController::class, 'resendLink'])->name('billing.resend');
            Route::put('/cobrancas/config', [Superadmin\BillingController::class, 'settings'])->name('billing.settings');
        });
        Route::get('/funcionalidades', [Superadmin\FeatureController::class, 'index'])->name('features.index');
        Route::put('/funcionalidades', [Superadmin\FeatureController::class, 'update'])->name('features.update');
        Route::middleware('superadmin:integrations')->group(function () {
            Route::get('/integracoes', [Superadmin\IntegrationController::class, 'index'])->name('integrations.index');
            Route::put('/integracoes/{type}', [Superadmin\IntegrationController::class, 'update'])->name('integrations.update');
            Route::post('/integracoes/{type}/testar', [Superadmin\IntegrationController::class, 'test'])->name('integrations.test');
        });
        Route::middleware('superadmin:system')->group(function () {
            Route::get('/sistema', [Superadmin\SystemController::class, 'index'])->name('system.index');
            Route::post('/sistema/acao/{action}', [Superadmin\SystemController::class, 'action'])->name('system.action');
            Route::put('/sistema/configuracoes', [Superadmin\SystemController::class, 'settings'])->name('system.settings');
        });
        Route::get('/atividades', [Superadmin\DashboardController::class, 'activity'])->name('activity');
    });

    if (app()->environment('local', 'testing')) {
        Route::get('/dev/ui', DevUiController::class)->name('dev.ui');
    }
});
