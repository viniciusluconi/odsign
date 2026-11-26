<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fim do login no endereço próprio (secure.odsign.com.br, 26/11/2026): entrar, cadastro e senha ficam só no app, e o
 * repasse de uso único do secure. para o app deixa de existir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('login_handoffs');
    }

    public function down(): void
    {
        Schema::create('login_handoffs', function (Blueprint $table) {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->string('state_hash', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20);
            $table->boolean('remember')->default(false);
            $table->string('intended', 2000)->nullable();
            $table->json('flash')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }
};
