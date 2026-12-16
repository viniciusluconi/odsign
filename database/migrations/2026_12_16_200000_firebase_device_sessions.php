<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sessão do Firebase nos apps, Fase 3 (16/12/2026, docs/integracoes/firebase-auth.md): o token do aparelho ligado a um
 * uid do Firebase só vale acompanhado de um ID token válido desse uid (FirebaseDeviceSessions). Sem o vínculo, como antes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->string('firebase_uid', 128)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropColumn('firebase_uid');
        });
    }
};
