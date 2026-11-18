<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Coupon;
use App\Models\JourneySend;
use App\Models\Partner;
use App\Models\Payment;
use App\Models\User;
use App\Services\Journeys\JourneyService;
use App\Services\Marketing\OriginReport;
use App\Support\SiteDrafts;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\UsesAuthDomain;
use Tests\TestCase;

/**
 * Programa de parceiros (o link ?parceiro=, a conta ligada ao parceiro com o cupom dele, a comissão do mês e a página
 * pública em rascunho), o "Conte sobre você" do Início e a etapa de boas-vindas de parceiro nas jornadas.
 */
class PartnerProgramTest extends TestCase
{
    use UsesAuthDomain;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 15:00:00');
    }

    public function test_superadmin_manages_partners_and_sees_the_month_commission(): void
    {
        $sa = User::factory()->superadmin()->create();
        $coupon = Coupon::create(['code' => 'CONTAB10', 'discount_pct' => 10, 'active' => true]);
        $this->actingAs($sa)->post(route('superadmin.partners.store'), ['name' => 'Contabilidade Exemplo', 'code' => 'contab-abc', 'coupon_id' => $coupon->id, 'commission_pct' => 20, 'status' => 'active', 'document' => '11.222.333/0001-81', 'phone' => '(11) 98765-4321'])
            ->assertSessionHasNoErrors();
        $partner = Partner::sole();
        $this->assertSame(['CONTAB-ABC', '11222333000181', '5511987654321'], [$partner->code, $partner->document, $partner->phone]);
        $this->post(route('superadmin.partners.store'), ['name' => 'Outro', 'code' => 'CONTAB-ABC', 'commission_pct' => 10, 'status' => 'active'])->assertSessionHasErrors('code');
        $this->post(route('superadmin.partners.store'), ['name' => 'Outro', 'code' => 'com espaço', 'commission_pct' => 10, 'status' => 'active'])->assertSessionHasErrors('code');

        // Duas contas do parceiro: pagamentos recebidos em novembro contam; o de outubro e o pendente, não.
        $a = Account::factory()->create(['partner_id' => $partner->id]);
        $b = Account::factory()->create(['partner_id' => $partner->id]);
        Payment::create(['account_id' => $a->id, 'value' => 29, 'due_date' => '2026-11-05', 'status' => 'received', 'paid_at' => '2026-11-05 12:00:00', 'description' => 'Plano']);
        Payment::create(['account_id' => $b->id, 'value' => 69, 'due_date' => '2026-11-10', 'status' => 'received', 'paid_at' => '2026-11-10 12:00:00', 'description' => 'Plano']);
        Payment::create(['account_id' => $b->id, 'value' => 69, 'due_date' => '2026-10-10', 'status' => 'received', 'paid_at' => '2026-10-10 12:00:00', 'description' => 'Plano']);
        Payment::create(['account_id' => $a->id, 'value' => 29, 'due_date' => '2026-12-05', 'status' => 'pending', 'description' => 'Plano']);

        $this->get(route('superadmin.partners.index', ['mes' => '2026-11']))->assertInertia(fn (Assert $p) => $p->component('Superadmin/Partners/Index')
            ->where('partners.0.report.accounts', 2)->where('partners.0.report.payments', 2)->where('partners.0.report.revenue', 98)->where('partners.0.report.commission', 19.6)
            ->where('partners.0.link', 'https://'.config('site.domain').'/?parceiro=CONTAB-ABC')->where('totals.commission', 19.6));
        $csv = $this->get(route('superadmin.partners.export', ['mes' => '2026-11']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Contabilidade Exemplo";CONTAB-ABC;20,00;2;2;2;98,00;19,60', $csv);

        $this->delete(route('superadmin.partners.destroy', $partner))->assertSessionHas('undo');
        $this->post(route('superadmin.partners.restore', $partner->id))->assertSessionHas('success');
        $this->assertNotNull(Partner::find($partner->id));
    }

    public function test_signup_through_the_partner_link_ties_the_account_and_applies_the_partner_coupon(): void
    {
        $this->signupReady();
        $coupon = Coupon::create(['code' => 'CONTAB10', 'discount_pct' => 10, 'active' => true]);
        $partner = Partner::create(['name' => 'Contabilidade Exemplo', 'code' => 'CONTAB-ABC', 'coupon_id' => $coupon->id, 'commission_pct' => 20, 'status' => 'active']);

        $app = $this->get('http://'.config('site.domain').'/cadastro?parceiro=contab-abc&lp=odsign.com.br&ts=2026-11-18T14:00:00Z')->assertRedirect()->headers->get('Location');
        $secure = $this->get($app)->assertRedirect()->headers->get('Location');
        $this->get($secure)->assertOk();
        $this->inertiaPost(route('signup.start'), ['email' => 'cliente@contab.test']);
        $this->inertiaPost(route('signup.details'), ['first_name' => 'Cliente', 'last_name' => 'Indicado', 'company' => 'Empresa Indicada', 'phone' => '(11) 98765-4338', 'password' => '123456']);
        $this->inertiaPost(route('signup.verify'), ['code' => $this->lastSmsCode()])->assertStatus(409);

        $account = User::where('email', 'cliente@contab.test')->sole()->account;
        $this->assertSame($partner->id, $account->partner_id);
        $this->assertSame(['CONTAB-ABC', 'CONTAB10'], [$account->settings['signup']['origin']['partner'], $account->settings['signup']['origin']['coupon']]);

        // Parceiro inativo: o link não liga mais a conta.
        $partner->update(['status' => 'inactive']);
        $this->assertNull(Partner::byCode('CONTAB-ABC'));
    }

    public function test_partners_page_is_a_draft_until_published(): void
    {
        $site = 'http://'.config('site.domain');
        $this->get("{$site}/parceiros")->assertNotFound();
        $this->get("{$site}/parceiros?previa=errada")->assertNotFound();
        $this->get("{$site}/parceiros?previa=".SiteDrafts::token())->assertOk()->assertSee('Rascunho', false)->assertSee('noindex,nofollow', false)->assertSee('name="subject"', false);

        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->put($this->appUrl(route('superadmin.settings.drafts', [], false)), ['key' => 'parceiros', 'published' => true])->assertSessionHas('success');
        $this->get("{$site}/parceiros")->assertOk()->assertDontSee('Rascunho: esta página')->assertSee('index,follow', false);
        $this->actingAs($sa)->get($this->appUrl(route('superadmin.settings.general', [], false)))->assertInertia(fn (Assert $p) => $p->where('drafts.0.key', 'parceiros')->where('drafts.0.published', true));
    }

    public function test_about_you_is_optional_and_feeds_the_origin_report(): void
    {
        $admin = User::factory()->create();
        $this->actingAs($admin)->get(route('home'))->assertInertia(fn (Assert $p) => $p->where('onboarding.steps', fn ($steps) => collect($steps)->contains(fn ($s) => $s['key'] === 'about' && ! $s['done'])));
        $this->post(route('home.about'), ['segment' => 'outro', 'heard' => 'google'])->assertSessionHasErrors('segment_other');
        $this->post(route('home.about'), ['segment' => 'contabilidade', 'heard' => 'parceiro'])->assertSessionHas('success');
        $this->assertSame(['contabilidade', 'parceiro'], [$admin->account->fresh()->settings['about']['segment'], $admin->account->fresh()->settings['about']['heard']]);

        $admin->account->update(['settings' => array_merge($admin->account->fresh()->settings, ['signup' => ['at' => now()->toIso8601String()]])]);
        [$from, $to] = OriginReport::range('30d');
        $rows = collect(app(OriginReport::class)->funnel($from, $to, 'segment')['rows']);
        $this->assertSame(1, $rows->firstWhere('key', 'Contabilidade')['accounts']);

        $sender = User::factory()->create(['role' => 'sender', 'account_id' => $admin->account_id]);
        $this->actingAs($sender)->post(route('home.about'), ['segment' => 'rh', 'heard' => 'google'])->assertForbidden();
    }

    public function test_partner_accounts_get_the_partner_welcome_step(): void
    {
        $partner = Partner::create(['name' => 'Contabilidade Exemplo', 'code' => 'CONTAB-ABC', 'commission_pct' => 20, 'status' => 'active']);
        $indicated = Account::factory()->create(['partner_id' => $partner->id, 'created_at' => now()->subDays(2)]);
        User::factory()->create(['account_id' => $indicated->id, 'role' => 'admin', 'phone' => '5511987650000', 'phone_verified_at' => now()]);
        $plain = Account::factory()->create(['created_at' => now()->subDays(2)]);
        User::factory()->create(['account_id' => $plain->id, 'role' => 'admin', 'phone' => '5511987650001', 'phone_verified_at' => now()]);

        JourneyService::save(['enabled' => true]); // as jornadas seguem desligadas na produção; aqui, para ver a etapa
        app(JourneyService::class)->discover();
        $this->assertSame([$indicated->id], JourneySend::where('step', 'partner_welcome')->pluck('account_id')->all());
        $this->assertSame('Contabilidade Exemplo', app(JourneyService::class)->values(JourneySend::where('step', 'partner_welcome')->sole(), User::where('account_id', $indicated->id)->sole(), $indicated)['parceiro']);
    }
}
