<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\SupportConversation;
use App\Models\User;
use App\Services\FeatureManager;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Busca global do Superadmin e as buscas das listas de Clientes e Usuários (CPF, CNPJ e celular só pelos dígitos). */
class SuperadminSearchTest extends TestCase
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

    public function test_document_is_compared_by_digits_both_ways(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $formatted = Account::factory()->create(['name' => 'Formatada', 'document' => '12.345.678/0001-90']);
        $plain = Account::factory()->create(['name' => 'Sem pontos', 'document' => '98765432000110']);
        $this->assertSame('12345678000190', $formatted->document_digits);
        // O documento continua como foi digitado.
        $this->assertSame('12.345.678/0001-90', $formatted->fresh()->document);

        $ids = fn (string $q) => collect($this->get(route('superadmin.accounts.index', ['q' => $q]))->viewData('page')['props']['accounts']['data'])->pluck('id')->all();
        $this->assertSame([$formatted->id], $ids('12345678000190'));
        $this->assertSame([$plain->id], $ids('98.765.432/0001-10'));
        $this->assertSame([$formatted->id], $ids('345.678'));

        $this->getJson(route('superadmin.search.accounts', ['q' => '98765432']))->assertOk()->assertJsonPath('0.id', $plain->id)->assertJsonPath('0.detail', fn ($d) => str_contains((string) $d, '98.765.432/0001-10'));
    }

    public function test_migration_fills_existing_accounts(): void
    {
        $id = DB::table('accounts')->insertGetId(['name' => 'Antiga', 'document' => '123.456.789-09', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(DB::table('accounts')->where('id', $id)->value('document_digits'));
        (require database_path('migrations/2026_11_17_110000_add_document_digits_to_accounts.php'))->up();
        $this->assertSame('12345678909', DB::table('accounts')->where('id', $id)->value('document_digits'));
    }

    public function test_clients_list_finds_by_people_of_the_account_and_users_by_phone(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $acc = Account::factory()->create(['name' => 'Imobiliária Norte']);
        $person = User::factory()->create(['account_id' => $acc->id, 'email' => 'ana.souza@norte.test', 'phone' => '+55 (11) 98765-4321']);
        Account::factory()->create(['name' => 'Outra']);

        $accounts = $this->get(route('superadmin.accounts.index', ['q' => 'ana.souza@norte']))->viewData('page')['props']['accounts']['data'];
        $this->assertSame([$acc->id], collect($accounts)->pluck('id')->all());
        $accounts = $this->get(route('superadmin.accounts.index', ['q' => '(11) 98765-4321']))->viewData('page')['props']['accounts']['data'];
        $this->assertSame([$acc->id], collect($accounts)->pluck('id')->all());

        $users = $this->get(route('superadmin.users.index', ['q' => '11 98765 4321']))->viewData('page')['props']['users']['data'];
        $this->assertSame([$person->id], collect($users)->pluck('id')->all());
        // O filtro de conta traz o nome (o seletor busca as contas no servidor, sem a lista inteira).
        $this->get(route('superadmin.users.index', ['account' => $acc->id]))->assertInertia(fn ($p) => $p->where('filters.account_name', 'Imobiliária Norte')->missing('accounts'));
    }

    public function test_global_search_groups_follow_the_modules(): void
    {
        $acc = Account::factory()->create(['name' => 'Cartório Central', 'document' => '11.222.333/0001-81']);
        $client = User::factory()->create(['account_id' => $acc->id, 'name' => 'Cláudia Central']);
        Payment::create(['account_id' => $acc->id, 'value' => 99, 'due_date' => now()->toDateString(), 'status' => 'pending', 'asaas_payment_id' => 'pay_central123']);
        $conv = SupportConversation::create(['channel' => 'whatsapp', 'wa_id' => '5511912345678', 'phone' => '5511912345678', 'name' => 'Central Contato', 'mode' => 'ai', 'last_message_at' => now()]);

        // Conversas: módulo próprio do Atendimento (superadmin.support).
        $this->actingAs($this->member(['superadmin.accounts', 'superadmin.users', 'superadmin.billing', 'superadmin.support']));
        $all = $this->getJson(route('superadmin.search', ['q' => 'central']))->assertOk();
        $all->assertJsonPath('accounts.0.id', $acc->id)->assertJsonPath('accounts.0.url', route('superadmin.accounts.show', $acc->id))
            ->assertJsonPath('users.0.id', $client->id)
            ->assertJsonPath('payments.0.url', route('superadmin.billing.index', ['q' => 'pay_central123']))
            ->assertJsonPath('conversations.0.id', $conv->id)
            ->assertJsonPath('conversations.0.url', route('superadmin.support.index', ['conversa' => $conv->id]));
        $this->getJson(route('superadmin.search', ['q' => '11222333000181']))->assertJsonPath('accounts.0.id', $acc->id);
        $this->getJson(route('superadmin.search', ['q' => '(11) 91234-5678']))->assertJsonPath('conversations.0.id', $conv->id);

        // Só Cobranças: nada de clientes, pessoas ou conversas.
        $this->actingAs($this->member(['superadmin.billing']));
        $res = $this->getJson(route('superadmin.search', ['q' => 'central']))->assertOk();
        $this->assertSame([], $res->json('accounts'));
        $this->assertSame([], $res->json('users'));
        $this->assertSame([], $res->json('conversations'));
        $this->assertCount(1, $res->json('payments'));
        // O seletor de conta vale para Cobranças; para quem só tem Integrações, não.
        $this->getJson(route('superadmin.search.accounts', ['q' => 'cart']))->assertOk()->assertJsonPath('0.id', $acc->id);
        $this->actingAs($this->member(['superadmin.integrations']));
        $this->getJson(route('superadmin.search.accounts', ['q' => 'cart']))->assertForbidden();

        $this->getJson(route('superadmin.search', ['q' => 'c']))->assertExactJson(['accounts' => [], 'users' => [], 'payments' => [], 'envelopes' => [], 'conversations' => []]);
    }

    public function test_envelope_by_id_leads_to_the_account(): void
    {
        $client = User::factory()->create();
        $this->actingAs($client)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::withoutGlobalScopes()->where('account_id', $client->account_id)->sole();

        $this->actingAs(User::factory()->superadmin()->create());
        $this->getJson(route('superadmin.search', ['q' => substr($envelope->id, 0, 8)]))
            ->assertJsonPath('envelopes.0.id', $envelope->id)
            ->assertJsonPath('envelopes.0.url', route('superadmin.accounts.show', $client->account_id));
        $this->getJson(route('superadmin.search.people', ['q' => $client->email]))->assertJsonPath('0.id', $client->id);
    }
}
