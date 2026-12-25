<?php

use App\Http\Controllers\RobotsController;
use App\Http\Controllers\ShortRedirectController;
use App\Services\Notifier;
use Illuminate\Support\Facades\Route;

/*
 * Domínio curto (config('site.short_domain'), ods.li; docs/modulos/links-curtos.md), registrado em bootstrap/app.php sem sessão, cookie, CSRF
 * nem conta: quem abre um link daqui não é ninguém para o app. As rotas têm o prefixo `short.`.
 *
 * Os links do app têm uma letra na frente e nenhum fica guardado: o endereço leva o próprio token ou código. Os dos clientes ficam na raiz, com
 * ao menos 3 letras (App\Services\Links\ShortUrls), e por isso um nunca toma o lugar do outro.
 */
Route::get('/', [ShortRedirectController::class, 'home'])->name('home');
Route::get('/robots.txt', [RobotsController::class, 'short'])->name('robots');
// Link pessoal de assinatura: o mesmo token de APP_URL/assinar/{token}.
Route::get('/s/{token}', [ShortRedirectController::class, 'signing'])->where('token', '[A-Za-z0-9]{11,80}')->middleware('throttle:signing')->name('signing');
Route::get('/i/{code}', [ShortRedirectController::class, 'referral'])->where('code', '[A-Za-z0-9_-]{3,30}')->middleware('throttle:short')->name('referral');
Route::get('/p/{code}', [ShortRedirectController::class, 'partner'])->where('code', '[A-Za-z0-9_-]{3,30}')->middleware('throttle:short')->name('partner');
// Comprovantes do começo de novembro de 2026, impressos com este endereço.
Route::get('/v/{code}', fn (string $code) => redirect()->away(Notifier::url('verify.show', $code)))->where('code', '[0-9A-Za-z]{11}')->middleware('throttle:short')->name('verify');
// Logotipo e favicon enviados no Superadmin, que a página de link indisponível mostra.
Route::get('/marca/{file}', fn (string $file) => redirect()->away(rtrim((string) config('app.url'), '/').'/marca/'.$file))->where('file', '[a-z-]+')->name('brand');
Route::get('/{code}', [ShortRedirectController::class, 'open'])->where('code', '[A-Za-z0-9-]{3,50}')->middleware('throttle:short')->name('open');
// Nenhuma tela do app abre neste domínio.
Route::any('/{any}', [ShortRedirectController::class, 'missing'])->where('any', '.*')->name('fallback');
