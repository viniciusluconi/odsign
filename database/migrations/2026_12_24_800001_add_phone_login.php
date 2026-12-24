<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Entrar com o celular (docs/modulos/login-telefone.md): o índice da procura pelo número e a funcionalidade, que nasce
 * desligada. O número pode se repetir entre as contas, então o índice não é único.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->index('phone'));
        DB::table('features')->insertOrIgnore(['key' => 'login.phone', 'name' => 'Entrar com o celular', 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('features.data');
    }

    public function down(): void
    {
        DB::table('feature_overrides')->where('feature_key', 'login.phone')->delete();
        DB::table('features')->where('key', 'login.phone')->delete();
        Cache::forget('features.data');
        Schema::table('users', fn (Blueprint $table) => $table->dropIndex(['phone']));
    }
};
