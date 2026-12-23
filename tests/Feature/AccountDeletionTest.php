<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Erasure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Excluir a conta no Superadmin: o envelope em curso é anulado antes, e quem ia assinar recebe o aviso de sempre. */
class AccountDeletionTest extends TestCase
{
    use RunsTheQueue, SendsEnvelopes;

    /** Um envelope com a Ana na vez e o Caio só depois, e outro já concluído. @return array{0: User, 1: Envelope} */
    protected function account(): array
    {
        $sender = User::factory()->create();
        $env = $this->sent($sender, [$this->person('Ana', 'ana@teste.test'), $this->person('Caio', 'caio@teste.test', extra: ['routing_order' => 2])], ['signing_order_enabled' => true, 'subject' => 'Contrato em curso']);
        $done = $this->sent($sender, [$this->person('Bia', 'bia@teste.test')], ['subject' => 'Já concluído']);
        $done->forceFill(['status' => 'completed'])->save();

        return [$sender, $env];
    }

    /** @return list<string> assuntos dos avisos de anulação para a pessoa */
    protected function voided(string $email): array
    {
        return $this->mailsTo($email)->filter(fn (EnvelopeNotification $m) => str_starts_with($m->mailSubject, 'Anulado:'))->map(fn (EnvelopeNotification $m) => $m->mailSubject)->values()->all();
    }

    public function test_who_was_about_to_sign_is_told_and_nobody_else(): void
    {
        [$sender] = $this->account();
        $this->useQueue();
        Webhook::create(['account_id' => $sender->account_id, 'url' => 'https://cliente.test/x', 'events' => Webhook::EVENTS, 'secret' => 'x', 'active' => true]);
        Http::fake(['cliente.test/*' => Http::response('ok')]);

        $this->actingAs(User::factory()->superadmin()->create())->delete(route('superadmin.accounts.destroy', $sender->account))->assertSessionHas('success');
        $this->work();

        $this->assertSame([['Anulado: Contrato em curso'], [], []], [$this->voided('ana@teste.test'), $this->voided('caio@teste.test'), $this->voided('bia@teste.test')], 'o Caio ainda não tinha recebido nada, e o da Bia já tinha terminado');
        $this->assertStringContainsString(Erasure::ACCOUNT_CLOSED, json_encode($this->mailsTo('ana@teste.test')->last()->messages, JSON_UNESCAPED_UNICODE));
        $this->assertSame([0, 0], [Envelope::withoutGlobalScopes()->count(), DB::table('failed_jobs')->count()]);
        $this->assertModelMissing($sender->account);
    }

    public function test_when_the_deletion_fails_no_envelope_is_voided(): void
    {
        [$sender, $env] = $this->account();
        Account::deleting(fn () => throw new RuntimeException('falha simulada'));
        $this->actingAs(User::factory()->superadmin()->create())->delete(route('superadmin.accounts.destroy', $sender->account))->assertSessionHas('error');
        $this->assertSame('sent', $env->fresh()->status);
    }
}
