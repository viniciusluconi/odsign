<?php

use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\Auth\EmailChangeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PhoneVerificationController;
use App\Http\Controllers\Auth\TwoFactorSettingsController;
use App\Http\Controllers\AvatarController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ConversionFeedController;
use App\Http\Controllers\DevUiController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\EnvelopeController;
use App\Http\Controllers\FolderController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\MailPublicController;
use App\Http\Controllers\Mobile;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OAuth\AuthorizeController as OAuthAuthorizeController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShortUrlController;
use App\Http\Controllers\SigningController;
use App\Http\Controllers\SmsWebhookController;
use App\Http\Controllers\Superadmin;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\UsageController;
use App\Http\Controllers\WebhookTestController;
use App\Http\Controllers\WhatsAppAcceptController;
use App\Http\Controllers\WhatsAppQrWebhookController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Services\Marketing\ConversionDestinations;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- instalação (uma única vez)
Route::get('/instalar', [InstallController::class, 'show'])->name('install.show');
Route::post('/instalar', [InstallController::class, 'store'])->name('install.store');

// ---------------------------------------------------------------- autenticação
// Entrar, cadastro e recuperação de senha (routes/auth.php). /entrar é o endereço antigo do login (site e links salvos).
Route::get('/entrar', fn (Request $request) => redirect()->route('login', $request->query()))->name('login.start');
Route::group([], base_path('routes/auth.php'));
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Aplicativos conectados (OAuth 2.0, App\Services\OAuth\OAuthServer): o pedido do aplicativo e a tela de consentimento.
// Sem sessão, o pedido fica guardado e a pessoa entra (ou cria a conta) antes; a troca do código e a renovação ficam em
// routes/oauth.php.
Route::get('/oauth/authorize', [OAuthAuthorizeController::class, 'show'])->middleware(['phone.verified', 'throttle:30,1'])->name('oauth.authorize');
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::post('/oauth/authorize', [OAuthAuthorizeController::class, 'decide'])->name('oauth.decide');
    Route::post('/oauth/authorize/outra-conta', [OAuthAuthorizeController::class, 'switchAccount'])->name('oauth.switch');
});
// App do celular: o login abre no navegador do sistema com o desafio PKCE e volta ao app por odsign:// (AppLogins).
Route::get('/app/entrar', [Mobile\LoginController::class, 'start'])->middleware('throttle:20,1')->name('mobile.login');

// ---------------------------------------------------------------- assinatura pública (link seguro, sem login)
Route::prefix('assinar/{token}')->middleware('throttle:signing')->name('signing.')->group(function () {
    Route::get('/', [SigningController::class, 'show'])->name('show');
    Route::post('/codigo', [SigningController::class, 'accessCode'])->name('code');
    Route::post('/whatsapp/enviar', [SigningController::class, 'whatsappSend'])->name('whatsapp.send');
    Route::post('/whatsapp', [SigningController::class, 'whatsappVerify'])->name('whatsapp.verify');
    Route::post('/sms/enviar', [SigningController::class, 'smsSend'])->name('sms.send');
    Route::post('/sms', [SigningController::class, 'smsVerify'])->name('sms.verify');
    Route::post('/consentimento', [SigningController::class, 'consent'])->name('consent');
    Route::get('/documentos/{document}', [SigningController::class, 'document'])->name('document');
    Route::put('/campos/{field}', [SigningController::class, 'field'])->name('field');
    Route::post('/assinatura', [SigningController::class, 'adopt'])->name('adopt');
    Route::post('/concluir', [SigningController::class, 'finish'])->name('finish');
    // CPF ou CNPJ antes de assinar (quando o remetente pediu).
    Route::post('/cpf', [SigningController::class, 'taxId'])->middleware('throttle:signing-proof')->name('tax-id');
    // Forma de autenticação: token por SMS/WhatsApp, documento pessoal e selfie com documento pela câmera do navegador.
    Route::post('/token/enviar', [SigningController::class, 'tokenSend'])->name('token.send');
    Route::post('/documento-pessoal', [SigningController::class, 'identityCapture'])->middleware('throttle:signing-proof')->name('identity.store');
    Route::get('/qrcode', [SigningController::class, 'qrCode'])->name('qrcode');
    // Documentos pedidos pelo remetente, enviados antes de assinar (a rubrica vai junto com a assinatura, em finish).
    Route::post('/documentos-pedidos', [SigningController::class, 'attachmentStore'])->middleware('throttle:signing-proof')->name('attachments.store');
    Route::delete('/documentos-pedidos/{attachment}', [SigningController::class, 'attachmentDestroy'])->where('attachment', '[0-9]{1,18}')->name('attachments.destroy');
    Route::post('/recusar', [SigningController::class, 'decline'])->name('decline');
    // Começar de novo: só nos links de teste (SigningTestLinks); nos demais, 404.
    Route::post('/recomecar', [SigningController::class, 'restart'])->name('restart');
    Route::get('/baixar/{kind}', [SigningController::class, 'download'])->name('download');
    Route::get('/documento-assinado', [SigningController::class, 'finalDocument'])->name('final');
});
// Link curto do link pessoal no APP_URL (botões dos modelos de WhatsApp aprovados, SMS e QR): leva à mesma tela de
// assinatura. Tokens de 11 caracteres (os antigos, de 40, valem até expirar).
Route::get('/s/{token}', fn (string $token) => redirect()->route('signing.show', $token))->where('token', '[A-Za-z0-9]{11,80}')->middleware('throttle:signing')->name('signing.short');
// robots.txt do app: telas logadas e links de assinatura fora dos buscadores.
Route::get('/robots.txt', [RobotsController::class, 'app'])->name('robots');
// Contratação vinda do site (botões de odsign.com.br/planos): cadastro ou Plano e cobrança.
Route::get('/contratar/{plan}', [CheckoutController::class, 'start'])->whereNumber('plan')->name('checkout.start');
// Verificação pública: no domínio próprio (verificar.odsign.com.br, routes/verify.php); os endereços antigos do app,
// impressos nos PDFs e QR codes já emitidos, levam para lá com o mesmo hash ou código.
if (filled(config('site.verify_domain'))) {
    Route::get('/verificar/{hash?}', fn (?string $hash = null) => redirect()->away(Notifier::url('verify.show', array_filter(['hash' => $hash])), 301))
        ->where('hash', '[0-9A-Za-z]{11}|[0-9A-Fa-f]{64}')->name('verify.legacy');
}
Route::get('/marca/logo', [BrandingController::class, 'logo'])->name('branding.logo');
Route::get('/marca/logo-superadmin', [BrandingController::class, 'superadminLogo'])->name('branding.superadmin_logo');
Route::get('/marca/favicon', [BrandingController::class, 'favicon'])->name('branding.favicon');
Route::get('/marca/favicon-superadmin', [BrandingController::class, 'superadminFavicon'])->name('branding.superadmin_favicon');
Route::post('/webhooks/asaas', AsaasWebhookController::class)->name('webhooks.asaas');
Route::post('/webhooks/teste', WebhookTestController::class)->middleware('throttle:30,1')->name('webhooks.test-receiver');
// Conversões offline do Google Ads (lidas pela importação programada): usuário e senha da integração, só com ela ligada
// (ConversionFeeds).
Route::get('/conversoes/{destination}.csv', [ConversionFeedController::class, 'show'])->whereIn('destination', ['google'])->middleware('throttle:30,1')->name('conversions.feed');
Route::get('/conversoes/{destination}-{event}.csv', [ConversionFeedController::class, 'show'])->whereIn('destination', ['google'])->whereIn('event', ConversionDestinations::EVENTS)->middleware('throttle:30,1')->name('conversions.feed.event');
// WhatsApp (Meta): GET verifica o endereço; POST traz status das mensagens e mudanças em modelos/números.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'handle'])->name('webhooks.whatsapp');
// WhatsApp por QR Code (WAHA): situação da sessão e das mensagens, com HMAC SHA-512 (nunca o que chega ao número).
Route::post('/webhooks/whatsapp-qr', WhatsAppQrWebhookController::class)->middleware('throttle:240,1')->name('webhooks.whatsapp-qr');
// Descadastro em um clique dos avisos por e-mail.
Route::get('/email/descadastrar/{user}/{type}', [MailPublicController::class, 'form'])->where('type', 'envelope\\.[a-z_]+')->name('email.unsubscribe');
Route::post('/email/descadastrar/{user}/{type}', [MailPublicController::class, 'apply'])->where('type', 'envelope\\.[a-z_]+')->middleware('throttle:30,1')->name('email.unsubscribe.apply');
// SMS: situação de entrega; o token secreto da URL substitui a assinatura que o provedor não tem.
Route::post('/webhooks/smsmais/{token}', [SmsWebhookController::class, 'smsMais'])->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:240,1')->name('webhooks.smsmais');
Route::post('/webhooks/comtele/{token}', [SmsWebhookController::class, 'comtele'])->where('token', '[A-Za-z0-9]{20,80}')->middleware('throttle:240,1')->name('webhooks.comtele');

