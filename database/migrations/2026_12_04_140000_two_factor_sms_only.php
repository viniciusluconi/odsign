<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verificação em duas etapas só por SMS (04/12/2026, docs/estrategia-login.md): o app autenticador saiu. Quem o usava e
 * tem celular confirmado passa para o SMS, com os mesmos códigos de recuperação; sem celular confirmado (ninguém em
 * 04/12/2026), a verificação é desativada e a pessoa ativa de novo por SMS. O segredo do app e o último intervalo usado
 * deixam de existir (exclusão definitiva: sem volta).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->where(fn ($q) => $q->whereNull('two_factor_method')->orWhere('two_factor_method', '!=', 'sms'))
            ->whereNotNull('phone')->whereNotNull('phone_verified_at')
            ->update(['two_factor_method' => 'sms']);
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->where(fn ($q) => $q->whereNull('two_factor_method')->orWhere('two_factor_method', '!=', 'sms'))
            ->update(['two_factor_method' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_last_step']);
        });
    }

    public function down(): void
    {
        // Sem volta: o segredo do app autenticador foi apagado. Só as colunas voltam, vazias.
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->unsignedBigInteger('two_factor_last_step')->nullable();
        });
    }
};
