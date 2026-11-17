<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link para compartilhar de cada destinatário ("Copiar link" na página do envelope e o "Assinar" do app): o mesmo
 * endereço enquanto valer, derivado da chave do app e guardado só como hash (Recipient::shareToken), sem trocar o link
 * do convite. E a dispensa do cartão "Primeiros passos" do Início.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->string('share_token_hash', 64)->nullable()->index();
            $table->timestamp('share_token_expires_at')->nullable();
            $table->unsignedSmallInteger('share_nonce')->default(0);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('onboarding_dismissed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropIndex(['share_token_hash']);
            $table->dropColumn(['share_token_hash', 'share_token_expires_at', 'share_nonce']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('onboarding_dismissed_at');
        });
    }
};
