<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('module_reviews', fn (Blueprint $table) => $table->json('ai_choice')->nullable());
    }

    public function down(): void
    {
        Schema::table('module_reviews', fn (Blueprint $table) => $table->dropColumn('ai_choice'));
    }
};
