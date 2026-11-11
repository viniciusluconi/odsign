<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Armazenamento deixa de ser limite de plano: é ilimitado para todos (o mercado de
 * assinatura eletrônica diferencia planos por documentos, usuários e recursos).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('plans', 'max_storage_mb')) {
            Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('max_storage_mb'));
        }

        DB::table('accounts')->whereNotNull('custom_limits')->orderBy('id')->each(function ($row) {
            $limits = json_decode($row->custom_limits, true);
            if (is_array($limits) && array_key_exists('max_storage_mb', $limits)) {
                unset($limits['max_storage_mb']);
                DB::table('accounts')->where('id', $row->id)->update(['custom_limits' => $limits ? json_encode($limits) : null]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('plans', fn (Blueprint $table) => $table->unsignedInteger('max_storage_mb')->nullable()->after('max_envelopes_month'));
    }
};
