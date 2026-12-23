<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\User;
use App\Services\SigningService;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * A pessoa só assina o que leu: com a página aberta durante uma correção, a ação dela volta com a versão atual para ler, e o
 * aceite e o desenho dados antes não valem para outro documento, papel ou rubrica.
 */
class SigningVersionTest extends TestCase
{
    use SendsEnvelopes;

    protected const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** Abre a correção, faz a mudança e envia, como a tela Preparar. */
    protected function correct(Envelope $env, array $changes = [], array $extra = [], ?callable $documents = null): void
    {
        $this->actingAs($env->sender)->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        if ($documents) {
            $documents($env);
        }
        $this->sendFromScreen($env, $this->screenPayload($env, $changes), $extra)->assertSessionHasNoErrors();
        auth()->logout();
    }

    protected function replaceDocument(): callable
    {
        return function (Envelope $env) {
            $old = $env->documents()->first();
            $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf('contrato corrigido.pdf')]])->assertOk();
            $this->deleteJson(route('documents.destroy', [$env, $old]))->assertNoContent();
        };
    }

    /** @return array{0: Envelope, 1: Recipient, 2: string} */
    protected function sentTo(array $extra = []): array
    {
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test', null, $extra)]);

        return [$env, $env->recipients->first(), $this->tokenFrom($this->mailsTo('ana@teste.test')->last())];
    }

    public function test_an_open_page_never_signs_the_document_the_sender_put_in_its_place(): void
    {
        [$env, $ana, $t] = $this->sentTo();
        $page = $this->openPage($t);
        $this->correct($env, documents: $this->replaceDocument());

        $this->from(route('signing.show', $t))->post(route('signing.consent', $t), [], $page)->assertRedirect(route('signing.show', $t))->assertSessionHasErrors(['version' => SigningService::OUTDATED]);
        $this->post(route('signing.finish', $t), [], $page)->assertSessionHasErrors('version');
        $this->assertNull($ana->refresh()->consent_at);
        $this->assertNotContains($ana->status, ['signed', 'completed']);

        // Recusar também é decidir sobre o que leu.
        $this->post(route('signing.decline', $t), ['reason' => 'O valor está errado'], $page)->assertSessionHasErrors('version');
        $this->assertSame('sent', $env->fresh()->status);

        // Na versão atual, assina normalmente.
        $this->signAs($t);
        $this->assertSame('completed', $env->fresh()->status);
    }

    public function test_an_open_page_never_signs_in_another_role_nor_with_other_requests(): void
    {
        foreach ([
            'papel' => [['sign_as' => ['witness'], 'require_tax_id' => true], ['sign_as' => ['surety', 'joint_debtor'], 'require_tax_id' => true]],
            'texto do papel' => [['sign_as' => ['other'], 'sign_as_label' => 'Curador'], ['sign_as' => ['other'], 'sign_as_label' => 'Tutor']],
            'rubrica' => [[], ['initials' => true]],
            'CPF' => [[], ['require_tax_id' => true]],
            'forma de autenticação' => [[], ['auth_method' => 'signature', 'auth_methods' => ['signature']]],
            'documento pedido' => [[], ['attachment_requests' => [['name' => 'Comprovante de residência']]]],
        ] as $what => [$before, $after]) {
            [$env, $ana, $t] = $this->sentTo($before);
            $ana->update(['consent_at' => now(), 'tax_id' => '52998224725']);
            $page = $this->openPage($t);
            $this->correct($env, [$ana->id => $after]);
            $this->post(route('signing.finish', $t), ['initials' => true], $page)->assertSessionHasErrors('version');
            $this->assertNotContains($ana->refresh()->status, ['signed', 'completed'], $what);
            $this->assertNotSame($page, $this->openPage($t), $what);
            $this->travel(1)->minutes();
        }
    }

    public function test_the_consent_and_the_drawing_are_asked_again_when_the_document_the_role_or_the_initials_change(): void
    {
        $draw = ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A', 'signature' => self::PNG, 'initials_image' => null];
        foreach (['documento' => [[], $this->replaceDocument()], 'papel' => [['sign_as' => ['witness']], null], 'rubrica' => [['initials' => true], null]] as $what => [$change, $documents]) {
            [$env, $ana, $t] = $this->sentTo(['auth_method' => 'signature', 'auth_methods' => ['signature', 'document'], 'require_tax_id' => true]);
            $page = $this->openPage($t);
            $this->postJson(route('signing.adopt', $t), $draw, $page)->assertOk();
            $this->postJson(route('signing.tax-id', $t), ['tax_id' => '529.982.247-25'], $page)->assertOk();
            foreach (['front', 'back'] as $side) {
                IdentityDocument::create(['envelope_id' => $env->id, 'recipient_id' => $ana->id, 'side' => $side, 'document_type' => 'cnh', 'path' => "x/{$side}.enc", 'sha256' => str_repeat('a', 64), 'width' => 1600, 'height' => 1000, 'bytes' => 1000]);
            }
            $this->correct($env, [$ana->id => $change], documents: $documents);

            $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsConsent', true)->where('recipient.has_signature', false)->where('recipient.signature_image', null));
            // A identidade é da pessoa, não do documento: o CPF e as fotos continuam.
            $this->assertSame('52998224725', $ana->refresh()->tax_id, $what);
            $this->assertSame(2, $ana->identityDocuments()->count(), $what);

            $page = $this->openPage($t);
            $this->post(route('signing.finish', $t), ['initials' => true], $page)->assertSessionHasErrors();
            $this->postJson(route('signing.adopt', $t), $draw, $page)->assertOk();
            $this->post(route('signing.finish', $t), ['initials' => true], $page)->assertSessionHasNoErrors();
            $this->assertSame(['consented', 'consented'], AuditEvent::where('envelope_id', $env->id)->where('action', 'consented')->pluck('action')->all(), $what);
            $this->assertSame('signed', $ana->fresh()->status, $what);
            $this->travel(1)->minutes();
        }
    }

    public function test_a_correction_that_changes_nothing_for_the_person_does_not_interrupt(): void
    {
        [$env, $ana, $t] = $this->sentTo();
        $page = $this->openPage($t);
        $this->post(route('signing.consent', $t), [], $page);
        $this->correct($env, extra: ['expire_after_days' => 60, 'message' => 'Preciso até sexta.', 'subject' => $env->subject]);
        $this->assertNotNull($ana->refresh()->consent_at);
        $this->post(route('signing.finish', $t), [], $page)->assertSessionHasNoErrors();
        $this->assertSame('completed', $env->fresh()->status);
    }

    public function test_every_action_of_the_page_answers_with_the_current_version(): void
    {
        [$env, $ana, $t] = $this->sentTo(['auth_method' => 'signature', 'auth_methods' => ['signature', 'document', 'email'], 'require_tax_id' => true, 'attachment_requests' => [['id' => 'abcd1234', 'name' => 'Contrato social']]]);
        $page = $this->openPage($t);
        $this->post(route('signing.consent', $t), [], $page);
        $this->correct($env, documents: $this->replaceDocument());
        foreach ([
            ['signing.adopt', ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A', 'signature' => self::PNG]],
            ['signing.tax-id', ['tax_id' => '529.982.247-25']],
            ['signing.token.send', []],
            ['signing.attachments.store', ['request_id' => 'abcd1234', 'file' => $this->fixturePdf()]],
            ['signing.identity.store', ['side' => 'front', 'document_type' => 'cnh', 'image' => $this->fixturePdf()]],
        ] as [$route, $data]) {
            $this->postJson(route($route, $t), $data, $page)->assertStatus(422)->assertJsonPath('errors.version.0', SigningService::OUTDATED);
        }
        $this->assertNull($ana->refresh()->tax_id);
        $this->assertNull($ana->signature_path);
        $this->assertSame(0, $ana->attachments()->count());
    }

    public function test_a_page_opened_before_the_version_existed_signs_only_what_was_never_corrected(): void
    {
        [$env, , $t] = $this->sentTo();
        auth()->logout();
        $this->post(route('signing.finish', $t))->assertSessionHasNoErrors();
        $this->assertSame('completed', $env->fresh()->status);

        $this->travel(1)->minutes();
        [$env, , $t] = $this->sentTo();
        $this->correct($env, documents: $this->replaceDocument());
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('version');
        $this->assertSame('sent', $env->fresh()->status);
    }

    public function test_signing_from_the_app_or_from_the_site_goes_through_the_same_page(): void
    {
        [$env, $ana] = $this->sentTo();
        $me = User::factory()->create(['account_id' => $env->account_id, 'email' => 'ana@teste.test']);
        [, $device] = ApiToken::issue($me, 'App do celular (iPhone)', 'device');
        $app = $this->postJson("/api/app/envelopes/{$env->id}/sign", [], ['Authorization' => "Bearer {$device}"])->assertOk()->json('data.url');
        $site = $this->actingAs($me)->post(route('envelopes.sign-now', $env))->assertRedirect()->headers->get('Location');
        foreach ([$app, $site] as $page) {
            $this->assertSame(['X-Signing-Version' => app(SigningService::class)->version($ana->fresh())], $this->openPage(basename($page)));
        }
    }

    public function test_the_version_waits_for_the_access_code(): void
    {
        [, $ana, $t] = $this->sentTo(['access_code' => 'azul-42']);
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsCode', true)->where('version', null));
        $this->post(route('signing.code', $t), ['code' => 'azul-42'])->assertSessionHasNoErrors();
        $this->assertSame(['X-Signing-Version' => app(SigningService::class)->version($ana->fresh())], $this->openPage($t));
    }
}
