<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Setting;
use App\Models\UsagePrice;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Support\ShortLink;
use Illuminate\Support\Collection;

/**
 * Catálogo público de planos, montado a partir de Superadmin › Planos (única fonte de preços, limites, textos e
 * funcionalidades). Usado pelo site (odsign.com.br), pela tela Plano e cobrança do app e por /api/public/plans.
 *
 * Cada oferta junta o plano mensal e o anual ligado a ele (monthly_plan_id) num cartão só. Os preços (price, per_month)
 * já vêm com o desconto do plano (discount_pct), com o de tabela em list_price; trial_days é o teste grátis de cada ciclo
 * (0 = sem teste). A economia do anual é calculada dos preços com desconto: 1 − anual ÷ (mensal × 12), arredondada para
 * baixo (nunca promete mais do que dá).
 *
 * Os cartões e o comparativo mostram só o que muda de um plano para outro (limites e funcionalidades); o que vale em
 * todos (as funcionalidades de base de FeatureManager::BASE, as que o Superadmin ligou em todos e os limites ilimitados
 * em todos) vai para "Incluído em todos os planos" (included(), config plans.included), com o destaque de unlimited().
 */
class PlanCatalog
{
    public function __construct(protected FeatureManager $features) {}

    /** @return list<array<string, mixed>> */
    public function offers(): array
    {
        $plans = Plan::query()->where('active', true)->where('is_public', true)->get()->reject(fn (Plan $p) => $p->usage_based)->values();
        $byId = $plans->keyBy('id');
        $groups = [];

        foreach ($plans as $plan) {
            if ($plan->cycle === 'yearly' && $plan->monthly_plan_id && $byId->has($plan->monthly_plan_id)) {
                continue; // entra no cartão do mensal
            }
            $yearly = $plan->cycle === 'yearly' ? $plan : $plans->where('cycle', 'yearly')->where('monthly_plan_id', $plan->id)->sortBy('price')->first();
            $monthly = $plan->cycle === 'monthly' ? $plan : null;
            $groups[] = [$monthly, $yearly];
        }

        $offers = collect($groups)->map(fn (array $g) => $this->offer(...$g))
            ->sortBy([['sort', 'asc'], ['reference_price', 'asc'], ['name', 'asc']])
            ->values();

        // "Tudo do plano anterior, e mais": funcionalidades que este plano tem e o anterior não. As de base e as que valem em
        // todos os planos ficam em "Incluído em todos os planos", nunca no cartão.
        $common = $this->commonFeatures($offers->all());
        $previous = null;

        return $offers->map(function (array $o) use (&$previous, $common) {
            $o['previous'] = $previous['name'] ?? null;
            $o['extras'] = collect($o['features'])->filter()->keys()
                ->reject(fn ($k) => FeatureManager::isBase($k) || in_array($k, $common, true))
                ->reject(fn ($k) => $previous && ($previous['features'][$k] ?? false))
                ->map(fn ($k) => $this->featureLabel($k))->values()->all();
            $previous = $o;
            unset($o['reference_price']);

            return $o;
        })->all();
    }

    /** Maior economia do anual entre as ofertas (para o selo "Economize até X%"); null se nenhuma tiver. */
    public function maxSavings(array $offers): ?int
    {
        $max = collect($offers)->max(fn ($o) => $o['yearly']['savings_pct'] ?? 0);

        return $max > 0 ? (int) $max : null;
    }

    /**
     * O que é ilimitado em todos os planos (destaque do site e do app): envelopes, users, whatsapp e sms => bool.
     *
     * @return array{envelopes: bool, users: bool, whatsapp: bool, sms: bool}
     */
    public function unlimited(array $offers): array
    {
        $all = fn (string $k) => $offers !== [] && collect($offers)->every(fn ($o) => array_key_exists($k, $o['limits'] ?? []) && $o['limits'][$k] === null);

        return ['envelopes' => $all('envelopes'), 'users' => $all('users'), 'whatsapp' => $all('whatsapp'), 'sms' => $all('sms')];
    }

    /** "Usuários e WhatsApp ilimitados" (o que é ilimitado em todos os planos, para o destaque), ou null. */
    public static function unlimitedPhrase(array $unlimited): ?string
    {
        $users = (bool) ($unlimited['users'] ?? false);
        $whatsapp = (bool) ($unlimited['whatsapp'] ?? false);

        return match (true) {
            $users && $whatsapp => 'Usuários e WhatsApp ilimitados',
            $users => 'Usuários ilimitados',
            $whatsapp => 'WhatsApp ilimitado',
            default => null,
        };
    }

