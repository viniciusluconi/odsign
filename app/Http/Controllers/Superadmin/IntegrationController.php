<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Billing\AsaasClient;
use App\Services\IntegrationConfigurator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class IntegrationController extends Controller
{
    /** Campos por integração; os listados em SECRETS são mascarados e só substituídos quando reenviados. */
    public const FIELDS = [
        'asaas' => ['api_key', 'environment', 'webhook_token', 'overdue_days'],
        's3' => ['key', 'secret', 'region', 'bucket', 'endpoint'],
        'mail' => ['driver', 'host', 'port', 'username', 'password', 'encryption', 'key', 'secret', 'region', 'from_address', 'from_name'],
        'webhooks' => ['timeout'],
    ];

    public const SECRETS = ['api_key', 'webhook_token', 'secret', 'password', 'key'];

    public function index(): Response
    {
        return Inertia::render('Superadmin/Integrations', [
            'integrations' => collect(array_keys(self::FIELDS))->mapWithKeys(function ($type) {
                $i = Integration::where('type', $type)->first();
                $creds = $i?->credentials ?? [];
                $masked = collect(self::FIELDS[$type])->mapWithKeys(fn ($f) => [$f => in_array($f, self::SECRETS, true) && ! empty($creds[$f]) ? '••••'.substr((string) $creds[$f], -4) : ($creds[$f] ?? null)]);

                return [$type => [
                    'type' => $type, 'active' => (bool) $i?->active, 'credentials' => $masked,
                    'last_tested_at' => $i?->last_tested_at?->toIso8601String(), 'last_test_ok' => $i?->last_test_ok, 'last_error' => $i?->last_error,
                ]];
            }),
            'webhookUrl' => route('webhooks.asaas'),
            'envFallback' => [
                's3' => (bool) env('AWS_BUCKET'), 'mail' => config('mail.default') !== 'log', 'asaas' => (bool) env('ASAAS_API_KEY'),
            ],
        ]);
    }

    public function update(Request $request, string $type)
    {
        abort_unless(isset(self::FIELDS[$type]), 404);
        $request->validate(['active' => ['boolean'], 'credentials' => ['array']]);
        $i = Integration::firstOrNew(['type' => $type]);
        $current = $i->credentials ?? [];
        foreach (self::FIELDS[$type] as $f) {
            if (! $request->has("credentials.{$f}")) {
                continue;
            }
            $v = $request->input("credentials.{$f}");
            if (in_array($f, self::SECRETS, true) && (is_string($v) && str_starts_with($v, '••••'))) {
                continue; // valor mascarado: manter o atual
            }
            $current[$f] = $v;
        }
        if ($type === 'webhooks' && empty($current['timeout'])) {
            $current['timeout'] = 10;
        }
        $i->credentials = $current;
        $i->active = $request->boolean('active', $i->active ?? false);
        $i->save();
        app(IntegrationConfigurator::class)->apply();

        return back()->with('success', 'Integração salva.');
    }

    public function test(Request $request, string $type)
    {
        abort_unless(isset(self::FIELDS[$type]), 404);
        $i = Integration::firstOrNew(['type' => $type]);
        $c = $i->credentials ?? [];
        $ok = false;
        $error = null;
        try {
            switch ($type) {
                case 'asaas':
                    $info = (new AsaasClient($c['api_key'] ?? null, $c['environment'] ?? 'sandbox'))->testConnection();
                    $ok = true;
                    $msg = 'Conectado: '.($info['name'] ?? $info['email'] ?? 'conta Asaas');
                    break;
                case 's3':
                    $disk = Storage::build(['driver' => 's3', 'key' => $c['key'] ?? null, 'secret' => $c['secret'] ?? null, 'region' => $c['region'] ?? 'us-east-1',
                        'bucket' => $c['bucket'] ?? null, 'endpoint' => ($c['endpoint'] ?? null) ?: null, 'use_path_style_endpoint' => ! empty($c['endpoint']), 'throw' => true]);
                    $path = 'odsign-teste/'.Str::random(8).'.txt';
                    $disk->put($path, 'ok');
                    $ok = $disk->get($path) === 'ok';
                    $disk->delete($path);
                    $msg = 'Gravação e leitura no bucket funcionando.';
                    break;
                case 'mail':
                    app(IntegrationConfigurator::class)->apply();
                    $to = $request->input('to') ?: $request->user()->email;
                    Mail::raw('Teste de e-mail do '.config('app.name').' — se você recebeu, a configuração está correta.', fn ($m) => $m->to($to)->subject('Teste de e-mail'));
                    $ok = true;
                    $msg = "E-mail de teste enviado para {$to}.";
                    break;
                case 'webhooks':
                    $url = $request->input('url');
                    abort_unless($url && filter_var($url, FILTER_VALIDATE_URL), 422, 'Informe a URL para teste.');
                    $res = Http::timeout((int) ($c['timeout'] ?? 10))->post($url, ['event' => 'test.ping', 'sent_at' => now()->toIso8601String()]);
                    $ok = $res->successful();
                    $msg = 'Resposta HTTP '.$res->status();
                    break;
            }
        } catch (\Throwable $e) {
            $error = Str::limit($e->getMessage(), 500);
        }
        $i->forceFill(['last_tested_at' => now(), 'last_test_ok' => $ok, 'last_error' => $ok ? null : ($error ?? ($msg ?? 'Falha'))])->save();

        return back()->with($ok ? 'success' : 'error', $ok ? ($msg ?? 'Conexão OK.') : 'Falha: '.($error ?? $msg ?? 'erro desconhecido'));
    }
}
