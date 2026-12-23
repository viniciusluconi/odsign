<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\LoginAttempts;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Tentativas de entrar no site e nos apps: a senha errada tem um teto por rede e um por conta, e nenhum deles alcança quem está
 * só entrando, mesmo com o escritório inteiro na mesma internet ou com alguém errando a senha dela de propósito.
 */
class LoginLimitsTest extends TestCase
{
    use SendsEnvelopes;

    protected const OFFICE = '203.0.113.10';

    protected function site(string $email, string $password, string $ip): TestResponse
    {
        auth()->logout();
        $this->flushSession();

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $email, 'password' => $password]);
    }

    /** Entrou mesmo: a senha recusada também volta para o endereço de onde saiu. */
    protected function enters(string $email, string $password, string $ip): void
    {
        $this->site($email, $password, $ip)->assertSessionHasNoErrors()->assertRedirect(route('home'));
        $this->assertAuthenticated();
    }

    protected function phone(string $email, string $password, string $ip): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/app/auth/login', ['email' => $email, 'password' => $password]);
    }

    protected function user(string $email): User
    {
        return User::factory()->create(['email' => $email, 'password' => 'senha-certa']);
    }

    public function test_one_password_tried_in_many_accounts_stops_at_the_network(): void
    {
        $this->user('ana@teste.test');
        $this->user('bia@teste.test');
        // A Ana já entrou por esta rede; a Bia, nunca.
        $this->enters('ana@teste.test', 'senha-certa', self::OFFICE);
        for ($i = 0; $i < LoginAttempts::PER_NETWORK; $i++) {
            // Alternando o site e o app: a contagem é a mesma.
            $i % 2 ? $this->site("pessoa{$i}@teste.test", '123456', self::OFFICE)->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.'])
                : $this->phone("pessoa{$i}@teste.test", '123456', self::OFFICE)->assertStatus(422)->assertJsonPath('errors.email.0', 'E-mail ou senha incorretos.');
        }
        $this->phone('bia@teste.test', '123456', self::OFFICE)->assertStatus(422)->assertJsonPath('errors.email.0', 'Muitas tentativas a partir desta conexão. Tente de novo em 10 min.');
        $this->site('bia@teste.test', 'senha-certa', self::OFFICE)->assertSessionHasErrors('email');

        $this->phone('ana@teste.test', 'senha-certa', self::OFFICE)->assertOk()->assertJsonPath('status', 'signed_in');
        $this->phone('bia@teste.test', 'senha-certa', '198.51.100.4')->assertOk();
        $this->travel(11)->minutes();
        $this->enters('bia@teste.test', 'senha-certa', self::OFFICE);
    }

    public function test_many_passwords_tried_in_one_account_stop_without_locking_the_person_out(): void
    {
        $ana = $this->user('ana@teste.test');
        $this->enters('ana@teste.test', 'senha-certa', self::OFFICE);
        $this->travel(5)->minutes();
        for ($i = 0; $i < LoginAttempts::PER_ACCOUNT; $i++) {
            // Cada tentativa de uma rede, com o e-mail escrito de outro jeito: é a mesma conta.
            $this->phone($i % 2 ? 'ANA@teste.test' : 'ana@teste.test', "tentativa{$i}", "198.51.{$i}.7")->assertStatus(422);
        }
        $blocked = 'Muitas tentativas de entrar nesta conta. Tente de novo em 60 min ou crie uma nova senha em Esqueci minha senha.';
        $this->phone('ana@teste.test', 'senha-certa', '192.0.2.1')->assertStatus(422)->assertJsonPath('errors.email.0', $blocked);

        // No escritório, onde ela já entrou, tudo igual: a rede do celular dela muda só o final do endereço.
        $this->enters('ana@teste.test', 'senha-certa', '203.0.113.99');
        $this->phone('ana@teste.test', 'senha-certa', self::OFFICE)->assertOk();
        // De um lugar novo, a nova senha criada pelo e-mail abre na hora.
        $this->phone('ana@teste.test', 'senha-certa', '192.0.2.1')->assertStatus(422);
        $ana->forceFill(['password' => 'senha-nova'])->save();
        event(new PasswordReset($ana));
        $this->phone('ana@teste.test', 'senha-nova', '192.0.2.1')->assertOk();
    }

    /** A mensagem manda criar uma nova senha: criada no celular, ela abre também no escritório, mesmo com alguém ainda errando a dela. */
    public function test_a_new_password_opens_everywhere(): void
    {
        $ana = $this->user('ana@teste.test');
        $this->enters('ana@teste.test', 'senha-certa', self::OFFICE);
        for ($i = 0; $i < LoginAttempts::PER_ACCOUNT; $i++) {
            $this->travel(20)->seconds();
            $this->phone('ana@teste.test', "errada{$i}", self::OFFICE);
        }
        $this->phone('ana@teste.test', 'senha-certa', self::OFFICE)->assertStatus(422);

        $phone = '192.0.2.77';
        $this->withServerVariables(['REMOTE_ADDR' => $phone]);
        $ana->forceFill(['password' => 'senha-nova'])->save();
        request()->server->set('REMOTE_ADDR', $phone);
        event(new PasswordReset($ana));
        $this->phone('ana@teste.test', 'senha-nova', self::OFFICE)->assertOk();
        for ($i = 0; $i < LoginAttempts::PER_ACCOUNT; $i++) {
            $this->phone('ana@teste.test', "tentativa{$i}", "198.51.{$i}.7");
        }
        $this->phone('ana@teste.test', 'senha-nova', $phone)->assertOk();
    }

    public function test_the_account_that_does_not_exist_gets_the_same_answer(): void
    {
        for ($i = 0; $i < LoginAttempts::PER_ACCOUNT; $i++) {
            $this->phone('ninguem@teste.test', '123456', "198.51.{$i}.7");
        }
        $this->phone('ninguem@teste.test', '123456', '192.0.2.1')->assertStatus(422)->assertJsonPath('errors.email.0', fn (string $m) => str_starts_with($m, 'Muitas tentativas de entrar nesta conta.'));
    }

    public function test_a_whole_office_signs_in_at_the_same_time(): void
    {
        $people = collect(range(1, 70))->map(fn ($i) => $this->user("colega{$i}@teste.test"));
        foreach ($people as $i => $person) {
            // Um em cada sete erra a senha três vezes antes de acertar.
            for ($wrong = 0; $i % 7 === 0 && $wrong < 3; $wrong++) {
                $this->site($person->email, 'esqueci', self::OFFICE)->assertSessionHasErrors('email');
            }
            $i % 2 ? $this->enters($person->email, 'senha-certa', self::OFFICE)
                : $this->phone($person->email, 'senha-certa', self::OFFICE)->assertOk();
        }
    }

    public function test_each_route_has_its_own_count_in_the_network(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => self::OFFICE]);
        // Os apps dos colegas abrem ao mesmo tempo: a tela de entrar e a renovação da sessão.
        for ($i = 0; $i < 50; $i++) {
            $this->getJson('/api/app/auth/options')->assertOk();
            $this->postJson('/api/app/auth/firebase/refresh');
        }
        for ($i = 0; $i < 30; $i++) {
            $this->assertNotSame(429, $this->postJson('/api/app/auth/two-factor', ['challenge' => 'x', 'code' => '123456'])->status());
        }
        $this->assertNotSame(429, $this->postJson('/api/app/signup', [])->status());
        // O passo que não leva o e-mail (a senha que liga o Google) conta por navegador.
        for ($i = 0; $i < 8; $i++) {
            $this->post('/google/vincular/senha', ['password' => 'x'])->assertRedirect();
        }
        $this->withCookie(config('session.cookie'), str_repeat('a', 40));
        $status = array_map(fn () => $this->post('/google/vincular/senha', ['password' => 'x'])->status(), range(1, 6));
        $this->assertSame([302, 429], [$status[4], $status[5]]);
    }

    public function test_an_assembly_informs_the_cpf_on_the_same_network(): void
    {
        $env = $this->sent(User::factory()->create(), array_map(fn ($i) => $this->person("Condômino {$i}", "c{$i}@teste.test", null, ['require_tax_id' => true]), range(1, 30)));
        auth()->logout();
        foreach (range(1, 30) as $i) {
            $t = $this->tokenFrom($this->mailsTo("c{$i}@teste.test")[0]);
            $this->post(route('signing.consent', $t));
            $this->postJson(route('signing.tax-id', $t), ['tax_id' => '529.982.247-25'])->assertOk();
            $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        }
        $this->assertSame('completed', $env->fresh()->status);
        // Quem insiste no próprio link continua com o limite dele.
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test', null, ['require_tax_id' => true])]);
        $t = $this->tokenFrom($this->mailsTo('ana@teste.test')->last());
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $status = collect(range(1, 31))->map(fn () => $this->postJson(route('signing.tax-id', $t), ['tax_id' => '111.111.111-11'])->status());
        $this->assertSame([422, 429], [$status[29], $status[30]]);
    }
}
