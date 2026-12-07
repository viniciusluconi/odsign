<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saída das Revisões de IA e das integrações OpenAI, Google Ads, Meta Ads e Microsoft Ads (01/12/2026): apaga os dados
 * deles.
 *
 * - Tabelas module_reviews e marketing_conversions e a coluna users.ad_tracking_opt_out_at.
 * - Credenciais das integrações removidas (também as conexões ChatGPT de cada pessoa, openai_grant_*), os ajustes da IA
 *   em settings e os avisos do sino das Revisões.
 *
 * O down devolve só a coluna, sem os dados nem as tabelas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('module_reviews');
        Schema::dropIfExists('marketing_conversions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ad_tracking_opt_out_at'));

        DB::table('integrations')->whereIn('type', ['openai', 'google_ads', 'meta_ads', 'microsoft_ads'])->orWhere('type', 'like', 'openai_grant_%')->delete();
        DB::table('settings')->where('key', 'ai.workloads')->delete();
        DB::table('user_notifications')->where('type', 'platform.review_finished')->delete();
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('ad_tracking_opt_out_at')->nullable());
    }
};
