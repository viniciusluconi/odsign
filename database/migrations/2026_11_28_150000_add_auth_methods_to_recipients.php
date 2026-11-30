<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Várias formas de autenticação por destinatário (28/11/2026): a lista fica em auth_methods (JSON) e auth_method guarda
 * a principal (a primeira da lista), para a API, o app do iPhone e os destinatários anteriores. Nulo = só a principal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->json('auth_methods')->nullable()->after('auth_method');
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropColumn('auth_methods');
        });
    }
};
