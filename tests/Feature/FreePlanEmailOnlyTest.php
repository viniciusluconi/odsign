<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Plan;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\SendingCapabilities;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Plano gratuito de 30/11/2026 (migration 2026_11_30_120000_free_plan_one_year e PlanCatalogSeeder): grátis por um ano,
 * 10 envelopes por mês (5 desde 11/12/2026, migration 2026_12_11_140000_go_live_ai_whatsapp_signing), envio por e-mail e até 30 WhatsApp e 30 SMS
 * por mês (23/12/2026; aqui, sem provedor ligado, só o e-mail) e autenticação só por link pessoal, assinatura na tela e código por
 * e-mail. Usa o catálogo semeado pelas migrations (não o TestPlans), que é o que a migration ajusta.
 */
class FreePlanEmailOnlyTest extends TestCase
{
    protected function starter(): Plan
    {
        return Plan::where('name', 'Starter')->firstOrFail();
    }

    public function test_starter_is_free_for_a_year_with_five_envelopes_and_a_ceiling_of_messages(): void
    {
        $plan = $this->starter();
        $this->assertTrue($plan->freeLimited());
        $this->assertSame(365, $plan->freeDays());
        $this->assertSame(5, $plan->max_envelopes_month, 'decisão de 11/12/2026 (eram 10)');
        $this->assertSame([30, 30], [$plan->max_whatsapp_month, $plan->max_sms_month], 'teto mensal, decisão de 23/12/2026 (eram 0)');

        $features = app(FeatureManager::class)->forPlan($plan->id);
        $this->assertFalse($features['auth_document']);
        $this->assertFalse($features['auth_selfie']);
        $this->assertFalse($features['access_code']);
        // Nos pagos, documento e selfie seguem valendo.
        $team = Plan::where('name', 'Team')->firstOrFail();
        $this->assertTrue(app(FeatureManager::class)->forPlan($team->id)['auth_document']);
    }

    public function test_new_free_account_gets_a_year(): void
    {
        Carbon::setTestNow('2026-11-30 10:00:00');
        try {
            $account = Account::factory()->create(['plan_id' => $this->starter()->id]);
            $this->assertSame('2027-11-29', $account->fresh()->free_until->toDateString());
            $this->assertSame(Dates::today(), '2026-11-30');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_free_account_sends_only_by_email_with_link_signature_or_email_code(): void
    {
        $user = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $this->starter()->id])->id]);
        $this->actingAs($user);

        $auth = app(EnvelopeService::class)->authOptions($user->account);
        foreach (['link', 'signature', 'email'] as $method) {
            $this->assertTrue($auth[$method]['available'], $method);
        }
        foreach (['sms', 'whatsapp', 'document', 'selfie'] as $method) {
            $this->assertFalse($auth[$method]['available'], $method);
        }
        $this->assertSame('faz parte do plano Team.', $auth['document']['reason']);
        $this->assertSame('faz parte do plano Team.', $auth['selfie']['reason']);

        $channels = collect(app(SendingCapabilities::class)->forUser($user, false)['channels'])->pluck('available', 'key')->all();
        $this->assertSame(['email' => true, 'whatsapp' => false, 'sms' => false], $channels);
    }

    public function test_without_a_logged_in_user_the_account_plan_still_decides(): void
    {
        $account = Account::factory()->create(['plan_id' => $this->starter()->id]);
        $auth = app(EnvelopeService::class)->authOptions($account);
        $this->assertFalse($auth['document']['available']);
        $this->assertSame('não está incluída no seu plano.', $auth['document']['reason']);
    }
}
