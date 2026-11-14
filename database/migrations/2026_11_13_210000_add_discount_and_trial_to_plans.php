<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Desconto e teste grátis nos planos (Superadmin › Planos):
 * - plans.discount_pct: desconto em % sobre o preço (0 = sem desconto). Vale para as assinaturas feitas enquanto ele
 *   estiver no plano, em todas as renovações (o Asaas recebe o valor com desconto); mudar depois não altera quem já assina;
 * - plans.trial_days: dias de teste grátis, sem cartão (0 = o plano não oferece teste);
 * - subscriptions.trial_ends_at: último dia do teste (assinatura na situação "trial", sem cobrança);
 * - subscriptions.previous_plan_id: o plano da conta antes do teste, para onde ela volta se não assinar.
 * Só acrescenta colunas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedTinyInteger('discount_pct')->default(0)->after('price');
            $table->unsignedSmallInteger('trial_days')->default(0)->after('discount_pct');
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('previous_plan_id')->nullable()->after('plan_id')->constrained('plans')->nullOnDelete();
            $table->date('trial_ends_at')->nullable()->after('next_due_date');
            $table->index(['status', 'trial_ends_at']);
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'trial_ends_at']);
            $table->dropColumn('trial_ends_at');
            $table->dropConstrainedForeignId('previous_plan_id');
        });
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['discount_pct', 'trial_days']);
        });
    }
};
