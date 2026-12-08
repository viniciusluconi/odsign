<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Support\SupportMcp;
use App\Services\Support\SupportTools;
use App\Support\Tenant;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Servidor MCP do atendimento: nasce desligado, age só como a pessoa do e-mail confirmado e respeita o aviso do Acordo. */
class SupportMcpTest extends TestCase
{
    protected const TOKEN = 'token-do-atendimento';

    protected function turnOn(?string $envelopesFrom = '2020-01-01'): void
    {
        Integration::updateOrCreate(['type' => SupportMcp::TYPE], ['active' => true, 'credentials' => ['token_hash' => hash('sha256', self::TOKEN), 'envelopes_from' => $envelopesFrom]]);
    }

    /** @param  array<string, mixed>  $params */
    protected function rpc(string $method, array $params = [], string $token = self::TOKEN): TestResponse
    {
        return $this->withToken($token)->postJson('/api/mcp/atendimento', ['jsonrpc' => '2.0', 'id' => 'um', 'method' => $method, 'params' => $params]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{error: bool, text: string}
     */
    protected function tool(string $name, array $arguments): array
    {
        $result = $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments])->assertOk()->json('result');

        return ['error' => $result['isError'], 'text' => $result['content'][0]['text']];
    }

    protected function sentEnvelope(User $sender, string $subject = 'Contrato de locação'): Envelope
    {
        $this->actingAs($sender)->post(route('envelopes.store'))->assertRedirect();
        $envelope = Envelope::where('sender_id', $sender->id)->latest()->first();
        $this->postJson(route('documents.store', $envelope), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $envelope), ['subject' => $subject, 'recipients' => [['type' => 'signer', 'name' => 'Maria', 'email' => 'maria@teste.test', 'routing_order' => 1]]])->assertSessionHasNoErrors();
        $envelope->refresh()->load(['documents', 'recipients']);
        $this->syncFields($envelope, $envelope->recipients->map(fn (Recipient $r) => ['document_id' => $envelope->documents[0]->id, 'recipient_id' => $r->id, 'type' => 'signature', 'page' => 1, 'x' => 72, 'y' => 560, 'width' => 140, 'height' => 44])->all());
        $this->post(route('envelopes.send', $envelope))->assertRedirect();
        auth()->logout();
        Tenant::clear();

