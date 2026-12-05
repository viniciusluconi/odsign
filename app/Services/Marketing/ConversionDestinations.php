<?php

namespace App\Services\Marketing;

use App\Models\Integration;
use App\Models\MarketingConversion;
use App\Models\MarketingEvent;
use Carbon\CarbonImmutable;

/**
 * Plataforma de anúncio que recebe os marcos do funil (docs/modulos/medicao-e-atribuicao.md): só o Google Ads
 * (integração google_ads em Superadmin › Integrações), desligado por padrão e com as credenciais lidas na hora, pela
 * importação programada de conversões offline por arquivo (ConversionFeeds), com o gclid. Sem tag, pixel nem cookie no
 * site: o identificador do clique vem da URL (SignupOrigin, com marketing.click_ids ligado).
 */
final class ConversionDestinations
{
    /** Destino => tipo da integração. */
    public const TYPES = ['google' => 'google_ads'];

    /** Marcos que podem ir ao Google Ads (os demais ficam só no relatório Origem). */
    public const EVENTS = ['cadastro', 'ativacao', 'teste_iniciado', 'checkout_iniciado', 'pagamento_1', 'renovacao'];

    /** Janela entre o clique e a conversão aceita pelo Google Ads (dias). */
    public const WINDOW_DAYS = 90;

    /** Usuário fixo da importação programada por HTTPS (a senha é gerada na integração). */
    public const FEED_USER = 'odsign';

    /** Credenciais da integração ligada, ou null. Lidas na hora (a mudança do Superadmin vale sem reiniciar). */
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

    /** Nome da conversão no Google Ads (o nome da ação criada lá), ou null se o marco não vai. */
    public static function conversionName(string $destination, string $event): ?string
    {
        if (! in_array($event, self::EVENTS, true) || ! ($config = self::config($destination))) {
            return null;
        }
        $name = trim((string) ($config['name_'.$event] ?? ''));

        return $name !== '' ? mb_substr($name, 0, 100) : null;
    }

    /** O marco vai a este destino? (o gclid guardado, dentro da janela de 90 dias do clique). */
    public static function eligible(string $destination, ?array $origin, MarketingEvent $event, ?\DateTimeInterface $accountCreated = null): bool
    {
        $origin ??= [];
        $click = $origin['click'] ?? [];
        $clickedAt = isset($origin['ts']) ? CarbonImmutable::parse($origin['ts']) : ($accountCreated ? CarbonImmutable::instance($accountCreated) : null);
        $inWindow = ! $clickedAt || $event->occurred_at->lessThanOrEqualTo($clickedAt->addDays(self::WINDOW_DAYS));

        return match ($destination) {
            'google' => isset($click['gclid']) && $inWindow,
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
