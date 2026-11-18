<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\Site\PlanCatalog;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Apresentação dos planos (site e Plano e cobrança): os cartões e o comparativo mostram só o que muda de um plano para
 * outro; o que vale em todos (funcionalidades de base e limites ilimitados em todos) fica em "Incluído em todos os planos".
 */
class PlanPresentationTest extends TestCase
{
    use TestPlans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPlans();
    }

    protected string $site = 'http://odsign.com.br';

    public function test_base_features_never_differ_between_plans_and_go_to_included(): void
    {
        $firma = Plan::where('name', 'Team')->first();
        // Ajuste de plano gravado numa funcionalidade de base é ignorado: vale o padrão global (e os ajustes de conta e usuário).
        FeatureOverride::create(['feature_key' => 'contacts', 'scope' => 'plan', 'scope_id' => $firma->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $user = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $firma->id])->id]);
        $this->assertTrue(app(FeatureManager::class)->forPlan($firma->id)['contacts']);
        $this->assertTrue(feature('contacts', $user));
        $this->assertTrue(app(FeatureManager::class)->enabledForAccount('contacts', $user->account));
        FeatureOverride::create(['feature_key' => 'contacts', 'scope' => 'account', 'scope_id' => $user->account_id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->assertFalse(feature('contacts', $user->fresh()), 'caso especial da conta continua valendo');

        $catalog = app(PlanCatalog::class);
        $offers = collect($catalog->offers())->keyBy('name');
        $this->assertSame([], $offers['Starter']['extras'], 'o primeiro plano não repete o que vale em todos');
        $this->assertSame(['Relatórios', 'Código de acesso para o signatário', 'Conversão de Word (DOCX) em PDF'], $offers['Team']['extras']);
        $extras = $offers->flatMap(fn ($o) => $o['extras'])->all();
        foreach (['Contatos', 'Enviar envelopes', 'Envio de documentos para assinatura', 'Documento pessoal pela câmera', 'Selfie com documento', 'Entrar com o Google', 'Entrar com código por SMS', 'Modelos reutilizáveis'] as $label) {
            $this->assertNotContains($label, $extras, $label);
        }

        $items = collect($catalog->included($catalog->offers())['groups'])->flatten(1)->pluck('label');
        $this->assertContains('Contatos', $items);
        $this->assertContains('Documento pessoal pela câmera', $items);
        $this->assertContains('Selfie com documento', $items);
        $this->assertContains('Modelos reutilizáveis', $items, 'funcionalidade ligada em todos os planos sai do comparativo e entra aqui');
        $this->assertNotContains('Relatórios', $items);
        $this->assertNotContains('Entrar com o Google', $items);

        // Comparativo: só o que muda de um plano para outro.
        $rows = collect($catalog->comparison($catalog->offers()))->flatten(1)->pluck('label');
        $this->assertContains('Relatórios', $rows);
        $this->assertNotContains('Modelos reutilizáveis', $rows);
        $this->assertNotContains('Contatos', $rows);
        $this->assertNotContains('Assinatura manuscrita desenhada na tela', $rows);

        // Plano e cobrança recebe o mesmo catálogo.
        $this->getJson('/api/public/plans')->assertOk()
            ->assertJsonPath('included.highlights.0.label', 'Armazenamento ilimitado')
            ->assertJsonPath('offers.0.extras', []);
    }

    public function test_unlimited_users_and_whatsapp_are_highlighted_on_every_plan(): void
    {
        // Como na produção (14/11/2026): usuários e WhatsApp ilimitados em todos os planos, sem SMS.
        Plan::where('is_public', true)->update(['max_users' => null, 'max_whatsapp_month' => null, 'max_sms_month' => 0]);
        $catalog = app(PlanCatalog::class);
        $offers = $catalog->offers();

        $this->assertSame(['envelopes' => false, 'users' => true, 'whatsapp' => true, 'sms' => false], $catalog->unlimited($offers));
        $this->assertSame('Usuários e WhatsApp ilimitados', PlanCatalog::unlimitedPhrase($catalog->unlimited($offers)));
        $this->assertSame(['Usuários ilimitados', 'WhatsApp ilimitado', 'Armazenamento ilimitado'], array_column($catalog->included($offers)['highlights'], 'label'));
        // Cada cartão: o número de envelopes e a caixa de destaque com usuários e WhatsApp.
        $firma = collect($offers)->firstWhere('name', 'Team');
        $this->assertSame([['envelopes', '40', false], ['users', null, true], ['whatsapp', null, true]], array_map(fn ($q) => [$q['key'], $q['value'], $q['unlimited']], $firma['quotas']));

        // Comparativo: SMS (em nenhum plano) some; usuários e WhatsApp ficam, ilimitados.
        $usage = collect($catalog->comparison($offers)['Uso'])->keyBy('label');
        $this->assertFalse($usage->has('SMS por mês'));
        $this->assertSame(['Ilimitado'], array_values(array_unique($usage['Usuários']['values'])));

        $html = $this->get("{$this->site}/planos")->assertOk()->getContent();
        $this->assertStringContainsString('Usuários e WhatsApp ilimitados em todos os planos', $html);
        $this->assertStringContainsString('id="incluido"', $html);
        $this->assertStringContainsString('Pago por usuário ou por mensagem de WhatsApp?', $html);
        $this->assertSame(4, substr_count($html, 'class="s-unlimited'), 'a caixa de ilimitados em todos os cartões');
        $this->assertStringContainsString('Tudo o que vem em todos os planos', $html);
        $this->assertStringContainsString('Usuários e WhatsApp ilimitados em todos os planos: escolha o seu', $this->get("{$this->site}/")->getContent());

        // Um plano com limite de usuários: o destaque fica só com o WhatsApp, e a pergunta sai.
        Plan::where('name', 'Team')->update(['max_users' => 3]);
        $html = $this->get("{$this->site}/planos")->getContent();
        $this->assertStringNotContainsString('Usuários e WhatsApp ilimitados', $html);
        $this->assertStringContainsString('WhatsApp ilimitado em todos os planos', $html);
        $this->assertStringNotContainsString('Pago por usuário ou por mensagem de WhatsApp?', $html);
    }

    public function test_superadmin_cannot_switch_base_features_per_plan(): void
    {
        $firma = Plan::where('name', 'Team')->first();
        FeatureOverride::create(['feature_key' => 'auth_selfie', 'scope' => 'plan', 'scope_id' => $firma->id, 'enabled' => false]);
        $this->actingAs(User::factory()->superadmin()->create());

        $this->get(route('superadmin.plans.index'))->assertInertia(fn (Assert $p) => $p
            ->where('features', fn ($features) => collect($features)->firstWhere('key', 'contacts')['base'] === true && collect($features)->firstWhere('key', 'reports')['base'] === false)
            ->where('plans', fn ($plans) => ! array_key_exists('auth_selfie', (array) collect($plans)->firstWhere('id', $firma->id)['features'])));

        $this->put(route('superadmin.plans.update', $firma), ['name' => 'Team', 'price' => 29.90, 'cycle' => 'monthly', 'active' => true, 'features' => ['contacts' => false, 'reports' => false]])->assertSessionHasNoErrors();
        $saved = FeatureOverride::where(['scope' => 'plan', 'scope_id' => $firma->id])->pluck('enabled', 'feature_key')->all();
        $this->assertArrayNotHasKey('contacts', $saved);
        $this->assertArrayNotHasKey('auth_selfie', $saved, 'ajuste antigo numa funcionalidade de base é apagado');
        $this->assertFalse((bool) $saved['reports']);
    }
}
