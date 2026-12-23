<?php

namespace Tests\Feature;

use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Tests\Concerns\BillsWithAsaas;
use Tests\TestCase;

/** O plano termina à meia-noite de Brasília, no fim do último dia; o aviso sai de manhã e as mensagens dizem o motivo certo. */
class PlanEndTest extends TestCase
{
    use BillsWithAsaas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
    }

    /** Horário de Brasília. */
    protected function at(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when, 'America/Sao_Paulo')->utc());
    }

    /** Cancela o plano e chega à noite do último dia dele. */
    protected function cancelAndWait(User $admin): Subscription
    {
        $sub = $this->contract($admin, 'Team');
        $this->actingAs($admin->fresh())->post(route('settings.plan.cancel-subscription'))->assertSessionHas('success');
        $this->deliver();
        $this->at('2027-01-22 23:59:00');
        $this->schedule(self::MIDNIGHT);
        $this->assertSame(['Team', 20], [$admin->account->fresh()->plan->name, $admin->account->fresh()->limit('max_envelopes_month')], 'o último dia vale inteiro');

        return $sub;
    }

    protected const MIDNIGHT = ['billing:trials --end-only', 'billing:free-plans --end-only', 'billing:canceled-plans --end-only'];

    /** O que a pessoa lê ao tentar enviar com os envios parados. */
    protected function paused(User $admin): string
    {
        $this->actingAs($admin->fresh())->get(route('home'))->assertOk();
        $this->assertTrue($admin->account->fresh()->sendingPaused());

        return $admin->account->fresh()->pausedMessage();
    }

    public function test_a_canceled_plan_gives_way_to_the_free_one_at_midnight_and_the_notice_waits_for_the_morning(): void
    {
        $this->plans['Team']->update(['max_envelopes_month' => 20]);
        $this->plans['Starter']->update(['max_envelopes_month' => 5]);
        $admin = $this->customer();
        $this->cancelAndWait($admin);

        $this->at('2027-01-23 00:00:00');
        $this->assertSame('o plano Team foi cancelado e o período pago terminou', $admin->account->fresh()->planEndReason());
        $this->schedule(self::MIDNIGHT);
        $this->work();
        $account = $admin->account->fresh();
        $this->assertSame(['Starter', 'active', 5], [$account->plan->name, $account->status, $account->limit('max_envelopes_month')], 'dá para enviar logo cedo');
        $this->assertNotContains('billing.plan_ended', $this->bell($admin));

        $this->at('2027-01-23 09:00:00');
        $this->work();
        $this->schedule(['billing:canceled-plans']);
        $this->work();
        $notices = UserNotification::where('user_id', $admin->id)->where('type', 'billing.plan_ended')->get();
        $this->assertCount(1, $notices);
        $this->assertStringContainsString('Starter', NotificationCatalog::present($notices[0])['body'].NotificationCatalog::present($notices[0])['title']);
    }

    public function test_the_end_says_why_and_the_notice_is_dropped_by_a_new_plan(): void
    {
        // Os dias grátis já acabaram: sem o plano pago, o envio para até contratar.
        $this->plans['Team']->update(['max_envelopes_month' => 20]);
        $canceled = $this->customer();
        $canceled->account->forceFill(['free_until' => '2026-12-31'])->save();
        $this->cancelAndWait($canceled);
        $free = $this->customer();
        $free->account->forceFill(['free_until' => '2027-01-22'])->save();
        $trial = $this->customer();
        $trial->account->forceFill(['free_until' => '2026-12-31', 'plan_id' => $this->plans['Business']->id])->save();
        Subscription::create(['account_id' => $trial->account_id, 'plan_id' => $this->plans['Business']->id, 'status' => 'trial', 'value' => 0, 'trial_ends_at' => '2027-01-22', 'billing_type' => 'UNDEFINED']);

        $this->at('2027-01-23 00:00:00');
        $this->schedule(self::MIDNIGHT);
        $this->assertSame([
            'O plano Team foi cancelado e o período pago terminou. Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.',
            'O período grátis terminou. Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.',
            'O teste grátis terminou. Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.',
        ], [$this->paused($canceled), $this->paused($free), $this->paused($trial)]);

        // Quem contrata antes das 9h não recebe o aviso de que os envios pararam; os outros recebem.
        $this->at('2027-01-23 07:00:00');
        $this->contract($canceled, 'Business');
        $this->at('2027-01-23 09:00:00');
        $this->work();
        $this->assertNotContains('billing.plan_ended', $this->bell($canceled));
        $this->assertContains('billing.free_ended', $this->bell($free));
        $this->assertContains('billing.trial_ended', $this->bell($trial));
    }

    public function test_the_ends_run_at_midnight_and_the_notices_in_the_morning(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $times = collect(app(Schedule::class)->events())->filter(fn ($e) => preg_match('/billing:(trials|free-plans|canceled-plans)/', (string) $e->command))
            ->map(fn ($e) => preg_replace('/^.*(billing:\S+)/', '$1', str_replace("'", '', (string) $e->command)).' '.$e->expression)->sort()->values()->all();
        $this->assertSame([
            'billing:canceled-plans --end-only 0 3 * * *', 'billing:canceled-plans 0 12 * * *', 'billing:free-plans --end-only 0 3 * * *',
            'billing:free-plans 0 12 * * *', 'billing:trials --end-only 0 3 * * *', 'billing:trials 0 12 * * *',
        ], $times);
    }
}
