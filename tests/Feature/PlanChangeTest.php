<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\PlanCancellation;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BillsWithAsaas;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * Trocar de plano: o maior começa ao pagar, com o aviso de que os dias já pagos do atual não são descontados; o menor começa no
 * próximo vencimento, sem pagar nada agora.
 */
class PlanChangeTest extends TestCase
{
    use BillsWithAsaas;

    protected User $admin;

    protected Subscription $sub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->admin = $this->customer();
        $this->sub = $this->contract($this->admin, 'Business', 'credit_card'); // 22/12/2026
        $this->nextDay(3);
    }

    protected function change(string $plan): TestResponse
    {
        return $this->actingAs($this->admin->fresh())->post(route('settings.plan.change'), ['plan_id' => $this->plans[$plan]->id]);
    }

    /** @return array<string, mixed> */
    protected function page(string $url = ''): array
    {
        return $this->actingAs($this->admin->fresh())->get($url ?: route('settings.plan'))->assertOk()->viewData('page')['props'];
    }

    protected function planName(): string
    {
        return $this->admin->account->fresh()->plan->name;
    }

    public function test_a_smaller_plan_starts_at_the_next_due_date_without_paying_now(): void
    {
        $price = $this->plans['Team']->effectivePrice();
        $props = $this->page();
        $this->assertSame(['2027-01-22', $price], [$props['change']['on'], ((array) $props['change']['plans'])[$this->plans['Team']->id]]);
        $this->assertArrayNotHasKey($this->plans['Corporate']->id, (array) $props['change']['plans']);
        // A página de pagamento não cobra: leva à confirmação. Nem o pedido feito por fora dela.
        $this->get(route('settings.plan.payment', ['plano' => $this->plans['Team']->id]))->assertRedirect(route('settings.plan', ['plano' => $this->plans['Team']->id, 'mudar' => 1]));
        $this->order($this->admin, 'Team')->assertStatus(422)->assertJsonPath('message', 'O plano Team é menor que o seu: ele começa no próximo vencimento, sem pagar nada agora. Escolha-o em Plano e cobrança para confirmar.');

        $received = $this->asaas->received();
        $this->change('Team')->assertSessionHas('success', 'Mudança marcada: o plano Team começa em 22/01/2027. Até lá, você continua com o Business.');
        $this->deliver();
        $this->assertSame(['Business', $received], [$this->planName(), $this->asaas->received()], 'nada foi cobrado, e o plano pago continua');
        $this->assertSame('Team', $this->page()['scheduled']['plan']);
        $next = Payment::where('subscription_id', $this->sub->id)->whereDate('due_date', '2027-01-22')->sole();
        $this->assertSame([$price, $price], [(float) $next->value, (float) $this->asaas->payments[$next->asaas_payment_id]['value']], 'a cobrança já gerada sai no preço novo');

        while (now()->toDateString() < '2027-01-21') {
            $this->nextDay();
        }
        $this->assertSame('Business', $this->planName());
        $this->nextDay();
        $this->assertSame('Team', $this->planName());
        $sub = $this->sub->fresh();
        $this->assertSame(['active', $this->plans['Team']->id, $price, null], [$sub->status, $sub->plan_id, $sub->effectiveValue(), $sub->next_plan_id]);
        $this->assertCount(1, $this->asaas->charging(), 'a mesma assinatura');
        $bell = UserNotification::where('user_id', $this->admin->id)->where('type', 'billing.plan_activated')->latest('id')->first();
        $this->assertSame(['Plano Team ativado', 'A mudança que a conta marcou começou hoje, com os limites do novo plano.'], [($p = NotificationCatalog::present($bell))['title'], $p['body']]);
        // As mensalidades seguintes também.
        $this->nextDay(25);
        $this->assertSame([$price], Payment::where('subscription_id', $this->sub->id)->whereDate('due_date', '>', '2027-01-22')->pluck('value')->map(fn ($v) => (float) $v)->unique()->values()->all());
    }

    public function test_the_change_can_be_undone_until_it_starts(): void
    {
        $price = $this->plans['Business']->effectivePrice();
        $this->change('Team')->assertSessionHas('success');
        $this->post(route('settings.plan.keep'))->assertSessionHas('success', 'Você continua no plano Business, como antes.');
        $this->deliver();
        $this->assertSame([null, [$price]], [$this->page()['scheduled'], Payment::where('subscription_id', $this->sub->id)->pluck('value')->map(fn ($v) => (float) $v)->unique()->values()->all()]);
        while (now()->toDateString() < '2027-01-23') {
            $this->nextDay();
        }
        $this->assertSame('Business', $this->planName());
        $this->post(route('settings.plan.keep'))->assertSessionHas('error', 'Não há uma mudança de plano marcada.');
    }

    public function test_a_bigger_plan_starts_on_payment_and_the_page_says_what_happens_to_the_paid_days(): void
    {
        $this->assertSame('2027-01-22', $this->page(route('settings.plan.payment', ['plano' => $this->plans['Corporate']->id]))['paidUntil']);
        $this->change('Corporate')->assertSessionHas('error', 'Esta mudança não está mais disponível. Recarregue a página e confira o seu plano.');
        // Com o plano menor marcado, contratar o maior vale na hora, e a mudança se perde com a assinatura anterior.
        $this->change('Team')->assertSessionHas('success');
        $this->contract($this->admin, 'Corporate');
        while (now()->toDateString() < '2027-01-23') {
            $this->nextDay();
        }
        $this->assertSame('Corporate', $this->planName());

        // Quem está no gratuito não tem dias pagos, e escolhe qualquer plano na página de pagamento.
        $free = $this->customer();
        $props = $this->actingAs($free->fresh())->get(route('settings.plan.payment', ['plano' => $this->plans['Team']->id]))->assertOk()->viewData('page')['props'];
        $this->assertNull($props['paidUntil']);
        $this->assertNull($this->actingAs($free->fresh())->get(route('settings.plan'))->viewData('page')['props']['change']);
    }

    public function test_without_an_answer_nothing_changes_and_a_lost_answer_counts(): void
    {
        $this->asaas->fail['PUT /subscriptions/{id}'] = FakeAsaas::DOWN;
        $this->change('Team')->assertSessionHas('error', 'Não foi possível mudar o plano agora. Nada foi alterado: tente de novo em alguns minutos.');
        $this->assertNull($this->sub->fresh()->next_plan_id);

        $this->asaas->fail['PUT /subscriptions/{id}'] = FakeAsaas::LOST;
        $this->change('Team')->assertSessionHas('success');
        $this->assertSame($this->plans['Team']->id, $this->sub->fresh()->next_plan_id);
    }

    public function test_canceling_the_plan_drops_the_change_and_undoing_brings_the_old_price_back(): void
    {
        $price = $this->plans['Business']->effectivePrice();
        $this->change('Team')->assertSessionHas('success');
        $this->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->assertNull($this->sub->fresh()->next_plan_id);
        $this->post(route('settings.plan.resume'))->assertSessionHas('success');
        $this->deliver();
        $this->assertSame($price, (float) $this->asaas->subscriptions[$this->sub->fresh()->asaas_subscription_id]['value']);
        $this->assertSame([], array_filter($this->asaas->open(), fn ($id) => (float) $this->asaas->payments[$id]['value'] !== $price));
    }

    /** O Asaas gera cada mensalidade 40 dias antes: perto do vencimento há duas em aberto, e o período pago vai só até a primeira. */
    public function test_the_paid_period_ends_at_the_first_open_fee(): void
    {
        while (now()->toDateString() < '2027-01-15') {
            $this->nextDay();
        }
        $this->assertSame(['2027-01-22', '2027-02-22'], Payment::where('subscription_id', $this->sub->id)->where('status', 'pending')->orderBy('due_date')->get()->map(fn ($p) => $p->due_date->toDateString())->all());
        $this->assertSame('2027-01-22', PlanCancellation::endsAt($this->sub->fresh()));
        $props = $this->page();
        $this->assertSame(['2027-01-22', '2027-01-22'], [$props['subscription']['next_due_date'], $props['cancellation']['ends_at']]);
    }
}
