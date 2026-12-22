<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links de teste da assinatura (22/12/2026, App\Services\SigningTestLinks): envelopes de verdade, com o botão Começar de
 * novo na página de assinatura e sem avisos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('envelopes', function (Blueprint $table) {
            $table->boolean('test_link')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('envelopes', function (Blueprint $table) {
            $table->dropColumn('test_link');
        });
    }
};
