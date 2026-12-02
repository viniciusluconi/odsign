<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Programa de indicação (02/12/2026): o código de cada conta (accounts.referral_code, gerado na primeira vez que o
 * administrador abre Indique e ganhe), a indicação (quem indicou e quem se cadastrou pelo link, uma por conta indicada) e
 * as recompensas (1 mês grátis para cada lado, no primeiro pagamento do indicado). A funcionalidade `referral` nasce
 * desligada. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('referral_code', 30)->nullable()->unique()->after('partner_id');
        });
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('referred_account_id')->unique()->constrained('accounts')->cascadeOnDelete();
            $table->string('code', 30);
            // signed_up: cadastrou-se pelo link; qualified: 1º pagamento, recompensas concedidas; blocked: a mesma pessoa
            // ou empresa (reason); revoked: o pagamento que valeu foi estornado antes de as recompensas serem usadas.
            $table->string('status', 12)->default('signed_up');
            $table->string('reason', 40)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamps();
            $table->index(['referrer_account_id', 'status']);
        });
        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->nullable()->constrained('referrals')->nullOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            // referrer: quem indicou; referred: quem se cadastrou pelo link.
            $table->string('role', 10);
            // pending: aguardando a próxima mensalidade; applied: usada (payment_id); revoked: pagamento estornado.
            $table->string('status', 10)->default('pending');
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->decimal('amount', 10, 2)->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
            $table->unique(['referral_id', 'role']);
            $table->index(['account_id', 'status']);
        });
        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore(['key' => 'referral', 'name' => 'Indique e ganhe', 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget('features.data');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referrals');
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropUnique(['referral_code']);
            $table->dropColumn('referral_code');
        });
        DB::table('features')->where('key', 'referral')->delete();
        Cache::forget('features.data');
    }
};
