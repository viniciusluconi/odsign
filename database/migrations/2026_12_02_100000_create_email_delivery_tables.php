<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-mail pela Mail API da Hostinger (02/12/2026): endereços bloqueados por devolução (email_suppressions, conferidos no
 * envio pelo listener do MessageSending) e as mensagens recebidas na caixa de envio já classificadas (email_inbounds:
 * devolução, resposta automática, atendimento ou outra; uma linha por Message-ID). Tabelas de plataforma, sem conta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_suppressions', function (Blueprint $table) {
            $table->id();
            $table->string('email', 320)->unique();
            $table->string('reason', 20); // hard_bounce, soft_bounce ou manual
            $table->string('detail', 500)->nullable();
            $table->unsignedInteger('bounce_count')->default(0);
            $table->timestamp('last_event_at')->nullable();
            $table->timestamp('suppressed_until')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['active', 'last_event_at']);
        });
        Schema::create('email_inbounds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('uid');
            $table->string('message_id', 500)->unique();
            $table->string('from_email', 320)->nullable();
            $table->string('from_name', 200)->nullable();
            $table->string('to_emails', 1000)->nullable();
            $table->string('subject', 500)->nullable();
            $table->string('kind', 20); // bounce, auto_reply, support ou other
            $table->string('bounce_email', 320)->nullable();
            $table->string('bounce_status', 20)->nullable();
            $table->string('bounce_detail', 1000)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->index(['kind', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_inbounds');
        Schema::dropIfExists('email_suppressions');
    }
};
