<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\User;
use App\Services\EnvelopeService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Revisões do módulo Enviar envelopes. 23/11/2026: assinar só com o envelope em curso, envio uma vez só e a ordem dos
 * documentos. 28/11/2026: a vez da pessoa no Início, os limites da API v1, a correção com a autenticação de quem já
 * assinou indisponível e o "Corrigir" só para quem envia.
 */
class EnvelopeSendIntegrityTest extends TestCase
{
    /** Envelope enviado pela tela Preparar (Enviar para assinatura), com link pessoal e sem ordem de assinatura. */
    protected function sent(User $sender, array $recipients): Envelope
    {
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de teste',
            'recipients' => collect($recipients)->map(fn ($r) => $r + ['type' => 'signer', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link'])->all(),
            'send' => true,
        ])->assertSessionHasNoErrors();

        return $env->fresh(['recipients']);
    }

    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env;
    }

    public function test_sign_now_only_while_the_envelope_is_in_progress(): void
    {
        $user = User::factory()->create();
        $env = $this->sent($user, [['name' => $user->name, 'email' => $user->email], ['name' => 'Outra Pessoa', 'email' => 'outra@teste.test']]);
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.sign_now', true));

        // Em correção ninguém assina: nem o botão, nem o link (o destinatário segue "Enviado").
        $this->post(route('envelopes.correct', $env))->assertRedirect();
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.sign_now', false));
        $this->from(route('envelopes.show', $env))->post(route('envelopes.sign-now', $env))
            ->assertRedirect(route('envelopes.show', $env))->assertSessionHas('error');
        $this->post(route('envelopes.correct.cancel', $env))->assertRedirect();

        // Anulado: "Assinar" não leva mais à página, e o link só diz o que houve.
        $this->post(route('envelopes.void', $env), ['reason' => 'Erro no contrato'])->assertSessionHas('success');
        $mine = $env->recipients->firstWhere('email', $user->email)->fresh();
        $this->assertSame('sent', $mine->status);
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.sign_now', false));
        $this->from(route('envelopes.show', $env))->post(route('envelopes.sign-now', $env))
            ->assertRedirect(route('envelopes.show', $env))->assertSessionHas('error', 'Não há assinatura sua aguardando neste envelope.');
        $this->get(route('signing.show', $mine->shareToken()))->assertInertia(fn ($p) => $p->where('state', 'voided')->where('documents', []));
    }

    public function test_sign_now_on_an_expired_envelope_does_not_issue_a_link(): void
    {
        $user = User::factory()->create();
        $env = $this->sent($user, [['name' => $user->name, 'email' => $user->email]]);
        $env->update(['expires_at' => now()->subDay()]);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('expired', $env->fresh()->status);

        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.sign_now', false));
        $this->post(route('envelopes.sign-now', $env))->assertRedirect()->assertSessionHas('error');
        $this->get(route('signing.show', $env->recipients->first()->shareToken()))->assertInertia(fn ($p) => $p->where('state', 'expired')->where('documents', []));
    }

    public function test_the_same_envelope_is_sent_only_once(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de teste',
            'recipients' => [['type' => 'signer', 'name' => 'Ana Lima', 'email' => 'ana@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link']],
        ])->assertSessionHasNoErrors();
        // Dois pedidos ao mesmo tempo: o segundo ainda leu o rascunho antes do primeiro terminar.
        $stale = Envelope::findOrFail($env->id);

        $this->post(route('envelopes.send', $env))->assertRedirect()->assertSessionHasNoErrors();
        try {
            app(EnvelopeService::class)->send($stale);
            $this->fail('o segundo envio deveria ser recusado');
        } catch (ValidationException $e) {
            $this->assertSame('Este envelope já foi enviado.', $e->errors()['envelope'][0]);
        }

        $this->assertSame('sent', $env->fresh()->status);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'sent')->whereNull('recipient_id')->count());
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'sent')->whereNotNull('recipient_id')->count(), 'um convite só');
        // Enviar de novo pela tela também é recusado, com a mensagem.
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors('envelope');
    }

    public function test_document_order_only_accepts_document_ids(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        [$first, $second] = $env->documents()->pluck('id')->all();

        $this->putJson(route('documents.reorder', $env), ['ids' => ['abc']])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
        $this->putJson(route('documents.reorder', $env), ['ids' => [$second, $first]])->assertNoContent();
        $this->assertSame([$second, $first], $env->documents()->pluck('id')->all());

        // Quem não gerencia o envelope não muda a ordem.
        $other = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'sender']);
        $this->actingAs($other)->putJson(route('documents.reorder', $env), ['ids' => [$first, $second]])->assertForbidden();
    }

    public function test_home_lists_my_signature_behind_newer_envelopes_that_are_not_my_turn(): void
    {
        $user = User::factory()->create();
        $envelope = function (int $myOrder, $updatedAt) use ($user): Envelope {
            $env = Envelope::forceCreate(['account_id' => $user->account_id, 'sender_id' => $user->id, 'subject' => 'Contrato', 'status' => 'sent',
                'signing_order_enabled' => true, 'current_routing_order' => 1, 'sent_at' => now(), 'updated_at' => $updatedAt]);
            $env->recipients()->forceCreate(['type' => 'signer', 'name' => 'Outra Pessoa', 'email' => 'outra@teste.test', 'routing_order' => 1, 'status' => 'sent']);
            $env->recipients()->forceCreate(['type' => 'signer', 'name' => $user->name, 'email' => $user->email, 'routing_order' => $myOrder, 'status' => 'sent']);

            return $env;
        };
        // A minha vez num envelope mais antigo; nos cinco mais novos, a vez é de outra pessoa.
        $mine = $envelope(1, now()->subDay());
        foreach (range(1, 5) as $i) {
            $envelope(2, now()->subMinutes($i));
        }

        $this->actingAs($user)->get(route('home'))
            ->assertInertia(fn ($p) => $p->has('tasks', 1)->where('tasks.0.id', $mine->id));
    }

    public function test_api_refuses_routing_order_and_email_beyond_the_limits_with_a_validation_error(): void
    {
        $sender = User::factory()->create(['role' => 'sender']);
        [, $token] = ApiToken::issue($sender, 'ERP');
        $this->withToken($token)->withHeader('Accept', 'application/json');
        $create = fn (array $recipient) => $this->post('/api/v1/envelopes', [
            'subject' => 'Contrato',
            'files' => [$this->fixturePdf()],
            'recipients' => [$recipient + ['name' => 'Maria', 'email' => 'maria@teste.test', 'auth_method' => 'link']],
        ]);

        // Antes, a ordem fora do inteiro do banco e o e-mail maior que a coluna viravam erro 500.
        $create(['routing_order' => 3000000000])->assertUnprocessable()->assertJsonValidationErrors('recipients.0.routing_order');
        $create(['routing_order' => 51])->assertUnprocessable()->assertJsonValidationErrors('recipients.0.routing_order');
        $create(['email' => str_repeat('a', 60).'@'.str_repeat('b', 140).'.com.br'])->assertUnprocessable()->assertJsonValidationErrors('recipients.0.email');
        $this->assertSame(0, Envelope::count(), 'nenhum rascunho fica pela metade');

        $create(['routing_order' => 50])->assertCreated();
    }

    public function test_correction_is_sent_when_the_auth_method_of_who_already_signed_became_unavailable(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test'], ['name' => 'Bruno Reis', 'email' => 'bruno@teste.test']]);
        [$ana, $bruno] = [$env->recipients->firstWhere('email', 'ana@teste.test'), $env->recipients->firstWhere('email', 'bruno@teste.test')];
        // Ana assinou com o token por SMS, que depois ficou indisponível (aqui, o SMS nem está ativado).
        $ana->forceFill(['status' => 'signed', 'signed_at' => now(), 'auth_method' => 'sms', 'phone' => '11987654321'])->save();
        $this->assertFalse(app(EnvelopeService::class)->authOptions($sender->account)['sms']['available']);

        $this->post(route('envelopes.correct', $env))->assertRedirect(route('envelopes.prepare', $env));
        // Preparar manda também quem já assinou, como está; o servidor não o confere nem o altera.
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de teste corrigido',
            'recipients' => [
                ['id' => $ana->id, 'type' => 'signer', 'name' => 'Ana Lima', 'email' => null, 'phone' => '11987654321', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'sms'],
                ['id' => $bruno->id, 'type' => 'signer', 'name' => 'Bruno Reis', 'email' => 'bruno@teste.test', 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link'],
            ],
            'send' => true,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('sent', $env->fresh()->status);
        $this->assertSame('signed', $ana->fresh()->status);
        $this->assertSame('ana@teste.test', $ana->fresh()->email);
    }

    public function test_only_who_can_send_opens_a_correction(): void
    {
        $sender = User::factory()->create(['role' => 'sender']);
        $env = $this->sent($sender, [['name' => 'Ana Lima', 'email' => 'ana@teste.test']]);

        // Virou Visualizador: abriria a correção (que pausa as assinaturas) sem poder enviá-la.
        $sender->update(['role' => 'viewer']);
        $this->actingAs($sender->fresh())->post(route('envelopes.correct', $env))->assertForbidden();
        $this->assertSame('sent', $env->fresh()->status);

        $admin = User::factory()->create(['account_id' => $sender->account_id, 'role' => 'admin']);
        $this->actingAs($admin)->post(route('envelopes.correct', $env))->assertRedirect(route('envelopes.prepare', $env));
        $this->assertSame('correct', $env->fresh()->status);
    }
}
