<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Por onde o código saiu de verdade (22/12/2026): o código pelo WhatsApp sai por SMS quando o número do QR Code e a Cloud API
 * não enviam. whatsapp_codes.via diz o canal de cada código; recipients.code_via, o do que a pessoa confirmou ao abrir
 * (open) e ao assinar (token), que vai para a trilha de assinaturas. Vazio: saiu pelo próprio WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_codes', fn (Blueprint $table) => $table->string('via', 10)->nullable());
        Schema::table('recipients', fn (Blueprint $table) => $table->json('code_via')->nullable());
    }

    public function down(): void
    {
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn('code_via'));
        Schema::table('whatsapp_codes', fn (Blueprint $table) => $table->dropColumn('via'));
    }
};
