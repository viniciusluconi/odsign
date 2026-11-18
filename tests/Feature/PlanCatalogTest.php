<?php

namespace Tests\Feature;

use App\Models\FeatureOverride;
use App\Models\Plan;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Catálogo à venda (PlanCatalogSeeder) e o alinhamento das instalações novas: a migration de lançamento semeia
 * Rubrica, Firma, Selo e Chancela, e a de 18/11/2026 leva ao catálogo atual. Um db:seed nunca cria planos antigos.
 */
class PlanCatalogTest extends TestCase
{
    public function test_fresh_install_has_the_current_catalog_with_unlimited_storage_users_and_whatsapp(): void
    {
        $this->assertFalse(Schema::hasColumn('plans', 'max_storage_mb'));
        $names = array_column(PlanCatalogSeeder::catalog(), 'name');
        $this->assertSame(['Starter', 'Team', 'Business', 'Corporate'], $names);
        $this->assertSame($names, Plan::whereIn('name', $names)->where('active', true)->orderBy('sort_order')->pluck('name')->all());
        $this->assertSame(0, Plan::whereIn('name', ['Rubrica', 'Firma', 'Selo', 'Chancela'])->count());
        $this->assertSame(0, Plan::where('cycle', 'yearly')->count(), 'os anuais de lançamento saíram de venda');

        $team = Plan::where('name', 'Team')->first();
        $this->assertSame(['34.52', 16, 'monthly', null, 40, null, 0], [$team->price, $team->discount_pct, $team->cycle, $team->max_users, $team->max_envelopes_month, $team->max_whatsapp_month, $team->max_sms_month]);
        $this->assertEqualsWithDelta(29.0, $team->effectivePrice(), 0.01);
        $this->assertSame(['Suporte com Agente IA'], $team->benefits);
        $this->assertSame('Recomendado', Plan::where('name', 'Business')->value('badge'));
        $this->assertSame(30, Plan::where('name', 'Starter')->first()->freeDays());
        $this->assertFalse((bool) FeatureOverride::where(['scope' => 'plan', 'scope_id' => $team->id, 'feature_key' => 'templates'])->value('enabled'));
        $this->assertSame(0, FeatureOverride::where(['scope' => 'plan', 'scope_id' => Plan::where('name', 'Corporate')->value('id')])->count());

        // db:seed numa instalação já alinhada (como a produção) não cria nem muda nada.
        $before = Plan::withTrashed()->orderBy('id')->get()->toArray();
        $this->seed(PlanCatalogSeeder::class);
        $this->assertSame($before, Plan::withTrashed()->orderBy('id')->get()->toArray());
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
        $this->assertSame(['Business', 'Corporate', 'Essencial', 'Interno', 'Starter', 'Team'], Plan::orderBy('name')->pluck('name')->all());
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
}
