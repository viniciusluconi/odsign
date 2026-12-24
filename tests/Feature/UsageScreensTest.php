<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\SavedCard;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsagePlan;
use App\Services\FeatureManager;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BillsByUsage;
use Tests\TestCase;

/** O que o cliente vê e faz com o Pague pelo uso e o excedente: Plano e cobrança, o contador do menu, a faixa do Início e os avisos. */
class UsageScreensTest extends TestCase
{
    use BillsByUsage;

    protected const CARD = ['card_number' => '4111 1111 1111 1111', 'card_expiry' => '12/30', 'card_cvv' => '123', 'card_name' => 'MARIA SILVA', 'holder_document' => '529.982.247-25', 'holder_postal_code' => '01310-100', 'holder_address_number' => '100', 'holder_phone' => '(11) 99234-5678'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageBilling();
    }

    /** @return array<string, mixed>|null */
    protected function screen(User $user, array $query = []): ?array
    {
        return $this->actingAs($user->fresh())->get(route('settings.plan', $query))->assertOk()->inertiaProps('usageBilling');
    }

    /** @return array<string, mixed>|null */
    protected function banner(User $user): ?array
    {
        return $this->actingAs($user->fresh())->get(route('home'))->assertOk()->inertiaProps('usageBanner');
    }

    protected function activate(User $user, array $data = []): TestResponse
    {
        return $this->actingAs($user->fresh())->post(route('settings.plan.usage'), $data + ['price_id' => UsagePrice::sole()->id, 'accept' => true])->assertRedirect(route('settings.plan'));
    }

    // ---------------------------------------------------------------- quem não tem o recurso

