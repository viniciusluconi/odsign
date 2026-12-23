<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Guardar e fechar em Preparar: o rascunho fica como a pessoa o deixou, e a conferência do contato é do envio. */
class PrepareDraftTest extends TestCase
{
    use SendsEnvelopes;

    /** O botão Guardar e fechar. */
    private function close(Envelope $env, array $recipients): TestResponse
    {
        return $this->from(route('envelopes.prepare', $env))->put(route('envelopes.update', $env), ['subject' => 'Contrato', 'close' => true, 'recipients' => $recipients]);
    }

    public function test_the_draft_keeps_an_email_typed_halfway_and_the_sending_refuses_it(): void
    {
        $env = $this->draft(User::factory()->create());
        $people = [$this->person('Maria', 'maria@'), $this->person('João', 'joao@teste.test')];

        $this->close($env, $people)->assertSessionHasNoErrors()->assertRedirect(route('envelopes.index', ['folder' => 'drafts']))->assertSessionHas('success', 'Rascunho salvo.');
        $this->assertSame(['maria@', 'joao@teste.test'], $env->recipients()->orderBy('id')->pluck('email')->all());

        $this->sendFromScreen($env, $this->screenPayload($env))->assertSessionHasErrors('recipients.0.email');
        $this->post(route('envelopes.send', $env))->assertSessionHas('error', 'Preencha nome e e-mail (ou celular) válidos de todos os destinatários.');
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_the_draft_says_whose_phone_was_incomplete(): void
    {
        $env = $this->draft(User::factory()->create());

        $this->close($env, [$this->person('Maria', null, '(11) 99')])->assertSessionHasNoErrors()->assertSessionHas('success', 'Rascunho salvo. O celular de Maria estava incompleto e ficou em branco.');
        $this->assertNull($env->recipients()->sole()->phone);
        $this->assertSame('Maria', $env->recipients()->sole()->name);
        $this->close($env, [$this->person('', null, '(11) 99'), $this->person('João', null, '119'), $this->person('Rita', null, '(11) 98765-4321')])
            ->assertSessionHas('success', 'Rascunho salvo. 2 celulares estavam incompletos e ficaram em branco.');
    }

    /** O modelo também; na correção, cada mudança entra na trilha de um envelope já enviado, e o contato pela metade volta. */
    public function test_a_template_is_kept_halfway_and_a_correction_is_not(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('templates.store'));
        $template = Envelope::templates()->sole();
        $this->put(route('envelopes.update', $template), ['template_name' => 'Locação', 'close' => true, 'recipients' => [$this->person('Maria', 'maria@', extra: ['role_name' => 'Cliente'])]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Modelo salvo.');

        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')]);
        $this->post(route('envelopes.correct', $env))->assertRedirect(route('envelopes.prepare', $env));
        $id = $env->recipients->sole()->id;
        $this->close($env, $this->screenPayload($env, [$id => ['email' => 'ana@']]))->assertSessionHasErrors('recipients.0.email');
        $this->assertSame('ana@teste.test', $env->recipients()->sole()->email);
    }
}
