<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verificação em duas etapas só pelo app autenticador (07/12/2026, docs/estrategia-login.md): o código por SMS saiu. Quem
 * usava o SMS não tem o segredo do app: a verificação é desativada e a pessoa ativa de novo com o QR Code em Segurança (o
 * Superadmin é levado até lá antes de abrir a área dele). Saem também a ação e os códigos por SMS dessa finalidade.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->update(['two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
        DB::table('sms_actions')->where('action', 'two_factor_code')->delete();
        DB::table('sms_codes')->where('purpose', 'two_factor')->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_method');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
        });
    }

    public function down(): void
    {
        // O código por SMS não tem segredo: quem usa o app autenticador volta sem a verificação e ativa de novo.
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->update(['two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_last_step']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_method', 8)->nullable();
        });
    }
};
