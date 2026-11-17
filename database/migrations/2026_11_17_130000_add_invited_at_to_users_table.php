<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Convite de usuário por e-mail (Configurações › Usuários): quando saiu o último convite com o link para criar a senha
 * (App\Services\Auth\PasswordLinks). Com ele, a lista mostra "Convite enviado" (ou vencido) para quem ainda não entrou.
 * Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('invited_at')->nullable()->after('last_login_at'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('invited_at'));
    }
};
