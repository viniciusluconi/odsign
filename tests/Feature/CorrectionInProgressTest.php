<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use Tests\TestCase;

/**
 * Correção de envelope em andamento, também depois de alguém assinar (docs/estrategia-concorrencia.md, 1.3): quem já
 * assinou fica travado, os pendentes podem ser trocados, retirados ou incluídos, ninguém passa à frente de quem assinou,
 * os documentos ficam como foram assinados e cada mudança vai para a trilha. A correção não conta como envelope novo.
 */
class CorrectionInProgressTest extends TestCase
{
    protected function draft(User $sender): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();

        return $env;
    }

    protected function person(string $name, string $email, int $order, array $extra = []): array
    {
        return array_replace(['type' => 'signer', 'name' => $name, 'email' => $email, 'routing_order' => $order, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false], $extra);
    }

    /** Assina pela página pública com o link pessoal (sem sessão do remetente). */
    protected function sign(Recipient $r): void
    {
        $sender = auth()->user();
        auth()->logout();
        $t = $r->fresh()->issueToken();
        $this->post(route('signing.consent', $t));
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        $this->actingAs($sender);
    }

    /** Destinatários como a tela Preparar manda, a partir do que está gravado (com as mudanças de $changes por e-mail). */
    protected function payload(Envelope $env, array $changes = [], array $extra = []): array
    {
        $items = $env->recipients()->orderBy('routing_order')->orderBy('id')->get()->map(fn (Recipient $r) => array_replace([
            'id' => $r->id, 'type' => $r->type, 'name' => $r->name, 'email' => $r->email, 'routing_order' => $r->routing_order,
            'channel' => $r->channel(), 'auth_method' => $r->authMethod(), 'require_tax_id' => false,
        ], $changes[$r->email] ?? []))->filter(fn ($r) => empty($r['remove']))->values()->all();

        return [...$items, ...$extra];
    }

    public function test_after_a_signature_pending_people_change_the_signer_stays_and_documents_are_locked(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Locação', 'signing_order_enabled' => true, 'send' => true, 'recipients' => [
            $this->person('Ana Locadora', 'ana@teste.test', 1),
            $this->person('Bruno Fiador', 'bruno@teste.test', 2),
            $this->person('Carla Locatária', 'carla@teste.test', 3),
        ]])->assertSessionHasNoErrors();
        [$ana, $bruno, $carla] = $env->recipients()->orderBy('routing_order')->get()->all();
        $this->sign($ana);
        $this->sign($bruno);
        $this->assertSame(3, $env->fresh()->current_routing_order);

        // Antes, com assinaturas, a correção era recusada; agora abre, e os documentos ficam travados.
        $this->post(route('envelopes.correct', $env))->assertRedirect(route('envelopes.prepare', $env));
        $this->assertSame('correct', $env->fresh()->status);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('documentsLocked', true));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('outro.pdf')]])->assertStatus(422);
        $this->deleteJson(route('documents.destroy', [$env, $env->documents()->first()]))->assertStatus(422);
        $this->assertSame(1, $env->documents()->count());

        $original = $env->fresh()->original_sha256;
        $this->put(route('envelopes.update', $env), ['subject' => 'Locação (corrigido)', 'signing_order_enabled' => true, 'recipients' => $this->payload($env, [
            'ana@teste.test' => ['name' => 'Outra Pessoa'], // já assinou: não muda
            'carla@teste.test' => ['email' => 'carla.nova@teste.test'],
        ], [$this->person('Davi Testemunha', 'davi@teste.test', 1, ['sign_as' => ['witness']])])])->assertSessionHasNoErrors();

        $rs = $env->recipients()->get()->keyBy('id');
        $this->assertSame('Ana Locadora', $rs[$ana->id]->name, 'quem assinou fica travado');
        $this->assertSame('signed', $rs[$ana->id]->status);
        $carla = $rs[$carla->id];
        $this->assertSame('carla.nova@teste.test', $carla->email);
        $this->assertSame('created', $carla->status, 'outro e-mail: o link antigo deixa de valer');
        $this->assertNull($carla->token_hash);
        $davi = $rs->firstWhere('email', 'davi@teste.test');
        $this->assertSame(2, $davi->routing_order, 'ninguém pendente fica antes de quem já assinou (a ordem mínima é a do último que assinou)');
        $this->assertTrue($davi->requiresTaxId(), 'testemunha informa o CPF');

        $log = AuditEvent::where('envelope_id', $env->id)->pluck('description', 'action');
        $this->assertStringContainsString('alterou Carla Locatária: e-mail de carla@teste.test para carla.nova@teste.test', AuditEvent::where('action', 'recipient_corrected')->value('description'));
        $this->assertStringContainsString('incluiu Davi Testemunha [davi@teste.test], papel: Testemunha', $log['recipient_added']);
        $this->assertStringContainsString('assunto de “Locação” para “Locação (corrigido)”', $log['envelope_corrected']);
        $this->assertStringContainsString('abriu o envelope para correção', $log['correction_started']);

        $this->put(route('envelopes.update', $env), ['subject' => 'Locação (corrigido)', 'signing_order_enabled' => true, 'send' => true, 'recipients' => $this->payload($env)])->assertSessionHasNoErrors();
        $env->refresh();
        $this->assertSame('sent', $env->status);
        $this->assertSame($original, $env->original_sha256, 'com assinaturas, o documento original é o mesmo');
        $this->assertSame(2, $env->current_routing_order, 'Davi (ordem 2, ao lado de quem já assinou) assina antes de Carla');
        $this->assertSame('sent', $davi->fresh()->status);
        $this->assertSame('created', $carla->fresh()->status, 'Carla recebe o convite na vez dela');
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('description', 'like', '%deixou de pedir o CPF%')->count(), 'a testemunha continua com o CPF pedido');
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'corrected')->count());
    }

    public function test_removing_the_last_pending_person_completes_the_envelope_and_the_correction_ignores_the_monthly_limit(): void
    {
        $plan = Plan::factory()->create(['max_envelopes_month' => 1]);
        $sender = User::factory()->create();
        $sender->account->update(['plan_id' => $plan->id]);
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Distrato', 'send' => true, 'recipients' => [
            $this->person('Ana', 'ana@teste.test', 1),
            $this->person('Bruno', 'bruno@teste.test', 1),
        ]])->assertSessionHasNoErrors();
        $this->sign($env->recipients()->where('email', 'ana@teste.test')->first());
        $this->post(route('envelopes.correct', $env));

        // O limite do mês (1) já foi usado por este envelope: a correção não conta de novo.
        $this->put(route('envelopes.update', $env), ['subject' => 'Distrato', 'send' => true, 'recipients' => $this->payload($env, ['bruno@teste.test' => ['remove' => true]])])->assertSessionHasNoErrors();
        $env->refresh();
        $this->assertSame('completed', $env->status, 'todos os que ficaram já assinaram');
        $this->assertSame(1, $env->recipients()->count());
        $this->assertStringContainsString('retirou Bruno [bruno@teste.test] do envelope', AuditEvent::where('action', 'recipient_removed')->value('description'));
    }

    public function test_without_signatures_the_correction_can_change_the_documents_and_the_original_hash_follows(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Proposta', 'send' => true, 'recipients' => [$this->person('Ana', 'ana@teste.test', 1)]])->assertSessionHasNoErrors();
        $before = $env->fresh()->original_sha256;
        $this->post(route('envelopes.correct', $env));
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('documentsLocked', false));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('aditivo.pdf')]])->assertOk();
        $this->put(route('envelopes.update', $env), ['subject' => 'Proposta', 'send' => true, 'recipients' => $this->payload($env)])->assertSessionHasNoErrors();
        $this->assertNotSame($before, $env->fresh()->original_sha256, 'o original passa a ser o novo conjunto de documentos');
        $this->assertSame(2, $env->documents()->count());
    }

    public function test_closing_a_correction_returns_to_the_envelope(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $this->put(route('envelopes.update', $env), ['subject' => 'Proposta', 'send' => true, 'recipients' => [$this->person('Ana', 'ana@teste.test', 1)]]);
        $this->post(route('envelopes.correct', $env));
        $this->put(route('envelopes.update', $env), ['subject' => 'Proposta', 'close' => true, 'recipients' => $this->payload($env)])
            ->assertRedirect(route('envelopes.show', $env));
        $this->assertSame('correct', $env->fresh()->status);
    }
}
