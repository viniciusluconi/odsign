<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O BSUID tem o código do país, um ponto e até 128 letras ou números (o BSUID pai põe "ENT." no meio: até 135
 * caracteres, segundo a documentação da Meta). As colunas de 64 caracteres deixariam de fora os mais longos:
 * passam a 140 (WhatsAppChat::BSUID_MAX).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table) {
            $table->string('bsuid', 140)->nullable()->change();
        });
        Schema::table('whatsapp_replies', function (Blueprint $table) {
            $table->string('bsuid', 140)->nullable()->change();
        });
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('to', 140)->change();
        });
    }

    public function down(): void
    {
        // Sem volta: encurtar cortaria BSUIDs já gravados.
    }
};
