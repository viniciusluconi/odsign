<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Superadmin › Planos › Funcionalidades: o nome que a tela de Preparar usa. O Enviar com IA saiu em 12/12/2026. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('features')->where('key', 'envelopes.ai_recipients')->where('name', 'Envio com IA')->update(['name' => 'Preencher com IA']);
    }

    public function down(): void
    {
        DB::table('features')->where('key', 'envelopes.ai_recipients')->where('name', 'Preencher com IA')->update(['name' => 'Envio com IA']);
    }
};
