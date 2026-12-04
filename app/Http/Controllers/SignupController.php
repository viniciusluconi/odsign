<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\GoogleController;
use App\Models\Plan;
use App\Models\Signup;
use App\Models\SmsCode;
use App\Models\User;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\GoogleProfile;
use App\Services\Auth\LoginHandoffs;
use App\Services\Marketing\SiteMetrics;
use App\Services\SignupService;
use App\Services\SignupWhatsApp;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\SignupOrigin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Cadastro público em 3 etapas, como o trial do DocuSign: 1/3 e-mail ("Experimente o ODSign gratuitamente"),
 * 2/3 dados (nome, celular, empresa e senha) e 3/3 confirmação do celular: pelo WhatsApp (botão Confirmar no modelo
 * confirmacao_cadastro, SignupWhatsApp), quando ligada e pronta, ou pelo código de 6 dígitos por SMS. As etapas 2 e 3 aparecem sobre
 * o app desfocado. A conta só é criada (e o acesso liberado) depois do código certo.
 */
class SignupController extends Controller
{
    protected const SESSION = 'signup.id';

    /** Sessão: id do cadastro cuja senha é a aleatória do cadastro pelo Google (a pessoa não a conhece). */
    protected const GOOGLE_PASSWORD = 'signup.google_password';

    /** Sessão: a pessoa preferiu o código por SMS à confirmação pelo WhatsApp. */
    protected const SMS = 'signup.sms';

    public function __construct(protected SignupService $signups, protected SmsCodes $codes, protected LoginHandoffs $handoffs, protected SignupWhatsApp $whatsapp) {}

    /** Cadastro em andamento nesta sessão (expirado ou concluído é descartado). */
    protected function current(Request $request): ?Signup
    {
        $signup = ($id = $request->session()->get(self::SESSION)) ? Signup::find($id) : null;
        if ($signup && ($signup->completed_at || $signup->expired())) {
            $request->session()->forget([self::SESSION, 'signup.editing']);

            return null;
        }

        return $signup;
    }

    /**
     * Cadastro começado pelo "Continuar com o Google" (GoogleController): e-mail confirmado pelo Google e nome
     * preenchidos, sem senha (fica aleatória). Vale por 30 minutos.
     *
     * @return array<string, mixed>|null
     */
    protected function google(Request $request): ?array
    {
        $google = $request->session()->get(GoogleController::SIGNUP);
        if (! is_array($google) || empty($google['email']) || empty($google['sub']) || (int) ($google['at'] ?? 0) < now()->subMinutes(30)->getTimestamp()) {
            return null;
        }

        return $google;
    }

