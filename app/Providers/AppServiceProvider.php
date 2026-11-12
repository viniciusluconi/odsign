<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Signup;
use App\Models\User;
use App\Services\Ai\AnthropicService;
use App\Services\Billing\AsaasClient;
use App\Services\FeatureManager;
use App\Services\Git\GitRepository;
use App\Services\IntegrationConfigurator;
use App\Services\Journeys\JourneyService;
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
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));

        Event::listen(Login::class, function (Login $e) {
            $first = $e->user instanceof User && $e->user->last_login_at === null;
            $e->user->forceFill(['last_login_at' => now()])->saveQuietly();
            ActivityLog::record('login', $e->user);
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
