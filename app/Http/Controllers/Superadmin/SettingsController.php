<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Auth\GoogleLogin;
use App\Services\Auth\GoogleOAuth;
use App\Services\Host\HostAgent;
use App\Services\Links\FreeLinks;
use App\Services\PhoneVerification;
use App\Services\SignupService;
use App\Services\SystemInfo;
use App\Services\Verification\VerificationCodes;
use App\Support\Branding;
use App\Support\Hosting;
use App\Support\Phone;
use App\Support\ShortLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Superadmin > Configurações: "Configurações gerais" (nome, marca, remetente) e "Detalhes da VPS" (nome do host e DNS editáveis). */
class SettingsController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('superadmin.settings.general');
    }

    public function general(SignupService $signup, FreeLinks $links): Response
    {
        return Inertia::render('Superadmin/Settings/General', [
            'settings' => [
                'app_name' => Setting::get('app.name', config('app.name')),
                'mail_from_address' => Setting::get('mail.from_address', config('mail.from.address')),
                'mail_from_name' => Setting::get('mail.from_name', config('mail.from.name')),
                'mail_contact_url' => Setting::get('mail.contact_url'),
                'mail_support_url' => Setting::get('mail.support_url'),
                'mail_report_url' => Setting::get('mail.report_url'),
                'logo_url' => Branding::logoUrl(),
                'superadmin_logo_url' => Branding::logoUrl('superadmin'),
                'favicon_url' => Branding::logoUrl('favicon'),
                'superadmin_favicon_url' => Branding::logoUrl('superadmin_favicon'),
                'signup_enabled' => $signup->enabled(),
                'signup_terms_url' => Setting::get('signup.terms_url'),
                'signup_privacy_url' => Setting::get('signup.privacy_url'),
                'short_links' => ShortLink::on(),
                'free_links' => FreeLinks::on(),
            ],
            // Domínio curto (ods.li): só com ele no ar há o que ligar.
            'shortDomain' => ShortLink::domain(),
            'freeLinks' => ['limit' => FreeLinks::LIMIT, 'issues' => $links->issues()],
            'signup' => [
                'url' => route('signup'),
                // O plano das novas contas é escolhido em Planos (módulo Planos); aqui só aparece.
                'default_plan' => $signup->plan()?->name,
                'issues' => $signup->issues(),
            ],
        ]);
    }

    /**
     * Pré-visualização do cadastro público com dados de exemplo: as três etapas e, depois delas, o Início com o convite para confirmar
     * o celular e a confirmação, que é opcional. Nada é enviado nem gravado: as páginas recebem `preview`, e os botões só levam à
     * etapa seguinte.
     */
    public function signupPreview(Request $request, SignupService $signup): Response
    {
        $step = in_array($request->query('etapa'), ['email', 'details', 'code', 'existing', 'home', 'phone', 'phone-code'], true) ? $request->query('etapa') : 'email';
        $plan = $signup->plan();
        if ($step === 'home') {
            return Inertia::render('Home', [
                'preview' => ['name' => 'Maria'],
                'phoneInvite' => $request->boolean('convite', true),
                'tasks' => [], 'attention' => [], 'pending' => ['tasks' => 0, 'attention' => 0], 'progress' => [], 'recent' => [], 'articles' => [],
                'plan' => $plan ? ['name' => $plan->name, 'status' => 'free', 'until' => $plan->freeLimited() ? now()->addDays($plan->freeDays())->toDateString() : null, 'used' => 0, 'limit' => $plan->max_envelopes_month] : null,
                'usage' => ['sent' => 0, 'overage' => 0, 'limit' => $plan?->max_envelopes_month, 'amount' => null, 'free' => 0],
            ]);
        }
        if (in_array($step, ['phone', 'phone-code'], true)) {
            $channel = $request->query('canal') === 'sms' ? 'sms' : 'whatsapp';

            return Inertia::render('Auth/VerifyPhone', [
                'preview' => true,
                'optional' => true,
                'signsIn' => true,
                'phone' => null,
                'masked' => Phone::mask('5511992345678'),
                'step' => $step === 'phone' ? 'phone' : 'code',
                'resendIn' => 42,
                'available' => true,
                'channel' => $channel,
                'via' => $channel,
                'channels' => collect(PhoneVerification::LABELS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
                'changing' => false,
                'current' => null,
                'passwordRequired' => false,
                'impersonating' => false,
                'ttl' => VerificationCodes::TTL_MINUTES,
            ]);
        }
        // Pelo Continuar com o Google, o e-mail já vem confirmado: sem senha e sem código.
        $google = $step === 'details' && $request->boolean('google');

        return Inertia::render('Auth/Signup', [
            'step' => $step === 'existing' ? 'email' : $step,
            'available' => true,
            'existing' => $step === 'existing' ? 'maria.exemplo@gmail.com' : null,
            'correcting' => $step === 'email' && $request->boolean('corrigir'),
            'email' => 'maria.exemplo@gmail.com',
            'details' => ['first_name' => 'Maria', 'last_name' => 'Silva', 'company' => 'Imobiliária Exemplo'],
            'google' => $google ? ['email' => 'maria.exemplo@gmail.com', 'name' => 'Maria Silva'] : null,
            'googleLogin' => app(GoogleOAuth::class)->configured() && app(GoogleLogin::class)->forNewAccounts(),
            'resendIn' => 42,
            'ttl' => VerificationCodes::TTL_MINUTES,
            'plan' => $plan ? $plan->only(['name', 'max_users', 'max_envelopes_month']) + ['free_days' => $plan->freeLimited() ? $plan->freeDays() : 0] : null,
            'termsUrl' => $signup->termsUrl(),
            'privacyUrl' => $signup->privacyUrl(),
            'preview' => true,
        ]);
    }

    public function vps(SystemInfo $info, HostAgent $agent): Response
    {
        return Inertia::render('Superadmin/Settings/Vps', [
            'vps' => $info->vps(),
            'agent' => ['installed' => $agent->installed(), 'max_dns' => HostAgent::MAX_DNS, 'shared' => Hosting::shared()],
            'requests' => $agent->requests(),
        ]);
    }

    /** Situação dos pedidos (consultada enquanto há um em andamento) e os valores atuais da VPS. */
    public function status(SystemInfo $info, HostAgent $agent): JsonResponse
    {
        return response()->json(['requests' => $agent->requests(), 'vps' => $info->vps()]);
    }

    public function hostname(Request $request, HostAgent $agent): RedirectResponse
    {
        $request->validate(['hostname' => ['required', 'string', 'max:253']], [], ['hostname' => 'nome do host']);
        $host = $agent->normalizeHostname($request->string('hostname'));
        $agent->request($request->user(), 'hostname', $host);
        ActivityLog::record('host_hostname', null, [], $host);

        return back()->with('success', 'Pedido enviado ao servidor: nome do host → '.$host.'.');
    }

    public function dns(Request $request, HostAgent $agent): RedirectResponse
    {
        $request->validate(['servers' => ['required', 'array', 'max:'.HostAgent::MAX_DNS], 'servers.*' => ['nullable', 'string', 'max:45']]);
        $servers = $agent->normalizeDns($request->input('servers', []));
        $agent->request($request->user(), 'dns', implode(' ', $servers));
        ActivityLog::record('host_dns', null, [], implode(', ', $servers));

        return back()->with('success', 'Pedido enviado ao servidor: DNS → '.implode(', ', $servers).'.');
    }
}
