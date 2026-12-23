<?php

namespace Tests\Feature;

use App\Jobs\AnnounceUsagePrices;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\FeatureOverride;
use App\Models\Setting;
use App\Models\UsagePrice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsagePlan;
use App\Services\FeatureManager;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Superadmin\AccountSignals;
use Illuminate\Support\Facades\Bus;
use Tests\Concerns\BillsByUsage;
use Tests\TestCase;

/** O que a equipe vê e faz com o Pague pelo uso: contas, faturas, atrasos, cobrar já, dispensar, excluir a conta, teto e aumento de preço. */
class UsageSuperadminTest extends TestCase
{
    use BillsByUsage;

    protected User $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->usageBilling();
        $this->root = User::factory()->superadmin()->create();
    }

    /** @return array<string, mixed>|null */
    protected function tab(array $query = []): ?array
    {
        return $this->actingAs($this->root)->get(route('superadmin.billing.index', ['tab' => 'usage'] + $query))->assertOk()->inertiaProps('usage');
    }

    /** @return array<string, mixed>|null */
    protected function summary(User $user): ?array
    {
        return $this->actingAs($this->root)->get(route('superadmin.accounts.show', $user->account_id))->assertOk()->inertiaProps('usageBilling');
    }

    public function test_before_the_migration_the_tab_does_not_exist(): void
    {
        FeatureOverride::query()->delete();
        Feature::whereIn('key', [UsageBilling::USAGE, UsageBilling::OVERAGE])->delete();
        app(FeatureManager::class)->flush();
        $user = $this->customer('Team');
        $this->assertNull($this->tab());
        $this->assertNull($this->summary($user));
        $this->post(route('superadmin.usage-billing.settle', $user->account_id))->assertNotFound();
    }

    public function test_the_tab_lists_accounts_open_and_late_invoices(): void
    {
        $paid = $this->onUsage();
        $this->sends($paid, 14);
        $this->firstDay();
        $late = $this->onUsage();
        $this->customer('Team');
        $this->sends($late, 9);
        $this->asaas->declines = 9;
        $this->firstDay('2027-02-01');

        $tab = $this->tab();
        $this->assertSame(['accounts' => 2, 'open' => 1, 'late' => 0, 'all' => 2], $tab['counts']);
        $this->assertSame([7.96, 0.0, 0], [$tab['stats']['open_value'], (float) $tab['stats']['late_value'], $tab['stats']['late_count']]);
        $row = collect($tab['accounts'])->firstWhere('id', $late->account_id);
        $this->assertSame(['usage', 0, 7.96, 'Visa final 1111', 50], [$row['kind'], $row['envelopes'], $row['open'], $row['card'], $row['cap']]);
        $this->assertNull(collect($tab['accounts'])->firstWhere('id', $paid->account_id)['cap'], 'com uma fatura paga, sem teto');

        $this->at('2027-02-10 10:00');
        $view = $this->tab(['usage_view' => 'late']);
        $this->assertSame([1, true, 'Cartão recusado'], [count($view['invoices']), $view['invoices'][0]['late'], $view['invoices'][0]['result_label']]);
        $this->assertSame([], $this->tab(['usage_view' => 'late', 'usage_q' => 'ninguém com este nome'])['invoices']);
        $this->assertStringNotContainsString('tok_', json_encode($view));
    }

    public function test_only_who_has_billing_sees_and_acts(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        foreach (['superadmin.usage-billing.charge', 'superadmin.usage-billing.waive'] as $route) {
            $this->actingAs($user->fresh())->post(route($route, $this->invoice($user)->id))->assertForbidden();
        }
        $this->post(route('superadmin.usage-billing.settle', $user->account_id))->assertForbidden();
        $this->assertSame('open', $this->invoice($user)->status);
    }

    public function test_the_team_charges_again_and_the_account_is_told_when_it_fails(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 2;
        $this->firstDay();
        $invoice = $this->invoice($user);
        $notices = fn () => UserNotification::where('user_id', $user->id)->where('type', 'billing.usage_declined')->count();
        $this->assertSame(1, $notices());
        $this->actingAs($this->root)->from(route('superadmin.billing.index'))->post(route('superadmin.usage-billing.charge', $invoice->id))->assertSessionHas('error');
        $this->assertSame(2, $notices());
        $this->post(route('superadmin.usage-billing.charge', $invoice->id))->assertSessionHas('success', 'Fatura paga no cartão.');
        $this->assertSame(17.91, $this->asaas->received());
        $this->post(route('superadmin.usage-billing.charge', $invoice->id))->assertSessionHas('success');
        $this->assertSame(17.91, $this->asaas->received());
    }

    public function test_the_waived_invoice_leaves_the_asaas_and_is_never_charged(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        $this->assertCount(1, $this->asaas->open());
        $this->actingAs($this->root)->post(route('superadmin.usage-billing.waive', $this->invoice($user)->id))->assertSessionHas('success');
        $this->assertSame(['waived', null, []], [$this->invoice($user)->status, $this->invoice($user)->next_attempt_at, $this->asaas->open()]);
        $this->assertSame(1, ActivityLog::where('action', 'usage_waived')->count());
        $this->at('2027-01-03 09:00');
        $this->tick();
        $this->assertSame(0.0, (float) $this->asaas->received());
        $this->post(route('superadmin.usage-billing.waive', $this->invoice($user)->id))->assertSessionHas('error', 'Só uma fatura em aberto pode ser dispensada.');
    }

    public function test_an_invoice_the_client_just_paid_is_not_waived(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        // Pago no Asaas, com o aviso ainda a caminho.
        $id = $this->invoice($user)->payment->asaas_payment_id;
        $this->asaas->payments[$id]['status'] = 'RECEIVED';
        $this->actingAs($this->root)->post(route('superadmin.usage-billing.waive', $this->invoice($user)->id))->assertSessionHas('error', 'Esta fatura acabou de ser paga.');
        $this->assertSame('paid', $this->invoice($user)->status);
    }

    public function test_with_the_asaas_out_nothing_is_waived_or_charged_twice(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->asaas->declines = 1;
        $this->firstDay();
        $id = $this->invoice($user)->id;
        $this->asaas->offline = true;
        $this->actingAs($this->root)->post(route('superadmin.usage-billing.waive', $id))->assertSessionHas('error');
        $this->assertSame(['open', 0], [$this->invoice($user)->status, ActivityLog::where('action', 'usage_waived')->count()]);
        $this->post(route('superadmin.usage-billing.charge', $id))->assertSessionMissing('success');
        $this->assertSame(1, UserNotification::where('user_id', $user->id)->where('type', 'billing.usage_declined')->count(), 'falta de resposta não é recusa');

        // De volta, a fatura é cobrada uma vez só, na mesma cobrança.
        $this->asaas->offline = false;
        $this->at('2027-01-03 09:00');
        $this->tick();
        $this->assertSame(['paid', 17.91, 1], [$this->invoice($user)->status, $this->asaas->received(), count($this->asaas->payments)]);
    }

    public function test_the_usage_is_charged_before_the_account_is_deleted(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->assertSame([true, 17.91], [($s = $this->summary($user))['must_settle'], $s['balance']['total']]);
        $this->delete(route('superadmin.accounts.destroy', $user->account_id))->assertSessionHas('error');
        $this->assertModelExists($user->account);

        $this->post(route('superadmin.usage-billing.settle', $user->account_id))->assertSessionHas('success', 'Uso cobrado: nada mais em aberto.');
        $this->assertSame(17.91, $this->asaas->received());
        $this->assertSame([false, 0.0], [($s = $this->summary($user))['must_settle'], (float) $s['balance']['total']]);
        $this->delete(route('superadmin.accounts.destroy', $user->account_id))->assertSessionHas('success');
        $this->assertModelMissing($user->account);
        $this->assertSame(17.91, $this->asaas->received());
    }

    public function test_what_is_sent_after_an_early_closing_is_counted_alone(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->actingAs($this->root)->post(route('superadmin.usage-billing.settle', $user->account_id))->assertSessionHas('success');
        $this->sends($user, 3);
        // Os 5 grátis do mês já saíram na primeira fatura.
        $this->assertSame([3, 5.97], [($s = $this->summary($user))['envelopes'], $s['amount']]);
    }

    public function test_below_the_minimum_there_is_nothing_to_charge(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 7);
        $this->actingAs($this->root)->post(route('superadmin.usage-billing.settle', $user->account_id))->assertSessionHas('success', 'Não há nada a cobrar: o valor não chega ao mínimo de uma fatura.');
        $this->assertSame([], $this->asaas->payments);
    }

    public function test_the_team_deletes_the_account_and_forgives_the_usage(): void
    {
        $user = $this->onUsage();
        $this->sends($user, 14);
        $this->actingAs($this->root)->delete(route('superadmin.accounts.destroy', $user->account_id), ['forgive_usage' => true])->assertSessionHas('success');
        $this->assertModelMissing($user->account);
        $this->assertSame([], $this->asaas->payments);
    }

    public function test_the_team_never_puts_an_account_on_it_by_hand(): void
    {
        $user = $this->customer('Team');
        $this->plans['Uso']->update(['active' => true]);
        $page = $this->actingAs($this->root)->get(route('superadmin.billing.index'));
        $this->assertNotContains($this->plans['Uso']->id, array_column($page->inertiaProps('plans'), 'id'));
        $this->assertNotContains($this->plans['Uso']->id, array_column($this->get(route('superadmin.accounts.show', $user->account_id))->inertiaProps('subscriptionPlans'), 'id'));
        $this->post(route('superadmin.billing.subscribe'), ['account_id' => $user->account_id, 'plan_id' => $this->plans['Uso']->id, 'billing_type' => 'PIX', 'next_due_date' => '2026-12-30'])->assertSessionHas('error');
        $this->post(route('superadmin.accounts.store'), ['name' => 'Conta nova', 'plan_id' => $this->plans['Uso']->id])->assertSessionHasErrors('plan_id');
        $this->assertFalse(UsageBilling::onUsage($user->account->fresh()));
    }

    // ---------------------------------------------------------------- limite das contas novas e preços

    public function test_the_new_account_cap_changes_for_everyone_and_the_own_limit_for_one(): void
    {
        $user = $this->onUsage();
        $this->actingAs($this->root)->put(route('superadmin.usage-prices.cap'), ['cap' => 0])->assertSessionHasErrors('cap');
        $this->put(route('superadmin.usage-prices.cap'), ['cap' => 80])->assertSessionHas('success');
        $this->assertSame([80, 80], [(int) Setting::get('usage.new_account_cap'), $this->summary($user)['cap']]);
        $user->account->update(['custom_limits' => ['max_envelopes_month' => 200]]);
        $this->assertSame(200, $this->summary($user)['cap']);
    }

    /** @return array<string, mixed> */
    protected function prices(array $changes = []): array
    {
        return $changes + ['starts_on' => '2027-02-01', 'free_envelopes' => 5, 'free_months' => 12, 'overage_price' => '1.99', 'minimum' => '5.00',
            'tiers' => [['up_to' => 10, 'price' => '2.49'], ['up_to' => 30, 'price' => '1.69'], ['up_to' => 50, 'price' => '1.49'], ['up_to' => null, 'price' => '1.19']]];
    }

    public function test_a_price_increase_is_announced_once_to_who_pays_it(): void
    {
        $usage = $this->onUsage();
        $overage = $this->customer();
        $this->contract($overage, 'Team');
        $this->offer($overage);
        $this->saveCard($overage);
        app(UsagePlan::class)->overage($overage->account->fresh(), true, $overage);
        $outside = $this->customer('Business');
        // Uma tarefa que cria uma por conta: a fila é entregue duas vezes.
        $told = function (User $u) {
            $this->deliver();
            $this->deliver();

            return UserNotification::where('user_id', $u->id)->where('type', 'billing.usage_prices')->count();
        };

        // Só as faixas sobem: o excedente continua igual, e quem só tem o excedente não é avisado.
        $this->actingAs($this->root)->post(route('superadmin.usage-prices.store'), $this->prices())->assertSessionHas('success', 'Preços salvos: valem a partir de 01/02/2027. Os administradores das contas que usam recebem o aviso do aumento.');
        $this->assertSame([1, 0, 0], [$told($usage), $told($overage), $told($outside)]);
        $notice = NotificationCatalog::present(UserNotification::where('user_id', $usage->id)->where('type', 'billing.usage_prices')->sole());
        $this->assertSame('Os preços do Pague pelo uso mudam em 01/02/2027', $notice['title']);

        // Salvar de novo sem mudar nada não repete; subir o excedente avisa quem o tem.
        $price = UsagePrice::whereDate('starts_on', '2027-02-01')->sole();
        $this->put(route('superadmin.usage-prices.update', $price->id), $this->prices());
        $this->assertSame([1, 0], [$told($usage), $told($overage)]);
        $this->put(route('superadmin.usage-prices.update', $price->id), $this->prices(['overage_price' => '2.49']));
        $this->assertSame([1, 0], [$told($overage), $told($outside)]);
    }

    public function test_a_price_drop_is_not_announced(): void
    {
        $this->onUsage();
        Bus::fake([AnnounceUsagePrices::class]);
        $this->actingAs($this->root)->post(route('superadmin.usage-prices.store'), $this->prices(['starts_on' => '2027-01-01', 'tiers' => [['up_to' => null, 'price' => '1.19']]]))->assertSessionHas('success', 'Preços salvos: valem a partir de 01/01/2027.');
        Bus::assertNotDispatched(AnnounceUsagePrices::class);
    }

    public function test_the_near_limit_signal_ignores_what_is_charged_per_envelope(): void
    {
        $user = $this->customer();
        $this->contract($user, 'Team');
        $this->offer($user);
        $this->saveCard($user);
        $this->envelopes($user, 40);
        $this->assertContains($user->account_id, (new AccountSignals)->nearLimitIds());
        // Metade saiu no Pague pelo uso antes de a conta passar ao Team: não gasta a cota dele.
        Envelope::withoutGlobalScopes()->where('account_id', $user->account_id)->limit(20)->pluck('id')->each(fn (string $id) => UsageRecord::create([
            'account_id' => $user->account_id, 'envelope_id' => $id, 'kind' => UsageRecord::USAGE, 'month' => '2026-12-01', 'sent_at' => now(),
        ]));
        $user->account->update(['settings' => [UsageBilling::MARK => ['since' => now()->toIso8601String()]] + ($user->account->settings ?? [])]);
        $page = $this->actingAs($this->root)->get(route('superadmin.accounts.show', $user->account_id));
        $this->assertSame([20, 40], [$page->inertiaProps('usage.envelopes_month'), $page->inertiaProps('usage.max_envelopes_month')]);
        $this->assertNotContains($user->account_id, (new AccountSignals)->nearLimitIds());
    }
}
