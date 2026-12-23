<?php

namespace Tests\Feature;

use App\Jobs\AnnounceCompletion;
use App\Jobs\CompleteEnvelope;
use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Auth\AppLogins;
use App\Services\Mobile\MobileEnvelopes;
use App\Services\Mobile\ReviewAccount;
use App\Services\SigningService;
use App\Support\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Conta de demonstração da revisão da App Store (`php artisan ios:review-account`): entra com senha e sem SMS, tem a
 * cortesia e os envelopes de exemplo das capturas, nenhum e-mail sai enquanto eles são criados e rodar de novo deixa
 * um documento aguardando a assinatura do revisor, sem trocar a senha nem mexer em usuário de verdade.
 */
class MobileReviewAccountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake()->except([CompleteEnvelope::class, AnnounceCompletion::class]); // a conclusão dos exemplos sai na hora
        Plan::factory()->create(['name' => 'Business', 'price' => 82.14, 'cycle' => 'monthly', 'max_envelopes_month' => 140]);
    }

    public function test_creates_the_demo_account_with_the_sample_envelopes_and_no_email(): void
    {
        $ip = request()->server('REMOTE_ADDR');
        $result = app(ReviewAccount::class)->ensure();

        $user = $result['user'];
        $this->assertTrue($result['created']);
        $this->assertSame(ReviewAccount::EMAIL, $user->email);
        $this->assertTrue(Hash::check($result['password'], $user->password));
        $this->assertSame('admin', $user->role);
        $this->assertNull($user->phone);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNull(AppLogins::refusal($user), 'o revisor entra no app só com a senha');

        $account = $user->account;
        $this->assertSame(ReviewAccount::ACCOUNT_NAME, $account->name);
        $this->assertTrue($account->settings[ReviewAccount::MARK]);
        $this->assertSame('Business', $account->plan->name);
        $this->assertTrue((bool) $account->subscription->courtesy);
        $this->assertTrue($account->freeExempt());
        $this->assertFalse($account->mustSubscribe());

        $envelopes = Envelope::envelopes()->where('account_id', $account->id)->get();
        $this->assertSame(6, $result['examples']);
        $this->assertTrue($result['task']);
        $this->assertCount(7, $envelopes);
        // Em curso: a proposta aberta e o contrato com uma assinatura (delivered); o do revisor ainda não aberto (sent).
        $this->assertSame(['completed' => 2, 'created' => 1, 'declined' => 1, 'delivered' => 2, 'sent' => 1],
            $envelopes->countBy('status')->sortKeys()->all());
        $this->assertFalse($envelopes->contains(fn (Envelope $e) => $e->reminder_enabled || $e->expire_enabled));

        $task = MobileEnvelopes::tasks($user)->sole();
        $this->assertSame(ReviewAccount::TASK, $task->subject);
        $this->assertSame([ReviewAccount::EMAIL], $task->recipients->pluck('email')->all(), 'só o revisor assina o documento dele');
        $others = Recipient::whereIn('envelope_id', $envelopes->pluck('id'))->where('envelope_id', '!=', $task->id)->pluck('email');
        $this->assertTrue($others->every(fn (string $email) => str_ends_with($email, '@example.com')), 'destinatários fictícios em example.com');

        // Evidências com o IP de documentação; o pedido e o relógio voltam ao normal.
        $signed = Recipient::whereIn('envelope_id', $envelopes->pluck('id'))->whereNotNull('signed_at')->get();
        $this->assertCount(4, $signed);
        $this->assertSame(['203.0.113.24'], $signed->pluck('signed_ip')->unique()->values()->all());
        $this->assertSame($ip, request()->server('REMOTE_ADDR'));
        $this->assertFalse(Carbon::hasTestNow());

        // Convites, avisos e conclusões ficaram retidos: nada chegou ao envio de verdade.
        Mail::assertNothingQueued();
        Mail::assertNothingSent();
    }

    public function test_running_again_keeps_the_password_and_creates_a_new_task_after_signing(): void
    {
        $first = app(ReviewAccount::class)->ensure();
        $user = $first['user'];

        $again = app(ReviewAccount::class)->ensure();
        $this->assertFalse($again['created']);
        $this->assertNull($again['password']);
        $this->assertSame(0, $again['examples']);
        $this->assertFalse($again['task'], 'o documento ainda aguarda o revisor');
        $this->assertTrue(Hash::check($first['password'], $user->fresh()->password));

        // O revisor assinou: na próxima vez, outro documento aguarda a assinatura.
        $recipient = MobileEnvelopes::tasks($user)->sole()->recipients()->first();
        $signing = app(SigningService::class);
        $signing->open($recipient);
        $signing->consent($recipient);
        $signing->finish($recipient->fresh());
        Tenant::clear();
        $this->assertSame(0, MobileEnvelopes::tasks($user)->count());

        $user->account->update(['status' => 'suspended', 'suspended_at' => now()]);
        $third = app(ReviewAccount::class)->ensure();
        $this->assertTrue($third['task']);
        $this->assertSame(1, MobileEnvelopes::tasks($user)->count());
        $this->assertSame('active', $user->account->fresh()->status);
        $this->assertSame(8, Envelope::envelopes()->where('account_id', $user->account_id)->count());
        // A assinatura do revisor concluiu o documento dele e avisou só ele: os destinatários fictícios não recebem nada.
        Mail::assertQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->hasTo(ReviewAccount::EMAIL));
        Mail::assertNotQueued(EnvelopeNotification::class, fn (EnvelopeNotification $m) => ! $m->hasTo(ReviewAccount::EMAIL));
    }

    public function test_command_prints_the_credentials_and_rotates_the_password_on_request(): void
    {
        $this->artisan('ios:review-account')
            ->expectsOutput('Conta de demonstração criada.')
            ->expectsOutput('E-mail: '.ReviewAccount::EMAIL)
            ->expectsOutputToContain('Senha: ')
            ->assertSuccessful();
        $hash = User::where('email', ReviewAccount::EMAIL)->value('password');

        $this->artisan('ios:review-account')
            ->expectsOutput('Senha: a mesma de antes (--senha gera outra).')
            ->assertSuccessful();
        $this->assertSame($hash, User::where('email', ReviewAccount::EMAIL)->value('password'));

        $this->artisan('ios:review-account --senha')->expectsOutputToContain('Senha: ')->assertSuccessful();
        $this->assertNotSame($hash, User::where('email', ReviewAccount::EMAIL)->value('password'));
    }

    public function test_never_touches_a_real_user(): void
    {
        $account = Account::factory()->create();
        $real = User::factory()->create(['account_id' => $account->id, 'email' => 'cliente@empresa.com.br']);
        $hash = $real->password;

        $this->artisan('ios:review-account --email=cliente@empresa.com.br')
            ->expectsOutput('O e-mail cliente@empresa.com.br já é de um usuário de verdade: escolha outro com --email.')
            ->assertFailed();
        $this->assertSame($hash, $real->fresh()->password);
        $this->assertSame(0, Envelope::envelopes()->where('account_id', $account->id)->count());

        $this->expectException(InvalidArgumentException::class);
        app(ReviewAccount::class)->ensure('revisao@odsign.com.br', planName: 'Inexistente');
    }
}
