<?php

namespace Tests\Feature;

use App\Http\Controllers\Superadmin\TeamController;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\FeatureOverride;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\SupportConversation;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappReply;
use App\Services\FeatureManager;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Support\AppSupport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Superadmin › Atendimento com módulo próprio (superadmin.support): a migração que preserva o acesso de hoje, as rotas,
 * o número do menu, os avisos e e-mails à equipe, a triagem por filas (?fila=) e o resumo da conta ao lado da conversa,
 * que respeita os módulos de quem vê.
 */
class SupportModuleTest extends TestCase
{
    /** Permissões como a Equipe grava: um ajuste explícito (ligado ou desligado) por módulo. */
    protected function member(array $modules, array $attributes = []): User
    {
        $user = User::factory()->superadmin()->create($attributes);
        foreach (array_keys(TeamController::MODULES) as $key) {
            FeatureOverride::updateOrCreate(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $user->id], ['enabled' => in_array($key, $modules, true)]);
        }
        app(FeatureManager::class)->flush();

        return $user;
    }

    protected function waiting(array $attributes = []): SupportConversation
    {
        return SupportConversation::create($attributes + ['wa_id' => '55119'.random_int(10000000, 99999999), 'mode' => 'human', 'last_message_at' => now(), 'last_inbound_at' => now(), 'last_preview' => 'Quero falar com alguém']);
    }

    public function test_migration_keeps_the_atendimento_for_integrations_and_gives_it_to_the_support_profile(): void
    {
        $old = fn (array $modules) => tap(User::factory()->superadmin()->create(), function (User $u) use ($modules) {
            foreach (['superadmin.accounts', 'superadmin.users', 'superadmin.plans', 'superadmin.billing', 'superadmin.integrations', 'superadmin.system', 'superadmin.team'] as $key) {
                FeatureOverride::create(['feature_key' => $key, 'scope' => 'user', 'scope_id' => $u->id, 'enabled' => in_array($key, $modules, true)]);
            }
        });
        $full = User::factory()->superadmin()->create(); // sem ajustes: tudo pelo padrão global, inclusive Integrações
        $ops = $old(['superadmin.integrations', 'superadmin.system']);
        $support = $old(['superadmin.accounts', 'superadmin.users']);
        $finance = $old(['superadmin.accounts', 'superadmin.plans', 'superadmin.billing']);
        $custom = $old(['superadmin.accounts', 'superadmin.users', 'superadmin.billing']);
        $customer = User::factory()->create();
        DB::table('features')->where('key', 'superadmin.support')->delete();

        (require database_path('migrations/2026_11_17_120000_add_support_module_to_superadmin.php'))->up();
        app(FeatureManager::class)->flush();

        $this->assertDatabaseHas('features', ['key' => 'superadmin.support', 'area' => 'superadmin']);
        $this->assertTrue(feature('superadmin.support', $full->fresh()), 'acesso total: já tinha pelas Integrações');
        $this->assertTrue(feature('superadmin.support', $ops->fresh()), 'Operações (Integrações) continua atendendo');
        $this->assertTrue(feature('superadmin.support', $support->fresh()), 'o perfil Suporte ganha o Atendimento');
        $this->assertFalse(feature('superadmin.support', $finance->fresh()), 'Financeiro não ganha sem querer');
        $this->assertFalse(feature('superadmin.support', $custom->fresh()), 'personalizado sem Integrações não ganha');
        $this->assertSame(5, FeatureOverride::where('feature_key', 'superadmin.support')->count(), 'um ajuste explícito por membro da equipe');
        $this->assertDatabaseMissing('feature_overrides', ['feature_key' => 'superadmin.support', 'scope_id' => $customer->id]);
    }

    public function test_the_atendimento_needs_the_support_module_not_the_integrations(): void
    {
        $c = $this->waiting();
        $agent = $this->member(['superadmin.accounts', 'superadmin.users', 'superadmin.support']);
        $this->actingAs($agent)->get(route('superadmin.support.index'))->assertOk()->assertInertia(fn ($p) => $p->component('Superadmin/Support/Index')->where('support_waiting', 1));
        $this->getJson(route('superadmin.whatsapp.chat.show', $c))->assertOk();
        $this->put(route('superadmin.whatsapp.assistant.update'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->get(route('superadmin.integrations.index'))->assertForbidden();
        $this->get(route('superadmin.whatsapp.index'))->assertForbidden();

        $ops = $this->member(['superadmin.integrations', 'superadmin.system']);
        $this->actingAs($ops)->get(route('superadmin.support.index'))->assertForbidden();
        $this->getJson(route('superadmin.whatsapp.chat.index'))->assertForbidden();
        $this->put(route('superadmin.whatsapp.assistant.update'), ['enabled' => false])->assertForbidden();
        // Sem o módulo, o menu nem recebe o número.
        $this->get(route('superadmin.whatsapp.index'))->assertOk()->assertInertia(fn ($p) => $p->where('support_waiting', null)->where('features', fn ($f) => collect($f)->get('superadmin.support') === false));
    }

    public function test_support_notices_and_emails_go_only_to_who_has_the_module(): void
    {
        $agent = $this->member(['superadmin.support'], ['email' => 'atende@sa.test']);
        $finance = $this->member(['superadmin.billing'], ['email' => 'financeiro@sa.test']);
        $maria = User::factory()->create(['name' => 'Maria Souza']);
        $c = SupportConversation::create(['channel' => 'app', 'user_id' => $maria->id, 'account_id' => $maria->account_id, 'name' => 'Maria Souza']);

        app(PlatformAlerts::class)->supportApp($c, 'Preciso de ajuda', 'Pedido para falar com a equipe');
        $this->assertSame(1, UserNotification::where('user_id', $agent->id)->where('type', 'platform.support_app')->count());
        $this->assertSame(0, UserNotification::where('user_id', $finance->id)->where('type', '!=', 'platform.security')->count(), 'sem o módulo Atendimento');
        $this->assertSame(['atende@sa.test'], AppSupport::teamEmails()->all());
    }

    public function test_triage_queues_filter_the_list_and_keep_the_counters(): void
    {
        $me = $this->member(array_keys(TeamController::MODULES));
        $other = User::factory()->superadmin()->create();
        $waiting = $this->waiting(['wa_id' => '5511911110001']);
        $mine = $this->waiting(['wa_id' => '5511911110002', 'assigned_to' => $me->id]);
        $theirs = $this->waiting(['wa_id' => '5511911110003', 'assigned_to' => $other->id, 'unread' => 2]);
        $ai = SupportConversation::create(['wa_id' => '5511911110004', 'mode' => 'ai', 'unread' => 1, 'last_message_at' => now()->subMinute()]);

        $this->actingAs($me);
        $ids = fn (?string $fila) => collect($this->getJson(route('superadmin.whatsapp.chat.index', array_filter(['fila' => $fila])))->assertOk()->json('conversations'))->pluck('id')->sort()->values()->all();
        $this->assertSame([$waiting->id], $ids('aguardando'));
        $this->assertSame([$mine->id], $ids('comigo'));
        $this->assertSame(collect([$theirs->id, $ai->id])->sort()->values()->all(), $ids('nao-lidas'));
        $this->assertCount(4, $ids(null));
        $this->getJson(route('superadmin.whatsapp.chat.index', ['fila' => 'todas']))->assertUnprocessable();
        $this->getJson(route('superadmin.whatsapp.chat.index'))->assertJsonPath('counts', ['waiting' => 1, 'mine' => 1, 'unread' => 2]);

        // O link do Painel (?fila=aguardando) já abre a lista filtrada.
        $this->get(route('superadmin.support.index', ['fila' => 'aguardando']))->assertInertia(fn ($p) => $p->where('chat.queue', 'aguardando')->has('chat.conversations', 1)->where('chat.conversations.0.id', $waiting->id));
        $this->get(route('superadmin.support.index', ['fila' => 'outra']))->assertInertia(fn ($p) => $p->where('chat.queue', null)->has('chat.conversations', 4));
    }

    public function test_older_messages_keep_the_items_of_the_same_second_and_reject_an_invalid_date(): void
    {
        $c = SupportConversation::create(['wa_id' => '5511911110010', 'mode' => 'ai', 'last_message_at' => now(), 'last_inbound_at' => now()]);
        $this->actingAs($this->member(['superadmin.support']));
        // No mesmo segundo, a mensagem da pessoa e o registro de quem assumiu; depois, 59 mensagens (61 itens, a página tem 60).
        Carbon::setTestNow('2026-11-23 10:00:00');
        $first = WhatsappReply::create(['wamid' => 'wamid.P0', 'from' => '5511911110010', 'conversation_id' => $c->id, 'type' => 'text', 'text' => 'Primeira mensagem', 'intent' => 'text']);
        ActivityLog::record('whatsapp_takeover', $c);
        for ($i = 1; $i <= 59; $i++) {
            Carbon::setTestNow(Carbon::parse('2026-11-23 10:00:00')->addMinutes($i));
            WhatsappReply::create(['wamid' => "wamid.P{$i}", 'from' => '5511911110010', 'conversation_id' => $c->id, 'type' => 'text', 'text' => "Mensagem {$i}", 'intent' => 'text']);
        }

        $page = $this->getJson(route('superadmin.whatsapp.chat.show', $c))->assertOk()->assertJsonPath('has_more', true)->json('items');
        $this->assertCount(60, $page);
        $this->assertSame('event', $page[0]['kind'], 'o registro do primeiro segundo abre a página; a mensagem do mesmo segundo ficou de fora');
        $older = collect($this->getJson(route('superadmin.whatsapp.chat.show', ['conversation' => $c->id, 'before' => $page[0]['at']]))->assertOk()->json('items'))->pluck('key');
        $this->assertContains('in-'.$first->id, $older, 'a mensagem do mesmo segundo não se perde ao carregar as anteriores');

        // Data inválida: erro de validação, não erro do servidor.
        $this->getJson(route('superadmin.whatsapp.chat.show', ['conversation' => $c->id, 'before' => 'ontem à noite']))->assertUnprocessable()->assertJsonValidationErrors('before');
    }

    public function test_queue_counters_only_count_the_conversations_of_the_list(): void
    {
        $me = $this->member(['superadmin.support']);
        // Contato aberto pela Nova conversa (sem mensagens) e assumido antes do modelo: não aparece na lista nem nos números.
        $contact = SupportConversation::create(['wa_id' => '5511911110020', 'phone' => '5511911110020']);
        SupportConversation::create(['wa_id' => '5511911110021', 'mode' => 'human', 'unread' => 1]);
        $this->actingAs($me)->postJson(route('superadmin.whatsapp.chat.take', $contact))->assertOk()->assertJsonPath('counts', ['waiting' => 0, 'mine' => 0, 'unread' => 0]);
        $this->getJson(route('superadmin.whatsapp.chat.index', ['fila' => 'comigo']))->assertOk()->assertJsonCount(0, 'conversations');
        $this->get(route('superadmin.support.index'))->assertInertia(fn ($p) => $p->where('support_waiting', 0));

        $this->waiting(['wa_id' => '5511911110022']);
        $this->getJson(route('superadmin.whatsapp.chat.index'))->assertJsonPath('counts.waiting', 1);
    }

    public function test_account_summary_beside_the_conversation_follows_the_member_modules(): void
    {
        Carbon::setTestNow('2026-11-17 15:00:00');
        $plan = Plan::factory()->create(['name' => 'Profissional', 'max_envelopes_month' => 50]);
        $account = Account::factory()->create(['name' => 'Souza Advocacia', 'plan_id' => $plan->id]);
        $maria = User::factory()->create(['name' => 'Maria Souza', 'account_id' => $account->id, 'last_login_at' => now()->subDays(2)]);
        Payment::create(['account_id' => $account->id, 'value' => 99.9, 'due_date' => '2026-11-05', 'status' => 'overdue']);
        Payment::create(['account_id' => $account->id, 'value' => 99.9, 'due_date' => '2026-11-10', 'status' => 'overdue']);
        Payment::create(['account_id' => $account->id, 'value' => 50, 'due_date' => '2026-12-05', 'status' => 'pending']);
        // WhatsApp: o cadastro com o mesmo celular (pista, sem a identidade confirmada).
        $c = SupportConversation::create(['wa_id' => '5511987654321', 'user_id' => $maria->id, 'account_id' => $account->id, 'last_message_at' => now()]);

        $all = $this->member(array_keys(TeamController::MODULES));
        $summary = $this->actingAs($all)->getJson(route('superadmin.whatsapp.chat.show', $c))->assertOk()->json('summary');
        $this->assertSame(['id' => $maria->id, 'name' => 'Maria Souza', 'email' => $maria->email, 'last_login_at' => now()->subDays(2)->toIso8601String(), 'identity' => 'hint', 'can_impersonate' => true], $summary['user']);
        $this->assertSame(['id' => $account->id, 'name' => 'Souza Advocacia', 'active' => true, 'plan' => 'Profissional', 'status' => 'active', 'status_label' => 'Ativo', 'envelopes' => ['used' => 0, 'limit' => 50]], $summary['account']);
        $this->assertSame(['account_id' => $account->id, 'overdue_count' => 2, 'overdue_total' => 199.8, 'oldest_due' => '2026-11-05', 'days' => 12], $summary['billing']);

        // Só o Atendimento: a pessoa e o "Acessar como", sem a conta nem a cobrança.
        $agent = $this->member(['superadmin.support']);
        $summary = $this->actingAs($agent)->getJson(route('superadmin.whatsapp.chat.show', $c))->json('summary');
        $this->assertSame('Maria Souza', $summary['user']['name']);
        $this->assertNull($summary['account']);
        $this->assertNull($summary['billing']);

        // Cobranças sem Contas: a cobrança vencida, sem o uso da conta.
        $finance = $this->member(['superadmin.support', 'superadmin.billing']);
        $summary = $this->actingAs($finance)->getJson(route('superadmin.whatsapp.chat.show', $c))->json('summary');
        $this->assertNull($summary['account']);
        $this->assertSame(2, $summary['billing']['overdue_count']);

        // Conversa sem cadastro: sem resumo. Membro da equipe: sem "Acessar como".
        $unknown = SupportConversation::create(['wa_id' => '5511900000000', 'last_message_at' => now()]);
        $this->actingAs($all)->getJson(route('superadmin.whatsapp.chat.show', $unknown))->assertJsonPath('summary', null);
        $teamPhone = SupportConversation::create(['wa_id' => '5511900000001', 'user_id' => $agent->id, 'last_message_at' => now()]);
        $this->getJson(route('superadmin.whatsapp.chat.show', $teamPhone))->assertJsonPath('summary.user.can_impersonate', false);
    }
}
