<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class InstallAndPasswordTest extends TestCase
{
    protected bool $installed = false;

    public function test_install_runs_once_and_then_returns_404(): void
    {
        $this->get('/login')->assertRedirect('/instalar');
        $this->get('/instalar')->assertOk();

        $this->post('/instalar', ['company' => 'Empresa X', 'name' => 'Ana Admin', 'email' => 'ana@empresa.test', 'password' => '123456', 'password_confirmation' => '123456'])
            ->assertRedirect(route('login'));

        $admin = User::where('email', 'ana@empresa.test')->first();
        $this->assertTrue($admin->is_superadmin);
        $this->assertNotNull($admin->account_id);

        $this->get('/instalar')->assertNotFound();
        $this->post('/instalar', ['company' => 'Outra', 'name' => 'B', 'email' => 'b@b.test', 'password' => '123456', 'password_confirmation' => '123456'])->assertNotFound();
        $this->assertSame(1, User::where('is_superadmin', true)->count());
    }

    /** O banco fora do ar é uma falha passageira: ninguém vê a tela de instalação, nem o endereço dele. */
    public function test_a_database_that_does_not_answer_is_not_a_new_installation(): void
    {
        config(['app.debug' => false, 'database.connections.fora' => ['driver' => 'sqlite', 'database' => '/pasta-que-nao-existe/banco-interno.sqlite'], 'session.driver' => 'array', 'cache.default' => 'array']);
        $default = config('database.default');
        config(['database.default' => 'fora']);
        try {
            $login = $this->get('/login');
            $install = $this->get('/instalar');
        } finally {
            config(['database.default' => $default]);
        }
        $login->assertStatus(500)->assertDontSee('banco-interno');
        $install->assertOk()->assertDontSee('banco-interno')->assertInertia(fn ($p) => $p->component('Install')->where('database.ok', false));
    }

    public function test_password_with_five_characters_is_rejected(): void
    {
        $this->post('/instalar', ['company' => 'Empresa', 'name' => 'Ana', 'email' => 'ana@x.test', 'password' => '12345', 'password_confirmation' => '12345'])
            ->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_numeric_six_character_password_is_accepted_and_login_works(): void
    {
        $this->post('/instalar', ['company' => 'Empresa', 'name' => 'Ana', 'email' => 'ana@x.test', 'password' => '123456', 'password_confirmation' => '123456'])
            ->assertSessionHasNoErrors();

        $this->post('/login', ['email' => 'ana@x.test', 'password' => '123456'])->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->post('/instalar', ['company' => 'E', 'name' => 'Ana', 'email' => 'ana@x.test', 'password' => '123456', 'password_confirmation' => '123456']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'ana@x.test', 'password' => 'errada']);
        }
        $this->post('/login', ['email' => 'ana@x.test', 'password' => '123456'])->assertStatus(429);
    }
}
