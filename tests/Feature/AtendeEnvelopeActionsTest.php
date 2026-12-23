<?php

namespace Tests\Feature;

use App\Jobs\CompleteEnvelope;
use App\Models\Envelope;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Services\Support\SupportTools;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CallsAtendeTools;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** O assistente do atendimento resolve o envelope como quem o enviou, com prévia antes do que avisa alguém ou não tem volta. */
class AtendeEnvelopeActionsTest extends TestCase
{
    use CallsAtendeTools, SendsEnvelopes;

    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->sender = User::factory()->create();
        $this->atendeOn();
    }

    protected function toAna(array $extra = []): Envelope
    {
        return $this->sent($this->sender, [$this->person('Ana', 'ana@errado.test')], $extra);
    }

    public function test_it_corrects_the_email_and_the_invitation_goes_to_the_new_address(): void
    {
        $env = $this->toAna();
        $ana = $env->recipients->first();
        $old = $this->tokenFrom($this->mailsTo('ana@errado.test')->last());
        $args = ['envelope_id' => $env->id, 'destinatario_id' => (string) $ana->id, 'email' => 'Ana@Certo.test'];

        $done = $this->confirms($this->sender, 'odsign_corrigir_envelope', $args, function (array $preview) use ($env) {
            $this->assertSame(['e-mail de Ana: de ana@errado.test para ana@certo.test'], $preview['mudancas']);
            $this->assertSame('sent', $env->fresh()->status);
            $this->assertCount(0, $this->mailsTo('ana@certo.test'));
        });
        $this->assertTrue($done['feito']);
        $this->assertSame(['sent', 'ana@certo.test'], [$env->fresh()->status, $ana->fresh()->email]);
        $this->assertCount(1, $this->mailsTo('ana@certo.test'));
        $this->assertNotSame('sign', $this->pageState($old), 'o link do endereço errado não vale mais');
        $this->signAs($this->tokenFrom($this->mailsTo('ana@certo.test')->last()));
        $this->assertSame('completed', $env->fresh()->status);

        // Na trilha, o endereço do servidor do atendimento não aparece como se fosse o da pessoa.
        $event = $env->auditEvents()->where('action', 'recipient_corrected')->first();
        $this->assertSame([$this->sender->email, null, 'atendimento'], [$event->actor_email, $event->ip, $event->meta['via']]);
    }

    public function test_a_correction_that_cannot_go_out_changes_nothing(): void
    {
        $env = $this->toAna();
        $ana = $env->recipients->first();
        $id = ['envelope_id' => $env->id, 'destinatario_id' => (string) $ana->id];
        $this->refuses($this->sender, 'odsign_corrigir_envelope', $id + ['forma_de_envio' => 'whatsapp'], 'peça o celular');
        $this->refuses($this->sender, 'odsign_corrigir_envelope', $id + ['forma_de_envio' => 'whatsapp', 'celular' => '11987654321'], 'não está disponível');
        $this->refuses($this->sender, 'odsign_corrigir_envelope', $id + ['email' => 'sem-arroba'], 'não é válido');
        $this->refuses($this->sender, 'odsign_corrigir_envelope', $id + ['email' => 'ana@errado.test'], 'nada muda');
        $this->refuses($this->sender, 'odsign_corrigir_envelope', $id + ['autenticacao' => 'senha'], 'desconhecida');
        $this->refuses($this->sender, 'odsign_corrigir_envelope', ['envelope_id' => $env->id, 'email' => 'x@y.test'], 'destinatario_id');
        $this->refuses($this->sender, 'odsign_corrigir_envelope', $id + ['acao' => 'retirar'], 'ninguém assinaria');
        $this->assertArrayHasKey('previa', $this->does($this->sender, 'odsign_corrigir_envelope', $id + ['email' => 'ana@certo.test', 'codigo_da_previa' => 'ABC123']), 'código inventado só devolve a prévia');
        $this->assertSame(['sent', 'ana@errado.test'], [$env->fresh()->status, $ana->fresh()->email]);
    }

    public function test_only_the_answer_of_the_same_person_in_the_same_conversation_confirms(): void
    {
        $env = $this->toAna();
        $ana = $env->recipients->first();
        $args = ['envelope_id' => $env->id, 'destinatario_id' => (string) $ana->id];
        $colleague = User::factory()->create(['account_id' => $this->sender->account_id]);
        $this->refuses($this->sender, 'odsign_confirmar', [], 'Não há prévia');
        $this->does($this->sender, 'odsign_corrigir_envelope', $args + ['email' => 'ana@certo.test']);
        $this->refuses($this->sender, 'odsign_confirmar', [], 'ainda não respondeu');
        $this->message++;
        $this->assertFalse($this->ask($this->sender, 'odsign_confirmar', [], 'conversa-2')['ok']);
        $this->refuses($colleague, 'odsign_confirmar', [], 'Não há prévia');
        $this->assertSame('ana@errado.test', $ana->fresh()->email);
        // A prévia nova toma o lugar da anterior: vale só o que a pessoa viu por último, uma vez.
        $this->does($this->sender, 'odsign_corrigir_envelope', $args + ['email' => 'ana@ultimo.test']);
        $this->message++;
        $this->does($this->sender, 'odsign_confirmar');
        $this->assertSame('ana@ultimo.test', $ana->fresh()->email);
        $this->message++;
        $this->refuses($this->sender, 'odsign_confirmar', [], 'Não há prévia');
        // Vencida, não vale.
        $this->does($this->sender, 'odsign_anular_envelope', ['envelope_id' => $env->id, 'motivo' => 'x']);
        $this->message++;
        $this->travel(31)->minutes();
        $this->refuses($this->sender, 'odsign_confirmar', [], 'venceu');
        $this->assertSame('sent', $env->fresh()->status);
    }

    public function test_a_draft_changed_after_the_preview_is_not_sent(): void
    {
        $env = $this->draft($this->sender);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')], ['send' => false]);
        $this->does($this->sender, 'odsign_enviar_rascunho', ['envelope_id' => $env->id]);
        $env->recipients()->update(['email' => 'outra@pessoa.test']);
        $this->message++;
        $this->refuses($this->sender, 'odsign_confirmar', [], 'mudou nesse meio tempo');
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_it_switches_to_whatsapp_adds_and_removes_people_and_extends_the_deadline(): void
    {
        $this->whatsappReady();
        $env = $this->toAna();
        $id = ['envelope_id' => $env->id];
        $ana = $env->recipients->first();
        $this->confirms($this->sender, 'odsign_corrigir_envelope', $id + ['destinatario_id' => (string) $ana->id, 'forma_de_envio' => 'whatsapp', 'celular' => '(11) 98765-4321']);
        $this->assertSame(['whatsapp', '5511987654321'], [$ana->fresh()->channel(), $ana->fresh()->phone]);

        $this->confirms($this->sender, 'odsign_corrigir_envelope', $id + ['acao' => 'incluir', 'nome' => 'Beto', 'email' => 'beto@teste.test', 'prazo_em_dias' => '10']);
        $env->refresh()->load('recipients');
        $this->assertSame(['Ana', 'Beto'], $env->recipients->pluck('name')->sort()->values()->all());
        $this->assertSame([10, 'sent'], [$env->expire_after_days, $env->status]);
        $this->assertCount(1, $this->mailsTo('beto@teste.test'));

        $beto = $env->recipients->firstWhere('name', 'Beto');
        $this->confirms($this->sender, 'odsign_corrigir_envelope', $id + ['acao' => 'retirar', 'destinatario_id' => (string) $beto->id]);
        $this->assertSame(['Ana'], $env->fresh()->recipients->pluck('name')->all());
    }

    public function test_who_already_signed_stays_as_signed(): void
    {
        $env = $this->sent($this->sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Beto', 'beto@errado.test')]);
        $this->signAs($this->tokenFrom($this->mailsTo('ana@teste.test')->last()));
        [$ana, $beto] = [$env->recipients()->where('name', 'Ana')->sole(), $env->recipients()->where('name', 'Beto')->sole()];
        $this->refuses($this->sender, 'odsign_corrigir_envelope', ['envelope_id' => $env->id, 'destinatario_id' => (string) $ana->id, 'email' => 'x@y.test'], 'já concluiu');
        $this->confirms($this->sender, 'odsign_corrigir_envelope', ['envelope_id' => $env->id, 'destinatario_id' => (string) $beto->id, 'email' => 'beto@certo.test']);
        $this->assertTrue($ana->fresh()->isDone());
        $this->assertSame('ana@teste.test', $ana->fresh()->email);
        $this->assertCount(1, $this->mailsTo('beto@certo.test'));
    }

    public function test_voiding_and_deleting_need_the_preview(): void
    {
        $env = $this->toAna();
        $this->refuses($this->sender, 'odsign_excluir_envelope', ['envelope_id' => $env->id], 'anule antes');
        $this->refuses($this->sender, 'odsign_anular_envelope', ['envelope_id' => $env->id], 'motivo');
        $this->confirms($this->sender, 'odsign_anular_envelope', ['envelope_id' => $env->id, 'motivo' => 'Valor errado'], fn () => $this->assertSame('sent', $env->fresh()->status));
        $this->assertSame(['voided', 'Valor errado'], [$env->fresh()->status, $env->fresh()->void_reason]);
        $this->refuses($this->sender, 'odsign_corrigir_envelope', ['envelope_id' => $env->id, 'assunto' => 'Outro'], 'não muda mais');
        $this->confirms($this->sender, 'odsign_excluir_envelope', ['envelope_id' => $env->id], fn () => $this->assertNotNull($env->fresh()));
        $this->assertNull(Envelope::withoutGlobalScopes()->find($env->id));
    }

    public function test_a_draft_goes_out_only_when_it_is_ready_and_confirmed(): void
    {
        $env = $this->draft($this->sender);
        $this->refuses($this->sender, 'odsign_enviar_rascunho', ['envelope_id' => $env->id], 'Ainda não dá para enviar');
        $this->actingAs($this->sender);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')], ['send' => false]);
        $this->assertSame('created', $env->fresh()->status);
        $this->confirms($this->sender, 'odsign_enviar_rascunho', ['envelope_id' => $env->id], fn () => $this->assertSame('created', $env->fresh()->status));
        $this->assertSame('sent', $env->fresh()->status);
        $this->assertCount(1, $this->mailsTo('ana@teste.test'));
    }

    public function test_it_unsticks_the_correction_and_the_completion(): void
    {
        $env = $this->toAna();
        $this->assertFalse($this->does($this->sender, 'odsign_destravar_envelope', ['envelope_id' => $env->id])['feito']);
        $this->actingAs($this->sender);
        app(EnvelopeService::class)->correct($env->fresh());
        $this->assertStringContainsString('odsign_concluir_correcao', $this->does($this->sender, 'odsign_destravar_envelope', ['envelope_id' => $env->id])['orientacao']);
        $this->does($this->sender, 'odsign_concluir_correcao', ['envelope_id' => $env->id, 'acao' => 'desistir']);
        $this->assertSame('sent', $env->fresh()->status);

        $env->recipients()->update(['status' => 'signed', 'signed_at' => now()]);
        Queue::fake();
        $this->assertTrue($this->does($this->sender, 'odsign_destravar_envelope', ['envelope_id' => $env->id])['feito']);
        Queue::assertPushed(CompleteEnvelope::class, 1);
    }

    public function test_a_reminder_goes_to_one_person_and_not_twice_in_a_row(): void
    {
        $env = $this->toAna();
        $args = ['envelope_id' => $env->id, 'destinatario_id' => (string) $env->recipients->first()->id];
        $this->refuses($this->sender, 'odsign_lembrar_destinatario', $args, 'agora há pouco');
        $this->travel(2)->hours();
        $this->does($this->sender, 'odsign_lembrar_destinatario', $args);
        $this->assertCount(2, $this->mailsTo('ana@errado.test'));
    }

    public function test_nobody_reaches_the_envelope_of_another_account_or_colleague(): void
    {
        $env = $this->toAna();
        $args = ['envelope_id' => $env->id, 'destinatario_id' => (string) $env->recipients->first()->id, 'tipo' => 'seal', 'motivo' => 'x', 'acao' => 'enviar'];
        $stranger = User::factory()->create();
        $colleague = User::factory()->role('sender')->create(['account_id' => $this->sender->account_id]);
        foreach (array_diff(SupportTools::ENVELOPE_TOOLS, ['odsign_buscar_envelopes']) as $tool) {
            $this->refuses($stranger, $tool, $args, 'não encontrado');
            $this->assertFalse($this->ask($colleague, $tool, $args)['ok'], $tool);
        }
        $this->assertSame([], $this->does($stranger, 'odsign_buscar_envelopes')['envelopes']);
        $this->assertSame('sent', $env->fresh()->status);
    }
}
