<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\Feature;
use App\Models\Recipient;
use App\Models\User;
use App\Services\FeatureManager;
use App\Services\SigningService;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Código de acesso (assinatura avançada): cadastro na tela Preparar e barreira na assinatura pública. */
class AccessCodeTest extends TestCase
{
    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** Rascunho com um signatário (e campo de assinatura) salvo pela tela Preparar. */
    protected function draft(User $sender, array $recipient = []): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $env = Envelope::latest()->latest('id')->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $env), [
            'subject' => 'Procuração',
            'recipients' => [['type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test', 'routing_order' => 1] + $recipient],
        ])->assertSessionHasNoErrors();
        $env->refresh()->load(['documents', 'recipients']);
        $this->syncFields($env, [
            ['document_id' => $env->documents[0]->id, 'recipient_id' => $env->recipients[0]->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44],
        ]);

        return $env->fresh();
    }

    /** Envia o envelope e devolve um link válido do signatário (sem login). */
    protected function sentWithCode(string $code = '4821'): array
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender, ['access_code' => $code]);
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        auth()->logout();
        $r = $env->recipients()->first();

        return [$env->fresh(), $r, $r->issueToken(), $sender];
    }

    public function test_code_is_stored_only_as_hash_and_never_exposed(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender, ['access_code' => '4821']);
        $r = $env->recipients[0];

        $this->assertNotSame('4821', $r->access_code);
        $this->assertTrue(Hash::check('4821', $r->access_code));
        $this->assertArrayNotHasKey('access_code', $r->toArray());
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p
            ->where('accessCodeEnabled', true)
            ->where('envelope.recipients.0.has_access_code', true)
            ->missing('envelope.recipients.0.access_code'));

        // Sem a chave mantém o código; nulo remove.
        $payload = ['type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test', 'id' => $r->id];
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload]])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('4821', $r->fresh()->access_code));
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => null]]])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->access_code);

        // Tamanho máximo validado.
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => str_repeat('9', 51)]]])
            ->assertSessionHasErrors('recipients.0.access_code');
    }

    public function test_code_that_looks_like_a_hash_is_hashed_and_works(): void
    {
        [, $r, $t] = $this->sentWithCode('$2y$10$codigo-combinado');

        $this->assertNotSame('$2y$10$codigo-combinado', $r->access_code);
        $this->post(route('signing.code', $t), ['code' => '$2y$10$codigo-combinado'])->assertRedirect(route('signing.show', $t));
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', false));
    }

    public function test_feature_disabled_ignores_code_from_prepare(): void
    {
        Feature::where('key', 'access_code')->update(['default_enabled' => false]);
        app(FeatureManager::class)->flush();
        $sender = User::factory()->create();
        $env = $this->draft($sender, ['access_code' => '4821']);

        $this->assertNull($env->recipients[0]->access_code);
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('accessCodeEnabled', false));

        // Código que já existia (modelo/cópia, ou plano anterior): não pode ser trocado, mas pode ser removido.
        $r = $env->recipients[0];
        $r->update(['access_code' => Hash::make('4821')]);
        $payload = ['id' => $r->id, 'type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test'];
        $this->get(route('envelopes.prepare', $env))->assertInertia(fn ($p) => $p->where('envelope.recipients.0.has_access_code', true));
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => '9999']]])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('4821', $r->fresh()->access_code));
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => null]]])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->access_code);
    }

    public function test_locked_signer_cannot_see_or_act_until_code_is_given(): void
    {
        [$env, $r, $t] = $this->sentWithCode();
        // Assinatura já adotada antes (ex.: outra sessão): a imagem não pode sair antes do código.
        $r->forceFill(['signature_path' => 'x/assinatura.png'])->save();
        \Storage::disk('local')->put('x/assinatura.png', base64_decode(substr(self::PNG, 22)));

        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p
            ->where('needsCode', true)->where('documents', [])->where('fields', [])
            ->where('recipient.signature_image', null));
        $this->assertSame('sent', $r->fresh()->status, 'abrir sem o código não marca como visualizado');
        $this->get(route('signing.document', [$t, $env->documents()->first()->id]))->assertForbidden();
        $this->get(route('signing.download', [$t, 'original']))->assertRedirect(route('signing.show', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A', 'signature' => self::PNG])
            ->assertUnprocessable()->assertJsonValidationErrors('access_code');
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('access_code');
        $this->post(route('signing.code', $t), ['code' => str_repeat('1', 51)])->assertSessionHasErrors('code');

        $this->post(route('signing.code', $t), ['code' => '4821'])->assertRedirect(route('signing.show', $t));
        $this->assertTrue(AuditEvent::where('envelope_id', $env->id)->where('action', 'access_code_verified')->where('recipient_id', $r->id)->exists());
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p
            ->where('needsCode', false)->has('documents', 1)->whereNot('recipient.signature_image', null));
        $this->assertSame('delivered', $r->fresh()->status);
    }

    public function test_wrong_attempts_are_audited_and_lock_the_recipient(): void
    {
        [$env, $r, $t] = $this->sentWithCode();

        for ($i = 0; $i < SigningService::ACCESS_CODE_MAX_ATTEMPTS; $i++) {
            $this->post(route('signing.code', $t), ['code' => '0000'])->assertSessionHasErrors(['code' => 'Código de acesso incorreto.']);
        }
        $this->assertSame(SigningService::ACCESS_CODE_MAX_ATTEMPTS, AuditEvent::where('envelope_id', $env->id)->where('action', 'access_code_failed')->count());

        // Bloqueado: nem o código certo passa (e não conta nova falha na trilha).
        $this->post(route('signing.code', $t), ['code' => '4821'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Muitas tentativas', session('errors')->first('code'));
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', true));
        $this->assertSame(SigningService::ACCESS_CODE_MAX_ATTEMPTS, AuditEvent::where('envelope_id', $env->id)->where('action', 'access_code_failed')->count());

        // O bloqueio é do destinatário: vale também com outro link (novo token) do mesmo destinatário.
        $t2 = $r->fresh()->issueToken();
        $this->post(route('signing.code', $t2), ['code' => '4821'])->assertSessionHasErrors('code');

        // Passado o prazo, libera.
        $this->travel(SigningService::ACCESS_CODE_DECAY + 1)->seconds();
        $this->post(route('signing.code', $t2), ['code' => '4821'])->assertRedirect(route('signing.show', $t2));
        $this->get(route('signing.show', $t2))->assertInertia(fn ($p) => $p->where('needsCode', false));
    }

    public function test_changing_the_code_requires_the_new_one_in_the_same_session(): void
    {
        [$env, $r, $t, $sender] = $this->sentWithCode('4821');
        $this->post(route('signing.code', $t), ['code' => '4821'])->assertRedirect(route('signing.show', $t));
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', false));

        // Correção: o remetente troca o código e reenvia.
        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->put(route('envelopes.update', $env), ['recipients' => [
            ['id' => $r->id, 'type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test', 'routing_order' => 1, 'access_code' => '7777'],
        ]])->assertSessionHasNoErrors();
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        auth()->logout();

        $t = $r->fresh()->issueToken();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', true)->where('documents', []));
        $this->post(route('signing.code', $t), ['code' => '4821'])->assertSessionHasErrors('code');
        $this->post(route('signing.code', $t), ['code' => '7777'])->assertRedirect(route('signing.show', $t));
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', false));
    }

    public function test_consent_is_not_recorded_before_the_code(): void
    {
        [$env, $r, $t] = $this->sentWithCode();

        // Só com o link: nem o aceite direto nem o que vem junto com a adoção da assinatura entram na trilha.
        $this->post(route('signing.consent', $t))->assertSessionHasErrors('access_code');
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A', 'signature' => self::PNG])
            ->assertUnprocessable()->assertJsonValidationErrors('access_code');
        $this->assertNull($r->fresh()->consent_at);
        $this->assertFalse(AuditEvent::where('envelope_id', $env->id)->where('action', 'consented')->exists());

        $this->post(route('signing.code', $t), ['code' => '4821'])->assertRedirect(route('signing.show', $t));
        $this->post(route('signing.consent', $t))->assertSessionHasNoErrors();
        $this->assertNotNull($r->fresh()->consent_at);
    }

    public function test_retyping_the_same_code_in_a_correction_keeps_it(): void
    {
        [$env, $r, $t, $sender] = $this->sentWithCode('4821');
        $this->post(route('signing.code', $t), ['code' => '4821'])->assertRedirect(route('signing.show', $t));
        $hash = $r->fresh()->access_code;

        $this->actingAs($sender)->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $payload = ['id' => $r->id, 'type' => 'signer', 'name' => 'Ana Signatária', 'email' => 'ana@teste.test', 'routing_order' => 1];
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => ' 4821 ']]])->assertSessionHasNoErrors();
        $this->assertSame($hash, $r->fresh()->access_code, 'o mesmo código não gera hash novo');
        $this->assertFalse(app(SigningService::class)->needsAccessCode($r->fresh()), 'a liberação do mesmo navegador continua valendo');
        $this->assertFalse(AuditEvent::where('envelope_id', $env->id)->where('action', 'recipient_corrected')->exists(), 'sem troca registrada na trilha');

        // Trocar registra "trocado"; remover registra uma vez só (remover de novo não é mudança).
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => '7777']]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('código de acesso trocado', AuditEvent::where('envelope_id', $env->id)->where('action', 'recipient_corrected')->latest('id')->value('description'));
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => null]]])->assertSessionHasNoErrors();
        $this->put(route('envelopes.update', $env), ['recipients' => [$payload + ['access_code' => null]]])->assertSessionHasNoErrors();
        $this->assertNull($r->fresh()->access_code);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'recipient_corrected')->where('description', 'like', '%código de acesso removido%')->count());
    }

    public function test_code_confirmation_appears_in_method_label_and_survives_template_copy(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender, ['access_code' => '4821']);
        $this->assertStringContainsString('código de acesso', $env->recipients[0]->methodLabel());

        $this->post(route('envelopes.save-template', $env))->assertRedirect();
        $tpl = Envelope::templates()->latest()->latest('id')->first();
        $this->assertTrue(Hash::check('4821', $tpl->recipients[0]->access_code), 'o modelo mantém o hash, sem refazer');
        $this->assertSame(Recipient::where('envelope_id', $env->id)->value('access_code'), $tpl->recipients[0]->access_code);
    }
}
