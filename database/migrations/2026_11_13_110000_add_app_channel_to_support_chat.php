<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canal do app no atendimento (fase 1 do suporte por IA, docs/estrategia-suporte-ia.md): o chat do painel Ajuda.
 *
 * - support_messages: as mensagens do app (as do WhatsApp continuam em whatsapp_messages e whatsapp_replies).
 * - Na conversa: "digitando…" da IA ou da equipe (typing_until), quando a pessoa consultou o painel pela última vez
 *   (last_seen_at: online agora), a tela em que ela estava (screen) e as mensagens que ela ainda não viu (user_unread).
 * - assistant_usages: a resposta do app que saiu (support_message_id), como whatsapp_message_id no WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('support_conversations')->cascadeOnDelete();
            $table->string('direction', 3); // in (da pessoa) | out (IA, equipe ou automática)
            $table->string('source', 10)->nullable(); // out: ai | team | auto
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // in: quem escreveu; out da equipe: quem respondeu
            $table->text('body')->nullable();
            $table->string('intent', 20)->nullable(); // in: text | human (Falar com a equipe)
            $table->string('screen', 60)->nullable(); // in: a tela em que a pessoa estava
            $table->timestamp('read_at')->nullable(); // out: quando a pessoa viu no painel
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        Schema::table('support_conversations', function (Blueprint $table) {
            $table->timestamp('typing_until')->nullable()->after('rating');
            $table->timestamp('last_seen_at')->nullable()->after('typing_until');
            $table->string('screen', 60)->nullable()->after('last_seen_at');
            $table->unsignedSmallInteger('user_unread')->default(0)->after('screen');
        });

        Schema::table('assistant_usages', function (Blueprint $table) {
            $table->foreignId('support_message_id')->nullable()->after('whatsapp_message_id')->constrained('support_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assistant_usages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('support_message_id');
        });
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropColumn(['typing_until', 'last_seen_at', 'screen', 'user_unread']);
        });
        Schema::dropIfExists('support_messages');
    }
};