    /**
     * "Incluído em todos os planos" (config plans.included): os destaques (ilimitados em todos, com o ícone do site) e as
     * listas por grupo. Funcionalidade só entra quando vale em todos os planos; a que vale em todos e não está listada lá
     * entra no primeiro grupo, para nunca sumir da página (sai do comparativo, que só mostra diferenças).
     *
     * @return array{highlights: list<array{key:?string, label:string, help:?string, icon:?string}>, groups: array<string, list<array{key:?string, label:string, help:?string}>>}
     */
    public function included(array $offers): array
    {
        if ($offers === []) {
            return ['highlights' => [], 'groups' => []];
        }
        $config = (array) config('plans.included', []);
        $unlimited = $this->unlimited($offers);
        $common = $this->commonFeatures($offers);
        $item = function (array $i) use ($unlimited, $common): ?array {
            if (isset($i['limit']) && ! ($unlimited[$i['limit']] ?? false)) {
                return null;
            }
            if (isset($i['feature'])) {
                if (! in_array($i['feature'], $common, true)) {
                    return null;
                }
                $row = $this->comparisonRow($i['feature']);
                $i['label'] ??= $row['label'] ?? $this->featureLabel($i['feature']);
                $i['help'] ??= $row['help'] ?? null;
            }

            return ['key' => $i['key'] ?? $i['limit'] ?? $i['feature'] ?? null, 'label' => (string) $i['label'], 'help' => $i['help'] ?? null, 'icon' => $i['icon'] ?? null];
        };

        $highlights = array_values(array_filter(array_map($item, (array) ($config['highlights'] ?? []))));
        $groups = [];
        $listed = [];
        foreach ((array) ($config['groups'] ?? []) as $name => $items) {
            $listed = [...$listed, ...array_filter(array_column($items, 'feature'))];
            if ($rows = array_values(array_filter(array_map($item, $items)))) {
                $groups[$name] = $rows;
            }
        }
        // Funcionalidade do comparativo que passou a valer em todos os planos e não está nas listas: entra no primeiro grupo.
        foreach ($common as $key) {
            if (! in_array($key, $listed, true) && ! FeatureManager::isBase($key) && $this->comparisonRow($key) && ($row = $item(['feature' => $key]))) {
                $first = array_key_first($groups) ?? 'Recursos';
                $groups[$first][] = $row;
            }
        }

        return ['highlights' => $highlights, 'groups' => $groups];
    }

    /**
     * Linhas do comparativo (só o que muda de um plano para outro): grupo => [rótulo, ajuda, valores por oferta
     * (true/false/texto) e, nas de limite, a chave em "limit"]. Limite que nenhum plano inclui e funcionalidade igual em
     * todos os planos (incluída em todos ou em nenhum) não entram; grupo vazio some.
     *
     * @return array<string, list<array{label:string, help:?string, values:list<bool|string>, limit?:string}>>
     */
    public function comparison(array $offers): array
    {
        $rows = [];
        foreach (config('plans.comparison', []) as $group => $items) {
            foreach ($items as $item) {
                if (isset($item['limit'])) {
                    $values = array_map(fn (array $o) => $this->limitText($item['limit'], $o['limits'][$item['limit']] ?? null), $offers);
                } elseif (isset($item['feature'])) {
                    $values = array_map(fn (array $o) => (bool) ($o['features'][$item['feature']] ?? true), $offers);
                } else {
                    continue;
                }
                if (count(array_unique($values)) < 2) {
                    continue;
                }
                $rows[$group][] = ['label' => $item['label'], 'help' => $item['help'] ?? null, 'values' => $values] + (isset($item['limit']) ? ['limit' => $item['limit']] : []);
            }
        }

        return $rows;
    }

    /** Dados prontos para JSON (API pública e página Plano e cobrança). */
    public function toArray(): array
    {
        $offers = $this->offers();

        return [
            'offers' => $offers,
            'max_savings_pct' => $this->maxSavings($offers),
            'comparison' => $this->comparison($offers),
            'included' => $this->included($offers),
            'unlimited' => $this->unlimited($offers),
            'usage' => $this->usage(),
        ];
    }

