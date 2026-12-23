<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Integration;
use App\Models\MarketingConversion;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Erasure;
use App\Services\Marketing\ConversionTracker;
use App\Support\SignupOrigin;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Conversões do Google Ads (docs/modulos/medicao-e-atribuicao.md): nada sai com a integração desligada; o arquivo de
 * importação protegido traz só o gclid, o nome, a hora e o valor; a oposição da conta nunca atrapalha o fluxo.
 */
class MarketingConversionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 15:00:00');
        Http::preventStrayRequests();
        Setting::put(SignupOrigin::CLICK_IDS_SETTING, '1');
    }

    /** Conta vinda de um anúncio, com o administrador. */
    protected function account(array $click, array $utm = ['source' => 'google']): Account
    {
        static $n = 0;
        $n++;
        $account = Account::factory()->create(['settings' => ['signup' => ['at' => now()->toIso8601String(), 'origin' => ['utm' => $utm, 'click' => $click, 'lp' => 'odsign.com.br/', 'ts' => '2026-12-05T14:00:00Z']]]]);
        User::factory()->create(['account_id' => $account->id, 'role' => 'admin', 'email' => "dona{$n}@escritorio.test"]);

        return $account;
    }

    protected function integration(array $credentials, bool $active = true): void
    {
        Integration::create(['type' => 'google_ads', 'active' => $active, 'credentials' => $credentials]);
    }

    public function test_nothing_goes_out_while_the_integration_is_off(): void
    {
        $this->integration(['feed_password' => 'senha', 'name_cadastro' => 'ODSign - Cadastro'], active: false);
        $account = $this->account(['gclid' => 'CLIQUE1']);
        app(ConversionTracker::class)->record($account, 'cadastro');
        app(ConversionTracker::class)->record($account, 'pagamento_1', 'primeiro', 2900);
        $this->assertSame(0, MarketingConversion::count());
        $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha'])->assertUnauthorized();
        $this->get('/conversoes/microsoft.csv')->assertNotFound();
    }

    public function test_google_feed_lists_only_clicks_with_gclid_inside_90_days_behind_a_password(): void
    {
        $this->integration(['feed_password' => 'senha-do-arquivo', 'name_cadastro' => 'ODSign - Cadastro', 'name_pagamento_1' => 'ODSign - Pagamento']);
        $tracker = app(ConversionTracker::class);
        $paid = $this->account(['gclid' => 'CLIQUE1']);
        $tracker->record($paid, 'cadastro');
        $tracker->record($paid, 'pagamento_1', 'primeiro', 1999);
        $tracker->record($paid, 'ativacao', 'primeiro'); // sem nome configurado: não vai
        $organic = $this->account([]);
        $tracker->record($organic, 'cadastro');
        $old = $this->account(['gclid' => 'ANTIGO']);
        $settings = $old->settings;
        $settings['signup']['origin']['ts'] = '2026-08-01T10:00:00Z';
        $old->update(['settings' => $settings]);
        $tracker->record($old->fresh(), 'pagamento_1', 'primeiro', 1999); // mais de 90 dias depois do clique
        $this->assertSame(2, MarketingConversion::where('destination', 'google')->count());

        $this->get('/conversoes/google.csv')->assertUnauthorized();
        $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'errada'])->assertUnauthorized();
        $csv = $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha-do-arquivo'])->assertOk()->getContent();
        $this->assertSame([
            '"Google Click ID","Conversion Name","Conversion Time","Conversion Value","Conversion Currency"',
            'CLIQUE1,"ODSign - Cadastro","2026-12-05 12:00:00-03:00",,',
            'CLIQUE1,"ODSign - Pagamento","2026-12-05 12:00:00-03:00",19.99,BRL',
        ], array_values(array_filter(explode("\n", $csv))));
        $this->assertStringNotContainsString('escritorio.test', $csv);
        $this->assertSame(2, MarketingConversion::where('destination', 'google')->where('status', 'exported')->count());

        $auth = ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha-do-arquivo'];
        $this->get('/conversoes/google-pagamento_1.csv')->assertUnauthorized();
        $this->assertSame([
            '"Google Click ID","Conversion Name","Conversion Time","Conversion Value","Conversion Currency"',
            'CLIQUE1,"ODSign - Pagamento","2026-12-05 12:00:00-03:00",19.99,BRL',
        ], array_values(array_filter(explode("\n", $this->call('GET', '/conversoes/google-pagamento_1.csv', [], [], [], $auth)->assertOk()->getContent()))));
        $this->assertCount(2, array_filter(explode("\n", $this->call('GET', '/conversoes/google-cadastro.csv', [], [], [], $auth)->assertOk()->getContent())));
        $this->call('GET', '/conversoes/google-qualquer.csv', [], [], [], $auth)->assertNotFound();
        // Sem conversões, a linha de marcação (a Central de dados recusa arquivo vazio; o Google recusa o gclid).
        $this->assertSame([
            '"Google Click ID","Conversion Name","Conversion Time","Conversion Value","Conversion Currency"',
            'ODSIGN_SEM_DADOS,,"2026-12-05 12:00:00-03:00",,',
        ], array_values(array_filter(explode("\n", $this->call('GET', '/conversoes/google-renovacao.csv', [], [], [], $auth)->assertOk()->getContent()))));
    }

    public function test_opposition_is_respected_and_the_payment_flow_is_untouched(): void
    {
        $this->integration(['feed_password' => 'senha', 'name_cadastro' => 'ODSign - Cadastro', 'name_pagamento_1' => 'ODSign - Pagamento']);

        $account = $this->account(['gclid' => 'G2']);
        $plan = Plan::factory()->create(['price' => 19.99]);
        $sub = Subscription::create(['account_id' => $account->id, 'plan_id' => $plan->id, 'status' => 'active', 'value' => 19.99, 'discount' => 0, 'courtesy' => false, 'billing_type' => 'PIX']);
        $payment = Payment::create(['account_id' => $account->id, 'subscription_id' => $sub->id, 'value' => 19.99, 'due_date' => '2026-12-05', 'status' => 'pending', 'description' => 'Plano']);
        app(BillingService::class)->markPaid($payment);
        $this->assertSame('received', $payment->fresh()->status);
        $this->assertSame('pending', MarketingConversion::whereHas('event', fn ($q) => $q->where('account_id', $account->id)->where('event', 'pagamento_1'))->sole()->status);

        // Oposição de alguém da conta: a linha nasce "skipped" e não entra no arquivo.
        $opposed = $this->account(['gclid' => 'G3']);
        User::where('account_id', $opposed->id)->update(['ad_tracking_opt_out_at' => now()]);
        app(ConversionTracker::class)->record($opposed, 'cadastro');
        $this->assertSame('skipped', MarketingConversion::whereHas('event', fn ($q) => $q->where('account_id', $opposed->id))->sole()->status);
        $csv = $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha'])->assertOk()->getContent();
        $this->assertStringNotContainsString('G3', $csv);
    }

    /** A oposição vale a partir do pedido também para o que já estava registrado: o que esperava e o que já tinha saído. */
    public function test_opposition_also_stops_what_was_waiting_or_had_already_been_sent(): void
    {
        $this->integration(['feed_password' => 'senha', 'name_cadastro' => 'ODSign - Cadastro', 'name_pagamento_1' => 'ODSign - Pagamento']);
        $feed = fn () => $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha'])->assertOk()->getContent();
        $rows = fn (Account $a) => MarketingConversion::whereHas('event', fn ($q) => $q->where('account_id', $a->id))->orderBy('id')->get()->map(fn (MarketingConversion $c) => [$c->status, $c->last_response])->all();
        [$opposed, $other] = [$this->account(['gclid' => 'CLIQUE-A']), $this->account(['gclid' => 'CLIQUE-B'])];
        $person = User::where('account_id', $opposed->id)->sole();
        app(ConversionTracker::class)->record($opposed, 'cadastro');
        app(ConversionTracker::class)->record($other, 'cadastro');
        $this->assertStringContainsString('CLIQUE-A', $feed());
        app(ConversionTracker::class)->record($opposed, 'pagamento_1', 'primeiro', 1999);

        $this->actingAs($person)->put(route('settings.ad-tracking.update'), ['enabled' => false])->assertSessionHas('success');

        // A prévia do Superadmin já não traz, e não muda nada.
        $preview = $this->actingAs(User::factory()->superadmin()->create())->get(route('superadmin.origin.feed', 'google'))->assertOk()->getContent();
        $this->assertStringNotContainsString('CLIQUE-A', $preview);
        $this->assertSame(['exported', 'pending'], array_column($rows($opposed), 0));

        $csv = $feed();
        $this->assertStringNotContainsString('CLIQUE-A', $csv);
        $this->assertStringContainsString('CLIQUE-B', $csv);
        $this->assertSame(array_fill(0, 2, ['skipped', 'Oposição ao envio registrada na conta.']), $rows($opposed));

        // Quem se opôs e depois mudou de ideia não reenvia o que ficou para trás.
        $this->actingAs($person)->put(route('settings.ad-tracking.update'), ['enabled' => true]);
        $this->travel(1)->days();
        $this->assertStringNotContainsString('CLIQUE-A', $feed());
    }

    /** A oposição é de uma pessoa e vale para a conta: excluir a pessoa não a desfaz. */
    public function test_opposition_outlives_the_person_who_made_it(): void
    {
        $this->integration(['feed_password' => 'senha', 'name_cadastro' => 'ODSign - Cadastro', 'name_pagamento_1' => 'ODSign - Pagamento']);
        $account = $this->account(['gclid' => 'CLIQUE-A']);
        $person = User::factory()->role('sender')->create(['account_id' => $account->id]);
        app(ConversionTracker::class)->record($account, 'cadastro');
        $this->actingAs($person)->put(route('settings.ad-tracking.update'), ['enabled' => false])->assertSessionHas('success');

        app(Erasure::class)->user($person->fresh(), User::where('account_id', $account->id)->where('role', 'admin')->sole());
        app(ConversionTracker::class)->record($account->fresh(), 'pagamento_1', 'primeiro', 1999);

        $csv = $this->call('GET', '/conversoes/google.csv', [], [], [], ['PHP_AUTH_USER' => 'odsign', 'PHP_AUTH_PW' => 'senha'])->assertOk()->getContent();
        $this->assertStringNotContainsString('CLIQUE-A', $csv);
        $this->assertSame(['utm' => ['source' => 'google'], 'lp' => 'odsign.com.br/', 'ts' => '2026-12-05T14:00:00Z'], $account->fresh()->setting('signup.origin'), 'o resto da origem fica');
    }

    public function test_profile_shows_the_ad_measurement_switch_only_when_google_ads_is_on(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('ads', null));
        $this->integration(['name_cadastro' => 'ODSign - Cadastro']);
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('ads', true));

        $this->put(route('settings.ad-tracking.update'), [])->assertSessionHasErrors('enabled');
        $this->put(route('settings.ad-tracking.update'), ['enabled' => false])->assertSessionHas('success');
        $this->assertNotNull($user->fresh()->ad_tracking_opt_out_at);
        $this->assertTrue(ActivityLog::where('action', 'ad_tracking_changed')->exists());
        $this->get(route('settings.profile'))->assertInertia(fn ($p) => $p->where('ads', false));
        $this->put(route('settings.ad-tracking.update'), ['enabled' => true])->assertSessionHas('success');
        $this->assertNull($user->fresh()->ad_tracking_opt_out_at);
    }

    public function test_superadmin_configures_google_ads_and_click_ids(): void
    {
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put(route('superadmin.integrations.update', 'google_ads'), ['active' => true, 'credentials' => ['name_pagamento_1' => 'ODSign - Pagamento']])->assertSessionHasNoErrors();
        $password = Integration::where('type', 'google_ads')->sole()->credentials['feed_password'];
        $this->assertSame(40, strlen($password), 'senha do arquivo gerada ao salvar');
        // A senha aparece inteira para ser copiada no Google Ads (só o Superadmin vê esta tela).
        $this->get(route('superadmin.integrations.index'))->assertInertia(fn ($p) => $p->where('conversionFeed.user', 'odsign')
            ->where('integrations.google_ads.credentials.feed_password', $password));
        $this->post(route('superadmin.integrations.test', 'google_ads'))->assertSessionHas('success');

        $this->put(route('superadmin.origin.click-ids'), ['enabled' => false])->assertSessionHas('success');
        $this->assertFalse(SignupOrigin::clickIdsEnabled());
        $this->get(route('superadmin.origin.index'))->assertInertia(fn ($p) => $p->where('conversions.click_ids', false)->where('conversions.destinations.0.enabled', true));
        $this->get(route('superadmin.origin.feed', 'google'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }
}
