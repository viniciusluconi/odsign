<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restos do assistente de IA e dos chats do app e do site nas conversas do Atendimento (01/12/2026): o canal (agora só
 * WhatsApp), o ciclo do atendimento que a IA abria e encerrava (opened_at, nudged_at, rating_requested_at, closed_at e
 * rating), a última mensagem que a IA considerou (answered_reply_id), o motivo da passagem para a equipe
 * (handoff_reason), a identidade confirmada pelo código no e-mail (verified_user_id, verified_at) e o contato do chat do
 * site (contact_id; os contatos ficam em support_contacts). Nada disso é mais gravado nem lido.
 *
 * As chaves estrangeiras são achadas pela coluna (a de verified_user_id ficou com o nome da tabela antiga no MySQL e no
 * PostgreSQL, migração 2026_11_13_100000). O down devolve as colunas vazias.
 */
return new class extends Migration
{
    protected const COLUMNS = ['channel', 'answered_reply_id', 'opened_at', 'nudged_at', 'rating_requested_at', 'closed_at', 'rating', 'handoff_reason', 'verified_user_id', 'verified_at', 'contact_id'];

    public function up(): void
    {
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropIndex('support_conversations_channel_last_message_at_index');
            $table->dropIndex('support_conversations_mode_closed_at_last_message_at_index');
        });
        // Chaves estrangeiras achadas pela coluna: o nome muda com o banco e com a história da tabela (no SQLite não há nome).
        $foreign = collect(Schema::getForeignKeys('support_conversations'))
            ->filter(fn (array $fk) => array_intersect($fk['columns'], ['verified_user_id', 'contact_id']) !== []);
        Schema::table('support_conversations', function (Blueprint $table) use ($foreign) {
            foreach ($foreign as $fk) {
                $fk['name'] ? $table->dropForeign($fk['name']) : $table->dropForeign($fk['columns']);
            }
        });
        Schema::table('support_conversations', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }

    public function down(): void
    {
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->string('channel', 20)->default('whatsapp');
            $table->unsignedBigInteger('answered_reply_id')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('nudged_at')->nullable();
            $table->timestamp('rating_requested_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('handoff_reason', 500)->nullable();
            $table->foreignId('verified_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('contact_id')->nullable()->constrained('support_contacts')->nullOnDelete();
            $table->index(['channel', 'last_message_at']);
            $table->index(['mode', 'closed_at', 'last_message_at']);
        });
    }
};
