<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App do iPhone (docs/modulos/app-ios.md): login pelo navegador do sistema com PKCE (app_logins), token do aparelho
 * (api_tokens.kind = device) e o aparelho de cada token, com o token do push da Apple (user_devices).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_logins', function (Blueprint $table) {
            $table->id();
            // Estado do login (o mesmo formato do LoginHandoffs) e o desafio PKCE (S256) criado pelo app.
            $table->string('state_hash', 64)->unique();
            $table->string('challenge', 64);
            $table->string('device_name', 100)->nullable();
            // Preenchidos quando a pessoa é conferida: código de uso único que o app troca pelo token do aparelho.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 20)->nullable();
            $table->string('code_hash', 64)->nullable()->unique();
            $table->timestamp('code_expires_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            // personal: Configurações › API; device: app do celular (um por aparelho conectado).
            $table->string('kind', 20)->default('personal')->after('name')->index();
        });

        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('api_token_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('platform', 10)->default('ios');
            $table->string('name', 100)->nullable();
            $table->string('model', 50)->nullable();
            $table->string('os_version', 20)->nullable();
            $table->string('app_version', 20)->nullable();
            // Token do APNs (hexadecimal) e o ambiente do build: sandbox (Xcode) ou production (TestFlight e App Store).
            $table->string('push_token', 200)->nullable()->unique();
            $table->string('push_environment', 12)->nullable();
            $table->boolean('push_enabled')->default(true);
            $table->timestamp('push_failed_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
        Schema::table('api_tokens', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('app_logins');
    }
};