        return $envelope->fresh();
    }

    public function test_it_does_not_exist_until_turned_on_and_needs_the_token(): void
    {
        $this->rpc('tools/list')->assertNotFound();
        $this->turnOn();
        $this->rpc('tools/list', token: 'outro')->assertUnauthorized();
        $this->rpc('tools/list')->assertOk()->assertJsonCount(5, 'result.tools');
    }

    public function test_it_speaks_the_protocol(): void
    {
        $this->turnOn();
        $this->rpc('initialize', ['protocolVersion' => '2025-06-18'])->assertOk()->assertJsonPath('result.protocolVersion', '2025-06-18')->assertJsonPath('id', 'um');
        $this->withToken(self::TOKEN)->postJson('/api/mcp/atendimento', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->rpc('server/discover')->assertOk()->assertJsonPath('error.code', -32601);
        $this->rpc('tools/call', ['name' => 'excluir_envelope', 'arguments' => []])->assertOk()->assertJsonPath('error.code', -32602);
        $readOnly = collect(SupportTools::definitions())->mapWithKeys(fn ($t) => [$t['name'] => $t['annotations']['readOnlyHint']]);
        $this->assertSame(['reenviar_convite', 'reprocessar_prova'], $readOnly->reject(fn ($v) => $v)->keys()->all());
    }

    public function test_the_account_summary_shows_payments_only_to_administrators(): void
    {
        $this->turnOn(null);
        $admin = User::factory()->create();
        $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);

        $summary = json_decode($this->tool('resumo_da_conta', ['email' => strtoupper($admin->email)])['text'], true);
        $this->assertSame($admin->account->name, $summary['conta']['nome']);
        $this->assertSame([], $summary['conta']['ultimas_cobrancas']);
        $this->assertSame('só o administrador da conta vê', json_decode($this->tool('resumo_da_conta', ['email' => $sender->email])['text'], true)['conta']['ultimas_cobrancas']);
    }

    public function test_unknown_superadmin_and_two_factor_people_are_refused(): void
    {
        $this->turnOn();
        $twoFactor = User::factory()->create();
        $twoFactor->forceFill(['two_factor_confirmed_at' => now()])->save();

        foreach (['ninguem@teste.test', '', User::factory()->superadmin()->create()->email, $twoFactor->email] as $email) {
            $this->assertTrue($this->tool('resumo_da_conta', ['email' => $email])['error']);
        }
        $this->assertTrue($this->tool('resumo_da_conta', ['email' => ['a' => 'b']])['error']);
    }

    public function test_envelopes_stay_closed_until_the_end_of_the_notice(): void
    {
        $sender = User::factory()->create();
        $envelope = $this->sentEnvelope($sender);

        foreach ([null, now()->addDays(2)->toDateString()] as $from) {
            $this->turnOn($from);
            foreach (SupportTools::ENVELOPE_TOOLS as $name) {
                $result = $this->tool($name, ['email' => $sender->email, 'envelope_id' => $envelope->id, 'tipo' => 'seal']);
                $this->assertTrue($result['error']);
                $this->assertStringNotContainsString('Contrato', $result['text']);
            }
        }
    }

    public function test_a_person_sees_only_what_the_app_shows_them(): void
    {
        $this->turnOn();
        $admin = User::factory()->create();
        $envelope = $this->sentEnvelope($admin);
        $colleague = User::factory()->role('sender')->create(['account_id' => $admin->account_id]);
        $stranger = User::factory()->create();

        $this->assertStringContainsString($envelope->id, $this->tool('buscar_envelopes', ['email' => $admin->email, 'busca' => 'locação'])['text']);
        $this->assertStringContainsString('maria@teste.test', $this->tool('ver_envelope', ['email' => $admin->email, 'envelope_id' => $envelope->id])['text']);
        foreach ([$colleague, $stranger] as $person) {
            $this->assertSame('{"envelopes":[]}', $this->tool('buscar_envelopes', ['email' => $person->email])['text']);
            $this->assertTrue($this->tool('ver_envelope', ['email' => $person->email, 'envelope_id' => $envelope->id])['error']);
            $this->assertTrue($this->tool('reenviar_convite', ['email' => $person->email, 'envelope_id' => $envelope->id])['error']);
        }
        $this->assertNull(Tenant::id());
    }

    public function test_resending_invites_once_and_then_waits(): void
    {
        $this->turnOn();
        $sender = User::factory()->create();
        $envelope = $this->sentEnvelope($sender);
        $viewer = User::factory()->role('viewer')->create(['account_id' => $sender->account_id]);
        $invitations = fn () => Mail::queued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo('maria@teste.test'))->count();
        $before = $invitations();

        $this->assertTrue($this->tool('reenviar_convite', ['email' => $viewer->email, 'envelope_id' => $envelope->id])['error']);
        $this->assertSame($before, $invitations());
        $this->assertFalse($this->tool('reenviar_convite', ['email' => $sender->email, 'envelope_id' => $envelope->id])['error']);
        $this->assertSame($before + 1, $invitations());
        $this->assertTrue($this->tool('reenviar_convite', ['email' => $sender->email, 'envelope_id' => $envelope->id])['error']);
        $this->assertSame($before + 1, $invitations());
        $this->assertDatabaseHas('audit_events', ['envelope_id' => $envelope->id, 'action' => 'resent', 'user_id' => $sender->id, 'source' => 'api']);
    }

    public function test_a_suspended_account_gets_the_reason_but_no_envelopes(): void
    {
        $this->turnOn();
        $user = User::factory()->create();
        $user->account->update(['status' => 'suspended']);

        $this->assertStringContainsString('Suspensa', $this->tool('resumo_da_conta', ['email' => $user->email])['text']);
        $this->assertTrue($this->tool('buscar_envelopes', ['email' => $user->email])['error']);
    }

    public function test_the_command_configures_the_server(): void
    {
        $this->artisan('support:mcp --on')->assertFailed();
        $this->artisan('support:mcp --envelopes-from=2027-02-30')->assertFailed();
        $this->artisan('support:mcp', ['--on' => true, '--token-hash' => hash('sha256', self::TOKEN)])->assertSuccessful();
        $this->assertTrue(SupportMcp::accepts(self::TOKEN));
        $this->assertFalse(SupportMcp::envelopesAllowed());
        $this->artisan('support:mcp', ['--envelopes-from' => now()->subDay()->toDateString()])->assertSuccessful();
        $this->assertTrue(SupportMcp::envelopesAllowed());
        $this->artisan('support:mcp --off')->assertSuccessful();
        $this->assertFalse(SupportMcp::accepts(self::TOKEN));
    }
}
