<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditLogger;
use App\Services\CompletionService;
use App\Services\EnvelopeService;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Proofs\ProofPackage;
use App\Services\SigningService;
use App\Services\Sms\SmsActions;
use App\Services\WebhookDispatcher;
use App\Services\WhatsApp\PlainTexts;
use App\Support\EnvelopeQuota;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\FakesSms;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * O ciclo de vida do envelope quando duas coisas acontecem juntas ou algo falha no meio (22/12/2026): situações finais não
 * mudam, a correção não leva o que era de outra pessoa, o prazo vale o dia inteiro e todo link diz o que houve.
 */
class EnvelopeLifecycleTest extends TestCase
{
    use FakesSms, SendsEnvelopes;

    // ---------------------------------------------------------------- situações finais

    /** @return array{0: Envelope, 1: string, 2: string} envelope em curso e os links da Ana e do Bruno, já abertos */
    protected function parallel(User $sender): array
    {
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test')]);
        $links = [$this->tokenFrom($this->mailsTo('ana@teste.test')->last()), $this->tokenFrom($this->mailsTo('bruno@teste.test')->last())];
        auth()->logout();
        foreach ($links as $t) {
            $this->get(route('signing.show', $t))->assertOk();
            $this->post(route('signing.consent', $t));
        }

        return [$env, ...$links];
    }

