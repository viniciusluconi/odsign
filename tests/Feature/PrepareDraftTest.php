<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\User;
use App\Services\DraftVersion;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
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

    /** Desde 23/12/2026, o celular pela metade também fica (antes, saía em branco com um aviso). */
    public function test_the_draft_keeps_a_phone_typed_halfway_and_the_sending_refuses_it(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->close($env, [$this->person('Maria', null, '(11) 99')])->assertSessionHasNoErrors()->assertSessionHas('success', 'Rascunho salvo.');
        $maria = $env->recipients()->sole();
        $this->assertSame([null, '(11) 99'], [$maria->phone, $maria->phone_draft]);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.phone_draft', '(11) 99'));
        $this->sendFromScreen($env, [$this->person('Maria', null, '(11) 99', ['id' => $maria->id])])->assertSessionHasErrors('recipients.0.phone');
        $this->post(route('envelopes.send', $env))->assertSessionHas('error', 'Preencha nome e e-mail (ou celular) válidos de todos os destinatários.');

        $this->close($env, [$this->person('Maria', null, '(11) 98765-4321', ['id' => $maria->id])]);
        $this->assertSame(['5511987654321', null], [$maria->fresh()->phone, $maria->fresh()->phone_draft]);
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

    // ---------------------------------------------------------------- guardar sozinho (23/12/2026)

    private int $seq = 0;

    /** Outra aba guarda enquanto esta tela é montada: os dados velhos nunca saem com a versão nova, que os deixaria gravar por cima. */
    public function test_a_screen_built_during_another_save_never_holds_old_data_with_the_new_version(): void
    {
        $env = $this->draft(User::factory()->create());
        $this->close($env, [$this->person('Beto Pel', 'beto@teste.test')]);
        foreach (range(1, 6) as $read) {
            $env->recipients()->update(['name' => 'Beto Pel']);
            $seen = 0;
            DB::listen(function (QueryExecuted $q) use (&$seen, $read, $env) {
                if (str_starts_with($q->sql, 'select') && str_contains($q->sql, 'from "recipients"') && ++$seen === $read) {
                    $env->recipients()->update(['name' => 'Beto Pelo']);
                }
            });
            $page = $this->get(route('envelopes.prepare', $env))->viewData('page')['props'];
            $seen = 99;
            if ($page['envelope']['recipients'][0]['name'] !== $env->recipients()->sole()->name) {
                $this->assertNotSame(app(DraftVersion::class)->of($env->fresh()), $page['draft']['version'], "Leitura {$read}");
            }
        }
    }

    /** A versão que a tela aberta agora tem. */
    private function version(Envelope $env): string
    {
        return $this->get(route('envelopes.prepare', $env))->viewData('page')['props']['draft']['version'];
    }

    private function autosave(Envelope $env, array $data, string $base, string $tab = 'aba-1', ?int $seq = null): TestResponse
    {
        return $this->putJson(route('envelopes.autosave', $env), $data + ['tab' => $tab, 'seq' => $seq ?? ++$this->seq, 'base' => $base]);
    }

    public function test_the_draft_is_saved_by_itself_with_what_is_halfway_and_nothing_on_the_trail(): void
    {
        $env = $this->draft(User::factory()->create());
        $trail = $env->auditEvents()->count();
        $saved = $this->autosave($env, [
            'subject' => 'Contrato novo', 'message' => 'Segue o contr', 'reminder_enabled' => true, 'reminder_delay_days' => '', 'expire_after_days' => 9999,
            'recipients' => [$this->person('Mar', 'maria@'), $this->person('', null, '(11) 9', ['type' => 'viewer', 'routing_order' => ''])],
        ], $this->version($env))->assertOk()->json();

        $env->refresh();
        $this->assertSame(['Contrato novo', 'Segue o contr', true], [$env->subject, $env->message, $env->reminder_enabled]);
        $this->assertNotContains($env->expire_after_days, [9999, null]);
        [$maria, $other] = $env->recipients()->orderBy('id')->get()->all();
        $this->assertSame(['Mar', 'maria@', 'signer'], [$maria->name, $maria->email, $maria->type]);
        $this->assertSame([null, '(11) 9', 'viewer'], [$other->phone, $other->phone_draft, $other->type]);
        $this->assertSame([$maria->id, $other->id], $saved['ids']);
        $this->assertSame([$trail, 'created'], [$env->auditEvents()->count(), $env->status]);

        // A segunda vez usa os ids: as pessoas são as mesmas, e tirar uma tira só ela.
        $this->autosave($env, ['recipients' => [$this->person('Maria', 'maria@teste.test', extra: ['id' => $maria->id])]], $saved['version'])->assertOk()->assertJsonPath('ids', [$maria->id]);
        $this->assertSame([[$maria->id, 'Maria', 'maria@teste.test']], $env->recipients()->get()->map(fn ($r) => [$r->id, $r->name, $r->email])->all());
    }

    public function test_one_tab_never_erases_what_another_saved(): void
    {
        $env = $this->draft(User::factory()->create());
        $both = $this->version($env);
        $first = $this->autosave($env, ['recipients' => [$this->person('Maria', 'maria@teste.test')]], $both)->assertOk()->json('version');
        $this->autosave($env, ['subject' => 'Da outra aba', 'recipients' => []], $both, 'aba-2')->assertStatus(409)->assertJson(['message' => 'Este rascunho mudou em outra aba']);
        $this->assertSame(1, $env->recipients()->count());

        // A resposta que se perdeu: a mesma aba continua, com o pedido mais novo; o atrasado não volta atrás.
        $this->autosave($env, ['message' => 'Mensagem nova'], $both, seq: 5)->assertOk();
        $this->autosave($env, ['message' => 'Mensagem velha'], $both, seq: 4)->assertStatus(409);
        $this->assertSame('Mensagem nova', $env->fresh()->message);
        // A outra aba recarregada tem a versão de agora; a primeira, não mais.
        $this->autosave($env, ['subject' => 'Da outra aba'], $this->version($env), 'aba-2')->assertOk();
        $this->autosave($env, ['subject' => 'Da primeira'], $first, seq: 9)->assertStatus(409);
        $this->assertSame('Da outra aba', $env->fresh()->subject);
    }

    /** O assunto que vem do primeiro documento não é mudança de outra aba. */
    public function test_adding_a_document_tells_the_tab_the_new_version(): void
    {
        $this->actingAs(User::factory()->create())->post(route('envelopes.store'));
        $env = Envelope::sole();
        $base = $this->version($env);
        [$from, $to] = $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('contrato.pdf')]])->assertOk()->json('versions');
        $this->assertSame([$base, $this->version($env)], [$from, $to]);
        $this->assertNotSame($from, $to);
    }

    /** Correção, modelo e envelope que já saiu por outra aba: nada é gravado sem a pessoa mandar. */
    public function test_only_a_draft_is_saved_by_itself(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $late = $this->version($env);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')])->assertSessionHasNoErrors();
        $change = ['subject' => 'Outro', 'recipients' => [$this->person('Beto', 'beto@teste.test')]];
        $this->autosave($env, $change, $late)->assertStatus(409)->assertJson(['message' => 'Este envelope não é mais um rascunho']);
        $this->post(route('envelopes.correct', $env));
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('draft', null));
        $this->autosave($env, $change, $late)->assertStatus(409);
        $this->assertSame(['Contrato de teste', ['Ana']], [$env->fresh()->subject, $env->recipients()->pluck('name')->all()]);

        $this->post(route('templates.store'));
        $template = Envelope::templates()->sole();
        $this->get(route('envelopes.prepare', $template))->assertInertia(fn ($p) => $p->where('draft', null));
        $this->autosave($template, $change, $late)->assertStatus(409);
        $this->actingAs(User::factory()->create())->putJson(route('envelopes.autosave', $env), $change)->assertNotFound();
    }

    /** O envio recusado guardou o rascunho: a mesma aba continua daí, mesmo que a resposta não tenha chegado. */
    public function test_after_a_sending_that_failed_the_same_tab_keeps_saving(): void
    {
        $env = $this->draft(User::factory()->create());
        $env->documents()->delete();
        $base = $this->version($env);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')], ['tab' => 'aba-1', 'seq' => 1, 'base' => $base])->assertSessionHasErrors('envelope');
        $this->autosave($env, ['message' => 'Depois'], $base, seq: 2)->assertOk();
        $this->assertSame(['Contrato de teste', 'Depois', 1], [$env->fresh()->subject, $env->fresh()->message, $env->recipients()->count()]);
    }
}