// Link de confirmação do e-mail novo (Configurações › Usuários): vale sem estar logado; assinado, 24 h e de uso único.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/confirmar-email/{user}/{stamp}', [EmailChangeController::class, 'show'])->where(['user' => '[0-9]{1,18}', 'stamp' => '[a-f0-9]{32}'])->name('email.confirm');
    Route::post('/confirmar-email/{user}/{stamp}', [EmailChangeController::class, 'confirm'])->where(['user' => '[0-9]{1,18}', 'stamp' => '[a-f0-9]{32}'])->name('email.confirm.store');
});

// ---------------------------------------------------------------- confirmação do celular (convite do Início, Meu perfil ou, se obrigatória, antes de liberar o app)
Route::middleware('auth')->group(function () {
    Route::get('/confirmar-celular', [PhoneVerificationController::class, 'show'])->name('phone.show');
    Route::post('/confirmar-celular/enviar', [PhoneVerificationController::class, 'send'])->middleware('throttle:10,1')->name('phone.send');
    Route::post('/confirmar-celular', [PhoneVerificationController::class, 'verify'])->middleware('throttle:10,1')->name('phone.verify');
});

// ---------------------------------------------------------------- app autenticado
Route::middleware(['auth', 'phone.verified'])->group(function () {
    Route::get('/', HomeController::class)->name('home');
    Route::post('/inicio/primeiros-passos/dispensar', [HomeController::class, 'dismissOnboarding'])->name('home.onboarding.dismiss');
    Route::post('/inicio/celular/dispensar', [HomeController::class, 'dismissPhone'])->name('home.phone.dismiss');
    Route::post('/inicio/sobre', [HomeController::class, 'about'])->name('home.about');
    Route::post('/voltar-superadmin', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
    Route::get('/avatar/{user}', [AvatarController::class, 'show'])->name('avatar.show');
    Route::get('/buscar', SearchController::class)->middleware('throttle:60,1')->name('search');

    // Central de notificações (sino do cabeçalho): página, lista e contador do painel (consultado a cada minuto) e
    // marcações. Preferências em Configurações › Notificações.
    Route::get('/notificacoes', [NotificationController::class, 'index'])->name('notifications.index');
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('/notificacoes/lista', [NotificationController::class, 'feed'])->name('notifications.feed');
        Route::get('/notificacoes/resumo', [NotificationController::class, 'summary'])->name('notifications.summary');
        Route::post('/notificacoes/vistas', [NotificationController::class, 'seen'])->name('notifications.seen');
        Route::post('/notificacoes/marcar', [NotificationController::class, 'update'])->name('notifications.update');
    });

    // Envelopes
    Route::get('/envelopes', [EnvelopeController::class, 'index'])->name('envelopes.index');
    Route::post('/envelopes', [EnvelopeController::class, 'store'])->middleware('can:send')->name('envelopes.store');
    // Aceite via WhatsApp (12/12/2026): a página do item do menu lateral; o documento enviado nela abre Preparar no modo WhatsApp.
    Route::get('/aceite-via-whatsapp', WhatsAppAcceptController::class)->middleware('can:send')->name('whatsapp-accept');
    Route::post('/envelopes/lote', [EnvelopeController::class, 'bulk'])->middleware('feature:bulk_actions')->name('envelopes.bulk');
    Route::get('/envelopes/exportar', [EnvelopeController::class, 'export'])->name('envelopes.export');
    Route::get('/envelopes/{envelope}', [EnvelopeController::class, 'show'])->name('envelopes.show');
    Route::post('/envelopes/{envelope}/assinar-agora', [EnvelopeController::class, 'signNow'])->name('envelopes.sign-now');
    Route::get('/envelopes/{envelope}/preparar', [EnvelopeController::class, 'prepare'])->name('envelopes.prepare');
    // Preencher com IA (docs/integracoes/anthropic.md): começar a leitura, consultar e descartar.
    Route::post('/envelopes/{envelope}/ia', [EnvelopeController::class, 'aiStart'])->middleware(['can:send', 'throttle:10,1'])->name('envelopes.ai.start');
    Route::get('/envelopes/{envelope}/ia', [EnvelopeController::class, 'aiStatus'])->middleware('throttle:120,1')->name('envelopes.ai.status');
    Route::delete('/envelopes/{envelope}/ia', [EnvelopeController::class, 'aiDiscard'])->name('envelopes.ai.discard');
    Route::put('/envelopes/{envelope}', [EnvelopeController::class, 'update'])->name('envelopes.update');
    Route::put('/envelopes/{envelope}/rascunho', [EnvelopeController::class, 'autosave'])->middleware('throttle:120,1')->name('envelopes.autosave');
    Route::get('/envelopes/{envelope}/campos', [EnvelopeController::class, 'editor'])->name('envelopes.editor');
    Route::post('/envelopes/{envelope}/enviar', [EnvelopeController::class, 'send'])->middleware('can:send')->name('envelopes.send');
    Route::post('/envelopes/{envelope}/reenviar', [EnvelopeController::class, 'resend'])->name('envelopes.resend');
    Route::post('/envelopes/{envelope}/anular', [EnvelopeController::class, 'void'])->name('envelopes.void');
    // Corrigir pausa as assinaturas até as correções saírem, e enviá-las pede o portão send: sem ele, o envelope ficaria parado.
    Route::post('/envelopes/{envelope}/corrigir', [EnvelopeController::class, 'correct'])->middleware('can:send')->name('envelopes.correct');
    Route::post('/envelopes/{envelope}/desistir-da-correcao', [EnvelopeController::class, 'cancelCorrection'])->name('envelopes.correct.cancel');
    // Quem falta assinar: lembrar agora e o link para mandar pelo próprio WhatsApp ou e-mail (página do envelope).
    Route::post('/envelopes/{envelope}/destinatarios/{recipient}/lembrar', [EnvelopeController::class, 'remind'])->middleware('throttle:20,1')->name('envelopes.recipients.remind');
    Route::post('/envelopes/{envelope}/destinatarios/{recipient}/link', [EnvelopeController::class, 'shareLink'])->middleware('throttle:30,1')->name('envelopes.recipients.link');
    Route::put('/envelopes/{envelope}/pasta', [EnvelopeController::class, 'move'])->name('envelopes.move');
    Route::post('/envelopes/{envelope}/copiar', [EnvelopeController::class, 'duplicate'])->middleware('can:send')->name('envelopes.duplicate');
    Route::post('/envelopes/{envelope}/salvar-modelo', [EnvelopeController::class, 'saveAsTemplate'])->middleware(['feature:templates', 'can:send'])->name('envelopes.save-template');
    Route::delete('/envelopes/{envelope}', [EnvelopeController::class, 'destroy'])->name('envelopes.destroy');
    Route::get('/envelopes/{envelope}/baixar/{kind}', [EnvelopeController::class, 'download'])->name('envelopes.download');
    Route::get('/envelopes/{envelope}/documentos-enviados/{attachment}', [EnvelopeController::class, 'attachment'])->middleware('throttle:60,1')->name('envelopes.attachments.show');
    Route::get('/envelopes/{envelope}/documentos-pessoais/{identityDocument}', [EnvelopeController::class, 'identityDocument'])->middleware('throttle:60,1')->name('envelopes.identity');
    Route::post('/envelopes/{envelope}/provas/{kind}/reprocessar', [EnvelopeController::class, 'retryProof'])->middleware('throttle:20,1')->name('envelopes.proofs.retry');

    // Documentos do envelope
    Route::post('/envelopes/{envelope}/documentos', [DocumentController::class, 'store'])->name('documents.store');
    Route::put('/envelopes/{envelope}/documentos/ordem', [DocumentController::class, 'reorder'])->name('documents.reorder');
    Route::get('/envelopes/{envelope}/documentos/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('/envelopes/{envelope}/documentos/{document}/enviado', [DocumentController::class, 'uploaded'])->name('documents.uploaded');
    Route::get('/envelopes/{envelope}/documentos/{document}/espaco', [DocumentController::class, 'room'])->middleware('throttle:60,1')->name('documents.room');
    Route::delete('/envelopes/{envelope}/documentos/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    // Modelos. Criar, duplicar e usar pedem o portão send (o Visualizador só consulta, como em "Salvar como modelo");
    // editar e excluir seguem com quem criou e os administradores.
    Route::middleware('feature:templates')->group(function () {
        Route::get('/modelos', [TemplateController::class, 'index'])->name('templates.index');
        Route::post('/modelos', [TemplateController::class, 'store'])->middleware('can:send')->name('templates.store');
        Route::post('/modelos/{template}/usar', [TemplateController::class, 'use'])->middleware('can:send')->name('templates.use');
        Route::post('/modelos/{template}/copiar', [TemplateController::class, 'duplicate'])->middleware('can:send')->name('templates.duplicate');
        Route::delete('/modelos/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
    });
    // Envio em massa por planilha, a partir de um modelo (um envelope por linha, pela fila). O que já começou segue ao alcance de
    // quem iniciou e dos administradores (BatchController::authorizeBatch), também depois de mudar de plano.
    Route::get('/envios-em-massa', [BatchController::class, 'index'])->name('batches.index');
    Route::get('/envios-em-massa/{batch}', [BatchController::class, 'show'])->whereNumber('batch')->name('batches.show');
    Route::post('/envios-em-massa/{batch}/cancelar', [BatchController::class, 'cancel'])->whereNumber('batch')->name('batches.cancel');
    Route::post('/envios-em-massa/{batch}/anular', [BatchController::class, 'void'])->whereNumber('batch')->name('batches.void');
    Route::get('/envios-em-massa/{batch}/relatorio', [BatchController::class, 'report'])->whereNumber('batch')->name('batches.report');
    Route::middleware(['feature:templates', 'feature:bulk_send', 'can:send'])->group(function () {
        Route::get('/envios-em-massa/modelos', [BatchController::class, 'templates'])->middleware('throttle:120,1')->name('batches.templates');
        Route::get('/modelos/{template}/envio-em-massa', [BatchController::class, 'create'])->name('batches.create');
        Route::get('/modelos/{template}/envio-em-massa/planilha', [BatchController::class, 'sample'])->name('batches.sample');
        Route::post('/modelos/{template}/envio-em-massa/conferir', [BatchController::class, 'preview'])->middleware('throttle:20,1')->name('batches.preview');
        Route::post('/modelos/{template}/envio-em-massa', [BatchController::class, 'store'])->middleware('throttle:10,1')->name('batches.store');
    });

    // Pastas e contatos
    Route::post('/pastas', [FolderController::class, 'store'])->middleware('feature:folders')->name('folders.store');
    Route::put('/pastas/{folder}', [FolderController::class, 'update'])->name('folders.update');
    Route::delete('/pastas/{folder}', [FolderController::class, 'destroy'])->name('folders.destroy');
    Route::middleware('feature:contacts')->group(function () {
        Route::get('/contatos', [ContactController::class, 'index'])->name('contacts.index');
        Route::get('/contatos/buscar', [ContactController::class, 'search'])->name('contacts.search');
        Route::post('/contatos', [ContactController::class, 'store'])->name('contacts.store');
        Route::post('/contatos/lote', [ContactController::class, 'bulk'])->name('contacts.bulk');
        Route::put('/contatos/{contact}', [ContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contatos/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
    });

    // Links curtos (ods.li): a página dos clientes. O próprio domínio está em routes/short.php, com o prefixo `short.`. Sem ele no ar ou sem a
    // funcionalidade, 404 (ShortUrlController::middleware).
    Route::get('/links-curtos', [ShortUrlController::class, 'index'])->name('links.index');
    Route::get('/links-curtos/final', [ShortUrlController::class, 'ending'])->middleware('throttle:90,1')->name('links.ending');
    Route::post('/links-curtos', [ShortUrlController::class, 'store'])->middleware(['can:send', 'throttle:20,1'])->name('links.store');
    Route::put('/links-curtos/{link}', [ShortUrlController::class, 'update'])->middleware(['can:send', 'throttle:20,1'])->name('links.update');
    Route::delete('/links-curtos/{link}', [ShortUrlController::class, 'destroy'])->name('links.destroy');

    Route::get('/relatorios', ReportController::class)->middleware('feature:reports')->name('reports.index');
    Route::get('/relatorios/exportar', [ReportController::class, 'export'])->middleware('feature:reports')->name('reports.export');

    // Configurações
    Route::prefix('configuracoes')->name('settings.')->group(function () {
        Route::get('/', fn () => redirect()->route('settings.profile'));
        Route::get('/perfil', [SettingsController::class, 'profile'])->name('profile');
        Route::put('/perfil', [SettingsController::class, 'updateProfile'])->name('profile.update');
        Route::delete('/perfil/google', [SettingsController::class, 'unlinkGoogle'])->name('profile.google.destroy');
        // Troca do e-mail de login (janela Alterar e-mail): pedido com a senha, confirmação pelo código e cancelamento.
        Route::post('/perfil/email', [SettingsController::class, 'requestEmailChange'])->middleware('throttle:10,1')->name('profile.email.request');
        Route::post('/perfil/email/confirmar', [SettingsController::class, 'confirmEmailChange'])->middleware('throttle:10,1')->name('profile.email.confirm');
        Route::delete('/perfil/email', [SettingsController::class, 'cancelEmailChange'])->name('profile.email.cancel');
        Route::get('/assinatura', [SettingsController::class, 'signature'])->name('signature');
        Route::get('/seguranca', [SettingsController::class, 'security'])->name('security');
        // Verificação em duas etapas (App\Services\Auth\TwoFactor): ativar ou trocar para o app autenticador (QR Code) ou o
        // WhatsApp, desativar e códigos de recuperação.
        Route::post('/seguranca/duas-etapas', [TwoFactorSettingsController::class, 'start'])->middleware('throttle:10,1')->name('two-factor.start');
        Route::post('/seguranca/duas-etapas/whatsapp', [TwoFactorSettingsController::class, 'startWhatsApp'])->middleware('throttle:5,1')->name('two-factor.whatsapp');
        Route::post('/seguranca/duas-etapas/whatsapp/codigo', [TwoFactorSettingsController::class, 'sendCode'])->middleware('throttle:5,1')->name('two-factor.whatsapp-code');
        Route::delete('/seguranca/duas-etapas/ativacao', [TwoFactorSettingsController::class, 'cancel'])->name('two-factor.cancel');
        Route::post('/seguranca/duas-etapas/confirmar', [TwoFactorSettingsController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::post('/seguranca/duas-etapas/codigos', [TwoFactorSettingsController::class, 'codes'])->middleware('throttle:10,1')->name('two-factor.codes');
        Route::delete('/seguranca/duas-etapas', [TwoFactorSettingsController::class, 'destroy'])->middleware('throttle:10,1')->name('two-factor.destroy');
        Route::put('/senha', [SettingsController::class, 'updatePassword'])->name('password.update');
        // "Não sabe a senha atual?": o link para criar uma nova, no e-mail da pessoa (App\Services\Auth\PasswordLinks).
        Route::post('/senha/link', [SettingsController::class, 'sendOwnPasswordLink'])->middleware('throttle:5,1')->name('password.link');
        Route::put('/celular', [SettingsController::class, 'updatePhone'])->name('phone.update');
        Route::put('/medicao-de-anuncios', [SettingsController::class, 'updateAdTracking'])->name('ad-tracking.update');
        Route::get('/notificacoes', [NotificationController::class, 'preferences'])->name('notifications');
        Route::put('/notificacoes', [NotificationController::class, 'updatePreferences'])->name('notifications.update');
        Route::post('/assinatura', [SettingsController::class, 'saveSignature'])->name('signature.save');
        Route::post('/perfil/foto', [AvatarController::class, 'store'])->name('avatar.store');
        Route::delete('/perfil/foto', [AvatarController::class, 'destroy'])->name('avatar.destroy');
        Route::middleware('can:account-admin')->group(function () {
            // Plano e cobrança: plano atual, uso, cobranças e contratação online (anual por padrão).
            Route::get('/plano', [CheckoutController::class, 'show'])->name('plan');
            // Página de pagamento própria (cartão, Pix ou boleto pelo Asaas, sem tokenização nem cartão guardado).
            Route::get('/plano/pagamento', [CheckoutController::class, 'payment'])->name('plan.payment');
            Route::post('/plano/pagamento', [CheckoutController::class, 'pay'])->middleware('throttle:10,1')->name('plan.checkout');
            // Cupom de desconto digitado na página de pagamento: conferido na hora para o plano escolhido.
            Route::post('/plano/cupom', [CheckoutController::class, 'coupon'])->middleware('throttle:20,1')->name('plan.coupon');
            Route::get('/plano/pagamento/situacao', [CheckoutController::class, 'status'])->middleware('throttle:60,1')->name('plan.payment.status');
            Route::post('/plano/cancelar', [CheckoutController::class, 'cancel'])->name('plan.cancel');
            // Cancelar o plano (a cobrança recorrente para na hora; o plano segue até o fim do período pago).
            Route::post('/plano/cancelar-plano', [CheckoutController::class, 'cancelPlan'])->middleware('throttle:10,1')->name('plan.cancel-subscription');
            // Desfazer o cancelamento até o último dia: a renovação volta como antes.
            Route::post('/plano/desfazer-cancelamento', [CheckoutController::class, 'resumePlan'])->middleware('throttle:10,1')->name('plan.resume');
            // Plano menor: começa no próximo vencimento, sem pagar agora, e dá para desistir até lá.
            Route::post('/plano/mudar', [CheckoutController::class, 'change'])->middleware('throttle:10,1')->name('plan.change');
            Route::post('/plano/mudar/desfazer', [CheckoutController::class, 'keep'])->middleware('throttle:10,1')->name('plan.keep');
            // Trocar o cartão ou a forma de pagamento, sem mudar de plano: o cartão se informa na página do Asaas.
            Route::post('/plano/forma-de-pagamento', [CheckoutController::class, 'changeMethod'])->middleware('throttle:10,1')->name('plan.method');
            // Teste grátis do plano (Superadmin › Planos, dias de teste): sem cartão, um por conta.
            Route::post('/plano/teste', [CheckoutController::class, 'trial'])->middleware('throttle:10,1')->name('plan.trial');
            // Pague pelo uso e excedente (só as contas liberadas): ativar, sair, o cartão das faturas e a fatura que o cartão não pagou.
            Route::post('/plano/uso', [UsageController::class, 'activate'])->middleware('throttle:10,1')->name('plan.usage');
            Route::post('/plano/uso/cancelar', [UsageController::class, 'leave'])->middleware('throttle:10,1')->name('plan.usage.leave');
            Route::post('/plano/excedente', [UsageController::class, 'overage'])->middleware('throttle:10,1')->name('plan.overage');
            Route::post('/plano/cartao', [UsageController::class, 'card'])->middleware('throttle:10,1')->name('plan.card');
            Route::delete('/plano/cartao', [UsageController::class, 'forgetCard'])->middleware('throttle:10,1')->name('plan.card.remove');
            Route::post('/plano/faturas/{invoice}/cartao', [UsageController::class, 'retry'])->middleware('throttle:5,1')->name('plan.invoice.retry');
            Route::post('/plano/faturas/{invoice}/pix', [UsageController::class, 'pix'])->middleware('throttle:10,1')->name('plan.invoice.pix');
            // Indique e ganhe: o link de indicação da conta e as recompensas (1 mês grátis para os dois lados).
            Route::get('/indique-e-ganhe', [ReferralController::class, 'show'])->middleware('feature:referral')->name('referral');
            Route::get('/conta', [SettingsController::class, 'account'])->name('account');
            Route::put('/conta', [SettingsController::class, 'updateAccount'])->name('account.update');
            Route::get('/usuarios', [SettingsController::class, 'users'])->name('users');
            Route::post('/usuarios', [SettingsController::class, 'storeUser'])->name('users.store');
            Route::put('/usuarios/{user}', [SettingsController::class, 'updateUser'])->name('users.update');
            // Reenviar convite (quem nunca entrou) ou "Enviar link para criar nova senha" (quem já entrou).
            Route::post('/usuarios/{user}/link-de-senha', [SettingsController::class, 'sendPasswordLink'])->middleware('throttle:20,1')->name('users.password-link');
            Route::delete('/usuarios/{user}', [SettingsController::class, 'destroyUser'])->name('users.destroy');
            // API: tokens de acesso (pessoais) e webhooks de saída (da conta) na mesma página, em abas (?tab=webhooks).
            Route::get('/api', [SettingsController::class, 'api'])->name('api');
            Route::post('/api/tokens', [SettingsController::class, 'storeToken'])->name('tokens.store');
            Route::delete('/api/tokens/{apiToken}', [SettingsController::class, 'destroyToken'])->name('tokens.destroy');
            Route::delete('/api/aplicativos/{oauthConnection}', [SettingsController::class, 'destroyConnection'])->name('connections.destroy');
            Route::middleware('feature:webhooks')->group(function () {
                Route::post('/api/webhooks', [SettingsController::class, 'storeWebhook'])->name('webhooks.store');
                Route::put('/api/webhooks/{webhook}', [SettingsController::class, 'updateWebhook'])->name('webhooks.update');
                Route::delete('/api/webhooks/{webhook}', [SettingsController::class, 'destroyWebhook'])->name('webhooks.destroy');
                Route::post('/api/webhooks/{webhook}/testar', [SettingsController::class, 'testWebhook'])->middleware('throttle:10,1')->name('webhooks.test');
            });
            // Endereço antigo da página de webhooks (favoritos e links): abre a aba Webhooks da API.
            Route::get('/webhooks', fn () => to_route('settings.api', ['tab' => 'webhooks']))->name('webhooks');
        });
    });

    // ---------------------------------------------------------------- Superadmin
    Route::prefix('superadmin')->name('superadmin.')->middleware('superadmin')->group(function () {
        Route::get('/', Superadmin\DashboardController::class)->name('dashboard');
        Route::get('/recursos', [Superadmin\DashboardController::class, 'resources'])->middleware('superadmin:system')->name('resources');
        // O módulo da tela onde o botão está: Contas (Acessar como admin) ou Usuários.
        Route::post('/acessar-como/{user}', [ImpersonationController::class, 'start'])->middleware('superadmin:accounts,users')->name('impersonate');

        Route::middleware('superadmin:accounts')->group(function () {
            Route::get('/contas', [Superadmin\AccountController::class, 'index'])->name('accounts.index');
            Route::post('/contas', [Superadmin\AccountController::class, 'store'])->name('accounts.store');
            Route::get('/contas/{account}', [Superadmin\AccountController::class, 'show'])->name('accounts.show');
            Route::put('/contas/{account}', [Superadmin\AccountController::class, 'update'])->name('accounts.update');
            Route::post('/contas/{account}/status', [Superadmin\AccountController::class, 'setStatus'])->name('accounts.status');
            Route::delete('/contas/{account}', [Superadmin\AccountController::class, 'destroy'])->name('accounts.destroy');
            Route::post('/contas/lote', [Superadmin\AccountController::class, 'bulk'])->name('accounts.bulk');
            // Links curtos dos clientes: achar de quem é e bloquear.
            Route::get('/links-curtos', [Superadmin\ShortUrlController::class, 'index'])->name('short-links.index');
            Route::post('/links-curtos/{link}/bloqueio', [Superadmin\ShortUrlController::class, 'block'])->whereNumber('link')->name('short-links.block');
        });
        Route::middleware('superadmin:users')->group(function () {
            Route::get('/usuarios', [Superadmin\UserController::class, 'index'])->name('users.index');
            Route::post('/usuarios', [Superadmin\UserController::class, 'store'])->name('users.store');
            Route::post('/usuarios/lote', [Superadmin\UserController::class, 'bulk'])->name('users.bulk');
            // Um usuário: quem é da equipe só com o módulo Equipe (gate manage-user).
            Route::middleware('can:manage-user,user')->group(function () {
                Route::get('/usuarios/{user}', [Superadmin\UserController::class, 'show'])->name('users.show');
                Route::put('/usuarios/{user}', [Superadmin\UserController::class, 'update'])->name('users.update');
                Route::post('/usuarios/{user}/senha-link', [Superadmin\UserController::class, 'sendReset'])->name('users.reset-link');
                Route::post('/usuarios/{user}/encerrar-sessoes', [Superadmin\UserController::class, 'logoutSessions'])->name('users.sessions');
                Route::delete('/usuarios/{user}', [Superadmin\UserController::class, 'destroy'])->name('users.destroy');
                Route::put('/usuarios/{user}/funcionalidades', [Superadmin\UserController::class, 'features'])->name('users.features');
            });
        });
        Route::middleware('superadmin:team')->group(function () {
            Route::get('/equipe', [Superadmin\TeamController::class, 'index'])->name('team.index');
            Route::get('/equipe/candidatos', [Superadmin\TeamController::class, 'candidates'])->name('team.candidates');
            Route::post('/equipe', [Superadmin\TeamController::class, 'store'])->name('team.store');
            Route::put('/equipe/{user}/permissoes', [Superadmin\TeamController::class, 'permissions'])->name('team.permissions');
            Route::post('/equipe/{user}/revogar', [Superadmin\TeamController::class, 'revoke'])->name('team.revoke');
        });
        Route::middleware('superadmin:plans')->group(function () {
            Route::get('/planos', [Superadmin\PlanController::class, 'index'])->name('plans.index');
            Route::post('/planos', [Superadmin\PlanController::class, 'store'])->name('plans.store');
            Route::put('/planos/{plan}', [Superadmin\PlanController::class, 'update'])->name('plans.update');
            Route::delete('/planos/{plan}', [Superadmin\PlanController::class, 'destroy'])->name('plans.destroy');
            // Cupons de desconto da contratação online: aba Cupons de Planos (mesma permissão).
            Route::get('/planos/uso', [Superadmin\UsagePriceController::class, 'index'])->name('usage-prices.index');
            Route::post('/planos/uso', [Superadmin\UsagePriceController::class, 'store'])->name('usage-prices.store');
            Route::put('/planos/uso/limite', [Superadmin\UsagePriceController::class, 'cap'])->name('usage-prices.cap');
            Route::put('/planos/uso/{price}', [Superadmin\UsagePriceController::class, 'update'])->name('usage-prices.update');
            Route::delete('/planos/uso/{price}', [Superadmin\UsagePriceController::class, 'destroy'])->name('usage-prices.destroy');
            Route::get('/planos/cupons', [Superadmin\CouponController::class, 'index'])->name('coupons.index');
            Route::post('/planos/cupons', [Superadmin\CouponController::class, 'store'])->name('coupons.store');
            Route::put('/planos/cupons/{coupon}', [Superadmin\CouponController::class, 'update'])->name('coupons.update');
            Route::delete('/planos/cupons/{coupon}', [Superadmin\CouponController::class, 'destroy'])->name('coupons.destroy');
            // Parceiros (programa de indicação de contadores): link, cupom, comissão e o relatório do mês.
            Route::get('/planos/parceiros', [Superadmin\PartnerController::class, 'index'])->name('partners.index');
            Route::get('/planos/parceiros/comissao', [Superadmin\PartnerController::class, 'export'])->name('partners.export');
            Route::post('/planos/parceiros', [Superadmin\PartnerController::class, 'store'])->name('partners.store');
            Route::put('/planos/parceiros/{partner}', [Superadmin\PartnerController::class, 'update'])->name('partners.update');
            Route::delete('/planos/parceiros/{partner}', [Superadmin\PartnerController::class, 'destroy'])->name('partners.destroy');
        });
        Route::middleware('superadmin:billing')->group(function () {
            Route::get('/cobrancas', [Superadmin\BillingController::class, 'index'])->name('billing.index');
            Route::post('/cobrancas/assinatura', [Superadmin\BillingController::class, 'subscribe'])->name('billing.subscribe');
            Route::post('/cobrancas/avulsa', [Superadmin\BillingController::class, 'oneOff'])->name('billing.one-off');
            Route::post('/cobrancas/uso/{invoice}/cobrar', [Superadmin\UsageBillingController::class, 'charge'])->middleware('throttle:20,1')->name('usage-billing.charge');
            Route::post('/cobrancas/uso/{invoice}/dispensar', [Superadmin\UsageBillingController::class, 'waive'])->name('usage-billing.waive');
            Route::post('/cobrancas/uso/conta/{account}/cobrar', [Superadmin\UsageBillingController::class, 'settle'])->middleware('throttle:10,1')->name('usage-billing.settle');
            Route::post('/cobrancas/{payment}/cancelar', [Superadmin\BillingController::class, 'cancel'])->name('billing.cancel');
            Route::post('/cobrancas/{payment}/pagar', [Superadmin\BillingController::class, 'markPaid'])->name('billing.paid');
            Route::post('/cobrancas/{payment}/reenviar', [Superadmin\BillingController::class, 'resendLink'])->name('billing.resend');
            Route::put('/cobrancas/config', [Superadmin\BillingController::class, 'settings'])->name('billing.settings');
            Route::put('/cobrancas/lembretes', [Superadmin\BillingController::class, 'reminders'])->name('billing.reminders');
            // Origem: funil por campanha, página de entrada, referência, clique de anúncio e parceiro (OriginReport).
            Route::get('/origem', [Superadmin\OriginController::class, 'index'])->name('origin.index');
            Route::get('/origem/exportar', [Superadmin\OriginController::class, 'export'])->name('origin.export');
            Route::put('/origem/gasto', [Superadmin\OriginController::class, 'spend'])->name('origin.spend');
            // Guardar os identificadores de clique (desligado até a Política de privacidade 2.11).
            Route::put('/origem/identificadores', [Superadmin\OriginController::class, 'clickIds'])->name('origin.click-ids');
            Route::get('/origem/conversoes/{destination}.csv', [Superadmin\OriginController::class, 'feed'])->whereIn('destination', ['google'])->name('origin.feed');
        });
        Route::get('/funcionalidades', [Superadmin\FeatureController::class, 'index'])->name('features.index');
        Route::put('/funcionalidades', [Superadmin\FeatureController::class, 'update'])->name('features.update');
        Route::middleware('superadmin:integrations')->group(function () {
            Route::get('/integracoes', [Superadmin\IntegrationController::class, 'index'])->name('integrations.index');
            Route::put('/integracoes/{type}', [Superadmin\IntegrationController::class, 'update'])->name('integrations.update');
            Route::post('/integracoes/oauth/{oauthClient}/ativo', [Superadmin\OAuthClientController::class, 'toggle'])->name('integrations.oauth.toggle');
            Route::post('/integracoes/{type}/testar', [Superadmin\IntegrationController::class, 'test'])->middleware('throttle:30,1')->name('integrations.test');
            // Selo eletrônico ICP-Brasil: certificado .pfx/.p12 da operadora (multipart) e PDF de exemplo do teste.
            Route::post('/integracoes/selo/certificado', [Superadmin\SealCertificateController::class, 'store'])->middleware('throttle:10,1')->name('integrations.seal.store');
            Route::delete('/integracoes/selo/certificado', [Superadmin\SealCertificateController::class, 'destroy'])->name('integrations.seal.destroy');
            Route::get('/integracoes/selo/teste.pdf', [Superadmin\SealCertificateController::class, 'sample'])->name('integrations.seal.sample');
            // WhatsApp da plataforma: números, modelos, modelo de cada ação e histórico de envios.
            Route::get('/whatsapp', [Superadmin\WhatsAppController::class, 'index'])->name('whatsapp.index');
            Route::post('/whatsapp/sincronizar', [Superadmin\WhatsAppController::class, 'sync'])->middleware('throttle:20,1')->name('whatsapp.sync');
            Route::post('/whatsapp/webhook', [Superadmin\WhatsAppController::class, 'subscribe'])->middleware('throttle:10,1')->name('whatsapp.subscribe');
            // Conexão pela tela da Meta (Login do Facebook para Empresas): ida, volta, escolha do número e desistência.
            Route::post('/whatsapp/meta/conectar', [Superadmin\WhatsAppMetaController::class, 'start'])->middleware('throttle:10,1')->name('whatsapp.meta.start');
            Route::get('/whatsapp/meta/retorno', [Superadmin\WhatsAppMetaController::class, 'callback'])->middleware('throttle:20,1')->name('whatsapp.meta.callback');
            Route::post('/whatsapp/meta/concluir', [Superadmin\WhatsAppMetaController::class, 'finish'])->middleware('throttle:10,1')->name('whatsapp.meta.finish');
            Route::delete('/whatsapp/meta', [Superadmin\WhatsAppMetaController::class, 'cancel'])->name('whatsapp.meta.cancel');
            Route::post('/whatsapp/numeros/{id}/usar', [Superadmin\WhatsAppController::class, 'useNumber'])->name('whatsapp.numbers.use');
            Route::post('/whatsapp/numeros/{id}/registrar', [Superadmin\WhatsAppController::class, 'register'])->middleware('throttle:5,1')->name('whatsapp.numbers.register');
            Route::post('/whatsapp/modelos', [Superadmin\WhatsAppController::class, 'storeTemplate'])->middleware('throttle:30,1')->name('whatsapp.templates.store');
            Route::post('/whatsapp/modelos/recomendados', [Superadmin\WhatsAppController::class, 'recommended'])->middleware('throttle:5,1')->name('whatsapp.templates.recommended');
            Route::put('/whatsapp/modelos/{whatsappTemplate}', [Superadmin\WhatsAppController::class, 'updateTemplate'])->middleware('throttle:30,1')->name('whatsapp.templates.update');
            Route::delete('/whatsapp/modelos/{whatsappTemplate}', [Superadmin\WhatsAppController::class, 'destroyTemplate'])->name('whatsapp.templates.destroy');
            Route::post('/whatsapp/acoes/associar', [Superadmin\WhatsAppController::class, 'autoLink'])->middleware('throttle:10,1')->name('whatsapp.actions.autolink');
            Route::put('/whatsapp/acoes/{action}', [Superadmin\WhatsAppController::class, 'updateAction'])->name('whatsapp.actions.update');
            Route::post('/whatsapp/acoes/{action}/testar', [Superadmin\WhatsAppController::class, 'testAction'])->middleware('throttle:10,1')->name('whatsapp.actions.test');
            Route::put('/whatsapp/texto-comum', [Superadmin\WhatsAppController::class, 'sessionText'])->name('whatsapp.session-text');
            // WhatsApp por QR Code (WAHA): configuração, conectar (QR Code ou código de pareamento), situação e desconectar.
            Route::put('/whatsapp/qr', [Superadmin\WhatsAppQrController::class, 'update'])->name('whatsapp.qr.update');
            Route::post('/whatsapp/qr/conectar', [Superadmin\WhatsAppQrController::class, 'start'])->middleware('throttle:10,1')->name('whatsapp.qr.start');
            Route::get('/whatsapp/qr/situacao', [Superadmin\WhatsAppQrController::class, 'status'])->middleware('throttle:60,1')->name('whatsapp.qr.status');
            Route::post('/whatsapp/qr/codigo', [Superadmin\WhatsAppQrController::class, 'code'])->middleware('throttle:5,1')->name('whatsapp.qr.code');
            Route::post('/whatsapp/qr/retomar', [Superadmin\WhatsAppQrController::class, 'resume'])->name('whatsapp.qr.resume');
            Route::post('/whatsapp/qr/desconectar', [Superadmin\WhatsAppQrController::class, 'logout'])->middleware('throttle:5,1')->name('whatsapp.qr.logout');
            // SMS da plataforma (SMS Mais): provedores e ordem de envio, saldo, texto de cada ação e histórico de envios.
            Route::get('/sms', [Superadmin\SmsController::class, 'index'])->name('sms.index');
            Route::post('/sms/atualizar', [Superadmin\SmsController::class, 'refresh'])->middleware('throttle:20,1')->name('sms.refresh');
            Route::put('/sms/provedores', [Superadmin\SmsController::class, 'providers'])->name('sms.providers.update');
            Route::post('/sms/provedores/{provider}/retomar', [Superadmin\SmsController::class, 'resume'])->whereIn('provider', ['smsmais', 'comtele'])->name('sms.providers.resume');
            Route::post('/sms/mensagens/{smsMessage}/consultar', [Superadmin\SmsController::class, 'check'])->middleware('throttle:30,1')->name('sms.messages.check');
            Route::put('/sms/configuracoes', [Superadmin\SmsController::class, 'settings'])->name('sms.settings');
            Route::post('/sms/acoes/ligar', [Superadmin\SmsController::class, 'enableAll'])->name('sms.actions.enable');
            Route::put('/sms/acoes/{action}', [Superadmin\SmsController::class, 'updateAction'])->name('sms.actions.update');
            Route::post('/sms/acoes/{action}/testar', [Superadmin\SmsController::class, 'testAction'])->middleware('throttle:10,1')->name('sms.actions.test');
        });
        // CLI do servidor (docs/modulos/cli.md): a página e o ingresso. O WebSocket (/superadmin/cli/servidor) o nginx do host
        // entrega ao serviço da CLI e não chega aqui.
        Route::middleware('superadmin:cli')->group(function () {
            Route::get('/cli', [Superadmin\CliController::class, 'index'])->name('cli');
            Route::post('/cli/ingresso', [Superadmin\CliController::class, 'ticket'])->middleware('throttle:30,1')->name('cli.ticket');
        });
        Route::middleware('superadmin:system')->group(function () {
            Route::get('/sistema', [Superadmin\SystemController::class, 'index'])->name('system.index');
            Route::post('/sistema/acao/{action}', [Superadmin\SystemController::class, 'action'])->name('system.action');
            Route::delete('/sistema/erros', [Superadmin\SystemController::class, 'clearErrors'])->name('system.errors.clear');
            Route::post('/sistema/configuracoes', [Superadmin\SystemController::class, 'settings'])->name('system.settings');
            Route::get('/configuracoes', [Superadmin\SettingsController::class, 'index'])->name('settings.index');
            Route::get('/configuracoes/gerais', [Superadmin\SettingsController::class, 'general'])->name('settings.general');
            Route::get('/configuracoes/cadastro/previa', [Superadmin\SettingsController::class, 'signupPreview'])->name('settings.signup.preview');
            Route::get('/configuracoes/vps', [Superadmin\SettingsController::class, 'vps'])->name('settings.vps');
            // Versão mínima dos apps do celular (docs/modulos/app-login.md).
            Route::get('/configuracoes/apps', [Superadmin\AppVersionController::class, 'show'])->name('settings.apps');
            Route::put('/configuracoes/apps', [Superadmin\AppVersionController::class, 'update'])->name('settings.apps.update');
            Route::get('/configuracoes/vps/status', [Superadmin\SettingsController::class, 'status'])->name('settings.vps.status');
            Route::post('/configuracoes/vps/nome-do-host', [Superadmin\SettingsController::class, 'hostname'])->middleware('throttle:10,1')->name('settings.vps.hostname');
            Route::post('/configuracoes/vps/dns', [Superadmin\SettingsController::class, 'dns'])->middleware('throttle:10,1')->name('settings.vps.dns');
            Route::post('/sistema/versoes', [Superadmin\ReleaseController::class, 'store'])->name('system.releases.store');
            Route::post('/sistema/versoes/ia', [Superadmin\ReleaseController::class, 'write'])->middleware('throttle:10,1')->name('system.releases.write');
            Route::get('/sistema/git', [Superadmin\ReleaseController::class, 'git'])->name('system.git');
            Route::post('/sistema/versoes/{release}/cancelar', [Superadmin\ReleaseController::class, 'cancel'])->name('system.releases.cancel');
            Route::get('/sistema/versoes/status', [Superadmin\ReleaseController::class, 'status'])->name('system.releases.status');
        });
        // ---- Operação do Superadmin (painel Hoje, busca, conta, saúde da plataforma): cada rota com o módulo dela.
        Route::get('/funcionalidades/{key}/ajustes', [Superadmin\FeatureController::class, 'overrides'])->where('key', '[a-z0-9_.]+')->name('features.overrides');
        // Busca global do cabeçalho (grupos conforme os módulos) e os seletores de conta e de pessoa com busca no servidor.
        Route::middleware('throttle:120,1')->group(function () {
            Route::get('/buscar', Superadmin\SearchController::class)->name('search');
            Route::get('/buscar/contas', [Superadmin\SearchController::class, 'accounts'])->name('search.accounts');
            Route::get('/buscar/pessoas', [Superadmin\SearchController::class, 'people'])->name('search.people');
        });
        Route::middleware('superadmin:accounts')->group(function () {
            // Página da conta: estender o teste grátis ou os dias grátis (dias e motivo no log).
            Route::post('/contas/{account}/estender', [Superadmin\AccountController::class, 'extend'])->name('accounts.extend');
        });
        Route::middleware('superadmin:plans')->group(function () {
            // Plano das novas contas do cadastro público (antes em Configurações gerais).
            Route::put('/planos/cadastro/plano', [Superadmin\PlanController::class, 'signupPlan'])->name('plans.signup');
            Route::get('/planos/cupons/{coupon}/usos', [Superadmin\CouponController::class, 'redemptions'])->name('coupons.redemptions');
        });
        Route::middleware('superadmin:system')->group(function () {
            // Painel (item próprio do menu, antes a aba Configurações › Sistema): uso da VPS, saúde, versões e a saúde da
            // plataforma (jobs com falha e provas). O endereço antigo da aba segue levando para lá.
            Route::get('/dashboard', [Superadmin\SystemController::class, 'dashboard'])->name('system.dashboard');
            Route::redirect('/configuracoes/sistema', '/superadmin/dashboard');
            Route::post('/sistema/jobs/{uuid}/reprocessar', [Superadmin\HealthController::class, 'retryJob'])->name('system.jobs.retry');
            Route::delete('/sistema/jobs/{uuid}', [Superadmin\HealthController::class, 'forgetJob'])->name('system.jobs.forget');
            Route::post('/sistema/provas/{proof}/reemitir', [Superadmin\HealthController::class, 'retryProof'])->where('proof', '[0-9]{1,18}')->middleware('throttle:30,1')->name('system.proofs.retry');
        });
        Route::get('/atividades', [Superadmin\DashboardController::class, 'activity'])->name('activity');
    });

    if (app()->environment('local', 'testing')) {
        Route::get('/dev/ui', DevUiController::class)->name('dev.ui');
    }
});
