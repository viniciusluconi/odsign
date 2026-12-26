<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Final personalizado dos links curtos a R$ 1,50 por mês, no lugar de R$ 5,00, já em dezembro de 2026 (nenhum tinha sido cobrado). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usage_prices', fn (Blueprint $table) => $table->decimal('custom_link_price', 8, 2)->default(1.50)->change());
        DB::table('usage_prices')->where('custom_link_price', 5)->update(['custom_link_price' => 1.50]);
    }

    public function down(): void
    {
        Schema::table('usage_prices', fn (Blueprint $table) => $table->decimal('custom_link_price', 8, 2)->default(5.00)->change());
    }
};
