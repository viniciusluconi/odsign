<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/** E-mail de login sem diferença de maiúsculas: gravado em minúsculas e achado com qualquer caixa. */
class EmailCaseTest extends TestCase
{
    public function test_email_is_stored_in_lowercase(): void
    {
        $user = User::factory()->create(['email' => '  Ana@Empresa.TEST ']);

        $this->assertSame('ana@empresa.test', $user->fresh()->email);
    }

    public function test_login_accepts_the_email_with_any_case(): void
    {
        User::factory()->create(['email' => 'ana@empresa.test', 'password' => '123456']);

        $this->post(route('login'), ['email' => 'Ana@Empresa.Test', 'password' => '123456'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_profile_refuses_another_users_email_with_other_case(): void
    {
        User::factory()->create(['email' => 'bia@empresa.test']);
        $ana = User::factory()->create(['email' => 'ana@empresa.test', 'password' => 'senha-atual']);

        $this->actingAs($ana)->post(route('settings.profile.email.request'), ['email' => 'Bia@Empresa.test', 'current_password' => 'senha-atual'])
            ->assertSessionHasErrors('email');
    }

    /** No Superadmin também: a regra de e-mail único compara com as letras como vieram, e o banco guarda em minúsculas. */
    public function test_the_superadmin_is_told_that_the_email_is_in_use_with_other_case(): void
    {
        $this->actingAs(User::factory()->superadmin()->create());
        $ana = User::factory()->create(['email' => 'ana@empresa.test']);
        $bia = User::factory()->create(['email' => 'bia@empresa.test', 'account_id' => $ana->account_id]);
        $person = ['name' => 'Outra Pessoa', 'email' => ' ANA@Empresa.TEST', 'role' => 'sender', 'account_id' => $ana->account_id];
        $this->postJson(route('superadmin.users.store'), $person + ['password' => 'segredo1'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->putJson(route('superadmin.users.update', $bia), $person + ['status' => 'active'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson(route('superadmin.team.store'), ['name' => 'Outra Pessoa', 'email' => 'ANA@EMPRESA.TEST', 'password' => 'segredo1', 'modules' => []])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson(route('superadmin.accounts.store'), ['name' => 'Conta', 'admin_name' => 'Outra Pessoa', 'admin_email' => 'ANA@EMPRESA.TEST', 'admin_password' => 'segredo1'])->assertStatus(422)
            ->assertJsonValidationErrors(['admin_email' => 'Este e-mail do administrador já está em uso.']);
        $this->assertSame(3, User::count());
    }
}
