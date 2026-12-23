<?php

namespace App\Jobs;

use App\Services\Firebase\FirebaseAuth;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Exclui do Firebase Authentication a cópia de um usuário excluído no ODSign (exclusão definitiva, App\Services\Erasure).
 * Só uids do ODSign ("ods-{id}"); já apagado também serve.
 */
class ForgetFirebaseAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 600, 3600];

    public function __construct(public string $uid) {}

    public function handle(FirebaseAuth $firebase): void
    {
        if (! str_starts_with($this->uid, FirebaseAuth::UID_PREFIX) || ! $firebase->configured()) {
            return;
        }
        try {
            $firebase->delete($this->uid);
        } catch (RuntimeException $e) {
            Log::warning('Firebase: cópia do usuário excluído não foi apagada', ['uid' => $this->uid, 'error' => $e->getMessage()]);
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }
}
