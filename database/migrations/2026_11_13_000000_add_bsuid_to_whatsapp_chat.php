<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quem ativa nome de usuário no WhatsApp pode chegar sem o número no webhook: desde abril de 2026 a Meta manda o BSUID
 * (identificador da pessoa por empresa, em user_id). A conversa e a mensagem recebida guardam o BSUID e o número passa a
 * ser opcional nelas; o destinatário das enviadas comporta o BSUID. Colunas de 140 caracteres (WhatsAppChat::BSUID_MAX:
 * país, ponto e até 128 letras ou números, mais "ENT." no BSUID pai): a primeira versão desta migração usava 64, e a
 * 2026_11_13_000002 alarga as instalações que a rodaram (numa nova, não muda nada). Assim, desfazer e refazer esta
 * migração não encolhe o whatsapp_messages.to, que o down mantém largo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->string('wa_id', 20)->nullable()->change();
            $table->string('bsuid', 140)->nullable()->unique()->after('wa_id');
        });
        Schema::table('whatsapp_replies', function (Blueprint $table) {
            $table->string('from', 20)->nullable()->change();
            $table->string('bsuid', 140)->nullable()->index()->after('from');
        });
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('to', 140)->change();
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_replies', function (Blueprint $table) {
            $table->dropIndex(['bsuid']);
            $table->dropColumn('bsuid');
        });
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->dropUnique(['bsuid']);
            $table->dropColumn('bsuid');
        });
    }
};
