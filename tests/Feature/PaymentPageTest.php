<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Support\SupportToolDenied;
use App\Services\Support\SupportTools;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BillsWithAsaas;
use Tests\TestCase;

/** A página de pagamento cobra o que mostra, diz a data certa da renovação e abre o pedido que já foi feito. */
class PaymentPageTest extends TestCase
{
    use BillsWithAsaas;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->admin = $this->customer();
    }

    /** O que a página de pagamento recebe. @return array<string, mixed> */
    protected function page(array $query = []): array
    {
        return $this->actingAs($this->admin->fresh())->get(route('settings.plan.payment', $query))->assertOk()->viewData('page')['props'];
    }

    // ---------------------------------------------------------------- quem paga

    /** O CNPJ emitido desde julho de 2026 pode ter letras. */
    public function test_a_company_whose_number_has_letters_contracts_a_plan(): void
    {
        $this->admin->account->update(['document' => null]);
        $this->assertFalse($this->page(['plano' => $this->plans['Team']->id])['account']['has_document']);
        $this->order($this->admin, 'Team', 'pix', ['document' => '12.ABC.345/01DE-34'])->assertStatus(422)->assertJsonPath('errors.document.0', 'CNPJ inválido. Confira os números.');

        $this->order($this->admin, 'Team', 'credit_card', ['document' => '12.abc.345/01de-35', 'holder_document' => '12.ABC.345/01DE-35'])->assertOk()->assertJsonPath('order.state', 'paid');
        $this->assertSame('12.ABC.345/01DE-35', $this->admin->account->fresh()->document);
        $this->assertSame('12ABC34501DE35', end($this->asaas->customers)['cpfCnpj']);
        Http::assertSent(fn (Request $r) => ($r['creditCardHolderInfo']['cpfCnpj'] ?? null) === '12ABC34501DE35');
        $this->assertTrue($this->page(['plano' => $this->plans['Business']->id])['account']['has_document']);
    }

    // ---------------------------------------------------------------- o valor

    public function test_the_charge_is_never_different_from_the_value_on_the_page(): void
    {
        $team = $this->plans['Team'];
        $shown = $this->page(['plano' => $team->id])['offer']['monthly']['price'];
        $this->assertEquals(29.9, $shown);
        $team->update(['price' => 39.9]);

        foreach (['credit_card', 'pix'] as $method) {
            $this->order($this->admin, 'Team', $method, ['total' => $shown])->assertStatus(422)
                ->assertJsonPath('errors.total.0', 'O preço deste plano mudou para R$ 39,90. Confira e confirme de novo.');
        }
        $this->assertSame([[], 0], [$this->asaas->subscriptions, Subscription::count()], 'nada foi criado nem cobrado');

        // Com os valores recarregados, a pessoa confirma o novo.
        $this->order($this->admin, 'Team', 'credit_card', ['total' => $this->page(['plano' => $team->id])['offer']['monthly']['price']])->assertOk()->assertJsonPath('order.state', 'paid');
        $this->assertSame(39.9, $this->asaas->received());
    }

    public function test_the_value_with_the_coupon_is_the_one_confirmed(): void
    {
        Coupon::create(['code' => 'VERAO10', 'discount_pct' => 10, 'active' => true]);
        $team = $this->plans['Team'];
        $quote = fn () => $this->actingAs($this->admin->fresh())->postJson(route('settings.plan.coupon'), ['code' => 'VERAO10', 'plan_id' => $team->id])->assertOk()->json('coupon.value');
        $shown = $quote();
        $team->update(['price' => 39.9]);

        $this->order($this->admin, 'Team', 'pix', ['coupon' => 'VERAO10', 'total' => $shown])->assertStatus(422)
            ->assertJsonPath('errors.total.0', 'O preço deste plano mudou para R$ 35,91 com o cupom. Confira e confirme de novo.');
        $this->order($this->admin, 'Team', 'pix', ['coupon' => 'VERAO10', 'total' => $quote()])->assertOk()->assertJsonPath('order.value', 35.91);
    }

    public function test_the_assistant_shows_the_new_price_before_ordering(): void
    {
        $tools = app(SupportTools::class);
        $call = fn (string $message) => $tools->run('odsign_alterar_plano', $this->admin->fresh(), ['plano_id' => (string) $this->plans['Team']->id, 'forma_de_pagamento' => 'pix'], 'conversa-1', $message);
        $confirm = fn (string $message) => $tools->run('odsign_confirmar', $this->admin->fresh(), [], 'conversa-1', $message);
        $first = $call('m1');
        $this->assertStringContainsString('29,90', $first['previa']['valor']);
        $this->plans['Team']->update(['price' => 39.9]);

        try {
            $confirm('m2');
            $this->fail('o preço mudou depois da prévia');
        } catch (SupportToolDenied $e) {
            $this->assertStringContainsString('mudou nesse meio tempo', $e->getMessage());
        }
        $this->assertSame(0, Subscription::count());
        $second = $call('m3');
        $this->assertStringContainsString('39,90', $second['previa']['valor']);
        $this->assertSame('R$ 39,90', $confirm('m4')['pedido']['valor']);
    }

    // ---------------------------------------------------------------- a renovação

    public function test_the_renewal_date_on_the_page_is_the_one_charged(): void
    {
        $expected = [
            'Team' => ['credit_card' => '2027-02-28', 'pix' => '2027-02-28', 'boleto' => '2027-03-03'],
            'Team Anual' => ['credit_card' => '2028-01-31', 'pix' => '2028-01-31', 'boleto' => '2028-02-03'],
        ];
        Carbon::setTestNow('2027-01-31 15:00:00');
        foreach ($expected as $plan => $dates) {
            $renewals = $this->page(['plano' => $this->plans['Team']->id])['renewals'];
            $this->assertEquals($dates, $renewals[$this->plans[$plan]->id], $plan);
            foreach ($dates as $method => $date) {
                $admin = $this->customer();
                $sub = $this->contract($admin, $plan, $method);
                $this->assertSame($date, $sub->fresh()->next_due_date->toDateString(), $plan.' '.$method);
            }
        }
        // A cobrança seguinte do plano mensal sai mesmo nessa data.
        $this->nextDay(20);
        $next = Payment::where('status', 'pending')->orderBy('due_date')->get()->unique('subscription_id')->map(fn ($p) => $p->subscription->billing_type.' '.$p->due_date->toDateString())->values()->all();
        $this->assertEqualsCanonicalizing(['CREDIT_CARD 2027-02-28', 'PIX 2027-02-28', 'BOLETO 2027-03-03'], $next);
    }

    // ---------------------------------------------------------------- o CPF ou CNPJ da conta

    public function test_a_wrong_document_saved_long_ago_is_asked_again_on_the_page(): void
    {
        $this->admin->account->update(['document' => '123']);
        $account = $this->page(['plano' => $this->plans['Team']->id])['account'];
        $this->assertSame(['123', false], [$account['document'], $account['has_document']], 'o número guardado volta no campo, para corrigir');
        $this->order($this->admin, 'Team', 'pix')->assertJsonValidationErrors('document');

        $this->order($this->admin, 'Team', 'pix', ['document' => '11222333000181'])->assertOk();
        $this->assertSame('11.222.333/0001-81', $this->admin->account->fresh()->document);
        $this->assertSame(['11222333000181'], array_column($this->asaas->customers, 'cpfCnpj'));
        $this->assertTrue($this->page(['plano' => $this->plans['Team Anual']->id])['account']['has_document']);
    }

    // ---------------------------------------------------------------- pagar de outra forma

    /** O botão só aparece quando o servidor aceita a troca: antes, a cobrança no cartão ainda pode ser aprovada. */
    public function test_another_way_to_pay_is_offered_only_when_it_is_accepted(): void
    {
        $this->asaas->cardStatus = 'PENDING';
        $order = $this->order($this->admin, 'Team', 'credit_card')->assertOk()->assertJsonPath('order.state', 'processing')->json('order');
        foreach ([1 => false, 9 => false, 11 => true] as $minutes => $offered) {
            Carbon::setTestNow(Carbon::parse('2026-12-22 15:00:00')->addMinutes($minutes));
            $this->orderStatus($this->admin, $order['id'])->assertJsonPath('order.state', 'processing')->assertJsonPath('order.can_replace', $offered);
            $this->assertSame($offered ? 200 : 422, $this->order($this->admin, 'Team', 'pix')->getStatusCode(), "{$minutes} min");
        }
        $this->assertSame('canceled', Subscription::find($order['id'])->status);
        $this->assertTrue($this->page()['order']['can_replace'], 'o Pix em aberto dá lugar a outra forma na hora');
    }

    /** A página consulta a situação a cada poucos segundos: isso não gasta as tentativas de quem vai pagar de outra forma. */
    public function test_waiting_for_a_payment_does_not_use_up_the_attempts_to_pay(): void
    {
        $order = $this->order($this->admin, 'Team', 'pix')->assertOk()->json('order');
        for ($i = 0; $i < 20; $i++) {
            $this->orderStatus($this->admin, $order['id'])->assertOk();
        }
        $this->order($this->admin, 'Team', 'boleto')->assertOk()->assertJsonPath('order.method', 'boleto');
        // Cada um com o próprio limite, que continua valendo.
        $statuses = array_map(fn () => $this->order($this->admin, 'Team', 'x')->getStatusCode(), range(1, 10));
        $this->assertSame([422, 429], array_values(array_unique($statuses)));
    }

    // ---------------------------------------------------------------- Plano e cobrança

    /** O que Plano e cobrança recebe. @return array<string, mixed> */
    protected function planPage(): array
    {
        return $this->actingAs($this->admin->fresh())->get(route('settings.plan'))->assertOk()->viewData('page')['props'];
    }

    public function test_an_overdue_charge_shows_the_last_day_to_pay_before_the_sending_stops(): void
    {
        $this->contract($this->admin, 'Team', 'boleto');
        $this->assertNull($this->planPage()['overdue']);
        while (! ($overdue = $this->planPage()['overdue'])) {
            $this->nextDay();
        }
        $charge = Payment::where('status', 'overdue')->sole();
        $this->assertEquals(['count' => 1, 'value' => 29.9, 'due_date' => '2027-01-25', 'last_day' => '2027-02-01', 'paused' => false, 'invoice_url' => $charge->invoice_url], $overdue);

        // Até o último dia a conta envia; no seguinte, o envio para. O aviso sai 3 dias antes.
        Carbon::setTestNow('2027-01-30 03:00:00');
        $this->schedule(['billing:suspend-overdue']);
        Carbon::setTestNow('2027-02-01 12:00:00');
        $this->schedule(['billing:suspend-overdue']);
        $this->assertSame('active', $this->admin->account->fresh()->status);
        $this->assertEquals($overdue, $this->planPage()['overdue']);
        Carbon::setTestNow('2027-02-02 03:00:00');
        $this->schedule(['billing:suspend-overdue']);
        $this->assertSame('suspended', $this->admin->account->fresh()->status);
        $this->assertTrue($this->planPage()['overdue']['paused']);
    }

    public function test_with_the_suspension_off_the_overdue_charge_has_no_last_day(): void
    {
        config(['services.asaas.overdue_days' => 0]);
        $sub = $this->contract($this->admin, 'Team');
        foreach ([[40, 'overdue', 29.9], [10, 'overdue', 29.9], [70, 'canceled', 29.9]] as [$days, $status, $value]) {
            Payment::create(['account_id' => $sub->account_id, 'subscription_id' => $sub->id, 'asaas_payment_id' => 'pay_x'.$days, 'value' => $value, 'status' => $status, 'due_date' => Carbon::now()->subDays($days)->toDateString(), 'invoice_url' => 'https://asaas.test/i/pay_x'.$days]);
        }
        $overdue = $this->planPage()['overdue'];
        $this->assertSame([2, '2026-11-12', null, 'https://asaas.test/i/pay_x40'], [$overdue['count'], $overdue['due_date'], $overdue['last_day'], $overdue['invoice_url']], 'a mais antiga');
    }

    public function test_every_charge_can_be_seen(): void
    {
        $sub = $this->contract($this->admin, 'Team');
        for ($i = 1; $i <= 29; $i++) {
            Payment::create(['account_id' => $sub->account_id, 'subscription_id' => $sub->id, 'value' => 29.9, 'status' => 'received', 'due_date' => Carbon::now()->subMonths($i)->toDateString(), 'description' => "Mensalidade {$i}"]);
        }
        $payments = $this->planPage()['payments'];
        $this->assertCount(30, $payments);
        $this->assertSame('Mensalidade 29', end($payments)['description']);
    }

    // ---------------------------------------------------------------- plano que saiu de venda

    public function test_an_order_already_made_is_paid_after_the_plan_leaves_the_catalog(): void
    {
        foreach (['purchasable', 'is_public', 'active'] as $switch) {
            $this->admin = $this->customer();
            $team = $this->plans['Team'];
            $order = $this->order($this->admin, 'Team', 'pix')->assertOk()->json('order');
            $this->deliver();
            $team->update([$switch => false]);

            $page = $this->page();
            $this->assertSame([$order['id'], $order['pix']['payload'], false, 'Team', 29.9], [$page['order']['id'], $page['order']['pix']['payload'], $page['onSale'], $page['offer']['name'], $page['order']['value']], $switch);
            // Para quem ainda não pediu, o plano não está mais à venda.
            $this->actingAs($this->customer())->get(route('settings.plan.payment', ['plano' => $team->id]))->assertRedirect(route('settings.plan'));

            $this->asaas->pay(substr($order['pix']['payload'], 4));
            $this->orderStatus($this->admin, $order['id'])->assertJsonPath('order.state', 'paid');
            $this->assertSame('Team', $this->admin->account->fresh()->plan->name);
            $team->update([$switch => true]);
            $this->deliver();
        }
        $this->admin = $this->customer();
        $this->assertTrue($this->page(['plano' => $this->plans['Team']->id])['onSale']);
    }
}
