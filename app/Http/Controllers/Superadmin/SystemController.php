<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Mail\EnvelopeNotification;
use App\Models\ActivityLog;
use App\Models\AppRelease;
use App\Models\Setting;
use App\Services\Ai\AnthropicService;
use App\Services\Deploy\ReleaseService;
use App\Services\Storage\DocumentStorageException;
use App\Services\SystemInfo;
use App\Support\Branding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    /** A página Sistema foi unificada ao Painel. */
    public function index(): RedirectResponse
    {
        return redirect()->route('superadmin.dashboard');
    }

    /** Dados de sistema exibidos no Painel (saúde, versão, ações, erros, versões). Nome, marca e VPS: SettingsController. */
    public static function panelData(SystemInfo $info, ReleaseService $releases): array
    {
        $releases->sync();

        return [
            'health' => $info->health(),
            'details' => $info->details(),
            'integrations' => IntegrationController::statuses(),
            'errors' => $info->recentErrors(),
            'actions' => self::ACTIONS,
            'maintenanceSecret' => session('maintenanceSecret'),
            'deployAgent' => $releases->agentInstalled(),
            'ai' => (function () {
                $ai = app(AnthropicService::class);

                return ['configured' => $ai->configured(), 'model' => AnthropicService::MODELS[$ai->model()] ?? $ai->model(), 'effort' => $ai->effort()];
            })(),
            'releases' => AppRelease::with('requester:id,name')->latest('id')->limit(20)->get()->map(fn (AppRelease $r) => [
                'id' => $r->id,
                'version' => $r->version,
                'previous_version' => $r->previous_version,
                'notes' => $r->notes,
                'changes' => $r->changes,
                'status' => $r->status,
                'status_label' => AppRelease::STATUSES[$r->status] ?? $r->status,
                'log' => $r->log,
                'requested_by' => $r->requester?->name,
                'created_at' => $r->created_at?->toIso8601String(),
                'finished_at' => $r->finished_at?->toIso8601String(),
            ]),
        ];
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

    public function clearErrors(SystemInfo $info): RedirectResponse
    {
        $info->clearErrors();
        ActivityLog::record('system_clear-errors', null, [], 'Limpar últimos erros');

        return back()->with('success', 'Log de erros limpo.');
    }

    public function settings(Request $request)
    {
        $footerLink = function (string $attribute, mixed $value, \Closure $fail) {
            if (! EnvelopeNotification::link($value)) {
                $fail('Informe um endereço completo (com https) ou um e-mail.');
            }
        };
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'mail_from_address' => ['nullable', 'email'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
            'logo' => ['nullable', 'file', 'max:1024', 'extensions:png,svg'],
            'remove_logo' => ['boolean'],
            'superadmin_logo' => ['nullable', 'file', 'max:1024', 'extensions:png,svg'],
            'remove_superadmin_logo' => ['boolean'],
            'favicon' => ['nullable', 'file', 'max:1024', 'extensions:png,svg,ico'],
            'remove_favicon' => ['boolean'],
            'superadmin_favicon' => ['nullable', 'file', 'max:1024', 'extensions:png,svg,ico'],
            'remove_superadmin_favicon' => ['boolean'],
            // Cadastro público (Experimente grátis): ligado, plano das novas contas e links dos termos.
            'signup_enabled' => ['sometimes', 'boolean'],
            'signup_plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->whereNull('deleted_at')],
            'signup_terms_url' => ['nullable', 'url:https,http', 'max:255'],
            'signup_privacy_url' => ['nullable', 'url:https,http', 'max:255'],
            // Links do rodapé dos e-mails: endereço da página ou e-mail (vira mailto:).
            'mail_contact_url' => ['nullable', 'string', 'max:255', $footerLink],
            'mail_support_url' => ['nullable', 'string', 'max:255', $footerLink],
            'mail_report_url' => ['nullable', 'string', 'max:255', $footerLink],
        ], [], ['mail_contact_url' => 'link do Fale conosco', 'mail_support_url' => 'link do Suporte', 'mail_report_url' => 'link do Denunciar e-mail', 'logo' => 'logotipo', 'superadmin_logo' => 'logotipo do Superadmin', 'favicon' => 'favicon', 'superadmin_favicon' => 'favicon do Superadmin', 'signup_plan_id' => 'plano do cadastro', 'signup_terms_url' => 'link dos Termos de Uso', 'signup_privacy_url' => 'link da Política de Privacidade']);

        // campo do formulário => [slot, campo de remoção]
        $fields = [
            'logo' => ['app', 'remove_logo'],
            'superadmin_logo' => ['superadmin', 'remove_superadmin_logo'],
            'favicon' => ['favicon', 'remove_favicon'],
            'superadmin_favicon' => ['superadmin_favicon', 'remove_superadmin_favicon'],
        ];
        $uploads = [];
        foreach ($fields as $field => [$slot]) {
            if ($file = $request->file($field)) {
                $ext = Branding::detect($file);
                $types = Branding::TYPES[$slot];
                if (! $ext || ! in_array($ext, $types, true) || $ext !== strtolower($file->getClientOriginalExtension())) {
                    $names = array_map('strtoupper', $types);
                    $last = array_pop($names);
                    throw ValidationException::withMessages([$field => 'Envie um arquivo '.implode(', ', $names).' ou '.$last.' válido.']);
                }
                if ($ext === 'svg' && ! Branding::svgIsSafe((string) file_get_contents($file->getRealPath()))) {
                    throw ValidationException::withMessages([$field => 'O SVG contém scripts ou conteúdo externo e não pode ser usado.']);
                }
                $uploads[$slot] = [$file, $ext];
            }
        }

        Setting::put('app.name', $data['app_name']);
        Setting::put('mail.from_address', $data['mail_from_address'] ?? null);
        Setting::put('mail.from_name', $data['mail_from_name'] ?? null);
        foreach (['contact', 'support', 'report'] as $link) {
            Setting::put("mail.{$link}_url", isset($data["mail_{$link}_url"]) ? trim($data["mail_{$link}_url"]) : null);
        }
        if ($request->has('signup_enabled')) {
            Setting::put('signup.enabled', $request->boolean('signup_enabled') ? '1' : '0');
            Setting::put('signup.plan_id', $data['signup_plan_id'] ?? null);
            Setting::put('signup.terms_url', $data['signup_terms_url'] ?? null);
            Setting::put('signup.privacy_url', $data['signup_privacy_url'] ?? null);
        }
        foreach ($fields as $field => [$slot, $remove]) {
            if (isset($uploads[$slot])) {
                try {
                    Branding::storeLogo($uploads[$slot][0], $uploads[$slot][1], $slot);
                } catch (DocumentStorageException $e) {
                    // Falha no armazenamento (S3): o logotipo atual continua valendo.
                    throw ValidationException::withMessages([$field => $e->getMessage()]);
                }
            } elseif ($request->boolean($remove)) {
                Branding::removeLogo($slot);
            }
        }

        return back()->with('success', 'Configurações gerais salvas.');
    }
}
