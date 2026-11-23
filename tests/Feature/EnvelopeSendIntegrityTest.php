<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\User;
use App\Services\EnvelopeService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Revisão do módulo Enviar envelopes (23/11/2026): assinar só com o envelope em curso, envio uma vez só e a ordem dos documentos. */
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
        $env = Envelope::latest()->first();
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

        // Anulado: o link foi revogado e "Assinar" não o emite de novo.
        $this->post(route('envelopes.void', $env), ['reason' => 'Erro no contrato'])->assertSessionHas('success');
        $mine = $env->recipients->firstWhere('email', $user->email)->fresh();
        $this->assertSame('sent', $mine->status);
        $this->assertNull($mine->share_token_hash);
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.sign_now', false));
        $this->from(route('envelopes.show', $env))->post(route('envelopes.sign-now', $env))
            ->assertRedirect(route('envelopes.show', $env))->assertSessionHas('error', 'Não há assinatura sua aguardando neste envelope.');
        $this->assertNull($mine->fresh()->share_token_hash, 'o link para compartilhar não volta a valer depois da anulação');
    }

    public function test_sign_now_on_an_expired_envelope_does_not_issue_a_link(): void
    {
        $user = User::factory()->create();
        $env = $this->sent($user, [['name' => $user->name, 'email' => $user->email]]);
        $env->update(['expires_at' => now()->subMinute()]);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('expired', $env->fresh()->status);

        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.sign_now', false));
        $this->post(route('envelopes.sign-now', $env))->assertRedirect()->assertSessionHas('error');
        $this->assertNull($env->recipients->first()->fresh()->share_token_hash);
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
}
