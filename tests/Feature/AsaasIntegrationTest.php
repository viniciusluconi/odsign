<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\BillingService;
use App\Support\Dates;
use App\Support\Tenant;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Integração com o Asaas: cliente HTTP, cobranças pelo painel, webhook e suspensão. Nunca chama a API real. */
class AsaasIntegrationTest extends TestCase
{
    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.asaas.key' => null, 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0]);
        $this->sa = User::factory()->superadmin()->create();
        $this->actingAs($this->sa);
    }

    protected function asaasOn(): void
    {
        config(['services.asaas.key' => '$aact_SEGREDO_TESTE']);
    }

    protected function hook(string $event, array $payment, string $token = 'tok-123')
    {
        return $this->postJson(route('webhooks.asaas'), ['event' => $event, 'payment' => $payment], $token === '' ? [] : ['asaas-access-token' => $token]);
    }

    // ---------------------------------------------------------------- cliente

    public function test_client_uses_sandbox_or_production_and_container_uses_config(): void
    {
        $this->assertSame('https://api-sandbox.asaas.com/v3', (new AsaasClient('k', 'sandbox'))->baseUrl());
        $this->assertSame('https://api-sandbox.asaas.com/v3', (new AsaasClient('k', 'qualquer'))->baseUrl());
        $this->assertSame('https://api.asaas.com/v3', (new AsaasClient('k', 'production'))->baseUrl());
        $this->assertFalse((new AsaasClient)->configured());

        // Injetado pelo container (controllers e agendador): usa a configuração, não um cliente vazio.
        $this->asaasOn();
        $this->assertTrue(app(AsaasClient::class)->configured());
    }

    public function test_client_errors_are_clear_and_never_expose_the_key(): void
    {
        $key = '$aact_SEGREDO_TESTE';
        Http::fake([
            '*/customers' => Http::response(['errors' => [['code' => 'invalid_cpfCnpj', 'description' => 'O CPF/CNPJ informado é inválido.']]], 400),
            '*/myAccount/commercialInfo/' => Http::response('', 401),
            '*/payments' => Http::response('<html>Bad gateway</html>', 502),
            '*/subscriptions' => fn () => throw new ConnectionException("cURL error 28: Operation timed out access_token: {$key}"),
        ]);
        $client = new AsaasClient($key, 'sandbox');
        $messages = [];
        foreach ([fn () => $client->createCustomer(['name' => 'X']), fn () => $client->testConnection(), fn () => $client->createPayment([]), fn () => $client->createSubscription([])] as $call) {
            try {
                $call();
                $this->fail('Deveria lançar RuntimeException');
            } catch (\RuntimeException $e) {
                $messages[] = $e->getMessage();
            }
        }
        $this->assertSame('Asaas: O CPF/CNPJ informado é inválido.', $messages[0]);
        $this->assertStringContainsString('API key inválida', $messages[1]);
        $this->assertStringContainsString('indisponível', $messages[2]);
        $this->assertStringContainsString('sem resposta', $messages[3]);
        foreach ($messages as $m) {
            $this->assertStringNotContainsString('SEGREDO', $m);
        }
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('access_token', $key) && str_starts_with($r->url(), 'https://api-sandbox.asaas.com/v3/'));
    }

    public function test_connection_test_from_panel_masks_failure_and_reports_success(): void
    {
        Integration::create(['type' => 'asaas', 'active' => true, 'credentials' => ['api_key' => '$aact_SEGREDO_TESTE', 'environment' => 'production']]);
        Http::fake(['api.asaas.com/v3/myAccount/commercialInfo/' => Http::sequence()->push('', 401)->push(['name' => 'Empresa X', 'email' => 'financeiro@empresa.test'], 200)]);

        $this->post(route('superadmin.integrations.test', 'asaas'))->assertSessionHas('error', fn ($m) => str_contains($m, 'API key inválida') && ! str_contains($m, 'SEGREDO'));
        $this->assertFalse(Integration::where('type', 'asaas')->value('last_test_ok'));
        $this->post(route('superadmin.integrations.test', 'asaas'))->assertSessionHas('success', 'Conectado: Empresa X');
    }

    public function test_integration_validates_environment_and_overdue_days(): void
    {
        $this->put(route('superadmin.integrations.update', 'asaas'), ['active' => true, 'credentials' => ['environment' => 'producao']])->assertSessionHasErrors('credentials.environment');
        $this->put(route('superadmin.integrations.update', 'asaas'), ['active' => true, 'credentials' => ['overdue_days' => -1]])->assertSessionHasErrors('credentials.overdue_days');
        $this->put(route('superadmin.integrations.update', 'asaas'), ['active' => true, 'credentials' => ['api_key' => ' $aact_ abc ', 'environment' => 'production', 'overdue_days' => 7, 'webhook_token' => 'w']])->assertSessionHas('success');
        $this->assertSame('$aact_abc', Integration::where('type', 'asaas')->first()->credential('api_key'));
        $this->assertSame('production', config('services.asaas.environment'));
        $this->assertSame(7, config('services.asaas.overdue_days'));
        // A chave aparece mascarada na tela.
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('integrations.asaas.credentials.api_key', '••••_abc'));
    }

    // ---------------------------------------------------------------- cobranças pelo painel

    public function test_panel_subscribe_and_one_off_talk_to_asaas_with_values_in_reais(): void
    {
        $this->asaasOn();
        Http::fake([
            '*/customers' => Http::response(['id' => 'cus_1'], 200),
            '*/subscriptions' => Http::response(['id' => 'sub_1'], 200),
            '*/payments' => Http::response(['id' => 'pay_1', 'invoiceUrl' => 'https://asaas.test/i/pay_1'], 200),
        ]);
        $acc = Account::factory()->create(['document' => '12.345.678/0001-95']);
        $plan = Plan::factory()->create(['price' => 99.9, 'cycle' => 'yearly']);
        $due = now()->addDays(3)->toDateString();

        $this->post(route('superadmin.billing.subscribe'), ['account_id' => $acc->id, 'plan_id' => $plan->id, 'discount' => 9.9, 'courtesy' => false, 'billing_type' => 'PIX', 'next_due_date' => $due])->assertSessionHas('success');
        $this->assertSame('sub_1', Subscription::where('account_id', $acc->id)->value('asaas_subscription_id'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/subscriptions') && $r['value'] == 90.0 && $r['cycle'] === 'YEARLY' && $r['nextDueDate'] === $due && $r['customer'] === 'cus_1');

        $this->post(route('superadmin.billing.one-off'), ['account_id' => $acc->id, 'value' => 25.5, 'due_date' => $due, 'description' => 'Avulsa', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $p = Payment::where('account_id', $acc->id)->sole();
        $this->assertSame(['pay_1', 'https://asaas.test/i/pay_1', '25.50'], [$p->asaas_payment_id, $p->invoice_url, $p->value]);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments') && $r['value'] == 25.5 && $r['dueDate'] === $due && $r['externalReference'] === 'pay:'.$p->id);
        Http::assertSentCount(3); // cliente criado uma vez só
    }

    public function test_asaas_refusal_leaves_nothing_half_done(): void
    {
        $this->asaasOn();
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $old = Plan::factory()->create(['price' => 30]);
        $new = Plan::factory()->create(['price' => 60]);
        $acc->update(['plan_id' => $old->id]);
        $current = $acc->subscription()->create(['plan_id' => $old->id, 'status' => 'active', 'value' => 30, 'asaas_subscription_id' => 'sub_old']);
        Http::fake([
            '*/subscriptions' => Http::response(['errors' => [['description' => 'Cliente sem CPF/CNPJ.']]], 400),
            '*/payments' => Http::response(['errors' => [['description' => 'Data de vencimento inválida.']]], 400),
            '*' => Http::response([], 200),
        ]);

        $this->post(route('superadmin.billing.subscribe'), ['account_id' => $acc->id, 'plan_id' => $new->id, 'billing_type' => 'PIX', 'next_due_date' => now()->addDay()->toDateString()])
            ->assertSessionHas('error', 'Asaas: Cliente sem CPF/CNPJ.');
        $this->assertSame(1, Subscription::where('account_id', $acc->id)->count());
        $this->assertSame('active', $current->fresh()->status);
        $this->assertSame($old->id, $acc->fresh()->plan_id);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');

        $this->post(route('superadmin.billing.one-off'), ['account_id' => $acc->id, 'value' => 10, 'due_date' => now()->toDateString(), 'description' => 'X', 'billing_type' => 'PIX'])
            ->assertSessionHas('error', 'Asaas: Data de vencimento inválida.');
        $this->assertSame(0, Payment::count());
    }

    public function test_plan_change_cancels_previous_subscription_only_after_new_one(): void
    {
        $this->asaasOn();
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $acc->subscription()->create(['plan_id' => Plan::factory()->create()->id, 'status' => 'active', 'value' => 30, 'asaas_subscription_id' => 'sub_old']);
        Http::fake(['*/subscriptions' => Http::response(['id' => 'sub_new'], 200), '*/subscriptions/sub_old' => Http::response(['deleted' => true], 200)]);

        (new BillingService)->subscribe($acc, Plan::factory()->create(['price' => 50]), ['next_due_date' => now()->toDateString()]);
        $this->assertSame(['canceled', 'active'], Subscription::where('account_id', $acc->id)->orderBy('id')->pluck('status')->all());
        $sent = Http::recorded()->map(fn ($pair) => $pair[0]->method().' '.parse_url($pair[0]->url(), PHP_URL_PATH))->all();
        $this->assertSame(['POST /v3/subscriptions', 'DELETE /v3/subscriptions/sub_old'], $sent);
    }

    public function test_mark_paid_and_cancel_only_for_open_charges(): void
    {
        $this->asaasOn();
        Http::fake(['*/payments/pay_1/receiveInCash' => Http::response(['id' => 'pay_1', 'status' => 'RECEIVED_IN_CASH'], 200)]);
        $acc = Account::factory()->create();
        $p = Payment::create(['account_id' => $acc->id, 'value' => 40, 'due_date' => now(), 'status' => 'pending', 'asaas_payment_id' => 'pay_1']);

        $this->post(route('superadmin.billing.paid', $p))->assertSessionHas('success');
        $this->assertSame('received', $p->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/payments/pay_1/receiveInCash') && $r['value'] == 40.0 && $r['paymentDate'] === now('America/Sao_Paulo')->toDateString());

        // Paga não pode ser cancelada nem paga de novo (nada é enviado ao Asaas).
        $this->post(route('superadmin.billing.cancel', $p))->assertSessionHas('error');
        $this->post(route('superadmin.billing.paid', $p))->assertSessionHas('error');
        $this->assertSame('received', $p->fresh()->status);
        Http::assertSentCount(1);
    }

    public function test_billing_page_reflects_effective_config_and_local_overdue_days(): void
    {
        $this->get(route('superadmin.billing.index'))->assertInertia(fn ($p) => $p->where('asaasActive', false)->where('overdueDays', 0));
        // Dias salvos em Cobranças valem mesmo com o Asaas desligado (cobrança só local).
        $this->put(route('superadmin.billing.settings'), ['overdue_days' => 4])->assertSessionHas('success');
        $this->assertFalse((bool) Integration::where('type', 'asaas')->value('active'));
        $this->assertSame(4, config('services.asaas.overdue_days'));
        $this->asaasOn();
        $this->get(route('superadmin.billing.index'))->assertInertia(fn ($p) => $p->where('asaasActive', true)->where('overdueDays', 4));
        $this->put(route('superadmin.billing.settings'), ['overdue_days' => 500])->assertSessionHasErrors('overdue_days');
    }

    // ---------------------------------------------------------------- webhook

    public function test_webhook_rejects_without_configured_or_matching_token(): void
    {
        $acc = Account::factory()->create();
        $p = Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => now(), 'status' => 'pending', 'asaas_payment_id' => 'pay_1']);
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1'], '')->assertUnauthorized();
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1'], 'tok-errado')->assertUnauthorized();
        config(['services.asaas.webhook_token' => null]);
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1'], '')->assertUnauthorized();
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1'])->assertUnauthorized();
        $this->assertSame('pending', $p->fresh()->status);
    }

    public function test_webhook_ignores_unknown_and_malformed_events(): void
    {
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $this->hook('SUBSCRIPTION_CREATED', ['id' => 'pay_x', 'customer' => 'cus_1', 'value' => 10, 'dueDate' => '2026-12-01'])->assertOk();
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => 'texto'], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->postJson(route('webhooks.asaas'), ['event' => ['x'], 'payment' => []], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->hook('PAYMENT_RECEIVED', ['value' => 10])->assertOk();
        $this->hook('PAYMENT_CREATED', ['id' => 'pay_y', 'customer' => 'cus_1'])->assertOk(); // sem valor/vencimento
        $this->hook('PAYMENT_CREATED', ['id' => 'pay_z', 'customer' => 'cus_desconhecido', 'value' => 10, 'dueDate' => '2026-12-01'])->assertOk();
        $this->assertSame(0, Payment::count());
        $this->assertSame('active', $acc->fresh()->status);
    }

    public function test_webhook_mirrors_subscription_charge_once_and_is_idempotent(): void
    {
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $sub = $acc->subscription()->create(['plan_id' => Plan::factory()->create()->id, 'status' => 'active', 'value' => 50, 'asaas_subscription_id' => 'sub_1']);
        $data = ['id' => 'pay_1', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'value' => 49.9, 'dueDate' => '2026-12-10', 'status' => 'PENDING', 'billingType' => 'PIX', 'invoiceUrl' => 'https://asaas.test/i/1', 'description' => 'Plano X'];

        // PAYMENT_CREATED (evento sem status fixo) cria a cobrança pendente — antes gravava status nulo e dava erro 500.
        $this->hook('PAYMENT_CREATED', $data)->assertOk()->assertJson(['received' => true]);
        $this->hook('PAYMENT_CREATED', $data)->assertOk();
        $p = Payment::sole();
        $this->assertSame(['pending', $sub->id, '49.90', '2026-12-10', 'PIX'], [$p->status, $p->subscription_id, $p->value, $p->due_date->toDateString(), $p->billing_type]);

        $this->hook('PAYMENT_OVERDUE', ['status' => 'OVERDUE'] + $data)->assertOk();
        $this->assertSame('overdue', $p->fresh()->status);
        $this->assertSame('overdue', $sub->fresh()->status);

        $paid = ['status' => 'RECEIVED', 'paymentDate' => '2026-12-12'] + $data;
        $this->hook('PAYMENT_RECEIVED', $paid)->assertOk();
        $this->hook('PAYMENT_RECEIVED', $paid)->assertOk();
        $this->hook('PAYMENT_CONFIRMED', ['status' => 'CONFIRMED'] + $data)->assertOk();
        $this->assertSame(1, Payment::count());
        $this->assertSame(['received', '2026-12-12'], [$p->fresh()->status, $p->fresh()->paid_at->toDateString()]);
        // Dia do pagamento no Brasil (não 00:00 UTC, que em Brasília seria o dia anterior).
        $this->assertSame('12/12/2026', Dates::date($p->fresh()->paid_at));
        $this->assertSame('active', $sub->fresh()->status);

        // Entrega atrasada/fora de ordem não faz a cobrança paga voltar a vencida, nem a assinatura.
        $this->hook('PAYMENT_OVERDUE', ['status' => 'OVERDUE'] + $data)->assertOk();
        $this->hook('PAYMENT_UPDATED', ['status' => 'PENDING'] + $data)->assertOk();
        $this->assertSame('received', $p->fresh()->status);
        $this->assertSame('active', $sub->fresh()->status);

        // Estorno é final.
        $this->hook('PAYMENT_REFUNDED', ['status' => 'REFUNDED'] + $data)->assertOk();
        $this->hook('PAYMENT_RECEIVED', $paid)->assertOk();
        $this->assertSame('refunded', $p->fresh()->status);
    }

    public function test_webhook_status_mapping_and_deleted_charge(): void
    {
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $base = ['customer' => 'cus_1', 'value' => 10, 'dueDate' => '2026-12-01'];
        $cases = [
            ['PAYMENT_UPDATED', ['status' => 'OVERDUE'], 'overdue'],
            ['PAYMENT_UPDATED', ['status' => 'RECEIVED_IN_CASH'], 'received'],
            ['PAYMENT_UPDATED', ['status' => 'REFUND_IN_PROGRESS'], 'pending'],
            ['PAYMENT_DELETED', ['status' => 'PENDING', 'deleted' => true], 'canceled'],
            ['PAYMENT_BANK_SLIP_VIEWED', ['status' => 'CONFIRMED'], 'received'],
            ['PAYMENT_AWAITING_RISK_ANALYSIS', ['status' => 'AWAITING_RISK_ANALYSIS'], 'pending'],
        ];
        foreach ($cases as $i => [$event, $extra, $expected]) {
            $this->hook($event, ['id' => "pay_{$i}"] + $extra + $base)->assertOk();
            $this->assertSame($expected, Payment::where('asaas_payment_id', "pay_{$i}")->value('status'), $event);
        }

        // Cancelada não volta com evento comum; volta com PAYMENT_RESTORED.
        $this->hook('PAYMENT_OVERDUE', ['id' => 'pay_3', 'status' => 'OVERDUE'] + $base)->assertOk();
        $this->assertSame('canceled', Payment::where('asaas_payment_id', 'pay_3')->value('status'));
        $this->hook('PAYMENT_RESTORED', ['id' => 'pay_3', 'status' => 'PENDING'] + $base)->assertOk();
        $this->assertSame('pending', Payment::where('asaas_payment_id', 'pay_3')->value('status'));
    }

    public function test_webhook_links_local_charge_by_external_reference_without_crossing_accounts(): void
    {
        $a = Account::factory()->create(['asaas_customer_id' => 'cus_a']);
        $b = Account::factory()->create(['asaas_customer_id' => 'cus_b']);
        $local = Payment::create(['account_id' => $a->id, 'value' => 25, 'due_date' => '2026-12-01', 'status' => 'pending']);

        // Evento com a referência de A, mas do cliente de B: não vincula à cobrança de A.
        $this->hook('PAYMENT_CREATED', ['id' => 'pay_b', 'customer' => 'cus_b', 'externalReference' => 'pay:'.$local->id, 'value' => 25, 'dueDate' => '2026-12-01', 'status' => 'PENDING'])->assertOk();
        $this->assertNull($local->fresh()->asaas_payment_id);
        $this->assertSame($b->id, Payment::where('asaas_payment_id', 'pay_b')->value('account_id'));

        // Webhook que chega antes de gravarmos o id (corrida na criação) reaproveita a cobrança local.
        $this->hook('PAYMENT_CREATED', ['id' => 'pay_a', 'customer' => 'cus_a', 'externalReference' => 'pay:'.$local->id, 'value' => 25, 'dueDate' => '2026-12-01', 'status' => 'PENDING'])->assertOk();
        $this->assertSame('pay_a', $local->fresh()->asaas_payment_id);
        $this->assertSame(1, Payment::where('account_id', $a->id)->count());
    }

    public function test_webhook_runs_without_tenant_even_with_a_logged_user(): void
    {
        $other = User::factory()->create();
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $p = Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => now(), 'status' => 'pending', 'asaas_payment_id' => 'pay_1']);
        $this->actingAs($other)->hook('PAYMENT_RECEIVED', ['id' => 'pay_1', 'customer' => 'cus_1', 'status' => 'RECEIVED'])->assertOk();
        $this->assertNull(Tenant::id());
        $this->assertSame('received', $p->fresh()->status);
        $this->assertSame($acc->id, $p->fresh()->account_id);
    }

    // ---------------------------------------------------------------- suspensão por inadimplência

    /** O aviso de que os envios vão parar já saiu há 3 dias (AccountPausedTest): sem ele, nada para. */
    protected function warned(): void
    {
        Payment::query()->update(['overdue_warned_at' => now()->subDays(3)]);
    }

    public function test_suspension_respects_days_paid_accounts_and_superadmin_account(): void
    {
        $late = Account::factory()->create();
        $edge = Account::factory()->create();
        $paid = Account::factory()->create();
        $saAccount = $this->sa->account;
        // Datas no dia de Brasília (entre 00:00 e 03:00 UTC o "hoje" em UTC já é o dia seguinte).
        Payment::create(['account_id' => $late->id, 'value' => 10, 'due_date' => now('America/Sao_Paulo')->subDays(6)->toDateString(), 'status' => 'overdue']);
        Payment::create(['account_id' => $edge->id, 'value' => 10, 'due_date' => now('America/Sao_Paulo')->subDays(5)->toDateString(), 'status' => 'overdue']);
        Payment::create(['account_id' => $paid->id, 'value' => 10, 'due_date' => now()->subDays(30), 'status' => 'received', 'paid_at' => now()]);
        Payment::create(['account_id' => $saAccount->id, 'value' => 10, 'due_date' => now()->subDays(30), 'status' => 'overdue']);

        config(['services.asaas.overdue_days' => 0]);
        $this->artisan('billing:suspend-overdue')->expectsOutput('Contas suspensas: 0')->assertSuccessful();
        $this->assertSame('active', $late->fresh()->status);

        config(['services.asaas.overdue_days' => 5]);
        $this->warned();
        $this->artisan('billing:suspend-overdue')->expectsOutput('Contas suspensas: 1')->assertSuccessful();
        $this->assertSame('suspended', $late->fresh()->status);
        $this->assertSame('active', $edge->fresh()->status); // vencida há exatamente 5 dias: ainda não é "mais de 5"
        $this->assertSame('active', $paid->fresh()->status);
        $this->assertSame('active', $saAccount->fresh()->status);
        $this->assertDatabaseHas('activity_log', ['action' => 'suspended_overdue', 'target_type' => 'Account', 'target_id' => $late->id]);

        // Rodar de novo não suspende de novo.
        $this->artisan('billing:suspend-overdue')->expectsOutput('Contas suspensas: 0');
    }

    public function test_reactivates_only_automatic_suspension_after_all_overdue_are_settled(): void
    {
        config(['services.asaas.overdue_days' => 1]);
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $p1 = Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => now()->subDays(10), 'status' => 'overdue', 'asaas_payment_id' => 'pay_1']);
        $p2 = Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => now()->subDays(9), 'status' => 'overdue']);
        $this->warned();
        (new BillingService)->suspendOverdue(1);
        $this->assertSame('suspended', $acc->fresh()->status);

        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1', 'customer' => 'cus_1', 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame('suspended', $acc->fresh()->status); // ainda há outra vencida
        $this->post(route('superadmin.billing.paid', $p2))->assertSessionHas('success');
        $this->assertSame('active', $acc->fresh()->status);
        $this->assertNull($acc->fresh()->suspended_at);
        $this->assertNull($acc->fresh()->setting(BillingService::SUSPENSION_MARK));

        // Suspensa manualmente pelo Superadmin: pagamento não reativa.
        $manual = Account::factory()->create(['asaas_customer_id' => 'cus_2']);
        Payment::create(['account_id' => $manual->id, 'value' => 10, 'due_date' => now()->subDays(10), 'status' => 'overdue', 'asaas_payment_id' => 'pay_3']);
        $this->post(route('superadmin.accounts.status', $manual), ['status' => 'suspended']);
        $this->assertSame('suspended', $manual->fresh()->status);
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_3', 'customer' => 'cus_2', 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame('suspended', $manual->fresh()->status);
    }

    public function test_local_charges_become_overdue_and_suspend_without_asaas(): void
    {
        // Asaas desligado: nenhum webhook marca a cobrança local como vencida; o agendador faz isso.
        $acc = Account::factory()->create();
        $sub = $acc->subscription()->create(['plan_id' => Plan::factory()->create()->id, 'status' => 'active', 'value' => 30]);
        $late = Payment::create(['account_id' => $acc->id, 'subscription_id' => $sub->id, 'value' => 30, 'due_date' => now('America/Sao_Paulo')->subDays(6)->toDateString(), 'status' => 'pending']);
        $today = Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => now('America/Sao_Paulo')->toDateString(), 'status' => 'pending']);
        // Cobrança do Asaas segue só pelo webhook (o Asaas decide quando vence).
        $remote = Payment::create(['account_id' => Account::factory()->create()->id, 'value' => 10, 'due_date' => now()->subDays(10), 'status' => 'pending', 'asaas_payment_id' => 'pay_r']);

        config(['services.asaas.overdue_days' => 0]);
        $this->artisan('billing:suspend-overdue')->expectsOutput('Contas suspensas: 0');
        $this->assertSame(['overdue', 'pending', 'pending'], [$late->fresh()->status, $today->fresh()->status, $remote->fresh()->status]);
        $this->assertSame('overdue', $sub->fresh()->status);
        $this->assertSame('active', $acc->fresh()->status);

        config(['services.asaas.overdue_days' => 5]);
        $this->warned();
        $this->artisan('billing:suspend-overdue')->expectsOutput('Contas suspensas: 1');
        $this->assertSame('suspended', $acc->fresh()->status);

        // Baixa manual da cobrança local: assinatura e conta voltam a ativas.
        $this->post(route('superadmin.billing.paid', $late))->assertSessionHas('success');
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame('active', $acc->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_refused_subscription_keeps_pending_checkout_order(): void
    {
        $this->asaasOn();
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $plan = Plan::factory()->create(['price' => 60]);
        $pending = Subscription::create(['account_id' => $acc->id, 'plan_id' => $plan->id, 'status' => 'pending', 'value' => 60, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_pend']);
        $open = Payment::create(['account_id' => $acc->id, 'subscription_id' => $pending->id, 'value' => 60, 'due_date' => now(), 'status' => 'pending', 'asaas_payment_id' => 'pay_pend']);
        Http::fake(['*/subscriptions' => Http::sequence()->push(['errors' => [['description' => 'Recusada.']]], 400)->push(['id' => 'sub_new'], 200),
            '*/subscriptions/sub_pend/payments' => Http::response(['data' => []]), '*/subscriptions/sub_pend' => Http::response(['deleted' => true], 200)]);
        $form = ['account_id' => $acc->id, 'plan_id' => $plan->id, 'billing_type' => 'PIX', 'next_due_date' => now()->addDay()->toDateString()];

        // Recusada pelo Asaas: o pedido da contratação online continua aberto, aqui e lá.
        $this->post(route('superadmin.billing.subscribe'), $form)->assertSessionHas('error', 'Asaas: Recusada.');
        $this->assertSame(['pending', 'pending'], [$pending->fresh()->status, $open->fresh()->status]);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');

        // Aceita: só então o pedido é cancelado (lá e aqui).
        $this->post(route('superadmin.billing.subscribe'), $form)->assertSessionHas('success');
        $this->assertSame(['canceled', 'canceled'], [$pending->fresh()->status, $open->fresh()->status]);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_pend'));
    }

    public function test_received_this_month_uses_display_timezone(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 01:00:00', 'UTC')); // 30/11 22:00 em Brasília
        $acc = Account::factory()->create();
        Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => '2026-11-30', 'status' => 'received', 'paid_at' => now()]);
        Payment::create(['account_id' => $acc->id, 'value' => 7, 'due_date' => '2026-10-31', 'status' => 'received', 'paid_at' => Carbon::parse('2026-11-01 01:00:00', 'UTC')]); // 31/10 em Brasília
        $this->get(route('superadmin.billing.index'))->assertInertia(fn ($p) => $p->where('stats.received_month', 10)->where('stats.received_month_count', 1));
    }

    public function test_canceled_checkout_order_is_never_the_subscription_in_force(): void
    {
        // Conta paga (sub_old no Asaas) que trocou a forma de pagamento na contratação online: o pedido Pix foi cancelado
        // e o de boleto foi pago. A assinatura anterior precisa ser cancelada (aqui e no Asaas): antes, o pedido cancelado
        // (id maior) passava por "assinatura em vigor" e o cliente seguia cobrado pelas duas.
        $this->asaasOn();
        Http::fake(['*/subscriptions/sub_old' => Http::response(['deleted' => true])]);
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $old = Plan::factory()->create(['price' => 30]);
        $new = Plan::factory()->create(['price' => 300, 'cycle' => 'yearly']);
        $acc->update(['plan_id' => $old->id]);
        $current = $acc->subscription()->create(['plan_id' => $old->id, 'status' => 'active', 'value' => 30, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_old']);
        Subscription::create(['account_id' => $acc->id, 'plan_id' => $new->id, 'status' => 'canceled', 'value' => 300, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_pix']);
        $order = Subscription::create(['account_id' => $acc->id, 'plan_id' => $new->id, 'status' => 'pending', 'value' => 300, 'billing_type' => 'BOLETO', 'asaas_subscription_id' => 'sub_boleto', 'next_due_date' => Dates::today()]);

        $this->assertSame($current->id, $acc->fresh()->subscription->id);
        $this->get(route('superadmin.accounts.show', $acc))->assertInertia(fn ($p) => $p->where('account.subscription.status', 'active'));

        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_b', 'customer' => 'cus_1', 'subscription' => 'sub_boleto', 'value' => 300, 'dueDate' => Dates::today(), 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame(['canceled', 'active'], [$current->fresh()->status, $order->fresh()->status]);
        $this->assertSame($new->id, $acc->fresh()->plan_id);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_old'));
    }

    public function test_panel_subscription_replaces_the_one_in_force_even_after_a_canceled_order(): void
    {
        $this->asaasOn();
        Http::fake(['*/subscriptions/sub_old' => Http::response(['deleted' => true]), '*/subscriptions' => Http::response(['id' => 'sub_new']), '*/payments' => Http::response(['id' => 'pay_1'])]);
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $current = $acc->subscription()->create(['plan_id' => Plan::factory()->create()->id, 'status' => 'active', 'value' => 30, 'asaas_subscription_id' => 'sub_old']);
        $canceledOrder = Subscription::create(['account_id' => $acc->id, 'plan_id' => $current->plan_id, 'status' => 'canceled', 'value' => 30, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_pix']);

        // Avulsa fica ligada à assinatura em vigor, não ao pedido cancelado.
        $this->post(route('superadmin.billing.one-off'), ['account_id' => $acc->id, 'value' => 10, 'due_date' => Dates::today(), 'description' => 'Avulsa', 'billing_type' => 'PIX'])->assertSessionHas('success');
        $this->assertSame($current->id, Payment::sole()->subscription_id);

        $this->post(route('superadmin.billing.subscribe'), ['account_id' => $acc->id, 'plan_id' => Plan::factory()->create(['price' => 50])->id, 'billing_type' => 'PIX', 'next_due_date' => Dates::today()])->assertSessionHas('success');
        $this->assertSame('canceled', $current->fresh()->status);
        $this->assertSame('canceled', $canceledOrder->fresh()->status);
        $this->assertSame(1, Subscription::where('account_id', $acc->id)->where('status', 'active')->count());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_old'));
    }

    public function test_one_subscription_in_force_per_account_even_with_leftover_duplicates(): void
    {
        // Duas em vigor (sobra do erro acima ou de trocas simultâneas): a ativação do pedido pago e a troca pelo painel
        // deixam só uma, cancelando as outras aqui e no Asaas.
        $this->asaasOn();
        Http::fake(['*/subscriptions/sub_*' => Http::response(['deleted' => true]), '*/subscriptions' => Http::response(['id' => 'sub_panel'])]);
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $plan = Plan::factory()->create(['price' => 30]);
        $a = $acc->subscription()->create(['plan_id' => $plan->id, 'status' => 'active', 'value' => 30, 'asaas_subscription_id' => 'sub_a']);
        $b = $acc->subscription()->create(['plan_id' => $plan->id, 'status' => 'overdue', 'value' => 30, 'asaas_subscription_id' => 'sub_b']);
        $order = Subscription::create(['account_id' => $acc->id, 'plan_id' => $plan->id, 'status' => 'pending', 'value' => 30, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_order']);

        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_o', 'customer' => 'cus_1', 'subscription' => 'sub_order', 'value' => 30, 'dueDate' => Dates::today(), 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame(['canceled', 'canceled', 'active'], [$a->fresh()->status, $b->fresh()->status, $order->fresh()->status]);
        foreach (['sub_a', 'sub_b'] as $id) {
            Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), "/subscriptions/{$id}"));
        }

        // Pelo painel: a anterior e a duplicada saem.
        $dup = $acc->subscription()->create(['plan_id' => $plan->id, 'status' => 'courtesy', 'value' => 30, 'courtesy' => true]);
        $this->post(route('superadmin.billing.subscribe'), ['account_id' => $acc->id, 'plan_id' => $plan->id, 'billing_type' => 'PIX', 'next_due_date' => Dates::today()])->assertSessionHas('success');
        $this->assertSame(['canceled', 'canceled'], [$order->fresh()->status, $dup->fresh()->status]);
        $this->assertSame(1, Subscription::where('account_id', $acc->id)->whereNotIn('status', ['pending', 'canceled'])->count());
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_order'));
    }

    public function test_next_due_date_follows_the_subscription_charges(): void
    {
        $this->asaasOn();
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $monthly = $acc->subscription()->create(['plan_id' => Plan::factory()->create(['cycle' => 'monthly'])->id, 'status' => 'active', 'value' => 30, 'asaas_subscription_id' => 'sub_1', 'next_due_date' => '2026-12-10']);
        $base = ['customer' => 'cus_1', 'subscription' => 'sub_1', 'value' => 30];

        // Paga: o próximo vencimento passa para o ciclo seguinte (antes ficava no 1º vencimento para sempre).
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1', 'dueDate' => '2026-12-10', 'status' => 'RECEIVED', 'paymentDate' => '2026-12-09'] + $base)->assertOk();
        $this->assertSame('2027-01-10', $monthly->fresh()->next_due_date->toDateString());
        // Reentrega ou evento atrasado não mexe; a mensalidade seguinte gerada pelo Asaas confirma a data.
        $this->hook('PAYMENT_CONFIRMED', ['id' => 'pay_1', 'dueDate' => '2026-12-10', 'status' => 'CONFIRMED'] + $base)->assertOk();
        $this->hook('PAYMENT_CREATED', ['id' => 'pay_2', 'dueDate' => '2027-01-10', 'status' => 'PENDING'] + $base)->assertOk();
        $this->assertSame('2027-01-10', $monthly->fresh()->next_due_date->toDateString());
        // Vencimento adiado no Asaas: acompanha.
        $this->hook('PAYMENT_UPDATED', ['id' => 'pay_2', 'dueDate' => '2027-01-15', 'status' => 'PENDING'] + $base)->assertOk();
        $this->assertSame('2027-01-15', $monthly->fresh()->next_due_date->toDateString());

        // Avulsa ligada à assinatura aqui, mas que o Asaas não diz ser dela, não muda o vencimento.
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_x', 'customer' => 'cus_1', 'value' => 99, 'dueDate' => '2027-03-01', 'status' => 'RECEIVED'])->assertOk();
        Payment::where('asaas_payment_id', 'pay_x')->update(['subscription_id' => $monthly->id]);
        $this->hook('PAYMENT_UPDATED', ['id' => 'pay_x', 'customer' => 'cus_1', 'value' => 99, 'dueDate' => '2027-03-01', 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame('2027-01-15', $monthly->fresh()->next_due_date->toDateString());

        // Contratação online anual paga: o plano é ativado e o próximo vencimento fica um ano depois.
        $acc2 = Account::factory()->create(['asaas_customer_id' => 'cus_2']);
        $order = Subscription::create(['account_id' => $acc2->id, 'plan_id' => Plan::factory()->create(['cycle' => 'yearly', 'price' => 299])->id, 'status' => 'pending', 'value' => 299, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_2', 'next_due_date' => '2026-11-11']);
        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_3', 'customer' => 'cus_2', 'subscription' => 'sub_2', 'value' => 299, 'dueDate' => '2026-11-11', 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame(['active', '2027-11-11'], [$order->fresh()->status, $order->fresh()->next_due_date->toDateString()]);
        $this->get(route('superadmin.billing.index', ['tab' => 'subscriptions']))
            ->assertInertia(fn ($p) => $p->where('subscriptions.data', fn ($subs) => collect($subs)->firstWhere('id', $order->id)['next_due_date'] === '2027-11-11'));
    }

    public function test_abandoned_checkout_charge_does_not_block_reactivation(): void
    {
        // A cobrança vencida de um pedido ainda não pago não suspende (o plano nem mudou); também não pode impedir a
        // reativação quando a conta quita o que de fato devia.
        $acc = Account::factory()->create(['asaas_customer_id' => 'cus_1']);
        $sub = $acc->subscription()->create(['plan_id' => Plan::factory()->create()->id, 'status' => 'active', 'value' => 30, 'asaas_subscription_id' => 'sub_1']);
        $order = Subscription::create(['account_id' => $acc->id, 'plan_id' => Plan::factory()->create()->id, 'status' => 'pending', 'value' => 300, 'billing_type' => 'PIX', 'asaas_subscription_id' => 'sub_pix']);
        Payment::create(['account_id' => $acc->id, 'subscription_id' => $sub->id, 'value' => 30, 'due_date' => now('America/Sao_Paulo')->subDays(10)->toDateString(), 'status' => 'overdue', 'asaas_payment_id' => 'pay_1']);
        Payment::create(['account_id' => $acc->id, 'subscription_id' => $order->id, 'value' => 300, 'due_date' => now('America/Sao_Paulo')->subDays(8)->toDateString(), 'status' => 'overdue', 'asaas_payment_id' => 'pay_pix']);
        $this->asaasOn();
        Http::fake(['*/payments/pay_1' => Http::response(['id' => 'pay_1', 'status' => 'OVERDUE', 'customer' => 'cus_1', 'subscription' => 'sub_1'])]);

        $this->warned();
        $this->assertSame(1, (new BillingService)->suspendOverdue(5));
        $this->assertSame('suspended', $acc->fresh()->status);

        $this->hook('PAYMENT_RECEIVED', ['id' => 'pay_1', 'customer' => 'cus_1', 'subscription' => 'sub_1', 'status' => 'RECEIVED'])->assertOk();
        $this->assertSame('active', $acc->fresh()->status);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseHas('activity_log', ['action' => 'reactivated_paid', 'target_type' => 'Account', 'target_id' => $acc->id]);
    }

    public function test_suspension_and_reactivation_are_in_the_account_history(): void
    {
        config(['services.asaas.overdue_days' => 1]);
        $acc = Account::factory()->create();
        $p = Payment::create(['account_id' => $acc->id, 'value' => 10, 'due_date' => now('America/Sao_Paulo')->subDays(5)->toDateString(), 'status' => 'overdue']);
        $this->warned();
        $this->artisan('billing:suspend-overdue')->expectsOutput('Contas suspensas: 1');
        $this->post(route('superadmin.billing.paid', $p))->assertSessionHas('success');

        // No histórico da própria conta (antes: sem conta pelo agendador e na conta do Superadmin pela baixa manual).
        $this->assertSame([$acc->id, $acc->id], ActivityLog::whereIn('action', ['suspended_overdue', 'reactivated_paid'])->orderBy('id')->pluck('account_id')->all());
        $this->get(route('superadmin.accounts.show', $acc))
            ->assertInertia(fn ($page) => $page->where('activity', fn ($rows) => collect($rows)->pluck('action')->intersect(['suspended_overdue', 'reactivated_paid'])->count() === 2));
        $this->get(route('superadmin.accounts.show', $this->sa->account))
            ->assertInertia(fn ($page) => $page->where('activity', fn ($rows) => ! collect($rows)->contains('action', 'reactivated_paid')));
    }

    public function test_suspension_command_is_scheduled_daily(): void
    {
        // O agendamento (bootstrap/app.php, withSchedule) é registrado quando o Artisan inicia.
        $this->artisan('schedule:list')->assertSuccessful();
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'billing:suspend-overdue'));
        $this->assertNotNull($event);
        $this->assertSame('0 3 * * *', $event->expression);
    }
}
