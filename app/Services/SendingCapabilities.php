<?php

namespace App\Services;

use App\Models\Recipient;
use App\Models\User;
use App\Services\Sms\SmsService;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\MobileApp;
use Illuminate\Support\Str;

/**
 * O que uma pessoa pode usar no envio agora: formas de envio (canais) e de autenticação, com `available` e o motivo,
 * e os arquivos aceitos. Uma fonte só para o app do iPhone (GET /api/app/me, com os motivos neutros, sem a palavra
 * "plano", pela regra da App Store) e para o GET /api/v1/account (com o motivo de verdade, para o aplicativo conectado
 * orientar a pessoa). As regras são as do envio: EnvelopeService::authOptions e as cotas e ações do WhatsApp e do SMS.
 */
class SendingCapabilities
{
    /** Formatos aceitos no envio (os do site; .doc e .docx só com a conversão no plano). */
    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MAX_FILES = 10;

    public const MAX_FILE_MB = 25;

    /** O pedido inteiro, com todos os arquivos: post_max_size em docker/php/php.ini e o limite dos proxies na frente do app. */
    public const MAX_TOTAL_MB = 30;

    /** @return array{auth_methods: list<array<string, mixed>>, channels: list<array<string, mixed>>, file_types: list<string>, max_files: int, max_file_mb: int, max_total_mb: int} */
    public function forUser(User $user, bool $neutral = true): array
    {
        $account = $user->account;
        $authOptions = app(EnvelopeService::class)->authOptions($account);
        $whatsapp = app(WhatsAppService::class)->senderOptions($account);
        $sms = app(SmsService::class)->senderOptions($account);
        $channel = function (string $key, string $label, string $via, array $o) use ($neutral) {
            // Sem cota no mês, o convite não sai: os apps deixam de usar o canal como padrão.
            $available = $o['available'] && $o['invite'] && $o['remaining'] !== 0;

            return ['key' => $key, 'label' => $label, 'available' => $available, 'reason' => $available ? null : ($neutral ? "O envio {$via} não está disponível para esta conta." : self::channelReason($via, $o))];
        };

        return [
            'auth_methods' => collect($authOptions)->map(fn ($o, $key) => [
                'key' => $key,
                'label' => Recipient::AUTH_METHODS[$key] ?? $key,
                'available' => $o['available'],
                'reason' => $neutral ? MobileApp::neutralReason($o['reason']) : ($o['reason'] !== null ? Str::ucfirst($o['reason']) : null),
            ])->values()->all(),
            'channels' => [
                ['key' => 'email', 'label' => 'E-mail', 'available' => true, 'reason' => null],
                $channel('whatsapp', 'WhatsApp', 'pelo WhatsApp', $whatsapp),
                $channel('sms', 'SMS', 'por SMS', $sms),
            ],
            'file_types' => feature('docx_conversion', $user) ? [...self::FILE_TYPES, 'doc', 'docx'] : self::FILE_TYPES,
            'max_files' => self::MAX_FILES,
            'max_file_mb' => self::MAX_FILE_MB,
            'max_total_mb' => self::MAX_TOTAL_MB,
        ];
    }

    /** Por que o canal não está disponível, na ordem em que a pessoa resolve: plano, limite do mês, plataforma. */
    protected static function channelReason(string $via, array $o): string
    {
        return match (true) {
            $o['limit'] !== null && $o['limit'] <= 0 => "O envio {$via} não está incluído no plano.",
            $o['remaining'] === 0 => "O limite mensal de envios {$via} do plano foi atingido.",
            ! $o['invite'] => "O convite {$via} ainda não foi ativado na plataforma.",
            default => "O envio {$via} não está disponível para esta conta.",
        };
    }
}
