<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\SignupController;
use Illuminate\Support\Facades\Route;

/*
 * Entrar, cadastro público e recuperação de senha, no próprio app (incluídas por routes/web.php). Toda entrada termina
 * no App\Services\Auth\LoginHandoffs::complete.
 */
Route::middleware('guest')->group(function () {
    // Cadastro público (Experimente grátis): e-mail → dados → código por SMS; a conta só nasce depois do código.
    Route::get('/cadastro', [SignupController::class, 'show'])->name('signup');
    Route::post('/cadastro', [SignupController::class, 'start'])->middleware('throttle:10,1')->name('signup.start');
    Route::post('/cadastro/dados', [SignupController::class, 'details'])->middleware('throttle:10,1')->name('signup.details');
    Route::post('/cadastro/codigo', [SignupController::class, 'verify'])->middleware('throttle:10,1')->name('signup.verify');
    Route::post('/cadastro/reenviar', [SignupController::class, 'resend'])->middleware('throttle:10,1')->name('signup.resend');
    Route::post('/cadastro/alterar', [SignupController::class, 'edit'])->middleware('throttle:10,1')->name('signup.edit');
    Route::post('/cadastro/whatsapp/concluir', [SignupController::class, 'whatsappComplete'])->middleware('throttle:30,1')->name('signup.whatsapp.complete');
    Route::post('/cadastro/whatsapp/reenviar', [SignupController::class, 'whatsappResend'])->middleware('throttle:10,1')->name('signup.whatsapp.resend');
    Route::post('/cadastro/sms', [SignupController::class, 'useSms'])->middleware('throttle:10,1')->name('signup.sms');
    Route::post('/cadastro/recomecar', [SignupController::class, 'restart'])->middleware('throttle:10,1')->name('signup.restart');
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    // Entrar com código por SMS: o e-mail digitado no login; o código vai ao celular confirmado da conta.
    Route::post('/login/sms', [LoginController::class, 'sendSms'])->middleware('throttle:login')->name('login.sms');
    Route::get('/login/codigo', [LoginController::class, 'codeForm'])->name('login.code');
    Route::post('/login/codigo', [LoginController::class, 'verifyCode'])->middleware('throttle:10,1')->name('login.code.verify');
    // Verificação em duas etapas: o código do app autenticador depois da senha, do Google, da Apple ou do SMS.
    Route::get('/login/verificacao', [TwoFactorController::class, 'show'])->name('login.two-factor');
    Route::post('/login/verificacao', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('login.two-factor.verify');
    Route::post('/login/verificacao/sms', [TwoFactorController::class, 'resend'])->middleware('throttle:5,1')->name('login.two-factor.sms');
    Route::get('/esqueci-senha', [PasswordController::class, 'forgot'])->name('password.request');
    Route::post('/esqueci-senha', [PasswordController::class, 'sendLink'])->middleware('throttle:login')->name('password.email');
    // Recuperação pelo WhatsApp ou SMS: código no celular confirmado leva à mesma tela de nova senha.
    Route::post('/esqueci-senha/whatsapp', [PasswordController::class, 'sendWhatsApp'])->middleware('throttle:login')->name('password.whatsapp');
    Route::post('/esqueci-senha/sms', [PasswordController::class, 'sendSms'])->middleware('throttle:login')->name('password.sms');
    Route::get('/esqueci-senha/codigo', [PasswordController::class, 'codeForm'])->name('password.code');
    Route::post('/esqueci-senha/codigo', [PasswordController::class, 'verifyCode'])->middleware('throttle:10,1')->name('password.code.verify');
    Route::get('/redefinir-senha/{token}', [PasswordController::class, 'resetForm'])->name('password.reset');
    Route::post('/redefinir-senha', [PasswordController::class, 'reset'])->name('password.update');
    // Continuar com o Google (App\Services\Auth\GoogleLogin): ida e volta pelo Google e, numa conta já usada, a
    // confirmação única do vínculo com a senha atual ou o código por SMS.
    Route::get('/google', [GoogleController::class, 'redirect'])->middleware('throttle:20,1')->name('google.redirect');
    Route::get('/google/retorno', [GoogleController::class, 'callback'])->middleware('throttle:20,1')->name('google.callback');
    Route::get('/google/vincular', [GoogleController::class, 'confirmForm'])->name('google.confirm');
    Route::post('/google/vincular/senha', [GoogleController::class, 'confirmPassword'])->middleware('throttle:login')->name('google.confirm.password');
    Route::post('/google/vincular/sms', [GoogleController::class, 'sendSms'])->middleware('throttle:10,1')->name('google.confirm.sms');
    Route::post('/google/vincular/codigo', [GoogleController::class, 'confirmCode'])->middleware('throttle:10,1')->name('google.confirm.code');
    Route::post('/google/vincular/cancelar', [GoogleController::class, 'cancel'])->name('google.confirm.cancel');
});

// Link para criar a senha (convite de usuário, "Enviar link para criar nova senha" e Meu perfil; App\Services\Auth\
// PasswordLinks): assinado, vale por 7 dias e uma vez só. Fora do guest: abre também com a sessão
// do app aberta (o link de Meu perfil chega com a pessoa conectada); depois de criar, a entrada é pelo login.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/criar-senha/{user}/{stamp}', [PasswordController::class, 'createForm'])->whereNumber('user')->where('stamp', '[a-f0-9]{32}')->name('password.create');
    Route::post('/criar-senha/{user}/{stamp}', [PasswordController::class, 'create'])->whereNumber('user')->where('stamp', '[a-f0-9]{32}')->name('password.create.store');
});
