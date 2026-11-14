<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repasse do login: o endereço do login (secure.odsign.com.br) confere a pessoa e grava aqui um código de uso único,
 * que o app troca pela própria sessão (App\Services\Auth\LoginHandoffs). Só os hashes do código e do estado ficam
 * guardados; os registros vencidos saem pelo model:prune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_handoffs', function (Blueprint $table) {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->string('state_hash', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('method', 20); // password|google|sms|signup
            $table->boolean('remember')->default(false);
            $table->string('intended', 2000)->nullable(); // caminho no app (sem o host)
            $table->json('flash')->nullable(); // mensagem para a primeira tela do app (ex.: boas-vindas do cadastro)
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_handoffs');
    }
};
