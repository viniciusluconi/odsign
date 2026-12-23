<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Auth\PasswordLinks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Convite de usuário por e-mail e link para criar a senha (App\Services\Auth\PasswordLinks): o administrador informa só
 * nome, e-mail e papel; a pessoa cria a própria senha por um link assinado de 7 dias e uso único. O mesmo link serve ao
 * "Enviar link para criar nova senha" do administrador e ao "Não sabe a senha atual?" de Meu perfil.
 */
class UserInviteTest extends TestCase
{
    /** @return Collection<int, EnvelopeNotification> */
    protected function mailsTo(string $email): Collection
    {
        return Mail::sent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => collect($m->to)->contains(fn ($to) => strcasecmp($to['address'], $email) === 0))->values();
    }

    public function test_admin_invites_with_name_email_and_role_and_the_person_creates_the_password_by_the_link(): void
    {
        $admin = User::factory()->create(['name' => 'Ana Admin']);
        $admin->account->update(['name' => 'Empresa Teste']);
        $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'Bruno Lima', 'email' => 'Bruno@Empresa.test', 'role' => 'sender', 'password' => 'ignorada'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Convite enviado para bruno@empresa.test.');

        $bruno = User::where('email', 'bruno@empresa.test')->sole();
        $this->assertSame([$admin->account_id, 'sender', 'active'], [$bruno->account_id, $bruno->role, $bruno->status]);
        $this->assertFalse(Hash::check('ignorada', $bruno->password), 'o administrador não define a senha');
        $this->assertNotNull($bruno->invited_at);
        $this->assertTrue(ActivityLog::where('action', 'user_invited')->where('target_id', $bruno->id)->where('user_id', $admin->id)->exists());

        $mails = $this->mailsTo('bruno@empresa.test');
        $this->assertCount(1, $mails);
        $this->assertSame('Ana Admin convidou você para o '.config('app.name'), $mails[0]->mailSubject);
        $this->assertSame('Criar minha senha', $mails[0]->actionText);
        $this->assertStringContainsString('na conta Empresa Teste, com o papel Remetente', implode(' ', $mails[0]->lines));
        $url = (string) $mails[0]->actionUrl;
        $this->assertStringContainsString('/criar-senha/'.$bruno->id.'/', $url);
        $this->assertStringContainsString('signature=', $url);

        // Na lista: convite enviado (ainda não entrou).
        $this->get(route('settings.users'))->assertInertia(fn ($p) => $p->where('linkDays', PasswordLinks::DAYS)
            ->where('users.data', fn ($users) => collect($users)->firstWhere('id', $bruno->id)['invite'] === 'sent'));

        // A pessoa abre o link (sem sessão), cria a senha e vai ao login com o e-mail preenchido.
        $this->post(route('logout'));
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->component('Auth/ResetPassword')->where('email', 'bruno@empresa.test')->where('invite', true)->where('action', fn ($a) => is_string($a) && str_contains($a, 'signature=')));
        $this->post($url, ['password' => '123', 'password_confirmation' => '123'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'segredo1', 'password_confirmation' => 'segredo1'])
            ->assertRedirect(route('login', ['email' => 'bruno@empresa.test']))->assertSessionHas('status', 'Senha criada. Entre com o seu e-mail e a nova senha.');
        $this->assertTrue(Hash::check('segredo1', $bruno->fresh()->password));

        // Uso único: com a senha nova, a marca muda e o mesmo link não vale mais.
        $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->where('action', null)->where('email', ''));
        $this->post($url, ['password' => 'outra12', 'password_confirmation' => 'outra12'])->assertSessionHas('error');
        $this->assertTrue(Hash::check('segredo1', $bruno->fresh()->password));
        $this->post(route('login'), ['email' => 'bruno@empresa.test', 'password' => 'segredo1'])->assertRedirect();
        $this->assertAuthenticatedAs($bruno);
    }

    public function test_the_link_expires_in_seven_days_and_cannot_be_tampered_with(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $url = PasswordLinks::url($user);
        $valid = fn (string $u) => $this->get($u)->assertOk()->viewData('page')['props']['action'] !== null;

        $this->assertTrue($valid($url));
        $this->assertFalse($valid(str_replace('/criar-senha/'.$user->id.'/', '/criar-senha/'.$other->id.'/', $url)), 'outro usuário com a mesma marca');
        $this->assertFalse($valid(preg_replace('/signature=[a-f0-9]+/', 'signature='.str_repeat('0', 64), $url)), 'assinatura trocada');
        $this->assertFalse($valid(preg_replace('/expires=\d+/', 'expires='.now()->addYear()->getTimestamp(), $url)), 'prazo esticado');

        $user->update(['status' => 'blocked']);
        $this->assertFalse($valid($url), 'usuário bloqueado');
        $user->update(['status' => 'active']);
        $this->assertTrue($valid($url));

        $this->travel(PasswordLinks::DAYS)->days();
        $this->travel(1)->minutes();
        $this->assertFalse($valid($url), 'vencido');
        $this->post($url, ['password' => 'segredo1', 'password_confirmation' => 'segredo1'])->assertSessionHas('error');
    }

    public function test_admin_resends_the_invite_or_sends_the_new_password_link_instead_of_typing_a_password(): void
    {
        $admin = User::factory()->create();
        $never = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'invited_at' => now()->subDays(10)]);
        $entered = User::factory()->role('viewer')->create(['account_id' => $admin->account_id, 'last_login_at' => now()->subDay()]);
        $outsider = User::factory()->create();
        $this->actingAs($admin);

        $this->get(route('settings.users'))->assertInertia(fn ($p) => $p->where('users.data', fn ($users) => collect($users)->firstWhere('id', $never->id)['invite'] === 'expired'
            && collect($users)->firstWhere('id', $entered->id)['invite'] === null));

        $this->post(route('settings.users.password-link', $never))->assertSessionHas('success', "Convite reenviado para {$never->email}.");
        $this->assertTrue($never->fresh()->invited_at->isToday());
        $this->post(route('settings.users.password-link', $never))->assertSessionHas('error');
        $this->assertCount(1, $this->mailsTo($never->email), 'um minuto entre dois envios');
        $this->travel(PasswordLinks::COOLDOWN + 1)->seconds();
        $this->post(route('settings.users.password-link', $never))->assertSessionHas('success');
        $this->assertCount(2, $this->mailsTo($never->email));

        $this->post(route('settings.users.password-link', $entered))->assertSessionHas('success', "Link para criar nova senha enviado para {$entered->email}.");
        $mail = $this->mailsTo($entered->email)->sole();
        $this->assertSame('Criar uma nova senha — '.config('app.name'), $mail->mailSubject);
        $this->assertStringContainsString("{$admin->name}, administrador da conta", implode(' ', $mail->lines));
        $this->assertTrue(ActivityLog::where('action', 'password_link_sent')->where('target_id', $entered->id)->exists());
        $this->assertNull($entered->fresh()->invited_at, 'quem já entrou não volta a "Convite enviado"');

        $this->post(route('settings.users.password-link', $outsider))->assertNotFound();
        $entered->update(['status' => 'blocked']);
        $this->post(route('settings.users.password-link', $entered))->assertSessionHas('error');

        // Editar não define mais a senha de ninguém.
        $before = $never->fresh()->password;
        $this->put(route('settings.users.update', $never), ['name' => $never->name, 'email' => $never->email, 'role' => 'sender', 'status' => 'active', 'password' => 'definida1'])->assertSessionHasNoErrors();
        $this->assertSame($before, $never->fresh()->password);

        // Excluído (de vez): some da lista e não há convite para reenviar.
        $this->delete(route('settings.users.destroy', $never))->assertSessionMissing('undo');
        $this->assertModelMissing($never);
        $this->get(route('settings.users'))->assertInertia(fn ($p) => $p->where('users.data', fn ($users) => collect($users)->doesntContain('id', $never->id)));
        $this->post(route('settings.users.password-link', $never->id))->assertNotFound();
    }

    public function test_a_big_team_has_pages_and_a_search(): void
    {
        $admin = User::factory()->create(['name' => 'Aline Administradora']);
        foreach (range(1, 30) as $i) {
            User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'name' => sprintf('Pessoa %02d', $i), 'email' => "pessoa{$i}@empresa.test"]);
        }
        User::factory()->create(['account_id' => $admin->account_id, 'name' => 'José da Conceição', 'email' => 'zeca@empresa.test', 'phone' => '5511987654321']);
        User::factory()->create(['name' => 'José de outra conta', 'phone' => '5511987654321']);
        $this->actingAs($admin);
        $page = fn (array $query = []) => $this->get(route('settings.users', $query))->assertOk()->viewData('page')['props'];

        $first = $page();
        $this->assertCount(25, $first['users']['data']);
        $this->assertSame([32, 32, 2], [$first['total'], $first['users']['meta']['total'], $first['users']['meta']['last_page']]);
        foreach (['conceicao jose', 'ZECA@', '(11) 98765-4321'] as $q) {
            $found = $page(['q' => $q]);
            $this->assertSame([['José da Conceição'], $q, 32], [array_column($found['users']['data'], 'name'), $found['filters']['q'], $found['total']], 'o total segue o da conta');
        }
    }

    /** O link leva o endereço: com ele corrigido, só um convite novo serve, e sai na hora, sem o intervalo entre dois envios. */
    public function test_correcting_the_address_of_an_invite_sends_it_again(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'Bruno Lima', 'email' => 'bruno@empressa.test', 'role' => 'sender'])->assertSessionHasNoErrors();
        $bruno = User::where('email', 'bruno@empressa.test')->sole();
        $old = (string) $this->mailsTo('bruno@empressa.test')->sole()->actionUrl;
        $save = fn (array $changes = []) => $this->actingAs($admin)->put(route('settings.users.update', $bruno), $changes + ['name' => 'Bruno Lima', 'email' => 'bruno@empresa.test', 'role' => 'sender', 'status' => 'active']);
        $opens = fn (string $url) => $this->get($url)->viewData('page')['props']['action'] !== null;

        $save()->assertSessionHas('success', 'Usuário atualizado. Enviamos o convite para bruno@empresa.test; o link do anterior não vale mais.');
        $this->assertSame([false, true], [$opens($old), $opens((string) $this->mailsTo('bruno@empresa.test')->sole()->actionUrl)]);
        $this->assertSame('sent', PasswordLinks::inviteStatus($bruno->fresh()));

        // Sem trocar o endereço, nada é enviado de novo.
        $save(['name' => 'Bruno de Lima', 'email' => 'Bruno@Empresa.test'])->assertSessionHas('success', 'Usuário atualizado.');
        $this->assertCount(1, $this->mailsTo('bruno@empresa.test'));

        // Bloqueado não recebe convite, e a lista não diz que ele foi enviado.
        $save(['email' => 'bruno.lima@empresa.test', 'status' => 'blocked'])->assertSessionHas('success', 'Usuário atualizado. O convite não foi enviado: desbloqueie a pessoa e envie pelo menu de ações.');
        $this->assertCount(0, $this->mailsTo('bruno.lima@empresa.test'));
        $this->assertNull(PasswordLinks::inviteStatus($bruno->fresh()));
    }

    /** Também quando a equipe corrige o endereço pelo Superadmin. */
    public function test_the_team_correcting_the_address_of_an_invite_sends_it_again(): void
    {
        $admin = User::factory()->create();
        $bruno = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'email' => 'bruno@empressa.test', 'email_verified_at' => null, 'invited_at' => now()]);
        $this->actingAs(User::factory()->superadmin()->create())
            ->put(route('superadmin.users.update', $bruno), ['name' => 'Bruno', 'email' => 'bruno@empresa.test', 'account_id' => $admin->account_id, 'role' => 'sender', 'status' => 'active'])
            ->assertSessionHas('success', 'Usuário atualizado. Enviamos o convite para bruno@empresa.test; o link do anterior não vale mais.');
        $this->assertCount(1, $this->mailsTo('bruno@empresa.test'));
    }

    public function test_profile_sends_the_link_to_the_own_email_but_not_while_impersonating(): void
    {
        $user = User::factory()->create(['last_login_at' => now()]);
        $this->actingAs($user)->post(route('settings.password.link'))->assertSessionHas('success', "Enviamos para {$user->email} um link para criar uma nova senha. Ele vale por 7 dias.");
        $mail = $this->mailsTo($user->email)->sole();
        $this->assertStringContainsString('Você pediu um link para criar uma nova senha', implode(' ', $mail->lines));
        $this->assertTrue($this->get((string) $mail->actionUrl)->viewData('page')['props']['action'] !== null, 'abre com a sessão do app aberta');

        $this->withSession(['impersonator_id' => User::factory()->superadmin()->create()->id])->post(route('settings.password.link'))->assertForbidden();
    }

    /** A equipe corrige o endereço do convite e, no mesmo Salvar, muda a conta ou bloqueia: o convite sai de novo, ou a tela diz que não saiu. */
    #[TestWith(['nada mais'])]
    #[TestWith(['a conta'])]
    #[TestWith(['o bloqueio'])]
    public function test_the_invite_corrected_by_the_team_with_another_change(string $also): void
    {
        $admin = User::factory()->create(['last_login_at' => now()]);
        $this->actingAs($admin)->post(route('settings.users.store'), ['name' => 'Bia', 'email' => 'bia@errado.test', 'role' => 'sender'])->assertSessionHasNoErrors();
        $bia = User::where('email', 'bia@errado.test')->sole();
        $account = $also === 'a conta' ? Account::factory()->create(['name' => 'Conta Nova']) : $bia->account;
        $this->actingAs(User::factory()->superadmin()->create())->put(route('superadmin.users.update', $bia), ['name' => 'Bia', 'email' => 'bia@certo.test', 'role' => 'sender',
            'account_id' => $account->id, 'status' => $also === 'o bloqueio' ? 'blocked' : 'active'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn (string $m) => str_contains($m, $also === 'o bloqueio' ? 'O convite não foi enviado' : 'Enviamos o convite para bia@certo.test'));

        $mails = $this->mailsTo('bia@certo.test');
        $this->assertCount($also === 'o bloqueio' ? 0 : 1, $mails);
        if ($mails->isNotEmpty()) {
            $this->assertStringContainsString($account->name, json_encode([$mails[0]->heading, $mails[0]->lines, $mails[0]->details], JSON_UNESCAPED_UNICODE));
        }
    }
}
