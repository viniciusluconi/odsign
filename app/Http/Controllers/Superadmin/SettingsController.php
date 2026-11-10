<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\Host\HostAgent;
use App\Services\SystemInfo;
use App\Support\Branding;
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

    public function general(): Response
    {
        return Inertia::render('Superadmin/Settings/General', [
            'settings' => [
                'app_name' => Setting::get('app.name', config('app.name')),
                'mail_from_address' => Setting::get('mail.from_address', config('mail.from.address')),
                'mail_from_name' => Setting::get('mail.from_name', config('mail.from.name')),
                'logo_url' => Branding::logoUrl(),
                'superadmin_logo_url' => Branding::logoUrl('superadmin'),
                'favicon_url' => Branding::logoUrl('favicon'),
                'superadmin_favicon_url' => Branding::logoUrl('superadmin_favicon'),
            ],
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
