<?php

namespace Tests\Feature;

use App\Jobs\ChargeUsageInvoice;
use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\SavedCard;
use App\Models\Subscription;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\SavedCards;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageCharging;
use App\Services\Billing\UsageClosing;
use App\Services\Billing\UsagePlan;
use App\Services\EnvelopeService;
use App\Services\Erasure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BillsByUsage;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * Pague pelo uso e excedente, do dia 1º em diante: fechamento, cobrança no cartão guardado, recusa, falta de resposta, atraso, troca de
 * plano, cancelamento e exclusão da conta. O Asaas de mentira responde como o sandbox respondeu em 23/12/2026.
 */
class UsageInvoiceTest extends TestCase
{
    use BillsByUsage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageBilling();
    }

    // ---------------------------------------------------------------- ajudas

    /** @return list<string> */
    protected function team(): array
    {
        return UserNotification::where('type', 'platform.usage')->orderBy('id')->get()->map(fn (UserNotification $n) => $n->data['problem'])->all();
    }

    // ---------------------------------------------------------------- fechamento

    public function test_the_month_closes_on_the_first_and_the_card_is_charged_at_nine(): void
    {
        $user = $this->onUsage();
        $this->assertSame([0.0, 0], [$this->asaas->received(), Payment::count()], 'nada é cobrado ao ativar');
        $this->sends($user, 14);

        $this->at('2026-12-31 23:59');
        $this->tick();
        $this->assertSame(0, UsageInvoice::count());

        $this->at('2027-01-01 00:05');
        $this->tick();
        $invoice = $this->invoice($user);
        $this->assertSame(['usage', '2026-12-01', 14, 5, '17.91', '0.00', '17.91', 'open'],
            [$invoice->kind, $invoice->month->toDateString(), $invoice->envelopes, $invoice->free, $invoice->amount, $invoice->carried, $invoice->total, $invoice->status]);
        $this->assertSame(14, $invoice->records()->count());
        $this->assertSame([], $this->asaas->payments, 'a cobrança espera as 9h');

        $this->at('2027-01-01 08:59');
        $this->tick();
        $this->assertSame([], $this->asaas->payments);
        $this->at('2027-01-01 09:00');
        $this->tick();

        $invoice->refresh();
        $payment = $invoice->payment;
        $this->assertSame(['paid', 'received', 17.91], [$invoice->status, $payment->status, $this->asaas->received()]);
        $this->assertSame(['Pague pelo uso: envelopes de dezembro de 2026', '2027-01-01', null], [$payment->description, $payment->due_date->toDateString(), $payment->subscription_id]);
        $this->assertNull(UsageBilling::cap($user->account), 'a primeira fatura paga tira o teto');
        $this->assertSame([], $this->team());
    }

    public function test_closing_and_charging_again_never_charges_twice(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 30);
        $this->at('2027-01-01 09:00');
        $this->schedule(['billing:usage-close', 'billing:usage-close', 'billing:usage-charge', 'billing:usage-charge']);
        $id = $this->invoice($user)->id;
        dispatch(new ChargeUsageInvoice($id));
        $this->deliver();
        $this->assertSame(UsageCharging::PAID, app(UsageCharging::class)->attempt($id, now: true));
        $this->firstDay('2027-01-02');

        $this->assertSame([1, 1, 1], [UsageInvoice::count(), Payment::count(), $this->asaas->count('POST /payments/{id}/payWithCreditCard')]);
        // 5 grátis, 10 a 1,99 e 15 a 1,69.
        $this->assertSame(45.25, $this->asaas->received());
    }

    public function test_two_attempts_at_the_same_time_only_one_goes(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->at('2027-01-01 09:00');
        $this->schedule(['billing:usage-close']);
        $id = $this->invoice($user)->id;
        $other = Cache::lock('usage-charge:'.$id, 60);
        $other->get();
        $this->assertSame(UsageCharging::WAITING, app(UsageCharging::class)->attempt($id, now: true));
        $this->assertSame([], $this->asaas->payments);
        $other->release();
    }

    public function test_below_the_minimum_it_accumulates_and_without_sends_there_is_no_invoice(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 7);
        $this->firstDay();
        $first = $this->invoice($user);
        $this->assertSame(['3.98', 'carried', null], [$first->total, $first->status, $first->payment_id]);

        $this->firstDay('2027-02-01');
        $this->assertSame(1, UsageInvoice::count(), 'janeiro sem envios: nenhuma fatura');

        $this->sends($user, 6);
        $this->firstDay('2027-03-01');
        $second = $this->invoice($user);
        $this->assertSame(['1.99', '3.98', '5.97', 'paid'], [$second->amount, $second->carried, $second->total, $second->status]);
        $this->assertSame($second->id, $first->fresh()->carried_to_id);

        // O que foi para a outra não é cobrado de novo.
        $this->sends($user, 8);
        $this->firstDay('2027-04-01');
        $this->assertSame(['0.00', '5.97'], [$this->invoice($user)->carried, $this->invoice($user)->total]);
        $this->assertSame(11.94, $this->asaas->received());
    }

    public function test_only_free_envelopes_make_an_invoice_without_charge(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 5);
        $this->firstDay();
        $this->assertSame(['free', '0.00', []], [$this->invoice($user)->status, $this->invoice($user)->total, $this->asaas->payments]);
    }

    public function test_the_free_envelopes_end_one_year_after_the_signup(): void
    {
        $user = $this->onUsage();
        $user->account->forceFill(['created_at' => '2026-01-20 12:00:00'])->save();
        $this->at('2027-01-31 12:00');
        $this->sends($user, 10);
        $this->firstDay('2027-02-01');
        $this->assertSame([5, '9.95'], [$this->invoice($user)->free, $this->invoice($user)->total], 'o mês em que o ano termina ainda é grátis');

        $this->sends($user, 10);
        $this->firstDay('2027-03-01');
        $this->assertSame([0, '19.90'], [$this->invoice($user)->free, $this->invoice($user)->total]);
    }

    public function test_an_envelope_recorded_after_the_closing_goes_to_the_next_invoice(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->firstDay();
        UsageRecord::create(['account_id' => $user->account_id, 'envelope_id' => (string) Str::uuid(), 'kind' => 'usage', 'month' => '2026-12-01', 'sent_at' => '2027-01-01 02:59:59']);
        $this->at('2027-01-05 10:00');
        $this->tick();
        $this->assertSame([1, 14], [UsageInvoice::count(), $this->invoice($user)->envelopes], 'a fatura fechada não muda');

        $this->firstDay('2027-02-01');
        $this->assertSame([2, 1], [UsageInvoice::count(), $this->invoice($user)->envelopes]);
        $this->assertSame(0, UsageRecord::whereNull('usage_invoice_id')->count());
    }

    public function test_a_closed_invoice_never_changes_when_prices_do(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->at('2027-01-01 00:05');
        $this->tick();
        UsagePrice::query()->update(['tiers' => json_encode([['up_to' => null, 'price' => '9.99']])]);
        $this->at('2027-01-01 09:00');
        $this->tick();
        $this->assertSame(17.91, $this->asaas->received());

        $this->expectException(\LogicException::class);
        $this->invoice($user)->update(['total' => 1]);
    }

    public function test_the_missed_first_day_closes_later_and_one_failure_does_not_hold_the_others(): void
    {
        User::factory()->superadmin()->create();
        [$a, $b] = [$this->onUsage(), $this->onUsage()];
        $this->sends($a, 14);
        $this->sends($b, 14);
        UsageInvoice::creating(fn (UsageInvoice $i) => (int) $i->account_id === (int) $a->account_id && now()->lt('2027-01-04') ? throw new \RuntimeException('banco') : null);
        $this->at('2027-01-03 00:05');
        $this->tick();
        $this->assertSame([$b->account_id], UsageInvoice::pluck('account_id')->all());
        $this->assertSame(14, UsageRecord::whereNull('usage_invoice_id')->count(), 'a que falhou fica inteira para depois');
        $this->assertSame(['close'], $this->team());

        $this->at('2027-01-04 00:05');
        $this->tick();
        $this->at('2027-01-04 09:00');
        $this->tick();
        $this->assertSame(35.82, $this->asaas->received());
    }

    public function test_the_closing_is_checked_against_the_envelopes_sent(): void
    {
        User::factory()->superadmin()->create();
        $user = $this->onUsage();
        $this->firstDay();
        $this->sends($user, 14);
        $this->envelopes($user, 15);
        $this->firstDay('2027-02-01');
        $this->assertSame(['mismatch'], $this->team());
        $this->assertSame(14, $this->invoice($user)->envelopes);
    }

    // ---------------------------------------------------------------- cobrança

    public function test_a_declined_card_opens_pix_and_is_tried_again_on_days_3_and_7(): void
    {
        Mail::fake();
        User::factory()->superadmin()->create();
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 3;
        $this->firstDay();

        $invoice = $this->invoice($user);
        $payment = $invoice->payment;
        $this->assertSame(['open', 'declined', 1, '2027-01-03 09:00'], [$invoice->status, $invoice->result, $invoice->attempts, $invoice->next_attempt_at->setTimezone('America/Sao_Paulo')->format('Y-m-d H:i')]);
        $this->assertSame(['UNDEFINED', 'UNDEFINED'], [$payment->billing_type, $this->asaas->payments[$payment->asaas_payment_id]['billingType']]);
        $this->assertSame('PIX-'.$payment->asaas_payment_id, app(BillingService::class)->pixFor($payment)['payload']);
        $this->assertContains('billing.usage_declined', $this->bell($user));
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => str_contains($m->envelope()->subject, 'cartão não foi aceito'));

        // Vencida desde o dia 2, a mesma cobrança segue aceitando o cartão e o Pix.
        $this->at('2027-01-02 09:00');
        $this->asaas->day();
        $this->tick();
        $this->assertSame('overdue', $payment->fresh()->status);
        $this->at('2027-01-03 09:00');
        $this->tick();
        $this->assertSame([2, '2027-01-07'], [$invoice->fresh()->attempts, $invoice->fresh()->next_attempt_at->toDateString()]);
        $this->at('2027-01-07 09:00');
        $this->tick();
        $this->assertSame([3, null, ['declined']], [$invoice->fresh()->attempts, $invoice->fresh()->next_attempt_at, $this->team()]);
        $this->at('2027-01-08 09:00');
        $this->tick();
        $this->assertSame([3, 1], [$this->asaas->count('POST /payments/{id}/payWithCreditCard'), count($this->asaas->payments)]);
        $this->assertSame('2027-01-01', $payment->fresh()->due_date->toDateString(), 'as tentativas não adiam o vencimento');

        // O Pix quita, e nada mais é tentado.
        $this->asaas->pay($payment->asaas_payment_id);
        $this->deliver();
        $this->assertSame(['paid', 17.91], [$invoice->fresh()->status, $this->asaas->received()]);
    }

    public function test_a_new_card_pays_the_open_invoice_at_once(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        $this->assertSame('open', $this->invoice($user)->status);

        $this->at('2027-01-01 10:00');
        $this->saveCard($user);
        $this->deliver();
        $this->assertSame(['paid', 17.91, 1], [$this->invoice($user)->status, $this->asaas->received(), SavedCard::count()]);
    }

    public function test_a_card_changed_before_nine_does_not_anticipate_the_charge(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->at('2027-01-01 00:05');
        $this->tick();
        $this->saveCard($user);
        $this->deliver();
        $this->assertSame([], $this->asaas->payments);
    }

    public function test_without_a_card_the_invoice_goes_out_with_pix(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        SavedCard::query()->delete();
        $this->firstDay();
        $invoice = $this->invoice($user);
        $this->assertSame(['open', 'no_card', 'UNDEFINED', 0], [$invoice->status, $invoice->result, $invoice->payment->billing_type, $this->asaas->count('POST /payments/{id}/payWithCreditCard')]);
    }

    public function test_a_lost_answer_is_checked_before_any_new_attempt(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->fail['POST /payments/{id}/payWithCreditCard'] = [FakeAsaas::LOST];
        $this->at('2027-01-01 09:00');
        $this->schedule(['billing:usage-close', 'billing:usage-charge']);
        // Paga lá, sem a resposta e sem o webhook.
        $this->work();
        $this->asaas->events = [];
        $invoice = $this->invoice($user);
        $this->assertSame(['open', 'sent'], [$invoice->status, $invoice->result]);
        $this->assertSame(UsageCharging::WAITING, app(UsageCharging::class)->attempt($invoice->id, now: true), 'a pessoa também espera');

        $this->at('2027-01-01 09:11');
        $this->schedule(['billing:usage-charge']);
        $this->work();
        $this->assertSame(['paid', 1, 17.91], [$invoice->fresh()->status, $this->asaas->count('POST /payments/{id}/payWithCreditCard'), $this->asaas->received()]);
    }

    public function test_errors_of_the_asaas_wait_longer_each_time_and_then_the_charge_goes_through(): void
    {
        User::factory()->superadmin()->create();
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->fail['POST /payments/{id}/payWithCreditCard'] = [500, FakeAsaas::DOWN, 502];
        $this->firstDay();
        $waits = [];
        for ($i = 0; $i < 3; $i++) {
            $next = $this->invoice($user)->next_attempt_at;
            $waits[] = (int) round(now()->diffInMinutes($next));
            Carbon::setTestNow($next);
            $this->tick();
        }
        $this->assertSame([10, 20, 40], $waits);
        $this->assertSame(['paid', 17.91, 1], [$this->invoice($user)->status, $this->asaas->received(), count($this->asaas->payments)]);
        $this->assertSame(['unanswered'], $this->team());
        $this->assertNotContains('billing.usage_declined', $this->bell($user), 'falta de resposta não é recusa');
    }

    public function test_a_charge_created_without_answer_is_found_instead_of_created_again(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->fail['POST /payments'] = [FakeAsaas::LOST];
        $this->at('2027-01-01 09:00');
        $this->schedule(['billing:usage-close', 'billing:usage-charge']);
        $this->work();
        $this->asaas->events = [];
        $this->assertSame([1, 0], [count($this->asaas->payments), $this->asaas->count('POST /payments/{id}/payWithCreditCard')]);

        $this->at('2027-01-01 09:15');
        $this->tick();
        $this->assertSame(['paid', 1, 1, 17.91], [$this->invoice($user)->status, count($this->asaas->payments), Payment::count(), $this->asaas->received()]);
    }

    public function test_with_the_asaas_down_the_whole_day_the_charge_goes_out_the_next_day(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->offline = true;
        $this->firstDay();
        foreach (['10:00', '14:00', '22:00'] as $hour) {
            $this->at("2027-01-01 {$hour}");
            $this->tick();
        }
        $this->asaas->offline = false;
        $this->at('2027-01-02 09:00');
        $this->tick();
        $payment = $this->invoice($user)->payment;
        $this->assertSame(['paid', '2027-01-02', 1, 17.91], [$this->invoice($user)->status, $payment->due_date->toDateString(), count($this->asaas->payments), $this->asaas->received()]);
    }

    public function test_the_webhook_that_arrives_before_the_answer_settles_the_invoice_once(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->during['POST /payments/{id}/payWithCreditCard'] = function () {
            $event = array_pop($this->asaas->events);
            app(BillingService::class)->handleWebhook($event);
        };
        $this->firstDay();
        $this->assertSame(['paid', 17.91], [$this->invoice($user)->status, $this->asaas->received()]);
        $this->assertSame(1, collect($this->bell($user))->filter(fn ($t) => $t === 'billing.payment_confirmed')->count());
    }

    public function test_refused_by_the_asaas_the_team_is_told_and_the_client_is_not(): void
    {
        User::factory()->superadmin()->create();
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->fail['POST /payments'] = [400];
        $this->firstDay();
        $this->assertSame([['refused'], false], [$this->team(), in_array('billing.usage_declined', $this->bell($user), true)]);

        $this->at('2027-01-01 15:01');
        $this->tick();
        $this->assertSame(['paid', 1], [$this->invoice($user)->status, Payment::count()]);
    }

    public function test_with_the_integration_off_the_invoice_waits(): void
    {
        User::factory()->superadmin()->create();
        $user = $this->onUsage();
        $this->sends($user, 14);
        config(['services.asaas.key' => null]);
        $this->firstDay();
        $this->assertSame(['open', 0, ['off']], [$this->invoice($user)->status, Payment::count(), $this->team()]);

        config(['services.asaas.key' => '$aact_TESTE']);
        $this->at('2027-01-01 10:01');
        $this->tick();
        $this->assertSame('paid', $this->invoice($user)->status);
    }

    public function test_an_unpaid_invoice_stops_only_new_sends_after_the_warning_and_paying_brings_them_back(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 9;
        $this->firstDay();
        $this->nextDay(6);
        $this->assertSame('active', $user->account->fresh()->status);
        $this->assertNotNull($this->invoice($user)->payment->overdue_warned_at, 'o aviso sai antes');
        $this->nextDay(3);
        $account = $user->account->fresh();
        $this->assertSame([true, 0], [$account->pausedForDebt(), app(EnvelopeService::class)->remainingThisMonth($account)]);

        $this->asaas->pay($this->invoice($user)->payment->asaas_payment_id);
        $this->deliver();
        $account = $user->account->fresh();
        $this->assertSame(['active', 'paid', true], [$account->status, $this->invoice($user)->status, UsageBilling::onUsage($account)]);
    }

    public function test_the_invoice_follows_what_the_team_does_with_the_charge(): void
    {
        $user = $this->onUsage();
        $this->asaas->declines = 3;
        $this->sends($user, 14);
        $this->firstDay();
        app(BillingService::class)->cancelPayment($this->invoice($user)->payment);
        $this->assertSame(['waived', null], [$this->invoice($user)->status, $this->invoice($user)->next_attempt_at]);

        $this->sends($user, 14);
        $this->firstDay('2027-02-01');
        app(BillingService::class)->markPaid($this->invoice($user)->payment);
        $this->assertSame('paid', $this->invoice($user)->status);

        $this->asaas->declines = 0;
        $this->sends($user, 14);
        $this->firstDay('2027-03-01');
        $this->hook('PAYMENT_REFUNDED', ['status' => 'REFUNDED'] + $this->asaas->payments[$this->invoice($user)->payment->asaas_payment_id])->assertOk();
        $this->assertSame('waived', $this->invoice($user)->status);
        $this->assertTrue(UsageBilling::onUsage($user->account->fresh()), 'o estorno de uma fatura não tira o plano');
    }

    // ---------------------------------------------------------------- cartão

    public function test_the_card_code_is_encrypted_and_never_shows_up(): void
    {
        $user = $this->customer();
        $card = $this->saveCard($user);
        $this->assertSame('Visa final 1111', $card->label());
        $raw = DB::table('saved_cards')->sole();
        $this->assertStringNotContainsString('tok_SECRETO', $raw->token);
        $this->assertStringNotContainsString('tok_SECRETO', json_encode($card).json_encode(ActivityLog::all()));
        $this->assertStringNotContainsString('4111111111111111', json_encode($raw).json_encode(ActivityLog::all()));
    }

    public function test_a_refused_card_keeps_the_previous_one(): void
    {
        $user = $this->customer();
        $this->saveCard($user);
        try {
            $this->saveCard($user, '5184019740373151');
            $this->fail('O cartão recusado foi guardado.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('O cartão não foi aceito.', $e->getMessage());
        }
        $this->assertSame('1111', SavedCard::sole()->last4);
    }

    public function test_the_card_only_goes_when_there_is_nothing_to_charge_on_it(): void
    {
        $user = $this->onUsage();
        $cards = app(SavedCards::class);
        $this->assertNotNull($cards->needed($user->account->fresh()));
        $this->sends($user, 14);
        app(UsagePlan::class)->leave($user->account->fresh(), $user);
        $this->asaas->declines = 1;
        $this->firstDay();
        $this->assertStringContainsString('fatura em aberto', $cards->needed($user->account->fresh()));
        $this->asaas->pay($this->invoice($user)->payment->asaas_payment_id);
        $this->deliver();
        $cards->remove($user->account->fresh());
        $this->assertSame(0, SavedCard::count());
    }

    // ---------------------------------------------------------------- entrar, sair e trocar

    public function test_activation_needs_the_release_the_card_and_no_debt(): void
    {
        $user = $this->customer();
        $plan = app(UsagePlan::class);
        $try = fn () => rescue(fn () => $plan->activate($user->account->fresh(), $user), fn (\Throwable $e) => $e->getMessage(), false);
        $this->assertSame('O Pague pelo uso não está disponível para a sua conta.', $try());
        $this->offer($user);
        $this->assertSame('Cadastre um cartão de crédito para ativar o Pague pelo uso.', $try());
        $this->saveCard($user);
        $debt = Payment::create(['account_id' => $user->account_id, 'value' => 10, 'due_date' => '2026-12-01', 'status' => 'overdue', 'billing_type' => 'PIX']);
        $this->assertSame('Há uma cobrança vencida. Pague antes de mudar de plano.', $try());
        $debt->delete();
        $this->assertNull($try());
        $this->assertSame('Sua conta já está no Pague pelo uso.', $try());
    }

    public function test_from_the_free_plan_it_starts_now_and_the_free_envelopes_are_the_same(): void
    {
        $user = $this->customer();
        $this->envelopes($user, 3);
        $this->offer($user);
        $this->saveCard($user);
        $this->assertNull(app(UsagePlan::class)->activate($user->account->fresh(), $user));
        $this->sends($user, 5);
        $this->assertSame(['envelopes' => 5, 'free' => 2, 'amount' => 5.97], collect(app(UsageBilling::class)->estimate($user->account->fresh()))->except(['lines', 'extras'])->all());

        // Voltar ao gratuito no mesmo mês não dá outros 5.
        $this->envelopes($user, 5);
        $this->assertSame('Starter', app(UsagePlan::class)->leave($user->account->fresh(), $user)?->name);
        $this->assertSame(0, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
        $this->firstDay();
        $this->assertSame(['paid', '5.97'], [$this->invoice($user)->status, $this->invoice($user)->total]);
        $this->assertSame(5, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
    }

    public function test_leaving_without_free_days_stops_only_the_sends_and_the_invoice_still_goes_out(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $user->account->fresh()->forceFill(['free_until' => '2026-12-01'])->save();
        $this->assertNull(app(UsagePlan::class)->leave($user->account->fresh(), $user));
        $account = $user->account->fresh();
        $this->assertSame([true, 'o Pague pelo uso foi cancelado'], [$account->awaitingPlan(), $account->planEndReason()]);
        $this->firstDay();
        $this->assertSame(['paid', 17.91], [$this->invoice($user)->status, $this->asaas->received()]);

        // Dá para voltar.
        $this->assertNull(app(UsagePlan::class)->activate($user->account->fresh(), $user));
        $this->assertSame(['active', true], [$user->account->fresh()->status, UsageBilling::onUsage($user->account->fresh())]);
    }

    public function test_from_a_monthly_plan_it_starts_at_the_end_of_the_paid_period(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        $this->assertSame('2027-01-10', app(UsagePlan::class)->activate($user->account->fresh(), $user));
        $this->assertSame('Team', $user->account->fresh()->plan->name);
        $this->assertSame('Pague pelo uso', app(PlanCancellation::class)->fallbackPlan(Subscription::sole())->name);
        $this->assertSame([], $this->asaas->charging(), 'a mensalidade não é mais cobrada');

        Carbon::setTestNow('2027-01-10 15:00:00');
        $this->nextDay();
        $account = $user->account->fresh();
        $this->assertSame([true, 'active', null], [UsageBilling::onUsage($account), $account->status, $account->setting(UsageBilling::NEXT)]);
        $this->sends($user, 14);
        $this->firstDay('2027-02-01');
        $this->assertSame([29.90 + 17.91, 'paid'], [$this->asaas->received(), $this->invoice($user)->status]);
    }

    public function test_undoing_the_cancellation_keeps_the_monthly_plan(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->activate($user->account->fresh(), $user);
        app(PlanCancellation::class)->resume($user->account->fresh(), $user);
        $this->assertNull($user->account->fresh()->setting(UsageBilling::NEXT));
        $this->assertCount(1, $this->asaas->charging());
        $this->nextDay(35);
        $this->assertSame('Team', $user->account->fresh()->plan->name);
    }

    public function test_to_a_monthly_plan_when_paid_with_the_usage_invoiced_apart(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->contract($user, 'Team');
        $this->assertSame(40, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
        $this->firstDay();
        $invoice = $this->invoice($user);
        $this->assertSame(['paid', '17.91', null], [$invoice->status, $invoice->total, $invoice->payment->subscription_id]);
        $this->assertSame([29.90 + 17.91, 'Team'], [$this->asaas->received(), $user->account->fresh()->plan->name]);
    }

    public function test_overage_is_invoiced_apart_and_does_not_touch_the_subscription(): void
    {
        $user = $this->customer();
        $sub = $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        app(UsagePlan::class)->overage($user->account->fresh(), true, $user);
        $this->sends($user, 3, UsageRecord::OVERAGE);
        $this->asaas->declines = 1;
        $this->firstDay();
        $invoice = $this->invoice($user);
        $this->assertSame(['overage', 3, 0, '5.97', 'open', 'Excedente: envelopes de dezembro de 2026'], [$invoice->kind, $invoice->envelopes, $invoice->free, $invoice->total, $invoice->status, $invoice->payment->description]);
        $this->at('2027-01-02 09:00');
        $this->asaas->day();
        $this->tick();
        $this->assertSame(['overdue', 'active'], [$invoice->payment->fresh()->status, $sub->fresh()->status], 'o atraso do excedente não é o da mensalidade');
        $this->at('2027-01-03 09:00');
        $this->tick();
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_overage_is_refused_without_a_paid_plan_a_limit_or_a_card(): void
    {
        $user = $this->customer();
        $this->offer($user);
        $try = fn () => rescue(fn () => app(UsagePlan::class)->overage($user->account->fresh(), true, $user), fn (\Throwable $e) => $e->getMessage(), false);
        $this->assertSame('O excedente é para quem tem um plano pago em dia.', $try());
        $this->contract($user, 'Team');
        $this->assertSame('Cadastre um cartão de crédito para ligar o excedente.', $try());
        $this->plans['Team']->update(['max_envelopes_month' => null]);
        $this->assertSame('O seu plano não tem limite de envelopes: não há excedente a cobrar.', $try());
    }

    public function test_usage_and_overage_of_the_same_month_add_up_to_the_minimum(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 7);
        $this->sends($user, 1, UsageRecord::OVERAGE);
        $this->firstDay();
        $this->assertSame([['usage', 'carried', '3.98'], ['overage', 'paid', '5.97']], UsageInvoice::orderBy('id')->get()->map(fn ($i) => [$i->kind, $i->status, $i->total])->all());
        $this->assertSame(5.97, $this->asaas->received());
    }

    public function test_the_team_cannot_put_an_account_on_usage_without_the_client(): void
    {
        $user = $this->customer();
        $this->expectExceptionMessage('ativado pelo próprio cliente');
        app(BillingService::class)->subscribe($user->account, $this->plans['Uso']);
    }

    // ---------------------------------------------------------------- exclusão da conta

    public function test_an_account_with_usage_to_charge_is_only_deleted_when_the_team_forgives_it(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        try {
            app(Erasure::class)->account($user->account->fresh());
            $this->fail('A conta foi excluída com uso a cobrar.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('R$ 17,91', $e->validator->errors()->first());
        }
        $this->assertModelExists($user->account);

        app(Erasure::class)->account($user->account->fresh(), forgiveUsage: true);
        $this->assertModelMissing($user->account);
        $this->assertSame([0, 0, 0, 1], [UsageRecord::count(), UsageInvoice::count(), SavedCard::count(), ActivityLog::where('action', 'usage_forgiven')->count()]);
        $this->firstDay();
        $this->assertSame([], $this->asaas->payments);
    }

    public function test_below_the_minimum_the_account_is_deleted_without_asking(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 7);
        app(Erasure::class)->account($user->account->fresh());
        $this->assertModelMissing($user->account);
    }

    public function test_an_open_invoice_leaves_the_asaas_with_the_forgiven_account(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        $this->assertCount(1, $this->asaas->open());
        app(Erasure::class)->account($user->account->fresh(), forgiveUsage: true);
        $this->deliver();
        $this->assertSame([], $this->asaas->open());
    }

    public function test_closing_before_the_month_ends_leaves_the_rest_for_the_next_invoice(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->assertCount(1, app(UsageClosing::class)->account($user->account_id, '2026-12-01'));
        $this->sends($user, 2);
        $this->firstDay();
        $this->assertSame([1, 14], [UsageInvoice::count(), $this->invoice($user)->envelopes]);
        $this->firstDay('2027-02-01');
        $this->assertSame([2, 2], [UsageInvoice::count(), $this->invoice($user)->envelopes]);
    }
}
