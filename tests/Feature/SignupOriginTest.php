<?php

namespace Tests\Feature;

use App\Support\SignupOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Origem do cadastro público (App\Support\SignupOrigin): a campanha (UTM) e o endereço de chegada viajam pela URL do site
 * até o cadastro do app, sem cookie, e ficam no cadastro, na conta e no Superadmin, para medir anúncios e links.
 */
class SignupOriginTest extends TestCase
{
    use LoginHelpers;

    protected const UTM = ['utm_source' => 'youtube', 'utm_medium' => 'video', 'utm_campaign' => 'teste-30s'];

    public function test_a_later_visit_without_a_campaign_keeps_the_campaign_already_stored(): void
    {
        $session = $this->app['session']->driver();
        $visit = function (array $query) use ($session): Request {
            $request = Request::create('/cadastro', 'GET', $query);
            $request->setLaravelSession($session);
            SignupOrigin::remember($request);

            return $request;
        };

        $visit(['utm_source' => 'youtube', 'utm_campaign' => 'teste-30s']);
        $request = $visit(['ref' => 'odsign.com.br']);
        $this->assertSame(['utm' => ['source' => 'youtube', 'campaign' => 'teste-30s']], Arr::except(SignupOrigin::stored($request), ['at', 'lp', 'ts']), 'só o ref não apaga a campanha');

        $request = $visit(['utm_source' => 'instagram', 'ref' => 'odsign.com.br']);
        $this->assertSame(['utm' => ['source' => 'instagram'], 'ref' => 'odsign.com.br'], Arr::except(SignupOrigin::stored($request), ['at', 'lp', 'ts']), 'outra campanha substitui');
    }
}
