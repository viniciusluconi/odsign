<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Módulo CLI do Superadmin (docs/modulos/cli.md): nasce desligado para todos e é ligado por pessoa, em Equipe. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore(['key' => 'superadmin.cli', 'name' => 'Superadmin: CLI', 'area' => 'superadmin', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget('features.data');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('features')) {
            DB::table('feature_overrides')->where('feature_key', 'superadmin.cli')->delete();
            DB::table('features')->where('key', 'superadmin.cli')->delete();
            Cache::forget('features.data');
        }
    }
};
