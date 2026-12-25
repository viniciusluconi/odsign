<?php

namespace Tests\Concerns;

use App\Models\Feature;
use App\Models\Setting;
use App\Models\ShortUrl;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Support\ShortLink;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;

/** Links curtos ligados para todos e o domínio curto (ods.li, no phpunit.xml) servindo aos links do app. */
trait MakesShortLinks
{
    protected function linksOn(bool $on = true): void
    {
        Feature::where('key', ShortUrls::FEATURE)->update(['default_enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    /** O interruptor de Configurações gerais: os links do app pelo domínio curto. */
    protected function appLinksOn(bool $on = true): void
    {
        Setting::put(ShortLink::SETTING, $on ? '1' : '0');
    }

    protected function short(User $user, string $url = 'https://www.exemplo.com.br/pagina', ?string $ending = null): ShortUrl
    {
        return app(ShortUrls::class)->create($user->fresh(), $url, $ending);
    }

    /** Quem recebe o link o abre, sem conta. Depois dele, os endereços do app (route) voltam ao APP_URL. */
    protected function visit(string|ShortUrl $link): TestResponse
    {
        $response = $this->get('https://ods.li/'.($link instanceof ShortUrl ? $link->code : ltrim($link, '/')));
        $this->app->instance('request', Request::create((string) config('app.url')));

        return $response;
    }
}
