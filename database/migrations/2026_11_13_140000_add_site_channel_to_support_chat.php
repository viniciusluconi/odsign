<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canal do site e da central de ajuda no atendimento (fase 2 do suporte por IA, docs/estrategia-suporte-ia.md).
 *
 * - support_contacts: a pessoa que escreveu pelo site (nome, e-mail, celular e empresa do formulário). O e-mail não é
 *   conferido: ela só vira o usuário com o mesmo e-mail (user_id, verified_at) depois do código no e-mail da conta.
 * - Na conversa: o contato (contact_id), o token do visitante guardado só como hash (token_hash; o navegador manda o
 *   token em cada pedido) e a origem (página, referência e UTM de onde a conversa começou, mais o celular e a empresa
 *   informados no formulário desta conversa).
 * - Na mensagem: a página do site ou da central de ajuda em que a pessoa estava (page).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->index();
            $table->string('phone', 20)->nullable();
            $table->string('company', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::table('support_conversations', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable()->after('account_id')->constrained('support_contacts')->nullOnDelete();
            $table->string('token_hash', 64)->nullable()->unique()->after('contact_id');
            $table->json('origin')->nullable()->after('screen');
        });

        Schema::table('support_messages', function (Blueprint $table) {
            $table->string('page', 190)->nullable()->after('screen');
        });
    }

    public function down(): void
    {
        Schema::table('support_messages', function (Blueprint $table) {
            $table->dropColumn('page');
        });
        Schema::table('support_conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
            $table->dropUnique(['token_hash']);
            $table->dropColumn(['token_hash', 'origin']);
        });
        Schema::dropIfExists('support_contacts');
    }
};
