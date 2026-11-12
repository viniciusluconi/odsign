<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ciclo do atendimento no Chat do WhatsApp: começa quando a pessoa escreve (opened_at), tem no máximo um lembrete
 * de inatividade (nudged_at), o pedido de nota (rating_requested_at) e termina encerrado (closed_at), com a nota de
 * 1 a 5 (rating). O histórico de notas e encerramentos fica no log de atividades. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->timestamp('opened_at')->nullable()->after('answered_reply_id');
            $table->timestamp('nudged_at')->nullable()->after('opened_at');
            $table->timestamp('rating_requested_at')->nullable()->after('nudged_at');
            $table->timestamp('closed_at')->nullable()->after('rating_requested_at');
            $table->unsignedTinyInteger('rating')->nullable()->after('closed_at');
            $table->index(['mode', 'closed_at', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropIndex(['mode', 'closed_at', 'last_message_at']);
            $table->dropColumn(['opened_at', 'nudged_at', 'rating_requested_at', 'closed_at', 'rating']);
        });
    }
};
