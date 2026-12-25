<?php

namespace Tests\Feature;

use App\Mail\EnvelopeNotification;
use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\EmailCode;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Signup;
use App\Models\SmsCode;
use App\Models\User;
use App\Models\WhatsappCode;
use App\Services\SignupService;
use App\Support\LegalInfo;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\LoginHelpers;
use Tests\TestCase;

/**
 * Cadastro público: e-mail, dados e o código enviado ao e-mail (07/12/2026), sem celular, WhatsApp nem SMS. O cadastro
 * pelo Google (sem código) fica em GoogleLoginTest e o dos apps em MobileAppNativeAuthTest.
 */
class PublicSignupTest extends TestCase
{
    use LoginHelpers;

    protected const DETAILS = ['first_name' => 'Nova', 'last_name' => 'Pessoa', 'password' => '123456'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_the_account_is_created_only_after_the_email_code(): void
    {
        $plan = $this->signupReady();
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->component('Auth/Signup')->where('available', true)->where('plan.name', 'Starter'));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('signup', true));

        $this->post(route('signup.start'), ['email' => 'Nova@Empresa.test'])->assertRedirect(route('signup'));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'details')->where('email', 'nova@empresa.test')->missing('details.phone'));
        $this->post(route('signup.details'), ['password' => '12345'] + self::DETAILS)->assertSessionHasErrors('password');
        // Um celular mandado por uma tela antiga em cache é ignorado.
        $this->post(route('signup.details'), self::DETAILS + ['company' => 'Empresa Nova', 'phone' => '(11) 98765-4321'])->assertRedirect(route('signup'))->assertSessionHas('success', 'Código enviado para nova@empresa.test.');
        $this->assertSame(0, Account::where('name', 'Empresa Nova')->count(), 'nada é criado antes do código');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'code')->where('email', 'nova@empresa.test')->where('ttl', 10));

        $code = $this->lastSignupCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        Mail::assertSent(EnvelopeNotification::class, fn (EnvelopeNotification $m) => $m->code === $code && $m->hasTo('nova@empresa.test') && ! str_contains($m->render(), 'Nova'));
        $this->post(route('signup.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post(route('signup.verify'), ['code' => $code])->assertRedirect(route('home'));

        $user = User::where('email', 'nova@empresa.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Nova Pessoa', 'admin', null, null], [$user->name, $user->role, $user->phone, $user->phone_verified_at]);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('123456', $user->password));
        $this->assertSame(['Empresa Nova', $plan->id], [$user->account->name, $user->account->plan_id]);
        $this->assertNotNull(Signup::sole()->completed_at);
        $this->assertNull(Signup::sole()->phone);
        // O aceite: a versão dos Termos, a hora e o IP. O cadastro concluído não guarda outra cópia da senha nem do IP.
        $accepted = $user->account->setting('signup');
        $this->assertSame([LegalInfo::VERSION, '127.0.0.1'], [$accepted['terms'], $accepted['ip']]);
        $this->assertTrue(Carbon::parse($accepted['at'])->isToday());
        $this->assertSame(['password' => null, 'ip' => null, 'user_agent' => null], Signup::sole()->makeVisible('password')->only(['password', 'ip', 'user_agent']));
        $this->get(route('home'))->assertOk();
    }

    public function test_existing_email_honeypot_and_disabled_signup(): void
    {
        $this->signupReady();
        User::factory()->create(['email' => 'ja@existe.test']);
        $this->post(route('signup.start'), ['email' => 'JA@existe.test'])->assertRedirect(route('signup'))->assertSessionHas('signup_existing', 'ja@existe.test');
        $this->post(route('signup.start'), ['email' => 'robo@teste.test', 'website' => 'spam'])->assertSessionHasErrors('website');

        Setting::put('signup.enabled', '0');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('available', false));
        $this->get(route('login'))->assertInertia(fn ($p) => $p->where('signup', false));
        $this->post(route('signup.start'), ['email' => 'mais@teste.test'])->assertSessionHas('error');
        $this->assertSame(0, Signup::count());
        $this->assertSame(['O cadastro público está desligado (Superadmin › Configurações gerais › Cadastro público).'], app(SignupService::class)->issues());
    }

    public function test_another_email_starts_over_and_the_old_code_does_not_confirm_it(): void
    {
        $this->signupReady();
        $this->post(route('signup.start'), ['email' => 'errado@teste.test']);
        $this->post(route('signup.details'), self::DETAILS);
        $old = $this->lastSignupCode();
        $this->post(route('signup.restart'))->assertRedirect(route('signup'));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'email'));
        $this->post(route('signup.start'), ['email' => 'certo@teste.test']);
        $this->post(route('signup.verify'), ['code' => $old])->assertRedirect(route('signup'));
        $this->assertGuest();
        $this->post(route('signup.details'), self::DETAILS)->assertSessionHasNoErrors();
        if ($old !== $this->lastSignupCode()) {
            $this->post(route('signup.verify'), ['code' => $old])->assertSessionHasErrors('code');
        }
        $this->post(route('signup.verify'), ['code' => $this->lastSignupCode()])->assertRedirect(route('home'));
        $this->assertSame(['certo@teste.test'], User::whereIn('email', ['errado@teste.test', 'certo@teste.test'])->pluck('email')->all());
    }

    /** Corrigir e-mail, na etapa do código: só o endereço, sem preencher os dados de novo nem esperar para o código sair. */
    public function test_the_wrong_email_is_corrected_without_filling_everything_again(): void
    {
        $this->signupReady();
        $this->get(route('signup', ['corrigir' => 1]))->assertInertia(fn ($p) => $p->where('step', 'email')->where('correcting', false));
        $this->post(route('signup.start'), ['email' => 'errado@teste.test']);
        $this->get(route('signup', ['corrigir' => 1]))->assertInertia(fn ($p) => $p->where('step', 'details')->where('correcting', false));
        $this->post(route('signup.details'), self::DETAILS + ['company' => 'Empresa Nova']);
        $old = $this->lastSignupCode();
        $started = fn () => (int) DB::table('site_metrics')->where('kind', 'signup')->sum('count');
        $before = $started();

        $this->get(route('signup', ['corrigir' => 1]))->assertInertia(fn ($p) => $p->where('step', 'email')->where('correcting', true)->where('email', 'errado@teste.test'));
        // Sem mudar o endereço, a pessoa volta ao código que já tem.
        $this->post(route('signup.start'), ['email' => 'errado@teste.test', 'correcting' => true])->assertRedirect(route('signup'))->assertSessionMissing('success');
        Mail::assertSentCount(1);

        $this->post(route('signup.start'), ['email' => ' Certo@teste.test', 'correcting' => true])->assertRedirect(route('signup'))->assertSessionHas('success', 'Código enviado para certo@teste.test.');
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'code')->where('correcting', false)->where('email', 'certo@teste.test')->where('details.company', 'Empresa Nova'));
        $this->assertSame(['certo@teste.test'], Signup::pluck('email')->all());
        $this->assertSame($before, $started(), 'corrigir não é outro cadastro iniciado');
        if ($old !== $this->lastSignupCode()) {
            $this->post(route('signup.verify'), ['code' => $old])->assertSessionHasErrors('code');
        }
        $this->post(route('signup.verify'), ['code' => $this->lastSignupCode()])->assertRedirect(route('home'));
        $user = User::where('email', 'certo@teste.test')->sole();
        $this->assertSame(['Nova Pessoa', 'Empresa Nova'], [$user->name, $user->account->name]);
        $this->assertTrue(Hash::check('123456', $user->password), 'a senha digitada antes continua valendo');
        $this->assertFalse(User::where('email', 'errado@teste.test')->exists());
    }

    /** O limite do novo endereço vale na correção, com o motivo no campo; um e-mail que já tem conta leva ao login. */
    public function test_the_correction_keeps_the_limits_and_finds_an_existing_account(): void
    {
        $this->signupReady();
        User::factory()->create(['email' => 'ana@teste.test']);
        $this->post(route('signup.start'), ['email' => 'errado@teste.test']);
        $this->post(route('signup.details'), self::DETAILS);
        foreach (range(1, SignupService::MAX_CODES_PER_EMAIL_DAY) as $i) {
            EmailCode::forceCreate(['purpose' => 'signup', 'subject_type' => 'signup', 'subject_id' => 9000 + $i, 'email' => 'cheio@teste.test', 'code_hash' => str_repeat('0', 64), 'expires_at' => now()->addMinutes(10)]);
        }
        $this->from(route('signup', ['corrigir' => 1]))->post(route('signup.start'), ['email' => 'cheio@teste.test', 'correcting' => true])
            ->assertRedirect(route('signup', ['corrigir' => 1]))->assertSessionHasErrors(['email' => 'Muitos códigos pedidos para este e-mail. Tente de novo amanhã.']);
        $this->get(route('signup', ['corrigir' => 1]))->assertInertia(fn ($p) => $p->where('step', 'email')->where('correcting', true)->where('email', 'cheio@teste.test'));

        $this->post(route('signup.start'), ['email' => 'ana@teste.test', 'correcting' => true])->assertRedirect(route('signup'));
        $this->get(route('signup'))->assertInertia(fn ($p) => $p->where('step', 'email')->where('existing', 'ana@teste.test')->where('correcting', false));
    }

    public function test_codes_are_limited_per_email_even_with_new_signups_and_per_ip(): void
    {
        $this->signupReady();
        foreach (range(1, SignupService::MAX_CODES_PER_EMAIL_DAY) as $i) {
            $this->post(route('signup.restart'));
            $this->post(route('signup.start'), ['email' => 'alvo@teste.test']);
            $this->post(route('signup.details'), self::DETAILS)->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }
        $this->post(route('signup.restart'));
        $this->post(route('signup.start'), ['email' => 'alvo@teste.test']);
        $this->post(route('signup.details'), self::DETAILS)->assertSessionHasErrors(['signup' => 'Muitos códigos pedidos para este e-mail. Tente de novo amanhã.']);

        foreach (range(SignupService::MAX_CODES_PER_EMAIL_DAY + 1, SignupService::MAX_CODES_PER_IP_HOUR) as $i) {
            $this->post(route('signup.restart'));
            $this->post(route('signup.start'), ['email' => "cadastro{$i}@teste.test"]);
            $this->post(route('signup.details'), self::DETAILS)->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }
        $this->post(route('signup.restart'));
        $this->post(route('signup.start'), ['email' => 'mais-um@teste.test']);
        $this->post(route('signup.details'), self::DETAILS)->assertSessionHasErrors(['signup' => 'Muitos códigos pedidos a partir desta conexão. Tente de novo em uma hora.']);
        $this->assertSame(SignupService::MAX_CODES_PER_IP_HOUR, EmailCode::where('purpose', 'signup')->count());
    }

    /** Os códigos vencidos saem todo dia, com mais de 30 dias, sem devolver nada ao limite de pedidos do dia. */
    public function test_the_daily_cleanup_takes_old_codes_and_keeps_the_limit_of_the_day(): void
    {
        $this->signupReady();
        foreach ([EmailCode::class => 'email', SmsCode::class => 'phone', WhatsappCode::class => 'phone'] as $model => $column) {
            foreach (['antigo' => 31, 'recente' => 29] as $code => $days) {
                $model::create(['purpose' => 'signing', 'subject_type' => 'recipient', 'subject_id' => 1, $column => '5511987654321', 'code_hash' => $code, 'expires_at' => now()])
                    ->forceFill(['created_at' => now()->subDays($days)])->save();
            }
        }
        $ask = function () {
            $this->post(route('signup.restart'));
            $this->post(route('signup.start'), ['email' => 'alvo@teste.test']);

            return $this->post(route('signup.details'), self::DETAILS);
        };
        foreach (range(1, SignupService::MAX_CODES_PER_EMAIL_DAY) as $i) {
            $ask()->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }

        $this->artisan('signup:prune')->assertSuccessful();
        $cleanup = collect(app(Schedule::class)->events())->sole(fn (Event $e) => str_contains((string) $e->command, 'model:prune') && $e->expression === '10 4 * * *');
        preg_match_all("/--model='([^']+)'/", (string) $cleanup->command, $models);
        $this->artisan('model:prune', ['--model' => $models[1]])->assertSuccessful();

        $this->assertSame([SignupService::MAX_CODES_PER_EMAIL_DAY + 1, 1, 1], [EmailCode::count(), SmsCode::count(), WhatsappCode::count()]);
        $this->assertFalse(EmailCode::where('code_hash', 'antigo')->exists());
        $ask()->assertSessionHasErrors(['signup' => 'Muitos códigos pedidos para este e-mail. Tente de novo amanhã.']);
    }

    public function test_completion_rechecks_the_email_and_the_signup_switch(): void
    {
        $this->signupReady();
        $this->post(route('signup.start'), ['email' => 'dupla@teste.test']);
        $this->post(route('signup.details'), self::DETAILS)->assertSessionHasNoErrors();
        // Outro cadastro com o mesmo e-mail terminou antes: este não cria a segunda conta.
        User::factory()->create(['email' => 'dupla@teste.test']);
        $this->post(route('signup.verify'), ['code' => $this->lastSignupCode()])->assertSessionHasErrors(['code' => 'Este e-mail já tem uma conta. Entre com ele ou recupere a senha.']);
        $this->assertGuest();

        // Cadastro desligado pelo Superadmin depois do código enviado: a conta não nasce e nada mais é enviado.
        $this->post(route('signup.restart'));
        $this->post(route('signup.start'), ['email' => 'desligado@teste.test']);
        $this->post(route('signup.details'), self::DETAILS)->assertSessionHasNoErrors();
        $code = $this->lastSignupCode();
        $this->travel(61)->seconds();
        Setting::put('signup.enabled', '0');
        $sent = EmailCode::count();
        $this->post(route('signup.resend'))->assertSessionHasErrors(['code' => 'O cadastro está indisponível no momento. Tente mais tarde.']);
        $this->assertSame($sent, EmailCode::count());
        $this->post(route('signup.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertFalse(User::where('email', 'desligado@teste.test')->exists());
        $this->assertNull(Signup::where('email', 'desligado@teste.test')->value('completed_at'));
    }

    public function test_signup_prune_removes_only_unfinished_registrations_older_than_seven_days(): void
    {
        $this->freezeTime();
        $old = Signup::create(['email' => 'antigo@teste.test']);
        $boundary = Signup::create(['email' => 'limite@teste.test']);
        $completed = Signup::create(['email' => 'concluido@teste.test', 'completed_at' => now()->subDays(8)]);
        $old->forceFill(['created_at' => now()->subDays(7)->subSecond()])->save();
        $boundary->forceFill(['created_at' => now()->subDays(7)])->save();
        $completed->forceFill(['created_at' => now()->subDays(8)])->save();

        $this->artisan('signup:prune')->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($boundary);
        $this->assertModelExists($completed);
    }

    public function test_superadmin_configures_public_signup_in_general_settings(): void
    {
        $plan = Plan::factory()->create(['name' => 'Starter', 'price' => 0]);
        $sa = User::factory()->superadmin()->create();
        $this->actingAs($sa)->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('settings.signup_enabled', false)->where('signup.url', route('signup'))->has('signup.issues'));
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'signup_enabled' => true, 'signup_terms_url' => 'nao-e-url'])->assertSessionHasErrors('signup_terms_url');
        // O plano das novas contas é escolhido em Planos (módulo Planos); Configurações gerais ignora o campo antigo.
        $this->put(route('superadmin.plans.signup'), ['plan_id' => $plan->id])->assertSessionHas('success');
        $this->assertTrue(ActivityLog::where('action', 'signup_plan_changed')->where('target_id', $plan->id)->exists());
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign', 'signup_enabled' => true, 'signup_plan_id' => null, 'signup_terms_url' => 'https://odsign.test/termos', 'signup_privacy_url' => null])->assertSessionHas('success');
        $signup = app(SignupService::class);
        $this->assertTrue($signup->enabled());
        $this->assertSame($plan->id, $signup->plan()->id);
        $this->get(route('superadmin.plans.index'))->assertInertia(fn ($p) => $p->where('signup.plan_id', $plan->id)->where('signup.default_plan', 'Starter'));
        $this->get(route('superadmin.settings.general'))->assertInertia(fn ($p) => $p->where('signup.default_plan', 'Starter')->missing('settings.signup_plan_id'));
        $this->put(route('superadmin.plans.signup'), ['plan_id' => Plan::factory()->create(['active' => false])->id])->assertSessionHasErrors('plan_id');
        $this->assertSame('https://odsign.test/termos', $signup->termsUrl());
        // Salvar sem os campos do cadastro (outra tela/versão) não desliga o cadastro.
        $this->post(route('superadmin.system.settings'), ['app_name' => 'ODSign'])->assertSessionHas('success');
        $this->assertTrue($signup->enabled());
    }

    public function test_superadmin_previews_the_signup_with_the_optional_phone_and_nothing_is_saved_or_sent(): void
    {
        $this->signupReady();
        $preview = fn (array $query = []) => $this->get(route('superadmin.settings.signup.preview', $query));
        $preview()->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create());
        $preview()->assertForbidden();

        $this->actingAs($sa = User::factory()->superadmin()->create());
        $before = $sa->fresh()->getAttributes();
        foreach (['email' => 'email', 'details' => 'details', 'code' => 'code', 'existing' => 'email', 'outra' => 'email'] as $step => $shown) {
            $preview(['etapa' => $step])->assertInertia(fn ($p) => $p->component('Auth/Signup')->where('preview', true)->where('step', $shown)->where('google', null)->where('existing', $step === 'existing' ? 'maria.exemplo@gmail.com' : null));
        }
        $preview(['etapa' => 'email', 'corrigir' => 1])->assertInertia(fn ($p) => $p->where('step', 'email')->where('correcting', true));
        $preview(['etapa' => 'details', 'google' => 1])->assertInertia(fn ($p) => $p->where('step', 'details')->where('google.email', 'maria.exemplo@gmail.com'));
        // Depois do cadastro, o Início com o convite para confirmar o celular.
        $preview(['etapa' => 'home'])->assertInertia(fn ($p) => $p->component('Home')->where('preview.name', 'Maria')->where('phoneInvite', true)->where('plan.name', 'Starter')->where('usage.limit', 5));
        $preview(['etapa' => 'home', 'convite' => 0])->assertInertia(fn ($p) => $p->component('Home')->where('phoneInvite', false));
        $preview(['etapa' => 'phone'])->assertInertia(fn ($p) => $p->component('Auth/VerifyPhone')->where('preview', true)->where('optional', true)->where('step', 'phone')->has('channels', 2));
        foreach (['whatsapp' => 'whatsapp', 'sms' => 'sms', 'outro' => 'whatsapp'] as $channel => $via) {
            $preview(['etapa' => 'phone-code', 'canal' => $channel])->assertInertia(fn ($p) => $p->component('Auth/VerifyPhone')->where('step', 'code')->where('via', $via));
        }

        $this->assertSame([0, 0, 0, 0], [Signup::count(), EmailCode::count(), SmsCode::count(), WhatsappCode::count()]);
        $this->assertSame($before, $sa->fresh()->getAttributes());
        Mail::assertNothingOutgoing();
    }
}