    public function show(Request $request): Response
    {
        // Plano escolhido no site (/contratar/{plano} ou ?plano=): a conta nasce no plano do cadastro e, ao terminar,
        // a pessoa vai para Plano e cobrança com ele selecionado.
        if ($request->filled('plano') && ($chosen = Plan::where('active', true)->where('is_public', true)->find((int) $request->query('plano')))) {
            $request->session()->put(CheckoutController::SESSION, $chosen->id);
        }
        $chosen = ($id = $request->session()->get(CheckoutController::SESSION)) ? Plan::where('active', true)->where('is_public', true)->find($id) : null;
        // De onde veio o cadastro (campanha UTM e endereço de chegada, App\Support\SignupOrigin): na sessão até o
        // cadastro começar e, depois, no próprio cadastro.
        SignupOrigin::remember($request);
        $signup = $this->current($request);
        if ($signup && ! $signup->origin && ($origin = SignupOrigin::stored($request))) {
            $signup->update(['origin' => $origin]);
        }
        $google = $this->google($request);
        $pending = $signup?->hasDetails() ? $this->codes->pending('signup', $signup) : null;
        $editing = (bool) $request->session()->get('signup.editing');
        $viaWhatsapp = $signup?->hasDetails() && ! $request->session()->get(self::SMS) ? $this->whatsapp->status($signup) : null;
        $step = match (true) {
            ! $signup => 'email',
            $viaWhatsapp && ! $editing => 'whatsapp',
            $pending && ! $editing => 'code',
            default => 'details',
        };

        return Inertia::render('Auth/Signup', [
            'step' => $step,
            'available' => $this->signups->available(),
            'existing' => session('signup_existing'),
            'email' => $signup?->email ?? $google['email'] ?? null,
            'details' => $signup ? ['first_name' => $signup->first_name ?? ($google['given_name'] ?? null), 'last_name' => $signup->last_name ?? ($google['family_name'] ?? null), 'company' => $signup->company, 'phone' => $signup->phone] : null,
            // Cadastro pelo Google: e-mail travado (já confirmado) e sem senha.
            'google' => $google ? ['email' => $google['email'], 'name' => $google['name'] ?? ''] : null,
            // A conta que vai nascer segue o padrão global de Entrar com o Google.
            'googleLogin' => app(GoogleOAuth::class)->configured() && app(GoogleLogin::class)->forNewAccounts(),
            'masked' => $signup?->phone ? Phone::mask($signup->phone) : null,
            // Confirmação pelo WhatsApp: a tela consulta a situação até o toque em Confirmar.
            'whatsapp' => $step === 'whatsapp' ? ['status' => $viaWhatsapp, 'resendIn' => $this->whatsapp->cooldown($signup), 'validMinutes' => SignupWhatsApp::VALID_MINUTES, 'sms' => app(SmsService::class)->ready('signup_verification')] : null,
            // A etapa 2 diz por onde a confirmação vai chegar.
            'confirmBy' => $this->whatsapp->available() ? 'whatsapp' : 'sms',
            'resendIn' => $signup ? $this->codes->cooldown('signup', $signup) : 0,
            'ttl' => SmsCodes::TTL_MINUTES,
            // Plano do cadastro (o Starter): com os dias grátis dele.
            'plan' => ($signupPlan = $this->signups->plan()) ? $signupPlan->only(['name', 'max_users', 'max_envelopes_month']) + ['trial_days' => $signupPlan->hasTrial() ? (int) $signupPlan->trial_days : 0, 'free_days' => $signupPlan->freeLimited() ? $signupPlan->freeDays() : 0] : null,
            'chosenPlan' => $chosen && (float) $chosen->price > 0 ? ['name' => $chosen->name, 'cycle' => $chosen->cycle, 'price' => $chosen->effectivePrice()] : null,
            'termsUrl' => $this->signups->termsUrl(),
            'privacyUrl' => $this->signups->privacyUrl(),
        ]);
    }

