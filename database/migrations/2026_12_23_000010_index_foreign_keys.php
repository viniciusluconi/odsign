<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índice em toda chave estrangeira. O MySQL cria sozinho; o PostgreSQL não, e abrir a trilha de um envelope ou excluí-lo lia
 * a tabela inteira, com os eventos de todas as contas. As leituras frequentes por data e por e-mail entram junto.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['audit_events' => ['envelope_id', 'created_at'], 'recipients' => ['email', 'status'], 'activity_log' => ['account_id', 'created_at']] as $table => $columns) {
            $this->index($table, $columns);
        }
        $this->index('activity_log', ['created_at']);
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                $this->index($table['name'], $key['columns']);
            }
        }
    }

    /** @param  list<string>  $columns */
    private function index(string $table, array $columns): void
    {
        $covered = collect(Schema::getIndexes($table))->contains(fn (array $i) => array_slice($i['columns'], 0, count($columns)) === $columns);
        if (! $covered) {
            Schema::table($table, fn (Blueprint $t) => $t->index($columns));
        }
    }

    /** Só índices: nenhum dado muda, e o código anterior funciona com eles. */
    public function down(): void {}
};
