<?php

use App\Services\FeatureManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leva o catálogo de lançamento (Rubrica, Firma, Selo, Chancela e os anuais) ao catálogo à venda em 18/11/2026
 * (Starter, Team, Business, Corporate, só mensais, com 16% de desconto), o mesmo do PlanCatalogSeeder.
 *
 * Só nas instalações em que o catálogo de lançamento ainda está como foi semeado (existe "Rubrica" e não existe
 * "Starter"): instalação nova, demonstração e testes. Na produção o catálogo já foi trocado pelo Superadmin › Planos
 * e nada muda. Valores copiados aqui de propósito (a migration não depende do seeder). O "Interno" não é tocado.
 */
return new class extends Migration
{
    protected const RENAME = ['Rubrica' => 'Starter', 'Firma' => 'Team', 'Selo' => 'Business', 'Chancela' => 'Corporate'];

    protected const YEARLY = ['Firma Anual', 'Selo Anual', 'Chancela Anual'];

    protected const PLANS = [
        // preço de tabela, desconto %, dias grátis, envelopes/mês, ordem, para quem é, selo, destaques, botão
        'Starter' => [0.00, 0, 30, 5, 0, null, null, null, null],
        'Team' => [34.52, 16, 0, 40, 30, 'Para autônomos, profissionais liberais e MEI.', null, ['Suporte com Agente IA'], 'Contratar'],
        'Business' => [82.14, 16, 0, 140, 40, 'Para escritórios e pequenas empresas com equipe.', 'Recomendado', null, 'Contratar'],
        'Corporate' => [177.38, 16, 0, 300, 50, 'Para empresas com alto volume de documentos.', null, null, 'Contratar'],
    ];

    protected const OFF = [
        'Starter' => ['bulk_actions', 'access_code', 'docx_conversion', 'reminders', 'templates', 'folders', 'reports', 'webhooks'],
        'Team' => ['bulk_actions', 'access_code', 'docx_conversion', 'reminders', 'templates', 'folders', 'reports', 'webhooks'],
        'Business' => ['access_code', 'reminders', 'templates', 'webhooks'],
    ];

    public function up(): void
    {
        if (! DB::table('plans')->where('name', 'Rubrica')->exists() || DB::table('plans')->where('name', 'Starter')->exists()) {
            return;
        }
        $now = now();
        // A lixeira acabou em 02/12/2026 (sem deleted_at): rodada de novo, a migração não depende dela.
        $trash = Schema::hasColumn('plans', 'deleted_at');
        foreach (self::YEARLY as $name) {
            $trash
                ? DB::table('plans')->where('name', $name)->whereNull('deleted_at')->update(['deleted_at' => $now, 'updated_at' => $now])
                : DB::table('plans')->where('name', $name)->update(['active' => false, 'is_public' => false, 'updated_at' => $now]);
        }
        foreach (self::RENAME as $old => $new) {
            $id = DB::table('plans')->where('name', $old)->value('id');
            if (! $id) {
                continue;
            }
            [$price, $discount, $days, $envelopes, $order, $description, $badge, $benefits, $cta] = self::PLANS[$new];
            DB::table('plans')->where('id', $id)->update([
                'name' => $new, 'price' => $price, 'discount_pct' => $discount, 'trial_days' => $days, 'cycle' => 'monthly',
                'max_users' => null, 'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => null, 'max_sms_month' => 0,
                'active' => true, 'is_public' => true, 'purchasable' => true, 'sort_order' => $order, 'badge' => $badge,
                'description' => $description, 'benefits' => $benefits ? json_encode($benefits, JSON_UNESCAPED_UNICODE) : null,
                'cta_label' => $cta, 'monthly_plan_id' => null, 'updated_at' => $now,
            ] + ($trash ? ['deleted_at' => null] : []));
            DB::table('feature_overrides')->where(['scope' => 'plan', 'scope_id' => $id])->delete();
            foreach (self::OFF[$new] ?? [] as $key) {
                DB::table('feature_overrides')->insert(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $id, 'enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (class_exists(FeatureManager::class)) {
            app(FeatureManager::class)->flush();
        }
    }

    public function down(): void
    {
        // Dado comercial: sem reversão automática.
    }
};
