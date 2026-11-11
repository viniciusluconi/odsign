<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Signup;
use App\Models\SmsCode;
use App\Models\User;
use App\Services\SignupService;
use App\Services\Sms\SmsCodes;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Cadastro público em 3 etapas, como o trial do DocuSign: 1/3 e-mail ("Experimente o OdSign gratuitamente"),
 * 2/3 dados (nome, celular, empresa e senha) e 3/3 código de 6 dígitos por SMS. As etapas 2 e 3 aparecem sobre
 * o app desfocado. A conta só é criada (e o acesso liberado) depois do código certo.
 */
class SignupController extends Controller
{
    protected const SESSION = 'signup.id';

    public function __construct(protected SignupService $signups, protected SmsCodes $codes) {}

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

    public function show(Request $request): Response
    {
        // Plano escolhido no site (/contratar/{plano} ou ?plano=): a conta nasce no plano do cadastro e, ao terminar,
        // a pessoa vai para Plano e cobrança com ele selecionado.
        if ($request->filled('plano') && ($chosen = Plan::where('active', true)->where('is_public', true)->find((int) $request->query('plano')))) {
            $request->session()->put(CheckoutController::SESSION, $chosen->id);
        }
        $chosen = ($id = $request->session()->get(CheckoutController::SESSION)) ? Plan::where('active', true)->where('is_public', true)->find($id) : null;
        $signup = $this->current($request);
        $pending = $signup?->hasDetails() ? $this->codes->pending('signup', $signup) : null;
        $step = match (true) {
            ! $signup => 'email',
            $pending && ! $request->session()->get('signup.editing') => 'code',
            default => 'details',
        };

        return Inertia::render('Auth/Signup', [
            'step' => $step,
            'available' => $this->signups->available(),
            'existing' => session('signup_existing'),
            'email' => $signup?->email,
            'details' => $signup ? ['first_name' => $signup->first_name, 'last_name' => $signup->last_name, 'company' => $signup->company, 'phone' => $signup->phone] : null,
            'masked' => $signup?->phone ? Phone::mask($signup->phone) : null,
            'resendIn' => $signup ? $this->codes->cooldown('signup', $signup) : 0,
            'ttl' => SmsCodes::TTL_MINUTES,
            'plan' => $this->signups->plan()?->only(['name', 'max_users', 'max_envelopes_month']),
            'chosenPlan' => $chosen && (float) $chosen->price > 0 ? ['name' => $chosen->name, 'cycle' => $chosen->cycle, 'price' => (float) $chosen->price] : null,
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
        if (User::withTrashed()->where('email', $email)->exists()) {
            $request->session()->forget([self::SESSION, 'signup.editing']);

            return redirect()->route('signup')->with('signup_existing', $email);
        }
        $signup = $this->current($request);
        if (! $signup || $signup->email !== $email) {
            $signup = Signup::create(['email' => $email, 'ip' => $request->ip(), 'user_agent' => mb_substr((string) $request->userAgent(), 0, 255)]);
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
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:80'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', Phone::rule()],
            'password' => ['required', Password::defaults()],
        ], [], ['first_name' => 'nome', 'last_name' => 'sobrenome', 'company' => 'empresa', 'phone' => 'celular', 'password' => 'senha']);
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
        $signup->fill(collect($data)->only(['first_name', 'last_name', 'company'])->map(fn ($v) => $v === null ? null : trim($v))->all() + ['phone' => $phone, 'password' => $data['password']]);
        if ($signup->isDirty('phone')) {
            // Outro número: o código enviado ao anterior deixa de valer.
            SmsCode::where(['purpose' => 'signup', 'subject_type' => 'signup', 'subject_id' => $signup->id])->whereNull('consumed_at')->update(['consumed_at' => now()]);
        }
        $signup->save();

        return $this->sendCode($request, $signup, 'phone');
    }

    /** 3/3: confere o código; certo, cria a conta, entra e libera o app. */
    public function verify(Request $request): RedirectResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
        }
        $request->validate(['code' => ['required', 'string', 'max:12']], [], ['code' => 'código']);
        try {
            $row = $this->codes->verify('signup', $signup, (string) $request->input('code'));
            // O celular confirmado é o que recebeu o código.
            $signup->forceFill(['phone' => $row->phone])->save();
            $user = $this->signups->complete($signup);
        } catch (RuntimeException $e) {
            return back()->withErrors(['code' => $e->getMessage()]);
        }
        $request->session()->forget([self::SESSION, 'signup.editing']);
        Auth::login($user, true);
        $request->session()->regenerate();
        $welcome = 'Conta criada e celular confirmado. Boas-vindas ao '.config('app.name').'!';
        $chosen = ($id = $request->session()->pull(CheckoutController::SESSION)) ? Plan::find($id) : null;
        $request->session()->forget('url.intended');
        if ($chosen && (float) $chosen->price > 0) {
            return redirect()->route('settings.plan', ['plano' => $chosen->id])->with('success', $welcome.' Agora é só concluir a contratação do plano escolhido.');
        }

        return redirect()->route('home')->with('success', $welcome);
    }

    public function resend(Request $request): RedirectResponse
    {
        $signup = $this->current($request);
        if (! $signup || ! $signup->hasDetails()) {
            return redirect()->route('signup');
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
        $request->session()->forget([self::SESSION, 'signup.editing']);

        return redirect()->route('signup');
    }

    protected function sendCode(Request $request, Signup $signup, string $errorField): RedirectResponse
    {
        try {
            $this->signups->guardSms((string) $signup->phone, $request->ip());
            $this->codes->send('signup', $signup, (string) $signup->phone, ['signup_id' => $signup->id], ['nome' => $signup->first_name]);
        } catch (RuntimeException $e) {
            return back()->withErrors([$errorField => $e->getMessage()]);
        }
        $request->session()->forget('signup.editing');

        return redirect()->route('signup')->with('success', 'Código enviado por SMS para '.Phone::mask((string) $signup->phone).'.');
    }
}
