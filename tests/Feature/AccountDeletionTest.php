<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\ErasedPayment;
use App\Models\Payment;
use App\Models\User;
use App\Models\Webhook;
use App\Services\Erasure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\RunsTheQueue;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/** Excluir a conta no Superadmin: o envelope em curso é anulado antes, e do que ela pagou fica só o que a lei pede. */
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

    /** Do que a conta pagou ficam o valor, a data e o CPF ou CNPJ, por 5 anos, e mais nada. */
    public function test_only_what_was_paid_stays_and_for_five_years(): void
    {
        Carbon::setTestNow('2026-12-23 15:00:00');
        $account = Account::factory()->create(['name' => 'Padaria Aurora', 'document' => '11.222.333/0001-81']);
        $pay = fn (array $data) => Payment::create($data + ['account_id' => $account->id, 'value' => 29.9, 'due_date' => '2026-11-22', 'description' => 'Plano Team', 'status' => 'received']);
        $pay(['paid_at' => '2026-11-23 01:30:00']); // 22/11, às 22h30 de Brasília
        $pay(['value' => 80, 'paid_at' => null, 'due_date' => '2022-01-10']);
        $pay(['paid_at' => '2021-12-01 12:00:00']); // há mais de 5 anos
        foreach (['pending', 'overdue', 'canceled', 'refunded'] as $status) {
            $pay(['status' => $status]);
        }

        app(Erasure::class)->account($account);
        $kept = fn () => ErasedPayment::orderBy('id')->get()->map(fn (ErasedPayment $p) => [(float) $p->value, $p->paid_on->toDateString(), $p->payer_document])->all();
        $this->assertSame([[29.9, '2026-11-22', '11222333000181'], [80.0, '2022-01-10', '11222333000181']], $kept());
        $this->assertSame(['id', 'value', 'paid_on', 'payer_document'], Schema::getColumnListing('erased_payments'), 'nada que diga quem é a conta');
        $this->assertSame(0, Payment::count());

        Carbon::setTestNow('2027-01-11 15:00:00');
        $this->artisan('model:prune', ['--model' => [ErasedPayment::class]]);
        $this->assertSame([[29.9, '2026-11-22', '11222333000181']], $kept());
        Carbon::setTestNow();
    }

    public function test_when_the_deletion_fails_no_envelope_is_voided(): void
    {
        [$sender, $env] = $this->account();
        Account::deleting(fn () => throw new RuntimeException('falha simulada'));
        $this->actingAs(User::factory()->superadmin()->create())->delete(route('superadmin.accounts.destroy', $sender->account))->assertSessionHas('error');
        $this->assertSame('sent', $env->fresh()->status);
    }
}
