<?php

namespace Tests\Feature;

use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Celular corrigido: o código que saiu para o número antigo e o documento aberto com ele deixam de valer. */
class CorrectedContactTest extends TestCase
{
    use SendsEnvelopes;

    /** Último código que saiu pelo WhatsApp. */
    protected function lastCode(): string
    {
        return preg_match('/\b(\d{6})\b/', (string) $this->whatsappTexts()->last(), $m) ? $m[1] : '';
    }

    /** @return array{0: Envelope, 1: Recipient, 2: string} */
    protected function sentWithCode(array $extra): array
    {
        $this->whatsappReady();
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test', null, ['phone' => '11987654321'] + $extra)]);

        return [$env, $env->recipients->first(), $this->tokenFrom($this->mailsTo('ana@teste.test')->last())];
    }

    protected function correctPhone(Envelope $env, Recipient $r, array $extra): void
    {
        $this->actingAs($env->sender)->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env, [$r->id => ['phone' => '21977776666'] + $extra]))->assertSessionHasNoErrors();
        auth()->logout();
    }

    public function test_the_code_sent_to_the_old_number_does_not_sign(): void
    {
        $code = ['auth_method' => 'whatsapp', 'auth_methods' => ['whatsapp']];
        [$env, $ana, $t] = $this->sentWithCode($code);
        $this->postJson(route('signing.token.send', $t), [], $this->openPage($t))->assertOk();
        $old = $this->lastCode();
        $this->correctPhone($env, $ana, $code);

        $page = $this->openPage($t);
        $this->post(route('signing.finish', $t), ['code' => $old], $page)->assertSessionHasErrors(['code' => 'Peça um código para continuar.']);
        $this->assertNotContains($ana->fresh()->status, ['signed', 'completed']);
        $this->travel(2)->minutes();
        $this->postJson(route('signing.token.send', $t), [], $page)->assertOk()->assertJsonPath('masked', '+55 21 •••••-6666');
        $this->post(route('signing.finish', $t), ['code' => $this->lastCode()], $page)->assertSessionHasNoErrors();
        $this->assertSame('completed', $env->fresh()->status);
    }

    public function test_the_document_opened_with_the_old_number_asks_for_the_code_of_the_new_one(): void
    {
        [$env, $ana, $t] = $this->sentWithCode(['whatsapp_auth' => true]);
        auth()->logout();
        $this->post(route('signing.whatsapp.send', $t))->assertSessionHasNoErrors();
        $this->post(route('signing.whatsapp.verify', $t), ['code' => $this->lastCode()])->assertSessionHasNoErrors();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsWhatsApp', false));

        $this->correctPhone($env, $ana, ['whatsapp_auth' => true]);
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsWhatsApp', true)->where('documents', []));
        $this->travel(2)->minutes();
        $this->post(route('signing.whatsapp.send', $t))->assertSessionHasNoErrors();
        $this->post(route('signing.whatsapp.verify', $t), ['code' => $this->lastCode()])->assertSessionHasNoErrors();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('needsWhatsApp', false)->has('documents', 1));
    }
}
