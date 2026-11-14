<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uso do modelo pelo assistente de IA (SupportAssistant): uma linha por resposta, lembrete ou tentativa, com os tokens
 * de todas as chamadas ao modelo, o custo estimado pelo preço de tabela no momento e o desfecho (enviada, descartada
 * porque a equipe assumiu, vazia ou falha). Base dos números de custo do Chat e, depois, do teto de gasto dos canais
 * públicos (docs/estrategia-suporte-ia.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistant_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->nullable()->constrained('whatsapp_conversations')->nullOnDelete();
            $table->string('channel', 20)->default('whatsapp');
            $table->string('purpose', 20); // reply | nudge
            $table->string('model', 60);
            $table->unsignedSmallInteger('calls')->default(0);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 12, 6)->default(0);
            $table->string('outcome', 20); // sent | discarded | empty | failed
            $table->foreignId('whatsapp_message_id')->nullable()->constrained('whatsapp_messages')->nullOnDelete();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_usages');
    }
};
