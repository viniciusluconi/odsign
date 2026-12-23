<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use App\Services\Docs\OpenApiSpec;
use App\Services\Support\SupportAtende;
use App\Support\MobileApp;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Atendimento e central de ajuda desligados (22/12/2026): o chat não carrega, as ferramentas do assistente não respondem e
 * nenhum link leva a uma página que saiu do ar. A ajuda é o Fale conosco do site.
 */
class HelpCenterOffTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['site.domain' => 'odsign.com.br', 'site.docs_domain' => 'ajuda.odsign.com.br']);
        Integration::updateOrCreate(['type' => SupportAtende::TYPE], ['active' => true, 'credentials' => ['token_hash' => hash('sha256', 'chave'), 'url' => 'https://atende.exemplo.test', 'inbox_uuid' => '11111111-1111-1111-1111-111111111111', 'widget_secret' => 's']]);
    }

    public function test_switching_off_removes_the_chat_and_the_tools(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('help.url', 'https://ajuda.odsign.com.br')->where('help.contact', null)->where('help.chat.baseURL', 'https://atende.exemplo.test'));
        $this->withToken('chave')->getJson('/api/atende/ferramentas')->assertOk();

        $this->artisan('support:atende --off')->assertSuccessful();

        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('help.chat', null));
        $this->withToken('chave')->getJson('/api/atende/ferramentas')->assertNotFound();
        $this->withToken('chave')->postJson('/api/atende/ferramentas/minha_conta')->assertNotFound();
    }

    public function test_without_the_help_center_nothing_points_to_it(): void
    {
        $this->artisan('support:atende --off')->assertSuccessful();
        config(['site.docs_domain' => '']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('home'))->assertInertia(fn (AssertableInertia $p) => $p->where('help', ['url' => null, 'contact' => 'https://odsign.com.br/contato', 'chat' => null]));
        // Nos apps publicados, "Central de ajuda" abre o endereço que o servidor manda.
        $this->assertSame('https://odsign.com.br/contato', MobileApp::links()['help']);

        foreach ([route('home'), route('settings.api'), '/.well-known/oauth-authorization-server', '/api/openapi.json', '/api/public/site'] as $url) {
            $this->assertStringNotContainsString('ajuda.odsign.com.br', $this->get($url)->assertOk()->getContent(), $url);
        }
        $this->assertStringNotContainsString('ajuda.odsign.com.br', OpenApiSpec::repositoryYaml());
    }

    public function test_the_help_center_starts_off(): void
    {
        $env = $_ENV['DOCS_DOMAIN'] ?? null;
        unset($_ENV['DOCS_DOMAIN'], $_SERVER['DOCS_DOMAIN']);
        putenv('DOCS_DOMAIN');
        try {
            $this->assertSame('', (require base_path('config/site.php'))['docs_domain']);
        } finally {
            if ($env !== null) {
                $_ENV['DOCS_DOMAIN'] = $_SERVER['DOCS_DOMAIN'] = $env;
            }
        }
    }
}
