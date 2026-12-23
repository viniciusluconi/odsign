<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Cada rota conta só os próprios pedidos por minuto: usar uma tela não gasta as tentativas de outra. */
class ThrottleEachRouteTest extends TestCase
{
    public function test_using_one_screen_never_uses_up_the_attempts_of_another(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create());
        foreach (range(1, 30) as $i) {
            $this->getJson(route('search', ['q' => 'contrato']))->assertOk();
            $this->postJson(route('notifications.update'), ['action' => 'read', 'ids' => [$i]])->assertOk();
        }
        // Cinco por minuto, e o limite continua valendo.
        $this->post(route('settings.password.link'))->assertRedirect()->assertSessionHas('success');
        $statuses = array_map(fn () => $this->post(route('settings.password.link'))->getStatusCode(), range(1, 5));
        $this->assertSame([302, 302, 302, 302, 429], $statuses);
    }

    /** Sem login, a conta é por endereço de rede: num escritório, todo mundo sai pelo mesmo. */
    public function test_people_on_the_same_network_do_not_block_what_others_are_doing(): void
    {
        $code = fn () => $this->post(route('login.two-factor.verify'), ['code' => '000000'])->getStatusCode();
        $this->assertSame([302, 429], array_values(array_unique(array_map($code, range(1, 11)))));

        $this->post(route('signup.start'), ['email' => 'ana@teste.test'])->assertStatus(302);
        $this->post(route('login.code.verify'), ['code' => '000000'])->assertStatus(302);
    }
}
