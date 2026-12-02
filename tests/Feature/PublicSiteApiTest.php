<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * API pública que o site e a central de ajuda (fora deste app) consomem: os dados das páginas e o contrato OpenAPI,
 * abertos; o Fale conosco e a medição, só com a chave do site (X-Site-Key), com o IP e o navegador de quem está no site
 * repassados.
 */
class PublicSiteApiTest extends TestCase
{
    protected const KEY = 'chave-de-teste-do-site-0123456789';

    protected const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        config(['site.key' => self::KEY, 'site.domain' => 'odsign.com.br', 'site.docs_domain' => 'docs.odsign.com.br']);
        $this->travelTo(Carbon::parse('2026-11-20 10:00', 'America/Sao_Paulo'));
    }

    /** @return array<string, string> */
    protected function site(array $extra = []): array
    {
        return ['X-Site-Key' => self::KEY, 'X-Visitor-Ip' => '203.0.113.7', 'X-Visitor-Agent' => self::BROWSER] + $extra;
    }

    public function test_site_data_brings_brand_plans_legal_api_and_chat_without_a_key(): void
    {
        $res = $this->getJson('/api/public/site')->assertOk()->assertHeader('Cache-Control', 'max-age=60, public');
        $res->assertJsonStructure([
            'brand' => ['name', 'logo_url', 'favicon_url'],
            'links' => ['app_url', 'verify_url', 'support_url', 'contact_url'],
            'legal' => ['company', 'cnpj', 'address', 'dpo_name', 'dpo_email', 'report', 'report_url'],
            'free_plan' => ['name', 'days'],
            'plans' => ['offers', 'max_savings', 'unlimited', 'comparison', 'included'],
            'webhook_events',
            'api' => ['version', 'base_url', 'app_url', 'sample_id', 'events', 'examples', 'response_refs'],
            'chat' => ['enabled'],
        ]);
        $this->assertFalse($res->json('chat.enabled'));
        $this->assertArrayNotHasKey('privacy_url', $res->json('legal'));
        $this->assertSame(array_keys($res->json('api.events')), array_keys($res->json('api.examples')));

        $this->get('/api/openapi.json')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertJsonPath('openapi', '3.1.0');
        $this->get('/api/openapi.yaml')->assertOk()->assertHeader('Content-Type', 'application/yaml; charset=UTF-8');
    }

    public function test_actions_need_the_site_key(): void
    {
        $this->postJson('/api/public/site/contact', [])->assertStatus(401);
        $this->postJson('/api/public/site/metrics', [], ['X-Site-Key' => 'errada'])->assertStatus(401);
        config(['site.key' => '']);
        $this->postJson('/api/public/site/contact', [], ['X-Site-Key' => ''])->assertStatus(503);
    }

    public function test_contact_reaches_the_superadmin_team_with_the_origin(): void
    {
        User::factory()->superadmin()->create(['email' => 'equipe@odsign.test']);
        $this->postJson('/api/public/site/contact', ['name' => 'Ana'], $this->site())
            ->assertStatus(422)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonValidationErrors(['email', 'subject', 'message']);

        $this->postJson('/api/public/site/contact', [
            'name' => 'Ana Lima', 'email' => 'ana@example.com', 'subject' => 'comercial', 'message' => 'Quero conhecer o plano Business.',
            'origin' => ['utm_source' => 'instagram', 'utm_medium' => 'bio'], 'host' => 'odsign.com.br',
        ], $this->site())->assertStatus(202)->assertJson(['ok' => true]);

        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('equipe@odsign.test') && $m->replyToEmail === 'ana@example.com');
    }

    public function test_the_site_chat_no_longer_exists(): void
    {
        $this->postJson('/api/public/site/chat/start', ['nome' => 'Ana Lima', 'mensagem' => 'Quanto custa?'], $this->site())->assertNotFound();
    }

    public function test_metrics_ignore_an_invalid_url_without_recording_a_visit(): void
    {
        $this->postJson('/api/public/site/metrics', ['kind' => 'view', 'url' => ['planos']], $this->site())->assertNoContent();

        $this->assertDatabaseCount('site_metrics', 0);
    }

    public function test_metrics_sum_views_and_clicks_from_the_forwarded_page(): void
    {
        $this->postJson('/api/public/site/metrics', ['kind' => 'view', 'url' => 'https://odsign.com.br/planos?utm_source=instagram', 'referer' => 'https://www.instagram.com/', 'agent' => self::BROWSER], $this->site())->assertNoContent();
        $this->postJson('/api/public/site/metrics', ['kind' => 'view', 'url' => 'https://odsign.com.br/planos', 'agent' => 'curl/8.0'], $this->site())->assertNoContent();
        $this->postJson('/api/public/site/metrics', ['kind' => 'click', 'url' => 'https://odsign.com.br/planos', 'button' => 'cadastro', 'agent' => self::BROWSER], $this->site())->assertNoContent();
        $this->postJson('/api/public/site/metrics', ['kind' => 'click', 'url' => 'https://outro.com/planos', 'button' => 'cadastro', 'agent' => self::BROWSER], $this->site())->assertNoContent();

        $this->assertSame(1, (int) DB::table('site_metrics')->where('kind', 'view')->sum('count'), 'o robô não conta');
        $this->assertSame('instagram', DB::table('site_metrics')->where('kind', 'entry')->value('source'));
        $this->assertSame(1, (int) DB::table('site_metrics')->where('kind', 'click')->where('label', 'cadastro')->sum('count'), 'só os domínios do site');
    }
}
