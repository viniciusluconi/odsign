<?php

use App\Services\FeatureManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Instalação nova nasce com os preços e os limites de hoje (decisão de 23/12/2026; docs/pendencias.md, Planos), os mesmos do
 * PlanCatalogSeeder: as migrations anteriores deixam o catálogo de 23/11/2026. Só numa instalação ainda sem nenhuma conta: na que
 * está em uso, como a produção, os planos mudam só em Superadmin › Planos.
 */
return new class extends Migration
{
    protected const PLANS = [
        // preço de tabela, envelopes/mês, WhatsApp/mês e SMS/mês (null = ilimitado)
        'Starter' => [0.00, 5, null, null],
        'Team' => [23.80, 20, null, null],
        'Business' => [59.51, 60, null, null],
        'Corporate' => [141.67, 120, null, null],
        'Enterprise' => [226.19, 300, null, null],
    ];

    public function up(): void
    {
        if (DB::table('accounts')->exists()) {
            return;
        }
        foreach (self::PLANS as $name => [$price, $envelopes, $whatsapp, $sms]) {
            $id = DB::table('plans')->where('name', $name)->value('id');
            if (! $id) {
                continue;
            }
            // Sem os destaques do atendimento por IA e do volume sob medida, que não existem.
            DB::table('plans')->where('id', $id)->update(['price' => $price, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => $whatsapp, 'max_sms_month' => $sms, 'benefits' => null, 'updated_at' => now()]);
            // Ações em lote em todos os planos.
            DB::table('feature_overrides')->where(['feature_key' => 'bulk_actions', 'scope' => 'plan', 'scope_id' => $id])->delete();
        }
        if (class_exists(FeatureManager::class)) {
            app(FeatureManager::class)->flush();
        }
    }

    public function down(): void {}
};
