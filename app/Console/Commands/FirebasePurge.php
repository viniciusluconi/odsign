<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Firebase\FirebaseAuth;
use App\Services\Firebase\FirebaseMirror;
use Illuminate\Console\Command;
use Throwable;

/**
 * Desfaz a Fase 1 (docs/integracoes/firebase-auth.md): desliga o espelho, exclui do Firebase Authentication as cópias
 * dos usuários do ODSign (uids "ods-") e apaga o vínculo guardado. Só enquanto a entrada ainda é a do ODSign
 * (auth.firebase.* desligadas): depois disso, apagar a cópia tira a pessoa do Firebase.
 */
class FirebasePurge extends Command
{
    protected $signature = 'firebase:purge {--confirm : Confirma a exclusão das cópias no Firebase}';

    protected $description = 'Desliga o espelho e exclui do Firebase as cópias dos usuários do ODSign';

    public function handle(FirebaseAuth $firebase, FirebaseMirror $mirror): int
    {
        $uids = User::whereNotNull('firebase_uid')->where('firebase_uid', 'like', FirebaseAuth::UID_PREFIX.'%')->pluck('firebase_uid')->all();
        if (! $this->option('confirm')) {
            $this->warn('Seriam excluídas '.count($uids).' cópias no Firebase. Repita com --confirm.');

            return self::FAILURE;
        }
        $mirror->turn(false);
        try {
            $failed = $uids ? $firebase->deleteMany($uids) : 0;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        User::whereIn('firebase_uid', $uids)->update(['firebase_uid' => null, 'firebase_synced_at' => null, 'two_factor_firebase_id' => null]);
        $this->info('Espelho desligado; '.(count($uids) - $failed).' cópias excluídas'.($failed ? ", {$failed} com falha" : '').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
