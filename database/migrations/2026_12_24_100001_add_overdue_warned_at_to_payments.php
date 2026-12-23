<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quando saiu o aviso de que os envios da conta vão parar por causa da cobrança vencida (BillingService::suspendOverdue). Sem ele,
 * nada para: a cobrança que já estava vencida é avisada na primeira rotina.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->timestamp('overdue_warned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('overdue_warned_at');
        });
    }
};
