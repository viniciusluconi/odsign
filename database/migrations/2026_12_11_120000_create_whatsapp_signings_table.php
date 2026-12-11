<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Assinatura feita toda pelo WhatsApp (11/12/2026): um registro por destinatário e por PDF enviado (o SHA-256 do arquivo
 * exato que foi na conversa), com o ID da mídia na Meta (vale 30 dias, reaproveitado no lembrete), o clique em Assinar
 * e a confirmação pelo Flow (CPF e aceite). Do que a pessoa manda, só ficam o ID e a hora do clique e da resposta do
 * Flow, o número (ou o identificador da Meta) e o nome do perfil: nenhum texto livre. A funcionalidade
 * `whatsapp_signing` nasce desligada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_signings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('envelope_id')->index();
            $table->foreignId('recipient_id')->constrained()->cascadeOnDelete();
            $table->char('pdf_sha256', 64);
            $table->string('filename');
            $table->string('media_id')->nullable();
            $table->timestamp('media_uploaded_at')->nullable();
            $table->string('status', 20)->default('sent'); // sent|confirming|signed|declined
            $table->timestamp('read_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->string('click_wamid')->nullable();
            $table->string('click_from', 191)->nullable(); // celular ou identificador por empresa (BSUID) que tocou
            $table->string('click_profile', 191)->nullable();
            $table->char('flow_token_hash', 64)->nullable();
            $table->foreignId('flow_message_id')->nullable()->constrained('whatsapp_messages')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('confirm_wamid')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamps();
            $table->unique(['recipient_id', 'pdf_sha256']);
        });
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->foreignId('whatsapp_signing_id')->nullable()->after('envelope_id')->constrained('whatsapp_signings')->nullOnDelete();
        });
        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore(['key' => 'whatsapp_signing', 'name' => 'Assinatura pelo WhatsApp', 'area' => 'app', 'default_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('whatsapp_signing_id');
        });
        Schema::dropIfExists('whatsapp_signings');
        if (Schema::hasTable('features')) {
            DB::table('features')->where('key', 'whatsapp_signing')->delete();
        }
    }
};
