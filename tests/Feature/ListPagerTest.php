<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\ShortUrl;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesShortLinks;
use Tests\TestCase;

/** Rodapé das listas (08/12/2026): toda listagem diz quantos itens cabem na página, para o "1–25 de 120" do paginador. */
class ListPagerTest extends TestCase
{
    use MakesShortLinks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->linksOn();
    }

    public static function lists(): array
    {
        return [
            'envelopes' => ['envelopes.index', [], 'envelopes', false],
            'modelos' => ['templates.index', [], 'templates', false],
            'envios em massa' => ['batches.index', [], 'batches', false],
            'contatos' => ['contacts.index', [], 'contacts', false],
            'links curtos' => ['links.index', [], 'links', false],
            'usuários da conta' => ['settings.users', [], 'users', false],
            'contas' => ['superadmin.accounts.index', [], 'accounts', true],
            'usuários' => ['superadmin.users.index', [], 'users', true],
            'links curtos dos clientes' => ['superadmin.short-links.index', [], 'links', true],
            'faturas' => ['superadmin.billing.index', [], 'payments', true],
            'assinaturas' => ['superadmin.billing.index', ['tab' => 'subscriptions'], 'subscriptions', true],
            'atividades' => ['superadmin.activity', [], 'logs', true],
            'SMS enviados' => ['superadmin.sms.index', ['tab' => 'messages'], 'messages', true],
            'falhas do SMS' => ['superadmin.sms.index', ['tab' => 'falhas'], 'failures', true],
            'falhas do WhatsApp' => ['superadmin.whatsapp.index', ['tab' => 'falhas'], 'failures', true],
        ];
    }

    #[DataProvider('lists')]
    public function test_every_list_says_how_many_items_fit_on_a_page(string $route, array $query, string $prop, bool $superadmin): void
    {
        $this->actingAs($superadmin ? User::factory()->superadmin()->create() : User::factory()->create());

        $meta = $this->get(route($route, $query))->assertOk()->viewData('page')['props'][$prop]['meta'];
        $this->assertGreaterThan(0, $meta['per_page'] ?? 0);
    }

    /** Quem exclui o último item da última página volta para a última que existe, e não para "Nenhum contato". */
    #[DataProvider('lists')]
    public function test_a_page_that_is_gone_opens_the_last_one(string $route, array $query, string $prop, bool $superadmin): void
    {
        $this->actingAs($user = $superadmin ? User::factory()->superadmin()->create() : User::factory()->create());
        $customer = User::factory()->create();
        $row = ['account_id' => $user->account_id, 'created_at' => now(), 'updated_at' => now()];
        Contact::create(['account_id' => $user->account_id, 'name' => 'Ana']);
        ShortUrl::create(['account_id' => $user->account_id ?? $customer->account_id, 'code' => 'promocao', 'custom' => true, 'url' => 'https://exemplo.com.br/']);
        foreach ([false, true] as $template) {
            Envelope::forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'is_template' => $template, 'status' => 'created']);
        }
        DB::table('envelope_batches')->insert($row + ['user_id' => $user->id, 'name' => 'Contratos', 'status' => 'done']);
        $sub = Subscription::create(['account_id' => $customer->account_id, 'plan_id' => Plan::value('id'), 'status' => 'active', 'value' => 10]);
        Payment::create(['account_id' => $customer->account_id, 'subscription_id' => $sub->id, 'value' => 10, 'due_date' => now()->toDateString(), 'status' => 'pending']);
        DB::table('sms_messages')->insert($row + ['to' => '5511987654321', 'action' => 'signing_invite', 'body' => 'x', 'status' => 'failed']);
        DB::table('whatsapp_messages')->insert($row + ['to' => '5511987654321', 'action' => 'signing_invite', 'status' => 'failed']);

        $list = $this->get(route($route, $query + [$prop === 'subscriptions' ? 'sub_page' : 'page' => 9]))->assertOk()->viewData('page')['props'][$prop];
        $this->assertSame(1, $list['meta']['current_page']);
        $this->assertNotEmpty($list['data']);
    }
}
