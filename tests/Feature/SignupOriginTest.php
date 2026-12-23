<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\SignupOrigin;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    /** Do clique de anúncio, só o que tem uso: o gclid (a conversão no Google Ads) ou o nome da plataforma (o relatório Origem). */
    public function test_from_an_ad_click_only_what_has_a_use_is_stored(): void
    {
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
        $click = fn (array $query) => SignupOrigin::fromRequest(Request::create('/cadastro', 'GET', $query + ['utm_source' => 'x']))['click'] ?? null;
        $this->assertSame(['gclid' => 'G1'], $click(['gclid' => 'G1', 'gbraid' => 'GB1', 'fbclid' => 'IwAR_1']));
        $this->assertSame(['platform' => 'google'], $click(['wbraid' => 'WB1']));
        $this->assertSame(['platform' => 'meta'], $click(['fbclid' => 'IwAR_1']));
        $this->assertSame(['platform' => 'microsoft'], $click(['msclkid' => 'bing1']));
        $this->assertNull($click(['fbclid' => '<script>']));
        // A origem guardada antes, com o código de cada plataforma, passa a valer só pelo nome dela.
        $this->assertSame(['platform' => 'meta'], SignupOrigin::normalize(['click' => ['fbclid' => 'IwAR_1']])['click']);
        $this->assertSame(['platform' => 'meta'], SignupOrigin::normalize(['click' => ['platform' => 'meta']])['click']);
        $this->assertNull(SignupOrigin::normalize(['click' => ['platform' => 'outra'], 'utm' => ['source' => 'x']])['click'] ?? null);

        // No cadastro inteiro, o código da Meta segue no endereço e não fica em lugar nenhum.
        $this->signupReady();
        $query = ['fbclid' => 'IwAR_codigo_da_pessoa', 'utm_source' => 'instagram', 'utm_medium' => 'bio'];
        $this->assertSame('IwAR_codigo_da_pessoa', SignupOrigin::query(Request::create('/', 'GET', $query))['fbclid']);
        $this->get('/cadastro?'.http_build_query($query))->assertOk();
        $this->inertiaPost(route('signup.start'), ['email' => 'nova@empresa.test']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'password' => '123456']);
        $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSignupCode()])->assertRedirect();
        $account = User::where('email', 'nova@empresa.test')->sole()->account;
        $this->assertSame([['source' => 'instagram', 'medium' => 'bio'], ['platform' => 'meta']], [$account->setting('signup.origin.utm'), $account->setting('signup.origin.click')]);
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            $this->assertStringNotContainsString('IwAR_codigo_da_pessoa', (string) json_encode(DB::table($table)->get()), $table);
        }
        $this->assertStringContainsString('clique do anúncio da Meta', (string) SignupOrigin::label($account->setting('signup.origin')));
        $this->actingAs(User::factory()->superadmin()->create())->get(route('superadmin.origin.index', ['dimension' => 'click']))
            ->assertInertia(fn ($p) => $p->where('funnel.rows.0.key', 'meta')->where('funnel.rows.0.signups', 1)->where('funnel.rows.0.accounts', 1));
    }
}