    /** O serviço recusa com a mensagem para a pessoa, sem gravar nada. */
    protected function assertRefused(string $message, callable $action): void
    {
        try {
            $action();
            $this->fail('A ação deveria ser recusada.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    public function test_declining_wins_over_a_signature_that_arrives_after(): void
    {
        [$env, $a, $b] = $this->parallel(User::factory()->create());
        $signing = app(SigningService::class);
        $ana = $signing->resolve($a); // a requisição da Ana já conferiu o link e a situação
        $signing->state($ana);
        $this->post(route('signing.decline', $b), ['reason' => 'Não concordo'])->assertRedirect();

        $this->assertRefused('não está mais disponível para assinatura', fn () => $signing->finish($ana));
        $env->refresh();
        $this->assertSame('declined', $env->status);
        $this->assertNull($env->final_document_path);
        $this->assertSame('delivered', $env->recipients()->where('name', 'Ana')->value('status'), 'a assinatura que chegou depois não fica gravada');
        $this->assertSame(0, AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->count());
        $this->assertCount(0, $this->mailsTo('ana@teste.test')->filter(fn ($m) => str_starts_with($m->mailSubject, 'Concluído')));
    }

    public function test_voiding_while_the_final_document_is_generated_never_ends_as_completed(): void
    {
        $sender = User::factory()->create();
        [$env, $a, $b] = $this->parallel($sender);
        $this->signAs($a);
        // A última assinatura já está gravada e o documento final ainda não: nesses segundos o remetente anula.
        $env->recipients()->where('name', 'Bruno')->update(['status' => 'signed', 'signed_at' => now()]);
        $this->actingAs($sender)->post(route('envelopes.void', $env), ['reason' => 'Valor errado'])->assertSessionHas('success');
        app(CompletionService::class)->complete($env->fresh());

        $this->assertSame('voided', $env->fresh()->status);
        $this->assertSame(['voided'], AuditEvent::where('envelope_id', $env->id)->whereIn('action', ['voided', 'completed'])->pluck('action')->all());
        $this->assertCount(0, $this->mailsTo('ana@teste.test')->filter(fn ($m) => str_starts_with($m->mailSubject, 'Concluído')));
    }

    public function test_a_completed_envelope_is_never_voided_or_corrected_by_a_late_request(): void
    {
        $sender = User::factory()->create();
        [$env, $a, $b] = $this->parallel($sender);
        $loaded = [Envelope::find($env->id), Envelope::find($env->id)]; // Anular e Corrigir já tinham carregado o envelope
        $this->signAs($a);
        $this->signAs($b);
        $done = $env->fresh();
        $this->assertSame('completed', $done->status);

        $this->actingAs($sender);
        $service = app(EnvelopeService::class);
        $this->assertRefused('acabou de ser concluído', fn () => $service->void($loaded[0], 'Valor errado'));
        $this->assertRefused('acabou de ser concluído', fn () => $service->correct($loaded[1]));
        $this->assertSame(['completed', $done->final_sha256], [$env->fresh()->status, $env->fresh()->final_sha256]);
    }

    public function test_nobody_is_invited_after_the_envelope_is_voided(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test', null, ['routing_order' => 2])], ['signing_order_enabled' => true]);
        $a = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);
        auth()->logout();
        $this->post(route('signing.consent', $a));
        $signing = app(SigningService::class);
        $ana = $signing->resolve($a);
        $signing->state($ana);
        $this->actingAs($sender)->post(route('envelopes.void', $env), ['reason' => 'Valor errado'])->assertSessionHas('success');
        auth()->logout();

        $this->assertRefused('não está mais disponível', fn () => $signing->finish($ana));
        app(EnvelopeService::class)->activateRoutingOrder($env->fresh());
        $this->assertCount(0, $this->mailsTo('bruno@teste.test'));
    }

    public function test_signing_twice_registers_one_signature(): void
    {
        [$env, $a] = $this->parallel(User::factory()->create());
        $signing = app(SigningService::class);
        [$first, $second] = [$signing->resolve($a), $signing->resolve($a)]; // dois toques em Assinar
        $signing->finish($first);
        $signing->finish($second);
        $this->assertSame(1, AuditEvent::where('envelope_id', $env->id)->where('action', 'signed')->count());
        $this->assertSame('delivered', $env->fresh()->status);
    }

    public function test_the_same_send_request_arriving_twice_does_not_replace_who_was_invited(): void
    {
        $sender = User::factory()->create();
        $env = $this->draft($sender);
        $people = [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test')];
        $second = Envelope::find($env->id); // a segunda requisição carregou o rascunho antes de a primeira terminar
        $this->sendFromScreen($env, $people)->assertSessionHasNoErrors();
        $t = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);

        $this->assertRefused('Envelope enviado não pode ser alterado', fn () => app(EnvelopeService::class)->syncRecipients($second, $people, false));
        $this->assertSame(2, $env->recipients()->count());
        $this->assertSame('sign', $this->pageState($t));
    }

    // ---------------------------------------------------------------- correção

    protected function otherPdf(string $name): UploadedFile
    {
        return new UploadedFile(base_path('tests/Fixtures/contrato-teste.pdf'), $name, 'application/pdf', null, true);
    }

    public function test_changing_the_document_in_a_correction_is_registered_and_must_be_sent(): void
    {
        $sender = User::factory()->create(['name' => 'Rita']);
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')]);
        $before = $env->original_sha256;
        $this->post(route('envelopes.correct', $env))->assertRedirect();
        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.cancel_correction', true));
        $old = $env->documents()->first();
        $this->postJson(route('documents.store', $env), ['files' => [$this->otherPdf('outro contrato.pdf')]])->assertOk();
        $this->deleteJson(route('documents.destroy', [$env, $old]))->assertNoContent();

        $this->get(route('envelopes.show', $env))->assertInertia(fn ($p) => $p->where('can.cancel_correction', false));
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHasErrors('envelope');
        $this->assertSame('correct', $env->fresh()->status);
        $this->sendFromScreen($env, $this->screenPayload($env))->assertSessionHasNoErrors();
        $log = AuditEvent::where('envelope_id', $env->id)->where('action', 'envelope_corrected')->orderBy('id')->pluck('description')->all();
        $this->assertContains('Correção: Rita incluiu o documento “outro contrato.pdf”', $log);
        $this->assertContains('Correção: Rita retirou o documento “contrato.pdf”', $log);
        $this->assertNotSame($before, $env->fresh()->original_sha256);
        $this->assertCount(1, $this->mailsTo('ana@teste.test')->filter(fn ($m) => str_starts_with($m->mailSubject, 'Corrigido')));
    }

    public function test_another_person_in_the_correction_starts_from_zero(): void
    {
        $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test', null, ['auth_method' => 'signature', 'auth_methods' => ['signature', 'email']])]);
        $r = $env->recipients->first();
        $t = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $this->postJson(route('signing.adopt', $t), ['type' => 'draw', 'full_name' => 'Ana', 'initials' => 'A', 'signature' => $png, 'initials_image' => null])->assertOk();
        $this->actingAs($sender)->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env, [$r->id => ['name' => 'Carlos', 'email' => 'carlos@teste.test', 'auth_method' => 'signature', 'auth_methods' => ['signature']]]))->assertSessionHasNoErrors();

        $c = $this->tokenFrom($this->mailsTo('carlos@teste.test')[0]);
        auth()->logout();
        $this->get(route('signing.show', $c))->assertInertia(fn ($p) => $p->where('recipient.has_signature', false)->where('needsConsent', true)->where('recipient.signature_image', null));
        $this->post(route('signing.finish', $c), [], $this->openPage($c))->assertSessionHasErrors('signature');
        $this->assertSame('404', $this->pageState($t), 'o link de quem saiu não abre mais');
    }

