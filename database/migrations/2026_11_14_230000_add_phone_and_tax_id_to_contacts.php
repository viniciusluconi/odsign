<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Contatos da conta com celular e CPF ou CNPJ, e o destinatário ligado ao contato (14/11/2026).
 *
 * - contacts.email fica opcional (só o nome é obrigatório); entram contacts.phone (dígitos com o DDI, App\Support\Phone)
 *   e contacts.tax_id (CPF ou CNPJ sem pontuação, App\Support\TaxId), opcionais.
 * - contacts.shared sai: todo contato é da conta, visto, usado e editado por todos os usuários dela. user_id segue como
 *   quem cadastrou.
 * - recipients.contact_id: o contato escolhido nas sugestões de Preparar, o de mesmo nome encontrado no envio ou o
 *   criado no envio com "Adicionar aos contatos". O CPF ou CNPJ que a pessoa digita ao assinar vai para o contato que
 *   ainda não tem número.
 * - recipients.save_contact: a opção "Adicionar aos contatos" de Preparar, guardada com o rascunho. Nulo = ainda sem
 *   decisão (destinatário da API ou anterior à opção; Preparar a mostra marcada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('phone', 20)->nullable()->after('email');
            $table->string('tax_id', 20)->nullable()->after('phone');
        });
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn('shared'));

        Schema::table('recipients', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('save_contact')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
            $table->dropColumn('save_contact');
        });

        Schema::table('contacts', fn (Blueprint $table) => $table->boolean('shared')->default(false)->after('company'));
        // Hoje todos os contatos são da conta: na volta, ficam compartilhados, como estão.
        DB::table('contacts')->update(['shared' => true]);
        DB::table('contacts')->whereNull('email')->update(['email' => '']);
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['phone', 'tax_id']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
