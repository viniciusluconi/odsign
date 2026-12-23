<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Support\Dates;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** Contratação online: site → /contratar → cadastro ou Plano e cobrança → Asaas; o plano só muda ao pagar. */
class CheckoutTest extends TestCase
{
    use TestPlans;

    protected Plan $free;

    protected Plan $firmaAnual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPlans();
        config(['services.asaas.key' => null, 'services.asaas.environment' => 'sandbox', 'services.asaas.webhook_token' => 'tok-123', 'services.asaas.overdue_days' => 0]);
        $this->free = Plan::where('name', 'Starter')->firstOrFail();
        $this->firmaAnual = Plan::where('name', 'Team Anual')->firstOrFail();
    }

    protected function admin(array $account = []): User
    {
        return User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $this->free->id] + $account)->id, 'phone_verified_at' => now()]);
    }

    /** Asaas falso: assinatura sub_1 com a 1ª cobrança pay_1 (situação e forma configuráveis). */
    protected function fakeAsaas(string $status = 'PENDING', string $billingType = 'PIX', array $extra = []): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        Http::fake($extra + [
            '*/customers' => Http::response(['id' => 'cus_1']),
            '*/subscriptions/sub_1/payments' => Http::response(['data' => [[
                'id' => 'pay_1', 'status' => $status, 'value' => 299, 'dueDate' => Dates::today(), 'invoiceUrl' => 'https://www.asaas.com/i/pay_1',
                'subscription' => 'sub_1', 'customer' => 'cus_1', 'billingType' => $billingType, 'description' => 'Plano Team Anual',
            ]]]),
            '*/subscriptions/sub_1' => Http::response(['deleted' => true]),
            '*/subscriptions' => Http::response(['id' => 'sub_1', 'creditCard' => ['creditCardNumber' => '1111', 'creditCardBrand' => 'VISA', 'creditCardToken' => 'tok_SECRETO']]),
            '*/payments/pay_1/pixQrCode' => Http::response(['encodedImage' => 'iVBORw0KGgo=', 'payload' => '00020126PIXCOPIAECOLA', 'expirationDate' => '2026-11-11 23:59:59']),
            '*/payments/pay_1/identificationField' => Http::response(['identificationField' => '34191.79001 01043.510047 91020.150008 1 99990000029900', 'nossoNumero' => '1', 'barCode' => '341']),
            '*/payments/pay_1' => Http::response(['id' => 'pay_1', 'bankSlipUrl' => 'https://www.asaas.com/b/pdf/pay_1']),
        ]);
    }

    /** Cartão de teste válido (Luhn) e titular. */
    protected function card(array $overrides = []): array
    {
        return $overrides + [
            'plan_id' => $this->firmaAnual->id,
            'method' => 'credit_card',
            'card_number' => '4111 1111 1111 1111',
            'card_expiry' => '12/'.substr((string) (now()->year + 3), 2),
            'card_cvv' => '023',
            'card_name' => 'MARIA SILVA',
            'holder_document' => '529.982.247-25',
            'holder_postal_code' => '01310-100',
            'holder_address_number' => '100',
            'holder_phone' => '(11) 99234-5678',
        ];
    }

    public function test_plan_page_sends_to_the_app_checkout_page_with_the_chosen_plan(): void
    {
        $admin = $this->admin();
        // Sem Asaas não há página de pagamento.
        $this->actingAs($admin)->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id]))->assertRedirect(route('settings.plan'));

        $this->fakeAsaas();
        $this->actingAs($admin)->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id]))
            ->assertInertia(fn (Assert $p) => $p->component('Settings/Checkout')
                ->where('planId', $this->firmaAnual->id)
                ->where('offer.yearly.plan_id', $this->firmaAnual->id)
                ->where('account.has_document', false)
                ->where('order', null));
        // Plano gratuito ou fora do catálogo volta para os planos.
        $this->actingAs($admin)->get(route('settings.plan.payment', ['plano' => $this->free->id]))->assertRedirect(route('settings.plan'));
        $this->actingAs($admin)->get(route('settings.plan.payment'))->assertRedirect(route('settings.plan'));
    }

    public function test_pix_checkout_shows_qr_code_in_the_app_and_activates_plan_only_after_payment(): void
    {
        $this->fakeAsaas();
        $admin = $this->admin();
        $account = $admin->account;

        // Sem CPF/CNPJ na conta: é pedido na hora (e validado).
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertJsonValidationErrors('document');
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix', 'document' => '111.111.111-11'])->assertJsonValidationErrors('document');

        $order = $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix', 'document' => '529.982.247-25'])
            ->assertOk()
            ->assertJsonPath('order.state', 'awaiting')
            ->assertJsonPath('order.method', 'pix')
            ->assertJsonPath('order.pix.payload', '00020126PIXCOPIAECOLA')
            ->assertJsonPath('order.pix.image', 'iVBORw0KGgo=')
            ->json('order');

        $account->refresh();
        $this->assertSame('529.982.247-25', $account->document);
        $this->assertSame($this->free->id, $account->plan_id, 'o plano só muda depois do pagamento');
        $pending = $account->pendingSubscription;
        $this->assertSame(['pending', $this->firmaAnual->id, 'sub_1', 'PIX'], [$pending->status, $pending->plan_id, $pending->asaas_subscription_id, $pending->billing_type]);
        $this->assertNull($account->subscription, 'pedido pendente não é a assinatura em vigor');
        $this->assertSame('pending', Payment::where('asaas_payment_id', 'pay_1')->value('status'));
        // Vencimento no dia de Brasília (entre 21h e 24h o dia em UTC já é o seguinte).
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions') && $r['cycle'] === 'YEARLY' && $r['billingType'] === 'PIX' && (float) $r['value'] === 299.0 && $r['nextDueDate'] === Dates::today());

        // Mesmo plano e forma de novo: reaproveita a cobrança (não cria outra assinatura).
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertJsonPath('order.id', $order['id']);
        Http::assertSentCount(4); // cliente, assinatura, cobranças e QR Code (cacheado na 2ª vez): nada mais
        // Voltar à página retoma o pedido.
        $this->actingAs($admin)->get(route('settings.plan.payment'))->assertInertia(fn (Assert $p) => $p->component('Settings/Checkout')->where('order.id', $order['id'])->where('order.state', 'awaiting'));

        // Pagamento confirmado pelo webhook: a situação vira "paid" e a conta muda de plano.
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 299, 'subscription' => 'sub_1', 'customer' => 'cus_1', 'paymentDate' => Dates::today()]], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->actingAs($admin)->getJson(route('settings.plan.payment.status', ['pedido' => $order['id']]))->assertJsonPath('order.state', 'paid');

        $account->refresh();
        $this->assertSame($this->firmaAnual->id, $account->plan_id);
        $this->assertSame('active', $account->subscription->status);
        $this->assertNull($account->pendingSubscription);
    }

    public function test_boleto_checkout_shows_digitable_line_and_pdf(): void
    {
        $this->fakeAsaas('PENDING', 'BOLETO');
        $admin = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'boleto'])
            ->assertOk()
            ->assertJsonPath('order.method', 'boleto')
            ->assertJsonPath('order.boleto.line', '34191.79001 01043.510047 91020.150008 1 99990000029900')
            ->assertJsonPath('order.boleto.pdf_url', 'https://www.asaas.com/b/pdf/pay_1')
            ->assertJsonPath('order.pix', null);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions') && $r['billingType'] === 'BOLETO' && $r['nextDueDate'] === Carbon::parse(Dates::today())->addDays(3)->toDateString());
    }

    public function test_card_checkout_sends_card_directly_without_tokenizing_or_storing_it_and_activates_on_approval(): void
    {
        $this->fakeAsaas('CONFIRMED', 'CREDIT_CARD');
        $admin = $this->admin(['document' => '529.982.247-25']);

        // Validação: número (Luhn), validade vencida, CVV, CEP e celular.
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card(['card_number' => '4111 1111 1111 1112', 'card_expiry' => '01/20', 'card_cvv' => '12', 'holder_postal_code' => '123', 'holder_phone' => '123']))
            ->assertJsonValidationErrors(['card_number', 'card_expiry', 'card_cvv', 'holder_postal_code', 'holder_phone']);
        $this->assertSame(0, Subscription::count());

        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())
            ->assertOk()
            ->assertJsonPath('order.state', 'paid')
            ->assertJsonMissingPath('order.card');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions')
            && $r['billingType'] === 'CREDIT_CARD'
            && $r['creditCard'] === ['holderName' => 'MARIA SILVA', 'number' => '4111111111111111', 'expiryMonth' => '12', 'expiryYear' => (string) (now()->year + 3), 'ccv' => '023']
            && $r['creditCardHolderInfo']['cpfCnpj'] === '52998224725' && $r['creditCardHolderInfo']['postalCode'] === '01310100'
            && $r['creditCardHolderInfo']['addressNumber'] === '100' && $r['creditCardHolderInfo']['phone'] === '11992345678'
            && $r['creditCardHolderInfo']['email'] === $admin->email
            && $r['remoteIp'] === '127.0.0.1' && ! isset($r['creditCardToken']));
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'tokenize'));

        $account = $admin->account->fresh();
        $this->assertSame($this->firmaAnual->id, $account->plan_id, 'cartão aprovado ativa o plano na hora');
        $this->assertSame(['active', 'CREDIT_CARD'], [$account->subscription->status, $account->subscription->billing_type]);
        // Plano anual pago hoje: o próximo vencimento é daqui a um ano (antes continuava mostrando o dia do pagamento).
        $nextYear = Carbon::parse(Dates::today())->addYearNoOverflow()->toDateString();
        $this->actingAs($admin)->get(route('settings.plan'))->assertInertia(fn (Assert $p) => $p->where('subscription.next_due_date', $nextYear));

        // Nada do cartão (nem o token devolvido pelo Asaas) fica no banco, no log de atividades ou na sessão.
        $dump = json_encode([DB::table('subscriptions')->get(), DB::table('payments')->get(), DB::table('activity_log')->get(), DB::table('accounts')->get(), session()->all()]);
        foreach (['4111111111111111', '4111 1111 1111 1111', 'tok_SECRETO', '"023"'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_refused_card_creates_nothing_and_repeated_refusals_are_paused(): void
    {
        $this->fakeAsaas('PENDING', 'CREDIT_CARD', ['*/subscriptions' => Http::response(['errors' => [['code' => 'invalid_creditCard', 'description' => 'Transação não autorizada. Verifique os dados do cartão de crédito e tente novamente.']]], 400)]);
        $admin = $this->admin(['document' => '529.982.247-25']);

        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, 'Transação não autorizada') && str_contains($m, 'Pix ou boleto') && ! str_contains($m, 'Asaas:'));
        $this->assertSame(0, Subscription::count());
        $this->assertSame($this->free->id, $admin->account->fresh()->plan_id);

        // A validação de entrada do cartão nunca volta como old input na sessão.
        $this->actingAs($admin)->post(route('settings.plan.checkout'), $this->card(['holder_postal_code' => 'x']));
        $this->assertNull(session()->getOldInput('card_number'));
        $this->assertNull(session()->getOldInput('card_cvv'));

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())->assertStatus(422);
        }
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())->assertStatus(429);
        // Pix continua liberado.
        $this->assertNotSame(429, $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->status());
    }

    /** Pagamento que falha é o que mais escreve no log: com o Asaas recusando, fora do ar ou devolvendo os dados, e com um erro nosso no meio. */
    public function test_the_card_never_reaches_the_log_or_the_database_when_the_payment_fails(): void
    {
        $log = storage_path('logs/cartao.log');
        config(['logging.default' => 'cartao', 'logging.channels.cartao' => ['driver' => 'single', 'path' => $log, 'level' => 'debug']]);
        $answers = [
            'recusado' => fn () => Http::response(['errors' => [['code' => 'invalid_creditCard', 'description' => 'Cartão recusado.']]], 400),
            'devolve os dados' => fn (HttpRequest $r) => Http::response(['errors' => [['description' => 'Dados inválidos: '.$r->body()]], 'request' => $r->data()], 400),
            'fora do ar' => fn (HttpRequest $r) => Http::response('<html>'.$r->body(), 503),
            'sem conexão' => fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
            'erro nosso' => fn () => throw new \LogicException('Falha interna no meio do pagamento'),
        ];
        foreach ($answers as $case => $answer) {
            Http::swap(new Factory);
            $this->fakeAsaas('PENDING', 'CREDIT_CARD', ['*/subscriptions' => $answer]);
            $this->actingAs($this->admin(['document' => '529.982.247-25']))->post(route('settings.plan.checkout'), $this->card());
            $this->assertNotSame('active', Subscription::latest('id')->value('status'), $case);
            $stored = collect(['subscriptions', 'payments', 'activity_log', 'accounts', 'user_notifications', 'jobs', 'failed_jobs', 'sessions', 'cache'])->map(fn (string $t) => DB::table($t)->get());
            $written = json_encode([$stored, session()->all()], JSON_UNESCAPED_SLASHES).(string) @file_get_contents($log);
            foreach (['4111 1111', '41111111', '"023"', 'ccv', '12/'.substr((string) (now()->year + 3), 2)] as $secret) {
                $this->assertStringNotContainsString($secret, $written, "{$case}: {$secret}");
            }
        }
        $this->assertStringContainsString('Falha interna no meio do pagamento', (string) file_get_contents($log), 'o log estava ligado');
        @unlink($log);
    }

    public function test_card_without_answer_from_asaas_is_never_retried_blindly_and_is_reconciled(): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        $found = false;
        Http::fake(function (HttpRequest $r) use (&$found) {
            $url = $r->url();
            if (str_ends_with($url, '/customers')) {
                return Http::response(['id' => 'cus_1']);
            }
            if ($r->method() === 'POST' && str_ends_with($url, '/subscriptions')) {
                throw new ConnectionException('timeout');
            }
            if (str_contains($url, '/subscriptions?')) {
                return Http::response(['data' => $found ? [['id' => 'sub_9', 'customer' => 'cus_1', 'externalReference' => $r['externalReference']]] : []]);
            }
            if (str_ends_with($url, '/subscriptions/sub_9/payments')) {
                return Http::response(['data' => [['id' => 'pay_9', 'status' => 'CONFIRMED', 'value' => 299, 'dueDate' => now()->toDateString(), 'subscription' => 'sub_9', 'customer' => 'cus_1', 'billingType' => 'CREDIT_CARD']]]);
            }

            return Http::response([], 404);
        });
        $admin = $this->admin(['document' => '529.982.247-25']);

        $order = $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())
            ->assertOk()->assertJsonPath('order.state', 'processing')->assertJsonPath('order.confirming', true)->json('order');
        $pending = Subscription::findOrFail($order['id']);
        $this->assertSame(['pending', null], [$pending->status, $pending->asaas_subscription_id], 'o pedido fica aguardando conferência');

        // Nova tentativa enquanto não se sabe o resultado: recusada (nada de cobrança dupla).
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'confirmando'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/subscriptions?') && $r['externalReference'] === 'sub:'.$order['id'] && $r['customer'] === 'cus_1');
        $this->assertSame(1, Subscription::count());

        // O Asaas tinha criado e cobrado: a consulta acha a assinatura pela referência e ativa o plano.
        $found = true;
        $this->actingAs($admin)->getJson(route('settings.plan.payment.status', ['pedido' => $order['id']]))->assertJsonPath('order.state', 'paid');
        $this->assertSame('sub_9', $pending->fresh()->asaas_subscription_id);
        $this->assertSame($this->firmaAnual->id, $admin->account->fresh()->plan_id);
    }

    public function test_card_attempt_that_never_reached_asaas_is_discarded_after_a_few_minutes(): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        Http::fake(['*/subscriptions?*' => Http::response(['data' => []])]);
        $admin = $this->admin(['document' => '529.982.247-25', 'asaas_customer_id' => 'cus_1']);
        $sub = Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $this->firmaAnual->id, 'status' => 'pending', 'value' => 299, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'CREDIT_CARD', 'next_due_date' => now()->toDateString()]);

        $this->actingAs($admin)->getJson(route('settings.plan.payment.status', ['pedido' => $sub->id]))->assertJsonPath('order.state', 'processing');
        $this->travel(4)->minutes();
        $this->actingAs($admin)->getJson(route('settings.plan.payment.status', ['pedido' => $sub->id]))->assertJsonPath('order.state', 'canceled');
        $this->assertSame('canceled', $sub->fresh()->status);

        // Pedido de outra conta não aparece.
        $other = $this->admin();
        $this->actingAs($other)->getJson(route('settings.plan.payment.status', ['pedido' => $sub->id]))->assertNotFound();
    }

    public function test_pending_order_can_be_replaced_or_canceled_and_never_suspends_the_account(): void
    {
        $this->fakeAsaas();
        $admin = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertOk();
        $pending = $admin->account->fresh()->pendingSubscription;

        // Cobrança do pedido vencida há dias não suspende: o plano nem mudou.
        Payment::where('subscription_id', $pending->id)->update(['status' => 'overdue', 'due_date' => now()->subDays(20)->toDateString()]);
        $this->assertSame(0, app(BillingService::class)->suspendOverdue(5));
        $this->assertSame('active', $admin->account->fresh()->status);

        $this->actingAs($admin)->post(route('settings.plan.cancel'))->assertRedirect(route('settings.plan'));
        $this->assertSame('canceled', $pending->fresh()->status);
        $this->assertSame('canceled', Payment::where('subscription_id', $pending->id)->value('status'));
        $this->assertSame($this->free->id, $admin->account->fresh()->plan_id);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_1'));
    }

    public function test_checkout_is_refused_without_payment_gateway_or_for_non_purchasable_plans(): void
    {
        $admin = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'indisponível'));
        $this->assertSame(0, Subscription::count());

        $this->fakeAsaas();
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'cheque'])->assertJsonValidationErrors('method');
        $this->firmaAnual->update(['purchasable' => false]);
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'não está disponível'));
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->free->id, 'method' => 'pix'])->assertStatus(422);
        $this->assertSame(0, Subscription::count());

        // Só administradores da conta.
        $sender = User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender', 'phone_verified_at' => now()]);
        $this->actingAs($sender)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertForbidden();
    }

    public function test_simultaneous_checkouts_of_the_same_account_never_create_two_orders(): void
    {
        $this->fakeAsaas();
        config(['services.asaas.checkout_lock_wait' => 0]);
        $admin = $this->admin(['document' => '529.982.247-25']);

        // Outro envio da mesma conta em andamento (a trava está com ele): este espera e, sem a vez, nada cria.
        $lock = Cache::lock(BillingService::CHECKOUT_LOCK.$admin->account_id, 150);
        $this->assertTrue($lock->get());
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Aguarde um instante'));
        $this->assertSame(0, Subscription::count());
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions'));

        // Com a vez, o envio seguinte cria o pedido; um terceiro (clique duplo) reaproveita o mesmo Pix.
        $lock->release();
        $id = $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertOk()->json('order.id');
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertJsonPath('order.id', $id);
        $this->assertSame(1, Subscription::where('account_id', $admin->account_id)->count());

        // A trava é por conta: com a desta presa, outra conta contrata normalmente.
        $this->assertTrue($lock->get(), 'a trava é solta ao terminar');
        $other = $this->admin(['document' => '529.982.247-25']);
        $this->actingAs($other)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])->assertOk();
        $lock->release();
    }

    public function test_paid_order_cancels_any_other_order_left_pending(): void
    {
        $this->fakeAsaas('PENDING', 'PIX', ['*/subscriptions/sub_old' => Http::response(['deleted' => true])]);
        $admin = $this->admin(['document' => '529.982.247-25', 'asaas_customer_id' => 'cus_1']);
        $order = fn (string $remote) => Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $this->firmaAnual->id, 'status' => 'pending', 'value' => 299, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'PIX', 'next_due_date' => Dates::today(), 'asaas_subscription_id' => $remote]);
        // Sobra de uma corrida antiga: dois pedidos aguardando pagamento na mesma conta.
        $old = $order('sub_old');
        $paid = $order('sub_1');

        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 299, 'dueDate' => Dates::today(), 'subscription' => 'sub_1', 'customer' => 'cus_1', 'paymentDate' => Dates::today()]], ['asaas-access-token' => 'tok-123'])->assertOk();

        $this->assertSame(['active', 'canceled'], [$paid->fresh()->status, $old->fresh()->status]);
        $this->assertSame($this->firmaAnual->id, $admin->account->fresh()->plan_id);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/subscriptions/sub_old'));

        // Reentrega do mesmo pagamento: nada muda (o pedido já é a assinatura em vigor).
        $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED', 'payment' => ['id' => 'pay_1', 'status' => 'RECEIVED', 'value' => 299, 'subscription' => 'sub_1', 'customer' => 'cus_1']], ['asaas-access-token' => 'tok-123'])->assertOk();
        $this->assertSame(1, Subscription::where('account_id', $admin->account_id)->where('status', 'active')->count());
        $this->assertSame(1, Payment::where('asaas_payment_id', 'pay_1')->count());
    }

    public function test_canceling_an_unconfirmed_card_order_checks_the_asaas_first(): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        $found = false;
        Http::fake(function (HttpRequest $r) use (&$found) {
            $url = $r->url();
            if (str_contains($url, '/subscriptions?')) {
                return Http::response(['data' => $found ? [['id' => 'sub_9', 'customer' => 'cus_1', 'externalReference' => $r['externalReference']]] : []]);
            }
            if (str_ends_with($url, '/subscriptions/sub_9/payments')) {
                return Http::response(['data' => [['id' => 'pay_9', 'status' => 'CONFIRMED', 'value' => 299, 'dueDate' => Dates::today(), 'subscription' => 'sub_9', 'customer' => 'cus_1', 'billingType' => 'CREDIT_CARD']]]);
            }

            return Http::response([], 404);
        });
        $admin = $this->admin(['document' => '529.982.247-25', 'asaas_customer_id' => 'cus_1']);
        $sub = Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $this->firmaAnual->id, 'status' => 'pending', 'value' => 299, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'CREDIT_CARD', 'next_due_date' => Dates::today()]);

        // Administrador de outra conta não vê nem cancela o pedido.
        $other = $this->admin();
        $this->actingAs($other)->post(route('settings.plan.cancel'))->assertSessionHas('error', 'Não há pedido aguardando pagamento.');
        $this->assertSame('pending', $sub->fresh()->status);

        // Ainda sem resposta do Asaas: não cancela às cegas (a cobrança pode ter passado).
        $this->actingAs($admin)->post(route('settings.plan.cancel'))->assertSessionHas('error', fn ($m) => str_contains($m, 'confirmando'));
        $this->assertSame('pending', $sub->fresh()->status);

        // O Asaas tinha cobrado: a conferência ativa o plano em vez de cancelar.
        $found = true;
        $this->actingAs($admin)->post(route('settings.plan.cancel'))->assertSessionHas('success', fn ($m) => str_contains($m, 'já está ativo'));
        $this->assertSame(['active', 'sub_9'], [$sub->fresh()->status, $sub->fresh()->asaas_subscription_id]);
        $this->assertSame($this->firmaAnual->id, $admin->account->fresh()->plan_id);
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'DELETE');
    }

    public function test_asaas_failures_that_are_not_the_card_do_not_count_as_refusals_and_hide_details(): void
    {
        config(['services.asaas.key' => '$aact_TESTE']);
        Http::preventStrayRequests();
        $mode = 'unauthorized';
        Http::fake(function (HttpRequest $r) use (&$mode) {
            if (str_ends_with($r->url(), '/customers')) {
                return Http::response(['id' => 'cus_1']);
            }
            if ($r->method() === 'POST' && str_ends_with($r->url(), '/subscriptions')) {
                return match ($mode) {
                    'unauthorized' => Http::response([], 401),
                    default => Http::response(['errors' => [['description' => 'o valor mínimo de uma cobrança é R$ 5,00.']]], 400),
                };
            }

            return Http::response([], 404);
        });
        $admin = $this->admin(['document' => '529.982.247-25']);

        // Chave inválida: mensagem genérica (sem "HTTP" nem "API key"), sem orientação de cartão e sem contar como recusa.
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($admin)->postJson(route('settings.plan.checkout'), $this->card())
                ->assertStatus(422)->assertJsonPath('message', 'Não foi possível processar o pagamento agora. Tente de novo em alguns minutos.');
        }
        $this->assertSame(0, RateLimiter::attempts('checkout-card-refused:'.$admin->account_id));
        $this->assertSame(0, Subscription::count());

        // Regra do Asaas (400) fora do cartão: a descrição dele, com inicial maiúscula.
        $mode = 'rule';
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix'])
            ->assertStatus(422)->assertJsonPath('message', 'O valor mínimo de uma cobrança é R$ 5,00.');
        $this->assertSame(0, Subscription::count());
    }

    public function test_a_deleted_plan_is_not_purchasable_and_document_reaches_the_existing_customer(): void
    {
        $this->fakeAsaas('PENDING', 'PIX', ['*/customers/cus_1' => Http::response(['id' => 'cus_1'])]);
        // Cliente do Asaas criado antes, sem CPF/CNPJ (assinatura pelo painel antes do cadastro completo).
        $admin = $this->admin(['asaas_customer_id' => 'cus_1']);

        $trashed = Plan::factory()->create(['name' => 'Antigo', 'price' => 99, 'is_public' => true, 'purchasable' => true]);
        $trashed->delete();
        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $trashed->id, 'method' => 'pix', 'document' => '529.982.247-25'])->assertJsonValidationErrors('plan_id');
        $this->actingAs($admin)->get(route('settings.plan.payment', ['plano' => $trashed->id]))->assertRedirect(route('settings.plan'));
        $this->get(route('checkout.start', $trashed->id))->assertNotFound();

        $this->actingAs($admin)->postJson(route('settings.plan.checkout'), ['plan_id' => $this->firmaAnual->id, 'method' => 'pix', 'document' => '529.982.247-25'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/customers/cus_1') && $r['cpfCnpj'] === '52998224725');
        Http::assertNotSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/customers'));
    }

    public function test_site_entry_sends_only_admins_to_plan_and_billing_and_never_to_plans_off_sale(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('checkout.start', $this->firmaAnual->id))->assertRedirect(route('settings.plan', ['plano' => $this->firmaAnual->id]));

        // Quem não administra a conta não contrata (nem abre Plano e cobrança ou a página de pagamento).
        $sender = User::factory()->create(['account_id' => $admin->account_id, 'role' => 'sender', 'phone_verified_at' => now()]);
        $this->actingAs($sender)->get(route('checkout.start', $this->firmaAnual->id))->assertRedirect(route('home'))->assertSessionHas('error');
        $this->actingAs($sender)->get(route('settings.plan'))->assertForbidden();
        $this->actingAs($sender)->get(route('settings.plan.payment', ['plano' => $this->firmaAnual->id]))->assertForbidden();
        $this->actingAs($sender)->post(route('settings.plan.cancel'))->assertForbidden();

        // Plano fora de venda: volta para os planos, sem levar a escolha.
        $this->firmaAnual->update(['active' => false]);
        $this->actingAs($admin)->get(route('checkout.start', $this->firmaAnual->id))->assertRedirect(route('settings.plan'));
        $this->actingAs($admin)->get(route('settings.plan', ['plano' => $this->firmaAnual->id]))->assertInertia(fn (Assert $p) => $p->where('selected', null));
    }

    public function test_superadmin_edits_site_fields_and_quick_toggle_keeps_them(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $firma = Plan::where('name', 'Team')->first();
        $base = ['name' => 'Team Anual', 'price' => 279, 'cycle' => 'yearly', 'active' => true];

        $this->put(route('superadmin.plans.update', $this->firmaAnual), $base + ['is_public' => true, 'purchasable' => true, 'sort_order' => 5, 'badge' => 'Melhor custo-benefício', 'description' => 'Para quem quer economizar.', 'benefits' => ['Suporte por e-mail', ' '], 'cta_label' => 'Quero este', 'monthly_plan_id' => $firma->id])->assertSessionHasNoErrors();
        $plan = $this->firmaAnual->fresh();
        $this->assertSame(['Melhor custo-benefício', ['Suporte por e-mail'], 'Quero este', $firma->id], [$plan->badge, $plan->benefits, $plan->cta_label, $plan->monthly_plan_id]);

        // "Tirar de venda" manda só os campos básicos: os textos do site ficam.
        $this->put(route('superadmin.plans.update', $plan), ['name' => 'Team Anual', 'price' => 279, 'cycle' => 'yearly', 'active' => false])->assertSessionHasNoErrors();
        $this->assertSame('Melhor custo-benefício', $plan->fresh()->badge);

        // O "mesmo plano no mensal" precisa ser um plano mensal.
        $this->put(route('superadmin.plans.update', $plan), $base + ['monthly_plan_id' => $plan->id])->assertSessionHasErrors('monthly_plan_id');
    }
}
