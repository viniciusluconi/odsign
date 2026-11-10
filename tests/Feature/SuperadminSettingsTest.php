<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Host\HostAgent;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SuperadminSettingsTest extends TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/odsign-host-'.uniqid();
        $this->app->instance(HostAgent::class, new HostAgent($this->dir));
        $this->actingAs(User::factory()->superadmin()->create());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    protected function installAgent(): void
    {
        File::ensureDirectoryExists($this->dir);
        File::put($this->dir.'/agent-installed', now()->toIso8601String());
    }

    public function test_settings_pages_render_with_tabs_data(): void
    {
        $this->get(route('superadmin.settings.index'))->assertRedirect(route('superadmin.settings.general'));
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->component('Superadmin/Settings/General')->has('settings.app_name')->has('settings.logo_url'));
        $this->get(route('superadmin.settings.vps'))->assertInertia(fn ($p) => $p->component('Superadmin/Settings/Vps')->has('vps.hostname')->has('vps.dns')->where('agent.installed', false)->has('requests', 0));
    }

    public function test_hostname_request_is_validated_normalized_and_written_for_the_agent(): void
    {
        $this->installAgent();
        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => 'bad_name;rm -rf /'])->assertSessionHasErrors('hostname');
        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => '-x.com'])->assertSessionHasErrors('hostname');
        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => str_repeat('a', 64).'.com'])->assertSessionHasErrors('hostname');
        $this->assertSame([], glob($this->dir.'/requests/*.req') ?: []);

        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => ' App.OdSign.com.BR '])->assertSessionHas('success');
        $files = glob($this->dir.'/requests/*.req');
        $this->assertCount(1, $files);
        $this->assertSame("op=hostname\nvalue=app.odsign.com.br\n", file_get_contents($files[0]));

        // um pedido por vez
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['1.1.1.1']])->assertSessionHasErrors('servers');
        $this->getJson(route('superadmin.settings.vps.status'))->assertOk()->assertJsonPath('requests.0.status', 'pending')->assertJsonPath('requests.0.value', 'app.odsign.com.br');
        $this->assertDatabaseHas('activity_log', ['action' => 'host_hostname', 'description' => 'app.odsign.com.br']);
    }

    public function test_dns_request_validates_each_server(): void
    {
        $this->installAgent();
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['']])->assertSessionHasErrors('servers');
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['1.1.1.1', '999.1.1.1']])->assertSessionHasErrors('servers.1');
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['127.0.0.1']])->assertSessionHasErrors('servers.0');
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['1.1.1.1; reboot']])->assertSessionHasErrors('servers.0');
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['1.1.1.1', '1.0.0.1', '8.8.8.8', '8.8.4.4', '9.9.9.9']])->assertSessionHasErrors('servers');

        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['1.1.1.1', ' 2606:4700:4700::1111 ', '1.1.1.1', '']])->assertSessionHas('success');
        $this->assertSame("op=dns\nvalue=1.1.1.1 2606:4700:4700::1111\n", file_get_contents(glob($this->dir.'/requests/*.req')[0]));
    }

    public function test_agent_results_and_state_are_shown(): void
    {
        $this->installAgent();
        $this->post(route('superadmin.settings.vps.dns'), ['servers' => ['9.9.9.9']]);
        $id = basename(glob($this->dir.'/requests/*.req')[0], '.req');
        // simula o agente: move o pedido, grava status/log e o estado novo
        File::ensureDirectoryExists($this->dir.'/requests/done');
        File::move($this->dir."/requests/$id.req", $this->dir."/requests/done/$id.req");
        File::put($this->dir."/status/$id.status", "success\n");
        File::put($this->dir."/status/$id.log", "DNS agora: 9.9.9.9\n");
        File::put($this->dir.'/state', "hostname=srv\nfqdn=srv.exemplo.com\ndns=9.9.9.9\nupdated_at=agora\n");

        $this->assertSame(['9.9.9.9'], app(HostAgent::class)->state()['dns']);
        $this->get(route('superadmin.settings.vps'))->assertInertia(fn ($p) => $p->where('agent.installed', true)->where('requests.0.status', 'success')->where('requests.0.log', "DNS agora: 9.9.9.9\n"));
        // concluído: um novo pedido já pode ser feito
        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => 'srv2'])->assertSessionHas('success');
    }

    public function test_requires_system_module(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('superadmin.settings.vps'))->assertForbidden();
        $this->post(route('superadmin.settings.vps.hostname'), ['hostname' => 'x'])->assertForbidden();
    }
}
