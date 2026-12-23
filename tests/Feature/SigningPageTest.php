<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\SigningService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\SendsEnvelopes;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/** Regras da página de assinatura no servidor (as da tela ficam em tests/Browser). */
class SigningPageTest extends TestCase
{
    use SendsEnvelopes, TestPlans;

    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $account = Account::create(['name' => 'Empresa de Teste', 'plan_id' => $this->testPlans()['Business']->id, 'status' => 'active']);
        $this->sender = User::factory()->create(['account_id' => $account->id, 'role' => 'admin', 'name' => 'Rita Remetente', 'email' => 'rita@example.com']);
    }

    /**
     * Envelope enviado, com o link de cada pessoa na ordem, e ninguém logado.
     *
     * @return array{0: Envelope, 1: list<string>}
     */
    protected function envelope(array ...$people): array
    {
        $env = $this->sent($this->sender, $people);
        auth()->logout();

        return [$env, $env->recipients->sortBy('id')->map(fn (Recipient $r) => $r->shareToken())->values()->all()];
    }

    /** @return list<string> ações da trilha, na ordem */
    protected function trail(Envelope $env): array
    {
        return $env->auditEvents()->orderBy('id')->pluck('action')->all();
    }

    public function test_signing_or_declining_again_shows_what_is_already_registered(): void
    {
        [$env, [$ana, $beto]] = $this->envelope($this->person('Ana', 'ana@example.com'), $this->person('Beto', 'beto@example.com'));
        $this->post(route('signing.consent', $ana));
        // A resposta da primeira vez se perdeu: a página manda de novo e recebe a situação, sem erro.
        foreach ([1, 2] as $_) {
            $this->post(route('signing.finish', $ana))->assertRedirect(route('signing.show', $ana))->assertSessionHasNoErrors();
        }
        foreach ([1, 2] as $_) {
            $this->post(route('signing.decline', $beto), ['reason' => 'Não concordo.'])->assertRedirect(route('signing.show', $beto))->assertSessionHasNoErrors();
        }
        $this->assertSame(['signed' => 1, 'declined' => 1], array_intersect_key(array_count_values($this->trail($env)), ['signed' => 0, 'declined' => 0]));
    }

    /** A recusa encerra o envelope de todos: só de quem assina, aprova ou testemunha. */
    public function test_who_only_views_or_gets_a_copy_cannot_decline(): void
    {
        [$env, [$viewer, $copy, $approver]] = $this->envelope(
            $this->person('Vera', 'vera@example.com', extra: ['type' => 'viewer']), $this->person('Caio', 'caio@example.com', extra: ['type' => 'cc']),
            $this->person('Ana', 'ana@example.com', extra: ['sign_as' => ['approve']]),
        );
        foreach ([$viewer, $copy] as $token) {
            $this->post(route('signing.decline', $token), ['reason' => 'Não concordo.'])->assertSessionHasErrors('reason');
        }
        $this->assertSame([true, 0, []], [$env->fresh()->isInProgress(), $env->recipients()->where('status', 'declined')->count(), array_values(array_intersect($this->trail($env), ['declined']))]);

        $this->post(route('signing.decline', $approver), ['reason' => 'Não concordo.'])->assertSessionHasNoErrors();
        $this->assertSame('declined', $env->fresh()->status);
    }

    public function test_the_signature_stands_when_only_what_comes_after_it_fails(): void
    {
        [$env, [$ana]] = $this->envelope($this->person('Ana', 'ana@example.com'), $this->person('Beto', 'beto@example.com'));
        $this->post(route('signing.consent', $ana));
        $this->mock(EnvelopeAlerts::class)->shouldReceive('signed')->andThrow(new RuntimeException('sino fora do ar'));

        $this->post(route('signing.finish', $ana))->assertRedirect(route('signing.show', $ana))->assertSessionHasNoErrors();
        $this->assertSame('signed', $env->recipients()->orderBy('id')->first()->status);
    }

    public function test_a_number_field_accepts_the_brazilian_format(): void
    {
        [$env, [$ana]] = $this->envelope($this->person('Ana', 'ana@example.com'));
        $field = $env->fields()->create(['document_id' => $env->documents()->value('id'), 'recipient_id' => $env->recipients()->value('id'), 'type' => 'number', 'page' => 1, 'x' => 60, 'y' => 300, 'width' => 90, 'height' => 20, 'required' => true, 'validation' => 'none']);
        $save = fn (string $value) => $this->putJson(route('signing.field', [$ana, $field]), ['value' => $value]);

        foreach (['1.234,56', '12.345.678', '1234,56', '1234.56', '-1.234,5', '42'] as $value) {
            $save($value)->assertOk()->assertJson(['value' => $value]);
        }
        foreach (['doze', '1.23.4', '1,234.56', 'R$ 10,00'] as $value) {
            $save($value)->assertStatus(422)->assertJsonPath('errors.value.0', 'Digite só o número, como 1234,56.');
        }
        $this->assertSame('42', $field->fresh()->value, 'o valor recusado não troca o guardado');
    }

    public function test_the_term_is_not_accepted_after_the_document_is_over(): void
    {
        [$env, [$ana, $beto]] = $this->envelope($this->person('Ana', 'ana@example.com'), $this->person('Beto', 'beto@example.com'));
        $this->get(route('signing.show', $ana))->assertOk();
        $this->post(route('signing.decline', $beto), ['reason' => 'Não concordo.']);

        $this->from(route('signing.show', $ana))->post(route('signing.consent', $ana))->assertRedirect(route('signing.show', $ana))->assertSessionHasErrors('envelope');
        $this->assertNotContains('consented', $this->trail($env));
        $this->assertNull($env->recipients()->orderBy('id')->first()->consent_at);
    }

    /** Outro aparelho, com a página aberta antes: o que ele tinha a caminho não entra depois que a pessoa assinou. */
    public function test_nothing_typed_elsewhere_changes_after_the_signature(): void
    {
        [$env, [$ana]] = $this->envelope($this->person('Ana', 'ana@example.com', null, ['require_tax_id' => true]), $this->person('Beto', 'beto@example.com'));
        $r = $env->recipients()->orderBy('id')->first();
        $field = $env->fields()->create(['document_id' => $env->documents()->value('id'), 'recipient_id' => $r->id, 'type' => 'text', 'page' => 1, 'x' => 60, 'y' => 300, 'width' => 90, 'height' => 20, 'required' => false, 'validation' => 'none', 'value' => 'antes']);
        $this->post(route('signing.consent', $ana));
        $this->postJson(route('signing.tax-id', $ana), ['tax_id' => '529.982.247-25'])->assertOk();
        $other = Recipient::with('envelope')->find($r->id);
        $this->post(route('signing.finish', $ana))->assertSessionHasNoErrors();

        $signing = app(SigningService::class);
        foreach ([fn () => $signing->saveTaxId($other, '111.444.777-35'), fn () => $signing->saveField($other, $field, 'depois')] as $late) {
            $this->assertThrows($late, ValidationException::class, 'Este documento não está disponível para assinatura.');
            $other->forceFill(['status' => 'delivered', 'tax_id' => null])->syncOriginal();
        }
        $this->assertSame(['52998224725', 'antes'], [$r->fresh()->tax_id, $field->fresh()->value]);
    }

    /** O envelope é travado antes da pessoa em toda parte: abrir o link enquanto ele é anulado não trava nem muda nada. */
    public function test_opening_locks_the_envelope_first_and_changes_nothing_in_one_voided_meanwhile(): void
    {
        [$env] = $this->envelope($this->person('Ana', 'ana@example.com'));
        $open = function () use ($env): array {
            $r = Recipient::with('envelope')->where('envelope_id', $env->id)->sole();
            $tables = [];
            DB::listen(function ($q) use (&$tables) {
                preg_match('/^(?:select "status"|update).*?"(envelopes|recipients)"/', $q->sql, $m) && $tables[] = $m[1];
            });
            app(SigningService::class)->open($r);

            return [$tables, $r->fresh()->status];
        };
        $stale = Recipient::with('envelope')->where('envelope_id', $env->id)->sole();
        $env->update(['status' => 'voided']);
        app(SigningService::class)->open($stale);
        $this->assertSame(['sent', 'voided'], [$stale->fresh()->status, $env->fresh()->status]);
        $this->assertNotContains('opened', $this->trail($env));

        $env->update(['status' => 'sent']);
        $this->assertSame([['envelopes', 'recipients', 'envelopes'], 'delivered'], $open());
    }
}
