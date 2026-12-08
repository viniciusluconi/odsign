<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** Plano da conta no pé do menu lateral (08/12/2026): só para o administrador, com o limite que vale para a conta. */
class NavPlanTest extends TestCase
{
    use RefreshDatabase;
    use TestPlans;

    public function test_only_the_admin_sees_the_plan_in_the_menu(): void
    {
        $plans = $this->testPlans();
        $account = Account::factory()->create(['plan_id' => $plans['Team']->id]);
        $admin = User::factory()->create(['account_id' => $account->id, 'role' => 'admin']);
        $sender = User::factory()->create(['account_id' => $account->id, 'role' => 'sender']);

        $this->actingAs($admin)->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.plan', ['name' => 'Team', 'envelopes' => 40]));
        $this->actingAs($sender)->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.plan', null));
    }

    public function test_the_menu_shows_the_limit_of_the_account(): void
    {
        $plans = $this->testPlans();
        $account = Account::factory()->create(['plan_id' => $plans['Corporate']->id]);
        $admin = User::factory()->create(['account_id' => $account->id, 'role' => 'admin']);
        $this->actingAs($admin)->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.plan', ['name' => 'Corporate', 'envelopes' => null]));

        $account->update(['custom_limits' => ['max_envelopes_month' => 500]]);
        $this->actingAs($admin->fresh())->get(route('home'))->assertInertia(fn ($p) => $p->where('nav.plan.envelopes', 500));
    }
}
