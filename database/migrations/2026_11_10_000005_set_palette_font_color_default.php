<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cor padrão do texto dos campos passa a ser o nanquim da paleta oficial (antes preto puro).
// Campos já existentes mantêm a cor gravada.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fields', function (Blueprint $table) {
            $table->string('font_color')->default('#0E132F')->change();
        });
    }

    public function down(): void
    {
        Schema::table('fields', function (Blueprint $table) {
            $table->string('font_color')->default('#000000')->change();
        });
    }
};
