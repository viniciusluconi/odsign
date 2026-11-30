<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fim da mensagem privada por destinatário (28/11/2026): sai do Preparar, do convite, da página de assinatura e da API.
 * A mensagem do envelope, para todos, continua.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('recipients', 'private_message')) {
            Schema::table('recipients', function (Blueprint $table) {
                $table->dropColumn('private_message');
            });
        }
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->text('private_message')->nullable();
        });
    }
};
