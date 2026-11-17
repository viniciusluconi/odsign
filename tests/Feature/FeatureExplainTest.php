<?php

namespace Tests\Feature;

use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\FeatureManager;
use Tests\TestCase;

class FeatureExplainTest extends TestCase
{
    public function test_explain_follows_the_same_order_as_enabled(): void
    {
        $user = User::factory()->create();
        $plan = Plan::factory()->create();
        $user->account->update(['plan_id' => $plan->id]);
        $fm = app(FeatureManager::class);
        $why = fn (string $key, $subject = null) => $fm->explain($key, $subject ?? $user->fresh());

        $this->assertSame(['enabled' => true, 'level' => 'global', 'base' => false], $why('templates'));

        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'plan', 'scope_id' => $plan->id, 'enabled' => false]);
        $fm->flush();
        $this->assertSame(['enabled' => false, 'level' => 'plan', 'base' => false], $why('templates'));
        $this->assertFalse(feature('templates', $user->fresh()));
        // Envio em massa depende de modelos: desligado pelo outro.
        $this->assertSame(['enabled' => false, 'level' => 'requires', 'base' => false, 'requires' => 'templates'], $why('bulk_send'));

        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'account', 'scope_id' => $user->account_id, 'enabled' => true]);
        $fm->flush();
        $this->assertSame('account', $why('templates')['level']);
        $this->assertSame('account', $why('templates', $user->account)['level']);

        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'user', 'scope_id' => $user->id, 'enabled' => false]);
        $fm->flush();
        $this->assertSame(['enabled' => false, 'level' => 'user', 'base' => false], $why('templates'));
        // Sem a pessoa, a conta decide.
        $this->assertTrue($fm->explain('templates', $user->account)['enabled']);

        // Base: o plano nunca decide.
        FeatureOverride::create(['feature_key' => 'contacts', 'scope' => 'plan', 'scope_id' => $plan->id, 'enabled' => false]);
        Feature::where('key', 'contacts')->update(['default_enabled' => true]);
        $fm->flush();
        $this->assertSame(['enabled' => true, 'level' => 'global', 'base' => true], $why('contacts'));

        $this->assertSame('unknown', $why('nao.existe')['level']);
    }
}
