<?php

namespace App\Providers;

use App\Auth\EmailUserProvider;
use App\Http\Middleware\SiteApiKey;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\User;
use App\Services\Ai\AnthropicReader;
use App\Services\Ai\DocumentReader;
use App\Services\Ai\TextWriter;
use App\Services\Auth\LoginAttempts;
use App\Services\Auth\LoginHandoffs;
use App\Services\Billing\AsaasClient;
use App\Services\FeatureManager;
use App\Services\Git\GitRepository;
use App\Services\IntegrationConfigurator;
use App\Services\Mail\HostingerMailClient;
use App\Services\Mail\HostingerTransport;
use App\Support\Network;
use App\Support\Phone;
use Illuminate\Auth\Access\Response as Access;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FeatureManager::class);
        $this->app->bind(GitRepository::class, fn () => GitRepository::fromIntegration());
        // Sem este binding o container montaria AsaasClient sem chave (BillingService injetado nunca falaria com o Asaas).
        $this->app->bind(AsaasClient::class, fn () => AsaasClient::fromConfig());
        // Preencher com IA: quem lê o documento (os testes trocam por um leitor falso).
        $this->app->bind(DocumentReader::class, AnthropicReader::class);
        $this->app->bind(TextWriter::class, AnthropicReader::class);
    }

    public function boot(): void
    {
        // Login e nova senha procuram o e-mail em minúsculas (App\Auth\EmailUserProvider).
        Auth::provider('eloquent-email', fn ($app, array $config) => new EmailUserProvider($app['hash'], $config['model']));
        // Transporte da Mail API da Hostinger (Superadmin › Integrações › E-mail, envio "Hostinger").
        Mail::extend('hostinger', fn (array $config) => new HostingerTransport(
            new HostingerMailClient((string) ($config['token'] ?? '')),
            (string) ($config['mailbox'] ?? ''),
            (string) ($config['from_name'] ?? config('app.name')),
            ! empty($config['fallback']) ? fn () => Mail::mailer('smtp')->getSymfonyTransport() : null,
        ));
        // Decisão de produto: senha com no mínimo 6 caracteres e nenhuma outra regra.
        Password::defaults(fn () => Password::min(6));

        app(IntegrationConfigurator::class)->apply();

        // Só modelos da conta; o que não é um UUID é 404 (o PostgreSQL recusaria a consulta).
        Route::bind('template', fn ($v) => (new Envelope)->resolveRouteBindingQuery(Envelope::templates(), $v)->firstOrFail());

        Gate::define('superadmin', fn (User $u) => $u->is_superadmin);
        // Configurações da conta (dados, usuários, plano e API): o administrador dela. O Superadmin sem conta não tem nenhuma.
        Gate::define('account-admin', fn (User $u) => $u->isAdmin() && $u->account_id !== null);
        Gate::define('send', fn (User $u) => $u->canSend() && feature('envelopes.send', $u));
        // Superadmin › Usuários é dos usuários dos clientes: quem é da equipe só é gerenciado com o módulo Equipe.
        Gate::define('manage-user', fn (User $me, User $user) => ! $user->is_superadmin || feature('superadmin.team', $me) ? Access::allow() : Access::deny('Superadmins são gerenciados só em Equipe.'));

        // Pedidos seguidos da mesma pessoa; as senhas erradas têm também um teto por rede e um por conta (LoginAttempts). No passo que
        // não leva o e-mail (a senha que liga o Google), a pessoa é a sessão. Lido como texto (`strict`): com uma lista no lugar dele,
        // a recusa é a do formulário.
        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(5)->by(($r->string('email', '', true)->lower()->value() ?: Phone::normalize($r->string('phone', '', true)->value()) ?: ($r->hasSession() ? $r->session()->getId() : '')).'|'.$r->ip()));
        // Foto do documento, CPF e documentos pedidos na assinatura: conferir custa mais que abrir a página, então o limite é
        // menor, mas de cada link e de cada coisa. Quem assina ao lado pela mesma internet não conta para ele, e o teto por
        // rede protege o servidor.
        RateLimiter::for('signing-proof', fn (Request $r) => [
            Limit::perMinute(30)->by('prova:'.$r->route()?->getName().':'.hash('sha256', (string) $r->route('token')).'|'.$r->ip()),
            Limit::perMinute(300)->by('prova-rede:'.$r->ip()),
        ]);
        // Por link, e não só pela rede: num escritório ou numa assembleia, muita gente assina pela mesma internet. O teto por
        // rede fica alto e segura quem tenta adivinhar links (o código tem 65 bits).
        RateLimiter::for('signing', fn (Request $r) => [
            Limit::perMinute(90)->by('link:'.hash('sha256', (string) $r->route('token')).'|'.$r->ip()),
            Limit::perMinute(1200)->by('rede:'.$r->ip()),
        ]);
        // Domínio curto (routes/short.php): folga para quem abre muitos links pela mesma internet, e pouco para quem tenta adivinhá-los.
        RateLimiter::for('short', fn (Request $r) => Limit::perMinute(240)->by('curto:'.$r->ip()));
        // API v1 e app: 120 por minuto para quem usa o token, e não para a rede: um sistema atende várias contas e um escritório
        // tem vários celulares pelo mesmo endereço. O limitador roda antes do auth.token, então acha o dono pelo próprio token.
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by(ApiToken::limitKey($r->bearerToken()) ?? $r->ip()));
        // Troca de código, renovação e revogação do OAuth: por aplicativo e IP.
        RateLimiter::for('oauth-token', fn (Request $r) => Limit::perMinute(60)->by('oauth-token:'.mb_substr((string) ($r->getUser() ?: $r->string('client_id', '', true)), 0, 64).'|'.$r->ip()));
        // Fale conosco pelo site (pela API pública, com o IP repassado pelo site): 5 a cada 10 minutos por quem está no site.
        $visitor = fn (Request $r) => SiteApiKey::visitorIp($r);
        RateLimiter::for('site-api-contact', fn (Request $r) => Limit::perMinutes(10, 5)->by('site-contact:'.$visitor($r))->response(fn (Request $r, array $headers) => response()->json(
            ['message' => 'Muitas mensagens seguidas. Espere alguns minutos e tente de novo.'], 429, $headers + ['Cache-Control' => 'no-store, private'],
        )));
        // Links curtos grátis do site, pela rede de quem está nele: o pedido recusado também pode ter virado uma consulta ao Google. Quantos
        // links cada pessoa cria é outra conta, a do FreeLinks.
        RateLimiter::for('site-api-links', fn (Request $r) => array_map(fn (Limit $limit) => $limit->response(fn (Request $r, array $headers) => response()->json(
            ['message' => 'Muitos pedidos seguidos. Espere um pouco e tente de novo.'], 429, $headers + ['Cache-Control' => 'no-store, private'],
        )), [
            Limit::perMinute(10)->by('site-links:'.Network::prefix($visitor($r))),
            Limit::perDay(60)->by('site-links-dia:'.Network::prefix($visitor($r))),
        ]));

        Event::listen(Login::class, function (Login $e) {
            $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            // A forma de entrar (Google, código por SMS, cadastro) vem do LoginHandoffs; a senha fica como antes.
            $method = request()->attributes->get('login_method');
            ActivityLog::record('login', $e->user, [], is_string($method) && $method !== 'password' && isset(LoginHandoffs::METHODS[$method]) ? $e->user->activityLabel().' ('.LoginHandoffs::METHODS[$method].')' : null);
        });
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => app(LoginAttempts::class)->passwordCreated((string) $e->user->email, request()->ip()));
        Event::listen([Logout::class, CurrentDeviceLogout::class], fn (Logout|CurrentDeviceLogout $e) => $e->user ? ActivityLog::record('logout', $e->user) : null);
    }
}
