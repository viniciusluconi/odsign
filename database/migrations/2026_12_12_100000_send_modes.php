<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Janela do Enviar documento (12/12/2026): como a pessoa assina (cartões: link pessoal ou WhatsApp) e quem preenche
 * (interruptor Preencher com IA). O envelope guarda o cartão escolhido (Preparar começa cada pessoa nele) e o usuário, a
 * última escolha (o cartão e o interruptor de cada cartão).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envelopes', function (Blueprint $table) {
            $table->string('sign_mode', 20)->nullable()->after('is_template');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->json('send_choice')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('envelopes', fn (Blueprint $table) => $table->dropColumn('sign_mode'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('send_choice'));
    }
};