    /**
     * O Pague pelo uso e o excedente, para o site, com a tabela que vale hoje; null enquanto os dois não estiverem liberados para todos (no
     * piloto, só para algumas contas, o site não os anuncia).
     *
     * @return array<string, mixed>|null
     */
    public function usage(): ?array
    {
        foreach ([UsageBilling::USAGE, UsageBilling::OVERAGE] as $feature) {
            $why = $this->features->explain($feature);
            if (! $why['enabled'] || $why['level'] !== 'global') {
                return null;
            }
        }
        $plan = Plan::query()->where('active', true)->where('is_public', true)->get()->first(fn (Plan $p) => $p->usage_based);
        if (! $plan) {
            return null;
        }
        $price = UsagePrice::forMonth(UsageBilling::monthOf(now()));

        return [
            'plan_id' => $plan->id, 'name' => $plan->name, 'description' => $plan->description, 'badge' => $plan->badge, 'benefits' => array_values((array) $plan->benefits), 'url' => $this->checkoutUrl($plan),
            'free_envelopes' => $price->free_envelopes, 'free_months' => $price->free_months, 'tiers' => $price->tiers, 'overage_price' => (float) $price->overage_price, 'minimum' => (float) $price->minimum,
            'new_account_cap' => (int) Setting::get('usage.new_account_cap', UsageBilling::NEW_ACCOUNT_CAP),
        ] + ($this->linksOffered() ? [
            'link_price' => (float) $price->link_price, 'custom_link_price' => (float) $price->custom_link_price,
            'new_account_link_cap' => (int) Setting::get('usage.new_account_link_cap', ShortUrls::NEW_ACCOUNT_CAP),
        ] : []);
    }

    /**
     * Funcionalidades ligadas em todas as ofertas (o que não diferencia os planos).
     *
     * @return list<string>
     */
    protected function commonFeatures(array $offers): array
    {
        if ($offers === []) {
            return [];
        }
        $keys = array_keys((array) (reset($offers)['features'] ?? []));

        return array_values(array_filter($keys, fn ($k) => collect($offers)->every(fn ($o) => (bool) ($o['features'][$k] ?? false))));
    }

