<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\Coupons;
use App\Services\FeatureManager;
use App\Services\SignupService;
use App\Support\Dates;
use Database\Seeders\PlanCatalogSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\MakesShortLinks;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * O que se anuncia é o que o app entrega (22/12/2026): os preços, os limites e os recursos da API pública, que o site mostra, são os
 * que valem para uma conta de cada plano. Falha se um lado mudar sem o outro.
 */
class PlanCoherenceTest extends TestCase
{
    use MakesShortLinks, TestPlans;

    /** Chave do limite na API pública => coluna do plano, que é a que o app confere no envio. */
    protected const LIMITS = ['users' => 'max_users', 'envelopes' => 'max_envelopes_month', 'whatsapp' => 'max_whatsapp_month', 'sms' => 'max_sms_month'];

    /** Os dos links curtos, anunciados só com a funcionalidade ligada para todos. */
    protected const LINK_LIMITS = ['short_links' => 'max_short_links_month', 'custom_links' => 'max_custom_links'];

    /** Com os links curtos ligados, os planos de teste ganham os limites deles, um diferente do outro. @return array<string, string> */
    protected function limits(bool $links): array
    {
        if (! $links) {
            return self::LIMITS;
        }
        $this->linksOn();
        foreach (['Starter' => [2, 1], 'Team' => [5, 1], 'Business' => [1200, 3], 'Corporate' => [null, 0]] as $name => [$month, $custom]) {
            Plan::where('name', $name)->orWhere('name', "{$name} Anual")->get()->each(fn (Plan $p) => $p->update(['max_short_links_month' => $month, 'max_custom_links' => $custom]));
        }

        return self::LIMITS + self::LINK_LIMITS;
    }

