<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Excluir um envelope procura as entregas de webhook dele pelo número que vai no conteúdo. Sem índice, cada exclusão lia todas as
 * entregas da conta. Só no PostgreSQL, o banco da produção.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("create index webhook_deliveries_envelope_index on webhook_deliveries ((payload->'envelope'->>'id'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('drop index if exists webhook_deliveries_envelope_index');
        }
    }
};
