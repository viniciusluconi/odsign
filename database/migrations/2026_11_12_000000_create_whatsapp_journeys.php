<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relacionamento com os clientes pelo WhatsApp (docs/estrategia-whatsapp.md): aceite de dicas, novidades e ofertas
 * por usuário (com o histórico que prova cada aceite e cada saída), os envios das jornadas, as respostas recebidas e o
 * número da plataforma que enviou cada mensagem. Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('marketing_whatsapp_at')->nullable()->after('phone_verified_at');
            $table->timestamp('marketing_email_at')->nullable()->after('marketing_whatsapp_at');
            $table->timestamp('marketing_prompted_at')->nullable()->after('marketing_email_at');
            $table->timestamp('marketing_paused_until')->nullable()->after('marketing_prompted_at');
        });

        Schema::create('consent_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20); // whatsapp|email
            $table->boolean('granted');
            $table->string('source', 30); // signup|profile|banner|whatsapp|meta|delivery
            $table->string('text', 500)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'channel', 'created_at']);
        });

        Schema::create('journey_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('step', 40);
            $table->string('reference', 80);
            $table->timestamp('due_at')->index();
            $table->string('status', 20)->default('scheduled'); // scheduled|sent|control|skipped|failed
            $table->string('reason', 255)->nullable();
            $table->foreignId('whatsapp_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 16)->nullable()->unique();
            $table->json('links')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamp('clicked_at')->nullable();
            $table->string('reply', 60)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'step', 'reference']);
            $table->index(['status', 'due_at']);
            $table->index(['step', 'status']);
        });

        Schema::create('whatsapp_replies', function (Blueprint $table) {
            $table->id();
            $table->string('wamid')->unique();
            $table->string('from', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('whatsapp_message_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('journey_send_id')->nullable()->constrained()->nullOnDelete();
            $table->string('phone_number_id', 40)->nullable();
            $table->string('type', 20);
            $table->string('text', 1000)->nullable();
            $table->string('intent', 20)->nullable(); // optout|help|positive|neutral|negative|text
            $table->boolean('answered')->default(false);
            $table->timestamps();
            $table->index(['from', 'created_at']);
        });

        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('phone_number_id', 40)->nullable()->after('wa_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->dropColumn('phone_number_id'));
        Schema::dropIfExists('whatsapp_replies');
        Schema::dropIfExists('journey_sends');
        Schema::dropIfExists('consent_events');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['marketing_whatsapp_at', 'marketing_email_at', 'marketing_prompted_at', 'marketing_paused_until']));
    }
};
