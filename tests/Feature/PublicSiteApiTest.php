<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * API pública que o site e a central de ajuda (fora deste app) consomem: os dados das páginas e o contrato OpenAPI,
 * abertos; o Fale conosco e a medição, só com a chave do site (X-Site-Key), com o IP e o navegador de quem está no site
 * repassados.
 */
class PublicSiteApiTest extends TestCase
{
    use TestPlans;

    protected const KEY = 'chave-de-teste-do-site-0123456789';

    protected const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        config(['site.key' => self::KEY, 'site.domain' => 'odsign.com.br', 'site.docs_domain' => 'ajuda.odsign.com.br']);
        $this->travelTo(Carbon::parse('2026-11-20 10:00', 'America/Sao_Paulo'));
    }

    /** @return array<string, string> */
    protected function site(array $extra = []): array
    {
        return ['X-Site-Key' => self::KEY, 'X-Visitor-Ip' => '203.0.113.7', 'X-Visitor-Agent' => self::BROWSER] + $extra;
    }

    public function test_site_data_brings_brand_plans_legal_and_api_without_a_key(): void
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
        ]);
        $this->assertArrayNotHasKey('privacy_url', $res->json('legal'));
        $this->assertSame(array_keys($res->json('api.events')), array_keys($res->json('api.examples')));

        $this->get('/api/openapi.json')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertJsonPath('openapi', '3.1.0');
        $this->get('/api/openapi.yaml')->assertOk()->assertHeader('Content-Type', 'application/yaml; charset=UTF-8');
    }

    /**
     * O que o site lê, campo a campo (ele fica fora deste repositório). Tirar, renomear ou mudar o tipo de um destes quebra as páginas
     * dele: mude o site antes. Campo novo entra sem mexer aqui. "?" = pode vir nulo; "*" = cada item.
     */
    protected const FORMAT = [
        'brand' => ['name' => 'string', 'logo_url?' => 'string', 'favicon_url?' => 'string'],
        'links' => ['app_url' => 'string', 'verify_url' => 'string', 'support_url?' => 'string', 'contact_url?' => 'string'],
        'legal' => ['company?' => 'string', 'cnpj?' => 'string', 'address?' => 'string', 'dpo_name?' => 'string', 'dpo_email?' => 'string', 'report?' => 'string', 'report_url?' => 'string'],
        'free_plan' => ['name' => 'string', 'days' => 'integer'],
        'plans' => [
            'offers' => ['*' => [
                'key' => 'string', 'name' => 'string', 'description?' => 'string', 'badge?' => 'string', 'benefits' => ['*' => 'string'], 'cta' => 'string',
                'free' => 'boolean', 'free_days?' => 'integer', 'purchasable' => 'boolean', 'trial_days' => 'integer', 'previous?' => 'string', 'extras' => ['*' => 'string'],
                'monthly?' => ['plan_id' => 'integer', 'price' => 'number', 'list_price' => 'number', 'discount_pct' => 'integer', 'trial_days' => 'integer', 'cta' => 'string', 'url' => 'string'],
                'yearly?' => ['plan_id' => 'integer', 'price' => 'number', 'list_price' => 'number', 'discount_pct' => 'integer', 'per_month' => 'number', 'trial_days' => 'integer',
                    'savings_pct?' => 'integer', 'savings_value?' => 'number', 'months_free?' => 'integer', 'cta' => 'string', 'url' => 'string'],
                'limits' => ['users?' => 'integer', 'envelopes?' => 'integer', 'whatsapp?' => 'integer', 'sms?' => 'integer'],
                'highlights' => ['*' => 'string'],
                'quotas' => ['*' => ['key' => 'string', 'value?' => 'string', 'text' => 'string', 'unlimited' => 'boolean']],
                'features' => ['*' => 'boolean'],
            ]],
            'max_savings?' => 'integer',
            'unlimited' => ['envelopes' => 'boolean', 'users' => 'boolean', 'whatsapp' => 'boolean', 'sms' => 'boolean'],
            'comparison' => ['*' => ['*' => ['label' => 'string', 'help?' => 'string', 'values' => ['*' => 'string|boolean']]]],
            'included' => [
                'highlights' => ['*' => ['key?' => 'string', 'label' => 'string', 'help?' => 'string', 'icon?' => 'string']],
                'groups' => ['*' => ['*' => ['key?' => 'string', 'label' => 'string', 'help?' => 'string', 'icon?' => 'string']]],
            ],
        ],
        'free_links?' => ['limit' => 'integer'],
        'webhook_events' => ['*' => 'string'],
        'api' => ['version' => 'string', 'base_url' => 'string', 'app_url' => 'string', 'sample_id' => 'string', 'events' => ['*' => 'string'], 'examples' => ['*' => 'array'], 'response_refs' => ['*' => 'string']],
    ];

    public function test_the_format_the_site_reads_does_not_change(): void
    {
        $plans = $this->testPlans();
        $plans['Team']->update(['discount_pct' => 16, 'trial_days' => 7, 'benefits' => ['Suporte por e-mail']]);
        $plans['Corporate Anual']->update(['monthly_plan_id' => null, 'name' => 'Sob medida Anual']); // uma oferta só anual
        $this->assertFormat(self::FORMAT, $this->getJson('/api/public/site')->assertOk()->json());
    }

    /** @param  array<string, mixed>  $format */
    protected function assertFormat(array $format, mixed $value, string $path = ''): void
    {
        $this->assertIsArray($value, "{$path}: o site espera uma lista ou um grupo de campos");
        foreach ($format as $key => $type) {
            $name = rtrim($key, '?');
            $key === '*' ?: $this->assertArrayHasKey($name, $value, "{$path}.{$name}: o site lê este campo");
            foreach ($key === '*' ? $value : [$name => $value[$name]] as $at => $item) {
                if ($item === null && $name !== $key) {
                    continue;
                }
                is_array($type)
                    ? $this->assertFormat($type, $item, "{$path}.{$at}")
                    : $this->assertContains(is_int($item) && $type === 'number' ? 'number' : str_replace('double', 'number', gettype($item)), explode('|', $type), "{$path}.{$at}: o tipo mudou");
            }
        }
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
