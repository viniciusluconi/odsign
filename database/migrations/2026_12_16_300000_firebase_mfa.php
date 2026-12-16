<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Duas etapas no Firebase, Fase 6 (16/12/2026, docs/integracoes/firebase-auth.md): o app autenticador cadastrado como
 * fator TOTP do Firebase guarda aqui o mfaEnrollmentId dele. Sem valor, o TOTP é só do ODSign (como antes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_firebase_id', 128)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_firebase_id');
        });
    }
};
