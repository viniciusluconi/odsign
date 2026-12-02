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

        $this->actingAs($ana)->put(route('settings.profile.update'), ['name' => $ana->name, 'email' => 'Bia@Empresa.test', 'timezone' => 'America/Sao_Paulo', 'current_password' => 'senha-atual'])
            ->assertSessionHasErrors('email');
    }
}
