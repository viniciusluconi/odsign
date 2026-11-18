<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\FeatureManager;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Painel Hoje (indicadores e "Precisa de atenção" conforme os módulos) e a saúde da plataforma no Dashboard. */
class SuperadminTodayTest extends TestCase
{
    protected function member(array $modules): User
    {
        $u = User::factory()->superadmin()->create();
        foreach (array_keys(TeamController::MODULES) as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $u->id, 'enabled' => in_array($key, $modules, true)]);
        }
        app(FeatureManager::class)->flush();

        return $u;
    }

    protected function attention(User $u): array
    {
        return collect($this->actingAs($u)->get(route('superadmin.dashboard'))->assertOk()->viewData('page')['props']['attention'])->keyBy('key')->all();
    }

    public function test_kpis_and_attention_follow_the_modules(): void
    {
        $monthly = Plan::factory()->create(['price' => 100, 'cycle' => 'monthly']);
        $yearly = Plan::factory()->create(['price' => 1200, 'cycle' => 'yearly']);
        $a = Account::factory()->create(['plan_id' => $monthly->id]);
        $b = Account::factory()->create(['plan_id' => $yearly->id]);
        Subscription::create(['account_id' => $a->id, 'plan_id' => $monthly->id, 'status' => 'active', 'value' => 100, 'discount' => 10]);
        Subscription::create(['account_id' => $b->id, 'plan_id' => $yearly->id, 'status' => 'overdue', 'value' => 1200, 'discount' => 0]);
        Subscription::create(['account_id' => Account::factory()->create()->id, 'plan_id' => $monthly->id, 'status' => 'courtesy', 'courtesy' => true, 'value' => 100]);
        Subscription::create(['account_id' => Account::factory()->create()->id, 'plan_id' => $monthly->id, 'status' => 'trial', 'value' => 100, 'trial_ends_at' => Carbon::parse(Dates::today())->addDay()->toDateString()]);
        Payment::create(['account_id' => $b->id, 'value' => 1200, 'due_date' => now()->subDays(5)->toDateString(), 'status' => 'overdue']);
        SupportConversation::create(['channel' => 'whatsapp', 'wa_id' => '5511900000001', 'mode' => 'human', 'last_message_at' => now()]);

        $all = User::factory()->superadmin()->create();
        $kpis = collect($this->actingAs($all)->get(route('superadmin.dashboard'))->viewData('page')['props']['kpis'])->keyBy('key');
        $this->assertEquals(190.0, $kpis['mrr']['value']); // 100 − 10 + 1200 / 12; cortesia e teste fora
        $this->assertSame(2, $kpis['paying']['value']);
        $this->assertSame(1, $kpis['trials']['value']);

        $items = $this->attention($all);
        $this->assertSame(1, $items['payments_overdue']['count']);
        $this->assertSame(route('superadmin.billing.index', ['status' => 'overdue']), $items['payments_overdue']['href']);
        $this->assertSame(1, $items['accounts_overdue']['count']);
        $this->assertSame(1, $items['ending']['count']); // o teste acaba amanhã
        $this->assertSame(route('superadmin.support.index', ['fila' => 'aguardando']), $items['support_waiting']['href']);
        // A contagem é a da lista para onde o item leva.
        $this->assertSame(1, $this->get($items['ending']['href'])->viewData('page')['props']['accounts']['meta']['total']);
        $this->assertArrayNotHasKey('jobs_failed', $items, 'sem jobs com falha, o item some');

        // Suporte (Contas e Usuários): sem cobranças, MRR nem conversas (o Atendimento é de Integrações).
        $support = $this->member(['superadmin.accounts', 'superadmin.users']);
        $items = $this->attention($support);
        $this->assertArrayNotHasKey('payments_overdue', $items);
        $this->assertArrayNotHasKey('support_waiting', $items);
        $this->assertArrayHasKey('accounts_overdue', $items);
        $kpis = collect($this->get(route('superadmin.dashboard'))->viewData('page')['props']['kpis'])->pluck('key')->all();
        $this->assertNotContains('mrr', $kpis);

        // Sem nenhum módulo com algo pendente: "Tudo em dia" (lista vazia).
        $this->assertSame([], $this->attention($this->member(['superadmin.team'])));
    }

    public function test_failed_jobs_and_proofs_are_listed_and_handled_in_the_dashboard(): void
    {
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\DeliverWebhook']), 'exception' => "RuntimeException: Tempo esgotado in /var/www/app/Jobs/X.php:10\nStack trace:\n#0 ...", 'failed_at' => now()]);
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa);

        $this->get(route('superadmin.system.dashboard'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/System')
            ->where('failedJobs.total', 1)->where('failedJobs.items.0.job', 'DeliverWebhook')->where('failedJobs.items.0.error', 'RuntimeException: Tempo esgotado')
            ->has('system.releases')->has('resources.cpu'));
        $this->assertArrayHasKey('jobs_failed', $this->attention($sa));
        $this->get(route('superadmin.system.index'))->assertRedirect(route('superadmin.system.dashboard'));
        $this->get('/superadmin/configuracoes/sistema')->assertRedirect('/superadmin/dashboard');

        $this->actingAs($sa)->delete(route('superadmin.system.jobs.forget', $uuid))->assertSessionHas('success');
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertTrue(ActivityLog::where('action', 'job_discarded')->where('description', 'DeliverWebhook')->exists());
        $this->delete(route('superadmin.system.jobs.forget', $uuid))->assertNotFound();

        // Sem o módulo Sistema, nada disso.
        $this->actingAs($this->member(['superadmin.accounts']));
        $this->get(route('superadmin.system.dashboard'))->assertForbidden();
        $this->post(route('superadmin.system.jobs.retry', $uuid))->assertForbidden();
    }
}
