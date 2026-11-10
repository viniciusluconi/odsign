<?php

namespace App\Services;

use App\Models\Integration;
use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

/**
 * Aplica configurações salvas no banco (cifradas) sobre o .env. O banco tem prioridade.
 */
class IntegrationConfigurator
{
    public function apply(): void
    {
        try {
            if (! Schema::hasTable('integrations')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        if ($s3 = Integration::active('s3')) {
            config([
                'filesystems.disks.s3.key' => $s3->credential('key'),
                'filesystems.disks.s3.secret' => $s3->credential('secret'),
                'filesystems.disks.s3.region' => $s3->credential('region', 'us-east-1'),
                'filesystems.disks.s3.bucket' => $s3->credential('bucket'),
                'filesystems.disks.s3.endpoint' => $s3->credential('endpoint') ?: null,
                'filesystems.disks.s3.use_path_style_endpoint' => (bool) $s3->credential('endpoint'),
                'filesystems.documents' => 's3',
            ]);
        }

        if ($mail = Integration::active('mail')) {
            $driver = $mail->credential('driver', 'smtp');
            config(['mail.default' => $driver]);
            if ($driver === 'smtp') {
                config([
                    'mail.mailers.smtp.host' => $mail->credential('host'),
                    'mail.mailers.smtp.port' => (int) $mail->credential('port', 587),
                    'mail.mailers.smtp.username' => $mail->credential('username'),
                    'mail.mailers.smtp.password' => $mail->credential('password'),
                    'mail.mailers.smtp.scheme' => $mail->credential('encryption') === 'ssl' ? 'smtps' : null,
                ]);
            } elseif ($driver === 'ses') {
                config([
                    'services.ses.key' => $mail->credential('key'),
                    'services.ses.secret' => $mail->credential('secret'),
                    'services.ses.region' => $mail->credential('region', 'us-east-1'),
                ]);
            }
            if ($from = $mail->credential('from_address')) {
                config(['mail.from.address' => $from, 'mail.from.name' => $mail->credential('from_name', config('app.name'))]);
            }
        }

        if ($asaas = Integration::active('asaas')) {
            config([
                'services.asaas.key' => $asaas->credential('api_key'),
                'services.asaas.environment' => $asaas->credential('environment', 'sandbox'),
                'services.asaas.webhook_token' => $asaas->credential('webhook_token'),
                'services.asaas.overdue_days' => (int) $asaas->credential('overdue_days', 0),
            ]);
        }

        if ($name = Setting::get('app.name')) {
            config(['app.name' => $name]);
        }
        if ($from = Setting::get('mail.from_address')) {
            config(['mail.from.address' => $from]);
        }
    }
}
