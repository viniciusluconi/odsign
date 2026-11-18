<?php

namespace App\Providers;

use App\Http\Middleware\SiteApiKey;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Signup;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use App\Services\Auth\LoginHandoffs;
use App\Services\Billing\AsaasClient;
use App\Services\FeatureManager;
use App\Services\Git\GitRepository;
use App\Services\IntegrationConfigurator;
use App\Services\Journeys\JourneyService;
use App\Services\OAuth\OAuthServer;
use App\Services\Support\SiteSupport;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FeatureManager::class);
        $this->app->bind(AnthropicService::class, fn () => AnthropicService::fromIntegration());
        $this->app->bind(GitRepository::class, fn () => GitRepository::fromIntegration());
        // Sem este binding o container montaria AsaasClient sem chave (BillingService injetado nunca falaria com o Asaas).
        $this->app->bind(AsaasClient::class, fn () => AsaasClient::fromConfig());
    }

    public function boot(): void
    {
        // Decisão de produto: senha com no mínimo 6 caracteres e nenhuma outra regra.
        Password::defaults(fn () => Password::min(6));

        app(IntegrationConfigurator::class)->apply();

        Route::bind('template', fn ($v) => Envelope::templates()->withTrashed()->findOrFail($v));

        Gate::define('superadmin', fn (User $u) => $u->is_superadmin);
        Gate::define('account-admin', fn (User $u) => $u->isAdmin());
        Gate::define('send', fn (User $u) => $u->canSend() && feature('envelopes.send', $u));

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()));
        RateLimiter::for('signing', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        // API v1 e app: 120 por minuto; o aplicativo conectado (OAuth) tem o balde da conexão, achado pelo próprio access
        // token (o limitador roda antes do auth.token), para não disputar com o uso da pessoa nem com outro aplicativo.
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by(($c = OAuthServer::connectionIdFor($r)) ? 'oauth:'.$c : ($r->user()?->id ?: $r->ip())));
        // Troca de código, renovação e revogação do OAuth: por aplicativo e IP.
        RateLimiter::for('oauth-token', fn (Request $r) => Limit::perMinute(60)->by('oauth-token:'.mb_substr((string) ($r->getUser() ?: $r->input('client_id')), 0, 64).'|'.$r->ip()));
        // Painel Ajuda: a consulta da conversa (a cada 2 s esperando a IA) e o envio, em baldes próprios por pessoa.
        RateLimiter::for('support-poll', fn (Request $r) => Limit::perMinute(90)->by('support-poll:'.($r->user()?->id ?: $r->ip())));
        RateLimiter::for('support-send', fn (Request $r) => [
            Limit::perMinute(10)->by('support-send:'.($r->user()?->id ?: $r->ip())),
            Limit::perHour(60)->by('support-send-hour:'.($r->user()?->id ?: $r->ip())),
        ]);
        // Chat do site (sem login, SiteSupport): pedidos por minuto (as conversas começadas por IP, por e-mail e no total
        // do dia ficam em SiteChatController::START_LIMITS); consultar e escrever, por conversa (o cookie) e por IP.
        // Mensagem em português para o chat.
        $siteChat = fn (Limit $limit) => $limit->response(fn (Request $r, array $headers) => response()->json(
            ['message' => 'Muitas tentativas seguidas. Espere um pouco e tente de novo.'], 429, $headers + ['Cache-Control' => 'no-store, private'],
        ));
        // A conversa pelo cookie; sem ele (quem ainda não começou), pelo IP: nunca uma chave só para todos.
        $siteToken = fn (Request $r) => is_string($t = $r->cookie(SiteSupport::COOKIE)) && $t !== '' ? 'conversa:'.sha1($t) : 'ip:'.$r->ip();
        RateLimiter::for('site-chat-start', fn (Request $r) => array_map($siteChat, [
            Limit::perMinute(10)->by('site-chat-form:'.$r->ip()),
        ]));
        RateLimiter::for('site-chat-poll', fn (Request $r) => array_map($siteChat, [
            Limit::perMinute(90)->by('site-chat-poll:'.$siteToken($r)),
            Limit::perMinute(240)->by('site-chat-poll-ip:'.$r->ip()),
        ]));
        RateLimiter::for('site-chat-send', fn (Request $r) => array_map($siteChat, [
            Limit::perMinute(10)->by('site-chat-send:'.$siteToken($r)),
            Limit::perHour(60)->by('site-chat-send-hour:'.$siteToken($r)),
            Limit::perMinute(30)->by('site-chat-send-ip:'.$r->ip()),
        ]));

        // Os mesmos baldes para o chat pela API pública que o site (fora deste app) chama com a chave dele: a conversa
        // pelo X-Chat-Token e quem está no site pelo X-Visitor-Ip repassado (o IP do pedido é o do servidor do site).
        $visitor = fn (Request $r) => SiteApiKey::visitorIp($r);
        $apiToken = fn (Request $r) => is_string($t = $r->header('X-Chat-Token')) && $t !== '' ? 'conversa:'.sha1($t) : 'ip:'.$visitor($r);
        RateLimiter::for('site-api-chat-start', fn (Request $r) => array_map($siteChat, [
            Limit::perMinute(10)->by('site-chat-form:'.$visitor($r)),
        ]));
        RateLimiter::for('site-api-chat-poll', fn (Request $r) => array_map($siteChat, [
            Limit::perMinute(90)->by('site-chat-poll:'.$apiToken($r)),
            Limit::perMinute(240)->by('site-chat-poll-ip:'.$visitor($r)),
        ]));
        RateLimiter::for('site-api-chat-send', fn (Request $r) => array_map($siteChat, [
            Limit::perMinute(10)->by('site-chat-send:'.$apiToken($r)),
            Limit::perHour(60)->by('site-chat-send-hour:'.$apiToken($r)),
            Limit::perMinute(30)->by('site-chat-send-ip:'.$visitor($r)),
        ]));
        // Fale conosco pelo site: 5 a cada 10 minutos por quem está no site.
        RateLimiter::for('site-api-contact', fn (Request $r) => Limit::perMinutes(10, 5)->by('site-contact:'.$visitor($r))->response(fn (Request $r, array $headers) => response()->json(
            ['message' => 'Muitas mensagens seguidas. Espere alguns minutos e tente de novo.'], 429, $headers + ['Cache-Control' => 'no-store, private'],
        )));

        Event::listen(Login::class, function (Login $e) {
            $first = $e->user instanceof User && $e->user->last_login_at === null;
            $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            // A forma de entrar (Google, código por SMS, cadastro) vem do LoginHandoffs; a senha fica como antes.
            $method = request()->attributes->get('login_method');
            ActivityLog::record('login', $e->user, [], is_string($method) && $method !== 'password' && isset(LoginHandoffs::METHODS[$method]) ? $e->user->activityLabel().' ('.LoginHandoffs::METHODS[$method].')' : null);
            // Primeiro acesso de quem foi criado por um administrador: boas-vindas da equipe pelo WhatsApp. O cadastro
            // público tem as próprias boas-vindas, e o "acessar como" do Superadmin não conta como acesso da pessoa.
            if ($first && ! $e->user->is_superadmin && ! request()->routeIs('*impersonate*')) {
                JourneyService::safely(function (JourneyService $j) use ($e) {
                    if (! Signup::where('user_id', $e->user->id)->exists()) {
                        $j->trigger($e->user, 'welcome_team', 'first_login', null, true);
                    }
                });
            }
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? ActivityLog::record('logout', $e->user) : null);
    }
}
