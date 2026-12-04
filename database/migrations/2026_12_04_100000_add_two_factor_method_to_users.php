<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verificação em duas etapas também por SMS (04/12/2026, App\Services\Auth\TwoFactor): a forma escolhida, `totp` (app
 * autenticador) ou `sms` (código no celular confirmado). Quem já ativou usa o app autenticador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_method', 8)->nullable();
        });
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->update(['two_factor_method' => 'totp']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_method');
        });
    }
};
