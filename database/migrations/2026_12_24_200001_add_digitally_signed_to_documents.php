<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PDF que chegou com assinatura digital, que não vale no documento assinado: Preparar avisa, e quem enviou baixa o arquivo intacto. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('documents', 'digitally_signed')) {
            Schema::table('documents', fn (Blueprint $table) => $table->boolean('digitally_signed')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('digitally_signed'));
    }
};
