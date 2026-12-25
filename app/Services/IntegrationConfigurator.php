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
    /**
     * Espera pelo S3 (config/filesystems.php e a integração): 5 s para conectar e 10 s de transferência parada, com uma nova
     * tentativa. O limite de execução do PHP não conta a espera de rede, e poucas leituras paradas prenderiam todos os
     * processos do site. Um arquivo grande que continua chegando não é cortado.
     */
    public const S3_HTTP = ['connect_timeout' => 5, 'read_timeout' => 10, 'curl' => [CURLOPT_LOW_SPEED_LIMIT => 1, CURLOPT_LOW_SPEED_TIME => 10]];

    public const S3_RETRIES = 1;

    /**
     * Configuração do disco S3 a partir das credenciais da integração (mesma usada pelo teste em Superadmin › Integrações).
     * Com endpoint (MinIO, R2, Wasabi...), usa path-style; região vazia vira us-east-1.
     *
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    public static function s3Disk(array $c): array
    {
        $endpoint = trim((string) ($c['endpoint'] ?? '')) ?: null;

        return [
            'driver' => 's3',
            'key' => ($c['key'] ?? null) ?: null,
            'secret' => ($c['secret'] ?? null) ?: null,
            'region' => trim((string) ($c['region'] ?? '')) ?: 'us-east-1',
            'bucket' => trim((string) ($c['bucket'] ?? '')) ?: null,
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => (bool) $endpoint,
            'http' => self::S3_HTTP,
            'retries' => self::S3_RETRIES,
        ];
    }

    /**
     * Nome de exibição do remetente sem endereço, sinais de < > nem aspas ("ODSign <noreply@odsign.com.br>" vira
     * "ODSign"): o From com um endereço dentro do nome é sinal de spam e manda o e-mail para o lixo eletrônico.
     */
    public static function senderName(mixed $name): ?string
    {
        $clean = trim((string) preg_replace(['/<[^>]*>/', '/\S+@\S+/', '/["<>]/', '/\s+/'], ['', '', '', ' '], (string) $name));

        return $clean === '' ? null : mb_substr($clean, 0, 100);
    }

    /**
     * Configuração do envio de e-mail a partir das credenciais da integração (mesma usada pelo teste em
     * Superadmin › Integrações). Driver smtp (padrão) ou ses; porta vazia vira 587; região vazia vira us-east-1.
     *
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    public static function mailConfig(array $c): array
    {
        $driver = in_array($c['driver'] ?? null, ['ses', 'hostinger'], true) ? $c['driver'] : 'smtp';
        $config = ['mail.default' => $driver];
        // Mail API da Hostinger: com o SMTP preenchido ele fica de reserva, para o que a API não aceitou e para a mensagem com
        // Reply-To de outro domínio, que ela não leva (HostingerTransport).
        $hasSmtp = $driver === 'hostinger' && trim((string) ($c['host'] ?? '')) !== '';
        if ($driver === 'hostinger') {
            $config += [
                'mail.mailers.hostinger' => [
                    'transport' => 'hostinger',
                    'token' => ($c['api_token'] ?? null) ?: null,
                    'mailbox' => ($c['mailbox_id'] ?? null) ?: null,
                    'from_name' => self::senderName($c['from_name'] ?? null) ?? (string) config('app.name'),
                    'fallback' => $hasSmtp,
                ],
            ];
        }
        if ($driver === 'smtp' || $hasSmtp) {
            $encryption = $c['encryption'] ?? null;
            $config += [
                'mail.mailers.smtp.host' => trim((string) ($c['host'] ?? '')) ?: null,
                'mail.mailers.smtp.port' => (int) (($c['port'] ?? null) ?: 587),
                'mail.mailers.smtp.username' => ($c['username'] ?? null) ?: null,
                'mail.mailers.smtp.password' => ($c['password'] ?? null) ?: null,
                'mail.mailers.smtp.scheme' => $encryption === 'ssl' ? 'smtps' : null,
                // TLS: STARTTLS obrigatório (sem ele o envio falha, em vez de mandar usuário e senha sem criptografia).
                // Nenhuma: sem STARTTLS. Vazio: STARTTLS quando o servidor oferece (padrão do Symfony Mailer).
                'mail.mailers.smtp.require_tls' => $encryption === 'tls',
                'mail.mailers.smtp.auto_tls' => $encryption !== 'none',
                // Servidor que não responde: a fila é uma só e o worker para cada job em 60 s.
                'mail.mailers.smtp.timeout' => 20,
            ];
        } elseif ($driver === 'ses') {
            $config += [
                'services.ses.key' => ($c['key'] ?? null) ?: null,
                'services.ses.secret' => ($c['secret'] ?? null) ?: null,
                'services.ses.region' => trim((string) ($c['region'] ?? '')) ?: 'us-east-1',
            ];
        }
        if ($driver === 'hostinger' && ($address = trim((string) ($c['address'] ?? '')))) {
            $c['from_address'] = $address;
        }
        if ($from = trim((string) ($c['from_address'] ?? ''))) {
            $config['mail.from.address'] = $from;
            $config['mail.from.name'] = config('app.name');
        }
        if ($name = self::senderName($c['from_name'] ?? null)) {
            $config['mail.from.name'] = $name;
        }

        return $config;
    }

    public function apply(): void
    {
        try {
            if (! Schema::hasTable('integrations')) {
                return;
            }
        } catch (\Throwable $e) {
            // A fila e o agendador vivem por horas com a configuração do início: sem o banco (que ainda está subindo), param e o
            // contêiner os reinicia, em vez de gravar documentos no disco do .env e enviar pelo e-mail dele.
            if (app()->runningConsoleCommand('queue:work', 'schedule:work', 'schedule:run')) {
                throw $e;
            }

            return;
        }

        // Sem bucket a integração não tem para onde gravar: os documentos continuam no disco do .env em vez de falhar todos.
        if (($s3 = Integration::active('s3')) && $s3->credential('bucket')) {
            $disk = self::s3Disk($s3->credentials ?? []);
            config(collect($disk)->except('driver')->mapWithKeys(fn ($v, $k) => ["filesystems.disks.s3.{$k}" => $v])->all() + [
                'filesystems.documents' => 's3',
            ]);
        }

        // Nome do sistema antes do e-mail: é o nome padrão do remetente.
        if ($name = Setting::get('app.name')) {
            config(['app.name' => $name]);
        }

        // Remetente: Configurações gerais › E-mail > integração E-mail > .env.
        if ($mail = Integration::active('mail')) {
            config(self::mailConfig($mail->credentials ?? []));
            // `failover` é o nome que a versão de antes de 23/12/2026 gravou nos e-mails da fila: vira o próprio remetente, sem o
            // arquivo de log (a reserva de fábrica do Laravel) nem os 60 s fechado para os seguintes quando um deles é recusado.
            config(['mail.mailers.failover' => config('mail.mailers.'.config('mail.default'))]);
        }
        if ($from = Setting::get('mail.from_address')) {
            config(['mail.from.address' => $from]);
        }
        if ($fromName = self::senderName(Setting::get('mail.from_name'))) {
            config(['mail.from.name' => $fromName]);
        }

        if ($asaas = Integration::active('asaas')) {
            config([
                'services.asaas.key' => $asaas->credential('api_key'),
                'services.asaas.environment' => $asaas->credential('environment', 'sandbox'),
                'services.asaas.webhook_token' => $asaas->credential('webhook_token'),
                'services.asaas.overdue_days' => (int) $asaas->credential('overdue_days', 0),
            ]);
        } elseif (($days = Integration::where('type', 'asaas')->first()?->credential('overdue_days')) !== null && $days !== '') {
            // Dias para suspensão são regra de Cobranças (Superadmin › Cobranças › Inadimplência): valem também
            // com o Asaas desligado, quando as cobranças são só locais.
            config(['services.asaas.overdue_days' => (int) $days]);
        }

        if ($webhooks = Integration::active('webhooks')) {
            config(['services.webhooks.timeout' => max(1, (int) $webhooks->credential('timeout', 10))]);
        }

        // WhatsApp ativo no painel: substitui o .env inteiro (credenciais de outra conta da Meta não se misturam).
        if ($whatsapp = Integration::active('whatsapp')) {
            config(['services.whatsapp' => collect(['app_id', 'app_secret', 'waba_id', 'phone_number_id', 'token', 'verify_token', 'api_version'])
                ->mapWithKeys(fn ($k) => [$k => $whatsapp->credential($k)])->all()]);
        }

        // SMS (SMS Mais e Comtele): as credenciais são lidas na hora do envio (App\Services\Sms\SmsProviders), com a
        // integração ativa no lugar do .env inteiro; aqui não entram, para a fila nunca enviar com credenciais antigas.
    }
}
