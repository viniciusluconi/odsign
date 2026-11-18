<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Deploy\ReleaseService;
use App\Services\Host\HostAgent;
use App\Services\SignupService;
use App\Services\SystemInfo;
use App\Support\Branding;
use App\Support\SiteDrafts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Superadmin > Configurações: "Configurações gerais" (nome, marca, remetente) e "Detalhes da VPS" (nome do host e DNS editáveis). */
class SettingsController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('superadmin.settings.general');
    }

    public function general(SignupService $signup): Response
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
            ],
            // Páginas novas do site, em rascunho até o dono publicar (SiteDrafts), com o link de prévia de cada uma.
            'drafts' => collect(SiteDrafts::PAGES)->map(fn ($title, $key) => ['key' => $key, 'title' => $title, 'path' => SiteDrafts::PATHS[$key], 'published' => SiteDrafts::published($key), 'preview' => SiteDrafts::previewUrl($key)])->values(),
            'signup' => [
                'url' => route('signup'),
                // O plano das novas contas é escolhido em Planos (módulo Planos); aqui só aparece.
                'default_plan' => $signup->plan()?->name,
                'issues' => $signup->issues(),
            ],
        ]);
    }

    /** Publica ou volta para rascunho uma página nova do site (SiteDrafts). */
    public function publishDraft(Request $request): RedirectResponse
    {
        $data = $request->validate(['key' => ['required', Rule::in(array_keys(SiteDrafts::PAGES))], 'published' => ['required', 'boolean']]);
        SiteDrafts::setPublished($data['key'], (bool) $data['published']);
        ActivityLog::record('site_page_published', null, ['page' => $data['key'], 'published' => (bool) $data['published']], SiteDrafts::PAGES[$data['key']]);

        return back()->with('success', $data['published'] ? 'Página publicada no site.' : 'Página de volta para rascunho.');
    }

    /**
     * Pré-visualização do cadastro público (etapas 1, 2 e 3) com dados de exemplo, para o Superadmin conferir antes
     * de abrir ao público. Nada é enviado nem gravado: a página recebe preview = true e não envia os formulários.
     */
    public function signupPreview(Request $request, SignupService $signup): Response
    {
        $step = in_array($request->query('etapa'), ['email', 'details', 'code', 'existing'], true) ? $request->query('etapa') : 'email';

        return Inertia::render('Auth/Signup', [
            'step' => $step === 'existing' ? 'email' : $step,
            'available' => true,
            'existing' => $step === 'existing' ? 'maria@empresa.com.br' : null,
            'email' => 'maria@empresa.com.br',
            'details' => ['first_name' => 'Maria', 'last_name' => 'Silva', 'company' => 'Imobiliária Exemplo', 'phone' => '5511987654321'],
            'masked' => '+55 11 •••••-4321',
            'resendIn' => 42,
            'ttl' => 10,
            'plan' => $signup->plan()?->only(['name', 'max_users', 'max_envelopes_month']),
            'termsUrl' => $signup->termsUrl(),
            'privacyUrl' => $signup->privacyUrl(),
            'preview' => true,
        ]);
    }

    /**
     * Aba Sistema: uso da VPS (gráficos, consultados a cada 5 s em superadmin.resources), saúde dos serviços, integrações,
     * ações, erros e versões (o antigo bloco Sistema do Painel) e a saúde da plataforma: jobs com falha e provas dos
     * envelopes pendentes ou com falha.
     */
    public function system(SystemInfo $info, ReleaseService $releases): Response
    {
        return Inertia::render('Superadmin/Settings/System', [
            'resources' => $info->resources(),
            'system' => SystemController::panelData($info, $releases),
            'failedJobs' => HealthController::failedJobs(),
            'proofs' => HealthController::proofs(),
        ]);
    }

    public function vps(SystemInfo $info, HostAgent $agent): Response
    {
        return Inertia::render('Superadmin/Settings/Vps', [
            'vps' => $info->vps(),
            'agent' => ['installed' => $agent->installed(), 'max_dns' => HostAgent::MAX_DNS],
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
