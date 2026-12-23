<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EnvelopeFlowTest extends TestCase
{
    /** 1x1 PNG transparente */
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function draftWithTwoSigners(User $sender, bool $order = true): Envelope
    {
        $response = $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::findOrFail(basename(dirname(parse_url($response->headers->get('Location'), PHP_URL_PATH))));
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk()->assertJsonPath('documents.0.pages', 2);

        $this->put(route('envelopes.update', $env), [
            'subject' => 'Contrato de teste',
            'message' => 'Por favor, assine.',
            'signing_order_enabled' => $order,
            'recipients' => [
                ['type' => 'signer', 'name' => 'Primeiro Signatário', 'email' => 'um@teste.test', 'routing_order' => 1],
                ['type' => 'signer', 'name' => 'Segundo Signatário', 'email' => 'dois@teste.test', 'routing_order' => 2],
                ['type' => 'cc', 'name' => 'Cópia', 'email' => 'copia@teste.test', 'routing_order' => 3],
            ],
        ])->assertSessionHasNoErrors();

        $env->refresh()->load(['documents', 'recipients']);
        [$r1, $r2] = [$env->recipients[0], $env->recipients[1]];
        $doc = $env->documents->first();
        $this->assertSame([], $this->syncFields($env, [
            ['document_id' => $doc->id, 'recipient_id' => $r1->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44],
            ['document_id' => $doc->id, 'recipient_id' => $r1->id, 'type' => 'date_signed', 'page' => 1, 'x' => 300, 'y' => 570, 'width' => 100, 'height' => 18],
            ['document_id' => $doc->id, 'recipient_id' => $r1->id, 'type' => 'text', 'page' => 2, 'x' => 72, 'y' => 100, 'width' => 150, 'height' => 20, 'required' => true],
            ['document_id' => $doc->id, 'recipient_id' => $r2->id, 'type' => 'signature', 'page' => 2, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44],
        ]));

        return $env->fresh();
    }

    protected function tokenFor(Recipient $r): string
    {
        return $r->issueToken();
    }

    public function test_full_flow_send_sign_in_order_and_complete_with_certificate_and_audit(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender);

        $this->post(route('envelopes.send', $env))->assertRedirect();
        $env->refresh();
        $this->assertSame('sent', $env->status);
        $this->assertNotNull($env->original_sha256);
        $this->assertSame(1, $env->current_routing_order);
        [$r1, $r2] = [$env->recipients[0], $env->recipients[1]];
        $this->assertSame('sent', $r1->status);
        $this->assertSame('created', $r2->status, 'o segundo só recebe depois do primeiro');
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('um@teste.test'));
        Mail::assertNotQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('dois@teste.test'));

        // Signatário 1 via link (sem login)
        auth()->logout();
        $t1 = $this->tokenFor($r1);
        $this->get(route('signing.show', $t1))->assertOk()->assertInertia(fn ($p) => $p->component('Signing/Show')->where('state', 'sign')->where('needsConsent', true));
        $this->assertSame('delivered', $r1->fresh()->status);
        $this->post(route('signing.consent', $t1))->assertRedirect();

        // Concluir sem preencher obrigatórios falha
        $this->post(route('signing.finish', $t1))->assertSessionHasErrors('fields');

        $this->postJson(route('signing.adopt', $t1), ['type' => 'draw', 'full_name' => 'Primeiro Signatário', 'initials' => 'PS', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $text = $r1->fields()->where('type', 'text')->first();
        $this->putJson(route('signing.field', [$t1, $text->id]), ['value' => 'Valor preenchido'])->assertOk();
        $this->post(route('signing.finish', $t1))->assertRedirect();

        $r1->refresh();
        $this->assertSame('signed', $r1->status);
        $this->assertNotNull($r1->signed_ip);
        $this->assertSame('draw', $r1->signature_type);
        $this->assertNotEmpty($r1->fields()->where('type', 'date_signed')->value('value'));
        $this->assertSame(2, $env->fresh()->current_routing_order);
        $this->assertSame('sent', $r2->fresh()->status);

        // Signatário 2 conclui → envelope concluído
        $t2 = $this->tokenFor($r2->fresh());
        $this->post(route('signing.consent', $t2));
        $this->postJson(route('signing.adopt', $t2), ['type' => 'style', 'full_name' => 'Segundo Signatário', 'initials' => 'SS', 'signature' => self::PNG, 'initials_image' => self::PNG, 'font' => 'Allura'])->assertOk();
        $this->post(route('signing.finish', $t2))->assertRedirect();

        $env->refresh();
        $this->assertSame('completed', $env->status);
        $this->assertNotNull($env->completed_at);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $env->final_sha256);
        Storage::disk('local')->assertExists($env->final_document_path);
        Storage::disk('local')->assertExists($env->certificate_path);
        $final = Storage::disk('local')->get($env->final_document_path);
        $this->assertSame($env->final_sha256, hash('sha256', $final));
        $this->assertStringStartsWith('%PDF', $final);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($env->certificate_path));

        // Trilha de auditoria completa, com IP e hash
        $actions = AuditEvent::where('envelope_id', $env->id)->pluck('action')->all();
        foreach (['created', 'sent', 'opened', 'consented', 'signed', 'completed', 'copy_sent'] as $a) {
            $this->assertContains($a, $actions, "evento {$a} ausente");
        }
        $this->assertNotNull(AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->value('ip'));
        $this->assertSame($env->final_sha256, AuditEvent::where('envelope_id', $env->id)->where('action', 'completed')->value('document_sha256'));
        Mail::assertQueued(EnvelopeNotification::class, fn ($m) => $m->hasTo('copia@teste.test'));

        // Downloads do remetente
        $this->actingAs($sender)->get(route('envelopes.download', [$env, 'combined']))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Verificação pública pelo hash (no subdomínio próprio: por último, porque o route() do teste passa a usar o host dela)
        $this->get(route('verify.show', $env->final_sha256))->assertInertia(fn ($p) => $p->where('result.valid', true));
        $this->get(route('verify.show', str_repeat('0', 64)))->assertInertia(fn ($p) => $p->where('result.valid', false));
    }

    public function test_last_signer_stays_on_the_same_page_and_sees_the_signed_document(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender);
        $this->post(route('envelopes.send', $env))->assertRedirect();
        auth()->logout();
        [$r1, $r2] = [$env->fresh()->recipients[0], $env->fresh()->recipients[1]];

        $t1 = $this->tokenFor($r1);
        $this->post(route('signing.consent', $t1));
        $this->postJson(route('signing.adopt', $t1), ['type' => 'draw', 'full_name' => 'Primeiro Signatário', 'initials' => 'PS', 'signature' => self::PNG, 'initials_image' => self::PNG])->assertOk();
        $this->putJson(route('signing.field', [$t1, $r1->fields()->where('type', 'text')->value('id')]), ['value' => 'Valor'])->assertOk();
        $this->post(route('signing.finish', $t1))->assertRedirect(route('signing.show', $t1));
        $this->get(route('signing.show', $t1))->assertInertia(fn ($p) => $p->where('state', 'signed')->where('envelope.final_url', null));

        // O último conclui: a conclusão gera um link novo para o e-mail, mas o atual segue valendo (antes: 404).
        $t2 = $this->tokenFor($r2->fresh());
        $this->post(route('signing.consent', $t2));
        $this->postJson(route('signing.adopt', $t2), ['type' => 'style', 'full_name' => 'Segundo Signatário', 'initials' => 'SS', 'signature' => self::PNG, 'initials_image' => self::PNG, 'font' => 'Allura'])->assertOk();
        $this->post(route('signing.finish', $t2))->assertRedirect(route('signing.show', $t2));
        $this->assertSame('completed', $env->fresh()->status);
        $this->assertNotSame(hash('sha256', $t2), $r2->fresh()->token_hash, 'link novo no e-mail da conclusão');

        $final = route('signing.final', $t2);
        $this->get(route('signing.show', $t2))->assertOk()
            ->assertInertia(fn ($p) => $p->where('state', 'completed')->where('envelope.final_url', $final));
        $pdf = $this->get($final)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($env->fresh()->final_sha256, hash('sha256', $pdf->getContent()));
        $this->assertFalse(AuditEvent::where('envelope_id', $env->id)->where('action', 'downloaded')->exists(), 'exibir não conta como download');
        $this->get(route('signing.show', $t1))->assertInertia(fn ($p) => $p->where('state', 'completed'));

        // Um novo link (reenvio) volta a valer sozinho: o anterior guardado na conclusão deixa de abrir.
        $fresh = $r2->fresh()->issueToken();
        $this->get(route('signing.show', $t2))->assertNotFound();
        $this->get(route('signing.show', $fresh))->assertOk();
        // Link revogado (anulação/expiração/correção) apaga também o anterior.
        $kept = $r1->fresh()->issueToken(now()->addDays(30), keepCurrent: true);
        $r1->fresh()->update(['token_hash' => null]);
        $this->assertNull($r1->fresh()->previous_token_hash);
        $this->get(route('signing.show', $kept))->assertNotFound();
    }

    public function test_page_waits_while_the_signed_document_is_generated(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender, order: false);
        $this->post(route('envelopes.send', $env))->assertRedirect();
        auth()->logout();
        $env->recipients->each(fn (Recipient $r) => $r->update(['status' => 'signed', 'signed_at' => now()]));
        $r = $env->recipients[0]->fresh();

        // Todos assinaram e o PDF final ainda não existe (gerando, ou armazenamento fora do ar e refeito pela rotina).
        $this->get(route('signing.show', $this->tokenFor($r)))
            ->assertInertia(fn ($p) => $p->where('state', 'finalizing')->where('envelope.final_url', null));
        $this->get(route('signing.final', $this->tokenFor($r)))->assertNotFound();
    }

    public function test_decline_void_resend_and_access_code(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender, order: false);
        $this->post(route('envelopes.send', $env));
        $env->refresh();
        $this->assertSame('sent', $env->recipients[1]->status, 'sem ordem, todos recebem juntos');

        $this->travel(6)->minutes(); // um aviso por pessoa a cada 5 minutos
        $this->post(route('envelopes.resend', $env))->assertSessionHas('success');
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'resent')->exists());

        auth()->logout();
        $t = $this->tokenFor($env->recipients[1]);
        $this->post(route('signing.decline', $t), ['reason' => 'Não concordo'])->assertRedirect();
        $env->refresh();
        $this->assertSame('declined', $env->status);
        $this->assertSame('Não concordo', $env->recipients[1]->decline_reason);

        // Anular só em curso
        $env2 = $this->draftWithTwoSigners($sender);
        $this->post(route('envelopes.send', $env2));
        $this->post(route('envelopes.void', $env2), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('envelopes.void', $env2), ['reason' => 'Erro no contrato'])->assertSessionHas('success');
        $env2->refresh();
        $this->assertSame('voided', $env2->status);
        $this->get(route('signing.show', $this->tokenFor($env2->recipients[0])))->assertInertia(fn ($p) => $p->where('state', 'voided')->where('documents', []));
    }

    public function test_access_code_is_required_when_configured(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender);
        $r1 = $env->recipients[0];
        $r1->update(['access_code' => bcrypt('9876')]);
        $this->post(route('envelopes.send', $env));
        auth()->logout();
        $t = $this->tokenFor($r1->fresh());
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', true)->where('documents', []));
        $this->post(route('signing.code', $t), ['code' => '0000'])->assertSessionHasErrors('code');
        $this->post(route('signing.code', $t), ['code' => '9876'])->assertRedirect(route('signing.show', $t));
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', false));
    }

    public function test_cannot_send_without_signature_field_or_edit_after_send(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender);
        $this->assertCount(2, $this->syncFields($env, []));
        $this->post(route('envelopes.send', $env))->assertSessionHasErrors('envelope');
        $this->assertSame('created', $env->fresh()->status);
    }

    public function test_delete_is_permanent_without_undo(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'));
        $env = Envelope::latest()->latest('id')->first();
        $this->delete(route('envelopes.destroy', $env))->assertSessionMissing('undo');
        $this->assertModelMissing($env);
        $this->get(route('envelopes.show', $env->id))->assertNotFound();
    }

    public function test_discarding_from_own_page_redirects_to_list_instead_of_404(): void
    {
        $sender = User::factory()->create();
        $this->actingAs($sender)->post(route('envelopes.store'));
        $env = Envelope::latest()->latest('id')->first();

        $this->from(route('envelopes.prepare', $env))->delete(route('envelopes.destroy', $env))->assertRedirect(route('envelopes.index'));
        $this->post(route('envelopes.store'));
        $env = Envelope::latest()->latest('id')->first();
        $this->from(route('envelopes.editor', $env))->delete(route('envelopes.destroy', $env))->assertRedirect(route('envelopes.index'));
        $this->post(route('envelopes.store'));
        $env = Envelope::latest()->latest('id')->first();
        $this->from(route('envelopes.index'))->delete(route('envelopes.destroy', $env))->assertRedirect(route('envelopes.index'));

        $this->post(route('templates.store'));
        $tpl = Envelope::where('is_template', true)->latest()->latest('id')->first();
        $this->from(route('envelopes.prepare', $tpl))->delete(route('envelopes.destroy', $tpl))->assertRedirect(route('templates.index'));
    }

    public function test_template_create_and_use(): void
    {
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender);
        $this->post(route('envelopes.save-template', $env))->assertRedirect();
        $tpl = Envelope::templates()->latest()->latest('id')->first();
        $this->assertNotNull($tpl);
        $this->assertCount(4, $tpl->fields);
        $this->assertSame('Primeiro Signatário', $tpl->recipients[0]->role_name);

        $this->post(route('templates.use', $tpl))->assertRedirect();
        $new = Envelope::envelopes()->latest('created_at')->where('template_id', $tpl->id)->first();
        $this->assertNotNull($new);
        $this->assertCount(4, $new->fields);
        $this->assertSame(1, $tpl->fresh()->template_use_count);
    }

    public function test_reminders_and_expiration_command(): void
    {
        $this->startInTheMorning();
        $sender = User::factory()->create();
        $env = $this->draftWithTwoSigners($sender);
        $env->update(['reminder_enabled' => true, 'reminder_delay_days' => 1]);
        $this->post(route('envelopes.send', $env));
        $this->travel(2)->days();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame(1, $env->fresh()->reminders_sent);

        $env->update(['expires_at' => now()->subDay()]);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('expired', $env->fresh()->status);
    }
}
