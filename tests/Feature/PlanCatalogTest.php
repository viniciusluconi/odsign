<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Services\Billing\PlanCatalog;
use App\Services\FeatureManager;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Catálogo à venda (PlanCatalogSeeder) e o alinhamento das instalações novas: a migration de lançamento semeia
 * Rubrica, Firma, Selo e Chancela, a de 18/11/2026 leva ao catálogo Starter, Team, Business e Corporate e a de 23/11/2026
 * ao atual, com o Enterprise. Um db:seed nunca cria planos antigos.
 */
class PlanCatalogTest extends TestCase
{
    protected const CATALOG_MIGRATION = 'migrations/2026_11_23_120000_expand_plan_catalog.php';

    public function test_fresh_install_has_the_current_catalog_with_unlimited_storage_users_and_whatsapp(): void
    {
        $this->assertFalse(Schema::hasColumn('plans', 'max_storage_mb'));
        $names = array_column(PlanCatalogSeeder::catalog(), 'name');
        $this->assertSame(['Starter', 'Team', 'Business', 'Corporate', 'Enterprise'], $names);
        $this->assertSame($names, Plan::whereIn('name', $names)->where('active', true)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(0, Plan::whereIn('name', ['Rubrica', 'Firma', 'Selo', 'Chancela'])->count());
        $this->assertSame(0, Plan::where('cycle', 'yearly')->count(), 'os anuais de lançamento saíram de venda');

        // Mais envelopes a cada degrau, com o preço por envelope caindo (R$ 0,58, 0,46, 0,37 e 0,35).
        $plans = Plan::whereIn('name', $names)->orderBy('sort_order')->get()->keyBy('name');
        $this->assertSame([10, 50, 150, 400, 1000], $plans->pluck('max_envelopes_month')->values()->all());
        $this->assertSame([0.0, 29.0, 69.0, 149.0, 349.0], $plans->map(fn (Plan $p) => $p->effectivePrice())->values()->all());
        $this->assertSame([null], $plans->pluck('max_users')->unique()->values()->all());
        // O gratuito só envia por e-mail (30/11/2026): WhatsApp 0 nele e ilimitado nos pagos.
        $this->assertSame([0, null, null, null, null], $plans->pluck('max_whatsapp_month')->values()->all());
        $this->assertSame([0], $plans->pluck('max_sms_month')->unique()->values()->all());

        $team = $plans['Team'];
        $this->assertSame(['34.52', 16, 'monthly', null, 50, null, 0], [$team->price, $team->discount_pct, $team->cycle, $team->max_users, $team->max_envelopes_month, $team->max_whatsapp_month, $team->max_sms_month]);
        $this->assertSame(['Suporte com Agente IA'], $team->benefits);
        $this->assertSame('Recomendado', $plans['Business']->badge);
        $this->assertSame(['415.48', 16, 0, 'Contratar', true], [$plans['Enterprise']->price, $plans['Enterprise']->discount_pct, $plans['Enterprise']->trial_days, $plans['Enterprise']->cta_label, $plans['Enterprise']->selfServiceAvailable()]);
        $this->assertSame(365, $plans['Starter']->freeDays());

        // Lembretes, Word → PDF, pastas e documentos pedidos em todos; o resto sobe um degrau de cada vez.
        $fm = app(FeatureManager::class);
        $on = fn (string $key) => $plans->map(fn (Plan $p) => (bool) ($fm->forPlan($p->id)[$key] ?? false))->values()->all();
        foreach (['reminders', 'docx_conversion', 'folders', 'signer_attachments'] as $key) {
            $this->assertSame([true, true, true, true, true], $on($key), $key);
        }
        foreach (['templates', 'access_code', 'auth_document', 'auth_selfie'] as $key) {
            $this->assertSame([false, true, true, true, true], $on($key), $key);
        }
        foreach (['bulk_send', 'reports', 'bulk_actions'] as $key) {
            $this->assertSame([false, false, true, true, true], $on($key), $key);
        }
        $this->assertSame([false, false, false, true, true], $on('webhooks'));
        $this->assertSame(0, FeatureOverride::where('scope', 'plan')->whereIn('scope_id', [$plans['Corporate']->id, $plans['Enterprise']->id])->count());

        // db:seed numa instalação já alinhada (como a produção) não cria nem muda nada.
        $before = Plan::withTrashed()->orderBy('id')->get()->toArray();
        $this->seed(PlanCatalogSeeder::class);
        $this->assertSame($before, Plan::withTrashed()->orderBy('id')->get()->toArray());
    }

    public function test_catalog_cards_show_each_step_and_what_every_plan_includes(): void
    {
        $catalog = app(PlanCatalog::class)->toArray();
        $offers = collect($catalog['offers'])->keyBy('name');

        $this->assertSame(['Starter', 'Team', 'Business', 'Corporate', 'Enterprise'], $offers->keys()->all());
        $this->assertSame([[], ['Modelos reutilizáveis', 'Código de acesso para o signatário', 'Documento pessoal pela câmera', 'Selfie com documento'], ['Relatórios', 'Ações em lote', 'Envio em massa por planilha'], ['Webhooks de saída'], []],
            $offers->pluck('extras')->values()->all());
        $this->assertSame(['Corporate', ['Volume sob medida acima de 1.000 envelopes'], 349.0, true], [$offers['Enterprise']['previous'], $offers['Enterprise']['benefits'], $offers['Enterprise']['monthly']['price'], $offers['Enterprise']['purchasable']]);
        $this->assertSame(365, $offers['Starter']['free_days']);

        $this->assertSame(['10', '50', '150', '400', '1.000'], $catalog['comparison']['Uso'][0]['values']);
        // O gratuito sem WhatsApp (30/11/2026): sai o destaque "WhatsApp ilimitado" e entra a linha do comparativo.
        $this->assertSame(['users' => true, 'whatsapp' => false], array_intersect_key($catalog['unlimited'], ['users' => 1, 'whatsapp' => 1]));
        $whatsapp = collect($catalog['comparison']['Uso'])->firstWhere('limit', 'whatsapp');
        $this->assertSame([false, 'Ilimitado', 'Ilimitado', 'Ilimitado', 'Ilimitado'], $whatsapp['values']);
        $included = collect($catalog['included']['groups'])->flatten(1)->pluck('label')->all();
        foreach (['Lembretes automáticos e validade', 'Conversão de Word (DOCX) em PDF', 'Pastas', 'Documentos pedidos a quem assina'] as $label) {
            $this->assertContains($label, $included);
        }
        $this->assertNotContains('Modelos reutilizáveis', $included);
        $this->assertNotContains('Documento pessoal pela câmera', $included);
        $this->assertNotContains('Selfie com documento', $included);
    }

    public function test_seeder_renames_legacy_plans_never_changes_values_and_never_touches_interno(): void
    {
        Plan::query()->withTrashed()->forceDelete();
        $legacy = Plan::create(['name' => 'Firma', 'price' => 39.90, 'cycle' => 'monthly', 'max_users' => 2, 'active' => true]);
        $older = Plan::create(['name' => 'Essencial', 'price' => 19.90, 'cycle' => 'monthly', 'active' => true]);
        $interno = Plan::create(['name' => 'Interno', 'price' => 0, 'cycle' => 'monthly', 'active' => false]);
        FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'plan', 'scope_id' => $interno->id, 'enabled' => true]);
        $before = $interno->fresh()->toArray();