    /** Linha do comparativo de uma funcionalidade (rótulo e ajuda), ou null. */
    protected function comparisonRow(string $feature): ?array
    {
        foreach (config('plans.comparison', []) as $items) {
            foreach ($items as $item) {
                if (($item['feature'] ?? null) === $feature) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** O cartão de um plano que saiu de venda, só com ele: o pedido feito antes ainda pode ser pago. */
    public function single(Plan $plan): array
    {
        return $plan->cycle === 'yearly' ? $this->offer(null, $plan) : $this->offer($plan, null);
    }

    protected function offer(?Plan $monthly, ?Plan $yearly): array
    {
        $base = $monthly ?? $yearly;
        $text = fn (string $attr) => $monthly?->{$attr} ?: $yearly?->{$attr};
        // Gratuito e ordem pelo preço de tabela; o que se paga (e a economia do anual), com o desconto de cada plano.
        $free = $monthly && (float) $monthly->price <= 0 && (! $yearly || (float) $yearly->price <= 0);
        $monthlyPrice = $monthly ? $monthly->effectivePrice() : null;
        $yearlyPrice = $yearly ? $yearly->effectivePrice() : null;
        $custom = $text('cta_label');
        // Botão de cada ciclo: o texto do Superadmin ou, com teste grátis, "Testar grátis por X dias".
        $cta = fn (Plan $p) => $custom ?: ($p->hasTrial() ? 'Testar grátis por '.self::days((int) $p->trial_days) : 'Assinar agora');

        $yearlyData = null;
        if ($yearly && $yearlyPrice > 0) {
            $perMonth = round($yearlyPrice / 12, 2);
            $savingsPct = null;
            $savingsValue = null;
            $monthsFree = null;
            if ($monthlyPrice > 0) {
                $full = $monthlyPrice * 12;
                $ratio = 1 - $yearlyPrice / $full;
                if ($ratio > 0.005) {
                    $savingsPct = (int) floor($ratio * 100 + 1e-9);
                    $savingsValue = round($full - $yearlyPrice, 2);
                    $months = 12 - $yearlyPrice / $monthlyPrice;
                    $monthsFree = $months >= 0.95 && abs($months - round($months)) < 0.05 ? (int) round($months) : null;
                }
            }
            $yearlyData = [
                'plan_id' => $yearly->id,
                'price' => $yearlyPrice,
                'list_price' => (float) $yearly->price,
                'discount_pct' => (int) $yearly->discount_pct,
                'per_month' => $perMonth,
                'trial_days' => $yearly->hasTrial() ? (int) $yearly->trial_days : 0,
                'savings_pct' => $savingsPct ?: null,
                'savings_value' => $savingsValue,
                'months_free' => $monthsFree,
                'cta' => $cta($yearly),
                'url' => $this->checkoutUrl($yearly),
            ];
        }

        $limits = [
            'users' => $base->max_users,
            'envelopes' => $base->max_envelopes_month,
            'whatsapp' => $base->max_whatsapp_month,
            'sms' => $base->max_sms_month,
        ] + ($this->linksOffered() ? ['short_links' => $base->max_short_links_month, 'custom_links' => $base->max_custom_links] : []);
        $purchasable = (bool) (($monthly?->purchasable ?? true) && ($yearly?->purchasable ?? true));

        return [
            'key' => 'plano-'.$base->id,
            'name' => $monthly?->name ?? trim(preg_replace('/\s+anual$/iu', '', (string) $yearly?->name)),
            'description' => $text('description'),
            'badge' => $text('badge'),
            'benefits' => array_values(array_filter(array_map('trim', (array) ($text('benefits') ?: [])))),
            'cta' => $custom ?: ($free ? 'Começar grátis' : 'Assinar agora'),
            'free' => $free,
            // Plano gratuito de entrada: quantos dias vale (só no cadastro, uma vez por conta; depois, um plano pago).
            'free_days' => $free ? $base->freeDays() : null,
            'purchasable' => $purchasable,
            'sort' => (int) ($base->sort_order ?? 0),
            'reference_price' => $monthly ? (float) $monthly->price : ((float) $yearly->price / 12),
            // Maior teste grátis entre os ciclos (selo do cartão); o de cada ciclo fica em monthly/yearly.
            'trial_days' => max($monthly?->hasTrial() ? (int) $monthly->trial_days : 0, $yearly?->hasTrial() ? (int) $yearly->trial_days : 0),
            'monthly' => $monthly ? [
                'plan_id' => $monthly->id,
                'price' => $monthlyPrice,
                'list_price' => (float) $monthly->price,
                'discount_pct' => (int) $monthly->discount_pct,
                'trial_days' => $monthly->hasTrial() ? (int) $monthly->trial_days : 0,
                'cta' => $free ? ($custom ?: 'Começar grátis') : $cta($monthly),
                'url' => $this->checkoutUrl($monthly),
            ] : null,
            'yearly' => $yearlyData,
            'limits' => $limits,
            'highlights' => $this->highlights($limits),
            'quotas' => $this->quotas($limits),
            'features' => $this->features->forPlan($base->id),
        ];
    }

    /** Os links curtos só são anunciados com a funcionalidade ligada para todos e o domínio no ar; no piloto, não. */
    public function linksOffered(): bool
    {
        $why = $this->features->explain(ShortUrls::FEATURE);

        return ShortLink::domain() !== null && $why['enabled'] && $why['level'] === 'global';
    }

    /** Linhas automáticas do cartão, sempre fiéis aos limites cadastrados. */
    protected function highlights(array $limits): array
    {
        $lines = [];
        $lines[] = $limits['users'] === null ? 'Usuários ilimitados' : ($limits['users'] === 1 ? '1 usuário' : self::number($limits['users']).' usuários');
        $lines[] = $limits['envelopes'] === null ? 'Envelopes ilimitados' : self::number($limits['envelopes']).($limits['envelopes'] === 1 ? ' envelope por mês' : ' envelopes por mês');
        if ($limits['whatsapp'] !== 0) {
            $lines[] = $limits['whatsapp'] === null ? 'WhatsApp ilimitado' : self::number($limits['whatsapp']).' mensagens de WhatsApp por mês';
        }
        if ($limits['sms'] !== 0) {
            $lines[] = $limits['sms'] === null ? 'SMS ilimitado' : self::number($limits['sms']).' SMS por mês';
        }
        foreach ($this->linkQuotas($limits) as $q) {
            $lines[] = trim($q['value'].' '.$q['text']);
        }
        $lines[] = 'Armazenamento ilimitado';

        return $lines;
    }

    /**
     * Limites do cartão, estruturados (site e app): o número em "value" (null quando ilimitado) e o texto ao lado. Os
     * ilimitados (unlimited) ganham destaque; WhatsApp e SMS que o plano não inclui não aparecem.
     *
     * @return list<array{key:string, value:?string, text:string, unlimited:bool}>
     */
    protected function quotas(array $limits): array
    {
        $line = fn (string $key, ?int $n, string $one, string $many, string $unlimited) => $n === null
            ? ['key' => $key, 'value' => null, 'text' => $unlimited, 'unlimited' => true]
            : ['key' => $key, 'value' => self::number($n), 'text' => $n === 1 ? $one : $many, 'unlimited' => false];

        $items = [
            $line('envelopes', $limits['envelopes'], 'envelope por mês', 'envelopes por mês', 'Envelopes ilimitados'),
            $line('users', $limits['users'], 'usuário', 'usuários', 'Usuários ilimitados'),
        ];
        if ($limits['whatsapp'] !== 0) {
            $items[] = $line('whatsapp', $limits['whatsapp'], 'mensagem de WhatsApp por mês', 'mensagens de WhatsApp por mês', 'WhatsApp ilimitado');
        }
        if ($limits['sms'] !== 0) {
            $items[] = $line('sms', $limits['sms'], 'SMS por mês', 'SMS por mês', 'SMS ilimitado');
        }

        return [...$items, ...$this->linkQuotas($limits)];
    }

    /** As linhas dos links curtos, no fim do cartão; vazio enquanto eles não são anunciados. @return list<array{key:string, value:?string, text:string, unlimited:bool}> */
    protected function linkQuotas(array $limits): array
    {
        $texts = [
            'short_links' => ['link curto por mês', 'links curtos por mês', 'Links curtos ilimitados'],
            'custom_links' => ['link curto com final personalizado', 'links curtos com final personalizado', 'Finais personalizados ilimitados'],
        ];

        return collect($texts)->filter(fn ($text, string $key) => array_key_exists($key, $limits) && $limits[$key] !== 0)->map(fn (array $text, string $key) => $limits[$key] === null
            ? ['key' => $key, 'value' => null, 'text' => $text[2], 'unlimited' => true]
            : ['key' => $key, 'value' => self::number($limits[$key]), 'text' => $text[$limits[$key] === 1 ? 0 : 1], 'unlimited' => false])->values()->all();
    }

    protected function limitText(string $limit, ?int $value): string|bool
    {
        if ($value === null) {
            return 'Ilimitado';
        }
        if ($value === 0) {
            return false;
        }

        return self::number($value);
    }

    public function featureLabel(string $key): string
    {
        if ($row = $this->comparisonRow($key)) {
            return $row['label'];
        }
        foreach ((array) config('plans.included.groups', []) as $items) {
            foreach ($items as $item) {
                if (($item['feature'] ?? null) === $key && isset($item['label'])) {
                    return $item['label'];
                }
            }
        }

        return collect(FeatureManager::CATALOG)->firstWhere('key', $key)['name'] ?? $key;
    }

    /** Entrada única da contratação no app: decide entre cadastro e Plano e cobrança (CheckoutController). */
    public function checkoutUrl(Plan $plan): string
    {
        return rtrim((string) config('app.url'), '/').'/contratar/'.$plan->id;
    }

    /** "1 dia", "14 dias". */
    /** Dias em texto; anos inteiros (365, 730...) em anos: "1 ano", como no plano gratuito. */
    public static function days(int $n): string
    {
        if ($n >= 365 && $n % 365 === 0) {
            return $n === 365 ? '1 ano' : ($n / 365).' anos';
        }

        return $n === 1 ? '1 dia' : $n.' dias';
    }

    public static function number(int|float $n): string
    {
        return number_format($n, 0, ',', '.');
    }

    public static function money(float $value, bool $cents = true): string
    {
        return 'R$ '.number_format($value, $cents ? 2 : 0, ',', '.');
    }

    /** @return Collection<int, Plan> */
    public static function publicPlans(): Collection
    {
        return Plan::query()->where('active', true)->where('is_public', true)->orderBy('sort_order')->orderBy('price')->get();
    }
}
