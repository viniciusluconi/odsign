<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mudança para um plano menor, que começa no próximo vencimento (PlanChange): o plano, o dia e o preço combinados. E a troca para o
 * cartão que espera o primeiro pagamento nele (PaymentMethodChange).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('next_plan_id')->nullable()->index()->constrained('plans')->nullOnDelete();
            $table->date('next_plan_on')->nullable();
            $table->decimal('next_value', 10, 2)->nullable();
            $table->decimal('next_discount', 10, 2)->nullable();
            $table->string('next_billing_type', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['next_plan_id']);
            $table->dropIndex(['next_plan_id']);
            $table->dropColumn(['next_plan_id', 'next_plan_on', 'next_value', 'next_discount', 'next_billing_type']);
        });
    }
};
