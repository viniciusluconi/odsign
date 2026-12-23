<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A verificação pública também procura o "SHA-256 original", o número impresso na trilha (VerifyController). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('envelopes', ['original_sha256'])) {
            Schema::table('envelopes', fn (Blueprint $table) => $table->index('original_sha256'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('envelopes', ['original_sha256'])) {
            Schema::table('envelopes', fn (Blueprint $table) => $table->dropIndex(['original_sha256']));
        }
    }
};