        (new PlanCatalogSeeder)->run();
        (new PlanCatalogSeeder)->run(); // idempotente

        $this->assertSame(['Team', '39.90'], [$legacy->fresh()->name, $legacy->fresh()->price], 'renomeia e mantém o preço ajustado');
        $this->assertSame('Essencial', $older->fresh()->name, 'o nome atual já existe: o antigo fica como está');
        $this->assertSame(['Business', 'Corporate', 'Enterprise', 'Essencial', 'Interno', 'Starter', 'Team'], Plan::orderBy('name')->pluck('name')->all());
        $this->assertSame([1000, ['Volume sob medida acima de 1.000 envelopes']], [Plan::where('name', 'Enterprise')->value('max_envelopes_month'), Plan::where('name', 'Enterprise')->first()->benefits]);
        $this->assertSame($before, $interno->fresh()->toArray());
        $this->assertSame(1, FeatureOverride::where(['scope' => 'plan', 'scope_id' => $interno->id])->count());
    }

    public function test_alignment_migration_skips_installs_whose_catalog_was_already_changed(): void
    {
        Plan::query()->withTrashed()->forceDelete();
        $starter = Plan::create(['name' => 'Starter', 'price' => 0, 'cycle' => 'monthly', 'active' => true, 'max_envelopes_month' => 7]);
        $rubrica = Plan::create(['name' => 'Rubrica', 'price' => 0, 'cycle' => 'monthly', 'active' => true]);

        (require database_path('migrations/2026_11_18_110000_align_plan_catalog.php'))->up();

        $this->assertSame('Rubrica', $rubrica->fresh()->name);
        $this->assertSame(7, $starter->fresh()->max_envelopes_month);
    }

    public function test_catalog_migration_moves_the_18_11_catalog_keeping_ids_accounts_and_interno(): void
    {
        $old = $this->catalogOf1811();
        $interno = Plan::create(['name' => 'Interno', 'price' => 0, 'cycle' => 'monthly', 'active' => false]);
        FeatureOverride::create(['feature_key' => 'reminders', 'scope' => 'plan', 'scope_id' => $interno->id, 'enabled' => false]);
        $internoBefore = $interno->fresh()->toArray();
        $account = Account::factory()->create(['plan_id' => $old['Business']->id]);

        (require database_path(self::CATALOG_MIGRATION))->up();
        (require database_path(self::CATALOG_MIGRATION))->up(); // o Enterprise já existe: nada muda

        $this->assertSame(['Starter', 'Team', 'Business', 'Corporate', 'Enterprise'], Plan::where('active', true)->orderBy('sort_order')->pluck('name')->all());
        foreach (['Starter' => 10, 'Team' => 50, 'Business' => 150, 'Corporate' => 400] as $name => $envelopes) {
            $this->assertSame([$name, $envelopes], [$old[$name]->fresh()->name, $old[$name]->fresh()->max_envelopes_month], 'mesmo id, mais envelopes');
        }
        $this->assertSame(['34.52', '82.14', '177.38'], [$old['Team']->fresh()->price, $old['Business']->fresh()->price, $old['Corporate']->fresh()->price], 'os preços não mudam');
        $this->assertSame('Para experimentar o ODSign antes de contratar.', $old['Starter']->fresh()->description);
        $this->assertSame(1, Plan::where('name', 'Enterprise')->count());
        $this->assertSame(349.0, Plan::where('name', 'Enterprise')->first()->effectivePrice());
        $this->assertSame($old['Business']->id, $account->fresh()->plan_id);
        $this->assertSame(['bulk_send', 'reports', 'bulk_actions', 'webhooks'], FeatureOverride::where(['scope' => 'plan', 'scope_id' => $old['Team']->id])->orderBy('id')->pluck('feature_key')->all());
        $this->assertSame(['webhooks'], FeatureOverride::where(['scope' => 'plan', 'scope_id' => $old['Business']->id])->pluck('feature_key')->all());
        $this->assertSame($internoBefore, $interno->fresh()->toArray());
        $this->assertSame(['reminders'], FeatureOverride::where(['scope' => 'plan', 'scope_id' => $interno->id])->pluck('feature_key')->all());
    }

    public function test_catalog_migration_skips_installs_whose_catalog_was_changed_after_18_11(): void
    {
        $changes = [
            'limite' => fn (array $p) => $p['Team']->update(['max_envelopes_month' => 45]),
            'preço' => fn (array $p) => $p['Corporate']->update(['price' => 189.90]),
            'texto' => fn (array $p) => $p['Business']->update(['description' => 'Para equipes.']),
            'recurso' => fn (array $p) => FeatureOverride::where(['scope' => 'plan', 'scope_id' => $p['Business']->id, 'feature_key' => 'templates'])->delete(),
            'plano repetido' => fn (array $p) => Plan::create(['name' => 'Team', 'price' => 10, 'cycle' => 'monthly', 'active' => true]),
            'Enterprise já criado' => fn (array $p) => Plan::create(['name' => 'Enterprise', 'price' => 499, 'cycle' => 'monthly', 'active' => false]),
        ];
        foreach ($changes as $label => $change) {
            $plans = $this->catalogOf1811();
            $change($plans);
            $before = [Plan::withTrashed()->orderBy('id')->get()->toArray(), FeatureOverride::orderBy('id')->get()->toArray()];

            (require database_path(self::CATALOG_MIGRATION))->up();

            $this->assertSame($before, [Plan::withTrashed()->orderBy('id')->get()->toArray(), FeatureOverride::orderBy('id')->get()->toArray()], $label);
        }
    }

    /**
     * O catálogo como a migration de 18/11/2026 deixou (e a produção tinha em 23/11/2026), no lugar dos planos atuais.
     *
     * @return array<string, Plan>
     */
    protected function catalogOf1811(): array
    {
        FeatureOverride::where('scope', 'plan')->delete();
        Plan::query()->withTrashed()->forceDelete();
        $tiers = [
            'Starter' => [0, 0, 30, 5, 0, null, null, null, null, ['bulk_actions', 'access_code', 'docx_conversion', 'reminders', 'templates', 'folders', 'reports', 'webhooks']],
            'Team' => [34.52, 16, 0, 40, 30, 'Para autônomos, profissionais liberais e MEI.', null, ['Suporte com Agente IA'], 'Contratar', ['bulk_actions', 'access_code', 'docx_conversion', 'reminders', 'templates', 'folders', 'reports', 'webhooks']],
            'Business' => [82.14, 16, 0, 140, 40, 'Para escritórios e pequenas empresas com equipe.', 'Recomendado', null, 'Contratar', ['access_code', 'reminders', 'templates', 'webhooks']],
            'Corporate' => [177.38, 16, 0, 300, 50, 'Para empresas com alto volume de documentos.', null, null, 'Contratar', []],
        ];
        $plans = [];
        foreach ($tiers as $name => [$price, $discount, $days, $envelopes, $order, $description, $badge, $benefits, $cta, $off]) {
            $plans[$name] = Plan::create([
                'name' => $name, 'price' => $price, 'discount_pct' => $discount, 'trial_days' => $days, 'cycle' => 'monthly',
                'max_users' => null, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => null, 'max_sms_month' => 0,
                'active' => true, 'is_public' => true, 'purchasable' => true, 'sort_order' => $order, 'badge' => $badge,
                'description' => $description, 'benefits' => $benefits, 'cta_label' => $cta,
            ]);
            foreach ($off as $key) {
                FeatureOverride::create(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $plans[$name]->id, 'enabled' => false]);
            }
        }

        return $plans;
    }
}
