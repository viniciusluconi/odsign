<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Firebase\FirebaseAuth;
use App\Services\Firebase\FirebaseMirror;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Regrava a cópia de um usuário no Firebase Authentication (FirebaseMirror). Lê o usuário na hora (a última versão
 * vence); usuário já excluído não faz nada (a exclusão tem o próprio job). Falha só fica no log e nas novas tentativas.
 */
class SyncFirebaseUser implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    /**
     * Saves seguidos com a cópia ainda na fila viram uma só (ela lê o usuário na hora). A trava sai quando a cópia começa
     * a ser gravada: uma mudança durante a gravação agenda outra.
     */
    public int $uniqueFor = 60;

    public function __construct(public int $userId) {}

    public function uniqueId(): string
    {
        return (string) $this->userId;
    }

    public function handle(FirebaseAuth $firebase, FirebaseMirror $mirror): void
    {
        if (! $mirror->enabled() || ! $firebase->configured()) {
            return;
        }
        $user = User::with('identities')->find($this->userId);
        if (! $user) {
            return;
        }
        $record = $firebase->record($user);
        try {
            if (! FirebaseAuth::importable($user)) {
                $firebase->updateRecord($user);
            }
            $errors = FirebaseAuth::importable($user) ? $firebase->import([$record], overwrite: true) : [];
        } catch (RuntimeException $e) {
            Log::warning('Firebase: cópia do usuário não foi gravada', ['user' => $user->id, 'error' => $e->getMessage()]);
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);

            return;
        }
        if ($errors !== []) {
            Log::warning('Firebase: cópia do usuário recusada', ['user' => $user->id, 'error' => reset($errors)]);

            return;
        }
        $user->forceFill(['firebase_uid' => $record['localId'], 'firebase_synced_at' => now()])->saveQuietly();
    }
}
