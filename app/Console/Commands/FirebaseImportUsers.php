<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Firebase\FirebaseAuth;
use App\Services\Firebase\FirebaseMirror;
use Illuminate\Console\Command;
use Throwable;

/**
 * Fase 1 da entrada pelo Firebase (docs/integracoes/firebase-auth.md): copia os usuários para o Firebase Authentication
 * com o hash bcrypt da senha (ninguém redefine nada) e liga o espelho, que mantém a cópia em dia pela fila. Pode ser
 * repetido: regrava a cópia de cada um. A entrada continua a do ODSign.
 */
class FirebaseImportUsers extends Command
{
    protected $signature = 'firebase:import-users {--dry-run : Só conta quem seria copiado} {--user= : Só este usuário (ID)}';

    protected $description = 'Copia os usuários para o Firebase Authentication (bcrypt) e liga o espelho';

    public function handle(FirebaseAuth $firebase, FirebaseMirror $mirror): int
    {
        if (! $firebase->configured()) {
            $this->error('Firebase Authentication não configurado: rode php artisan firebase:check.');

            return self::FAILURE;
        }
        $query = User::query()->with('identities')->orderBy('id')
            ->when($this->option('user'), fn ($q, $id) => $q->whereKey((int) $id));
        $total = (clone $query)->count();
        if ($this->option('dry-run')) {
            $this->info("Seriam copiados: {$total} usuários para o projeto {$firebase->projectId()}.");

            return self::SUCCESS;
        }

        $copied = 0;
        $failed = 0;
        $query->chunkById(500, function ($users) use ($firebase, &$copied, &$failed) {
            // Quem tem o app autenticador no Firebase: a importação apagaria o fator (FirebaseAuth::importable).
            foreach ($users->reject(fn (User $u) => FirebaseAuth::importable($u)) as $user) {
                try {
                    $firebase->updateRecord($user);
                    $user->forceFill(['firebase_synced_at' => now()])->saveQuietly();
                    $copied++;
                } catch (Throwable $e) {
                    $failed++;
                    $this->warn("Usuário {$user->id}: {$e->getMessage()}");
                }
            }
            $users = $users->filter(fn (User $u) => FirebaseAuth::importable($u))->values();
            if ($users->isEmpty()) {
                return;
            }
            $records = $users->map(fn (User $u) => $firebase->record($u))->all();
            try {
                $errors = $firebase->import($records, overwrite: true);
            } catch (Throwable $e) {
                $this->error($e->getMessage());
                $failed += count($records);

                return;
            }
            foreach ($users as $i => $user) {
                if (isset($errors[$i])) {
                    $failed++;
                    $this->warn("Usuário {$user->id}: {$errors[$i]}");

                    continue;
                }
                $user->forceFill(['firebase_uid' => $records[$i]['localId'], 'firebase_synced_at' => now()])->saveQuietly();
                $copied++;
            }
        });

        if ($copied > 0 && ! $this->option('user')) {
            $mirror->turn(true);
        }
        $this->info("Copiados: {$copied} de {$total} usuários".($failed ? ", {$failed} com falha" : '').'. Espelho '.($mirror->enabled() ? 'ligado' : 'desligado').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
