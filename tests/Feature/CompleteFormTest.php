<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Um pedido maior do que o PHP lê por formulário (max_input_vars) nunca segue pela metade. */
class CompleteFormTest extends TestCase
{
    use RefreshDatabase;

    private function envelope(int $fields): array
    {
        return [
            'subject' => 'Contrato',
            'files' => [$this->fixturePdf()],
            'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link']],
            'fields' => array_fill(0, $fields, ['recipient_index' => 0, 'type' => 'signature', 'page' => 1, 'x' => 60, 'y' => 60]),
        ];
    }

    public function test_form_over_the_limit_is_refused_whole(): void
    {
        [, $token] = ApiToken::issue(User::factory()->create(), 'ERP');
        $this->withToken($token)->withHeader('Accept', 'application/json');
        $limit = (int) ini_get('max_input_vars');

        // Cinco valores por campo: só o que passa do limite volta, e nada é criado pela metade.
        $this->post('/api/v1/envelopes', $this->envelope(intdiv($limit, 5)))
            ->assertUnprocessable()->assertJsonValidationErrors('envelope')->assertJsonMissingValidationErrors('recipients');
        $this->assertSame(0, Envelope::withoutGlobalScopes()->count());

        $this->post('/api/v1/envelopes', $this->envelope(20))->assertCreated();
        $this->assertSame(20, Envelope::withoutGlobalScopes()->first()->fields()->count());
    }

    public function test_json_has_no_such_limit(): void
    {
        $user = User::factory()->create();
        $ids = array_fill(0, (int) ini_get('max_input_vars') + 10, 'x');

        // Recusado pela regra da tela (até 500), não pelo limite do formulário.
        $this->actingAs($user)->postJson(route('envelopes.bulk'), ['action' => 'delete', 'ids' => $ids])
            ->assertUnprocessable()->assertJsonValidationErrors('ids')->assertJsonMissingValidationErrors('envelope');
    }
}
