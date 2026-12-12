<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verificação em duas etapas também pelo WhatsApp (11/12/2026, docs/estrategia-login.md, seção 11): a forma escolhida,
 * `totp` (app autenticador) ou `whatsapp` (código no celular confirmado, ação two_factor_code). Quem já ativou segue no
 * app autenticador. A funcionalidade `two_factor.whatsapp` nasce desligada (de base: o plano não decide).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_method', 16)->nullable();
        });
        DB::table('users')->whereNotNull('two_factor_confirmed_at')->update(['two_factor_method' => 'totp']);

        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore(['key' => 'two_factor.whatsapp', 'name' => 'Verificação em duas etapas pelo WhatsApp', 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
            Cache::forget('features.data');
        }
    }

    public function down(): void
    {
        // Quem usa o WhatsApp não tem o segredo do app: fica sem a verificação e ativa de novo com o QR Code.
        DB::table('users')->where('two_factor_method', 'whatsapp')->update(['two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
        DB::table('whatsapp_actions')->where('action', 'two_factor_code')->delete();
        DB::table('whatsapp_codes')->where('purpose', 'two_factor')->delete();
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('two_factor_method');
        });

        if (Schema::hasTable('features')) {
            DB::table('feature_overrides')->where('feature_key', 'two_factor.whatsapp')->delete();
            DB::table('features')->where('key', 'two_factor.whatsapp')->delete();
            Cache::forget('features.data');
        }
    }
};
