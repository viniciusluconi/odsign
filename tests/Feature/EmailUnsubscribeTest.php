<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Mail\Unsubscribe;
use Tests\TestCase;

/**
 * Descadastro dos avisos por e-mail pelo link do rodapé: público e sem login, só vale com a assinatura da URL (fica fora
 * da varredura do TenantIsolationTest, que cobre as rotas logadas).
 */
class EmailUnsubscribeTest extends TestCase
{
    private function path(User $user, string $type): string
    {
        return (string) str(Unsubscribe::url($user, $type))->after(rtrim((string) config('app.url'), '/'));
    }

    public function test_signed_link_turns_off_only_that_email(): void
    {
        $user = User::factory()->create();
        $path = $this->path($user, 'envelope.completed');

        $this->get($path)->assertOk()->assertSee('Parar de receber');
        $this->post($path)->assertOk()->assertSee('Pronto');

        $this->assertFalse(data_get($user->fresh()->notification_preferences, 'email.envelope:completed'));
        $this->assertNull(data_get($user->fresh()->notification_preferences, 'email.envelope:declined'));
    }

    public function test_link_without_a_valid_signature_is_refused(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $signed = $this->path($user, 'envelope.completed');

        // Sem assinatura, com a assinatura de outro usuário ou com outro aviso no lugar.
        $this->get("/email/descadastrar/{$user->id}/envelope.completed")->assertStatus(400);
        $this->post(str_replace("/{$user->id}/", "/{$other->id}/", $signed))->assertStatus(400);
        $this->post(str_replace('envelope.completed', 'envelope.declined', $signed))->assertStatus(400);

        $this->assertNull($user->fresh()->notification_preferences);
        $this->assertNull($other->fresh()->notification_preferences);
    }
}
