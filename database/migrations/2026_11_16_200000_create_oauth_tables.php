<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Servidor de autorização OAuth 2.0 (docs/integracoes/oauth.md): aplicativos de outras empresas (o primeiro é o Orvya)
 * pedem acesso a uma conta pelo Authorization Code com PKCE, e um administrador da conta autoriza na tela de
 * consentimento.
 *
 * - oauth_clients: os aplicativos, cadastrados pela equipe (`php artisan oauth:client`), com o segredo só em SHA-256, os
 *   endereços de retorno exatos, os escopos permitidos e a URL e o segredo (cifrado) dos eventos do aplicativo;
 * - oauth_connections: os "Aplicativos conectados" de cada conta (uma por autorização), com quem autorizou e a revogação;
 * - oauth_authorizations: o pedido em andamento (15 min) e o código de uso único (60 s), só em SHA-256;
 * - api_tokens.kind = oauth: o access token (1 h), preso à conexão e aos escopos;
 * - oauth_refresh_tokens: o refresh token rotativo (180 dias sem uso), com a cadeia para detectar reuso;
 * - webhook_deliveries: as entregas dos eventos do aplicativo entram na mesma tabela, pela conexão (sem webhook).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oauth_clients', function (Blueprint $table) {
            $table->id();
            $table->string('client_id', 40)->unique();
            $table->string('secret_hash', 64);
            $table->string('name', 100);
            $table->string('logo_url', 255)->nullable();
            $table->string('homepage_url', 255)->nullable();
            $table->string('privacy_url', 255)->nullable();
            $table->string('terms_url', 255)->nullable();
            // Endereços de retorno aceitos, comparados byte a byte (RFC 9700 §4.1.3).
            $table->json('redirect_uris');
            $table->json('scopes');
            // Eventos do aplicativo: um endereço e um segredo por aplicativo, para todas as contas conectadas.
            $table->string('events_url', 255)->nullable();
            $table->text('events_secret')->nullable();
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('oauth_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oauth_client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            // Quem autorizou (sempre um administrador da conta): os tokens agem em nome dele.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('scopes');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            // admin (Aplicativos conectados), client (o aplicativo desconectou), reuse (refresh token repetido),
            // code_reuse (código repetido), user (quem autorizou saiu da conta ou deixou de ser administrador).
            $table->string('revoke_reason', 20)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'revoked_at']);
        });

        Schema::create('oauth_authorizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oauth_client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('redirect_uri', 255);
            $table->json('scopes');
            // O state do aplicativo, devolvido como veio (ele é que confere).
            $table->string('state', 255);
            $table->string('code_challenge', 64);
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('expires_at');
            $table->string('code_hash', 64)->nullable()->unique();
            $table->timestamp('code_expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            // Conexão criada pela troca do código: um código repetido revoga o que ele já emitiu (RFC 6749 §4.1.2).
            $table->foreignId('oauth_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            $table->foreignId('oauth_connection_id')->nullable()->after('kind')->constrained()->cascadeOnDelete();
            $table->json('scopes')->nullable()->after('oauth_connection_id');
            $table->timestamp('expires_at')->nullable()->after('last_used_at')->index();
        });

        Schema::create('oauth_refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oauth_connection_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            // O token que este substituiu (null no primeiro, da troca do código).
            $table->foreignId('parent_id')->nullable()->constrained('oauth_refresh_tokens')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('rotated_at')->nullable();
            $table->foreignId('replaced_by')->nullable()->constrained('oauth_refresh_tokens')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::table('webhook_deliveries', function (Blueprint $table) {
            $table->foreignId('webhook_id')->nullable()->change();
            $table->foreignId('oauth_connection_id')->nullable()->after('webhook_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('oauth_connection_id');
        });
        Schema::dropIfExists('oauth_refresh_tokens');
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropIndex(['expires_at']);
            $table->dropColumn(['expires_at', 'scopes']);
            $table->dropConstrainedForeignId('oauth_connection_id');
        });
        Schema::dropIfExists('oauth_authorizations');
        Schema::dropIfExists('oauth_connections');
        Schema::dropIfExists('oauth_clients');
    }
};
