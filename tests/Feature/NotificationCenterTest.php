<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\AppRelease;
use App\Models\Coupon;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\EnvelopeProof;
use App\Models\FeatureOverride;
use App\Models\Integration;
use App\Models\OauthClient;
use App\Models\OauthConnection;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\WhatsappMessage;
use App\Models\WhatsappTemplate;
use App\Services\Billing\BillingService;
use App\Services\Billing\FreePlanService;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\TrialService;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\IntegrationConfigurator;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\OAuth\OAuthConnections;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Central de notificações (sino do cabeçalho): avisos do ciclo do envelope para o remetente e para o usuário da conta
 * que é destinatário, preferências por tipo e canal, lista e marcações do painel, limites do plano, cobranças e os
 * avisos da plataforma para a equipe do Superadmin.
 */
class NotificationCenterTest extends TestCase
{
    protected function sendEnvelope(User $sender, array $recipients, array $extra = []): Envelope
    {
        $before = Envelope::withoutGlobalScopes()->pluck('id');
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::withoutGlobalScopes()->whereNotIn('id', $before)->sole();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), $extra + ['subject' => 'Contrato de locação', 'signing_order_enabled' => true, 'recipients' => $recipients, 'send' => true])
            ->assertSessionHasNoErrors();

        return $env->fresh('recipients');
    }

    protected function signer(string $name, string $email, int $order = 1): array
    {
        return ['type' => 'signer', 'name' => $name, 'email' => $email, 'routing_order' => $order, 'channel' => 'email', 'auth_method' => 'link'];
    }

    /** Destinatário abre e assina pelo link pessoal (sem login). */
    protected function sign(Recipient $r): void
    {
        auth()->logout();
        $t = $r->fresh()->issueToken();
        $this->get(route('signing.show', $t))->assertOk();
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
    }

    protected function open(Recipient $r): void
    {
        auth()->logout();
        $this->get(route('signing.show', $r->fresh()->issueToken()))->assertOk();
    }

    /** @return array<string, mixed> o aviso como o painel mostra */
    protected function presented(User $u, string $type): array
    {
        return NotificationCatalog::present(UserNotification::where('user_id', $u->id)->where('type', $type)->latest('id')->firstOrFail());
    }

    public function test_sender_and_colleague_follow_the_envelope_from_the_bell(): void
    {
        $sender = User::factory()->create(['name' => 'Carla Dias']);
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id, 'name' => 'Bruno Lima', 'email' => 'bruno@empresa.test']);
        $env = $this->sendEnvelope($sender, [$this->signer('Ana Souza', 'ana@externo.test'), $this->signer('Bruno Lima', 'BRUNO@empresa.test', 2)]);
        [$ana, $bruno] = [$env->recipients[0], $env->recipients[1]];
        $this->assertSame(0, UserNotification::count(), 'quem envia não recebe aviso da própria ação e o 2º ainda não foi convidado');

        $this->travel(1)->minutes();
        $this->open($ana);
        $viewed = UserNotification::where('user_id', $sender->id)->where('type', 'envelope.viewed')->sole();
        $this->assertNotNull($viewed->seen_at, 'abertura é informativa: entra na lista sem acender o sino');
        $this->assertNotNull($viewed->read_at, 'e já lida, para as não lidas ficarem só com o que importa');
        $this->assertSame(['unseen' => 0, 'unread' => 0], app(NotificationCenter::class)->summary($sender));

        $this->travel(1)->minutes();
        $this->sign($ana);
        $signed = $this->presented($sender, 'envelope.signed');
        $this->assertSame('Ana Souza assinou “Contrato de locação”', $signed['title']);
        $this->assertSame('Ana Souza', $signed['actor']);
        $this->assertSame('Aguardando Bruno Lima.', $signed['body']);
        $this->assertSame(route('envelopes.show', $env->id, false), $signed['url']);
        $this->assertFalse($signed['external']);
        $action = $this->presented($colleague, 'envelope.action_required');
        $this->assertSame('Carla Dias enviou “Contrato de locação” para você assinar', $action['title']);
        $this->assertFalse($action['read']);

        $this->travel(1)->minutes();
        $this->open($bruno);
        $merged = $this->presented($sender, 'envelope.viewed');
        $this->assertSame('Bruno Lima e Ana Souza abriram “Contrato de locação”', $merged['title'], 'mesma notificação, a mais recente primeiro');
        $this->assertSame(2, $merged['count']);
        $this->assertSame(1, UserNotification::where('user_id', $sender->id)->where('type', 'envelope.viewed')->count());

        $this->travel(1)->minutes();
        $this->sign($bruno);
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertSame(1, UserNotification::where('user_id', $sender->id)->where('type', 'envelope.signed')->count(), 'a última assinatura vira "concluído"');
        $this->assertSame('“Contrato de locação” foi concluído', $this->presented($sender, 'envelope.completed')['title']);
        $this->assertTrue($this->presented($colleague, 'envelope.action_required')['read'], 'a parte dele terminou: sai das não lidas');
        $this->assertSame(0, UserNotification::where('user_id', $colleague->id)->where('type', '!=', 'envelope.action_required')->count());

        // Lista do painel: mais recente primeiro (o aviso agrupado subiu quando Bruno abriu).
        $this->actingAs($sender)->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonPath('items.0.type', 'envelope.completed')
            ->assertJsonPath('items.1.type', 'envelope.viewed')
            ->assertJsonPath('items.2.type', 'envelope.signed')
            ->assertJsonPath('summary', ['unseen' => 2, 'unread' => 2])
            ->assertJsonPath('next', null);
    }

    public function test_sender_who_also_signs_is_told_only_when_their_turn_comes(): void
    {
        $sender = User::factory()->create(['name' => 'Carla Dias', 'email' => 'carla@empresa.test']);
        // Envio sem sessão (API, rotina): o remetente na primeira ordem é quem está enviando.
        $first = $this->sendEnvelope($sender, [$this->signer('Carla Dias', 'carla@empresa.test'), $this->signer('Ana Souza', 'ana@externo.test', 2)], ['send' => false]);
        auth()->logout();
        app(EnvelopeService::class)->send($first->fresh());
        $this->assertSame('sent', $first->fresh()->status);
        $this->assertSame(0, UserNotification::where('type', 'envelope.action_required')->count());

        $later = $this->sendEnvelope($sender, [$this->signer('Ana Souza', 'ana@externo.test'), $this->signer('Carla Dias', 'carla@empresa.test', 2)]);
        $this->assertSame(0, UserNotification::where('type', 'envelope.action_required')->count());
        $this->sign($later->recipients[0]);
        $this->assertSame('Chegou a sua vez de assinar “Contrato de locação”', $this->presented($sender, 'envelope.action_required')['title']);
        $this->assertSame('Agora é a sua vez.', $this->presented($sender, 'envelope.signed')['body']);
    }

    public function test_decline_reaches_the_sender_with_the_reason_and_closes_the_colleague_request(): void
    {
        $sender = User::factory()->create();
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id, 'email' => 'colega@empresa.test']);
        $env = $this->sendEnvelope($sender, [$this->signer('Colega', 'colega@empresa.test'), $this->signer('Ana Souza', 'ana@externo.test', 2)]);
        $this->assertFalse($this->presented($colleague, 'envelope.action_required')['read']);

        auth()->logout();
        $t = $env->recipients[0]->issueToken();
        $this->get(route('signing.show', $t));
        $this->post(route('signing.decline', $t), ['reason' => 'Valor diferente do combinado'])->assertSessionHasNoErrors();

        $declined = $this->presented($sender, 'envelope.declined');
        $this->assertSame('Colega recusou “Contrato de locação”', $declined['title']);
        $this->assertSame('Motivo: Valor diferente do combinado. O envelope foi encerrado.', $declined['body']);
        $this->assertSame('danger', $declined['tone']);
        $this->assertTrue($this->presented($colleague, 'envelope.action_required')['read']);
    }

    public function test_preferences_turn_off_bell_and_email_but_not_mandatory_notices(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->get(route('settings.notifications'))->assertOk()->assertInertia(fn ($p) => $p->component('Settings/Notifications')
            ->where('groups.0.key', 'action')->where('groups.1.key', 'envelopes')->where('groups.2.key', 'account')
            ->where('groups.1.types.0.key', 'envelope.viewed')->where('groups.1.types.0.email', true)
            ->where('groups.1.types.1.key', 'envelope.signed')->where('groups.1.types.1.email', null));

        $this->put(route('settings.notifications.update'), [
            'app' => ['envelope.signed' => false, 'envelope.viewed' => true, 'billing.payment_overdue' => false],
            'email' => ['envelope.completed' => false, 'envelope.signed' => false],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['app' => ['envelope:signed' => false], 'email' => ['envelope:completed' => false]], $sender->fresh()->notification_preferences);
        $this->assertTrue(NotificationCatalog::wants($sender->fresh(), 'billing.payment_overdue'), 'cobrança vencida é obrigatória');

        Mail::fake();
        $env = $this->sendEnvelope($sender->fresh(), [$this->signer('Ana', 'ana@externo.test'), $this->signer('Beto', 'beto@externo.test', 2)]);
        $this->sign($env->recipients[0]);
        $this->sign($env->recipients[1]);
        $this->assertSame(0, UserNotification::where('type', 'envelope.signed')->count());
        $this->assertSame(1, UserNotification::where('user_id', $sender->id)->where('type', 'envelope.completed')->count(), 'o sino continua');
        Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($sender->email) && str_starts_with($m->mailSubject, 'Concluído'));
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('ana@externo.test') && str_starts_with($m->mailSubject, 'Concluído'));
    }

    public function test_the_viewed_email_follows_only_the_sender_preference_and_the_old_account_opt_out_is_kept(): void
    {
        // Conta com o antigo "Aviso de abertura" desligado: quem não tinha escolhido continua sem o e-mail.
        $sender = User::factory()->create();
        $sender->account->update(['settings' => ['notify' => ['viewed' => false]]]);
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id, 'notification_preferences' => ['app' => ['envelope:signed' => false]]]);
        $elsewhere = User::factory()->create();
        (require database_path('migrations/2026_11_17_130100_keep_viewed_email_off_in_user_preferences.php'))->up();
        $this->assertFalse(NotificationCatalog::wants($sender->fresh(), 'envelope.viewed', 'email'));
        $this->assertSame(['app' => ['envelope:signed' => false], 'email' => ['envelope:viewed' => false]], $colleague->fresh()->notification_preferences);
        $this->assertTrue(NotificationCatalog::wants($elsewhere->fresh(), 'envelope.viewed', 'email'));

        // Um controle só: a preferência. Dados da empresa não tem mais a opção, e ligar a preferência basta.
        $this->actingAs($sender->fresh())->get(route('settings.account'))->assertInertia(fn ($p) => $p->component('Settings/Account')->missing('account.notify_viewed'));
        $this->get(route('settings.notifications'))->assertInertia(fn ($p) => $p->where('groups.1.types.0.key', 'envelope.viewed')->where('groups.1.types.0.email', false)->missing('groups.1.types.0.email_note'));
        $this->put(route('settings.notifications.update'), ['app' => [], 'email' => ['envelope.viewed' => true]])->assertSessionHasNoErrors();
        $this->assertTrue(NotificationCatalog::wants($sender->fresh(), 'envelope.viewed', 'email'));
        $env = $this->sendEnvelope($sender->fresh(), [$this->signer('Ana Souza', 'ana@externo.test')]);
        $this->open($env->recipients[0]);
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($sender->email) && $m->mailSubject === 'Ana Souza visualizou: Contrato de locação');
    }

    public function test_panel_lists_marks_and_keeps_each_inbox_private(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();
        $center = app(NotificationCenter::class);
        foreach (range(1, 3) as $i) {
            $this->travel(1)->minutes();
            $center->send($u, 'envelope.completed', ['envelope' => "Contrato {$i}"], 'envelope', "e{$i}");
        }
        $center->send($u, 'plan.limit_warning', ['used' => 8, 'limit' => 10, 'month' => '2026-11'], 'account', 1);
        $center->send($other, 'envelope.completed', ['envelope' => 'Alheio'], 'envelope', 'x');
        $this->actingAs($u);

        $page = $this->getJson(route('notifications.feed', ['limit' => 2]))->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.type', 'plan.limit_warning')->assertJsonPath('summary', ['unseen' => 4, 'unread' => 4]);
        $this->getJson(route('notifications.feed', ['limit' => 2, 'cursor' => $page->json('next')]))->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.title', '“Contrato 2” foi concluído')->assertJsonPath('items.1.title', '“Contrato 1” foi concluído')->assertJsonPath('next', null);
        $this->getJson(route('notifications.feed', ['category' => 'account']))->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.title', 'A conta usou 8 de 10 envelopes de novembro');

        // Abrir o painel zera o contador; os itens seguem não lidos.
        $this->postJson(route('notifications.seen'))->assertJson(['unseen' => 0, 'unread' => 4]);

        $first = UserNotification::where('user_id', $u->id)->oldest('id')->first();
        $foreign = UserNotification::where('user_id', $other->id)->first();
        $this->postJson(route('notifications.update'), ['action' => 'read', 'ids' => [$first->id, $foreign->id]])->assertJsonPath('ids', [$first->id])->assertJsonPath('summary.unread', 3);
        $this->assertNull($foreign->fresh()->read_at, 'aviso de outra pessoa não muda');
        $this->postJson(route('notifications.update'), ['action' => 'unread', 'ids' => [$first->id]])->assertJsonPath('summary.unread', 4);

        $all = $this->postJson(route('notifications.update'), ['action' => 'read', 'all' => true, 'category' => 'envelopes'])->assertJsonPath('summary.unread', 1);
        $this->assertCount(3, $all->json('ids'));
        // Excluir lidas (de vez) deixa as não lidas.
        $this->postJson(route('notifications.update'), ['action' => 'delete', 'all' => true])->assertJsonPath('summary.unread', 1)->assertJsonCount(3, 'ids');
        $this->assertSame(0, UserNotification::whereIn('id', $all->json('ids'))->count());
        $this->getJson(route('notifications.feed'))->assertJsonCount(1, 'items')->assertJsonPath('items.0.archived', false);
        // Aba Arquivadas dos apps antigos: vazia; "desarquivar" não faz nada.
        $this->getJson(route('notifications.feed', ['filter' => 'archived']))->assertJsonCount(0, 'items');
        $this->postJson(route('notifications.update'), ['action' => 'unarchive', 'ids' => $all->json('ids')])->assertJsonPath('ids', []);
        $warning = UserNotification::where('user_id', $u->id)->where('type', 'plan.limit_warning')->sole();
        $this->postJson(route('notifications.update'), ['action' => 'purge', 'ids' => [$warning->id]])->assertUnprocessable();
        $this->assertModelExists($warning);

        $this->get(route('notifications.index', ['filter' => 'unread', 'category' => 'platform']))->assertInertia(fn ($p) => $p->component('Notifications/Index')
            ->where('filter', 'unread')->where('category', null)->where('categories.0.key', 'action')->where('categories.2.key', 'account'));
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('notifications', ['unseen' => 0, 'unread' => 1]));
    }

    public function test_acting_as_the_user_is_read_only(): void
    {
        $admin = User::factory()->superadmin()->create();
        $u = User::factory()->create();
        app(NotificationCenter::class)->send($u, 'envelope.completed', ['envelope' => 'Contrato'], 'envelope', 'e1');
        $this->actingAs($admin)->post(route('superadmin.impersonate', $u))->assertRedirect();

        $this->postJson(route('notifications.seen'))->assertOk()->assertJson(['unseen' => 1]);
        $this->postJson(route('notifications.update'), ['action' => 'read', 'all' => true])->assertForbidden();
        $this->put(route('settings.notifications.update'), ['app' => ['envelope.completed' => false]])->assertForbidden();
        $this->assertNull(UserNotification::first()->seen_at);
    }

    public function test_expiring_and_expired_reach_the_sender(): void
    {
        $this->startInTheMorning();
        $sender = User::factory()->create();
        $env = $this->sendEnvelope($sender, [$this->signer('Ana Souza', 'ana@externo.test')], ['expire_enabled' => true, 'expire_after_days' => 5, 'expire_warn_days' => 2]);
        $this->assertNotNull($env->fresh()->expires_at);

        $this->travel(4)->days();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $expiring = $this->presented($sender, 'envelope.expiring');
        $this->assertStringStartsWith('“Contrato de locação” expira em ', $expiring['title']);
        $this->assertSame('Aguardando Ana Souza.', $expiring['body']);

        $this->travel(3)->days();
        Tenant::clear();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('expired', $env->fresh()->status);
        $this->assertSame('“Contrato de locação” expirou sem ser concluído', $this->presented($sender, 'envelope.expired')['title']);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame(1, UserNotification::where('type', 'envelope.expired')->count());
    }

    public function test_void_by_another_admin_reaches_the_sender(): void
    {
        $sender = User::factory()->role('sender')->create();
        $admin = User::factory()->create(['account_id' => $sender->account_id, 'name' => 'Diretora']);
        $env = $this->sendEnvelope($sender, [$this->signer('Ana Souza', 'ana@externo.test')]);
        $this->actingAs($admin)->post(route('envelopes.void', $env), ['reason' => 'Cliente desistiu.'])->assertSessionHasNoErrors();
        $voided = $this->presented($sender, 'envelope.voided');
        $this->assertSame('Diretora anulou “Contrato de locação”', $voided['title']);
        $this->assertSame('Motivo: Cliente desistiu.', $voided['body']);

        $own = $this->sendEnvelope($sender, [$this->signer('Ana Souza', 'ana@externo.test')]);
        $this->actingAs($sender)->post(route('envelopes.void', $own), ['reason' => 'Errei o arquivo'])->assertSessionHasNoErrors();
        $this->assertSame(1, UserNotification::where('type', 'envelope.voided')->count());
    }

    public function test_bulk_send_done_reaches_the_sender_once_with_the_lines_that_did_not_go(): void
    {
        $sender = User::factory()->role('sender')->create();
        Tenant::set($sender->account_id);
        $batch = EnvelopeBatch::create(['user_id' => $sender->id, 'name' => 'Prestação de serviços · 15/11/2026 10:00', 'status' => 'done', 'total' => 50, 'sent' => 48, 'failed' => 2]);
        Tenant::clear();
        app(EnvelopeAlerts::class)->batchDone($batch);
        app(EnvelopeAlerts::class)->batchDone($batch);
        $this->assertSame(1, UserNotification::where('type', 'envelope.batch_done')->count(), 'um aviso por lote');
        $done = $this->presented($sender, 'envelope.batch_done');
        $this->assertSame('Envio em massa concluído: 48 de 50 envelopes enviados', $done['title']);
        $this->assertSame('Prestação de serviços · 15/11/2026 10:00: 2 linhas não saíram. Veja o motivo de cada uma.', $done['body']);
        $this->assertSame('warning', $done['tone']);
    }

    public function test_monthly_envelope_limit_warns_the_admins_once(): void
    {
        $plan = Plan::factory()->create(['max_envelopes_month' => 5]);
        $admin = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $plan->id])->id]);
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $alerts = app(AccountAlerts::class);
        $sent = function (int $n) use ($sender) {
            foreach (range(1, $n) as $i) {
                $e = new Envelope(['subject' => "E{$i}", 'status' => 'sent', 'sent_at' => now(), 'sender_id' => $sender->id]);
                $e->account_id = $sender->account_id;
                $e->save();
            }
        };

        $sent(3);
        $alerts->usage($admin->account);
        $this->assertSame(0, UserNotification::count());
        $sent(1);
        $alerts->usage($admin->account);
        $alerts->usage($admin->account);
        $warning = $this->presented($admin, 'plan.limit_warning');
        $this->assertSame('A conta usou 4 de 5 envelopes de '.['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][now()->month - 1], $warning['title']);
        $this->assertSame(route('settings.plan', [], false), $warning['url']);
        $sent(1);
        $alerts->usage($admin->account);
        $this->assertSame(1, UserNotification::where('type', 'plan.limit_warning')->count());
        $this->assertSame(1, UserNotification::where('type', 'plan.limit_reached')->count());
        $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count(), 'só administradores');
    }

    public function test_messages_that_did_not_reach_the_recipient_warn_the_sender_once(): void
    {
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'name' => 'Remetente']);
        $env = new Envelope(['subject' => 'Proposta', 'status' => 'sent', 'sent_at' => now(), 'sender_id' => $sender->id]);
        $env->account_id = $sender->account_id;
        $env->save();
        $r = $env->recipients()->create(['name' => 'João Pereira', 'phone' => '5511912345678', 'type' => 'signer', 'status' => 'sent', 'routing_order' => 1, 'channel' => 'whatsapp']);
        WhatsappMessage::create(['action' => 'signing_invite', 'to' => '5511912345678', 'account_id' => $env->account_id, 'recipient_id' => $r->id, 'envelope_id' => $env->id, 'status' => 'skipped', 'error' => 'Limite mensal de mensagens por WhatsApp do plano atingido.']);
        SmsMessage::create(['action' => 'signing_reminder', 'to' => '5511912345678', 'account_id' => $env->account_id, 'recipient_id' => $r->id, 'envelope_id' => $env->id, 'status' => 'failed', 'failed_at' => now(), 'provider_status' => 'Invalid', 'error' => 'Número de celular inválido.']);
        WhatsappMessage::create(['action' => 'signing_code', 'to' => '5511912345678', 'account_id' => $env->account_id, 'recipient_id' => $r->id, 'envelope_id' => $env->id, 'status' => 'failed', 'failed_at' => now()]);
        Tenant::clear();

        $this->artisan('notifications:sweep')->assertSuccessful();
        $this->artisan('notifications:sweep')->assertSuccessful();
        $failures = UserNotification::where('user_id', $sender->id)->where('type', 'envelope.delivery_failed')->orderBy('id')->get();
        $this->assertCount(2, $failures, 'convite e lembrete; o código na hora da assinatura não');
        $quota = NotificationCatalog::present($failures[0]);
        $this->assertSame('O convite de “Proposta” não chegou a João Pereira', $quota['title']);
        $this->assertSame('Por WhatsApp: a cota do mês acabou. Corrija a forma de envio para e-mail ou fale com o administrador da conta.', $quota['body']);
        $this->assertSame('Por SMS: este número não recebe mensagens. Confira o celular e corrija o destinatário no envelope.', NotificationCatalog::present($failures[1])['body']);
        $this->assertStringStartsWith('O lembrete de', NotificationCatalog::present($failures[1])['title']);
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'plan.channel_quota')->count());
    }

    /** A cota vira à meia-noite de Brasília: na última noite do mês, o aviso ainda é do mês que termina. */
    public function test_the_quota_notice_counts_the_month_of_the_quota(): void
    {
        $account = User::factory()->create()->account;
        foreach (['2026-12-01 01:30:00' => '2026-11', '2026-12-01 03:30:00' => '2026-12', '2026-12-20 12:00:00' => '2026-12'] as $at => $month) {
            $this->travelTo(Carbon::parse($at, 'UTC'));
            app(AccountAlerts::class)->channelQuota($account, 'whatsapp');
            $this->assertSame($month, UserNotification::where('type', 'plan.channel_quota')->latest('id')->first()->data['month'], $at);
        }
        $this->assertSame(2, UserNotification::where('type', 'plan.channel_quota')->count(), 'um aviso por mês');
    }

    public function test_trial_notices_go_to_the_account_admins_in_the_bell_and_by_email(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        try {
            $plan = Plan::factory()->create(['name' => 'Firma Teste', 'price' => 29.9, 'trial_days' => 14, 'active' => true, 'is_public' => true, 'purchasable' => true]);
            $free = Plan::factory()->create(['name' => 'Gratuito', 'price' => 0, 'active' => true, 'trial_days' => 30]);
            $admin = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $free->id])->id]);
            $muted = User::factory()->create(['account_id' => $admin->account_id, 'notification_preferences' => ['email' => ['billing:trial_ending' => false, 'billing:trial_ended' => false]]]);
            $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
            $trials = app(TrialService::class);
            $sub = $trials->start($admin->account, $plan);

            Carbon::setTestNow('2026-11-24 12:00:00');
            $trials->sweep();
            $ending = $this->presented($admin, 'billing.trial_ending');
            $this->assertSame('Seu teste grátis do plano Firma Teste vai até 26/11/2026', $ending['title']);
            $this->assertSame('Assine para continuar com os recursos do plano sem interrupção. Sem assinatura, a conta volta ao plano Gratuito.', $ending['body']);
            $this->assertSame(route('settings.plan', [], false), $ending['url']);
            $this->assertFalse($ending['seen'], 'acende o sino');
            $this->assertSame(1, UserNotification::where('user_id', $muted->id)->where('type', 'billing.trial_ending')->count(), 'no sino para todos os administradores');
            $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count(), 'só administradores');
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Seu teste grátis do '.config('app.name').' vai até 26/11/2026');
            Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($muted->email) || $m->hasTo($sender->email));

            Carbon::setTestNow('2026-11-27 12:00:00');
            $trials->sweep();
            $ended = $this->presented($admin, 'billing.trial_ended');
            $this->assertSame('O teste grátis do plano Firma Teste terminou', $ended['title']);
            $this->assertSame('A conta voltou ao plano Gratuito. Assine o Firma Teste quando quiser em Plano e cobrança.', $ended['body']);
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Seu teste grátis do '.config('app.name').' terminou');
            $this->assertSame(['billing.trial_ending' => true, 'billing.trial_ended' => true], ['billing.trial_ending' => NotificationCatalog::definition('billing.trial_ending')['email'], 'billing.trial_ended' => NotificationCatalog::definition('billing.trial_ended')['email']]);
            $this->assertSame('canceled', $sub->fresh()->status);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_free_days_notices_go_to_the_account_admins_in_the_bell_and_by_email(): void
    {
        Carbon::setTestNow('2026-11-13 15:00:00');
        try {
            $free = Plan::factory()->create(['name' => 'Gratuito', 'price' => 0, 'active' => true, 'trial_days' => 30]);
            $admin = User::factory()->create(['account_id' => Account::factory()->create(['plan_id' => $free->id])->id]);
            $muted = User::factory()->create(['account_id' => $admin->account_id, 'notification_preferences' => ['email' => ['billing:free_ending' => false, 'billing:free_ended' => false]]]);
            $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
            $sweep = app(FreePlanService::class);

            Carbon::setTestNow('2026-12-10 12:00:00');
            $sweep->sweep();
            $ending = $this->presented($admin, 'billing.free_ending');
            $this->assertSame('Seus dias grátis vão até 12/12/2026', $ending['title']);
            $this->assertSame('O plano Gratuito não é renovado. Contrate um plano para continuar: sem ele, o envio de envelopes para no dia seguinte.', $ending['body']);
            $this->assertSame(route('settings.plan', [], false), $ending['url']);
            $this->assertSame(1, UserNotification::where('user_id', $muted->id)->where('type', 'billing.free_ending')->count());
            $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count(), 'só administradores');
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Seu período grátis no '.config('app.name').' vai até 12/12/2026');
            Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($muted->email) || $m->hasTo($sender->email));

            Carbon::setTestNow('2026-12-13 12:00:00');
            $sweep->sweep();
            $ended = $this->presented($admin, 'billing.free_ended');
            $this->assertSame(['Seus dias grátis terminaram', 'O envio de envelopes está parado. Para voltar a enviar, contrate um plano em Plano e cobrança. Os documentos continuam disponíveis.'], [$ended['title'], $ended['body']]);
            $this->assertFalse($ended['seen'], 'acende o sino');
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Os envios da sua conta no '.config('app.name').' estão parados');
            $this->assertTrue($admin->account->fresh()->awaitingPlan(), 'envios parados até contratar');
            $this->assertTrue(NotificationCatalog::definition('billing.free_ending')['email'] && NotificationCatalog::definition('billing.free_ended')['email']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_plan_cancellation_notices_go_to_the_admins_and_the_billing_team(): void
    {
        Carbon::setTestNow('2026-11-20 15:00:00');
        try {
            config(['services.asaas.key' => '$aact_TESTE', 'services.asaas.environment' => 'sandbox']);
            Http::fake(['*/subscriptions/sub_9/payments*' => Http::response(['data' => []]), '*/subscriptions/sub_9' => Http::response(['deleted' => true, 'id' => 'sub_9'])]);
            $plan = Plan::factory()->create(['name' => 'Firma Teste', 'price' => 89.9, 'cycle' => 'monthly', 'active' => true]);
            $admin = User::factory()->create(['name' => 'Marta Gomes', 'account_id' => Account::factory()->create(['plan_id' => $plan->id, 'asaas_customer_id' => 'cus_9'])->id]);
            $colleague = User::factory()->create(['account_id' => $admin->account_id, 'notification_preferences' => ['email' => ['billing:plan_canceled' => false, 'billing:plan_ending' => false, 'billing:plan_ended' => false]]]);
            $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
            $team = User::factory()->superadmin()->create();
            Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $plan->id, 'status' => 'active', 'value' => 89.9, 'billing_type' => 'PIX', 'next_due_date' => '2026-12-13', 'asaas_subscription_id' => 'sub_9']);
            $cancellation = app(PlanCancellation::class);

            $cancellation->cancel($admin->account, $admin);
            $this->assertSame(0, UserNotification::where('user_id', $admin->id)->count(), 'quem cancelou não recebe aviso da própria ação');
            $canceled = $this->presented($colleague, 'billing.plan_canceled');
            $this->assertSame('O plano Firma Teste foi cancelado', $canceled['title']);
            $this->assertSame('Marta Gomes cancelou. A cobrança recorrente já foi cancelada e a conta continua com o plano até 13/12/2026.', $canceled['body']);
            $this->assertSame(route('settings.plan', [], false), $canceled['url']);
            $this->assertFalse($canceled['seen'], 'acende o sino');
            $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count(), 'só administradores');
            $this->assertSame($admin->account->name.' cancelou o plano Firma Teste', $this->presented($team, 'platform.plan_canceled')['title'], 'a equipe de cobranças sabe');
            // E-mail como comprovante para quem cancelou; quem desligou o e-mail deste aviso fica só com o sino.
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Plano Firma Teste cancelado: acesso até 13/12/2026');
            Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($colleague->email) || $m->hasTo($sender->email));

            // Desfeito: os outros administradores e a equipe sabem; quem desfez recebe o comprovante por e-mail.
            Carbon::setTestNow('2026-11-22 10:00:00');
            $cancellation->resume($admin->account->fresh(), $admin);
            $resumed = $this->presented($colleague, 'billing.plan_resumed');
            $this->assertSame(['A renovação do plano Firma Teste voltou', 'Marta Gomes desfez o cancelamento. A próxima cobrança vence em 13/12/2026.'], [$resumed['title'], $resumed['body']]);
            $this->assertSame(0, UserNotification::where('user_id', $admin->id)->count(), 'quem desfez não recebe aviso da própria ação');
            $this->assertSame($admin->account->name.' desfez o cancelamento do plano Firma Teste', $this->presented($team, 'platform.plan_resumed')['title']);
            $this->assertSame('A renovação voltou; próxima cobrança em 13/12/2026.', $this->presented($team, 'platform.plan_resumed')['body']);
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Renovação do plano Firma Teste de volta: próxima cobrança em 13/12/2026');
            $this->assertTrue(NotificationCatalog::definition('billing.plan_resumed')['email']);

            // Cancelado de novo: um novo aviso de cancelamento (um por cancelamento).
            $cancellation->cancel($admin->account->fresh(), $admin);
            $this->assertSame(2, UserNotification::where('user_id', $colleague->id)->where('type', 'billing.plan_canceled')->count());

            Carbon::setTestNow('2026-12-11 12:00:00');
            $cancellation->sweep();
            $ending = $this->presented($admin, 'billing.plan_ending');
            $this->assertSame('Seu plano Firma Teste vai até 13/12/2026', $ending['title']);
            Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo($admin->email) && $m->mailSubject === 'Seu plano no '.config('app.name').' vai até 13/12/2026');

            Carbon::setTestNow('2026-12-14 12:00:00');
            $cancellation->sweep();
            $ended = $this->presented($colleague, 'billing.plan_ended');
            $this->assertSame(['O plano Firma Teste terminou', 'O período pago do plano cancelado acabou, e o envio de envelopes está parado até contratar um plano em Plano e cobrança.'], [$ended['title'], $ended['body']]);
            $this->assertSame(
                ['billing.plan_canceled' => true, 'billing.plan_ending' => true, 'billing.plan_ended' => true],
                collect(['billing.plan_canceled', 'billing.plan_ending', 'billing.plan_ended'])->mapWithKeys(fn ($t) => [$t => NotificationCatalog::definition($t)['email']])->all(),
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_billing_notices_go_to_the_account_admins(): void
    {
        $plan = Plan::factory()->create(['name' => 'Profissional']);
        $admin = User::factory()->create();
        $team = User::factory()->superadmin()->create();
        $billing = app(BillingService::class);

        $paid = Payment::create(['account_id' => $admin->account_id, 'value' => 99.9, 'due_date' => now()->addDays(3)->toDateString(), 'status' => 'pending', 'description' => 'Mensalidade']);
        $billing->markPaid($paid);
        $confirmed = $this->presented($admin, 'billing.payment_confirmed');
        $this->assertSame('Pagamento de R$ 99,90 confirmado', $confirmed['title']);
        $this->assertTrue($confirmed['seen'] && $confirmed['read'], 'pagamento confirmado é informativo');

        $sub = Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $plan->id, 'status' => 'pending', 'value' => 149, 'billing_type' => 'PIX']);
        $order = Payment::create(['account_id' => $admin->account_id, 'subscription_id' => $sub->id, 'value' => 149, 'due_date' => now()->toDateString(), 'status' => 'pending']);
        $billing->markPaid($order);
        $this->assertSame('Plano Profissional ativado', $this->presented($admin, 'billing.plan_activated')['title']);
        $this->assertSame(1, UserNotification::where('type', 'billing.payment_confirmed')->count(), 'com o plano ativado o aviso de pagamento não se repete');
        $this->assertSame($admin->account->name.' contratou o plano Profissional', $this->presented($team, 'platform.checkout_paid')['title']);

        $late = Payment::create(['account_id' => $admin->account_id, 'value' => 49.5, 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'pending']);
        $abandoned = Subscription::create(['account_id' => $admin->account_id, 'plan_id' => $plan->id, 'status' => 'pending', 'value' => 10, 'billing_type' => 'BOLETO']);
        Payment::create(['account_id' => $admin->account_id, 'subscription_id' => $abandoned->id, 'value' => 10, 'due_date' => now()->subDays(2)->toDateString(), 'status' => 'pending']);
        $billing->markLocalOverdue();
        $overdue = $this->presented($admin, 'billing.payment_overdue');
        $this->assertStringStartsWith('A cobrança de R$ 49,50 venceu em ', $overdue['title']);
        $this->assertFalse($overdue['seen']);
        $this->assertSame(1, UserNotification::where('type', 'billing.payment_overdue')->count(), 'pedido não pago não conta como inadimplência');
        $this->assertSame('overdue', $late->fresh()->status);
    }

    public function test_platform_notices_follow_the_superadmin_modules(): void
    {
        $accounts = User::factory()->superadmin()->create();
        $noAccounts = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.accounts', 'scope' => 'user', 'scope_id' => $noAccounts->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $customer = User::factory()->create(['name' => 'Cliente Novo']);
        $plan = Plan::factory()->create(['name' => 'Grátis']);

        app(PlatformAlerts::class)->signup($customer->account, $customer, $plan);
        $signup = $this->presented($accounts, 'platform.signup');
        $this->assertSame('Nova conta: '.$customer->account->name, $signup['title']);
        $this->assertSame('Cliente Novo · '.$customer->email.' · plano Grátis', $signup['body']);
        $this->assertSame(route('superadmin.accounts.show', $customer->account_id, false), $signup['url']);
        $this->assertSame(0, UserNotification::where('user_id', $noAccounts->id)->where('type', '!=', 'platform.security')->count(), 'sem o módulo Contas');
        $this->assertSame(0, UserNotification::where('user_id', $customer->id)->count());

        $template = WhatsappTemplate::create(['name' => 'convite_assinatura', 'language' => 'pt_BR', 'category' => 'UTILITY', 'status' => 'APPROVED']);
        $template->update(['status' => 'REJECTED', 'rejected_reason' => 'INVALID_FORMAT']);
        $rejected = $this->presented($noAccounts, 'platform.whatsapp_template');
        $this->assertSame('Modelo de WhatsApp “convite_assinatura” rejeitado', $rejected['title']);
        $this->assertStringStartsWith('Motivo: Formato inválido.', $rejected['body']);

        $release = AppRelease::create(['version' => '9.9.9', 'previous_version' => '1.0.0', 'notes' => 'Teste', 'changes' => [], 'status' => 'running', 'requested_by' => $accounts->id]);
        $release->update(['status' => 'success']);
        $this->assertSame('Versão 9.9.9 publicada', $this->presented($accounts, 'platform.release_finished')['title']);
        $this->assertSame(0, UserNotification::where('user_id', $noAccounts->id)->where('type', 'platform.release_finished')->count(), 'só quem pediu');

        $contact = ['name' => 'Visitante', 'email' => 'visitante@site.test', 'message' => 'Quero uma demonstração do produto.'];
        app(PlatformAlerts::class)->contact($contact, 'Comercial');
        $mail = $this->presented($accounts, 'platform.contact');
        $this->assertSame('Visitante escreveu pelo Fale conosco: Comercial', $mail['title']);
        $this->assertTrue($mail['external']);
        $this->assertStringStartsWith('mailto:visitante%40site.test?subject=', $mail['url']);

        // Pedido de exclusão da conta feito no app do celular (a App Store exige a opção no app).
        app(PlatformAlerts::class)->accountDeletion($customer, 'Não uso mais.');
        $deletion = $this->presented($accounts, 'platform.account_deletion');
        $this->assertSame('Cliente Novo pediu pelo app a exclusão da conta', $deletion['title']);
        $this->assertSame($customer->email.' · '.$customer->account->name.' · “Não uso mais.”', $deletion['body']);
        $this->assertSame(route('superadmin.accounts.show', $customer->account_id, false), $deletion['url']);
        $this->assertSame('danger', $deletion['tone']);
        $this->assertSame(0, UserNotification::where('user_id', $noAccounts->id)->where('type', 'platform.account_deletion')->count(), 'sem o módulo Contas');
    }

    public function test_coupon_notices_reach_the_plans_team_once_per_limit(): void
    {
        $plans = User::factory()->superadmin()->create();
        $noPlans = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.plans', 'scope' => 'user', 'scope_id' => $noPlans->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $coupon = Coupon::create(['code' => 'PARCEIRO', 'discount_pct' => 15, 'max_redemptions' => 50]);

        app(PlatformAlerts::class)->couponExhausted($coupon);
        app(PlatformAlerts::class)->couponExhausted($coupon);
        $notice = $this->presented($plans, 'platform.coupon_exhausted');
        $this->assertSame('O cupom PARCEIRO esgotou', $notice['title']);
        $this->assertStringStartsWith('Os 50 usos do limite foram confirmados', $notice['body']);
        $this->assertSame(route('superadmin.coupons.index', [], false), $notice['url']);
        $this->assertSame('warning', $notice['tone']);
        $this->assertSame(1, UserNotification::where('type', 'platform.coupon_exhausted')->count(), 'um aviso por limite, só para quem tem o módulo Planos');
        // Com o limite aumentado e esgotado de novo, outro aviso.
        $coupon->update(['max_redemptions' => 80]);
        app(PlatformAlerts::class)->couponExhausted($coupon);
        $this->assertSame(2, UserNotification::where('user_id', $plans->id)->where('type', 'platform.coupon_exhausted')->count());

        // "Plano contratado" cita o cupom quando houver.
        $customer = User::factory()->create();
        app(PlatformAlerts::class)->checkoutPaid($customer->account, Plan::factory()->create(['name' => 'Selo']), 77, 62.91, 'PARCEIRO');
        $this->assertSame('Pagamento confirmado: R$ 62,91, com o cupom PARCEIRO.', $this->presented($plans, 'platform.checkout_paid')['body']);
    }

    public function test_whatsapp_number_quality_drop_warns_the_integrations_team_on_sync(): void
    {
        $integrations = User::factory()->superadmin()->create();
        $noIntegrations = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.integrations', 'scope' => 'user', 'scope_id' => $noIntegrations->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        Integration::create(['type' => 'whatsapp', 'active' => true, 'credentials' => ['token' => 'EAAG-TESTE', 'waba_id' => '111', 'phone_number_id' => '222', 'api_version' => 'v27.0']]);
        app(IntegrationConfigurator::class)->apply();
        $number = fn (string $quality) => Http::response(['data' => [
            ['id' => '222', 'display_phone_number' => '+55 11 4000-0000', 'quality_rating' => $quality, 'status' => 'CONNECTED'],
            ['id' => '333', 'display_phone_number' => '+55 11 4000-1111', 'quality_rating' => 'GREEN', 'status' => 'CONNECTED'],
        ]]);
        Http::fake([
            'graph.facebook.com/v27.0/111/phone_numbers*' => Http::sequence()->pushResponse($number('GREEN'))->pushResponse($number('YELLOW'))->pushResponse($number('YELLOW'))->pushResponse($number('UNKNOWN'))->pushResponse($number('RED')),
            'graph.facebook.com/v27.0/111/subscribed_apps*' => Http::response(['data' => []]),
            'graph.facebook.com/v27.0/debug_token*' => Http::response(['data' => ['is_valid' => true]]),
            'graph.facebook.com/v27.0/111*' => Http::response(['id' => '111', 'name' => 'ODSign']),
        ]);
        $sync = fn () => app(WhatsAppService::class)->refreshSnapshot();

        $sync(); // primeira leitura: só guarda a classificação
        $this->assertSame(0, UserNotification::where('type', 'platform.whatsapp_quality')->count());
        $sync(); // alta → média no número que envia
        $notice = $this->presented($integrations, 'platform.whatsapp_quality');
        $this->assertSame('A qualidade do WhatsApp +55 11 4000-0000 caiu para média', $notice['title']);
        $this->assertStringStartsWith('Estava alta na Meta. É o número que envia códigos, convites e avisos de todas as contas.', $notice['body']);
        $this->assertSame('warning', $notice['tone']);
        $this->assertSame(route('superadmin.whatsapp.index', [], false), $notice['url']);
        $this->assertSame(0, UserNotification::where('user_id', $noIntegrations->id)->where('type', '!=', 'platform.security')->count(), 'sem o módulo Integrações');
        $sync(); // continua média: sem aviso novo
        $sync(); // sem avaliação: não muda a referência
        $this->assertSame(1, UserNotification::where('type', 'platform.whatsapp_quality')->count());
        $sync(); // média → baixa
        $this->assertSame(2, UserNotification::where('user_id', $integrations->id)->where('type', 'platform.whatsapp_quality')->count());
        $low = $this->presented($integrations, 'platform.whatsapp_quality');
        $this->assertSame('A qualidade do WhatsApp +55 11 4000-0000 caiu para baixa', $low['title']);
        $this->assertSame('danger', $low['tone']);
        $this->assertStringContainsString('a Meta pode limitar os envios deste número', $low['body']);
    }

    public function test_asaas_problems_reach_the_integrations_team_once_per_period(): void
    {
        [$integrations, $noIntegrations] = User::factory()->superadmin()->count(2)->create();
        FeatureOverride::create(['feature_key' => 'superadmin.integrations', 'scope' => 'user', 'scope_id' => $noIntegrations->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        foreach (['semana 1', 'semana 1', 'semana 2'] as $period) {
            app(PlatformAlerts::class)->asaas('unconfirmed', $period, ['since' => '2026-12-22', 'total' => 2, 'account' => 'Padaria Aurora', 'status' => 503]);
        }

        $received = fn (User $u) => UserNotification::where('user_id', $u->id)->where('type', 'platform.asaas')->count();
        $this->assertSame([2, 0], [$received($integrations), $received($noIntegrations)]);
        $notice = $this->presented($integrations, 'platform.asaas');
        $this->assertSame(['2 contas em atraso sem confirmação do Asaas', route('superadmin.integrations.index', ['tab' => 'asaas'], false)], [$notice['title'], $notice['url']]);
    }

    public function test_connected_app_notices_reach_the_other_admins_of_the_account(): void
    {
        $admin = User::factory()->create(['name' => 'Ana Souza']);
        $colleague = User::factory()->create(['account_id' => $admin->account_id, 'name' => 'Bruno Lima']);
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        [$client] = OauthClient::register(['name' => 'Aplicativo Exemplo', 'redirect_uris' => ['https://app.cliente.test/cb'], 'scopes' => ['account:read']]);
        $connection = OauthConnection::create(['oauth_client_id' => $client->id, 'account_id' => $admin->account_id, 'user_id' => $admin->id, 'scopes' => ['account:read']]);

        app(OAuthConnections::class)->connected($connection);
        $on = $this->presented($colleague, 'account.app_connected');
        $this->assertSame(['Ana Souza conectou o aplicativo Aplicativo Exemplo', '/configuracoes/api?tab=aplicativos'], [$on['title'], $on['url']]);
        $this->assertSame(0, UserNotification::where('user_id', $admin->id)->count(), 'quem autorizou não recebe aviso da própria ação');

        app(OAuthConnections::class)->revoke($connection, 'admin', $colleague);
        $off = $this->presented($admin, 'account.app_disconnected');
        $this->assertSame('O aplicativo Aplicativo Exemplo foi desconectado', $off['title']);
        $this->assertStringStartsWith('Bruno Lima desconectou.', (string) $off['body']);
        $this->assertSame(0, UserNotification::where('user_id', $colleague->id)->where('type', 'account.app_disconnected')->count());
        $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count(), 'só administradores');

        // Desconexão por segurança (sem autor): todos os administradores, com o motivo.
        $again = OauthConnection::create(['oauth_client_id' => $client->id, 'account_id' => $admin->account_id, 'user_id' => $admin->id, 'scopes' => ['account:read']]);
        app(OAuthConnections::class)->revoke($again, 'reuse');
        $this->assertStringStartsWith('Por segurança', (string) $this->presented($colleague, 'account.app_disconnected')['body']);
    }

    public function test_legal_changes_reach_every_admin_once_per_version(): void
    {
        $admin = User::factory()->create(['notification_preferences' => ['app' => ['account:legal_changed' => false]]]);
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $alerts = app(AccountAlerts::class);

        $alerts->legalChanged($admin->account, '2.16', 'Novo prazo de guarda dos registros.');
        $alerts->legalChanged($admin->account, '2.16', 'Novo prazo de guarda dos registros.');

        $notice = $this->presented($admin, 'account.legal_changed');
        $this->assertSame('Mudança na Política de privacidade', $notice['title']);
        $this->assertSame('Novo prazo de guarda dos registros.', $notice['body']);
        $this->assertStringContainsString('privacidade', $notice['url']);
        $this->assertFalse($notice['read'], 'obrigatório: chega mesmo desligado nas preferências');
        $this->assertSame(1, UserNotification::where('user_id', $admin->id)->count(), 'um aviso por versão');
        $this->assertSame(0, UserNotification::where('user_id', $sender->id)->count(), 'só administradores');

        $alerts->legalChanged($admin->account, '2.17', 'Outra mudança.');
        $this->assertSame(2, UserNotification::where('user_id', $admin->id)->count());
    }

    public function test_old_notifications_are_pruned(): void
    {
        $u = User::factory()->create();
        $center = app(NotificationCenter::class);
        $center->send($u, 'envelope.completed', ['envelope' => 'Antigo'], 'envelope', 'a');
        UserNotification::query()->update(['created_at' => now()->subDays(NotificationCenter::RETENTION_DAYS + 1)]);
        $center->send($u, 'envelope.completed', ['envelope' => 'Novo'], 'envelope', 'b');

        $this->artisan('notifications:prune')->assertSuccessful();
        $this->assertSame(['Novo'], UserNotification::pluck('data')->map(fn ($d) => $d['envelope'])->all());
    }

    public function test_platform_health_notices_reach_the_system_team_grouped(): void
    {
        $system = User::factory()->superadmin()->create();
        $noSystem = User::factory()->superadmin()->create();
        FeatureOverride::create(['feature_key' => 'superadmin.system', 'scope' => 'user', 'scope_id' => $noSystem->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $account = Account::factory()->create(['name' => 'Cartório Prova']);

        // Prova que falhou de vez: um aviso que junta as falhas enquanto não é lido.
        $proof = (new EnvelopeProof)->forceFill(['id' => 501, 'kind' => 'timestamp', 'account_id' => $account->id, 'last_error' => 'Sem sucesso após 10 tentativas']);
        app(PlatformAlerts::class)->proofFailed($proof);
        $one = $this->presented($system, 'platform.proof_failed');
        $this->assertSame('O carimbo do tempo de um envelope falhou', $one['title']);
        $this->assertSame('Última: Cartório Prova — Sem sucesso após 10 tentativas. Reemita no Painel.', $one['body']);
        $this->assertSame(route('superadmin.system.dashboard', [], false).'#provas', $one['url']);
        app(PlatformAlerts::class)->proofFailed($proof->forceFill(['id' => 502, 'kind' => 'seal']));
        $this->assertSame(1, UserNotification::where('user_id', $system->id)->where('type', 'platform.proof_failed')->count());
        $this->assertSame('2 provas de envelopes falharam', $this->presented($system, 'platform.proof_failed')['title']);

        // Junto com um documento que saiu sem o selo, que não tem volta: o que falhou por último dá para reemitir, e o texto é o dele.
        app(PlatformAlerts::class)->documentNotSealed((new Envelope)->forceFill(['id' => (string) Str::uuid(), 'account_id' => $account->id]), 'certificado vencido');
        $this->assertStringContainsString('não muda mais', $this->presented($system, 'platform.proof_failed')['body']);
        app(PlatformAlerts::class)->proofFailed($proof->forceFill(['id' => 503, 'kind' => 'timestamp']));
        $this->assertStringContainsString('Reemita no Painel', $this->presented($system, 'platform.proof_failed')['body']);
        $this->assertSame(0, UserNotification::where('user_id', $noSystem->id)->where('type', '!=', 'platform.security')->count(), 'sem o módulo Sistema');

        // Jobs com falha (varredura do notifications:sweep): só os novos desde a última olhada, num aviso que acompanha o total.
        $this->assertSame(0, app(PlatformAlerts::class)->failedJobs());
        $insert = fn (string $job) => DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\'.$job]), 'exception' => 'x', 'failed_at' => now()]);
        $insert('DeliverWebhook');
        $this->assertSame(1, app(PlatformAlerts::class)->failedJobs());
        $jobs = $this->presented($system, 'platform.jobs_failed');
        $this->assertSame('1 job com falha na fila', $jobs['title']);
        $this->assertSame('Último: DeliverWebhook (fila default). Reprocesse ou descarte no Painel.', $jobs['body']);
        $this->assertSame(0, app(PlatformAlerts::class)->failedJobs(), 'nada novo: nada sai');
        $insert('SendWhatsAppMessage');
        app(PlatformAlerts::class)->failedJobs();
        $this->assertSame(1, UserNotification::where('user_id', $system->id)->where('type', 'platform.jobs_failed')->count());
        $this->assertSame('2 jobs com falha na fila', $this->presented($system, 'platform.jobs_failed')['title']);
        $this->assertSame(0, UserNotification::where('user_id', $noSystem->id)->where('type', '!=', 'platform.security')->count());
    }

    public function test_the_same_person_in_two_turns_keeps_the_request_until_her_last_turn(): void
    {
        $sender = User::factory()->create(['name' => 'Carla Dias']);
        $colleague = User::factory()->role('sender')->create(['account_id' => $sender->account_id, 'name' => 'Bruno Lima', 'email' => 'bruno@empresa.test']);
        // Bruno assina como parte e depois como testemunha (o mesmo e-mail em duas ordens).
        $env = $this->sendEnvelope($sender, [$this->signer('Bruno Lima', 'bruno@empresa.test'), $this->signer('Bruno Lima', 'bruno@empresa.test', 2)]);
        $this->assertFalse($this->presented($colleague, 'envelope.action_required')['read']);

        $this->sign($env->recipients[0]);
        $request = UserNotification::where('user_id', $colleague->id)->where('type', 'envelope.action_required')->sole();
        $this->assertNull($request->read_at, 'a segunda vez dele já chegou: o aviso continua não lido');
        $this->assertNull($request->seen_at, 'e volta a acender o sino');

        $this->sign($env->recipients[1]);
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertNotNull($request->fresh()->read_at, 'a última parte dele terminou');
    }

    public function test_the_bell_only_shows_what_still_applies_and_nothing_from_another_account(): void
    {
        $super = User::factory()->superadmin()->create();
        $customer = User::factory()->create(['name' => 'Cliente Novo']);
        $center = app(NotificationCenter::class);
        app(PlatformAlerts::class)->signup($customer->account, $customer, null);
        app(PlatformAlerts::class)->contact(['name' => 'Visitante', 'email' => 'visitante@site.test', 'message' => 'Olá'], 'Comercial');
        $center->send($super, 'envelope.completed', ['envelope' => 'Contrato'], 'envelope', 'e1');
        $types = fn () => collect($center->feed($super->fresh())['items'])->pluck('type')->reject(fn ($t) => $t === 'platform.security')->sort()->values()->all();
        $this->assertSame(['envelope.completed', 'platform.contact', 'platform.signup'], $types());

        // Sem o módulo Contas: a nova conta sai da lista, do contador e das marcações.
        FeatureOverride::create(['feature_key' => 'superadmin.accounts', 'scope' => 'user', 'scope_id' => $super->id, 'enabled' => false]);
        app(FeatureManager::class)->flush();
        $this->assertSame(['envelope.completed', 'platform.contact'], $types());
        $signup = UserNotification::where('user_id', $super->id)->where('type', 'platform.signup')->sole();
        $this->assertSame([], $center->apply($super->fresh(), 'read', [$signup->id]));
        $this->assertNull($signup->fresh()->read_at);

        // Fora da equipe: nenhum aviso da plataforma (dados de outras contas) continua no sino, nem no contador.
        $super->update(['is_superadmin' => false]);
        $this->actingAs($super->fresh())->getJson(route('notifications.feed'))->assertOk()
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.type', 'envelope.completed')
            ->assertJsonPath('summary', ['unseen' => 1, 'unread' => 1]);
        $this->get(route('home'))->assertInertia(fn ($p) => $p->where('notifications', ['unseen' => 1, 'unread' => 1]));
        $this->postJson(route('notifications.seen'))->assertOk();
        $this->assertNull($signup->fresh()->seen_at, 'o que ela não vê também não é marcado');

        // Movida para outra conta (Superadmin › Usuários › Mover): os avisos da conta anterior saem do sino.
        $moved = User::factory()->role('sender')->create();
        $center->send($moved, 'envelope.completed', ['envelope' => 'Contrato da conta antiga'], 'envelope', 'e2');
        $center->send($moved, 'envelope.action_required', ['envelope' => 'Outro contrato', 'actor' => 'Colega'], 'envelope', 'e3');
        $this->assertSame(2, UserNotification::where('user_id', $moved->id)->count());
        $team = User::factory()->superadmin()->create();
        $this->actingAs($team)->post(route('superadmin.users.bulk'), ['action' => 'move', 'ids' => [$moved->id], 'account_id' => Account::factory()->create()->id])->assertRedirect();
        $this->assertSame(0, UserNotification::where('user_id', $moved->id)->count());
        $this->actingAs($moved->fresh())->getJson(route('notifications.feed'))->assertJsonCount(0, 'items')->assertJsonPath('summary', ['unseen' => 0, 'unread' => 0]);
    }

    public function test_people_labels_and_merge_rules(): void
    {
        $this->assertSame('Ana', NotificationCatalog::people(['Ana']));
        $this->assertSame('Ana e Beto', NotificationCatalog::people(['Ana', 'Beto', 'Ana']));
        $this->assertSame('Ana e mais 2 pessoas', NotificationCatalog::people(['Ana', 'Beto', 'Caio']));
        $this->assertSame('Ana, Beto e mais 1 pessoa', NotificationCatalog::people(['Ana', 'Beto', 'Caio'], 2));
        $merged = NotificationCenter::merge(NotificationCenter::merge([], ['actor' => 'Ana', 'viewer' => true]), ['actor' => 'Beto', 'viewer' => false]);
        $this->assertSame(['Ana', 'Beto'], $merged['actors']);
        $this->assertFalse($merged['viewer']);
        $this->assertSame(2, $merged['count']);
    }

    /** Decisão de 23/12/2026: sem quem enviou, os avisos do envelope ficam com o administrador ativo mais antigo da conta. */
    public function test_when_the_sender_lost_access_the_oldest_admin_follows_the_envelope(): void
    {
        $gone = User::factory()->create(['status' => 'blocked']);
        $account = $gone->account_id;
        $oldest = User::factory()->create(['account_id' => $account]);
        User::factory()->create(['account_id' => $account]);
        $stranger = User::factory()->create();
        $bell = fn () => UserNotification::where('type', 'envelope.viewed')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        foreach ([['status' => 'blocked'], ['account_id' => $stranger->account_id]] as $i => $change) {
            $sender = User::factory()->role('sender')->create(['account_id' => $account]);
            $env = $this->sendEnvelope($sender, [$this->signer('Ana', "ana{$i}@externo.test")]);
            $sender->forceFill($change)->save();
            $this->open($env->recipients[0]);
            $this->assertSame(array_fill(0, $i + 1, $oldest->id), $bell());
        }
        // Ativo na conta, é ele quem recebe.
        $sender = User::factory()->role('sender')->create(['account_id' => $account]);
        $this->open($this->sendEnvelope($sender, [$this->signer('Ana', 'ana@externo.test')])->recipients[0]);
        $this->assertSame([$oldest->id, $oldest->id, $sender->id], $bell());
    }
}
