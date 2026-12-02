<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campos comerciais dos planos para o site (odsign.com.br/planos) e a contratação online, todos editados em
 * Superadmin › Planos (o site não tem tabela de preços própria):
 * - is_public: aparece no site e na tela Plano e cobrança do app;
 * - purchasable: pode ser contratado online (senão o botão vira "Fale com a gente");
 * - sort_order: ordem dos cartões; badge: selo ("Mais popular"...); description: para quem é;
 * - benefits: destaques extras do cartão (um por linha); cta_label: texto do botão;
 * - monthly_plan_id: no plano anual, o mesmo plano no ciclo mensal (um cartão com o seletor Anual/Mensal).
 *
 * Preenche os planos que já existem: os à venda (menos o Interno) ficam públicos, cada "X Anual" é ligado ao "X"
 * mensal e a ordem segue o preço mensal. Só acrescenta colunas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('is_public')->default(false)->after('active');
            $table->boolean('purchasable')->default(true)->after('is_public');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('purchasable');
            $table->string('badge', 40)->nullable()->after('sort_order');
            $table->string('description', 200)->nullable()->after('badge');
            $table->json('benefits')->nullable()->after('description');
            $table->string('cta_label', 40)->nullable()->after('benefits');
            $table->foreignId('monthly_plan_id')->nullable()->after('cta_label')->constrained('plans')->nullOnDelete();
        });

        $plans = DB::table('plans')->when(Schema::hasColumn('plans', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))->get();
        $byName = $plans->keyBy(fn ($p) => mb_strtolower(trim($p->name)));
        foreach ($plans->where('cycle', 'yearly') as $yearly) {
            $base = preg_replace('/\s+anual$/iu', '', trim($yearly->name));
            $monthly = $byName[mb_strtolower($base)] ?? null;
            if ($monthly && $monthly->cycle === 'monthly') {
                DB::table('plans')->where('id', $yearly->id)->update(['monthly_plan_id' => $monthly->id]);
            }
        }

        // Ordem pelo preço mensal (anual ÷ 12 quando não tem mensal), de 10 em 10 para encaixar planos novos.
        $monthlyPrice = fn ($p) => $p->cycle === 'yearly' ? (float) $p->price / 12 : (float) $p->price;
        $order = 10;
        foreach ($plans->where('cycle', 'monthly')->sortBy($monthlyPrice) as $p) {
            DB::table('plans')->where('id', $p->id)->update(['sort_order' => $order]);
            DB::table('plans')->where('monthly_plan_id', $p->id)->update(['sort_order' => $order]);
            $order += 10;
        }

        DB::table('plans')->when(Schema::hasColumn('plans', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))->where('active', true)->where('name', '<>', 'Interno')->update(['is_public' => true]);

        // Para quem é cada faixa do catálogo de lançamento (docs/estrategia-comercial.md), pelo preço mensal.
        $audience = [
            '0.00' => 'Para experimentar ou para quem assina poucos documentos.',
            '29.90' => 'Para autônomos, profissionais liberais e MEI.',
            '69.90' => 'Para escritórios e pequenas empresas com equipe.',
            '149.90' => 'Para empresas com alto volume de documentos.',
        ];
        foreach ($plans->where('cycle', 'monthly') as $p) {
            $text = $audience[number_format((float) $p->price, 2, '.', '')] ?? null;
            if ($text && $p->name !== 'Interno') {
                DB::table('plans')->where('id', $p->id)->orWhere('monthly_plan_id', $p->id)->update(['description' => $text]);
            }
            if (number_format((float) $p->price, 2, '.', '') === '69.90') {
                DB::table('plans')->where('id', $p->id)->orWhere('monthly_plan_id', $p->id)->update(['badge' => 'Mais popular']);
            }
        }
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('monthly_plan_id');
            $table->dropColumn(['is_public', 'purchasable', 'sort_order', 'badge', 'description', 'benefits', 'cta_label']);
        });
    }
};
