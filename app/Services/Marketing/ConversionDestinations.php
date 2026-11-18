<?php

namespace App\Services\Marketing;

use App\Models\Integration;
use App\Models\MarketingConversion;
use App\Models\MarketingEvent;
use Carbon\CarbonImmutable;

/**
 * Plataformas de anúncio que recebem os marcos do funil (docs/modulos/medicao-e-atribuicao.md), cada uma com a integração
 * própria em Superadmin › Integrações, desligada por padrão e com as credenciais lidas na hora:
 * - google (integração google_ads): importação programada de conversões offline por arquivo (ConversionFeeds), com o
 *   gclid; o gbraid e o wbraid ficam para a API (UploadClickConversions), que pede o token de desenvolvedor;
 * - meta (meta_ads): Conversions API, pela fila (SendMetaConversion), com o conjunto de dados próprio do ODSign;
 * - microsoft (microsoft_ads): importação de conversões offline por arquivo, com o msclkid.
 */
final class ConversionDestinations
{
    /** Destino => tipo da integração. */
    public const TYPES = ['google' => 'google_ads', 'meta' => 'meta_ads', 'microsoft' => 'microsoft_ads'];

    /** Marcos que podem ir às plataformas (os demais ficam só no relatório Origem). */
    public const EVENTS = ['cadastro', 'ativacao', 'teste_iniciado', 'checkout_iniciado', 'pagamento_1', 'renovacao'];

    /** Nome do evento na Meta (eventos padrão; a ativação é personalizada). */
    public const META_EVENTS = ['cadastro' => 'CompleteRegistration', 'ativacao' => 'ActivateAccount', 'teste_iniciado' => 'StartTrial', 'checkout_iniciado' => 'InitiateCheckout', 'pagamento_1' => 'Purchase', 'renovacao' => 'Subscribe'];

    /** utm_source que contam como vindos da Meta quando o envio é só de quem veio dela. */
    public const META_SOURCES = ['facebook', 'instagram', 'meta', 'fb', 'ig'];

    /** Janela entre o clique e a conversão aceita pelas plataformas (dias). */
    public const WINDOW_DAYS = 90;

    /** Usuário fixo da importação programada por HTTPS (a senha é gerada na integração). */
    public const FEED_USER = 'odsign';

    /** Credenciais da integração ligada, ou null. Lidas na hora (a fila vê a mudança do Superadmin sem reiniciar). */
    public static function config(string $destination): ?array
    {
        $type = self::TYPES[$destination] ?? null;
        if (! $type) {
            return null;
        }
        try {
            $i = Integration::where('type', $type)->first();

            return $i?->active ? ($i->credentials ?? []) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function enabled(string $destination): bool
    {
        return self::config($destination) !== null;
    }

    public static function anyEnabled(): bool
    {
        foreach (array_keys(self::TYPES) as $destination) {
            if (self::enabled($destination)) {
                return true;
            }
        }

        return false;
    }

    /** Nome da conversão no destino (Google e Microsoft: o nome da ação criada lá; Meta: o evento), ou null se não vai. */
    public static function conversionName(string $destination, string $event): ?string
    {
        if (! in_array($event, self::EVENTS, true) || ! ($config = self::config($destination))) {
            return null;
        }
        if ($destination === 'meta') {
            return self::META_EVENTS[$event] ?? null;
        }
        $name = trim((string) ($config['name_'.$event] ?? ''));

        return $name !== '' ? mb_substr($name, 0, 100) : null;
    }

    /** O marco vai a este destino? (o clique da plataforma, dentro da janela de 90 dias, ou, na Meta, a origem dela). */
    public static function eligible(string $destination, ?array $origin, MarketingEvent $event, ?\DateTimeInterface $accountCreated = null): bool
    {
        $origin ??= [];
        $click = $origin['click'] ?? [];
        $clickedAt = isset($origin['ts']) ? CarbonImmutable::parse($origin['ts']) : ($accountCreated ? CarbonImmutable::instance($accountCreated) : null);
        $inWindow = ! $clickedAt || $event->occurred_at->lessThanOrEqualTo($clickedAt->addDays(self::WINDOW_DAYS));

        return match ($destination) {
            'google' => isset($click['gclid']) && $inWindow,
            'microsoft' => isset($click['msclkid']) && $inWindow,
            'meta' => ! filter_var(self::config('meta')['only_meta'] ?? true, FILTER_VALIDATE_BOOLEAN)
                || isset($click['fbclid']) || in_array(mb_strtolower((string) ($origin['utm']['source'] ?? '')), self::META_SOURCES, true),
            default => false,
        };
    }

    /** Contagem por destino e situação, para as telas. @return array<string, array<string, int>> */
    public static function counts(): array
    {
        $out = [];
        foreach (MarketingConversion::query()->selectRaw('destination, status, count(*) as c')->groupBy('destination', 'status')->get() as $row) {
            $out[$row->destination][$row->status] = (int) $row->c;
        }

        return $out;
    }
}
