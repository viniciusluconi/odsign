<?php

namespace Tests\Concerns;

use App\Models\FeatureOverride;
use App\Models\Plan;
use App\Services\FeatureManager;

/**
 * Catálogo dos testes de planos, contratação, cupons e site: valores fixos daqui (os do catálogo de lançamento, com os
 * nomes atuais e os anuais), independentes do catálogo à venda, que o Superadmin muda quando quiser. Troca os planos
 * semeados pelas migrations (menos o Interno) por estes.
 *
 * @return array<string, Plan> por nome ('Starter', 'Team', 'Team Anual', 'Business', 'Business Anual', 'Corporate', 'Corporate Anual')
 */
trait TestPlans
{
    protected function testPlans(): array
    {
        $old = Plan::withTrashed()->where('name', '<>', 'Interno')->pluck('id');
        FeatureOverride::where('scope', 'plan')->whereIn('scope_id', $old)->delete();
        Plan::withTrashed()->whereIn('id', $old)->update(['monthly_plan_id' => null]);
        Plan::withTrashed()->whereIn('id', $old)->forceDelete();

        $tiers = [
            // nome, mensal, anual, usuários, envelopes/mês, WhatsApp/mês, SMS/mês, ordem, para quem é, selo, desligadas
            ['Starter', 0.00, null, 1, 5, 0, 0, 10, 'Para experimentar ou para quem assina poucos documentos.', null, ['reports', 'webhooks', 'bulk_actions', 'access_code', 'docx_conversion']],
            ['Team', 29.90, 299.00, 3, 40, 20, 10, 20, 'Para autônomos, profissionais liberais e MEI.', null, ['webhooks', 'bulk_actions']],
            ['Business', 69.90, 699.00, 10, 200, 100, 50, 30, 'Para escritórios e pequenas empresas com equipe.', 'Mais popular', []],
            ['Corporate', 149.90, 1499.00, null, null, 300, 150, 40, 'Para empresas com alto volume de documentos.', null, []],
        ];
        $plans = [];
        foreach ($tiers as [$name, $monthly, $yearly, $users, $envelopes, $whatsapp, $sms, $order, $description, $badge, $off]) {
            $base = ['max_users' => $users, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => $whatsapp, 'max_sms_month' => $sms,
                'active' => true, 'is_public' => true, 'purchasable' => true, 'sort_order' => $order, 'description' => $description, 'badge' => $badge];
            $plans[$name] = Plan::factory()->create(['name' => $name, 'price' => $monthly, 'cycle' => 'monthly'] + $base);
            if ($yearly !== null) {
                $plans["$name Anual"] = Plan::factory()->create(['name' => "$name Anual", 'price' => $yearly, 'cycle' => 'yearly', 'monthly_plan_id' => $plans[$name]->id] + $base);
            }
            foreach ($off as $key) {
                foreach (array_filter([$plans[$name], $plans["$name Anual"] ?? null]) as $plan) {
                    FeatureOverride::create(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $plan->id, 'enabled' => false]);
                }
            }
        }
        app(FeatureManager::class)->flush();

        return $plans;
    }
}
