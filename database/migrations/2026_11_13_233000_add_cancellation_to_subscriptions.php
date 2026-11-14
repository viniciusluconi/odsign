<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cancelamento do plano pelo próprio cliente (Configurações › Plano e cobrança): a renovação é cancelada na hora (a
 * assinatura sai do Asaas) e o plano segue até o fim do período pago. canceled_at = quando cancelou; ends_at = último
 * dia com o plano (o vencimento já pago); ending_reminded_at = o aviso de fim já saiu. Só colunas novas, todas nulas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('canceled_at')->nullable()->after('trial_reminded_at');
            $table->date('ends_at')->nullable()->after('canceled_at');
            $table->timestamp('ending_reminded_at')->nullable()->after('ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['canceled_at', 'ends_at', 'ending_reminded_at']);
        });
    }
};
