<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Celular digitado pela metade num rascunho: `phone` guarda só o número inteiro, e Preparar mostra este como a pessoa o deixou. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('recipients', 'phone_draft')) {
            Schema::table('recipients', fn (Blueprint $table) => $table->string('phone_draft', 30)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('recipients', fn (Blueprint $table) => $table->dropColumn('phone_draft'));
    }
};
