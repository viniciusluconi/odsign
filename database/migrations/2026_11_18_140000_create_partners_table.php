<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programa de parceiros (contadores e outros que indicam clientes): o parceiro, com o código do link
 * (odsign.com.br/?parceiro=CODIGO), o cupom ligado e o percentual de comissão sobre os pagamentos confirmados das contas
 * que ele trouxe (accounts.partner_id, gravado no cadastro). O pagamento da comissão é manual. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('document', 14)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('code', 30)->unique();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('commission_pct', 5, 2)->default(0);
            $table->string('status', 10)->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::table('accounts', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('plan_id')->constrained('partners')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('partner_id'));
        Schema::dropIfExists('partners');
    }
};
