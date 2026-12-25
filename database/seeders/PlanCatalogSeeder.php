<?php

namespace Database\Seeders;

use App\Models\FeatureOverride;
use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de uma instalação nova, com os preços e os limites que estavam à venda em 23/12/2026 (docs/estrategia-comercial.md).
 *
 * Starter grátis por um ano (Plan::freeDays), com 5 envelopes por mês; e Team, Business, Corporate e Enterprise, só mensais, com
 * 16% de desconto sobre o preço de tabela. Usuários, WhatsApp, SMS e armazenamento ilimitados em todos; o que muda é o volume de envelopes e os recursos. A migration
 * 2026_12_24_100006_current_catalog_for_new_installs leva a instalação nova a este. O plano "Interno" nunca é tocado.
 *
 * Preços, limites e recursos valem a partir do Superadmin › Planos: este seeder só cria o que falta numa instalação
 * nova (run) e nunca desfaz um ajuste. Para trocar o catálogo de uma instalação, mude em Superadmin › Planos.
 */
class PlanCatalogSeeder extends Seeder
{
    public const PROTECTED = 'Interno';

    /**
     * Nomes antigos → nome atual (mantém o id), o mais recente primeiro: o catálogo de lançamento (Rubrica, Firma, Selo,
     * Chancela) e o de antes dele (Essencial, Profissional, Empresarial). Os anuais de lançamento saíram de venda.
     */
    public const LEGACY = [
        'Rubrica' => 'Starter', 'Firma' => 'Team', 'Selo' => 'Business', 'Chancela' => 'Corporate',
        'Essencial' => 'Team', 'Profissional' => 'Business', 'Empresarial' => 'Corporate',
    ];

    /** Site e contratação (Superadmin › Planos › Site e contratação): ordem, para quem é cada faixa, selo e botão. */
    public const SITE = [
        'Starter' => ['sort_order' => 0, 'description' => 'Para experimentar o ODSign antes de contratar.'],
        'Team' => ['sort_order' => 30, 'description' => 'Para autônomos, profissionais liberais e MEI.', 'cta_label' => 'Contratar'],
        'Business' => ['sort_order' => 40, 'description' => 'Para escritórios e pequenas empresas com equipe.', 'badge' => 'Recomendado', 'cta_label' => 'Contratar'],
        'Corporate' => ['sort_order' => 50, 'description' => 'Para empresas com volume alto e integrações.', 'cta_label' => 'Contratar'],
        'Enterprise' => ['sort_order' => 60, 'description' => 'Para operações com grande volume de documentos.', 'cta_label' => 'Contratar'],
    ];

    /**
     * Funcionalidades desligadas por plano (as demais seguem o padrão global; as de base valem em todos). Lembretes,
     * Word → PDF, pastas, documentos pedidos e ações em lote valem em todos; o envio em massa parte de um modelo (FeatureManager::REQUIRES)
     * e fica desligado à parte para valer só a partir do Business.
     */
    public const OFF = [
        'Starter' => ['templates', 'bulk_send', 'access_code', 'auth_document', 'auth_selfie', 'reports', 'webhooks'],
        'Team' => ['bulk_send', 'reports', 'webhooks'],
        'Business' => ['webhooks'],
    ];

    public static function catalog(): array
    {
        $tiers = [
            // nome, preço de tabela, desconto %, dias grátis, envelopes/mês, WhatsApp/mês e SMS/mês (null = ilimitado;
            // usuários: ilimitados) e links curtos/mês; em todos, um final personalizado
            ['Starter', 0.00, 0, 365, 5, null, null, 2],
            ['Team', 23.80, 16, 0, 20, null, null, 5],
            ['Business', 59.51, 16, 0, 60, null, null, 10],
            ['Corporate', 141.67, 16, 0, 120, null, null, 15],
            ['Enterprise', 226.19, 16, 0, 300, null, null, 20],
        ];
        $plans = [];
        foreach ($tiers as [$name, $price, $discount, $days, $envelopes, $whatsapp, $sms, $links]) {
            $plans[] = [
                'name' => $name, 'price' => $price, 'discount_pct' => $discount, 'trial_days' => $days, 'cycle' => 'monthly',
                'max_users' => null, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => $whatsapp, 'max_sms_month' => $sms,
                'max_short_links_month' => $links, 'max_custom_links' => 1,
                'active' => true, 'is_public' => true, 'purchasable' => true, 'off' => self::OFF[$name] ?? [],
            ] + (self::SITE[$name] ?? []);
        }

        return $plans;
    }

    /** Só as colunas que existem nesta instalação. */
    protected function attributes(array $p): array
    {
        $columns = Schema::getColumnListing('plans');

        return collect($p)->except('off')->filter(fn ($v, $k) => in_array($k, $columns, true))->all();
    }

    /** Renomeia os planos de nome antigo (quando o atual ainda não existe) e cria os que faltam; nunca muda valores. */
    public function run(): void
    {
        foreach (self::LEGACY as $old => $new) {
            if (! Plan::query()->where('name', $new)->exists()) {
                Plan::query()->where('name', $old)->first()?->forceFill(['name' => $new])->save();
            }
        }
        foreach (self::catalog() as $p) {
            $plan = Plan::query()->firstOrCreate(['name' => $p['name']], $this->attributes($p));
            if ($plan->wasRecentlyCreated) {
                $this->features($plan, $p['off']);
            }
        }
    }

    protected function features(Plan $plan, array $off): void
    {
        if ($plan->name === self::PROTECTED) {
            return;
        }
        foreach ($off as $key) {
            FeatureOverride::updateOrCreate(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $plan->id], ['enabled' => false]);
        }
    }
}
