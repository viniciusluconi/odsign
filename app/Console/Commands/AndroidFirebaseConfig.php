<?php

namespace App\Console\Commands;

use App\Services\Push\FcmClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Configuração do Firebase do app Android (android/firebase.properties, fora do git), lida do projeto pela API de
 * gerenciamento do Firebase com a mesma conta de serviço do push: o build passa a ligar o push. A chave do app (pública,
 * vai dentro do APK) é gravada no arquivo e não aparece na saída. Ver docs/modulos/app-android.md § 3.
 */
class AndroidFirebaseConfig extends Command
{
    protected $signature = 'android:firebase-config {--out= : Arquivo de saída (padrão: android/firebase.properties)}';

    protected $description = 'Grava android/firebase.properties com a configuração do app Android no projeto do Firebase';

    public function handle(FcmClient $fcm): int
    {
        $c = $fcm->credentials();
        if (! $c) {
            $this->error('Conta de serviço do Firebase não configurada (FCM_SERVICE_ACCOUNT ou FCM_SERVICE_ACCOUNT_PATH).');

            return self::FAILURE;
        }
        $token = Http::asForm()->timeout(15)->post(FcmClient::TOKEN_URI, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => FcmClient::assertion($c, time(), 'https://www.googleapis.com/auth/firebase.readonly'),
        ])->json('access_token');
        if (! is_string($token) || $token === '') {
            $this->error('O Google recusou a conta de serviço.');

            return self::FAILURE;
        }
        $package = (string) config('mobile.android.package');
        $base = 'https://firebase.googleapis.com/v1beta1/projects/'.$c['project_id'];
        $apps = Http::withToken($token)->timeout(15)->get("{$base}/androidApps")->json('apps') ?? [];
        $app = collect($apps)->firstWhere('packageName', $package);
        if (! $app) {
            $this->error("O projeto {$c['project_id']} não tem o app Android {$package}.");

            return self::FAILURE;
        }
        $file = json_decode((string) base64_decode((string) Http::withToken($token)->timeout(15)
            ->get("https://firebase.googleapis.com/v1beta1/{$app['name']}/config")->json('configFileContents')), true);
        $client = collect($file['client'] ?? [])->first(fn ($c) => ($c['client_info']['android_client_info']['package_name'] ?? null) === $package);
        $values = [
            'projectId' => $file['project_info']['project_id'] ?? null,
            'senderId' => $file['project_info']['project_number'] ?? null,
            'appId' => $client['client_info']['mobilesdk_app_id'] ?? null,
            'apiKey' => $client['api_key'][0]['current_key'] ?? null,
        ];
        if (in_array(null, $values, true)) {
            $this->error('A configuração do app veio incompleta do Firebase.');

            return self::FAILURE;
        }
        $out = $this->option('out') ?: base_path('android/firebase.properties');
        $lines = ['# Gerado por php artisan android:firebase-config (projeto '.$values['projectId'].'). Fora do git.'];
        foreach ($values as $key => $value) {
            $lines[] = "{$key}={$value}";
        }
        file_put_contents($out, implode("\n", $lines)."\n");
        $this->info("Configuração do app {$package} gravada em {$out} (projeto {$values['projectId']}, app {$values['appId']}).");

        return self::SUCCESS;
    }
}
