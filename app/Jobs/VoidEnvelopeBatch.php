<?php

namespace App\Jobs;

use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\User;
use App\Services\EnvelopeService;
use App\Support\Queues;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Anula os envelopes em curso de um envio em massa, em nome de quem pediu (o motivo vai para cada envelope), em blocos
 * de CHUNK: se ainda sobrar envelope em curso, o próximo bloco vai para a fila.
 */
class VoidEnvelopeBatch implements ShouldQueue
{
    use Queueable;

    public const CHUNK = 100;

    public int $tries = 3;

    public int $timeout = 150;

    public function __construct(public int $batchId, public int $userId, public string $reason)
    {
        $this->onQueue(Queues::SLOW);
    }

    public function handle(EnvelopeService $envelopes): void
    {
        $batch = EnvelopeBatch::withoutGlobalScopes()->find($this->batchId);
        $user = User::find($this->userId);
        if (! $batch || ! $user) {
            return;
        }
        // A mesma trava do envio (SendEnvelopeBatch): um bloco que já estava saindo termina antes (o cancelamento o para na
        // próxima linha), e o envelope que saiu nesse meio-tempo também é anulado, em vez de ficar em curso.
        $lock = Cache::lock("envelope-batch:{$this->batchId}", 180);
        if (! $lock->get()) {
            self::dispatch($this->batchId, $this->userId, $this->reason)->delay(now()->addSeconds(15));

            return;
        }
        try {
            $more = $this->voidChunk($envelopes, $batch, $user);
        } finally {
            $lock->release();
        }
        if ($more) {
            self::dispatch($this->batchId, $this->userId, $this->reason);
        }
    }

    protected function voidChunk(EnvelopeService $envelopes, EnvelopeBatch $batch, User $user): bool
    {
        $previousUser = Auth::user();
        $previousTenant = Tenant::id();
        Tenant::set($batch->account_id);
        Auth::setUser($user);
        try {
            $pending = fn () => Envelope::query()->where('batch_id', $batch->id)->whereIn('status', Envelope::IN_PROGRESS);
            foreach ($pending()->orderBy('created_at')->limit(self::CHUNK)->get() as $e) {
                try {
                    $envelopes->void($e, $this->reason);
                } catch (ValidationException) {
                    // Concluído ou anulado entre a consulta e a anulação: segue para o próximo.
                }
            }

            return $pending()->exists();
        } finally {
            $previousUser ? Auth::setUser($previousUser) : Auth::forgetUser();
            Tenant::set($previousTenant);
        }
    }
}