    /** @return Collection<int, array<string, mixed>> as ofertas como o site as recebe */
    protected function offers(): Collection
    {
        return collect($this->getJson('/api/public/site')->assertOk()->json('plans.offers'));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_prices_limits_and_features_announced_are_the_ones_of_an_account_on_the_plan(bool $links): void
    {
        $plans = $this->testPlans();
        $limits = $this->limits($links);
        $plans['Team']->update(['discount_pct' => 16, 'trial_days' => 7]);
        $plans['Business Anual']->update(['discount_pct' => 10]);
        FeatureOverride::create(['feature_key' => 'templates', 'scope' => 'plan', 'scope_id' => $plans['Starter']->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();

        $offers = $this->offers();
        $this->assertSame(['Starter', 'Team', 'Business', 'Corporate'], $offers->pluck('name')->all());
        foreach ($offers as $offer) {
            foreach (array_filter([$offer['monthly'], $offer['yearly']]) as $cycle) {
                $plan = Plan::findOrFail($cycle['plan_id']);
                $user = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
                // O preço que a página de pagamento cobra, e os dias de teste que a contratação dá.
                $this->assertEqualsWithDelta(Coupons::quote($plan)['value'], $cycle['price'], 0.001, "preço do {$plan->name}");
                $this->assertSame($plan->hasTrial() ? $plan->trial_days : 0, $cycle['trial_days'], "teste do {$plan->name}");
                $this->assertSame(array_keys($limits), array_keys($offer['limits']));
                foreach ($limits as $key => $column) {
                    $this->assertSame($user->account->limit($column), $offer['limits'][$key], "{$key} do {$plan->name}");
                }
                foreach ($offer['features'] as $key => $included) {
                    $this->assertSame(feature($key, $user), $included, "{$key} no {$plan->name}");
                }
            }
        }
    }

    /** Os textos prontos (cartão e comparativo) repetem os números dos limites. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_ready_texts_repeat_the_limits_of_each_plan(bool $links): void
    {
        $this->testPlans();
        $columns = $this->limits($links);
        $offers = $this->offers();
        $rows = collect($this->getJson('/api/public/site')->json('plans.comparison'))->flatten(1)->keyBy('limit');
        $number = fn (?int $n) => $n === null ? 'Ilimitado' : ($n === 0 ? false : number_format($n, 0, ',', '.'));
        foreach (array_keys($columns) as $key) {
            $limits = $offers->pluck("limits.{$key}")->map($number)->all();
            $this->assertSame($limits, $rows[$key]['values'] ?? $limits, "comparativo de {$key}");
        }
        foreach ($offers as $offer) {
            $quotas = collect($offer['quotas'])->keyBy('key');
            foreach ($columns as $key => $column) {
                $limit = $offer['limits'][$key];
                $this->assertSame($limit !== 0, $quotas->has($key), "{$key} no cartão do {$offer['name']}");
                if ($limit !== 0) {
                    $this->assertSame([$limit === null, $limit === null ? null : $number($limit)], [$quotas[$key]['unlimited'], $quotas[$key]['value']], "{$key} no cartão do {$offer['name']}");
                }
            }
            $this->assertSame($quotas->map(fn ($q) => trim("{$q['value']} {$q['text']}"))->sort()->values()->all(), collect($offer['highlights'])->reject(fn ($t) => $t === 'Armazenamento ilimitado')->sort()->values()->all());
        }
    }

    /** O plano gratuito anunciado é o do cadastro, pelos mesmos dias. */
    public function test_the_free_plan_announced_is_the_one_the_signup_gives(): void
    {
        $this->testPlans()['Starter']->update(['trial_days' => 365]);
        $free = $this->getJson('/api/public/site')->json('free_plan');
        $plan = app(SignupService::class)->plan();
        $account = Account::factory()->create(['plan_id' => $plan->id]);
        $this->assertSame($plan->name, $free['name']);
        $this->assertSame(Carbon::parse(Dates::today())->addDays($free['days'] - 1)->toDateString(), $account->free_until->toDateString(), 'o primeiro dia conta');
        $this->assertSame($free['days'], $this->offers()->firstWhere('free', true)['free_days']);
    }

    /** config/plans.php só fala de recurso e de limite que existem, com um nome só para cada um. */
    public function test_the_plans_page_only_names_features_that_exist(): void
    {
        $catalog = collect(FeatureManager::CATALOG)->where('area', 'app')->pluck('key');
        $items = collect([...config('plans.comparison'), ...config('plans.included.groups'), config('plans.included.highlights')])->flatten(1);
        $this->assertSame([], $items->pluck('feature')->filter()->diff($catalog)->values()->all(), 'recurso fora do catálogo');
        $this->assertSame([], $items->pluck('limit')->filter()->diff(array_keys(self::LIMITS + self::LINK_LIMITS))->values()->all(), 'limite que o plano não tem');
        foreach ($items->whereNotNull('feature')->whereNotNull('label')->groupBy('feature') as $key => $same) {
            $this->assertCount(1, $same->pluck('label')->unique(), "um nome só para {$key}");
        }
    }

    /** Os números escritos à mão no catálogo à venda (descrição e benefícios) são os dos limites do plano. */
    public function test_numbers_written_in_the_catalog_are_the_limits_of_the_plan(): void
    {
        $catalog = PlanCatalogSeeder::catalog();
        $this->assertNotEmpty($catalog);
        $this->assertSame([], $this->wrongNumbers($catalog));
    }

    /** Os textos de hoje não trazem número nenhum: a conferência é provada com textos que trazem, certos e errados. */
    public function test_a_wrong_number_written_in_the_catalog_is_found(): void
    {
        $team = ['name' => 'Team', 'max_users' => null, 'max_envelopes_month' => 20, 'max_whatsapp_month' => 30, 'max_sms_month' => 30];
        $big = ['name' => 'Enterprise', 'max_users' => null, 'max_envelopes_month' => 1200, 'max_whatsapp_month' => null, 'max_sms_month' => null];

        $this->assertSame([], $this->wrongNumbers([
            $team + ['description' => 'Com 20 envelopes, 30 WhatsApp e 30 SMS por mês.'],
            $big + ['description' => 'Para quem passa de 20 envelopes.', 'benefits' => ['1.200 envelopes por mês']],
        ]), 'o limite do próprio plano ou o do anterior');

        $this->assertSame(['Team: 25 envelopes', 'Team: 40 SMS', 'Enterprise: 1.000 envelopes', 'Enterprise: 5 usuários'], $this->wrongNumbers([
            $team + ['description' => 'Com 25 envelopes, 30 WhatsApp e 40 SMS por mês.'],
            $big + ['benefits' => ['1.000 envelopes por mês', '5 usuários']],
        ]));
    }

    /**
     * Números de envelopes, usuários, WhatsApp e SMS nos textos que não são o limite do plano nem o do anterior ("acima de 60 envelopes").
     *
     * @param  list<array<string, mixed>>  $catalog
     * @return list<string>
     */
    protected function wrongNumbers(array $catalog): array
    {
        $words = ['envelopes' => 'envelopes', 'usuários' => 'users', 'WhatsApp' => 'whatsapp', 'SMS' => 'sms'];
        $wrong = [];
        $previous = [];
        foreach ($catalog as $plan) {
            $text = implode(' ', [$plan['description'] ?? '', ...(array) ($plan['benefits'] ?? [])]);
            preg_match_all('/(\d[\d.]*) ('.implode('|', array_keys($words)).')\b/u', $text, $found, PREG_SET_ORDER);
            foreach ($found as [$written, $number, $word]) {
                $column = self::LIMITS[$words[$word]];
                if (! in_array((int) str_replace('.', '', $number), [$plan[$column] ?? null, $previous[$column] ?? null], true)) {
                    $wrong[] = "{$plan['name']}: {$written}";
                }
            }
            $previous = $plan;
        }

        return $wrong;
    }
}
