<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * O que a IA leu do documento não fica no registro de atividades (docs/integracoes/anthropic.md › Privacidade): tira a leitura das
 * linhas já gravadas. A linha continua, com as outras mudanças dela.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('activity_log')->whereLike('changes', '%"ai_extraction"%')->select(['id', 'changes'])->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                $changes = json_decode((string) $row->changes, true);
                unset($changes['ai_extraction']);
                DB::table('activity_log')->where('id', $row->id)->update(['changes' => $changes ? json_encode($changes, JSON_UNESCAPED_UNICODE) : null]);
            }
        });
    }

    public function down(): void {}
};
