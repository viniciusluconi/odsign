<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\Setting;
use App\Models\User;
use App\Services\FeatureManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Superadmin › Painel › Ações: o que cada uma faz e o que continua valendo depois dela. */
class SystemActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A manutenção fica no cache do teste, e não no arquivo que os outros testes em paralelo leriam.
        config(['app.maintenance.driver' => 'cache', 'app.maintenance.store' => 'array']);
        $this->actingAs(User::factory()->superadmin()->create());
    }

    protected function tearDown(): void
    {
        Artisan::call('up');
        parent::tearDown();
    }

    public function test_who_turns_maintenance_on_stays_in_the_panel_and_everyone_else_sees_a_page_in_portuguese(): void
    {
        $panel = route('superadmin.system.dashboard');
        $pass = $this->from($panel)->post(route('superadmin.system.action', 'maintenance-on'))->assertRedirect($panel)->assertSessionHas('success')->getCookie('laravel_maintenance', false);
        $this->assertNotNull($pass, 'a resposta traz o passe deste navegador');

        // Os outros: a página do app nas telas, JSON na API, e a verificação de saúde responde.
        $this->get($panel)->assertStatus(503)->assertInertia(fn ($p) => $p->component('Error')->where('status', 503)->where('message', null));
        $this->get('/')->assertStatus(503)->assertInertia(fn ($p) => $p->component('Error'));
        $this->getJson('/api/v1/envelopes')->assertStatus(503)->assertJsonStructure(['message']);
        $this->get('/up')->assertOk();

        // Quem ativou: o painel, com o link para entrar por outro aparelho.
        $link = $this->withUnencryptedCookie('laravel_maintenance', $pass->getValue())->get($panel)->assertOk()
            ->assertInertia(fn ($p) => $p->component('Superadmin/System')->where('system.details.maintenance', true))->viewData('page')['props']['system']['maintenanceUrl'];
        $this->unencryptedCookies = [];
        $this->assertNotNull($this->get($link)->assertRedirect('/')->getCookie('laravel_maintenance', false));

        $this->withUnencryptedCookie('laravel_maintenance', $pass->getValue())->post(route('superadmin.system.action', 'maintenance-off'))->assertSessionHas('success');
        $this->unencryptedCookies = [];
        $this->get($panel)->assertOk()->assertInertia(fn ($p) => $p->where('system.details.maintenance', false)->where('system.maintenanceUrl', null));
    }

    public function test_clearing_the_cache_renews_the_settings_and_keeps_what_people_are_in_the_middle_of(): void
    {
        $features = app(FeatureManager::class);
        Setting::put('app.name', 'Nome antigo');
        $this->assertSame('Nome antigo', Setting::get('app.name'));
        $this->assertTrue($features->enabledForAccount('contacts', null));
        DB::table('settings')->where('key', 'app.name')->update(['value' => 'Nome novo']);
        Feature::where('key', 'contacts')->toBase()->update(['default_enabled' => false]);
        // Código de entrada do app do celular, prévia do envio em massa e pausa do provedor de SMS.
        foreach ($keep = ['app-2fa:pedido', 'bulk-send:previa', 'sms.pause.smsmais'] as $key) {
            Cache::put($key, 'em uso', 600);
        }

        $this->post(route('superadmin.system.action', 'clear-cache'))->assertSessionHas('success', 'Limpar cache: concluído.');
        $this->assertSame('Nome novo', Setting::get('app.name'));
        $this->assertFalse($features->enabledForAccount('contacts', null));
        foreach ($keep as $key) {
            $this->assertSame('em uso', Cache::get($key), $key);
        }
    }
}
