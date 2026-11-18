<?php

namespace App\Services\Marketing;

use App\Models\MarketingConversion;
use App\Models\Signup;
use App\Models\User;
use App\Services\WhatsApp\MetaClient;
use App\Support\Phone;
use App\Support\SignupOrigin;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Conversions API da Meta (integração meta_ads): o marco do funil vai ao conjunto de dados do ODSign com o evento, a
 * data, o valor e, para casar com quem clicou, o fbc (montado do fbclid e do momento da chegada), o e-mail, o celular e o
 * identificador da conta em SHA-256 e o IP e o navegador que o cadastro já guarda. O event_id é o id da linha de saída
 * (a Meta descarta repetidos). O token nunca vai a log nem à resposta guardada.
 */
class MetaConversions
{
    public const URL = 'https://graph.facebook.com';

    /** Monta o evento. @return array<string, mixed> */
    public function payload(MarketingConversion $conversion): array
    {
        $event = $conversion->event()->with('account')->firstOrFail();
        $account = $event->account;
        $origin = SignupOrigin::normalize($account?->settings['signup']['origin'] ?? null) ?? [];
        $user = User::where('account_id', $account?->id)->where('role', 'admin')->orderBy('id')->first();
        $signup = $user ? Signup::where('user_id', $user->id)->latest('id')->first() : null;
        $hash = fn (?string $v) => $v !== null && $v !== '' ? hash('sha256', $v) : null;

        $userData = array_filter([
            'em' => ($em = $hash($user ? mb_strtolower(trim((string) $user->email)) : null)) ? [$em] : null,
            'ph' => ($ph = $hash($user?->phone ? (string) Phone::normalize($user->phone) : null)) ? [$ph] : null,
            'external_id' => [hash('sha256', 'odsign-account-'.$account?->id)],
            'fbc' => isset($origin['click']['fbclid']) ? 'fb.1.'.(isset($origin['ts']) ? strtotime($origin['ts']) * 1000 : $event->occurred_at->getTimestamp() * 1000).'.'.$origin['click']['fbclid'] : null,
            'client_ip_address' => $signup?->ip,
            'client_user_agent' => $signup?->user_agent,
        ]);

        return array_filter([
            'event_name' => ConversionDestinations::META_EVENTS[$event->event] ?? $event->event,
            'event_time' => $event->occurred_at->getTimestamp(),
            'event_id' => (string) $conversion->id,
            'action_source' => 'website',
            'event_source_url' => isset($origin['lp']) ? 'https://'.$origin['lp'] : rtrim((string) config('app.url'), '/').'/cadastro',
            'user_data' => $userData,
            'custom_data' => $event->value_cents !== null ? ['currency' => $event->currency, 'value' => round($event->value_cents / 100, 2)] : null,
        ], fn ($v) => $v !== null);
    }

    /** Envia; lança RuntimeException quando a Meta recusa ou não responde (a fila tenta de novo). */
    public function send(MarketingConversion $conversion): void
    {
        $config = ConversionDestinations::config('meta') ?? throw new RuntimeException('Integração da Meta desligada.');
        $dataset = preg_replace('/\D/', '', (string) ($config['dataset_id'] ?? ''));
        $token = (string) ($config['access_token'] ?? '');
        if ($dataset === '' || $token === '') {
            throw new RuntimeException('Informe o conjunto de dados e o token da Conversions API.');
        }
        $version = self::version($config['api_version'] ?? null);
        $body = array_filter(['data' => json_encode([$this->payload($conversion)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'test_event_code' => $config['test_event_code'] ?? null, 'access_token' => $token]);
        $response = Http::asForm()->timeout(15)->post(self::URL."/{$version}/{$dataset}/events", $body);
        if (! $response->successful() || (int) $response->json('events_received', 0) < 1) {
            throw new RuntimeException('A Meta recusou: '.mb_substr((string) ($response->json('error.message') ?? $response->status()), 0, 300));
        }
        $conversion->forceFill(['status' => 'sent', 'sent_at' => now(), 'last_response' => 'Recebido (fbtrace '.mb_substr((string) $response->json('fbtrace_id'), 0, 40).')'])->save();
    }

    /** Versão da Graph API (a da integração ou a mesma do WhatsApp da plataforma). */
    public static function version(mixed $version): string
    {
        return is_string($version) && preg_match('/^v\d{2,3}\.0$/', $version) ? $version : MetaClient::DEFAULT_VERSION;
    }

    /** Teste da integração: o conjunto de dados existe e o token o lê. */
    public static function test(array $config): string
    {
        $dataset = preg_replace('/\D/', '', (string) ($config['dataset_id'] ?? ''));
        if ($dataset === '' || empty($config['access_token'])) {
            throw new RuntimeException('Informe o ID do conjunto de dados e o token.');
        }
        $response = Http::timeout(15)->get(self::URL.'/'.self::version($config['api_version'] ?? null)."/{$dataset}", ['fields' => 'id,name', 'access_token' => $config['access_token']]);
        if (! $response->successful()) {
            throw new RuntimeException('A Meta recusou: '.mb_substr((string) ($response->json('error.message') ?? $response->status()), 0, 300));
        }

        return 'Conjunto de dados encontrado: '.($response->json('name') ?? $dataset).'.';
    }
}
