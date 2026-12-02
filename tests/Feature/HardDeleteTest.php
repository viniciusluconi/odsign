<?php

namespace Tests\Feature;

use App\Jobs\CancelAsaasSubscription;
use App\Models\Account;
use App\Models\Contact;
use App\Models\DeletedEnvelopeSend;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\AccountUsage;
use App\Services\Erasure;
use App\Support\EnvelopeQuota;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Exclusão definitiva (02/12/2026): nada vai para a lixeira. Envelope sai com os arquivos e o envio segue contando no
 * limite do mês; usuário passa os envelopes a quem excluiu; conta sai inteira e cancela a assinatura no Asaas.
 */
class HardDeleteTest extends TestCase
{
    protected function envelope(User $sender, string $status = 'completed', array $attrs = []): Envelope
    {
        $e = Envelope::forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'subject' => 'Contrato', 'status' => $status, 'is_template' => false] + $attrs);
        Storage::disk('local')->put("envelopes/{$e->account_id}/{$e->id}/assinado.pdf", '%PDF');

        return $e;
    }

    public function test_a_signed_envelope_is_deleted_with_its_files_and_the_send_keeps_counting(): void
    {
        $sender = User::factory()->create();
        $env = $this->envelope($sender, 'completed', ['sent_at' => now()]);
        $this->assertSame(1, EnvelopeQuota::sentThisMonth($sender->account_id));

        $this->actingAs($sender)->delete(route('envelopes.destroy', $env))->assertSessionHas('success', 'Envelope excluído.')->assertSessionMissing('undo');

        $this->assertModelMissing($env);
        Storage::disk('local')->assertMissing("envelopes/{$env->account_id}/{$env->id}/assinado.pdf");
        $this->assertSame(1, DeletedEnvelopeSend::where('account_id', $sender->account_id)->count());
        $this->assertSame(1, EnvelopeQuota::sentThisMonth($sender->account_id), 'excluir não devolve o envio ao saldo do mês');
        $this->assertSame(1, app(AccountUsage::class)->usage($sender->account)['envelopes']['used']);
    }

    public function test_an_envelope_in_progress_still_has_to_be_voided_first(): void
    {
        $sender = User::factory()->create();
        $env = $this->envelope($sender, 'sent', ['sent_at' => now()]);

        $this->actingAs($sender)->delete(route('envelopes.destroy', $env))->assertSessionHasErrors('envelope');
        $this->assertModelExists($env);
    }

    public function test_a_draft_never_sent_does_not_count(): void
    {
        $sender = User::factory()->create();
        $env = $this->envelope($sender, 'created');

        $this->actingAs($sender)->delete(route('envelopes.destroy', $env));
        $this->assertModelMissing($env);
        $this->assertSame(0, DeletedEnvelopeSend::count());
    }

    public function test_old_deleted_sends_are_pruned(): void
    {
        $account = Account::factory()->create();
        DeletedEnvelopeSend::create(['account_id' => $account->id, 'sent_at' => now()->subMonthsNoOverflow(2)]);
        DeletedEnvelopeSend::create(['account_id' => $account->id, 'sent_at' => now()]);

        $this->artisan('model:prune', ['--model' => [DeletedEnvelopeSend::class]])->assertSuccessful();
        $this->assertSame(1, DeletedEnvelopeSend::count());
    }

    public function test_contacts_folders_and_templates_are_deleted_for_good(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender);
        $contact = Contact::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Bia']);
        $folder = Folder::create(['account_id' => $sender->account_id, 'user_id' => $sender->id, 'name' => 'Contratos']);
        $env = $this->envelope($sender, 'completed', ['folder_id' => $folder->id]);
        $template = Envelope::forceCreate(['account_id' => $sender->account_id, 'sender_id' => $sender->id, 'is_template' => true, 'template_name' => 'Modelo', 'status' => 'created']);

        $this->delete(route('contacts.destroy', $contact))->assertSessionMissing('undo');
        $this->delete(route('folders.destroy', $folder))->assertSessionMissing('undo');
        $this->delete(route('templates.destroy', $template))->assertSessionMissing('undo');

        $this->assertModelMissing($contact);
        $this->assertModelMissing($folder);
        $this->assertModelMissing($template);
        $this->assertNull($env->fresh()->folder_id, 'o envelope sai da pasta e fica em Todos os envelopes');
    }

    public function test_a_deleted_user_hands_envelopes_and_folders_to_the_admin_who_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $bia = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'name' => 'Bia']);
        $env = $this->envelope($bia);
        $folder = Folder::withoutGlobalScopes()->forceCreate(['account_id' => $bia->account_id, 'user_id' => $bia->id, 'name' => 'Dela']);

        $this->actingAs($admin)->delete(route('settings.users.destroy', $bia))
            ->assertSessionHas('success', 'Usuário excluído. Os envelopes e modelos de Bia passaram para você.')->assertSessionMissing('undo');

        $this->assertModelMissing($bia);
        $this->assertSame($admin->id, $env->fresh()->sender_id);
        $this->assertSame($admin->id, $folder->fresh()->user_id);
    }

    public function test_the_superadmin_hands_the_envelopes_to_the_account_admin(): void
    {
        $sa = User::factory()->superadmin()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $bia = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $env = $this->envelope($bia);

        $this->actingAs($sa)->delete(route('superadmin.users.destroy', $bia))->assertSessionHas('success');
        $this->assertModelMissing($bia);
        $this->assertSame($admin->id, $env->fresh()->sender_id);
    }

    public function test_a_user_with_envelopes_and_no_one_to_receive_them_is_kept(): void
    {
        $alone = User::factory()->create(['role' => 'admin']);
        $this->envelope($alone);

        $this->expectException(ValidationException::class);
        app(Erasure::class)->user($alone, null);
    }

    public function test_an_account_is_deleted_with_everything_and_the_asaas_subscription_is_canceled(): void
    {
        Queue::fake();
        $sa = User::factory()->superadmin()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $admin->account;
        $env = $this->envelope($admin, 'completed', ['sent_at' => now()]);
        Subscription::create(['account_id' => $account->id, 'status' => 'active', 'value' => 50, 'asaas_subscription_id' => 'sub_123']);

        $this->actingAs($sa)->delete(route('superadmin.accounts.destroy', $account))->assertRedirect(route('superadmin.accounts.index'));

        $this->assertModelMissing($account);
        $this->assertModelMissing($admin);
        $this->assertModelMissing($env);
        $this->assertSame(0, Subscription::where('account_id', $account->id)->count());
        Storage::disk('local')->assertMissing("envelopes/{$account->id}/{$env->id}/assinado.pdf");
        Queue::assertPushed(CancelAsaasSubscription::class, fn ($job) => $job->subscriptionId === 'sub_123');
    }

    public function test_a_plan_in_use_or_the_internal_plan_is_not_deleted(): void
    {
        $sa = User::factory()->superadmin()->create();
        $plan = Plan::factory()->create(['name' => 'Avulso']);
        $account = Account::factory()->create(['plan_id' => $plan->id]);

        $this->actingAs($sa)->delete(route('superadmin.plans.destroy', $plan))->assertSessionHas('error');
        $this->assertModelExists($plan);

        $account->update(['plan_id' => null]);
        $this->delete(route('superadmin.plans.destroy', $plan))->assertSessionHas('success');
        $this->assertModelMissing($plan);
    }

    public function test_notifications_are_deleted_and_archive_from_old_apps_also_deletes(): void
    {
        $user = User::factory()->create();
        $make = fn (array $attrs = []) => UserNotification::create(['user_id' => $user->id, 'type' => 'envelope.completed', 'category' => 'envelopes', 'data' => ['title' => 'Concluído']] + $attrs);
        $one = $make();
        $read = $make(['read_at' => now()]);
        $unread = $make();

        $this->actingAs($user)->postJson(route('notifications.update'), ['action' => 'delete', 'ids' => [$one->id]])->assertOk()->assertJsonPath('ids', [$one->id]);
        $this->assertModelMissing($one);

        $this->postJson(route('notifications.update'), ['action' => 'delete', 'all' => true])->assertOk();
        $this->assertModelMissing($read);
        $this->assertModelExists($unread, 'Excluir lidas não tira as não lidas');

        $this->postJson(route('notifications.update'), ['action' => 'archive', 'ids' => [$unread->id]])->assertOk();
        $this->assertModelMissing($unread);
    }
}
