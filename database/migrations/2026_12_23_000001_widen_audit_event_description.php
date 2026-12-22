<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A descrição de cada registro da trilha leva nomes, motivos e listas de documentos que a tela aceita com mais de 255
 * letras. No PostgreSQL, o excesso recusava a gravação e a ação parava no meio. De varchar para text, o PostgreSQL só muda o tipo,
 * sem regravar a tabela, e o código anterior continua funcionando.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_events', fn (Blueprint $t) => $t->text('description')->change());
    }

    /** Voltar cortaria registros da trilha, que são prova: a coluna fica como está. */
    public function down(): void {}
};
