<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saída das Revisões de IA, das integrações OpenAI, Anthropic, Google Ads, Meta Ads e Microsoft Ads, do chat do app, do
 * chat do site e do assistente de IA do atendimento (01/12/2026): apaga os dados deles.
 *
 * - Tabelas: module_reviews, assistant_usages, marketing_conversions e support_messages (mensagens do app e do site).
 * - Conversas dos canais app e site (o Atendimento fica só com o WhatsApp) e as colunas que só elas usavam. O contato do
 *   chat do site (support_contacts, contact_id) fica: guarda o consentimento e alimenta as jornadas do WhatsApp.
 * - users.ad_tracking_opt_out_at (oposição ao envio das conversões) e coupons.assistant (cupom liberado para a IA).
 * - Credenciais das integrações removidas (também as conexões ChatGPT de cada pessoa, openai_grant_*), os ajustes da IA
 *   e dos chats em settings, a ação support_reply do WhatsApp e os avisos do sino desses módulos.
 * - Jobs ainda na fila "assistant" (que deixou de ter worker) passam para a default.
 *
 * O down devolve só as colunas, sem os dados nem as tabelas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('assistant_usages');
        Schema::dropIfExists('module_reviews');
        Schema::dropIfExists('marketing_conversions');
        Schema::dropIfExists('support_messages');

        DB::table('support_conversations')->whereIn('channel', ['app', 'site'])->delete();
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropUnique(['token_hash']);
        });
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropColumn(['typing_until', 'last_seen_at', 'screen', 'user_unread', 'token_hash', 'origin']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('ad_tracking_opt_out_at'));
        Schema::table('coupons', fn (Blueprint $table) => $table->dropColumn('assistant'));

        DB::table('integrations')->whereIn('type', ['openai', 'anthropic', 'google_ads', 'meta_ads', 'microsoft_ads'])->orWhere('type', 'like', 'openai_grant_%')->delete();
        DB::table('settings')->whereIn('key', ['ai.workloads', 'whatsapp.assistant', 'support.app', 'support.site'])->delete();
        DB::table('whatsapp_actions')->where('action', 'support_reply')->delete();
        DB::table('user_notifications')->whereIn('type', ['platform.review_finished', 'platform.support_app', 'support.reply'])->delete();
        if (Schema::hasTable('jobs')) {
            DB::table('jobs')->where('queue', 'assistant')->update(['queue' => 'default']);
        }
    }

    public function down(): void
    {
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->timestamp('typing_until')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('screen', 60)->nullable();
            $table->unsignedSmallInteger('user_unread')->default(0);
            $table->string('token_hash', 64)->nullable()->unique();
            $table->json('origin')->nullable();
        });
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('ad_tracking_opt_out_at')->nullable());
        Schema::table('coupons', fn (Blueprint $table) => $table->boolean('assistant')->default(false));
    }
};
