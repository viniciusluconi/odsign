<?php

namespace Database\Seeders;

use App\Models\FeatureOverride;
use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo à venda (o mesmo da produção em 23/11/2026; pesquisa e estratégia em docs/estrategia-comercial.md): Starter
 * grátis por alguns dias (Plan::freeDays) e Team, Business, Corporate e Enterprise, só mensais, com 16% de desconto sobre
 * o preço de tabela. Usuários e WhatsApp ilimitados e armazenamento ilimitado em todos; o que muda é o volume de envelopes
 * e os recursos. A migration 2026_11_23_120000_expand_plan_catalog leva o catálogo de 18/11 a este. O plano "Interno"
 * nunca é tocado.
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
        'Team' => ['sort_order' => 30, 'description' => 'Para autônomos, profissionais liberais e MEI.', 'benefits' => ['Suporte com Agente IA'], 'cta_label' => 'Contratar'],
        'Business' => ['sort_order' => 40, 'description' => 'Para escritórios e pequenas empresas com equipe.', 'badge' => 'Recomendado', 'cta_label' => 'Contratar'],
        'Corporate' => ['sort_order' => 50, 'description' => 'Para empresas com volume alto e integrações.', 'cta_label' => 'Contratar'],
        'Enterprise' => ['sort_order' => 60, 'description' => 'Para operações com grande volume de documentos.', 'benefits' => ['Volume sob medida acima de 1.000 envelopes'], 'cta_label' => 'Contratar'],
    ];

    /**
     * Funcionalidades desligadas por plano (as demais seguem o padrão global; as de base valem em todos). Lembretes,
     * Word → PDF, pastas e documentos pedidos valem em todos; o envio em massa parte de um modelo (FeatureManager::REQUIRES)
     * e fica desligado à parte para valer só a partir do Business.
     */
    public const OFF = [
        'Starter' => ['templates', 'bulk_send', 'access_code', 'reports', 'bulk_actions', 'webhooks'],
        'Team' => ['bulk_send', 'reports', 'bulk_actions', 'webhooks'],
        'Business' => ['webhooks'],
    ];

    public static function catalog(): array
    {
        $tiers = [
            // nome, preço de tabela, desconto %, dias grátis, envelopes/mês, SMS/mês (usuários e WhatsApp: ilimitados)
            ['Starter', 0.00, 0, 30, 10, 0],
            ['Team', 34.52, 16, 0, 50, 0],
            ['Business', 82.14, 16, 0, 150, 0],
            ['Corporate', 177.38, 16, 0, 400, 0],
            ['Enterprise', 415.48, 16, 0, 1000, 0],
        ];
        $plans = [];
        foreach ($tiers as [$name, $price, $discount, $days, $envelopes, $sms]) {
            $plans[] = [
                'name' => $name, 'price' => $price, 'discount_pct' => $discount, 'trial_days' => $days, 'cycle' => 'monthly',
                'max_users' => null, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => null, 'max_sms_month' => $sms,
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
            if (! Plan::withTrashed()->where('name', $new)->exists()) {
                Plan::withTrashed()->where('name', $old)->first()?->forceFill(['name' => $new])->save();
            }
        }
        foreach (self::catalog() as $p) {
            $plan = Plan::withTrashed()->firstOrCreate(['name' => $p['name']], $this->attributes($p));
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
