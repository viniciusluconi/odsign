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
 * Corta no Firebase as sessões emitidas até agora (validSince), depois do corte local (users.tokens_valid_after), que
 * já vale na hora no site. Usuário que não existe mais no Firebase também serve.
 */
class RevokeFirebaseSessions implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 300, 1800];

    public function __construct(public string $uid, public ?int $at = null)
    {
        $this->at ??= time();
    }

    public function handle(FirebaseAuth $firebase): void
    {
        if (! str_starts_with($this->uid, FirebaseAuth::UID_PREFIX) || ! $firebase->configured()) {
            return;
        }
        try {
            $firebase->revoke($this->uid, $this->at);
        } catch (RuntimeException $e) {
            if (str_contains($e->getMessage(), 'USER_NOT_FOUND')) {
                return;
            }
            Log::warning('Firebase: sessões não foram cortadas', ['uid' => $this->uid, 'error' => $e->getMessage()]);
            $this->release($this->backoff[min($this->attempts() - 1, count($this->backoff) - 1)]);
        }
    }
}
