<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chat de ajuda do app web (02/12/2026, docs/modulos/chat-de-ajuda.md): conversas de quem usa o app com o agente de IA
 * (Managed Agents da Anthropic) e, quando preciso, com a equipe pelo Superadmin › Atendimento. Cada conversa tem a
 * sessão própria do agente (agent_session_id). Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->cascadeOnDelete();
            // open: em andamento; closed: encerrada (pela pessoa, pela equipe ou sem resposta).
            $table->string('status', 10)->default('open');
            // ai: o agente atende; human: a equipe assumiu (assigned_to) ou foi chamada (handoff_at, sem ninguém ainda).
            $table->string('mode', 10)->default('ai');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handoff_at')->nullable();
            $table->string('handoff_reason', 300)->nullable();
            $table->string('agent_session_id', 80)->nullable();
            // Última mensagem da pessoa que já foi para o agente (as seguintes vão juntas no próximo turno).
            $table->unsignedBigInteger('answered_message_id')->nullable();
            $table->string('title', 120)->nullable();
            $table->string('last_preview', 200)->nullable();
            $table->string('last_source', 10)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedSmallInteger('unread_user')->default(0);
            $table->unsignedSmallInteger('unread_team')->default(0);
            $table->unsignedTinyInteger('rating')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'last_message_at']);
            $table->index(['status', 'mode', 'last_message_at']);
        });
        Schema::create('help_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('help_conversations')->cascadeOnDelete();
            // user: a pessoa; ai: o agente; team: a equipe (user_id de quem respondeu); system: aviso do próprio chat.
            $table->string('source', 10);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->string('screen', 120)->nullable();
            // Ações que o agente fez nesta resposta (nome da ferramenta e resumo), para o Superadmin.
            $table->json('actions')->nullable();
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_messages');
        Schema::dropIfExists('help_conversations');
    }
};
