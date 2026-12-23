<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\SignupService;
use Database\Seeders\PlanCatalogSeeder;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** Superadmin › Planos: o que uma mudança nunca pode fazer com o Interno, com o plano do cadastro e com os limites. */
class SuperadminPlansTest extends TestCase
{
    use TestPlans;

    /** @var array<string, Plan> */
    protected array $plans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plans = $this->testPlans();
        $this->actingAs(User::factory()->superadmin()->create());
        $this->from(route('superadmin.plans.index'));
    }

    /** O que a tela manda ao mudar um plano. */
    protected function data(Plan $plan, array $changes = []): array
    {
        return $changes + $plan->only(['name', 'price', 'cycle', 'max_users', 'max_envelopes_month', 'max_whatsapp_month', 'max_sms_month', 'active']);
    }

    public function test_the_internal_plan_is_never_changed_sold_or_deleted(): void
    {
        $internal = Plan::firstOrCreate(['name' => PlanCatalogSeeder::PROTECTED], ['price' => 0, 'cycle' => 'monthly', 'active' => false]);
        $before = $internal->fresh()->getAttributes();
        foreach ([['name' => 'Interno 2'], ['price' => 10], ['active' => true], ['max_envelopes_month' => 1]] as $change) {
            $this->put(route('superadmin.plans.update', $internal), $this->data($internal, $change))->assertSessionHas('error', 'O plano Interno é só para consulta.');
        }
        $this->delete(route('superadmin.plans.destroy', $internal))->assertStatus(422);
        $this->assertSame($before, $internal->fresh()->getAttributes());

        // Nenhum outro plano recebe o nome dele, e ele nunca é o plano das novas contas.
        $this->post(route('superadmin.plans.store'), $this->data($this->plans['Team'], ['name' => PlanCatalogSeeder::PROTECTED]))->assertSessionHasErrors('name');
        $this->put(route('superadmin.plans.update', $this->plans['Team']), $this->data($this->plans['Team'], ['name' => PlanCatalogSeeder::PROTECTED]))->assertSessionHasErrors('name');
        Plan::whereKey($internal->id)->update(['active' => true]);
        $this->put(route('superadmin.plans.signup'), ['plan_id' => $internal->id])->assertSessionHasErrors('plan_id');
        $this->assertSame('Starter', app(SignupService::class)->plan()->name);
        $this->get(route('superadmin.plans.index'))->assertInertia(fn ($p) => $p->where('plans', fn ($plans) => collect($plans)->where('protected', true)->pluck('name')->all() === ['Interno'])
            ->where('signup.plans', fn ($plans) => ! collect($plans)->contains('name', 'Interno')));
    }

    public function test_the_plan_of_new_accounts_stays_on_sale_until_another_is_chosen(): void
    {
        $starter = $this->plans['Starter'];
        $off = 'O plano Starter é o das novas contas do cadastro: escolha outro antes de tirá-lo de venda.';
        // Escolhido na tela ou, sem escolha, por ser o gratuito à venda.
        foreach ([(string) $starter->id, null] as $chosen) {
            Setting::put('signup.plan_id', $chosen);
            $this->put(route('superadmin.plans.update', $starter), $this->data($starter, ['active' => false]))->assertSessionHasErrors(['active' => $off])->assertSessionHas('error', $off);
            $this->delete(route('superadmin.plans.destroy', $starter))->assertSessionHas('error', 'O plano Starter é o das novas contas do cadastro: escolha outro antes de excluí-lo.');
            $this->assertTrue($starter->fresh()->active);
        }
        $this->put(route('superadmin.plans.update', $starter), $this->data($starter, ['price' => 19.9]))->assertSessionHasErrors(['price' => 'O plano Starter é o das novas contas do cadastro: escolha outro antes de torná-lo pago.']);
        $this->assertSame('0.00', $starter->fresh()->price);

        $free = Plan::factory()->create(['name' => 'Entrada', 'price' => 0, 'active' => true]);
        $this->put(route('superadmin.plans.signup'), ['plan_id' => $free->id])->assertSessionHasNoErrors();
        $this->put(route('superadmin.plans.update', $starter), $this->data($starter, ['active' => false]))->assertSessionHas('success', 'Plano atualizado.');
        $this->assertSame('Entrada', app(SignupService::class)->plan()->name);
    }

    public function test_a_number_too_big_is_an_error_in_the_field(): void
    {
        $team = $this->plans['Team'];
        foreach (['price' => 999999999999, 'max_users' => 9999999999, 'max_envelopes_month' => 1000001, 'max_whatsapp_month' => 9999999999, 'max_sms_month' => 9999999999, 'sort_order' => 40000] as $field => $value) {
            $this->put(route('superadmin.plans.update', $team), $this->data($team, [$field => $value]))->assertSessionHasErrors($field);
        }
        $account = Account::factory()->create(['plan_id' => $team->id]);
        $this->put(route('superadmin.accounts.update', $account), ['name' => $account->name, 'custom_limits' => ['max_envelopes_month' => 99999999999]])->assertSessionHasErrors(['custom_limits.max_envelopes_month' => 'Informe em envelopes por mês um valor de no máximo 1000000.']);
        $charge = ['account_id' => $account->id, 'billing_type' => 'PIX'];
        $this->post(route('superadmin.billing.one-off'), $charge + ['value' => 999999999999, 'due_date' => now()->addDay()->toDateString(), 'description' => 'x'])->assertSessionHasErrors('value');
        $this->post(route('superadmin.billing.subscribe'), $charge + ['plan_id' => $team->id, 'discount' => 999999999999, 'next_due_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('discount');

        // No limite, grava nos dois bancos.
        $this->put(route('superadmin.plans.update', $team), $this->data($team, ['price' => Plan::MAX_PRICE, 'max_users' => Plan::MAX_LIMIT, 'sort_order' => 32000]))->assertSessionHasNoErrors();
        $this->assertSame(['99999999.99', 1000000, 32000], array_values($team->fresh()->only(['price', 'max_users', 'sort_order'])));
    }
}
