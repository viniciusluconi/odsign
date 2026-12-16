<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrada pelo Firebase Authentication, Fase 0 (16/12/2026, docs/integracoes/firebase-auth.md): o vínculo do usuário
 * com o uid do Firebase, quando foi espelhado pela última vez e o corte das sessões (tokens emitidos antes dele não
 * valem, sem consultar o Firebase a cada requisição). As três funcionalidades nascem desligadas e são de base (o plano
 * não decide): auth.firebase.web, auth.firebase.apps e auth.firebase.mfa.
 */
return new class extends Migration
{
    public const FEATURES = [
        'auth.firebase.web' => 'Entrar pelo Firebase no site',
        'auth.firebase.apps' => 'Entrar pelo Firebase nos apps',
        'auth.firebase.mfa' => 'Verificação em duas etapas pelo Firebase',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('firebase_uid', 128)->nullable()->unique();
            $table->timestamp('firebase_synced_at')->nullable();
            $table->timestamp('tokens_valid_after')->nullable();
        });

        if (Schema::hasTable('features')) {
            foreach (self::FEATURES as $key => $name) {
                DB::table('features')->insertOrIgnore(['key' => $key, 'name' => $name, 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
            Cache::forget('features.data');
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['firebase_uid']);
            $table->dropColumn(['firebase_uid', 'firebase_synced_at', 'tokens_valid_after']);
        });

        if (Schema::hasTable('features')) {
            DB::table('feature_overrides')->whereIn('feature_key', array_keys(self::FEATURES))->delete();
            DB::table('features')->whereIn('key', array_keys(self::FEATURES))->delete();
            Cache::forget('features.data');
        }
    }
};
