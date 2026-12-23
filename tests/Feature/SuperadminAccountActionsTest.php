<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\FeatureManager;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Página da conta como centro de ação, filtros comerciais de Clientes e o "acessar como" com volta, motivo e tempo. */
class SuperadminAccountActionsTest extends TestCase
{
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sa = User::factory()->superadmin()->create();
        $this->actingAs($this->sa);
    }

    protected function day(int $offset): string
    {
        return Carbon::parse(Dates::today())->addDays($offset)->toDateString();
    }

    public function test_account_header_shows_situation_reason_mrr_and_timeline(): void
    {
        $plan = Plan::factory()->create(['name' => 'Pro Anual', 'price' => 1200, 'cycle' => 'yearly']);
        $acc = Account::factory()->create(['plan_id' => $plan->id]);
        $admin = User::factory()->create(['account_id' => $acc->id, 'role' => 'admin', 'last_login_at' => now()->subHour()]);
        Subscription::create(['account_id' => $acc->id, 'plan_id' => $plan->id, 'status' => 'overdue', 'value' => 1200, 'discount' => 120, 'next_due_date' => $this->day(-20)]);
        Payment::create(['account_id' => $acc->id, 'value' => 1080, 'due_date' => $this->day(-20), 'status' => 'overdue'])->forceFill(['overdue_warned_at' => now()->subDays(3)])->save();
        app(BillingService::class)->suspendOverdue(10);

        $this->get(route('superadmin.accounts.show', $acc))->assertInertia(fn ($p) => $p
            ->where('account.situation.label', 'Envios parados')
            ->where('account.situation.reason', 'inadimplência (automática)')
            ->where('account.mrr', 90) // 1080 / 12
            ->where('account.admin.id', $admin->id)
            ->where('payments.0.suspended_by_billing', true)
            ->where('can.billing', true)
            ->has('subscriptionPlans')
            ->where('timeline', fn ($items) => collect($items)->pluck('kind')->unique()->sort()->values()->all() === ['log', 'payment']));

        // Na lista de Clientes, o mesmo motivo ao lado da situação e o filtro de inadimplentes.
        $this->get(route('superadmin.accounts.index', ['view' => 'overdue']))->assertInertia(fn ($p) => $p
            ->where('accounts.meta.total', 1)->where('accounts.data.0.situation.reason', 'inadimplência (automática)')->where('counts.overdue', 1));
    }

    public function test_commercial_filters_of_the_clients_list(): void
    {
        $free = Plan::factory()->create(['name' => 'Starter', 'price' => 0]);
        $paid = Plan::factory()->create(['price' => 99]);
        $trial = Account::factory()->create(['plan_id' => $paid->id]);
        Subscription::create(['account_id' => $trial->id, 'plan_id' => $paid->id, 'status' => 'trial', 'value' => 99, 'trial_ends_at' => $this->day(10)]);
        $ending = Account::factory()->create(['plan_id' => $free->id]);
        $ending->forceFill(['free_until' => $this->day(1)])->save();
        $courtesy = Account::factory()->create(['plan_id' => $paid->id]);
        Subscription::create(['account_id' => $courtesy->id, 'plan_id' => $paid->id, 'status' => 'courtesy', 'courtesy' => true, 'value' => 99]);
        $canceled = Account::factory()->create(['plan_id' => $paid->id]);
        Subscription::create(['account_id' => $canceled->id, 'plan_id' => $paid->id, 'status' => 'active', 'value' => 99, 'canceled_at' => now(), 'ends_at' => $this->day(5)]);
        $awaiting = Account::factory()->create(['plan_id' => $free->id]);
        $awaiting->suspendAwaitingPlan('free');

        $ids = fn (string $view) => collect($this->get(route('superadmin.accounts.index', ['view' => $view]))->viewData('page')['props']['accounts']['data'])->pluck('id')->all();
        $this->assertSame([$trial->id], $ids('trial'));
        $this->assertSame([$ending->id], $ids('ending'));
        $this->assertSame([$courtesy->id], $ids('courtesy'));
        $this->assertSame([$canceled->id], $ids('canceled'));
        $this->assertSame([$awaiting->id], $ids('awaiting_plan'));
        $this->get(route('superadmin.accounts.index', ['view' => 'awaiting_plan']))->assertInertia(fn ($p) => $p->where('accounts.data.0.situation.reason', 'aguardando plano: fim dos dias grátis'));
    }

    public function test_near_limit_filter_uses_the_effective_limit(): void
    {
        $plan = Plan::factory()->create(['price' => 49, 'max_envelopes_month' => 5]);
        $near = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $far = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id, 'custom_limits' => ['max_envelopes_month' => 100]])->id]);
        foreach ([$near, $far] as $u) {
            for ($i = 0; $i < 4; $i++) {
                $this->actingAs($u)->post(route('envelopes.store'));
            }
        }
        Envelope::withoutGlobalScopes()->update(['sent_at' => now(), 'status' => 'sent']);

        $this->actingAs($this->sa);
        $data = $this->get(route('superadmin.accounts.index', ['view' => 'near_limit']))->viewData('page')['props'];
        $this->assertSame([$near->account_id], collect($data['accounts']['data'])->pluck('id')->all());
        $this->assertSame(1, $data['counts']['near_limit']);
    }

    public function test_extend_trial_and_free_days_with_reason_in_the_log(): void
    {
        $free = Plan::factory()->create(['name' => 'Starter', 'price' => 0]);
        $paid = Plan::factory()->create(['price' => 99]);
        $acc = Account::factory()->create(['plan_id' => $paid->id]);
        $sub = Subscription::create(['account_id' => $acc->id, 'plan_id' => $paid->id, 'status' => 'trial', 'value' => 99, 'trial_ends_at' => $this->day(2), 'trial_reminded_at' => now()]);

        $this->post(route('superadmin.accounts.extend', $acc), ['type' => 'trial', 'days' => 5])->assertSessionHasErrors('reason');
        $this->post(route('superadmin.accounts.extend', $acc), ['type' => 'trial', 'days' => 5, 'reason' => 'Negociação'])->assertSessionHas('success');
        $this->assertSame($this->day(7), $sub->fresh()->trial_ends_at->toDateString());
        $this->assertNull($sub->fresh()->trial_reminded_at, 'o aviso de fim sai de novo');
        $log = ActivityLog::where('action', 'trial_extended')->sole();
        $this->assertSame(['dias' => 5, 'até' => $this->day(7), 'motivo' => 'Negociação'], $log->changes);
        $this->post(route('superadmin.accounts.extend', $acc), ['type' => 'free', 'days' => 5, 'reason' => 'x'])->assertSessionHas('error');

        // Dias grátis encerrados (conta suspensa aguardando plano): estender soma a partir de hoje e reativa.
        $starter = Account::factory()->create(['plan_id' => $free->id]);
        $starter->forceFill(['free_until' => $this->day(-3), 'free_ended_at' => now()])->save();
        $starter->suspendAwaitingPlan('free');
        $this->post(route('superadmin.accounts.extend', $starter), ['type' => 'free', 'days' => 10, 'reason' => 'Instabilidade'])->assertSessionHas('success');
        $starter->refresh();
        $this->assertSame($this->day(9), $starter->free_until->toDateString());
        $this->assertSame('active', $starter->status);
        $this->assertFalse($starter->awaitingPlan());
        $this->assertNull($starter->free_ended_at);
        $this->assertSame(true, ActivityLog::where('action', 'free_extended')->sole()->changes['reativada']);

        // Só com o módulo Contas.
        $member = User::factory()->superadmin()->create();
        foreach (array_keys(TeamController::MODULES) as $key) {
            FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $member->id, 'enabled' => $key === 'superadmin.billing']);
        }
        app(FeatureManager::class)->flush();
        $this->actingAs($member)->post(route('superadmin.accounts.extend', $acc), ['type' => 'trial', 'days' => 5, 'reason' => 'x'])->assertForbidden();
    }

    public function test_impersonation_returns_to_origin_logs_reason_and_expires(): void
    {
        $client = User::factory()->create();
        $origin = route('superadmin.accounts.show', ['account' => $client->account_id, 'tab' => 'users']);

        $this->from($origin)->post(route('superadmin.impersonate', $client), ['reason' => 'Chamado 42'])->assertRedirect(route('home'));
        $this->assertSame(['motivo' => 'Chamado 42'], ActivityLog::where('action', 'impersonate_start')->sole()->changes);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('auth.impersonating.by', $this->sa->name)->whereType('auth.impersonating.since', 'string')->whereType('auth.impersonating.until', 'string'));
        $this->post(route('impersonate.stop'))->assertRedirect(parse_url($origin, PHP_URL_PATH).'?tab=users');
        $this->assertAuthenticatedAs($this->sa);

        // Origem fora do Superadmin: volta ao Dashboard (nunca um redirecionamento aberto).
        $this->from('https://evil.example/superadmin')->post(route('superadmin.impersonate', $client));
        $this->post(route('impersonate.stop'))->assertRedirect(route('superadmin.system.dashboard'));

        // Depois de 60 minutos, o acesso termina sozinho no próximo pedido.
        $this->from($origin)->post(route('superadmin.impersonate', $client));
        $this->travel(61)->minutes();
        $this->get(route('envelopes.index'))->assertRedirect(parse_url($origin, PHP_URL_PATH).'?tab=users');
        $this->assertAuthenticatedAs($this->sa);
        $this->assertTrue(ActivityLog::where('action', 'impersonate_expired')->where('user_id', $this->sa->id)->exists());
        $this->get(route('superadmin.dashboard'))->assertOk();
    }

    public function test_a_page_left_open_changes_only_what_was_edited_on_it(): void
    {
        $old = Plan::factory()->create(['price' => 0]);
        $new = Plan::factory()->create(['price' => 69.9, 'max_envelopes_month' => 60]);
        $acc = Account::factory()->create(['name' => 'Cliente', 'plan_id' => $old->id]);
        $page = $this->get(route('superadmin.accounts.show', $acc))->viewData('page')['props']['account'];

        // Com a página aberta, o cliente contrata outro plano e a equipe muda o limite da conta.
        app(BillingService::class)->subscribe($acc->fresh(), $new);
        $acc->fresh()->update(['custom_limits' => ['max_users' => 9]]);

        // A gaveta Editar grava o CNPJ; o plano muda só pela assinatura, ainda que venha no pedido.
        $this->put(route('superadmin.accounts.update', $acc), ['name' => 'Cliente', 'document' => '11.222.333/0001-81', 'email' => null, 'plan_id' => $page['plan_id'], 'custom_limits' => ['max_users' => 9]])->assertSessionHas('success');
        $acc->refresh();
        $this->assertSame('11.222.333/0001-81', $acc->document);
        $this->assertSame($new->id, $acc->plan_id);
        $this->assertSame(60, $acc->limit('max_envelopes_month'));

        // Salvar as funcionalidades não mexe no cadastro nem nos limites.
        $this->put(route('superadmin.accounts.update', $acc), ['features' => ['templates' => false]])->assertSessionHas('success');
        $acc->refresh();
        $this->assertSame(['Cliente', '11.222.333/0001-81', $new->id, ['max_users' => 9]], [$acc->name, $acc->document, $acc->plan_id, $acc->custom_limits]);
        $this->assertFalse(FeatureOverride::where(['scope' => 'account', 'scope_id' => $acc->id, 'feature_key' => 'templates'])->sole()->enabled);
    }

    public function test_suspend_and_reactivate_do_what_the_page_showed(): void
    {
        $acc = Account::factory()->create();
        $go = fn (?string $status) => $this->post(route('superadmin.accounts.status', $acc), array_filter(['status' => $status]));

        $go('suspended')->assertSessionHas('success', 'Conta suspensa.');
        $since = $acc->fresh()->suspended_at;
        $this->assertNotNull($since);

        // Outra pessoa já tinha suspendido: na página antiga, Suspender continua a dizer Suspender, e nada muda.
        $this->travel(5)->minutes();
        $go('suspended')->assertSessionHas('success', 'A conta já estava suspensa · pela equipe');
        $this->assertSame('suspended', $acc->fresh()->status);
        $this->assertEquals($since, $acc->fresh()->suspended_at);
        // A página carregada antes desta regra não diz a situação: nada muda.
        $go(null)->assertSessionHas('error');
        $this->assertSame('suspended', $acc->fresh()->status);

        $go('active')->assertSessionHas('success', 'Conta reativada.');
        $go('active')->assertSessionHas('success', 'A conta já estava ativa.');
        $this->assertSame('active', $acc->fresh()->status);
        $this->assertNull($acc->fresh()->suspended_at);
    }

    public function test_the_cpf_or_cnpj_is_checked_like_in_the_other_screens(): void
    {
        foreach (['12.345.678/0001-90' => 'CNPJ inválido. Confira os números.', '111.222.333-44' => 'CPF inválido. Confira os números.', '123' => 'Informe o CPF com 11 números ou o CNPJ com 14 caracteres.'] as $wrong => $why) {
            $this->post(route('superadmin.accounts.store'), ['name' => 'Padaria Aurora', 'document' => (string) $wrong])->assertSessionHasErrors(['document' => $why]);
        }
        $this->assertSame(0, Account::where('name', 'Padaria Aurora')->count());
        $this->post(route('superadmin.accounts.store'), ['name' => 'Padaria Aurora', 'document' => '11222333000181'])->assertSessionHas('success', 'Conta criada.');
        $this->post(route('superadmin.accounts.store'), ['name' => 'Sem documento'])->assertSessionHas('success', 'Conta criada.');
        $this->assertSame('11.222.333/0001-81', Account::where('name', 'Padaria Aurora')->value('document'));

        // O errado que já estava na conta não impede de mudar o nome, mas não se troca por outro errado.
        $old = Account::factory()->create(['name' => 'Antiga', 'document' => '123.456.789-00']);
        $this->put(route('superadmin.accounts.update', $old), ['name' => 'Antiga Ltda', 'document' => '123.456.789-00'])->assertSessionHasNoErrors();
        $this->put(route('superadmin.accounts.update', $old), ['name' => 'Antiga', 'document' => '123.456.789-01'])->assertSessionHasErrors('document');
        $this->assertSame(['Antiga Ltda', '123.456.789-00'], [$old->fresh()->name, $old->fresh()->document]);
        $this->put(route('superadmin.accounts.update', $old), ['name' => 'Antiga', 'document' => '52998224725'])->assertSessionHasNoErrors();
        $this->assertSame('529.982.247-25', $old->fresh()->document);
    }

    public function test_suspending_an_overdue_account_again_keeps_the_automatic_return(): void
    {
        // Suspensa pela rotina com a página ou a lista aberta: Suspender não muda nada, e ela volta sozinha quando paga.
        foreach (['menu', 'lote'] as $how) {
            $acc = Account::factory()->create();
            $charge = Payment::create(['account_id' => $acc->id, 'value' => 30, 'due_date' => $this->day(-20), 'status' => 'overdue']);
            $charge->forceFill(['overdue_warned_at' => now()->subDays(3)])->save();
            app(BillingService::class)->suspendOverdue(7);
            $this->assertSame('suspended', $acc->fresh()->status);
            $this->travel(1)->hours();

            $how === 'menu'
                ? $this->post(route('superadmin.accounts.status', $acc), ['status' => 'suspended'])->assertSessionHas('success', 'Os envios da conta já estavam parados · inadimplência (automática)')
                : $this->post(route('superadmin.accounts.bulk'), ['action' => 'suspend', 'ids' => [$acc->id]])->assertSessionHas('success');
            app(BillingService::class)->markPaid($charge->fresh());
            $this->assertSame('active', $acc->fresh()->status, $how);
        }
    }
}
