<?php

use App\Support\TaxId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CPF ou CNPJ da conta só com os caracteres que contam (TaxId::normalize: números e, no CNPJ alfanumérico, as letras),
 * para a busca do Superadmin achar "12.345.678/0001-90" digitando "12345678000190" e vice-versa: o documento continua
 * gravado como foi digitado. Preenchida ao salvar (Account::saving) e, aqui, para as contas que já existem (em PHP: os
 * testes usam SQLite, sem REGEXP_REPLACE).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('accounts', 'document_digits')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->string('document_digits', 20)->nullable()->after('document')->index();
            });
        }
        DB::table('accounts')->whereNotNull('document')->select(['id', 'document'])->orderBy('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::table('accounts')->where('id', $row->id)->update(['document_digits' => TaxId::normalize($row->document) ?: null]);
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('accounts', 'document_digits')) {
            Schema::table('accounts', function (Blueprint $table) {
                $table->dropIndex(['document_digits']);
                $table->dropColumn('document_digits');
            });
        }
    }
};
