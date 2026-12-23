<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BillsWithAsaas;
use Tests\TestCase;

/** Limite de um plano em uso mudado no Superadmin: a tela diz quantas contas mudam, e o menor espera a renovação de quem já paga. */
class PlanLimitChangeTest extends TestCase
{
    use BillsWithAsaas;

    protected User $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
        $this->team = User::factory()->superadmin()->create();
    }

    /** @param  array<string, int|null>  $limits */
    protected function save(string $plan, array $limits): TestResponse
    {
        $p = $this->plans[$plan]->fresh();

        return $this->actingAs($this->team)->put(route('superadmin.plans.update', $p), $limits + $p->only(['name', 'price', 'cycle', 'active', 'max_users', 'max_envelopes_month', 'max_whatsapp_month', 'max_sms_month', 'trial_days']));
    }

    protected function envelopes(Account $account): ?int
    {
        return $account->fresh()->limit('max_envelopes_month');
    }

    public function test_a_smaller_limit_waits_for_the_renewal_of_who_already_pays(): void
    {
        $this->plans['Team']->update(['max_envelopes_month' => 20, 'max_whatsapp_month' => null]);
        $paying = $this->customer();
        $this->contract($paying, 'Team', 'credit_card');
        $own = $this->customer('Starter', ['custom_limits' => ['max_envelopes_month' => 500]]);
        $this->contract($own, 'Team', 'credit_card');
        // No plano sem pagar (posta à mão pela equipe).
        $courtesy = $this->customer('Team');

        $plan = collect($this->actingAs($this->team)->get(route('superadmin.plans.index'))->viewData('page')['props']['plans'])->firstWhere('name', 'Team');
        $this->assertSame([['accounts' => 2, 'paying' => 1], ['accounts' => 3, 'paying' => 2]], [$plan['reach']['max_envelopes_month'], $plan['reach']['max_whatsapp_month']]);

        $this->save('Team', ['max_envelopes_month' => 10, 'max_whatsapp_month' => 100])->assertSessionHas('success', 'Plano atualizado. O limite menor vale a partir da renovação para 2 contas que já pagam.');
        $this->assertSame([20, 500, 10], [$this->envelopes($paying->account), $this->envelopes($own->account), $this->envelopes($courtesy->account)]);
        $this->assertSame([null, 100], [$paying->account->fresh()->limit('max_whatsapp_month'), $courtesy->account->fresh()->limit('max_whatsapp_month')], 'era sem limite, e segue até renovar');

        // Mais uma redução antes da renovação: vale o que foi pago. O que cresce vale na hora.
        $this->save('Team', ['max_envelopes_month' => 8]);
        $this->assertSame(20, $this->envelopes($paying->account));
        $this->save('Team', ['max_envelopes_month' => 30])->assertSessionHas('success', 'Plano atualizado.');
        $this->assertSame([30, 30], [$this->envelopes($paying->account), $this->envelopes($courtesy->account)]);
        $this->save('Team', ['max_envelopes_month' => 8]);

        while (now()->toDateString() < '2027-01-21') {
            $this->nextDay();
        }
        $this->assertSame(30, $this->envelopes($paying->account));
        $this->nextDay();
        $this->assertSame([8, 100], [$this->envelopes($paying->account), $paying->account->fresh()->limit('max_whatsapp_month')], 'renovou');
    }

    public function test_the_free_plan_changes_at_once(): void
    {
        $free = $this->customer();
        $this->save('Starter', ['trial_days' => 365, 'max_whatsapp_month' => 30, 'max_sms_month' => 30])->assertSessionHas('success', 'Plano atualizado.');
        $this->assertSame([30, 30], [$free->account->fresh()->limit('max_whatsapp_month'), $free->account->fresh()->limit('max_sms_month')]);
    }

    public function test_changing_plan_drops_the_kept_limit(): void
    {
        $this->plans['Business']->update(['max_envelopes_month' => 60]);
        $admin = $this->customer();
        $this->contract($admin, 'Team', 'credit_card');
        $this->plans['Team']->update(['max_envelopes_month' => 100]);
        $this->save('Team', ['max_envelopes_month' => 5]);
        $this->assertSame(100, $this->envelopes($admin->account));
        $this->contract($admin, 'Business', 'credit_card');
        $this->assertSame(60, $this->envelopes($admin->account));
    }
}
