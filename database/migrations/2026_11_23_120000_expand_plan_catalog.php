<?php

use App\Services\FeatureManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leva o catálogo à venda de 18/11/2026 (Starter, Team, Business e Corporate) ao de 23/11/2026, o mesmo do
 * PlanCatalogSeeder (pesquisa de mercado e decisões em docs/estrategia-comercial.md): os mesmos preços com mais
 * envelopes, lembretes automáticos, Word → PDF e pastas em todos os planos, modelos e código de acesso desde o Team,
 * envio em massa, relatórios e ações em lote desde o Business, e o Enterprise novo no topo.
 *
 * Só onde o catálogo de 18/11 continua exatamente como foi deixado (os quatro planos com os valores, os textos e os
 * recursos daquele dia, e nenhum plano chamado Enterprise): instalação nova, testes e a produção, que seguia assim em
 * 23/11/2026. Catálogo já ajustado no Superadmin › Planos não é tocado. Valores copiados aqui de propósito (a migration
 * não depende do seeder). O "Interno" não é tocado.
 */
return new class extends Migration
{
    /** Catálogo de 18/11 (2026_11_18_110000_align_plan_catalog): precisa estar intacto para a troca. */
    protected const BEFORE = [
        // preço de tabela, desconto %, dias grátis, envelopes/mês, ordem, para quem é, selo, destaques, botão, desligadas
        'Starter' => [0.00, 0, 30, 5, 0, null, null, null, null, ['access_code', 'bulk_actions', 'docx_conversion', 'folders', 'reminders', 'reports', 'templates', 'webhooks']],
        'Team' => [34.52, 16, 0, 40, 30, 'Para autônomos, profissionais liberais e MEI.', null, ['Suporte com Agente IA'], 'Contratar', ['access_code', 'bulk_actions', 'docx_conversion', 'folders', 'reminders', 'reports', 'templates', 'webhooks']],
        'Business' => [82.14, 16, 0, 140, 40, 'Para escritórios e pequenas empresas com equipe.', 'Recomendado', null, 'Contratar', ['access_code', 'reminders', 'templates', 'webhooks']],
        'Corporate' => [177.38, 16, 0, 300, 50, 'Para empresas com alto volume de documentos.', null, null, 'Contratar', []],
    ];

    /** Catálogo de 23/11 (usuários e WhatsApp ilimitados, SMS 0 e só mensal em todos). */
    protected const PLANS = [
        // preço de tabela, desconto %, dias grátis, envelopes/mês, ordem, para quem é, selo, destaques, botão, desligadas
        'Starter' => [0.00, 0, 30, 10, 0, 'Para experimentar o ODSign antes de contratar.', null, null, null, ['templates', 'bulk_send', 'access_code', 'reports', 'bulk_actions', 'webhooks']],
        'Team' => [34.52, 16, 0, 50, 30, 'Para autônomos, profissionais liberais e MEI.', null, ['Suporte com Agente IA'], 'Contratar', ['bulk_send', 'reports', 'bulk_actions', 'webhooks']],
        'Business' => [82.14, 16, 0, 150, 40, 'Para escritórios e pequenas empresas com equipe.', 'Recomendado', null, 'Contratar', ['webhooks']],
        'Corporate' => [177.38, 16, 0, 400, 50, 'Para empresas com volume alto e integrações.', null, null, 'Contratar', []],
        'Enterprise' => [415.48, 16, 0, 1000, 60, 'Para operações com grande volume de documentos.', null, ['Volume sob medida acima de 1.000 envelopes'], 'Contratar', []],
    ];

    public function up(): void
    {
        if (DB::table('plans')->where('name', 'Enterprise')->exists()) {
            return;
        }
        $ids = [];
        foreach (self::BEFORE as $name => $before) {
            $rows = DB::table('plans')->where('name', $name)->when(Schema::hasColumn('plans', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))->get();
            if ($rows->count() !== 1 || $this->snapshot($rows->first()) !== $this->expected($before)) {
                return;
            }
            $ids[$name] = $rows->first()->id;
        }

        $now = now();
        foreach (self::PLANS as $name => [$price, $discount, $days, $envelopes, $order, $description, $badge, $benefits, $cta, $off]) {
            $attrs = [
                'price' => $price, 'discount_pct' => $discount, 'trial_days' => $days, 'cycle' => 'monthly', 'max_users' => null,
                'max_envelopes_month' => $envelopes, 'max_whatsapp_month' => null, 'max_sms_month' => 0, 'active' => true,
                'is_public' => true, 'purchasable' => true, 'sort_order' => $order, 'badge' => $badge, 'description' => $description,
                'benefits' => $benefits ? json_encode($benefits, JSON_UNESCAPED_UNICODE) : null, 'cta_label' => $cta,
                'monthly_plan_id' => null, 'updated_at' => $now,
            ];
            if (isset($ids[$name])) {
                $id = $ids[$name];
                DB::table('plans')->where('id', $id)->update($attrs);
            } else {
                $id = DB::table('plans')->insertGetId(['name' => $name, 'created_at' => $now] + $attrs);
            }
            DB::table('feature_overrides')->where(['scope' => 'plan', 'scope_id' => $id])->delete();
            foreach ($off as $key) {
                DB::table('feature_overrides')->insert(['feature_key' => $key, 'scope' => 'plan', 'scope_id' => $id, 'enabled' => false, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (class_exists(FeatureManager::class)) {
            app(FeatureManager::class)->flush();
        }
    }

    /** O plano como está no banco, no mesmo formato de expected(). */
    protected function snapshot(object $p): array
    {
        $benefits = is_string($p->benefits) ? json_decode($p->benefits, true) : $p->benefits;
        $overrides = DB::table('feature_overrides')->where(['scope' => 'plan', 'scope_id' => $p->id])->get(['feature_key', 'enabled'])
            ->map(fn ($o) => $o->feature_key.((bool) $o->enabled ? '=1' : '=0'))->sort()->values()->all();

        return [
            round((float) $p->price, 2), (int) $p->discount_pct, (int) $p->trial_days,
            $p->max_envelopes_month === null ? null : (int) $p->max_envelopes_month, (int) $p->sort_order, $p->description,
            $p->badge, $benefits ?: null, $p->cta_label, $p->cycle, $p->max_users, $p->max_whatsapp_month,
            $p->max_sms_month === null ? null : (int) $p->max_sms_month, (bool) $p->active, (bool) $p->is_public,
            (bool) $p->purchasable, $p->monthly_plan_id, $overrides,
        ];
    }

    protected function expected(array $before): array
    {
        [$price, $discount, $days, $envelopes, $order, $description, $badge, $benefits, $cta, $off] = $before;
        $overrides = collect($off)->map(fn ($k) => $k.'=0')->sort()->values()->all();

        return [round($price, 2), $discount, $days, $envelopes, $order, $description, $badge, $benefits, $cta, 'monthly', null, null, 0, true, true, true, null, $overrides];
    }

    public function down(): void
    {
        // Dado comercial: sem reversão automática (os valores de 18/11 estão em BEFORE, para o Superadmin › Planos).
    }
};
