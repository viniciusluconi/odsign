<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * CPF ou CNPJ antes de assinar e autenticação por selfie com documento.
 *
 * - recipients.require_tax_id: o remetente pede (padrão, marcado em Preparar) ou não que o signatário digite o CPF ou o
 *   CNPJ antes de assinar. Nulo = destinatário anterior à opção (envelopes já enviados seguem sem a pergunta; rascunhos
 *   e modelos ganham a opção marcada ao serem salvos em Preparar).
 * - recipients.tax_id: o número digitado pelo signatário, só com números e letras (CNPJ alfanumérico), sem pontuação.
 * - Selfie com documento (forma de autenticação "selfie"): a foto fica em identity_documents com side = 'selfie' (a
 *   mesma tabela, a mesma cifra e as mesmas regras das fotos do documento pessoal). Funcionalidade auth_selfie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipients', function (Blueprint $table) {
            $table->boolean('require_tax_id')->nullable()->after('auth_method');
            $table->string('tax_id', 20)->nullable()->after('require_tax_id');
        });

        if (Schema::hasTable('features')) {
            DB::table('features')->insertOrIgnore([
                'key' => 'auth_selfie', 'name' => 'Autenticação por selfie com documento', 'area' => 'app', 'default_enabled' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('features')) {
            DB::table('features')->where('key', 'auth_selfie')->delete();
        }
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn(['require_tax_id', 'tax_id']));
    }
};
