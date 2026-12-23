<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\SavedCard;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\Billing\UsageBilling;
use App\Services\FeatureManager;
use App\Services\SignupService;
use App\Services\Superadmin\AccountSignals;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Pague pelo uso, a base: preços por faixa e com data, envelopes grátis, chaves desligadas, cartão guardado e fatura que não muda. */
class UsagePriceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 15:00:00');
        $this->beforeApplicationDestroyed(fn () => Carbon::setTestNow());
    }

    public static function totals(): array
    {
        // Enviados, grátis e total: os da proposta (calculadora.js e o exemplo de fatura da página).
        return [
            'nada enviado' => [0, 5, 0.00], 'só grátis' => [5, 5, 0.00], 'o 6º é o 1º cobrado' => [6, 5, 1.99], 'exemplo da página' => [14, 5, 17.91],
            '10 cobrados' => [10, 0, 19.90], 'primeiro da 2ª faixa' => [11, 0, 21.59], '30' => [30, 0, 53.70], '31' => [31, 0, 55.19], '50' => [50, 0, 83.50], '51' => [51, 0, 84.69],
            '100' => [100, 0, 143.00], '105 com 5 grátis' => [105, 5, 143.00], 'um milhão, sem perder centavos' => [1000000, 0, 1190024.00],
        ];
    }

    #[DataProvider('totals')]
    public function test_each_envelope_pays_the_price_of_its_own_tier(int $sent, int $free, float $total): void
    {
        $quote = UsagePrice::forMonth('2027-01-01')->usage($sent, $free);

        $this->assertSame($total, (float) $quote['amount']);
        $this->assertSame($sent, $quote['free'] + array_sum(array_column($quote['lines'], 'quantity')));
        $this->assertEqualsWithDelta($total, array_sum(array_column($quote['lines'], 'amount')), 0.001);
    }

    public function test_overage_has_one_price_and_no_free_envelopes(): void
    {
        $price = UsagePrice::forMonth('2027-01-01');

        $this->assertSame(5.97, $price->overage(3)['amount']);
        $this->assertSame([], $price->overage(0)['lines']);
    }

    public function test_the_free_year_counts_from_the_signup_and_changing_plans_does_not_restart_it(): void
    {
        $account = Account::factory()->create(['created_at' => '2026-03-15 12:00:00']);
        $billing = app(UsageBilling::class);

        $this->assertSame(5, $billing->freeIn($account, '2027-02-01'));
        $this->assertSame(5, $billing->freeIn($account, '2027-03-01'), 'o mês em que o ano termina ainda é grátis');
        $this->assertSame(0, $billing->freeIn($account, '2027-04-01'));
        $account->update(['plan_id' => Plan::where('name', 'Team')->value('id')]);
        $this->assertSame(0, $billing->freeIn($account->fresh(), '2027-04-01'));
    }

    public function test_the_month_and_the_free_year_turn_at_midnight_in_brasilia(): void
    {
        $this->assertSame('2026-12-01', UsageBilling::monthOf(Carbon::parse('2027-01-01 02:59:59')));
        $this->assertSame('2027-01-01', UsageBilling::monthOf(Carbon::parse('2027-01-01 03:00:00')));
        // Cadastro às 22h de 31/12 em Brasília (já 01/01 em UTC): o ano termina em dezembro.
        $account = Account::factory()->create(['created_at' => '2026-01-01 01:00:00']);
        $this->assertSame(5, app(UsageBilling::class)->freeIn($account, '2026-12-01'));
        $this->assertSame(0, app(UsageBilling::class)->freeIn($account, '2027-01-01'));
    }

    public function test_both_features_start_off_and_are_released_one_account_at_a_time(): void
    {
        [$one, $other] = [Account::factory()->create(), Account::factory()->create()];
        $billing = app(UsageBilling::class);
        foreach ([UsageBilling::USAGE, UsageBilling::OVERAGE] as $feature) {
            $this->assertFalse($billing->offered($feature, $one));
            FeatureOverride::create(['feature_key' => $feature, 'scope' => 'account', 'scope_id' => $one->id, 'enabled' => true]);
            app(FeatureManager::class)->flush();
            $this->assertTrue($billing->offered($feature, $one));
            $this->assertFalse($billing->offered($feature, $other));
            $this->assertFalse($billing->offered($feature, null));
        }
    }

    public function test_a_feature_the_database_does_not_know_yet_is_off(): void
    {
        Feature::where('key', UsageBilling::USAGE)->delete();
        app(FeatureManager::class)->flush();

        $this->assertTrue(app(FeatureManager::class)->enabledForAccount(UsageBilling::USAGE, Account::factory()->create()), 'preparo: a conferência comum a daria como ligada');
        $this->assertFalse(app(UsageBilling::class)->offered(UsageBilling::USAGE, Account::factory()->create()));
    }

    public function test_the_usage_plan_is_not_the_free_plan_and_nobody_signs_up_on_it(): void
    {
        $plan = Plan::where('usage_based', true)->sole();
        $this->assertFalse($plan->active || $plan->is_public || $plan->purchasable, 'nasce fora de venda');
        $before = app(SignupService::class)->plan()->id;

        // Mesmo à venda e antes do gratuito na ordem do banco.
        Plan::where('price', 0)->where('name', '<>', 'Interno')->where('usage_based', false)->update(['active' => true]);
        $plan->update(['active' => true, 'is_public' => true, 'purchasable' => true]);
        $this->assertFalse($plan->freeLimited());
        $this->assertFalse($plan->selfServiceAvailable());
        $this->assertSame($before, app(SignupService::class)->plan()->id);
        $this->assertNotContains($plan->id, AccountSignals::freePlanIds());
        $account = Account::factory()->create(['plan_id' => $plan->id]);
        $this->assertNull($account->fresh()->free_until, 'não ganha nem gasta os dias grátis do Starter');

        $this->actingAs($this->admin())->put(route('superadmin.plans.signup'), ['plan_id' => $plan->id])->assertSessionHasErrors('plan_id');
    }

    public function test_the_team_edits_the_usage_plan_without_giving_it_a_fee_or_deleting_it(): void
    {
        $plan = Plan::where('usage_based', true)->sole();
        $this->actingAs($this->admin());

        $this->put(route('superadmin.plans.update', $plan), ['name' => 'Pague pelo uso', 'price' => 10, 'discount_pct' => 5, 'trial_days' => 30, 'cycle' => 'yearly', 'max_envelopes_month' => 3, 'active' => true, 'description' => 'Novo texto'])->assertSessionHasNoErrors();
        $plan->refresh();
        $this->assertSame(['0.00', 0, 0, 'monthly', null, true, true, 'Novo texto'], [$plan->price, $plan->discount_pct, $plan->trial_days, $plan->cycle, $plan->max_envelopes_month, $plan->active, $plan->usage_based, $plan->description]);
        $this->delete(route('superadmin.plans.destroy', $plan))->assertSessionHas('error');
        $this->assertModelExists($plan);
    }

    public function test_the_team_changes_prices_from_a_first_day_on(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('superadmin.usage-prices.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Plans/Usage')
            ->has('prices', 1)->where('prices.0.status', 'current')->where('prices.0.editable', true)->where('prices.0.examples.3.total', 143)->where('inUse', false));

        // Sem ninguém usando, a tabela em vigor ainda pode mudar.
        $current = UsagePrice::sole();
        $this->put(route('superadmin.usage-prices.update', $current), $this->table('2026-12-01', '2.49'))->assertSessionHasNoErrors();
        $this->assertSame(2.49, UsagePrice::forMonth('2026-12-01')->usage(1, 0)['amount']);

        // Com alguém usando, só daqui para a frente, e o aumento com 30 dias.
        Account::factory()->create(['plan_id' => Plan::where('usage_based', true)->value('id')]);
        $this->put(route('superadmin.usage-prices.update', $current), $this->table('2026-12-01', '2.00'))->assertSessionHas('error');
        $this->post(route('superadmin.usage-prices.store'), $this->table('2027-01-01', '2.99'))->assertSessionHasErrors('starts_on');
        $this->post(route('superadmin.usage-prices.store'), $this->table('2027-01-01', '1.50'))->assertSessionHasNoErrors();
        $this->post(route('superadmin.usage-prices.store'), $this->table('2027-02-01', '2.99'))->assertSessionHasNoErrors();
        $this->assertSame([2.49, 1.50, 2.99], array_map(fn ($m) => UsagePrice::forMonth($m)->usage(1, 0)['amount'], ['2026-12-01', '2027-01-01', '2027-08-01']));

        $this->delete(route('superadmin.usage-prices.destroy', $current))->assertSessionHas('error');
        $this->delete(route('superadmin.usage-prices.destroy', UsagePrice::forMonth('2027-02-01')))->assertSessionHas('success');
        $this->assertSame(1.50, UsagePrice::forMonth('2027-08-01')->usage(1, 0)['amount']);
    }

    public function test_a_table_with_wrong_tiers_or_dates_is_refused(): void
    {
        $this->actingAs($this->admin());
        $send = fn (array $change) => $this->post(route('superadmin.usage-prices.store'), array_replace($this->table('2027-01-01', '1.99'), $change));

        $send(['starts_on' => '2027-01-15'])->assertSessionHasErrors('starts_on');
        $send(['starts_on' => '2026-11-01'])->assertSessionHasErrors('starts_on');
        $send(['starts_on' => '2026-12-01'])->assertSessionHasErrors('starts_on');
        $send(['minimum' => '4.99'])->assertSessionHasErrors('minimum');
        $send(['tiers' => [['up_to' => 10, 'price' => '1.99'], ['up_to' => 10, 'price' => '1.50'], ['up_to' => null, 'price' => '1.00']]])->assertSessionHasErrors('tiers.1.up_to');
        $send(['tiers' => [['up_to' => 10, 'price' => '1.99']]])->assertSessionHasErrors('tiers.0.up_to');
        $send(['tiers' => [['up_to' => null, 'price' => '1.999']]])->assertSessionHasErrors('tiers.0.price');
        $this->assertSame(1, UsagePrice::count());
    }

    public function test_a_dearer_table_is_noticed_even_when_only_one_tier_rises(): void
    {
        $base = new UsagePrice($this->table('2027-01-01', '1.99'));
        $with = fn (array $change) => new UsagePrice(array_replace($this->table('2027-02-01', '1.99'), $change));

        $this->assertFalse($with([])->dearerThan($base));
        $this->assertFalse($with(['overage_price' => '1.50'])->dearerThan($base));
        $this->assertTrue($with(['overage_price' => '2.00'])->dearerThan($base));
        $this->assertTrue($with(['free_envelopes' => 4])->dearerThan($base));
        $this->assertTrue($with(['tiers' => [['up_to' => 20, 'price' => '1.99'], ['up_to' => null, 'price' => '1.00']]])->dearerThan($base), 'do 11º ao 20º ficou mais caro');
    }

    public function test_only_who_manages_plans_sees_the_prices(): void
    {
        $this->actingAs(User::factory()->create(['account_id' => Account::factory()->create()->id]))->get(route('superadmin.usage-prices.index'))->assertForbidden();
    }

    public function test_an_envelope_is_recorded_once_and_a_closed_invoice_never_changes(): void
    {
        $account = Account::factory()->create();
        $record = ['account_id' => $account->id, 'envelope_id' => (string) Str::uuid(), 'kind' => UsageRecord::USAGE, 'month' => '2026-12-01', 'sent_at' => now()];
        UsageRecord::create($record);
        $quote = UsagePrice::forMonth('2026-12-01')->usage(14, 5);
        $invoice = UsageInvoice::create($quote + ['account_id' => $account->id, 'kind' => UsageRecord::USAGE, 'month' => '2026-12-01', 'total' => $quote['amount'], 'status' => 'open', 'closed_at' => now()]);

        $invoice->update(['status' => 'paid']);
        UsagePrice::query()->update(['tiers' => json_encode([['up_to' => null, 'price' => '9.99']])]);
        $this->assertSame(['17.91', 1.99], [$invoice->fresh()->total, $invoice->fresh()->lines[0]['price']]);
        try {
            $invoice->update(['total' => 1]);
            $this->fail('A fatura fechada mudou.');
        } catch (LogicException) {
            $this->assertSame('17.91', $invoice->fresh()->total);
        }
        $this->expectException(UniqueConstraintViolationException::class);
        UsageRecord::create(['kind' => UsageRecord::OVERAGE] + $record);
    }

    public function test_the_saved_card_code_is_encrypted_and_leaves_with_the_account(): void
    {
        $account = Account::factory()->create();
        $card = SavedCard::create(['account_id' => $account->id, 'asaas_customer_id' => 'cus_1', 'token' => 'codigo-do-cartao', 'brand' => 'VISA', 'last4' => '2220']);

        $this->assertStringNotContainsString('codigo-do-cartao', (string) DB::table('saved_cards')->value('token'));
        $this->assertStringNotContainsString('codigo-do-cartao', $card->toJson());
        $this->assertSame(['codigo-do-cartao', 'Visa final 2220'], [$card->fresh()->token, $card->label()]);
        $account->delete();
        $this->assertSame(0, SavedCard::count());
    }

    protected function admin(): User
    {
        return User::factory()->create(['is_superadmin' => true]);
    }

    /** @return array<string, mixed> */
    protected function table(string $starts, string $first): array
    {
        return ['starts_on' => $starts, 'free_envelopes' => 5, 'free_months' => 12, 'overage_price' => '1.99', 'minimum' => '5.00', 'tiers' => [['up_to' => 10, 'price' => $first], ['up_to' => null, 'price' => '1.19']]];
    }
}
