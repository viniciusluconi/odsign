<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Confirmação do cadastro pelo WhatsApp (modelo confirmacao_cadastro, botões Confirmar e Cancelar): a mensagem
 * enviada e a resposta de quem recebeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->unsignedBigInteger('whatsapp_message_id')->nullable()->index();
            $table->string('whatsapp_answer', 10)->nullable();
            $table->timestamp('whatsapp_answered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('signups', function (Blueprint $table) {
            $table->dropIndex(['whatsapp_message_id']);
            $table->dropColumn(['whatsapp_message_id', 'whatsapp_answer', 'whatsapp_answered_at']);
        });
    }
};
