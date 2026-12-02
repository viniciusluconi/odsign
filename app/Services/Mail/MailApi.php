<?php

namespace App\Services\Mail;

use App\Models\Integration;
use App\Models\Setting;

/**
 * Credenciais da Mail API da Hostinger na integração E-mail (envio "Hostinger"): token, caixa, endereço e o webhook de
 * mensagens recebidas. Lidas na hora (nunca guardadas em memória longa nem em log).
 */
class MailApi
{
    public const INBOX_SETTING = 'mail.api.inbox';

    public static function integration(): ?Integration
    {
        $i = Integration::where('type', 'mail')->first();

        return $i && ($i->credential('driver') === 'hostinger') ? $i : null;
    }

    public static function connected(): bool
    {
        $i = self::integration();

        return $i && $i->credential('api_token') && $i->credential('mailbox_id');
    }

    public static function client(): ?HostingerMailClient
    {
        $token = self::integration()?->credential('api_token');

        return $token ? new HostingerMailClient((string) $token) : null;
    }

    public static function mailbox(): ?string
    {
        return self::integration()?->credential('mailbox_id') ?: null;
    }

    public static function address(): ?string
    {
        return self::integration()?->credential('address') ?: null;
    }

    public static function webhookSecret(): ?string
    {
        return self::integration()?->credential('webhook_secret') ?: null;
    }

    /** @param array<string, mixed> $changes */
    public static function updateCredentials(array $changes): void
    {
        $i = Integration::firstOrNew(['type' => 'mail']);
        $i->credentials = array_filter(array_merge($i->credentials ?? [], $changes), static fn ($v) => $v !== null);
        $i->save();
    }

    /** @return array<string, mixed> */
    public static function inbox(): array
    {
        return self::json(Setting::get(self::INBOX_SETTING));
    }

    /** @param array<string, mixed> $changes */
    public static function updateInbox(array $changes): void
    {
        Setting::put(self::INBOX_SETTING, json_encode(array_merge(self::inbox(), $changes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Os settings guardam texto: os valores compostos vão em JSON. @return array<string, mixed> */
    public static function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
