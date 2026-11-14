<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cupons de desconto da contratação online (Superadmin › Planos › Cupons; regras em App\Services\Billing\Coupons):
 * - coupons: código (único, também na lixeira), desconto em % (1 a 95, não muda depois de criar), descrição interna,
 *   vigência (início e fim, com hora), limite de usos (nulo = sem limite), planos e ciclos (nulo = todos), liberado para
 *   o assistente de IA e ativo;
 * - coupon_redemptions: o uso confirmado (pagamento da contratação), um por conta e cupom;
 * - subscriptions.coupon_id / coupon_discount: o cupom da assinatura e a parte dele no desconto (discount continua sendo o
 *   desconto total por ciclo, do plano mais o do cupom).
 * Só acrescenta tabelas e colunas (as novas colunas de subscriptions são nulas ou têm padrão).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->unsignedTinyInteger('discount_pct');
            $table->string('description', 200)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->json('plan_ids')->nullable();
            $table->json('cycles')->nullable();
            $table->boolean('assistant')->default(false);
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('coupon_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coupon_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('discount', 10, 2);
            $table->decimal('value', 10, 2);
            $table->timestamp('redeemed_at');
            $table->timestamps();
            $table->unique(['coupon_id', 'account_id']);
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('discount')->constrained()->nullOnDelete();
            $table->decimal('coupon_discount', 10, 2)->default(0)->after('coupon_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn('coupon_discount');
        });
        Schema::dropIfExists('coupon_redemptions');
        Schema::dropIfExists('coupons');
    }
};
