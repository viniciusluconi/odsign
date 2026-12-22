<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PDF que veio com restrição de edição, que não passa para o documento assinado: Preparar avisa quem envia. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('documents', 'restricted')) {
            Schema::table('documents', fn (Blueprint $table) => $table->boolean('restricted')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('restricted'));
    }
};
