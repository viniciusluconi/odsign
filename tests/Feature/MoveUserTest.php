<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Folder;
use App\Models\User;
use App\Services\Erasure;
use App\Services\Mobile\DeviceSessions;
use App\Support\Tenant;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Superadmin › Usuários › Mover de conta: a pessoa leva só o próprio acesso. O que é da conta de origem fica nela, com quem
 * continua lá, e nada de uma conta chega a outra.
 */
class MoveUserTest extends TestCase
{
    use SendsEnvelopes;

    protected Account $from;

    protected Account $to;

    protected User $stays;

    protected User $ana;

    protected User $sa;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->from = Account::factory()->create(['name' => 'Empresa A']);
        $this->to = Account::factory()->create(['name' => 'Empresa B']);
        $this->stays = User::factory()->create(['account_id' => $this->from->id, 'name' => 'Admin A', 'email' => 'admin@a.test']);
        User::factory()->create(['account_id' => $this->to->id, 'name' => 'Admin B', 'email' => 'admin@b.test']);
        $this->ana = User::factory()->create(['account_id' => $this->from->id, 'name' => 'Ana', 'email' => 'ana@a.test']);
        $this->sa = User::factory()->superadmin()->create();
    }

    /** Envelope em curso da Ana, na Empresa A. */
    protected function contract(): Envelope
    {
        return $this->sent($this->ana, [$this->person('Cliente', 'cliente@x.test')], ['subject' => 'Contrato da Empresa A']);
    }

    protected function move(User $user, Account $to): void
    {
        $this->asTeam()->post(route('superadmin.users.bulk'), ['action' => 'move', 'ids' => [$user->id], 'account_id' => $to->id]);
        Tenant::clear();
    }

    protected function asTeam(): static
    {
        auth()->logout();

        return $this->actingAs($this->sa);
    }

    public function test_documents_folders_and_templates_stay_in_the_account_with_who_continues_there(): void
    {
        $env = $this->contract();
        $template = Envelope::forceCreate(['account_id' => $this->from->id, 'sender_id' => $this->ana->id, 'is_template' => true, 'template_name' => 'Modelo', 'status' => 'created']);
        $folder = Folder::withoutGlobalScopes()->forceCreate(['account_id' => $this->from->id, 'user_id' => $this->ana->id, 'name' => 'Contratos']);

        $this->move($this->ana, $this->to);
        $this->assertSame('1 usuário(s) movido(s).', session('success'));
        $this->assertSame($this->to->id, $this->ana->fresh()->account_id);
        $this->assertSame([$this->stays->id, $this->stays->id, $this->stays->id], [$env->fresh()->sender_id, $template->fresh()->sender_id, $folder->fresh()->user_id]);

        // O documento concluído depois da mudança vai a quem ficou na Empresa A.
        $this->signAs($env->recipients()->first()->issueToken());
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertNotEmpty($this->mailsTo('admin@a.test'));
        $this->assertEmpty($this->mailsTo('ana@a.test'));
        $this->assertEmpty($this->mailsTo('admin@b.test'));

        // A mudança aparece no histórico da conta de onde a pessoa saiu.
        $log = ActivityLog::where('action', 'user_moved')->sole();
        $this->assertSame([$this->from->id, 'Ana, de Empresa A para Empresa B', 'Admin A'], [$log->account_id, $log->description, $log->changes['envelopes ficam com']]);
    }

    public function test_the_edit_drawer_moves_by_the_same_rule_and_says_who_kept_the_documents(): void
    {
        $env = $this->contract();
        $data = ['name' => 'Ana', 'email' => 'ana@a.test', 'role' => 'sender', 'status' => 'active'];

        // Sem trocar a conta, nada muda de mãos.
        $this->asTeam()->put(route('superadmin.users.update', $this->ana), $data + ['account_id' => $this->from->id])->assertSessionHas('success', 'Usuário atualizado.');
        $this->assertSame($this->ana->id, $env->fresh()->sender_id);

        $this->put(route('superadmin.users.update', $this->ana), $data + ['account_id' => $this->to->id])->assertSessionHas('success', 'Usuário atualizado. Os envelopes e modelos ficaram em Empresa A, com Admin A.');
        $this->assertSame($this->stays->id, $env->fresh()->sender_id);
    }

    public function test_someone_with_documents_and_no_one_to_keep_them_does_not_leave(): void
    {
        $env = $this->contract();
        app(Erasure::class)->user($this->stays, null); // a Ana fica sozinha na Empresa A

        $this->move($this->ana, $this->to);
        $this->assertSame('0 usuário(s) movido(s). 1 com envelopes e sem outro usuário na conta não foi(ram) movido(s).', session('success'));
        $this->asTeam()->put(route('superadmin.users.update', $this->ana), ['name' => 'Outro nome', 'email' => 'ana@a.test', 'role' => 'admin', 'status' => 'active', 'account_id' => $this->to->id])
            ->assertSessionHasErrors(['account_id' => 'Ana tem envelopes, e a conta Empresa A não tem outra pessoa para ficar com eles. Crie outro usuário nela antes.']);
        $this->assertSame([$this->from->id, 'Ana', $this->ana->id], [$this->ana->fresh()->account_id, $this->ana->fresh()->name, $env->fresh()->sender_id]);

        // Sem envelopes, sai.
        $env->forceDelete();
        $this->move($this->ana, $this->to);
        $this->assertSame($this->to->id, $this->ana->fresh()->account_id);
    }

    public function test_tokens_and_sessions_of_the_old_account_do_not_open_the_new_one(): void
    {
        [, $api] = ApiToken::issue($this->ana, 'ERP da Empresa A');
        $phone = app(DeviceSessions::class)->open($this->ana, 'password', ['platform' => 'android', 'name' => 'Celular'])['token'];
        $as = function (string $token, string $url) {
            auth()->forgetGuards();
            Tenant::clear();

            return $this->withHeaders(['Authorization' => 'Bearer '.$token])->getJson($url)->getStatusCode();
        };
        $this->assertSame([200, 200], [$as($api, '/api/v1/envelopes'), $as($phone, '/api/app/me')]);

        $this->withHeaders(['Authorization' => '']);
        $this->move($this->ana, $this->to);
        $this->assertSame([401, 401], [$as($api, '/api/v1/envelopes'), $as($phone, '/api/app/me')]);
    }

    public function test_deleting_someone_never_hands_documents_to_another_account(): void
    {
        // Quem mudou de conta antes desta regra ainda é o remetente do que deixou na conta antiga.
        $env = $this->contract();
        $this->ana->update(['account_id' => $this->to->id]);

        $this->asTeam()->delete(route('superadmin.users.destroy', $this->ana))->assertSessionHas('success');
        $this->assertModelMissing($this->ana);
        $this->assertSame($this->stays->id, $env->fresh()->sender_id);
    }

    /** O administrador da conta nova não recebe, nem ouve que recebeu, o que ficou na conta antiga. */
    public function test_the_administrator_is_told_only_about_the_envelopes_of_the_own_account(): void
    {
        $env = $this->contract();
        $this->ana->update(['account_id' => $this->to->id]);
        $boss = User::factory()->create(['account_id' => $this->to->id, 'role' => 'admin']);

        $this->actingAs($boss)->delete(route('settings.users.destroy', $this->ana))->assertSessionHas('success', 'Usuário excluído.');
        $this->assertSame($this->stays->id, $env->fresh()->sender_id);
    }

    /** Quem saiu de uma conta que ficou vazia ainda é o remetente do que deixou lá: a tela diz por que não exclui, e o que fazer. */
    public function test_a_refused_deletion_says_why(): void
    {
        $env = $this->contract();
        $this->ana->update(['account_id' => $this->to->id]);
        $this->stays->delete();
        $why = 'Ana tem envelopes, e a conta Empresa A não tem outra pessoa para ficar com eles. Crie outro usuário nela antes.';

        $this->asTeam()->delete(route('superadmin.accounts.destroy', $this->to))->assertSessionHas('error', "A conta {$this->to->name} não foi excluída. {$why}");
        $this->asTeam()->post(route('superadmin.accounts.bulk'), ['action' => 'delete', 'ids' => [$this->to->id]])
            ->assertSessionHas('error', "0 conta(s) excluída(s). 1 não foi(ram) excluída(s). {$this->to->name}: {$why}");
        $this->asTeam()->delete(route('superadmin.users.destroy', $this->ana))->assertSessionHas('error', $why);
        $boss = User::factory()->create(['account_id' => $this->to->id, 'role' => 'admin']);
        $this->actingAs($boss)->delete(route('settings.users.destroy', $this->ana))
            ->assertSessionHas('error', 'Ana tem envelopes em outra conta. Bloqueie o acesso e fale com o atendimento para excluir.'); // sem o nome da conta
        $this->assertModelExists($this->ana);
        $this->assertSame($this->ana->id, $env->fresh()->sender_id);
    }

    public function test_an_account_with_someone_who_came_from_another_one_can_be_deleted(): void
    {
        $env = $this->contract();
        $this->ana->update(['account_id' => $this->to->id]);

        $this->asTeam()->delete(route('superadmin.accounts.destroy', $this->to))->assertRedirect(route('superadmin.accounts.index'));
        $this->assertModelMissing($this->to);
        $this->assertModelMissing($this->ana);
        $this->assertSame($this->stays->id, $env->fresh()->sender_id);
    }
}
