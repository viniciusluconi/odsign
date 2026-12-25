<?php

namespace Tests\Concerns;

use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Testing\TestResponse;

/**
 * Navegadores separados no mesmo teste, com as sessões no banco, como na produção: cada um guarda os próprios cookies (os
 * que as respostas gravaram), e nada passa de um pedido ao outro pela memória.
 */
trait OpensBrowsers
{
    /** @var array<string, array<string, string>> cookies de cada navegador, cifrados como chegam a ele */
    private array $jars = [];

    protected function databaseSessions(): void
    {
        config(['session.driver' => 'database']);
    }

    protected function browser(string $name, string $method, string $url, array $data = []): TestResponse
    {
        // O que guarda a sessão ou a pessoa do pedido anterior sai da memória.
        $this->app['session']->forgetDrivers();
        $this->app['auth']->forgetGuards();
        $this->app['cookie']->flushQueuedCookies();
        foreach (['session.store', 'auth.driver', 'redirect'] as $service) {
            $this->app->forgetInstance($service);
        }
        $response = $this->call($method, $url, $data, $this->jars[$name] ?? []);
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->jars[$name][$cookie->getName()]);
            } else {
                $this->jars[$name][$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }

    protected function signIn(string $browser, User $user, string $password, bool $remember = true): TestResponse
    {
        return $this->browser($browser, 'POST', route('login'), ['email' => $user->email, 'password' => $password, 'remember' => $remember]);
    }

    protected function assertSignedIn(string $browser, string $message = ''): void
    {
        $this->assertSame(200, $this->browser($browser, 'GET', route('home'))->getStatusCode(), $message ?: "{$browser} continua dentro");
    }

    protected function assertSignedOut(string $browser, string $message = ''): void
    {
        $this->assertStringStartsWith(route('login'), (string) $this->browser($browser, 'GET', route('home'))->headers->get('Location'), $message ?: "{$browser} volta ao login");
    }

    /** Um cookie que já estava no navegador, cifrado como o app o grava. */
    protected function putCookie(string $browser, string $name, string $value): void
    {
        $encrypter = $this->app['encrypter'];
        $this->jars[$browser][$name] = $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()).$value, false);
    }

    protected function hasCookie(string $browser, string $name): bool
    {
        return isset($this->jars[$browser][$name]);
    }
}