    public function test_an_account_that_was_not_released_sees_and_does_nothing_new(): void
    {
        $user = $this->customer('Team');
        DB::enableQueryLog();
        $this->assertNull($this->banner($user));
        $page = $this->actingAs($user)->get(route('home'));
        $this->assertSame(['name' => 'Team', 'envelopes' => 40], $page->inertiaProps('nav.plan'));
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), fn (string $q) => (bool) preg_match('/usage_|saved_cards/', $q)), 'nenhuma consulta às tabelas do uso');
        $this->assertNull($this->screen($user));
        $this->activate($user)->assertSessionHas('error', 'O Pague pelo uso não está disponível para a sua conta.');
        $this->assertFalse(UsageBilling::onUsage($user->account->fresh()));
    }

    public function test_before_the_migration_nothing_changes_and_the_actions_do_not_exist(): void
    {
        FeatureOverride::query()->delete();
        Feature::whereIn('key', [UsageBilling::USAGE, UsageBilling::OVERAGE])->delete();
        app(FeatureManager::class)->flush();
        $user = $this->customer('Team');
        $this->assertNull($this->screen($user));
        foreach (['settings.plan.usage', 'settings.plan.usage.leave', 'settings.plan.overage', 'settings.plan.card'] as $route) {
            $this->actingAs($user)->post(route($route))->assertNotFound();
        }
        $this->schedule(['billing:usage-close', 'billing:usage-charge']);
        $this->assertSame(0, UsageInvoice::count());
    }

    public function test_only_the_admin_of_the_account_can_use_it_and_never_while_impersonating(): void
    {
        $admin = $this->onUsage();
        $this->sends($admin, 3);
        $sender = User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender']);
        $this->actingAs($sender)->post(route('settings.plan.usage.leave'))->assertForbidden();
        $this->assertNull($this->actingAs($sender)->get(route('home'))->inertiaProps('nav.plan'));
        $this->assertNull($this->banner($sender));

        $root = User::factory()->superadmin()->create();
        $this->actingAs($admin)->withSession(['impersonator_id' => $root->id, 'impersonator_since' => now()->toIso8601String()])->post(route('settings.plan.usage.leave'));
        $this->assertTrue(UsageBilling::onUsage($admin->account->fresh()));
    }

    // ---------------------------------------------------------------- ativar, cartão e excedente

    public function test_the_client_saves_the_card_and_activates_without_paying_anything(): void
    {
        $user = $this->customer();
        $this->offer($user);
        $screen = $this->screen($user);
        $this->assertSame([false, true, null, null, 50, '2027-01-01'], [$screen['on'], $screen['offered'], $screen['blocker'], $screen['card'], $screen['cap'], $screen['closes_on']]);
        $this->activate($user)->assertSessionHas('error', 'Cadastre um cartão de crédito para ativar o Pague pelo uso.');

        $this->postJson(route('settings.plan.card'), self::CARD)->assertOk()->assertJson(['card' => ['label' => 'Visa final 1111']]);
        $this->activate($user)->assertSessionHas('success');
        $screen = $this->screen($user);
        $this->assertSame([true, 'Visa final 1111', 'Starter'], [$screen['on'], $screen['card']['label'], $screen['fallback']]);
        $this->assertSame([[], 0], [$this->asaas->payments, Payment::count()]);
        $this->assertStringNotContainsString('tok_', json_encode($screen));
    }

    public function test_it_asks_for_the_authorization_and_the_prices_the_person_saw(): void
    {
        $user = $this->customer();
        $this->offer($user);
        $this->saveCard($user);
        $this->actingAs($user)->post(route('settings.plan.usage'), ['price_id' => UsagePrice::sole()->id])->assertSessionHasErrors('accept');
        $this->activate($user, ['price_id' => 999])->assertSessionHas('error', 'Os preços mudaram. Confira os novos antes de ativar.');
        $this->assertFalse(UsageBilling::onUsage($user->account->fresh()));
    }

    public function test_an_account_without_a_document_gets_it_from_the_card(): void
    {
        $user = $this->customer();
        $user->account->update(['document' => null]);
        $this->offer($user);
        $this->assertTrue($this->screen($user)['needs_document']);
        $this->actingAs($user->fresh())->postJson(route('settings.plan.card'), self::CARD)->assertJsonValidationErrors('document');
        $this->postJson(route('settings.plan.card'), self::CARD + ['document' => '529.982.247-25'])->assertOk();
        $this->assertSame('529.982.247-25', $user->account->fresh()->document);
    }

    public function test_a_wrong_or_refused_card_says_why_and_five_refusals_pause(): void
    {
        $user = $this->customer();
        $this->offer($user);
        $this->actingAs($user)->postJson(route('settings.plan.card'), ['card_number' => '4111 1111 1111 1112'] + self::CARD)->assertJsonValidationErrors('card_number');
        $refused = ['card_number' => '5184 0197 4037 3151'] + self::CARD;
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('settings.plan.card'), $refused)->assertStatus(422)->assertJsonFragment(['message' => 'O cartão não foi aceito. Transação não autorizada. Verifique os dados do cartão de crédito e tente novamente.']);
        }
        $this->postJson(route('settings.plan.card'), self::CARD)->assertStatus(429);
        $this->assertSame(0, SavedCard::count());
        $this->assertStringNotContainsString('5184', json_encode(ActivityLog::all()));
    }

    public function test_from_a_monthly_plan_the_screen_says_when_it_starts(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user, UsageBilling::USAGE);
        $this->saveCard($user);
        $this->assertSame('2027-01-11', $this->screen($user)['would_start']);
        $this->activate($user)->assertSessionHas('success', 'Pronto: o Pague pelo uso começa em 11/01/2027. Até lá, você continua com o plano atual, que já está pago.');
        $this->assertSame([false, '2027-01-11'], [($s = $this->screen($user))['on'], $s['starts_on']]);
    }

    public function test_the_choice_made_on_the_site_opens_the_activation(): void
    {
        $user = $this->customer();
        $this->offer($user);
        $this->plans['Uso']->update(['active' => true, 'is_public' => true]);
        $this->assertTrue($this->screen($user, ['plano' => $this->plans['Uso']->id])['open']);
        $this->get(route('settings.plan.payment', ['plano' => $this->plans['Uso']->id]))->assertRedirect(route('settings.plan', ['plano' => $this->plans['Uso']->id]));
        $this->postJson(route('settings.plan.checkout'), ['plan_id' => $this->plans['Uso']->id, 'method' => 'pix'])->assertStatus(422);
        $this->assertSame(0, Payment::count());
    }

    public function test_the_overage_is_turned_on_with_the_price_and_off_at_any_time(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user, UsageBilling::OVERAGE);
        $this->saveCard($user);
        $this->actingAs($user->fresh())->post(route('settings.plan.overage'), ['on' => true])->assertSessionHasErrors('price_id');
        $this->post(route('settings.plan.overage'), ['on' => true, 'price_id' => UsagePrice::sole()->id])->assertSessionHas('success');
        $this->sends($user, 2, UsageRecord::OVERAGE);
        $screen = $this->screen($user);
        $this->assertSame([true, 2, 3.98, false], [$screen['overage']['on'], $screen['overage']['current']['envelopes'], $screen['overage']['current']['amount'], $screen['offered']]);
        $this->assertSame(['kind' => 'overage', 'envelopes' => 2], $this->get(route('home'))->inertiaProps('nav.plan.usage'));
        $this->post(route('settings.plan.overage'), ['on' => false])->assertSessionHas('success');
        $this->assertFalse($this->screen($user)['overage']['on']);
    }

    public function test_the_card_is_only_removed_when_nothing_depends_on_it(): void
    {
        $user = $this->onUsage();
        $this->actingAs($user->fresh())->delete(route('settings.plan.card.remove'))->assertSessionHas('error', 'O Pague pelo uso precisa de um cartão. Para trocar, cadastre outro no lugar.');
        $this->post(route('settings.plan.usage.leave'))->assertSessionHas('success');
        $this->delete(route('settings.plan.card.remove'))->assertSessionHas('success');
        $this->assertSame(0, SavedCard::count());
    }

    // ---------------------------------------------------------------- menu, uso do mês e faixa

    public function test_the_menu_counts_what_is_already_in_the_invoice_of_the_month(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 8);
        $this->assertSame(['name' => 'Pague pelo uso', 'envelopes' => 50, 'usage' => ['kind' => 'usage', 'envelopes' => 8]], $this->actingAs($user->fresh())->get(route('home'))->inertiaProps('nav.plan'));
        $this->assertSame(['used' => 8, 'limit' => 50], $this->get(route('settings.plan'))->inertiaProps('usage.envelopes'));
        $this->assertFalse($this->get(route('settings.plan'))->inertiaProps('plan.free'));
    }

    public function test_home_shows_the_envelopes_of_the_month_and_what_they_cost_so_far(): void
    {
        $home = fn (User $u) => $this->actingAs($u->fresh())->get(route('home'))->inertiaProps('usage');
        $user = $this->onUsage();
        $this->sends($user, 2);
        $this->assertEquals(['sent' => 2, 'overage' => 0, 'limit' => null, 'amount' => 0, 'free' => 2], $home($user));
        $this->sends($user, 12);
        $this->assertEquals(['sent' => 14, 'overage' => 0, 'limit' => null, 'amount' => 17.91, 'free' => 5], $home($user));
        foreach (['sender', 'viewer'] as $role) {
            $this->assertSame(['locked' => true], $home(User::factory()->create(['account_id' => $user->account_id, 'role' => $role])), 'os números nem saem do servidor');
        }

        $fixed = $this->customer();
        $this->contract($fixed, 'Team');
        $this->envelopes($fixed, 1);
        $limit = $fixed->account->fresh()->limit('max_envelopes_month');
        $this->assertGreaterThan(0, $limit);
        $this->assertEquals(['sent' => 1, 'overage' => 0, 'limit' => $limit, 'amount' => null, 'free' => 0], $home($fixed));
        $this->offer($fixed, UsageBilling::OVERAGE);
        $this->saveCard($fixed);
        $this->post(route('settings.plan.overage'), ['on' => true, 'price_id' => UsagePrice::sole()->id])->assertSessionHas('success');
        $this->envelopes($fixed, 2);
        $this->sends($fixed, 2, UsageRecord::OVERAGE);
        $this->assertEquals(['sent' => 1, 'overage' => 2, 'limit' => $limit, 'amount' => 3.98, 'free' => 0], $home($fixed));
    }

    public function test_the_banner_shows_up_3_2_and_1_days_before_the_closing(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $days = [];
        foreach ([28, 29, 30, 31] as $day) {
            $this->at("2026-12-{$day} 23:30");
            $days[$day] = $this->banner($user)['days'] ?? null;
        }
        $this->assertSame([28 => null, 29 => 3, 30 => 2, 31 => 1], $days);
        $this->assertSame(['closing', 17.91, 'Visa final 1111'], [($b = $this->banner($user))['kind'], $b['usage']['amount'], $b['card']]);
    }

    public function test_without_sends_there_is_no_closing_banner(): void
    {
        $user = $this->onUsage();
        $this->at('2026-12-31 10:00');
        $this->assertNull($this->banner($user));
    }

    public function test_the_banner_says_the_invoice_is_ready_and_then_goes_away(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->at('2027-01-01 00:05');
        $this->tick();
        $this->assertSame(['ready', 'open', 17.91], [($b = $this->banner($user))['kind'], $b['status'], $b['total']]);
        $this->at('2027-01-01 09:00');
        $this->tick();
        $this->assertSame(['ready', 'paid'], [($b = $this->banner($user))['kind'], $b['status']]);
        $this->at('2027-01-03 20:00');
        $this->assertNotNull($this->banner($user));
        $this->at('2027-01-04 08:00');
        $this->assertNull($this->banner($user));
    }

    public function test_a_declined_card_is_paid_from_the_screen_by_pix_or_by_trying_again(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 2;
        $this->firstDay();
        $this->assertSame('declined', $this->banner($user)['kind']);
        $invoice = $this->screen($user)['invoices'][0];
        $this->assertSame([true, 'declined', 14, 5, 17.91], [$invoice['payable'], $invoice['result'], $invoice['envelopes'], $invoice['free'], $invoice['total']]);

        $this->postJson(route('settings.plan.invoice.pix', $invoice['id']))->assertOk()->assertJsonPath('pix.payload', 'PIX-'.$this->invoice($user)->payment->asaas_payment_id);
        $this->from(route('settings.plan'))->post(route('settings.plan.invoice.retry', $invoice['id']))->assertSessionHas('error');
        $this->post(route('settings.plan.invoice.retry', $invoice['id']))->assertSessionHas('success', 'Pronto: a fatura está paga.');
        $this->assertSame([17.91, 1], [$this->asaas->received(), count($this->asaas->payments)]);
        // De novo, com a página velha: nada é cobrado.
        $this->post(route('settings.plan.invoice.retry', $invoice['id']))->assertSessionHas('success');
        $this->postJson(route('settings.plan.invoice.pix', $invoice['id']))->assertStatus(409);
        $this->assertSame(17.91, $this->asaas->received());
    }

    public function test_the_invoice_of_another_account_does_not_open(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        $other = $this->onUsage();
        $this->actingAs($other->fresh())->postJson(route('settings.plan.invoice.pix', $this->invoice($user)->id))->assertNotFound();
        $this->post(route('settings.plan.invoice.retry', $this->invoice($user)->id))->assertNotFound();
        $this->assertSame([], $this->screen($other)['invoices']);
    }

    public function test_before_nine_the_invoice_cannot_be_charged_from_the_screen(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->at('2027-01-01 00:05');
        $this->tick();
        $invoice = $this->screen($user)['invoices'][0];
        $this->assertFalse($invoice['payable']);
        $this->post(route('settings.plan.invoice.retry', $invoice['id']));
        $this->assertSame([], $this->asaas->payments);
    }

    public function test_a_monthly_plan_that_costs_less_is_shown_only_on_the_screens(): void
    {
        $user = $this->onUsage();
        // 5 grátis, 10 a 1,99 e 5 a 1,69: 28,35, ainda menos que o Team, de 29,90.
        $this->sends($user, 20);
        $this->assertNull($this->screen($user)['cheaper']);
        $this->sends($user, 1);
        $this->assertSame(['Team', 29.9, 30.04, 21], [($c = $this->screen($user)['cheaper'])['plan'], (float) $c['price'], $c['cost'], $c['envelopes']]);
        $this->assertSame('cheaper', $this->banner($user)['kind']);
        $this->assertSame(0, UserNotification::where('user_id', $user->id)->where('type', 'like', '%cheap%')->count());
        // Passou da cota do Team: só vale o plano em que os envios cabem.
        $this->sends($user, 20);
        $this->assertNotSame('Team', $this->screen($user)['cheaper']['plan'] ?? null);
    }

    public function test_with_the_overage_the_cheaper_plan_is_never_the_one_the_account_already_has(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->overage($user->account->fresh(), true, $user);
        // Quem paga uma mensalidade antiga, mais cara que a de hoje, não vê o próprio plano como o mais barato.
        $user->account->subscription->update(['value' => 90]);
        $this->sends($user, 2, UsageRecord::OVERAGE);
        $this->assertNotSame('Team', $this->screen($user)['cheaper']['plan'] ?? null);
    }

    public function test_the_plan_has_no_limit_of_users_whatsapp_or_sms(): void
    {
        $user = $this->onUsage();
        $usage = $this->actingAs($user->fresh())->get(route('settings.plan'))->inertiaProps('usage');
        $this->assertSame([null, null, null], [$usage['users']['limit'], $usage['whatsapp']['limit'], $usage['sms']['limit']]);
    }

    // ---------------------------------------------------------------- avisos do limite

    /** @return array{0: string, 1: string} */
    protected function limitNotice(User $user): array
    {
        app(AccountAlerts::class)->usage($user->account->fresh());
        $n = NotificationCatalog::present(UserNotification::where('user_id', $user->id)->where('type', 'like', 'plan.limit%')->latest('id')->firstOrFail());

        return [$n['title'], $n['body']];
    }

    public function test_the_fourth_envelope_of_the_free_plan_offers_it_only_to_released_accounts(): void
    {
        [$plain, $released] = [$this->customer(), $this->customer()];
        $this->offer($released);
        $this->envelopes($plain, 4);
        $this->envelopes($released, 4);
        $this->assertSame(['A conta usou 4 de 5 envelopes de dezembro', 'Falta 1 envio neste mês. Para enviar mais, veja os planos.'], $this->limitNotice($plain));
        $this->assertSame('Falta 1 envio neste mês. Para continuar enviando, ative o Pague pelo uso, sem mensalidade, ou veja os planos.', $this->limitNotice($released)[1]);
        $this->envelopes($released, 1);
        $this->assertSame('Novos envios voltam no dia 1º de janeiro ou na hora, com o Pague pelo uso ou um plano maior.', $this->limitNotice($released)[1]);
    }

    public function test_the_limit_notices_know_the_cap_and_the_overage(): void
    {
        $usage = $this->onUsage();
        $this->sends($usage, 40);
        $this->assertStringContainsString('limite das contas novas', $this->limitNotice($usage)[1]);

        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->overage($user->account->fresh(), true, $user);
        $this->envelopes($user, 40);
        $this->assertSame('Os envios continuam: cada envelope a mais custa R$ 1,99, na fatura do excedente.', $this->limitNotice($user)[1]);
    }

    // ---------------------------------------------------------------- catálogo e API

    public function test_the_catalog_only_shows_it_when_it_is_on_sale(): void
    {
        Feature::whereIn('key', [UsageBilling::USAGE, UsageBilling::OVERAGE])->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $catalog = app(PlanCatalog::class);
        $before = $catalog->toArray();
        $this->assertNull($before['usage'], 'o plano ainda não está à venda');
        $this->plans['Uso']->update(['active' => true, 'is_public' => true]);
        $after = $catalog->toArray();
        $this->assertSame($before['offers'], $after['offers'], 'os cartões dos outros planos não mudam');
        $this->assertSame([5, 12, 50, 1.99, 5.0], [$after['usage']['free_envelopes'], $after['usage']['free_months'], $after['usage']['new_account_cap'], $after['usage']['overage_price'], $after['usage']['minimum']]);
    }

    public function test_the_account_api_knows_that_the_overage_keeps_sending(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->overage($user->account->fresh(), true, $user);
        $this->envelopes($user, 41);
        $this->sends($user, 1, UsageRecord::OVERAGE);
        [, $token] = ApiToken::issue($user, 'teste');
        $this->getJson('/api/v1/account', ['Authorization' => 'Bearer '.$token])->assertOk()
            ->assertJsonPath('data.usage.envelopes', ['used' => 41, 'limit' => 40, 'remaining' => 49])->assertJsonPath('data.plan.free', false);
    }

    public function test_the_site_announces_it_only_when_it_is_open_to_everyone(): void
    {
        $usage = fn () => $this->getJson('/api/public/site')->assertOk()->json('plans.usage');
        $this->onUsage();
        $this->plans['Uso']->update(['active' => true, 'is_public' => true]);
        $this->assertNull($usage(), 'liberado só para uma conta');
        $this->assertNotContains($this->plans['Uso']->name, array_column($this->getJson('/api/public/site')->json('plans.offers'), 'name'));

        Feature::whereIn('key', [UsageBilling::USAGE, UsageBilling::OVERAGE])->update(['default_enabled' => true]);
        app(FeatureManager::class)->flush();
        $this->assertEquals([5, 12, 1.99, 5.0, 50, 4], [($u = $usage())['free_envelopes'], $u['free_months'], $u['overage_price'], $u['minimum'], $u['new_account_cap'], count($u['tiers'])]);
        $this->assertStringEndsWith('/contratar/'.$this->plans['Uso']->id, $u['url']);

        // Fora de venda, some do site na hora.
        $this->plans['Uso']->update(['is_public' => false]);
        $this->assertNull($usage());
    }
}
