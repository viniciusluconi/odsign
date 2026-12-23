<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Conta em atraso: 15 dias antes de os envios pararem (decisão do dono de 23/12/2026; antes, 7), como os Termos já dizem. Só aumenta
 * o que está em Superadmin › Cobranças › Inadimplência; desligada (0) ou já com mais dias, fica como está.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('integrations')->where('type', 'asaas')->whereNotNull('credentials')->get(['id', 'credentials']) as $row) {
            // Com outra APP_KEY, o que está guardado não abre: a equipe muda os dias na tela.
            $data = rescue(fn () => json_decode(Crypt::decryptString($row->credentials), true), null, false);
            $days = is_array($data) ? (int) ($data['overdue_days'] ?? 0) : 0;
            if ($days > 0 && $days < 15) {
                DB::table('integrations')->where('id', $row->id)->update(['credentials' => Crypt::encryptString((string) json_encode(['overdue_days' => 15] + $data))]);
            }
        }
    }

    public function down(): void {}
};
