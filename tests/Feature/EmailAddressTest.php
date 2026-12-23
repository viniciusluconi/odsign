<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Todo formulário que guarda um e-mail aceita só o que o envio aceita: "maria@gmail", sem o fim do domínio, volta na hora. */
class EmailAddressTest extends TestCase
{
    /** @return array<string, \Closure(string): TestResponse> cada formulário com o e-mail dado */
    protected function forms(User $admin): array
    {
        [, $token] = ApiToken::issue($admin, 'App do celular (iPhone)', 'device');
        $app = fn (string $url, array $data) => $this->withHeaders(['Authorization' => "Bearer {$token}"])->postJson("/api/app/{$url}", $data);
        $team = User::factory()->superadmin()->create();
        $customer = User::factory()->create();

        return [
            'contato' => fn (string $email) => $this->actingAs($admin)->postJson(route('contacts.store'), ['name' => 'Maria', 'email' => $email]),
            'contato no app' => fn (string $email) => $app('contacts', ['name' => 'Maria', 'email' => $email]),
            'e-mail de cobrança' => fn (string $email) => $this->actingAs($admin)->putJson(route('settings.account.update'), ['name' => 'Empresa', 'email' => $email]),
            'convite' => fn (string $email) => $this->actingAs($admin)->postJson(route('settings.users.store'), ['name' => 'Maria', 'email' => $email, 'role' => 'sender']),
            'usuário' => fn (string $email) => $this->actingAs($admin)->putJson(route('settings.users.update', $customer->forceFill(['account_id' => $admin->account_id])->saveQuietly() ? $customer : 0), ['name' => 'Maria', 'email' => $email, 'role' => 'sender', 'status' => 'active']),
            'e-mail de login' => fn (string $email) => $this->actingAs($admin)->postJson(route('settings.profile.email.request'), ['email' => $email, 'current_password' => 'password']),
            'e-mail de login no app' => fn (string $email) => $app('profile/email', ['email' => $email, 'current_password' => 'password']),
            'conta no Superadmin' => fn (string $email) => $this->actingAs($team)->postJson(route('superadmin.accounts.store'), ['name' => 'Empresa', 'email' => $email]),
            'administrador da conta no Superadmin' => fn (string $email) => $this->actingAs($team)->postJson(route('superadmin.accounts.store'), ['name' => 'Empresa', 'admin_name' => 'Maria', 'admin_email' => $email, 'admin_password' => 'segredo1']),
            'usuário no Superadmin' => fn (string $email) => $this->actingAs($team)->postJson(route('superadmin.users.store'), ['name' => 'Maria', 'email' => $email, 'account_id' => $admin->account_id, 'role' => 'sender', 'password' => 'segredo1']),
            'equipe' => fn (string $email) => $this->actingAs($team)->postJson(route('superadmin.team.store'), ['name' => 'Maria', 'email' => $email, 'password' => 'segredo1']),
        ];
    }

    public function test_an_address_without_the_end_of_the_domain_is_refused(): void
    {
        $admin = User::factory()->create();
        foreach ($this->forms($admin) as $where => $send) {
            $errors = $send('maria@gmail')->assertStatus(422)->json('errors');
            $this->assertSame(['Informe um e-mail válido.'], $errors['email'] ?? $errors['admin_email'] ?? null, $where);
        }
        $this->app['auth']->forgetGuards();
        $this->postJson(route('signup.start'), ['email' => 'maria@gmail'])->assertStatus(422)->assertJsonPath('errors.email.0', 'Informe um e-mail válido.');
        $this->postJson('/api/app/signup', ['email' => 'maria@gmail'])->assertStatus(422);
        $this->assertSame(0, DB::table('signups')->count());
    }

    public function test_real_addresses_are_accepted(): void
    {
        $admin = User::factory()->create();
        $n = 0;
        foreach ($this->forms($admin) as $where => $send) {
            $this->travel(2)->minutes();
            $email = 'maria+contrato'.++$n.'@filial-sul.empresa.com.br';
            $this->assertLessThan(400, $send($email)->getStatusCode(), $where);
        }
        $this->assertSame(['maria+contrato1@filial-sul.empresa.com.br', 'maria+contrato2@filial-sul.empresa.com.br'], Contact::withoutGlobalScopes()->orderBy('id')->pluck('email')->all());
    }

    /** Bloquear, desbloquear e renomear não dependem de corrigir um endereço antigo, que a pessoa troca depois. */
    public function test_an_old_address_does_not_stop_the_other_changes(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'email' => 'maria@gmail']);
        $data = ['name' => 'Maria Souza', 'email' => 'Maria@gmail', 'role' => 'sender', 'status' => 'blocked'];

        $this->actingAs($admin)->put(route('settings.users.update', $user), $data)->assertSessionHasNoErrors();
        $this->assertSame('blocked', $user->fresh()->status);
        $this->actingAs(User::factory()->superadmin()->create())->put(route('superadmin.users.update', $user), ['status' => 'active', 'account_id' => $user->account_id] + $data)->assertSessionHasNoErrors();
        $this->assertSame(['active', 'maria@gmail'], [$user->fresh()->status, $user->fresh()->email]);
    }
}
