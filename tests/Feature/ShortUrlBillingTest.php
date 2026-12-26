<?php

namespace Tests\Feature;

use App\Jobs\AnnounceUsagePrices;
use App\Mail\EnvelopeNotification;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\ShortUrl;
use App\Models\ShortUrlRecord;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageClosing;
use App\Services\Billing\UsagePlan;
use App\Services\Billing\UsageScreens;
use App\Services\Erasure;
use App\Services\Links\ShortUrls;
use App\Services\Superadmin\UsageOverview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BillsByUsage;
use Tests\Concerns\MakesShortLinks;
use Tests\TestCase;

/**
 * Links curtos no Pague pelo uso: cada link criado e cada final personalizado, por mês, na mesma fatura. As contas usam o final a R$ 5,00, que
 * sozinho chega ao mínimo da fatura; o preço de catálogo é R$ 1,50 (test_a_table_without_the_link_prices_gets_the_default_ones).
 */
class ShortUrlBillingTest extends TestCase
{
    use BillsByUsage, MakesShortLinks;

    protected const URL = 'https://www.exemplo.com.br/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageBilling();
        $this->linksOn();
        UsagePrice::query()->update(['custom_link_price' => 5]);
    }

    /** Uma fatura já paga tira o teto da conta nova. */
    protected function trusted(User $user): User
    {
        UsageInvoice::create(['account_id' => $user->account_id, 'kind' => 'usage', 'month' => '2026-11-01', 'envelopes' => 1, 'free' => 0, 'lines' => [], 'amount' => 5, 'carried' => 0, 'total' => 5, 'status' => 'paid', 'closed_at' => now()]);

        return $user;
    }

    protected function renew(string $brasilia): void
    {
        $this->at($brasilia);
        $this->schedule(['links:renew']);
    }

    /** @return array<string, mixed> */
    protected function numbers(UsageInvoice $i): array
    {
        return ['envelopes' => $i->envelopes, 'extras' => $i->extras, 'amount' => (float) $i->amount, 'carried' => (float) $i->carried, 'total' => (float) $i->total, 'status' => $i->status];
    }

    // ---------------------------------------------------------------- fatura

    public function test_links_and_endings_go_in_the_same_invoice_as_the_envelopes(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14); // 5 grátis e 9 a R$ 1,99
        foreach (range(1, 12) as $i) {
            $this->short($user);
        }
        $this->short($user, ending: 'loja-um');
        $this->short($user, ending: 'loja-dois');

        $estimate = app(UsageBilling::class)->estimate($user->account->fresh());
        $extras = [['key' => 'link', 'quantity' => 12, 'price' => 0.1, 'amount' => 1.2], ['key' => 'custom', 'quantity' => 2, 'price' => 5, 'amount' => 10]];
        $this->assertEquals([$extras, 29.11], [$estimate['extras'], $estimate['amount']]);
        $this->assertSame(0, ShortUrlRecord::where('charged', false)->count(), 'o final não paga também o preço do link');

        $this->firstDay();
        $invoice = $this->invoice($user);
        $this->assertEquals(['envelopes' => 14, 'extras' => $extras, 'amount' => 29.11, 'carried' => 0, 'total' => 29.11, 'status' => 'paid'], $this->numbers($invoice));
        $this->assertSame([14, 14], [$invoice->records()->count(), $invoice->linkRecords()->count()]);
        $this->assertSame([29.11, 'Pague pelo uso: envelopes e links curtos de dezembro de 2026'], [$this->asaas->received(), Payment::sole()->description]);
        $this->assertSame(0, UserNotification::where('type', 'platform.usage')->count(), 'a soma confere: nada para a equipe olhar');

        // Repetir as rotinas não cobra de novo, e a fatura fechada não muda.
        $this->tick();
        $this->assertSame([29.11, 1], [$this->asaas->received(), UsageInvoice::count()]);
        $this->expectExceptionMessage('Fatura fechada não muda.');
        $invoice->refresh()->update(['extras' => []]);
    }

    public function test_a_month_with_only_links_closes_and_a_small_one_waits_for_the_next(): void
    {
        $user = $this->onUsage();
        $this->short($user);
        $this->short($user);
        $this->firstDay();
        $this->assertEquals(['envelopes' => 0, 'extras' => [['key' => 'link', 'quantity' => 2, 'price' => 0.1, 'amount' => 0.2]], 'amount' => 0.2, 'carried' => 0, 'total' => 0.2, 'status' => 'carried'], $this->numbers($this->invoice($user)));
        $this->assertSame(0, Payment::count(), 'abaixo de R$ 5,00, nada é cobrado');

        $this->short($user, ending: 'minha-loja');
        $this->firstDay('2027-02-01');
        $this->assertEquals(['envelopes' => 0, 'extras' => [['key' => 'custom', 'quantity' => 1, 'price' => 5, 'amount' => 5]], 'amount' => 5, 'carried' => 0.2, 'total' => 5.2, 'status' => 'paid'], $this->numbers($this->invoice($user)));
        $this->assertSame([5.2, 'Pague pelo uso: links curtos de janeiro de 2027'], [$this->asaas->received(), Payment::sole()->description]);
    }

    public function test_a_plan_with_a_monthly_fee_never_pays_for_links(): void
    {
        $user = $this->customer('Team');
        $user->account->plan->update(['max_short_links_month' => 5, 'max_custom_links' => 1]);
        $this->short($user);
        $this->short($user, ending: 'minha-loja');
        $this->renew('2027-01-01 00:10');
        $this->tick();
        $this->assertSame([0, 0, 2], [UsageInvoice::count(), ShortUrlRecord::where('charged', true)->count(), ShortUrlRecord::count()]);
        $this->assertSame([], app(UsageBilling::class)->estimate($user->account)['extras']);
    }

    // ---------------------------------------------------------------- final personalizado, mês a mês

    public function test_an_ending_is_charged_every_month_once_until_it_is_deleted(): void
    {
        $user = $this->onUsage();
        $link = $this->short($user, ending: 'minha-loja');
        $months = fn () => ShortUrlRecord::where('kind', 'custom')->orderBy('month')->get()->map(fn ($r) => $r->month->toDateString())->all();
        // A rotina roda todo dia: no mês da criação, ele já está na conta.
        $this->renew('2026-12-11 00:10');
        $this->assertSame(['2026-12-01'], $months(), 'criado no meio do mês, paga o mês inteiro uma vez');

        $this->renew('2027-01-01 00:10');
        $this->renew('2027-01-01 00:11');
        $this->renew('2027-01-02 00:10');
        $this->assertSame(['2026-12-01', '2027-01-01'], $months());

        // Excluído em janeiro: janeiro continua na fatura, e fevereiro não entra.
        $this->at('2027-01-20 10:00');
        app(ShortUrls::class)->delete($link);
        $this->renew('2027-02-01 00:10');
        $this->tick();
        $this->assertSame(['2026-12-01', '2027-01-01'], $months());
        $this->assertSame(2, UsageInvoice::where('account_id', $user->account_id)->get()->sum(fn ($i) => $i->extras[0]['quantity']));
        $this->renew('2027-03-01 00:10');
        $this->assertCount(2, $months());
    }

    /** O servidor parado no dia 1º: a rotina do dia seguinte ainda põe o mês na conta. */
    public function test_a_missed_first_day_is_made_up_the_next_day(): void
    {
        $this->short($this->onUsage(), ending: 'minha-loja');
        $this->renew('2027-01-03 00:10');
        $this->assertSame(1, ShortUrlRecord::whereDate('month', '2027-01-01')->count());
    }

    public function test_the_same_ending_deleted_and_created_again_in_the_month_is_charged_once(): void
    {
        $user = $this->onUsage();
        app(ShortUrls::class)->delete($this->short($user, ending: 'minha-loja'));
        $this->short($user, ending: 'minha-loja');
        $this->assertSame(1, ShortUrlRecord::where('kind', 'custom')->count());
        $this->assertEquals(5, app(UsageBilling::class)->estimate($user->account)['amount']);
    }

    /** O final que veio de outro plano já estava pago pela mensalidade: só entra na conta no dia 1º seguinte. */
    public function test_an_ending_from_another_plan_only_starts_to_be_charged_on_the_next_first(): void
    {
        $user = $this->customer('Starter');
        $user->account->plan->update(['max_short_links_month' => 2, 'max_custom_links' => 1]);
        $this->short($user, ending: 'de-antes');
        $this->at('2026-12-15 10:00');
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->activate($user->account->fresh(), $user);
        $this->short($user, ending: 'de-agora');

        $this->renew('2026-12-16 00:10');
        $this->assertSame([ShortUrls::hash('de-agora')], ShortUrlRecord::where('charged', true)->pluck('code_hash')->all());
        $this->renew('2027-01-01 00:10');
        $this->assertSame(2, ShortUrlRecord::where('charged', true)->whereDate('month', '2027-01-01')->count());
        foreach (['de-antes', 'de-agora'] as $ending) {
            $this->visit($ending)->assertRedirect();
        }
    }

    public function test_without_payment_the_endings_stop_opening_and_being_charged_and_come_back(): void
    {
        $user = $this->trusted($this->onUsage());
        $common = $this->short($user);
        $custom = $this->short($user, ending: 'minha-loja');
        $at = now()->startOfSecond();
        $user->account->fresh()->update(['status' => 'suspended', 'suspended_at' => $at, 'settings' => ['suspended_for_overdue' => $at->toIso8601String()] + $user->account->fresh()->settings]);
        if (! $user->account->fresh()->pausedForDebt()) {
            $user->account->fresh()->suspendAwaitingPlan('usage');
        }

        $this->visit($common)->assertRedirect();
        $this->visit($custom)->assertNotFound()->assertInertia(fn ($p) => $p->where('reason', 'paused'));
        $this->renew('2027-01-01 00:10');
        $this->assertSame(0, ShortUrlRecord::whereDate('month', '2027-01-01')->count(), 'parado, não é cobrado');
        $this->actingAs($user->fresh())->get(route('links.index'))->assertInertia(fn ($p) => $p->where('links.data.0.situation', 'paused'));

        $settings = $user->account->fresh()->settings;
        unset($settings['awaiting_plan'], $settings['suspended_for_overdue']);
        $user->account->fresh()->update(['status' => 'active', 'suspended_at' => null, 'settings' => $settings]);
        $this->visit($custom)->assertRedirect();
        $this->renew('2027-01-10 00:10');
        $this->assertSame(1, ShortUrlRecord::whereDate('month', '2027-01-01')->count());
    }

    /** Bloqueado ou com a funcionalidade desligada para a conta, o final não é cobrado. */
    public function test_a_blocked_ending_and_an_account_without_the_feature_are_not_charged(): void
    {
        $user = $this->onUsage();
        $blocked = $this->short($user, ending: 'bloqueado');
        $this->short($user, ending: 'normal');
        app(ShortUrls::class)->block($blocked, ShortUrl::TEAM);
        $this->renew('2027-01-01 00:10');
        $this->assertSame([ShortUrls::hash('normal')], ShortUrlRecord::whereDate('month', '2027-01-01')->pluck('code_hash')->all());
        $this->linksOn(false);
        $this->renew('2027-02-01 00:10');
        $this->assertSame(0, ShortUrlRecord::whereDate('month', '2027-02-01')->count());
    }

    // ---------------------------------------------------------------- confirmar o preço, teto e telas

    public function test_the_ending_is_only_created_with_the_price_the_person_confirmed(): void
    {
        $user = $this->onUsage();
        $post = fn (array $more) => $this->actingAs($user->fresh())->post(route('links.store'), ['url' => self::URL] + $more);
        $post(['ending' => 'minha-loja'])->assertSessionHasErrors(['ending' => 'O final personalizado custa R$ 5,00 por mês. Confirme para criar.']);
        $post(['ending' => 'minha-loja', 'price' => 4])->assertSessionHasErrors('ending');
        $this->assertSame(0, ShortUrl::count());
        $post(['ending' => 'minha-loja', 'price' => 5])->assertSessionHasNoErrors();
        $post([])->assertSessionHasNoErrors();
        $this->get(route('links.index'))->assertInertia(fn ($p) => $p->where('standing.prices', ['link' => 0.1, 'custom' => 5])->where('standing.links', ['used' => 1, 'limit' => null])->where('standing.custom', ['used' => 1, 'limit' => null])->where('standing.cap', 100));
    }

    public function test_a_new_account_has_a_ceiling_until_the_first_paid_invoice(): void
    {
        $user = $this->onUsage();
        Setting::put('usage.new_account_link_cap', 2);
        $this->short($user);
        $this->short($user, ending: 'minha-loja');
        foreach ([null, 'outra-loja'] as $ending) {
            try {
                $this->short($user, ending: $ending);
                $this->fail('devia parar no teto');
            } catch (ValidationException $e) {
                $this->assertStringContainsString('Até a primeira fatura paga, a conta cria 2 links curtos por mês', $e->getMessage());
            }
        }
        $this->trusted($user);
        $this->short($user);
        // O limite próprio, posto pela equipe, vale no lugar do teto e do "sem limite".
        $user->account->fresh()->update(['custom_limits' => ['max_short_links_month' => 2]]);
        $this->expectExceptionMessage('Os 2 links curtos deste mês já foram.');
        $this->short($user);
    }

    public function test_the_screens_show_the_links_only_to_who_has_them(): void
    {
        $user = $this->onUsage();
        $this->short($user);
        $this->short($user, ending: 'minha-loja');
        $account = $user->account->fresh();
        $page = app(UsageScreens::class)->page($account);
        $this->assertEquals([0.1, 5], [$page['price']['link'], $page['price']['custom_link']]);
        $this->assertSame(['link', 'custom'], array_column($page['current']['extras'], 'key'));
        $this->assertNull($page['links_after'], 'no Starter, um final cabe');
        $this->assertNull(app(UsageScreens::class)->cheaper($account), 'só envelopes entram na comparação com os planos');
        $row = app(UsageOverview::class)->page(new Request(['usage_view' => 'accounts']))['accounts'][0];
        $this->assertEquals([0, 5.1, 2], [$row['envelopes'], $row['amount'], count($row['extras'])]);
        $this->at('2026-12-30 10:00');
        $this->assertEquals(['closing', 5.1], [($b = app(UsageScreens::class)->banner($account))['kind'], $b['usage']['amount']], 'também no mês só com links');

        $this->linksOn(false);
        $page = app(UsageScreens::class)->page($this->onUsage()->account->fresh());
        $this->assertSame([null, null, []], [$page['price']['link'], $page['price']['custom_link'], $page['current']['extras']]);
    }

    // ---------------------------------------------------------------- sair, excluir e preços

    public function test_leaving_says_what_happens_to_the_endings_and_the_month_is_still_charged(): void
    {
        $user = $this->onUsage();
        $this->plans['Starter']->update(['max_short_links_month' => 2, 'max_custom_links' => 1]);
        foreach (['um-final', 'dois-final'] as $ending) {
            $this->short($user, ending: $ending);
        }
        $sentence = 'Dos seus 2 finais personalizados de link curto, só o mais antigo continua abrindo. Os outros ficam pausados.';
        $this->actingAs($user->fresh())->get(route('settings.plan'))->assertInertia(fn ($p) => $p->where('usageBilling.links_after', $sentence)->where('links.custom.used', 2));
        Mail::fake();
        $this->assertSame('Starter', app(UsagePlan::class)->leave($user->account->fresh(), $user)?->name);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => str_contains($m->render(), $sentence) && str_contains($m->render(), 'O que já foi usado, R$ 10,00 até agora'));
        $this->visit('um-final')->assertRedirect();
        $this->visit('dois-final')->assertNotFound();

        $this->firstDay();
        $this->assertEquals([10.0, 'paid'], [(float) $this->invoice($user)->total, $this->invoice($user)->status]);
        $this->renew('2027-01-02 00:10');
        $this->assertSame(0, ShortUrlRecord::whereDate('month', '2027-01-01')->count());
    }

    public function test_the_links_not_charged_yet_count_when_the_account_is_deleted(): void
    {
        $user = $this->onUsage();
        $this->short($user, ending: 'minha-loja');
        $account = $user->account->fresh();
        try {
            app(Erasure::class)->account($account);
            $this->fail('devia pedir para cobrar ou dispensar');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Ela tem R$ 5,00 de uso ainda não cobrado', $e->errors()['usage'][0]);
        }
        // Cobrar já: o fechamento antecipado leva os links, e o que sobra é nada.
        app(UsageClosing::class)->account($account->id, UsageBilling::monthOf(now()));
        $this->assertSame([], app(UsageBilling::class)->estimate($account)['extras']);
        app(Erasure::class)->account($account, forgiveUsage: true);
        $this->assertSame(0, DB::table('short_url_records')->count());
    }

    public function test_the_prices_of_the_links_change_like_the_others(): void
    {
        $user = $this->onUsage();
        $sa = User::factory()->superadmin()->create();
        $current = UsagePrice::sole();
        $data = ['starts_on' => '2027-02-01', 'free_envelopes' => 5, 'free_months' => 12, 'overage_price' => '1.99', 'minimum' => '5.00', 'tiers' => $current->tiers, 'link_price' => '0.10', 'custom_link_price' => '6.00'];
        $this->actingAs($sa)->get(route('superadmin.usage-prices.index'))->assertInertia(fn ($p) => $p->where('prices.0.link_price', 0.1)->where('prices.0.custom_link_price', 5)->where('newAccountLinkCap', 100));
        // Aumento só com 30 dias de aviso.
        $this->post(route('superadmin.usage-prices.store'), ['starts_on' => '2027-01-01'] + $data)->assertSessionHasErrors('starts_on');
        $this->post(route('superadmin.usage-prices.store'), ['link_price' => '0'] + $data)->assertSessionHasErrors('link_price');
        Mail::fake();
        $this->post(route('superadmin.usage-prices.store'), $data)->assertSessionHasNoErrors();
        $new = UsagePrice::whereDate('starts_on', '2027-02-01')->sole();
        $this->assertTrue($new->dearerThan($current, 'usage'));
        $this->assertFalse($new->dearerThan($current, 'overage'), 'quem só tem o excedente não é avisado');
        $this->work();
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => str_contains($html = $m->render(), 'Final personalizado, por mês') && str_contains($html, 'R$ 6,00') && $m->hasTo($user->email));
        AnnounceUsagePrices::dispatch($new->id);
        $this->work();
        Mail::assertQueuedCount(1);

        $this->actingAs($sa)->put(route('superadmin.usage-prices.cap'), ['cap' => 50, 'link_cap' => 30])->assertSessionHasNoErrors();
        $this->assertSame('30', Setting::get('usage.new_account_link_cap'));
        // Um pedido de uma tela aberta antes da mudança não apaga nada.
        $this->put(route('superadmin.usage-prices.cap'), ['cap' => 60])->assertSessionHasNoErrors();
        $this->assertSame('30', Setting::get('usage.new_account_link_cap'));

        // Fevereiro cobra pelo preço novo.
        $this->short($user, ending: 'minha-loja');
        $this->renew('2027-02-01 00:10');
        $this->assertEquals(6, app(UsageBilling::class)->estimate($user->account->fresh())['extras'][0]['price']);
    }

    /** O preço da tabela de sempre, para quem cria uma sem dizer o dos links (uma tela aberta antes). */
    public function test_a_table_without_the_link_prices_gets_the_default_ones(): void
    {
        $price = UsagePrice::create(['starts_on' => '2027-03-01', 'free_envelopes' => 0, 'free_months' => 0, 'tiers' => [['up_to' => null, 'price' => '1.00']], 'overage_price' => 1, 'minimum' => 5]);
        $this->assertSame(['0.10', '1.50'], [$price->link_price, $price->custom_link_price]);
        $this->assertSame(['0.10', '1.50'], [$price->fresh()->link_price, $price->fresh()->custom_link_price]);
        $this->assertSame([], $price->extras(0, 0));
        $this->assertNull(Plan::where('usage_based', true)->sole()->max_short_links_month);
    }
}