    /** 1/3: e-mail (e o aceite de novidades). E-mail já cadastrado mostra o "Bem-vindo(a) de volta" com o login. */
    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190'],
            'marketing' => ['boolean'],
            'website' => ['nullable', 'max:0'], // armadilha para robôs (campo escondido)
        ], ['website.max' => 'Não foi possível continuar.'], ['email' => 'e-mail']);
        if (! $this->signups->available()) {
            return back()->with('error', 'O cadastro está indisponível no momento. Tente mais tarde.');
        }
        $email = mb_strtolower(trim($data['email']));
        if ($google = $this->google($request)) {
            $email = (string) $google['email'];
        }
        if (User::query()->where('email', $email)->exists()) {
            $request->session()->forget([self::SESSION, 'signup.editing']);

            return redirect()->route('signup')->with('signup_existing', $email);
        }
        $signup = $this->current($request);
        if (! $signup || $signup->email !== $email) {
            $signup = Signup::create(['email' => $email, 'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255), 'origin' => SignupOrigin::stored($request)]);
            // Cadastro iniciado, para o funil do relatório Origem (somado por dia e origem, sem a pessoa).
            app(SiteMetrics::class)->signupStarted($signup->origin);
        }
        $signup->update(['marketing_opt_in' => (bool) ($data['marketing'] ?? false)]);
        $request->session()->put(self::SESSION, $signup->id);
        $request->session()->forget('signup.editing');

        return redirect()->route('signup');
    }

    /** 2/3: dados da pessoa; envia o código por SMS para o celular informado. */
    public function details(Request $request): RedirectResponse
    {
        $signup = $this->current($request);
        if (! $signup) {
            return redirect()->route('signup');
        }
        $google = $this->google($request);
        $viaGoogle = $google && $google['email'] === $signup->email;
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', Phone::rule()],
            'password' => $viaGoogle ? ['nullable'] : ['required', Password::defaults()],
        ], [], ['first_name' => 'nome', 'last_name' => 'sobrenome', 'company' => 'empresa', 'phone' => 'celular', 'password' => 'senha']);
        if ($viaGoogle) {
            // Entra pelo Google: a senha fica aleatória (dá para criar uma em Esqueci minha senha).
            $data['password'] = $signup->password ? null : Str::random(40);
            if ($data['password'] !== null) {
                $request->session()->put(self::GOOGLE_PASSWORD, $signup->id);
            }
        } else {
            $request->session()->forget(self::GOOGLE_PASSWORD);
        }
        $phone = (string) Phone::normalize($data['phone']);
        if (! SignupService::brazilianMobile($phone)) {
            return back()->withErrors(['phone' => 'Informe um celular brasileiro com DDD (11 dígitos), que recebe SMS.']);
        }
        if (User::where('phone', $phone)->whereNotNull('phone_verified_at')->exists()) {
            return back()->withErrors(['phone' => 'Este celular já está confirmado em outra conta. Entre com ela ou use outro número.']);
        }
        if (! $this->signups->available()) {
            return back()->with('error', 'O cadastro está indisponível no momento. Tente mais tarde.');
        }
        $signup->fill(collect($data)->only(['first_name', 'last_name', 'company'])->map(fn ($v) => $v === null ? null : trim($v))->all() + ['phone' => $phone] + ($data['password'] !== null ? ['password' => $data['password']] : []));
        if ($signup->isDirty('phone')) {
            // Outro número: o código enviado ao anterior e a confirmação pelo WhatsApp deixam de valer.
            SmsCode::where(['purpose' => 'signup', 'subject_type' => 'signup', 'subject_id' => $signup->id])->whereNull('consumed_at')->update(['consumed_at' => now()]);
            $signup->forceFill(['whatsapp_message_id' => null, 'whatsapp_answer' => null, 'whatsapp_answered_at' => null]);
        }
        $signup->save();
        if ($this->whatsapp->available()) {
            $request->session()->forget(self::SMS);

            return $this->sendWhatsapp($request, $signup, 'phone');
        }

        return $this->sendCode($request, $signup, 'phone');
    }

    /** 3/3 pelo WhatsApp: com o toque em Confirmar vindo do celular do cadastro, cria a conta e entra. */
    public function whatsappComplete(Request $request): HttpResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
        }
        if (! $this->whatsapp->confirmed($signup)) {
            return back()->withErrors(['whatsapp' => 'Ainda não recebemos a sua confirmação no WhatsApp. Toque em Confirmar na mensagem do ODSign.']);
        }

        return $this->finish($request, $signup, fn () => (string) $signup->phone, 'whatsapp');
    }

    public function whatsappResend(Request $request): RedirectResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
        }
        if (! $this->whatsapp->available()) {
            return back()->withErrors(['whatsapp' => 'A confirmação pelo WhatsApp está indisponível no momento. Receba um código por SMS.']);
        }
        if ($this->whatsapp->cooldown($signup) > 0) {
            return back()->withErrors(['whatsapp' => 'Aguarde um instante para pedir de novo.']);
        }

        return $this->sendWhatsapp($request, $signup, 'whatsapp');
    }

    /** "Receber um código por SMS": troca a confirmação pelo WhatsApp pelo código. */
    public function useSms(Request $request): RedirectResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
        }
        $request->session()->put(self::SMS, true);
        if ($this->codes->pending('signup', $signup)) {
            return redirect()->route('signup');
        }

        return $this->sendCode($request, $signup, 'whatsapp');
    }

    /**
     * 3/3: confere o código; certo, cria a conta, entra e libera o app (na página certa e com as boas-vindas).
     */
    public function verify(Request $request): HttpResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
        }
        $request->validate(['code' => ['required', 'string', 'max:8192']], [], ['code' => 'código']);

        // O celular confirmado é o que recebeu o código.
        return $this->finish($request, $signup, fn () => $this->codes->verify('signup', $signup, (string) $request->input('code'))->phone, 'code');
    }

    /**
     * Cria a conta com o celular confirmado ($confirm devolve o número ou lança RuntimeException) e entra, na página
     * certa e com as boas-vindas. $errorField recebe o erro da confirmação.
     *
     * @param  callable(): string  $confirm
     */
    protected function finish(Request $request, Signup $signup, callable $confirm, string $errorField): HttpResponse
    {
        $google = $this->google($request);
        $viaGoogle = $google && $google['email'] === $signup->email;
        if (! $viaGoogle && $request->session()->get(self::GOOGLE_PASSWORD) === $signup->id) {
            // A sessão do Google venceu (30 minutos) com a senha aleatória: a conta não nasce com uma senha que ninguém
            // conhece nem com o vínculo. Volta aos dados para criar a senha (a confirmação continua valendo).
            $signup->forceFill(['password' => null])->save();
            $request->session()->forget([self::GOOGLE_PASSWORD, GoogleController::SIGNUP]);
            $request->session()->put('signup.editing', true);

            return redirect()->route('signup')->with('error', 'A confirmação do Google expirou. Crie uma senha para concluir o cadastro.');
        }
        try {
            $signup->forceFill(['phone' => $confirm()])->save();
            $user = $this->signups->complete($signup);
        } catch (RuntimeException $e) {
            return back()->withErrors([$errorField => $e->getMessage()]);
        }
        if ($viaGoogle) {
            // Este Google já ligado a outro usuário (índice único): a conta fica sem o vínculo, sem erro.
            app(GoogleLogin::class)->link($user, GoogleProfile::fromArray($google));
        }
        $request->session()->forget([self::SESSION, 'signup.editing', GoogleController::SIGNUP, self::GOOGLE_PASSWORD, self::SMS]);
        $welcome = 'Conta criada e celular confirmado. Boas-vindas ao '.config('app.name').'!';
        $chosen = ($id = $request->session()->pull(CheckoutController::SESSION)) ? Plan::find($id) : null;
        // A conta nasce sempre no plano do cadastro (o Starter, "Experimente grátis"), com os dias grátis dele.
        $account = $user->account;
        $freeText = $account?->free_until && $account->onFreePlan() ? ' Seu plano '.$account->plan?->name.' é grátis até '.Dates::date($account->free_until->toDateString()).'.' : '';
        // O cupom do link (/contratar/{plano}?cupom= ou o do parceiro) seguiu na origem e vai para a página do plano.
        $coupon = SignupOrigin::normalize($signup->origin)['coupon'] ?? null;
        if ($chosen && (float) $chosen->price > 0) {
            return $this->handoffs->complete($request, $user, 'signup', true, route('settings.plan', array_filter(['plano' => $chosen->id, 'cupom' => $coupon]), false), ['success' => $welcome.$freeText.' Agora é só concluir a contratação do plano escolhido.']);
        }

        return $this->handoffs->complete($request, $user, 'signup', true, route('home', [], false), ['success' => $welcome.$freeText]);
    }

    public function resend(Request $request): RedirectResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
        }

        if (! $this->signups->available()) {
            return back()->withErrors(['code' => 'O cadastro está indisponível no momento. Tente mais tarde.']);
        }

        return $this->sendCode($request, $signup, 'code');
    }

    /** Volta para a etapa 2 (corrigir o celular ou os dados). */
    public function edit(Request $request): RedirectResponse
    {
        if ($this->current($request)) {
            $request->session()->put('signup.editing', true);
        }

        return redirect()->route('signup');
    }

    /** "Usar um endereço de e-mail diferente": descarta o cadastro desta sessão. */
    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget([self::SESSION, 'signup.editing', GoogleController::SIGNUP, self::GOOGLE_PASSWORD, self::SMS]);

        return redirect()->route('signup');
    }

    protected function sendWhatsapp(Request $request, Signup $signup, string $errorField): RedirectResponse
    {
        $lock = Cache::lock('signup-whatsapp-phone:'.hash('sha256', (string) $signup->phone), 60);
        if (! $lock->get()) {
            return back()->withErrors([$errorField => 'Já há um envio em andamento para este celular. Aguarde um instante.']);
        }
        try {
            $this->whatsapp->send($signup, $request->ip());
        } catch (RuntimeException $e) {
            return back()->withErrors([$errorField => $e->getMessage()]);
        } finally {
            $lock->release();
        }
        $request->session()->forget('signup.editing');

        return redirect()->route('signup')->with('success', 'Mensagem enviada pelo WhatsApp para '.Phone::mask((string) $signup->phone).'.');
    }

    protected function sendCode(Request $request, Signup $signup, string $errorField): RedirectResponse
    {
        $phone = (string) $signup->phone;
        $lock = Cache::lock('signup-sms-phone:'.hash('sha256', $phone), 120);
        if (! $lock->get()) {
            return back()->withErrors([$errorField => 'Já há um envio em andamento para este celular. Aguarde um instante.']);
        }
        try {
            $this->signups->guardSms($phone, $request->ip());
            $this->codes->send('signup', $signup, $phone, ['signup_id' => $signup->id], ['nome' => $signup->first_name]);
        } catch (RuntimeException $e) {
            return back()->withErrors([$errorField => $e->getMessage()]);
        } finally {
            $lock->release();
        }
        $request->session()->forget('signup.editing');

        return redirect()->route('signup')->with('success', 'Código enviado por SMS para '.Phone::mask((string) $signup->phone).'.');
    }
}
