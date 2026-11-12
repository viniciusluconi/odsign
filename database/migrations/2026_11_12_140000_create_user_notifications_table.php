<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Central de notificações (sino do cabeçalho): um aviso por usuário, com três marcas independentes. "Vista" zera o
 * contador do sino ao abrir o painel; "lida" é o item em si (some da aba Não lidas); "arquivada" tira da caixa de
 * entrada. O texto sai do catálogo na hora (App\Services\Notifications\NotificationCatalog) a partir de `data`; avisos
 * com o mesmo `group_key` se juntam enquanto não lidos ("Ana e mais 2 assinaram"). As preferências por tipo e canal
 * ficam em users.notification_preferences (só o que difere do padrão). Só acréscimos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 60);
            $table->string('category', 20);
            $table->string('subject_type', 30)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('group_key', 150)->nullable();
            $table->json('data')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'archived_at', 'created_at']);
            $table->index(['user_id', 'seen_at']);
            $table->index(['user_id', 'group_key']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable()->after('avatar_path');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });
        Schema::dropIfExists('user_notifications');
    }
};
