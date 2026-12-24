<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Envelope;
use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Models\SavedCard;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\UsageInvoice;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\Billing\UsageBilling;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Support\EnvelopeQuota;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\SendsEnvelopes;
use Tests\Concerns\TestPlans;
use Tests\TestCase;

/**
 * Pague pelo uso e excedente no envio: um registro por envelope, na mesma transação, de onde quer que ele saia (site, API e envio em
 * massa); o teto das contas novas; e nada disso para quem não tem o recurso.
 */
class UsageSendTest extends TestCase
{
    use SendsEnvelopes, TestPlans;

    /** @var array<string, Plan> */
    protected array $plans = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 15:00:00');
        $this->beforeApplicationDestroyed(fn () => Carbon::setTestNow());
        $usage = Plan::where('usage_based', true)->sole()->getAttributes();
        $this->plans = $this->testPlans();
        $this->plans['Uso'] = (new Plan)->forceFill(Arr::except($usage, 'id'));
        $this->plans['Uso']->save();
    }

    protected function account(string $plan, array $extra = []): User
    {
        return User::factory()->create(['account_id' => Account::factory()->create($extra + ['plan_id' => $this->plans[$plan]->id])->id]);
    }

    /** Conta num plano com mensalidade, com $limit envelopes, em dia, e o excedente ligado. */
    protected function withOverage(int $limit = 1, array $settings = ['overage' => ['on' => true]]): User
    {
        $this->plans['Team']->update(['max_envelopes_month' => $limit]);
        $user = $this->account('Team', ['settings' => $settings]);
        Subscription::create(['account_id' => $user->account_id, 'plan_id' => $this->plans['Team']->id, 'status' => 'active', 'value' => 29.90, 'discount' => 0, 'next_due_date' => '2027-01-10']);
        SavedCard::create(['account_id' => $user->account_id, 'asaas_customer_id' => 'cus_1', 'token' => 't', 'brand' => 'VISA', 'last4' => '2220']);
        $this->allow(UsageBilling::OVERAGE, $user->account);

        return $user;
    }

    protected function allow(string $feature, Account $account, bool $on = true): void
    {
        FeatureOverride::updateOrCreate(['feature_key' => $feature, 'scope' => 'account', 'scope_id' => $account->id], ['enabled' => $on]);
        app(FeatureManager::class)->flush();
    }

    protected function deliver(User $user): Envelope
    {
        return $this->sent($user->fresh(), [$this->person('Ana', 'ana@teste.test')]);
    }

    protected function refused(User $user): void
    {
        $env = $this->draft($user->fresh());
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')])->assertSessionHasErrors('envelope');
        $this->assertNull($env->fresh()->sent_at);
    }

    /** @return list<string> tipo de cada registro da conta, na ordem */
    protected function kinds(User $user): array
    {
        return UsageRecord::where('account_id', $user->account_id)->orderBy('id')->pluck('kind')->all();
    }

    public function test_who_does_not_have_the_feature_sends_as_always_without_touching_the_new_tables(): void
    {
        $queries = [];
        DB::listen(function (QueryExecuted $q) use (&$queries) {
            if (preg_match('/usage_records|usage_invoices|usage_prices|saved_cards/', $q->sql)) {
                $queries[] = $q->sql;
            }
        });
        $this->plans['Team']->update(['max_envelopes_month' => 1]);
        $team = $this->account('Team');
        $this->deliver($team);
        $this->refused($team);
        $this->deliver($this->account('Starter'));

        $this->assertSame([], $queries);
        $this->assertSame(0, UsageRecord::count());
    }

    public function test_the_apps_do_not_say_the_limit_is_over_when_the_overage_keeps_sending(): void
    {
        $user = $this->withOverage();
        $this->deliver($user);
        [, $token] = ApiToken::issue($user, 'App do celular', 'device');
        $this->withToken($token)->getJson('/api/app/home')->assertOk()->assertJsonPath('data.usage', null);
        $this->allow(UsageBilling::OVERAGE, $user->account, false);
        $this->withToken($token)->getJson('/api/app/home')->assertJsonPath('data.usage', ['used' => 1, 'limit' => 1]);
    }

    public function test_each_envelope_sent_on_usage_is_recorded_once_with_the_same_time(): void
    {
        $user = $this->account('Uso');
        $env = $this->deliver($user);

        $record = UsageRecord::sole();
        $this->assertSame([$env->id, $user->account_id, 'usage', '2026-12-01', $env->sent_at->toIso8601String()],
            [$record->envelope_id, $record->account_id, $record->kind, $record->month->toDateString(), $record->sent_at->toIso8601String()]);
    }

    public function test_the_last_second_of_the_month_belongs_to_the_month_that_ends(): void
    {
        $user = $this->account('Uso');
        Carbon::setTestNow('2027-01-01 02:59:59');
        $this->deliver($user);
        Carbon::setTestNow('2027-01-01 03:00:00');
        $this->deliver($user);

        $this->assertSame(['2026-12-01', '2027-01-01'], UsageRecord::orderBy('id')->get()->map(fn (UsageRecord $r) => $r->month->toDateString())->all());
    }

    public function test_a_correction_is_not_a_new_envelope_and_deleting_does_not_give_it_back(): void
    {
        $user = $this->account('Uso');
        $env = $this->deliver($user);
        $this->post(route('envelopes.correct', $env))->assertSessionHasNoErrors();
        $this->post(route('envelopes.send', $env))->assertSessionHasNoErrors();
        $this->assertSame(['usage'], $this->kinds($user));

        $this->post(route('envelopes.void', $env), ['reason' => 'Teste'])->assertSessionHasNoErrors();
        $this->delete(route('envelopes.destroy', $env))->assertSessionHas('success');
        $this->assertModelMissing($env);
        $this->assertSame(['usage'], $this->kinds($user));
    }

    public function test_if_the_send_fails_nothing_is_charged_and_if_the_record_fails_nothing_is_sent(): void
    {
        $user = $this->account('Uso');
        $env = $this->draft($user);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')], ['send' => false])->assertSessionHasNoErrors();

        // O envelope não grava: o registro volta atrás com ele.
        $fail = true;
        Envelope::saving(function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('banco');
            }
        });
        rescue(fn () => app(EnvelopeService::class)->send($env->fresh()), report: false);
        $this->assertSame([0, 'created'], [UsageRecord::count(), $env->fresh()->status]);

        // O registro não grava: o envelope não sai.
        $fail = false;
        $broken = true;
        UsageRecord::creating(function () use (&$broken) {
            if ($broken) {
                throw new \RuntimeException('banco');
            }
        });
        rescue(fn () => app(EnvelopeService::class)->send($env->fresh()), report: false);
        $this->assertSame([0, 'created', null], [UsageRecord::count(), $env->fresh()->status, $env->fresh()->sent_at]);

        $broken = false;
        app(EnvelopeService::class)->send($env->fresh());
        $this->assertSame(['usage'], $this->kinds($user));
    }

    public function test_the_same_envelope_sent_twice_at_once_is_charged_once(): void
    {
        $user = $this->account('Uso');
        $env = $this->draft($user);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')], ['send' => false]);
        [$one, $two] = [Envelope::find($env->id), Envelope::find($env->id)];

        app(EnvelopeService::class)->send($one);
        try {
            app(EnvelopeService::class)->send($two);
            $this->fail('O segundo envio passou.');
        } catch (ValidationException) {
            $this->assertSame(['usage'], $this->kinds($user));
        }
    }

    public function test_envelopes_sent_by_the_api_and_in_bulk_are_charged_the_same_way(): void
    {
        $user = $this->account('Uso');
        [, $token] = ApiToken::issue($user, 'ERP', 'personal');
        $this->withToken($token)->withHeader('Accept', 'application/json')->post('/api/v1/envelopes', [
            'subject' => 'Contrato', 'files' => [$this->fixturePdf()], 'send' => true, 'recipients' => [['name' => 'Ana', 'email' => 'ana@teste.test', 'auth_method' => 'link']],
        ])->assertCreated();
        $this->flushHeaders();
        $this->assertSame(Envelope::withoutGlobalScopes()->whereNotNull('sent_at')->count(), UsageRecord::count());
        $this->assertSame(['usage'], $this->kinds($user));

        $this->actingAs($user)->post(route('templates.store'))->assertRedirect();
        $tpl = Envelope::templates()->latest('id')->first();
        $this->postJson(route('documents.store', $tpl), ['files' => [$this->fixturePdf()]])->assertOk();
        $this->put(route('envelopes.update', $tpl), ['template_name' => 'Contrato', 'subject' => 'Contrato', 'recipients' => [
            ['type' => 'signer', 'role_name' => 'Cliente', 'name' => null, 'email' => null, 'routing_order' => 1, 'channel' => 'email', 'auth_method' => 'link', 'require_tax_id' => false],
        ], 'close' => true])->assertSessionHasNoErrors();
        $sheet = fn (string $rows) => $this->post(route('batches.preview', $tpl), ['file' => UploadedFile::fake()->createWithContent('clientes.csv', "Nome;E-mail\n{$rows}")], ['Accept' => 'application/json'])->assertOk();
        $this->post(route('batches.store', $tpl), ['token' => $sheet("Bia;bia@teste.test\nCaio;caio@teste.test\n")->json('token')])->assertSessionHasNoErrors();
        $this->assertSame(['usage', 'usage', 'usage'], $this->kinds($user));

        // O teto da conta nova também vale para a planilha inteira.
        Setting::put('usage.new_account_cap', '4');
        $preview = $sheet("Dani;dani@teste.test\nEva;eva@teste.test\n");
        $this->assertSame(1, $preview->json('remaining'));
        $this->post(route('batches.store', $tpl), ['token' => $preview->json('token')])->assertSessionHasErrors('token');
        $this->assertCount(3, $this->kinds($user));
    }

    public function test_a_new_account_stops_at_the_cap_until_the_first_paid_invoice(): void
    {
        Setting::put('usage.new_account_cap', '2');
        $user = $this->account('Uso');
        $this->deliver($user);
        $this->deliver($user);
        $this->refused($user);

        UsageInvoice::create(['account_id' => $user->account_id, 'kind' => 'usage', 'month' => '2026-11-01', 'envelopes' => 9, 'free' => 5, 'lines' => [], 'amount' => 7.96, 'total' => 7.96, 'status' => 'paid', 'closed_at' => now()]);
        $this->deliver($user);
        $this->assertCount(3, $this->kinds($user));

        // O teto que a equipe põe na conta vale no lugar dos dois.
        $user->account->update(['custom_limits' => ['max_envelopes_month' => 3]]);
        $this->refused($user);
    }

    public function test_the_default_cap_is_fifty_and_envelopes_of_another_plan_do_not_use_it(): void
    {
        $user = $this->account('Team');
        $this->deliver($user);
        $user->account->update(['plan_id' => $this->plans['Uso']->id]);

        $this->assertSame(50, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
        $this->deliver($user);
        $this->assertSame(49, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
    }

    public function test_overage_only_starts_after_the_plan_limit_and_has_its_own_cap(): void
    {
        Setting::put('usage.new_account_cap', '2');
        $user = $this->withOverage(1);
        $this->assertSame(3, app(EnvelopeService::class)->remainingThisMonth($user->account));
        $this->deliver($user);
        $this->assertSame([], $this->kinds($user), 'dentro do plano não se cobra');
        $this->deliver($user);
        $this->deliver($user);
        $this->assertSame(['overage', 'overage'], $this->kinds($user));
        $this->refused($user);
    }

    public function test_overage_needs_the_client_the_release_the_card_and_a_plan_in_good_standing(): void
    {
        $cases = [
            'não ligou' => fn (User $u) => $u->account->update(['settings' => []]),
            'desligou' => fn (User $u) => $u->account->update(['settings' => ['overage' => ['on' => false]]]),
            'não liberado' => fn (User $u) => $this->allow(UsageBilling::OVERAGE, $u->account, false),
            'sem cartão' => fn (User $u) => SavedCard::where('account_id', $u->account_id)->delete(),
            'mensalidade em atraso' => fn (User $u) => Subscription::where('account_id', $u->account_id)->update(['status' => 'overdue']),
            'cortesia' => fn (User $u) => Subscription::where('account_id', $u->account_id)->update(['courtesy' => true]),
        ];
        foreach ($cases as $case => $break) {
            $user = $this->withOverage(1);
            $this->deliver($user);
            $break($user);
            $this->refused($user);
            $this->assertSame([], $this->kinds($user), $case);
        }
    }

    public function test_what_is_already_charged_does_not_use_the_quota_of_the_new_plan(): void
    {
        // Saiu do Pague pelo uso no meio do mês.
        $user = $this->account('Uso', ['settings' => ['usage' => ['since' => '2026-12-10T12:00:00Z']]]);
        $this->deliver($user);
        $this->deliver($user);
        $this->plans['Team']->update(['max_envelopes_month' => 1]);
        $user->account->update(['plan_id' => $this->plans['Team']->id]);
        $this->assertSame(1, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
        $this->deliver($user);
        $this->refused($user);
        $this->assertSame(['usage', 'usage'], $this->kinds($user));

        // Subiu de plano depois de usar o excedente.
        $user = $this->withOverage(1);
        $this->deliver($user);
        $this->deliver($user);
        $this->assertSame(['overage'], $this->kinds($user));
        $this->plans['Business']->update(['max_envelopes_month' => 3]);
        $user->account->update(['plan_id' => $this->plans['Business']->id, 'settings' => ['overage' => ['on' => false]]]);
        $this->assertSame(2, app(EnvelopeService::class)->remainingThisMonth($user->account->fresh()));
        $this->assertSame(2, EnvelopeQuota::sentThisMonth($user->account_id), 'o total enviado não muda');
    }

    public function test_free_envelopes_already_used_on_the_free_plan_this_month_are_not_given_again(): void
    {
        $account = $this->account('Uso', ['settings' => ['usage' => ['free_used' => ['2026-12-01' => 3]]]])->account;
        $billing = app(UsageBilling::class);

        $this->assertSame([2, 5], [$billing->freeIn($account, '2026-12-01'), $billing->freeIn($account, '2027-01-01')]);
    }

    public function test_the_plan_changed_while_the_envelope_was_open_on_another_screen(): void
    {
        $user = $this->account('Team');
        $env = $this->draft($user);
        $this->sendFromScreen($env, [$this->person('Ana', 'ana@teste.test')], ['send' => false]);
        $stale = Envelope::with('account.plan')->find($env->id);
        Account::whereKey($user->account_id)->update(['plan_id' => $this->plans['Uso']->id]);

        app(EnvelopeService::class)->send($stale);
        $this->assertSame(['usage'], $this->kinds($user), 'vale o plano gravado na hora do envio');
    }

    public function test_paused_accounts_send_nothing(): void
    {
        $user = $this->account('Uso');
        $user->account->suspendAwaitingPlan('canceled');
        $this->refused($user);
    }
}
