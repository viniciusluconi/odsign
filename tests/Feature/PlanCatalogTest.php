<?php

namespace Tests\Feature;

use App\Models\FeatureOverride;
use App\Models\Plan;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlanCatalogTest extends TestCase
{
    public function test_launch_catalog_has_unlimited_storage_and_plan_features(): void
    {
        $this->assertFalse(Schema::hasColumn('plans', 'max_storage_mb'));
        $names = array_column(PlanCatalogSeeder::catalog(), 'name');
        $this->assertSame(['Rubrica', 'Firma', 'Firma Anual', 'Selo', 'Selo Anual', 'Chancela', 'Chancela Anual'], $names);
        $this->assertSame(7, Plan::whereIn('name', $names)->where('active', true)->count());

        $firma = Plan::where('name', 'Firma')->first();
        $this->assertSame(['29.90', 'monthly', 3, 40, 20], [$firma->price, $firma->cycle, $firma->max_users, $firma->max_envelopes_month, $firma->max_whatsapp_month]);
        $this->assertSame('299.00', Plan::where('name', 'Firma Anual')->value('price'));
        $this->assertNull(Plan::where('name', 'Chancela')->value('max_envelopes_month'));
        $this->assertFalse((bool) FeatureOverride::where(['scope' => 'plan', 'scope_id' => $firma->id, 'feature_key' => 'webhooks'])->value('enabled'));
        $this->assertSame(0, FeatureOverride::where(['scope' => 'plan', 'scope_id' => Plan::where('name', 'Selo')->value('id')])->count());
    }

    public function test_apply_renames_legacy_plans_and_never_touches_interno(): void
    {
        Plan::query()->forceDelete();
        $legacy = Plan::create(['name' => 'Essencial', 'price' => 39.90, 'cycle' => 'monthly', 'max_users' => 2, 'active' => true]);
        $interno = Plan::create(['name' => 'Interno', 'price' => 0, 'cycle' => 'monthly', 'active' => false]);
        FeatureOverride::create(['feature_key' => 'webhooks', 'scope' => 'plan', 'scope_id' => $interno->id, 'enabled' => true]);
        $before = $interno->fresh()->toArray();

        (new PlanCatalogSeeder)->apply();
        (new PlanCatalogSeeder)->apply(); // idempotente

        $this->assertSame('Firma', $legacy->fresh()->name);
        $this->assertSame(7, Plan::where('name', '!=', 'Interno')->count());
        $this->assertSame($before, $interno->fresh()->toArray());
        $this->assertSame(1, FeatureOverride::where(['scope' => 'plan', 'scope_id' => $interno->id])->count());
    }
}
