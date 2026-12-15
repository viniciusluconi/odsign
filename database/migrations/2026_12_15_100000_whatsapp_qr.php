<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp por QR Code (15/12/2026): por onde cada mensagem saiu, Cloud API da Meta (cloud) ou o número conectado por
 * QR Code (qr), para os limites por hora e por dia do número e para casar a situação que volta pelo webhook do WAHA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('provider', 10)->default('cloud');
            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropIndex(['provider', 'created_at']);
            $table->dropColumn('provider');
        });
    }
};
