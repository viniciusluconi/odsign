<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Link anterior que continua valendo depois da conclusão do envelope: a conclusão gera um link novo para o e-mail
 * com a via assinada, mas quem acabou de assinar segue na mesma página (com o link que já estava usando) até ver o
 * documento concluído. Só a conclusão preenche; reenvio, correção, anulação e expiração apagam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->string('previous_token_hash', 64)->nullable()->unique()->after('token_expires_at');
            $table->timestamp('previous_token_expires_at')->nullable()->after('previous_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropUnique(['previous_token_hash']);
            $table->dropColumn(['previous_token_hash', 'previous_token_expires_at']);
        });
    }
};
