<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O Chat do Superadmin passa a ter canais (fase 1 do suporte por IA, docs/estrategia-suporte-ia.md): a conversa deixa
 * de ser só do WhatsApp. whatsapp_conversations vira support_conversations, com o canal de cada conversa.
 *
 * - Não é só acréscimo: em produção roda numa manutenção curta (php artisan down), junto com o código que usa o nome
 *   novo (modelo SupportConversation).
 * - As chaves estrangeiras de whatsapp_messages, whatsapp_replies e assistant_usages seguem a tabela (MySQL e SQLite).
 * - Os índices ganham o nome novo, para um dropIndex/dropUnique futuro pelo nome convencional. As chaves estrangeiras
 *   da própria tabela (user_id, account_id, assigned_to e verified_user_id) ficam com o nome antigo
 *   (whatsapp_conversations_<coluna>_foreign) no MySQL, que não renomeia restrição: para removê-las, use esse nome.
 * - O log de atividades guarda o alvo pelo nome da classe (class_basename): as linhas antigas passam a apontar para o
 *   modelo novo.
 */
return new class extends Migration
{
    /** Índices que existem nos dois bancos (os das chaves estrangeiras só existem no MySQL). */
    protected const INDEXES = ['wa_id_unique', 'bsuid_unique', 'mode_assigned_to_index', 'last_message_at_index', 'mode_closed_at_last_message_at_index'];

    public function up(): void
    {
        Schema::rename('whatsapp_conversations', 'support_conversations');

        Schema::table('support_conversations', function (Blueprint $table) {
            foreach (self::INDEXES as $index) {
                $table->renameIndex("whatsapp_conversations_{$index}", "support_conversations_{$index}");
            }
        });

        Schema::table('support_conversations', function (Blueprint $table) {
            $table->string('channel', 20)->default('whatsapp')->after('id');
            $table->index(['channel', 'last_message_at']);
        });

        DB::table('activity_log')->where('target_type', 'WhatsappConversation')->update(['target_type' => 'SupportConversation']);
    }

    public function down(): void
    {
        DB::table('activity_log')->where('target_type', 'SupportConversation')->update(['target_type' => 'WhatsappConversation']);

        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropIndex(['channel', 'last_message_at']);
            $table->dropColumn('channel');
        });

        Schema::table('support_conversations', function (Blueprint $table) {
            foreach (self::INDEXES as $index) {
                $table->renameIndex("support_conversations_{$index}", "whatsapp_conversations_{$index}");
            }
        });

        Schema::rename('support_conversations', 'whatsapp_conversations');
    }
};
