<?php

use App\Services\FeatureManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aplica o catálogo de lançamento (Rubrica, Firma, Selo, Chancela + anuais) uma única vez.
 * Renomeia os planos semeados antes (Essencial/Profissional/Empresarial). O plano "Interno" não é tocado.
 *
 * Valores copiados do PlanCatalogSeeder de 10/11/2026 (a migration não depende mais dele: o seeder passou a descrever
 * o catálogo atual, e o alinhamento de 18/11/2026 leva este ao atual nas instalações novas).
 */
return new class extends Migration
{
    protected const LEGACY = ['Essencial' => 'Firma', 'Profissional' => 'Selo', 'Empresarial' => 'Chancela'];

    protected const OFF = [
        'Rubrica' => ['reports', 'webhooks', 'bulk_actions', 'access_code', 'docx_conversion'],
        'Firma' => ['webhooks', 'bulk_actions'],
    ];

    public function up(): void
    {
        foreach (self::LEGACY as $old => $new) {
            if (! DB::table('plans')->where('name', $new)->exists()) {
                DB::table('plans')->where('name', $old)->update(['name' => $new]);
            }
        }
        $columns = Schema::getColumnListing('plans');
        $tiers = [
            // nome, mensal, anual, usuários, envelopes/mês, WhatsApp/mês
            ['Rubrica', 0.00, null, 1, 5, 0],
            ['Firma', 29.90, 299.00, 3, 40, 20],
            ['Selo', 69.90, 699.00, 10, 200, 100],
            ['Chancela', 149.90, 1499.00, null, null, 300],
        ];
        foreach ($tiers as [$name, $monthly, $yearly, $users, $envelopes, $whatsapp]) {
            $limits = ['max_users' => $users, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => $whatsapp, 'active' => true];
            $this->plan(['name' => $name, 'price' => $monthly, 'cycle' => 'monthly'] + $limits, self::OFF[$name] ?? [], $columns);
            if ($yearly !== null) {
                $this->plan(['name' => "$name Anual", 'price' => $yearly, 'cycle' => 'yearly'] + $limits, self::OFF[$name] ?? [], $columns);
            }
        }
        if (class_exists(FeatureManager::class)) {
            app(FeatureManager::class)->flush();
        }
    }

    protected function plan(array $attrs, array $off, array $columns): void
    {
        $attrs = array_intersect_key($attrs, array_flip($columns));
        $now = now();
        $id = DB::table('plans')->where('name', $attrs['name'])->value('id');
        if ($id) {
            DB::table('plans')->where('id', $id)->update($attrs + ['updated_at' => $now] + (in_array('deleted_at', $columns, true) ? ['deleted_at' => null] : []));
        } else {
            $id = DB::table('plans')->insertGetId($attrs + ['created_at' => $now, 'updated_at' => $now]);
        }
        DB::table('feature_overrides')->where(['scope' => 'plan', 'scope_id' => $id])->delete();
        foreach ($off as $key) {
            DB::table('feature_overrides')->insert(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $id, 'enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Dado comercial: sem reversão automática (backup em /root/odsign-backups).
    }
};
