<?php

namespace Tests\Feature;

use App\Jobs\CancelAsaasPayment;
use App\Jobs\CancelAsaasSubscription;
use App\Models\Account;
use App\Models\ActivityLog;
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
use App\Services\Storage\DocumentStorage;
use App\Support\EnvelopeQuota;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Mockery\MockInterface;
use Tests\Concerns\BillsWithAsaas;
use Tests\Concerns\SendsEnvelopes;
use Tests\Support\FakeAsaas;
use Tests\TestCase;

/**
 * Exclusão definitiva (02/12/2026): nada vai para a lixeira. Envelope sai com os arquivos e o envio segue contando no
 * limite do mês; usuário passa os envelopes a quem excluiu; conta sai inteira e cancela a assinatura no Asaas.
 */
class HardDeleteTest extends TestCase
{
    use BillsWithAsaas, SendsEnvelopes;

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

    /** Sem o registro, ninguém mais acharia os arquivos: a exclusão deles não pode depender de uma tentativa só. */
    public function test_files_leave_through_the_queue_when_the_storage_does_not_answer(): void
    {
        config(['queue.default' => 'database']);
        $sa = User::factory()->superadmin()->create();
        $sender = User::factory()->create();
        [$one, $two, $lost] = [$this->envelope($sender), $this->envelope($sender), $this->envelope($sender)];
        $file = fn (Envelope $e) => "envelopes/{$e->account_id}/{$e->id}/assinado.pdf";
        $files = Storage::disk('local');
        $storage = $this->storageDown();

        $this->actingAs($sender)->post(route('envelopes.bulk'), ['action' => 'delete', 'ids' => [$one->id, $two->id]])->assertSessionHas('success');
        $this->assertModelMissing($one);
        $this->assertModelMissing($two);
        $this->assertSame(1, $storage->asked, 'no lote, só a primeira espera por ele');

        $this->travel(2)->minutes();
        $this->work();
        $files->assertExists([$file($one), $file($two)]);
        $storage->down = false;
        $this->travel(5)->minutes();
        $this->work();
        $files->assertMissing([$file($one), $file($two)]);
        $this->assertSame([0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);

        // Dias sem resposta: a equipe é avisada, e o job pode ser refeito no Painel.
        $storage->down = true;
        $this->delete(route('envelopes.destroy', $lost))->assertSessionHas('success', 'Envelope excluído.');
        for ($i = 0; $i < 7; $i++) {
            $this->travel(25)->hours();
            $this->work();
        }
        $this->assertSame([0, 1], [DB::table('jobs')->count(), DB::table('failed_jobs')->count()]);
        $this->artisan('notifications:sweep')->assertSuccessful();
        $this->assertSame(['platform.jobs_failed'], $this->bell($sa));
        $storage->down = false;
        $this->actingAs($sa)->post(route('superadmin.system.jobs.retry', DB::table('failed_jobs')->value('uuid')));
        $this->work();
        $files->assertMissing($file($lost));
    }

    /** O armazenamento de documentos que não apaga nada e só devolve falso, como o S3 fora do ar com `throw => false`. */
    protected function storageDown(): DocumentStorage
    {
        $storage = new class extends DocumentStorage
        {
            public bool $down = true;

            public int $asked = 0;

            public function disk(): Filesystem
            {
                $this->asked++;
                $real = parent::disk();

                return $this->down ? Mockery::mock($real, fn (MockInterface $m) => $m->shouldReceive('deleteDirectory')->andReturn(false)) : $real;
            }
        };

        return $this->app->instance(DocumentStorage::class, $storage);
    }

    /** A assinatura guardada é uma só e fica na pasta da pessoa; a do documento que ela assinou é do envelope. */
    public function test_a_saved_signature_belongs_to_the_person_and_leaves_with_them(): void
    {
        $admin = User::factory()->create();
        $bia = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'email' => 'bia@teste.test']);
        $image = function (int $width): string {
            ob_start();
            imagepng(imagecreatetruecolor($width, 20));

            return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
        };
        $adopt = function (int $width) use ($admin, $bia, $image): Envelope {
            $env = $this->sent($admin, [$this->person('Bia', 'bia@teste.test', null, ['auth_method' => 'signature', 'auth_methods' => ['signature']])]);
            $token = $this->tokenFrom($this->mailsTo('bia@teste.test')->last());
            $this->actingAs($bia)->postJson(route('signing.adopt', $token), ['type' => 'draw', 'full_name' => 'Bia', 'initials' => 'B', 'signature' => $image($width)])->assertOk();
            $this->post(route('signing.finish', $token))->assertSessionHasNoErrors();

            return $env->fresh();
        };
        $mine = fn () => Storage::disk('local')->allFiles("users/{$bia->id}");

        $this->actingAs($bia)->post(route('settings.signature.save'), ['type' => 'draw', 'full_name' => 'Bia', 'initials' => 'B', 'signature' => $image(40), 'initials_image' => $image(20)])->assertSessionHas('success');
        $first = $mine();
        $this->assertCount(2, $first);

        // O desenho feito na página de assinatura vira a assinatura guardada, e a anterior sai com as imagens.
        $signed = $adopt(60);
        $this->assertSame('completed', $signed->status);
        $this->assertSame([$bia->signatures()->sole()->signature_path], $mine());
        $this->assertSame([], array_intersect($first, $mine()));

