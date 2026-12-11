<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Provisão de conta pelo aplicativo conectado (docs/integracoes/oauth.md, "Provisão pelo aplicativo"): o Orvya cria a
 * conta no ODSign junto com o cadastro dele, servidor a servidor, sem a tela de consentimento.
 *
 * - oauth_clients.can_provision: só o aplicativo marcado pela equipe (`php artisan oauth:client --provision`) chama o
 *   /oauth/provision. Nasce desligado para todos os outros.
 * - oauth_connections.external_id: a conta do aplicativo que pediu a provisão (no Orvya, o escritório). Única por
 *   aplicativo entre as conexões em pé (índice parcial, `revoked_at IS NULL`): a mesma chamada repetida (fila que tentou
 *   de novo) devolve a mesma conexão, sem criar outra conta, e uma conexão desfeita não impede a próxima.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->boolean('can_provision')->default(false)->after('active');
        });
        Schema::table('oauth_connections', function (Blueprint $table) {
            $table->string('external_id', 64)->nullable()->after('user_id');
        });
        DB::statement('CREATE UNIQUE INDEX oauth_connections_client_external_unique ON oauth_connections (oauth_client_id, external_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS oauth_connections_client_external_unique');
        Schema::table('oauth_connections', function (Blueprint $table) {
            $table->dropColumn('external_id');
        });
        Schema::table('oauth_clients', function (Blueprint $table) {
            $table->dropColumn('can_provision');
        });
    }
};
