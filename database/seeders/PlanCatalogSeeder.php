<?php

namespace Database\Seeders;

use App\Models\FeatureOverride;
use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de lançamento (estratégia em docs/estrategia-comercial.md).
 * Linha da assinatura: Rubrica → Firma → Selo → Chancela; anual = 10 meses (2 grátis).
 * Armazenamento é ilimitado em todos. O plano "Interno" nunca é tocado.
 *
 * run(): só cria o que falta (não desfaz ajustes feitos no Superadmin).
 * apply(): grava o catálogo por cima (usado uma vez pela migration de lançamento).
 */
class PlanCatalogSeeder extends Seeder
{
    public const PROTECTED = 'Interno';

    /** Planos semeados antes do lançamento → nome novo (mantém o id). */
    public const LEGACY = ['Essencial' => 'Firma', 'Profissional' => 'Selo', 'Empresarial' => 'Chancela'];

    /** Site e contratação (Superadmin › Planos › Site e contratação): para quem é cada faixa e o selo. */
    public const SITE = [
        'Rubrica' => ['sort_order' => 10, 'description' => 'Para experimentar ou para quem assina poucos documentos.'],
        'Firma' => ['sort_order' => 20, 'description' => 'Para autônomos, profissionais liberais e MEI.'],
        'Selo' => ['sort_order' => 30, 'description' => 'Para escritórios e pequenas empresas com equipe.', 'badge' => 'Mais popular'],
        'Chancela' => ['sort_order' => 40, 'description' => 'Para empresas com alto volume de documentos.'],
    ];

    /** Funcionalidades desligadas por plano (as demais seguem o padrão global). */
    protected const OFF = [
        'Rubrica' => ['reports', 'webhooks', 'bulk_actions', 'access_code', 'docx_conversion'],
        'Firma' => ['webhooks', 'bulk_actions'],
    ];

    public static function catalog(): array
    {
        $tiers = [
            // nome, mensal, anual, usuários, envelopes/mês, WhatsApp/mês, SMS/mês
            ['Rubrica', 0.00, null, 1, 5, 0, 0],
            ['Firma', 29.90, 299.00, 3, 40, 20, 10],
            ['Selo', 69.90, 699.00, 10, 200, 100, 50],
            ['Chancela', 149.90, 1499.00, null, null, 300, 150],
        ];
        $plans = [];
        foreach ($tiers as [$name, $monthly, $yearly, $users, $envelopes, $whatsapp, $sms]) {
            $limits = ['max_users' => $users, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => $whatsapp, 'max_sms_month' => $sms, 'active' => true];
            $plans[] = ['name' => $name, 'price' => $monthly, 'cycle' => 'monthly', 'off' => self::OFF[$name] ?? []] + $limits;
            if ($yearly !== null) {
                $plans[] = ['name' => "$name Anual", 'price' => $yearly, 'cycle' => 'yearly', 'off' => self::OFF[$name] ?? []] + $limits;
            }
        }

        return $plans;
    }

    /**
     * Só as colunas que já existem: a migration de lançamento roda antes da que cria max_sms_month (a cota de SMS do
     * catálogo é gravada pela própria migration do SMS).
     */
    protected function attributes(array $p): array
    {
        $columns = Schema::getColumnListing('plans');

        return collect($p)->except('off')->filter(fn ($v, $k) => in_array($k, $columns, true))->all();
    }

    public function run(): void
    {
        $created = [];
        foreach (self::catalog() as $p) {
            $plan = Plan::withTrashed()->firstOrCreate(['name' => $p['name']], $this->attributes($p));
            if ($plan->wasRecentlyCreated) {
                $this->features($plan, $p['off']);
                $created[] = $plan->name;
            }
        }
        $this->site($created);
    }

    /**
     * Campos do site para os planos do catálogo: públicos, ordem, para quem é, selo e o anual ligado ao mensal.
     * Só mexe nos planos informados (o run() não desfaz ajustes feitos no Superadmin).
     */
    protected function site(array $names): void
    {
        if (! $names || ! Schema::hasColumn('plans', 'is_public')) {
            return;
        }
        foreach (self::SITE as $base => $fields) {
            $monthly = Plan::where('name', $base)->where('cycle', 'monthly')->first();
            foreach ([$base, "$base Anual"] as $name) {
                if (! in_array($name, $names, true) || ! ($plan = Plan::where('name', $name)->first())) {
                    continue;
                }
                $plan->forceFill($fields + ['is_public' => true, 'monthly_plan_id' => $plan->cycle === 'yearly' ? $monthly?->id : null])->save();
            }
        }
    }

    public function apply(): void
    {
        foreach (self::LEGACY as $old => $new) {
            if (! Plan::withTrashed()->where('name', $new)->exists()) {
                Plan::withTrashed()->where('name', $old)->update(['name' => $new]);
            }
        }
        foreach (self::catalog() as $p) {
            $plan = Plan::withTrashed()->where('name', $p['name'])->first() ?? new Plan;
            $plan->fill($this->attributes($p) + ['name' => $p['name']])->save();
            if ($plan->trashed()) {
                $plan->restore();
            }
            FeatureOverride::where(['scope' => 'plan', 'scope_id' => $plan->id])->delete();
            $this->features($plan, $p['off']);
        }
        $this->site(array_column(self::catalog(), 'name'));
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
