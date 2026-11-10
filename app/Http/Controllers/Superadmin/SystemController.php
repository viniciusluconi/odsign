<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\SystemInfo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Painel de sistema: apenas ações predefinidas, sem terminal. */
class SystemController extends Controller
{
    public const ACTIONS = [
        'clear-cache' => 'Limpar cache',
        'restart-workers' => 'Reiniciar workers',
        'retry-failed' => 'Reprocessar jobs falhos',
        'maintenance-on' => 'Ativar modo manutenção',
        'maintenance-off' => 'Desativar modo manutenção',
    ];

    public function index(SystemInfo $info): Response
    {
        return Inertia::render('Superadmin/System', [
            'health' => $info->health(),
            'details' => $info->details(),
            'errors' => $info->recentErrors(),
            'actions' => self::ACTIONS,
            'settings' => [
                'app_name' => Setting::get('app.name', config('app.name')),
                'mail_from_address' => Setting::get('mail.from_address', config('mail.from.address')),
                'mail_from_name' => Setting::get('mail.from_name', config('mail.from.name')),
                'logo_url' => Setting::get('app.logo_url'),
            ],
            'maintenanceSecret' => session('maintenanceSecret'),
        ]);
    }

    public function action(string $action)
    {
        abort_unless(isset(self::ACTIONS[$action]), 404);
        $secret = null;
        switch ($action) {
            case 'clear-cache':
                Artisan::call('optimize:clear');
                break;
            case 'restart-workers':
                Artisan::call('queue:restart');
                break;
            case 'retry-failed':
                Artisan::call('queue:retry', ['id' => ['all']]);
                break;
            case 'maintenance-on':
                $secret = Str::random(24);
                Artisan::call('down', ['--secret' => $secret, '--render' => 'errors::503']);
                break;
            case 'maintenance-off':
                Artisan::call('up');
                break;
        }
        ActivityLog::record('system_'.$action, null, [], self::ACTIONS[$action]);

        $msg = self::ACTIONS[$action].': concluído.';
        if ($secret) {
            $msg .= ' Acesso administrativo durante a manutenção: '.url($secret);
        }

        return back()->with('success', $msg)->with('maintenanceSecret', $secret);
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'mail_from_address' => ['nullable', 'email'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
            'logo_url' => ['nullable', 'url', 'max:500'],
        ]);
        Setting::put('app.name', $data['app_name']);
        Setting::put('mail.from_address', $data['mail_from_address'] ?? null);
        Setting::put('mail.from_name', $data['mail_from_name'] ?? null);
        Setting::put('app.logo_url', $data['logo_url'] ?? null);

        return back()->with('success', 'Configurações gerais salvas.');
    }
}
