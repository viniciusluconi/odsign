<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Documento concluído de um envelope excluído: só o SHA-256 e a data da conclusão, para a verificação pública (App\Models\ErasedDocument). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('erased_documents')) {
            Schema::create('erased_documents', function (Blueprint $table) {
                $table->char('sha256', 64)->primary();
                $table->date('completed_on');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('erased_documents');
    }
};
