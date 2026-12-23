<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\Integration;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Billing\BillingService;
use App\Services\Notifications\NotificationCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BillsWithAsaas;
use Tests\Concerns\SendsEnvelopes;
use Tests\TestCase;

/**
 * Conta sem plano em dia (cobrança vencida, plano cancelado que acabou, fim dos dias grátis e do teste): só o envio para. As
 * pessoas entram, veem e baixam tudo, no site, na API e nos apps, e quem já recebeu um envelope termina de assinar.
 */
class AccountPausedTest extends TestCase
{
    use BillsWithAsaas, SendsEnvelopes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->billing();
    }

    /** Como cada rotina deixa a conta. @return array<string, \Closure(Account): void> */
    protected static function reasons(): array
    {
        return [
            'atraso' => function (Account $a) {
                $at = now()->startOfSecond();
                $a->update(['status' => 'suspended', 'suspended_at' => $at, 'settings' => [BillingService::SUSPENSION_MARK => $at->toIso8601String()]]);
            },
            'cancelado' => fn (Account $a) => $a->suspendAwaitingPlan('canceled'),
            'gratuito' => fn (Account $a) => $a->suspendAwaitingPlan('free'),
            'teste' => fn (Account $a) => $a->suspendAwaitingPlan('trial'),
        ];
    }

    public function test_only_the_sending_stops_whatever_the_reason(): void
    {
        foreach (self::reasons() as $reason => $pause) {
            $admin = $this->customer('Team', ['custom_limits' => ['max_envelopes_month' => 50]]);
            $sender = User::factory()->role('sender')->create(['account_id' => $admin->account_id, 'phone_verified_at' => now()]);
            // Em ordem: a Ana assina primeiro, e o Bruno só é chamado depois.
            $env = $this->sent($sender, [$this->person('Ana', "ana-{$reason}@teste.test"), $this->person('Bruno', "bruno-{$reason}@teste.test", extra: ['routing_order' => 2])], ['signing_order_enabled' => true]);
            [$api, $device] = [ApiToken::issue($admin, 'ERP')[1], ApiToken::issue($sender, 'iPhone', 'device')[1]];
            $pause($admin->account->fresh());
            $message = $admin->account->fresh()->pausedMessage();
            $this->assertStringContainsString($reason === 'atraso' ? 'cobrança vencida' : 'contratar um plano', $message);

            // Entram, veem e baixam.
            foreach ([$admin, $sender] as $user) {
                $this->actingAs($user->fresh())->get(route('home'))->assertOk();
                $this->get(route('envelopes.show', $env))->assertOk();
                $this->get(route('documents.show', [$env, $env->documents->first()]))->assertOk();
            }
            $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertOk();

            // O rascunho se faz; o envio é recusado com o motivo.
            $draft = $this->draft($sender->fresh());
            $this->sendFromScreen($draft, [$this->person('Caio', 'caio@teste.test')])->assertSessionHasErrors(['envelope' => $message]);
            $this->assertSame('created', $draft->fresh()->status);

            $body = ['subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'recipients' => [['name' => 'Caio', 'email' => 'caio@teste.test', 'auth_method' => 'link']]];
            auth()->logout();
            $this->getJson('/api/v1/envelopes', ['Authorization' => 'Bearer '.$api])->assertOk()->assertJsonCount(2, 'data');
            $this->post('/api/v1/envelopes', $body + ['send' => true], ['Authorization' => 'Bearer '.$api, 'Accept' => 'application/json'])->assertUnprocessable()->assertJsonPath('errors.envelope.0', $message);
            $this->getJson('/api/app/envelopes', ['Authorization' => 'Bearer '.$device])->assertOk();
            $this->post('/api/app/envelopes', $body, ['Authorization' => 'Bearer '.$device, 'Accept' => 'application/json'])->assertUnprocessable()
                ->assertJsonPath('errors.envelope.0', 'A conta não pode enviar envelopes no momento. Fale com o administrador da conta.');
            $this->assertSame(1, Envelope::withoutGlobalScopes()->where('account_id', $admin->account_id)->whereNotNull('sent_at')->count());

            // Quem já recebeu assina, e a pessoa seguinte ainda é chamada.
            $this->signAs($this->tokenFrom($this->mailsTo("ana-{$reason}@teste.test")->last()));
            $this->assertCount(1, $this->mailsTo("bruno-{$reason}@teste.test"), $reason);
        }
    }

    public function test_an_account_suspended_by_the_team_stays_closed(): void
    {
        $admin = $this->customer('Team');
        $token = ApiToken::issue($admin, 'ERP')[1];
        $admin->account->setStatusByTeam(false);

        $this->getJson('/api/v1/envelopes', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_email_goes_out_three_days_before_and_when_the_sending_stops(): void
    {
        config(['services.asaas.overdue_days' => 15]);
        $admin = $this->customer();
        $this->contract($admin, 'Team', 'boleto');
        $this->nextDay(34); // a mensalidade vence em 25/01/2027
        $fee = Payment::where('account_id', $admin->account_id)->whereDate('due_date', '2027-01-25')->sole();
        $mails = fn () => $this->mailsTo($admin->email)->pluck('mailSubject')->filter(fn ($s) => str_contains($s, 'enviando') || str_contains($s, 'parados'))->values()->all();
        $on = function (string $day) use ($admin): string {
            while (now()->toDateString() < $day) {
                $this->nextDay();
            }

            return $admin->account->fresh()->status;
        };

        $this->assertSame(['active', []], [$on('2027-02-06'), $mails()]);
        $this->assertSame(['active', ['Pague até 09/02/2027 para continuar enviando no ODSign']], [$on('2027-02-07'), $mails()]);
        $props = $this->actingAs($admin->fresh())->get(route('settings.plan'))->viewData('page')['props'];
        $this->assertSame(['2027-02-09', false], [$props['overdue']['last_day'], $props['overdue']['paused']]);
        $this->assertSame('active', $on('2027-02-09'), 'o 15º dia ainda vale inteiro');
        $this->assertCount(1, $mails());
        $this->assertSame(['suspended', ['Pague até 09/02/2027 para continuar enviando no ODSign', 'Os envios da sua conta no ODSign estão parados']], [$on('2027-02-10'), $mails()]);
        $bodies = UserNotification::where('user_id', $admin->id)->where('type', 'billing.payment_overdue')->orderBy('id')->get()->map(fn ($n) => NotificationCatalog::present($n)['body'])->all();
        $this->assertSame([
            'Pague para continuar enviando: depois de alguns dias em atraso, o envio de envelopes para.',
            'Pague até 09/02/2027: no dia seguinte, o envio de envelopes para. Os documentos continuam disponíveis.',
            'O envio de envelopes está parado e volta assim que ela for paga. Os documentos continuam disponíveis.',
        ], $bodies);

        // O administrador entra e paga pela página: volta a enviar na hora.
        $this->actingAs($admin->fresh())->get(route('settings.plan'))->assertInertia(fn ($p) => $p->where('overdue.paused', true)->where('overdue.invoice_url', $fee->fresh()->invoice_url));
        $this->asaas->pay($fee->asaas_payment_id);
        $this->deliver();
        $this->assertSame(['active', 40], [$admin->account->fresh()->status, $admin->account->fresh()->limit('max_envelopes_month')]);
    }

    public function test_an_old_debt_is_warned_first_when_the_rule_starts(): void
    {
        // A primeira rotina depois da atualização, com cobranças vencidas há meses e nenhum aviso: ninguém para sem ele.
        Mail::fake();
        $admin = $this->customer('Team');
        foreach (['2026-10-01', '2026-11-01'] as $due) {
            Payment::create(['account_id' => $admin->account_id, 'value' => 80, 'due_date' => $due, 'status' => 'overdue', 'description' => 'Consultoria']);
        }
        $this->assertSame('2026-12-25', BillingService::lastDayToPay(Payment::first()));
        $this->nextDay();
        $this->assertSame(['active', '2026-12-25'], [$admin->account->fresh()->status, BillingService::lastDayToPay(Payment::first())]);
        $this->assertCount(1, $this->mailsTo($admin->email), 'um e-mail só para as duas');
        $this->nextDay(2);
        $this->assertSame('active', $admin->account->fresh()->status);
        $this->nextDay();
        $this->assertSame('suspended', $admin->account->fresh()->status);
        $this->assertCount(2, $this->mailsTo($admin->email));
    }

    public function test_the_days_saved_before_go_up_to_fifteen(): void
    {
        $migration = require database_path('migrations/2026_12_24_100002_raise_overdue_days_to_fifteen.php');
        foreach ([7 => 15, 0 => 0, 30 => 30] as $before => $after) {
            Integration::query()->delete();
            Integration::create(['type' => 'asaas', 'active' => true, 'credentials' => ['api_key' => 'chave', 'overdue_days' => $before]]);
            $migration->up();
            $this->assertEquals(['api_key' => 'chave', 'overdue_days' => $after], Integration::sole()->credentials);
        }
        // O que foi guardado com outra chave não abre: fica como está.
        DB::table('integrations')->update(['credentials' => $other = 'x'.Crypt::encryptString('{}')]);
        $migration->up();
        $this->assertSame($other, DB::table('integrations')->value('credentials'));
        Carbon::setTestNow();
    }
}