    public function test_only_the_name_changed_keeps_the_link_and_drops_what_was_of_the_other_person(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('José da Silva', 'escritorio@teste.test')]);
        $r = $env->recipients->first();
        $t = $this->tokenFrom($this->mailsTo('escritorio@teste.test')[0]);
        $filled = function () use ($r, $env) {
            $r->refresh()->update(['tax_id' => '52998224725', 'require_tax_id' => true, 'consent_at' => now(), 'auth_method' => 'document']);
            $r->identityDocuments()->delete();
            foreach (['front', 'back'] as $side) {
                IdentityDocument::create(['envelope_id' => $env->id, 'recipient_id' => $r->id, 'side' => $side, 'document_type' => 'cnh', 'path' => "x/{$side}.enc", 'sha256' => str_repeat('a', 64), 'width' => 1600, 'height' => 1000, 'bytes' => 1000]);
            }
        };
        // Acento e maiúscula: a mesma pessoa, com o nome escrito certo.
        $filled();
        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env, [$r->id => ['name' => 'JOSE DA  SILVA']]))->assertSessionHasNoErrors();
        $this->assertSame('52998224725', $r->refresh()->tax_id);
        $this->assertSame(2, $r->identityDocuments()->count());
        // Outro nome no mesmo e-mail: outra pessoa.
        $filled();
        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env, [$r->id => ['name' => 'Carlos Pereira']]))->assertSessionHasNoErrors();
        $this->assertNull($r->refresh()->tax_id);
        $this->assertNull($r->consent_at);
        $this->assertSame(0, $r->identityDocuments()->count());
        $this->assertSame('sign', $this->pageState($t), 'o link do convite continua valendo');
    }

    public function test_correction_keeps_the_link_and_the_work_of_who_receives_by_whatsapp(): void
    {
        $this->whatsappReady();
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Bia', null, '11987654321')]);
        $bia = $env->recipients->first();
        $t = $this->tokenFromText($this->whatsappTexts()[0]);
        $bia->update(['tax_id' => '52998224725', 'require_tax_id' => true, 'consent_at' => now()]);

        // Fecha sem mudar nada e desiste: o convite que ela já tem continua abrindo.
        $this->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['subject' => $env->subject, 'close' => true, 'signing_order_enabled' => false, 'recipients' => $this->screenPayload($env)])->assertSessionHasNoErrors();
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHas('success');
        $this->assertSame('sign', $this->pageState($t));

        // Só o prazo muda.
        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env), ['expire_after_days' => 60])->assertSessionHasNoErrors();
        $this->assertSame('sign', $this->pageState($t));
        $this->assertSame('52998224725', $bia->fresh()->tax_id);
        $this->assertNotNull($bia->fresh()->consent_at);
    }

    /** Pela API e pelos apps, a pessoa pode ter e-mail e celular. Preparar mostra e manda só o da forma de envio. */
    #[TestWith(['whatsapp'])]
    #[TestWith(['sms'])]
    #[TestWith(['email'])]
    public function test_correction_keeps_the_person_who_has_an_email_and_a_phone(string $channel): void
    {
        $this->whatsappReady();
        $this->smsReady(['signing_invite']);
        $env = $this->sent(User::factory()->create(), [$this->person('Bia', 'bia@teste.test', '11987654321', ['channel' => $channel])]);
        $bia = $env->recipients->first();
        $bia->update(['tax_id' => '52998224725', 'require_tax_id' => true, 'consent_at' => now()]);
        $contact = fn () => $bia->fresh()->only(['status', 'token_hash', 'email', 'phone', 'tax_id']);
        $before = $contact();
        $trail = fn () => AuditEvent::where('envelope_id', $env->id)->where('action', 'recipient_corrected')->count();

        // Fecha sem mudar nada e desiste.
        $this->post(route('envelopes.correct', $env))->assertRedirect();
        $this->put(route('envelopes.update', $env), ['subject' => $env->subject, 'close' => true, 'signing_order_enabled' => false, 'recipients' => $this->screenPayload($env)])->assertSessionHasNoErrors();
        $this->assertSame($before, $contact());
        $this->post(route('envelopes.correct.cancel', $env))->assertSessionHas('success');
        // Só o prazo muda.
        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env), ['expire_after_days' => 60])->assertSessionHasNoErrors();
        $this->assertSame($before, $contact());
        $this->assertNotNull($bia->fresh()->consent_at);
        $this->assertSame(0, $trail(), 'ninguém foi alterado');

        // Outra pessoa no mesmo contato: o link segue, o que era da anterior sai, também o contato que a tela não mostra.
        $this->post(route('envelopes.correct', $env));
        $people = $this->screenPayload($env);
        $people[0]['name'] = 'Caio';
        $this->sendFromScreen($env, $people)->assertSessionHasNoErrors();
        $this->assertSame([$before['token_hash'], null], [$bia->fresh()->token_hash, $bia->fresh()->tax_id]);
        $this->assertNull($bia->fresh()->{$channel === 'email' ? 'phone' : 'email'});
        $this->assertSame(1, $trail());
    }

    public function test_correction_refused_by_the_server_leaves_nothing_in_the_trail(): void
    {
        $sender = User::factory()->create(['name' => 'Rita']);
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')]);
        $this->post(route('envelopes.correct', $env));
        $people = [...$this->screenPayload($env), $this->person('Nova Pessoa', 'nova@teste.test', null, ['auth_method' => 'sms', 'auth_methods' => ['sms'], 'phone' => '11987654321'])];
        $this->sendFromScreen($env, $people)->assertSessionHasErrors('envelope');
        $this->assertSame(1, $env->recipients()->count());
        $people[1] = array_replace($people[1], ['auth_method' => 'link', 'auth_methods' => ['link']]);
        $this->sendFromScreen($env, $people)->assertSessionHasNoErrors();
        $this->assertSame(['Correção: Rita incluiu Nova Pessoa [nova@teste.test]'], AuditEvent::where('envelope_id', $env->id)->whereIn('action', ['recipient_added', 'recipient_removed'])->pluck('description')->all());
    }

    // ---------------------------------------------------------------- prazo e links

    public function test_the_last_day_is_valid_until_midnight(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'America/Sao_Paulo'));
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 5, 'reminder_enabled' => false]);
        $m = $this->mailsTo('ana@teste.test')[0];
        $t = $this->tokenFrom($m);
        $this->assertSame('06/03/2027', collect($m->details)->firstWhere('label', 'Disponível até')['value']);

        $this->travelTo(Carbon::parse('2027-03-06 23:30', 'America/Sao_Paulo'));
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('sign', $this->pageState($t));
        $this->travelTo(Carbon::parse('2027-03-07 00:10', 'America/Sao_Paulo'));
        $this->assertSame('expired', $this->pageState($t), 'antes mesmo da rotina de hora em hora');
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('expired', $env->fresh()->status);
    }

    /** Envelopes enviados antes da mudança têm o prazo na hora do envio: o dia informado também vale inteiro para eles. */
    public function test_the_last_day_of_envelopes_already_sent_is_valid_until_midnight(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'America/Sao_Paulo'));
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 5, 'reminder_enabled' => false]);
        $t = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);
        $env->update(['expires_at' => $at = Carbon::parse('2027-03-06 09:00', 'America/Sao_Paulo')->utc()]);
        $env->recipients()->update(['token_expires_at' => $at]);
        $this->travelTo(Carbon::parse('2027-03-06 14:00', 'America/Sao_Paulo'));
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('sign', $this->pageState($t));
    }

    public function test_the_first_link_follows_the_deadline_of_the_envelope(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 10, 'reminder_enabled' => false]);
        $first = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);
        $this->travel(8)->days();
        $this->post(route('envelopes.correct', $env));
        $this->sendFromScreen($env, $this->screenPayload($env), ['expire_enabled' => true, 'expire_after_days' => 30, 'reminder_enabled' => false])->assertSessionHasNoErrors();
        $this->travel(5)->days();
        $this->assertSame('sign', $this->pageState($first), 'prazo prorrogado na correção');

        // Sem prazo, com um número que ficou no campo escondido.
        $open = $this->sent($sender, [$this->person('Bia', 'bia@teste.test')], ['expire_enabled' => false, 'expire_after_days' => 3, 'reminder_enabled' => false]);
        $this->travel(200)->days();
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertSame('sign', $this->pageState($this->tokenFrom($this->mailsTo('bia@teste.test')[0])));
    }

    /** O envelope enviado até 22/12/2026 guarda no prazo a hora do envio: a API, os apps e a página recebem o fim do dia, que é quando ele vence. */
    public function test_on_the_last_day_nobody_is_told_that_the_envelope_expired(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00', 'America/Sao_Paulo'));
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')], ['expire_enabled' => true, 'expire_after_days' => 30, 'reminder_enabled' => false]);
        $env->update(['expires_at' => Carbon::parse('2027-01-10 10:00', 'America/Sao_Paulo')->utc()]);

        $this->travelTo(Carbon::parse('2027-01-10 15:00', 'America/Sao_Paulo'));
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $ends = '2027-01-11T02:59:59+00:00';
        auth()->logout();
        $this->get(route('signing.show', $this->tokenFrom($this->mailsTo('ana@teste.test')[0])))->assertInertia(fn ($p) => $p->where('state', 'sign')->where('envelope.expires_at', $ends));
        $this->app['auth']->forgetGuards();
        $this->withToken(ApiToken::issue($sender, 'ERP')[1]);
        $this->getJson("/api/v1/envelopes/{$env->id}")->assertOk()->assertJsonPath('data.status', 'delivered')->assertJsonPath('data.expires_at', $ends);
        $this->getJson('/api/v1/envelopes')->assertOk()->assertJsonPath('data.0.expires_at', $ends);
    }

    public function test_the_link_of_a_voided_envelope_says_what_happened_and_hides_the_document(): void
    {
        $this->whatsappReady();
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Bia', null, '11987654321')]);
        $t = $this->tokenFromText($this->whatsappTexts()[0]);
        $doc = $env->documents->first();
        auth()->logout();
        $this->get(route('signing.document', [$t, $doc->id]))->assertOk();
        $this->actingAs($sender)->post(route('envelopes.void', $env), ['reason' => 'Valor errado'])->assertSessionHas('success');
        auth()->logout();
        $this->get(route('signing.show', $t))->assertInertia(fn ($p) => $p->where('state', 'voided')->where('envelope.void_reason', 'Valor errado')->where('documents', []));
        $this->get(route('signing.document', [$t, $doc->id]))->assertForbidden();
        $this->post(route('signing.finish', $t))->assertSessionHasErrors('envelope');
    }

    public function test_the_completed_link_tells_until_when_it_works_and_what_to_do_after(): void
    {
        $sender = User::factory()->create(['name' => 'Rita Souza']);
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test')], ['expire_enabled' => false]);
        $first = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);
        $this->signAs($first);
        $done = $this->mailsTo('ana@teste.test')->last();
        $this->assertSame(now('America/Sao_Paulo')->addDays(30)->format('d/m/Y'), collect($done->details)->firstWhere('label', 'Baixe até')['value']);
        $this->travel(29)->days();
        $this->assertSame('completed', $this->pageState($this->tokenFrom($done)));
        $this->travel(3)->days();
        auth()->logout();
        foreach ([$this->tokenFrom($done), $first] as $t) {
            $this->get(route('signing.show', $t))->assertStatus(410)->assertInertia(fn ($p) => $p->where('message', 'Este link venceu. Peça uma cópia do documento assinado a Rita Souza.'));
        }
    }

    public function test_many_people_on_the_same_network_sign_in_the_same_minute(): void
    {
        $env = $this->sent(User::factory()->create(), array_map(fn ($i) => $this->person("Condômino {$i}", "c{$i}@teste.test"), range(1, 20)));
        $links = collect(range(1, 20))->map(fn ($i) => $this->tokenFrom($this->mailsTo("c{$i}@teste.test")[0]));
        auth()->logout();
        $doc = $env->documents->first();
        foreach ($links as $t) {
            $this->get(route('signing.show', $t))->assertOk();
            $this->get(route('signing.document', [$t, $doc->id]))->assertOk();
            $this->post(route('signing.consent', $t))->assertRedirect();
            $this->post(route('signing.finish', $t))->assertRedirect();
        }
        $this->assertSame('completed', $env->fresh()->status);
    }

    // ---------------------------------------------------------------- rotina de hora em hora

    public function test_one_broken_envelope_does_not_stop_the_routine_nor_repeats_reminders(): void
    {
        $this->startInTheMorning();
        $settings = ['reminder_enabled' => true, 'reminder_delay_days' => 1, 'reminder_frequency_days' => 2, 'expire_enabled' => true, 'expire_after_days' => 30];
        $broken = $this->sent(User::factory()->create(), [$this->person('Associação', 'associacao@teste.test')], $settings);
        $this->sent(User::factory()->create(), [$this->person('Bruno', 'bruno@teste.test')], $settings);
        auth()->logout();
        $logger = new class($broken->id) extends AuditLogger
        {
            public function __construct(protected string $broken) {}

            public function log(Envelope $envelope, string $action, string $description, ?Recipient $recipient = null, array $meta = [], ?string $sha256 = null): AuditEvent
            {
                throw_if($envelope->id === $this->broken, new \RuntimeException('banco recusou'));

                return parent::log($envelope, $action, $description, $recipient, $meta, $sha256);
            }
        };
        $this->app->instance(AuditLogger::class, $logger);
        $this->travel(2)->days();
        for ($h = 0; $h < 4; $h++) {
            $this->artisan('envelopes:process-schedules')->assertSuccessful();
            $this->travel(1)->hours();
        }
        $this->assertCount(2, $this->mailsTo('bruno@teste.test'), 'convite e lembrete da outra conta');
        $this->assertCount(2, $this->mailsTo('associacao@teste.test'), 'um lembrete só, e não um por hora');
    }

    public function test_the_next_person_is_called_even_if_the_request_dies_after_the_signature(): void
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test', null, ['routing_order' => 2])], ['signing_order_enabled' => true]);
        $t = $this->tokenFrom($this->mailsTo('ana@teste.test')[0]);
        auth()->logout();
        $this->post(route('signing.consent', $t));
        $this->mock(WebhookDispatcher::class)->shouldReceive('envelope')->andThrow(new \RuntimeException('processo encerrado'));
        // Para Ana, a assinatura valeu (SigningPageTest); Bruno ainda não foi chamado.
        $this->post(route('signing.finish', $t))->assertRedirect(route('signing.show', $t))->assertSessionHasNoErrors();
        $this->assertSame('signed', $env->recipients()->where('name', 'Ana')->value('status'));
        $this->assertCount(0, $this->mailsTo('bruno@teste.test'));

        $this->app->forgetInstance(WebhookDispatcher::class);
        $this->app->bind(WebhookDispatcher::class, fn () => new WebhookDispatcher);
        $this->artisan('envelopes:process-schedules')->assertSuccessful();
        $this->assertCount(1, $this->mailsTo('bruno@teste.test'));
        $this->assertSame('sign', $this->pageState($this->tokenFrom($this->mailsTo('bruno@teste.test')[0])));
    }

    /** O processo cai no meio dos convites: quem ficou sem o dele recebe pela rotina, pelo Reenviar ou pelo Lembrar. */
    #[TestWith(['rotina'])]
    #[TestWith(['reenviar'])]
    #[TestWith(['lembrar'])]
    public function test_who_was_left_without_the_invite_is_called(string $how): void
    {
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test'), $this->person('Bruno', 'bruno@teste.test')]);
        $bruno = $env->recipients()->where('name', 'Bruno')->sole();
        $bruno->forceFill(['status' => 'created', 'sent_at' => null, 'token_hash' => null])->save();
        Mail::fake();
        $this->travel(10)->minutes();

        match ($how) {
            'rotina' => $this->artisan('envelopes:process-schedules')->assertSuccessful(),
            'reenviar' => $this->post(route('envelopes.resend', $env))->assertSessionHas('success'),
            'lembrar' => $this->post(route('envelopes.recipients.remind', [$env, $bruno]))->assertSessionHas('success'),
        };
        $this->assertCount(1, $this->mailsTo('bruno@teste.test'));
        $this->assertSame('sign', $this->pageState($this->tokenFrom($this->mailsTo('bruno@teste.test')[0])));
        // Quem já tinha recebido só recebe de novo no Reenviar.
        $this->assertCount($how === 'reenviar' ? 1 : 0, $this->mailsTo('ana@teste.test'));
    }

    public function test_resending_when_everyone_signed_says_that_the_document_is_on_its_way(): void
    {
        $env = $this->sent(User::factory()->create(), [$this->person('Ana', 'ana@teste.test')]);
        $env->recipients()->update(['status' => 'signed', 'signed_at' => now()]);
        $this->post(route('envelopes.resend', $env))->assertSessionHas('error', 'Todos já assinaram. O documento final está sendo montado e chega em instantes.')->assertSessionMissing('success');
    }

    // ---------------------------------------------------------------- limite do mês e textos

    public function test_the_month_turns_at_midnight_of_brasilia_and_the_limit_is_checked_inside_the_send(): void
    {
        $sender = User::factory()->create();
        $this->travelTo(Carbon::parse('2027-01-31 22:30', 'America/Sao_Paulo'));
        $this->sent($sender, [$this->person('Ana', 'ana@teste.test')]);
        $this->assertSame(1, EnvelopeQuota::sentThisMonth($sender->account_id));
        $this->travelTo(Carbon::parse('2027-02-01 00:05', 'America/Sao_Paulo'));
        $this->assertSame(0, EnvelopeQuota::sentThisMonth($sender->account_id));

        // Dois envios com um só no saldo: o segundo já tinha passado na primeira conferência quando o outro terminou.
        $account = Account::findOrFail($sender->account_id);
        $account->forceFill(['custom_limits' => ['max_envelopes_month' => 1]])->save();
        $second = $this->draft($sender);
        $this->put(route('envelopes.update', $second), ['subject' => 'Segundo', 'recipients' => [$this->person('Bia', 'bia@teste.test')]])->assertSessionHasNoErrors();
        $proofs = app(ProofPackage::class);
        $between = fn () => $this->sent($sender, [$this->person('Ana', 'ana2@teste.test')]);
        $this->partialMock(ProofPackage::class)->shouldReceive('keepOriginal')->twice()->andReturnUsing(function (Envelope $e) use ($proofs, &$between) {
            [$run, $between] = [$between, null];
            $run && $run();

            return $proofs->keepOriginal($e);
        });
        $this->assertRefused('Limite de 1 envelopes por mês', fn () => app(EnvelopeService::class)->send($second->fresh()));
        $this->assertSame('created', $second->fresh()->status);
    }

    public function test_a_document_that_could_not_be_saved_leaves_no_file_and_no_technical_message(): void
    {
        $env = $this->draft(User::factory()->create());
        config(['app.debug' => false]); // como na produção
        $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf(str_repeat('Contrato de prestação de serviços ', 12).'.pdf')]])->assertOk();
        $this->assertLessThanOrEqual(204, mb_strlen($env->documents()->latest('id')->value('name')), 'o nome longo é cortado');

        $files = Storage::disk('local')->allFiles();
        Document::creating(fn () => throw new QueryException('pgsql', 'insert into documents', [], new \RuntimeException('SQLSTATE[08006] servidor-interno')));
        $message = (string) $this->postJson(route('documents.store', $env), ['files' => [$this->fixturePdf()]])->assertServerError()->json('message');
        $this->assertSame($files, Storage::disk('local')->allFiles());
        $this->assertStringNotContainsString('SQLSTATE', $message);
        $this->assertStringNotContainsString('servidor-interno', $message);
    }

    public function test_two_people_with_the_same_email_know_which_link_is_theirs(): void
    {
        $this->sent(User::factory()->create(), [$this->person('Sócio Um', 'contato@empresa.test'), $this->person('Sócia Dois', 'contato@empresa.test'), $this->person('Ana', 'ana@teste.test')]);
        $to = fn ($m) => collect($m->details)->firstWhere('label', 'Para')['value'] ?? null;
        $this->assertSame(['Sócio Um', 'Sócia Dois'], $this->mailsTo('contato@empresa.test')->map($to)->all());
        $this->assertNull($to($this->mailsTo('ana@teste.test')[0]));
        // A página de cada link também diz de quem ele é.
        $shared = fn ($m) => $this->get(route('signing.show', $this->tokenFrom($m)))->viewData('page')['props']['recipient']['shared'];
        $this->assertSame([true, true, false], [...$this->mailsTo('contato@empresa.test')->map($shared), $shared($this->mailsTo('ana@teste.test')[0])]);
    }

    public function test_an_envelope_only_with_copies_does_not_say_that_everyone_signed(): void
    {
        $sender = User::factory()->create();
        $this->sent($sender, [$this->person('Caio', 'caio@teste.test', null, ['type' => 'cc', 'auth_method' => null, 'auth_methods' => null, 'require_tax_id' => null])]);
        foreach (['caio@teste.test', $sender->email] as $to) {
            $m = $this->mailsTo($to)->last();
            $this->assertDoesNotMatchRegularExpression('/assina(do|ram|tura)/u', implode(' ', $m->lines).' '.$m->lead);
        }
        $this->assertFalse($this->get(route('signing.show', $this->tokenFrom($this->mailsTo('caio@teste.test')->last())))->viewData('page')['props']['envelope']['has_signers']);
        $bell = NotificationCatalog::present(UserNotification::where('type', 'envelope.completed')->sole());
        $this->assertSame('O documento já pode ser baixado.', $bell['body']);
        // Pelo celular, a mesma mensagem serve aos dois casos e diz até quando o link vale.
        foreach ([PlainTexts::default('envelope_completed'), SmsActions::ACTIONS['envelope_completed']['default']] as $text) {
            $this->assertDoesNotMatchRegularExpression('/assinad[oa]/u', $text);
            $this->assertStringContainsString('em até 30 dias', $text);
        }
    }

    /** Os textos mais longos que a tela aceita cabem na trilha (no PostgreSQL, a coluna de 255 letras recusava a ação). */
    public function test_the_longest_texts_fit_in_the_trail(): void
    {
        $sender = User::factory()->create(['name' => 'Fernanda Albuquerque de Oliveira']);
        $long = mb_substr(str_repeat('Associação dos Moradores do Condomínio Jardim das Acácias ', 4), 0, 150);
        $env = $this->draft($sender, 4, str_repeat('Anexo técnico do contrato ', 7).'.pdf');
        $this->sendFromScreen($env, [$this->person($long, 'administracao.financeira.juridico@condominio-jardim-das-acacias.com.br', null, ['sign_as' => ['service_provider', 'legal_representative', 'consenting_intervenor']]), $this->person('Bruno', 'bruno@teste.test')])->assertSessionHasNoErrors();
        $t = $this->tokenFrom($this->mailsTo('administracao.financeira.juridico@condominio-jardim-das-acacias.com.br')[0]);
        auth()->logout();
        $this->get(route('signing.show', $t))->assertOk();
        $reason = mb_substr(str_repeat('Não concordo com a cláusula de multa e peço a revisão do valor. ', 10), 0, 500);
        $this->post(route('signing.decline', $t), ['reason' => $reason])->assertRedirect(route('signing.show', $t));
        $this->assertStringContainsString($reason, AuditEvent::where('envelope_id', $env->id)->where('action', 'declined')->value('description'));
    }
}