        // Excluir o envelope não tira a assinatura da pessoa, e excluir a pessoa não tira a do envelope.
        $this->actingAs($admin)->delete(route('envelopes.destroy', $signed))->assertSessionHas('success');
        $this->assertCount(1, $mine());
        $kept = $adopt(80)->recipients()->sole()->signature_path;
        app(Erasure::class)->user($bia->fresh(), $admin);
        $this->assertSame([], $mine());
        Storage::disk('local')->assertExists($kept);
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

    public function test_a_deleted_account_leaves_its_own_record_and_nothing_open_in_the_asaas(): void
    {
        $this->billing();
        $sa = User::factory()->superadmin()->create();
        $admin = $this->customer(account: ['name' => 'Padaria Aurora']);
        $this->contract($admin, 'Team');
        $this->nextDay();
        $this->actingAs($sa)->post(route('superadmin.billing.one-off'), ['account_id' => $admin->account_id, 'value' => 500, 'due_date' => '2026-12-30', 'description' => 'Treinamento', 'billing_type' => 'BOLETO'])->assertSessionHas('success');
        $this->order($admin, 'Business')->assertOk();
        $this->assertCount(2, $this->asaas->charging());

        // O Asaas não responde na primeira tentativa: a fila tenta de novo.
        $this->asaas->fail = ['DELETE /subscriptions/{id}' => [FakeAsaas::DOWN], 'DELETE /payments/{id}' => [503]];
        $this->actingAs($sa)->delete(route('superadmin.accounts.destroy', $admin->account_id))->assertSessionHas('success', 'Conta Padaria Aurora excluída.');
        $this->deliver();
        $this->travel(5)->minutes();
        $this->deliver();

        $this->assertSame([[], []], [$this->asaas->charging(), $this->asaas->open()], 'nada mais é cobrado de quem não é cliente');
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $record = ActivityLog::where('action', 'deleted')->where('target_type', 'Account')->sole();
        $this->assertSame([(string) $admin->account_id, "#{$admin->account_id}", null, $sa->id], [$record->target_id, $record->description, $record->account_id, $record->user_id], 'fica quem excluiu, e quando, sem o nome da conta');
    }

    public function test_a_charge_paid_before_its_removal_is_left_alone(): void
    {
        $this->asaas = FakeAsaas::install();
        $this->asaas->payments = ['pay_x' => ['id' => 'pay_x', 'customer' => 'cus_x', 'status' => 'RECEIVED', 'deleted' => false, 'value' => 10]];

        CancelAsaasPayment::dispatchSync('pay_x');
        CancelAsaasPayment::dispatchSync('pay_que_nao_existe');
        CancelAsaasSubscription::dispatchSync('sub_que_nao_existe');

        $this->assertFalse($this->asaas->payments['pay_x']['deleted']);
    }

    public function test_an_account_that_does_not_leave_the_database_keeps_everything(): void
    {
        Queue::fake();
        $sa = User::factory()->superadmin()->create();
        [$stays, $goes] = User::factory()->count(2)->create()->load('account');
        $env = $this->envelope($stays, 'completed', ['sent_at' => now()]);
        Subscription::create(['account_id' => $stays->account_id, 'status' => 'active', 'value' => 50, 'asaas_subscription_id' => 'sub_123']);
        // O banco não apaga a conta, e nenhuma exceção avisa.
        Account::deleting(fn (Account $a) => $a->id !== $stays->account_id);

        $this->actingAs($sa)->delete(route('superadmin.accounts.destroy', $stays->account_id))->assertSessionMissing('success')
            ->assertSessionHas('error', "A conta {$stays->account->name} não foi excluída por uma falha, e nada dela foi apagado. Tente de novo em alguns minutos.");

        $this->assertModelExists($stays->account);
        $this->assertModelExists($stays);
        $this->assertModelExists($env);
        Storage::disk('local')->assertExists("envelopes/{$env->account_id}/{$env->id}/assinado.pdf");
        Queue::assertNotPushed(CancelAsaasSubscription::class);

        // Em lote, a que falha não para a outra, e a tela diz quantas ficaram.
        $this->post(route('superadmin.accounts.bulk'), ['action' => 'delete', 'ids' => [$stays->account_id, $goes->account_id]])
            ->assertSessionHas('error', '1 conta(s) excluída(s). 1 não mudou(aram) por uma falha: tente de novo em alguns minutos.');
        $this->assertModelExists($env);
        $this->assertModelMissing($goes->account);
    }

    /** No PostgreSQL, uma gravação recusada no meio da transação a desfaria inteira, sem nenhum erro. */
    public function test_a_refused_activity_record_never_undoes_the_operation_around_it(): void
    {
        $plan = DB::transaction(function () {
            $plan = Plan::factory()->create(['name' => 'Fica']);
            ActivityLog::record('teste', (new Contact)->forceFill(['account_id' => 999999]));

            return $plan->fresh();
        });

        $this->assertSame('Fica', $plan->fresh()?->name);
        $this->assertSame(0, ActivityLog::where('action', 'teste')->count());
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
