<?php

namespace App\Jobs;

use App\Services\Push\FcmClient;
use App\Services\Sms\FirebasePhoneAuth;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Apaga o usuário que o Firebase Authentication cria ao confirmar um código por SMS (FirebasePhoneAuth): o ODSign só
 * usa o Firebase para entregar e conferir o código, então o número não fica guardado lá. Usa a conta de serviço do
 * projeto (a mesma do push, integração "fcm"); sem ela, ou de outro projeto, nada acontece. Falha nunca afeta a pessoa.
 */
class DeleteFirebaseUser implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public string $projectId, public string $uid) {}

    public function handle(FcmClient $fcm): void
    {
        $c = $fcm->credentials();
        if (! $c || $c['project_id'] !== $this->projectId) {
            return;
        }
        try {
            $response = Http::timeout(10)->withToken($fcm->accessToken($c, FirebasePhoneAuth::ADMIN_SCOPE))
                ->post("https://identitytoolkit.googleapis.com/v1/projects/{$this->projectId}/accounts:delete", ['localId' => $this->uid]);
        } catch (Throwable $e) {
            $this->release(60);

            return;
        }
        // Já apagado (USER_NOT_FOUND) também serve.
        if (! $response->successful() && ! str_contains((string) $response->json('error.message'), 'USER_NOT_FOUND')) {
            Log::warning('Firebase: usuário do código por SMS não foi apagado', ['status' => $response->status(), 'error' => $response->json('error.message')]);
            if ($response->status() >= 500 || $response->status() === 429) {
                $this->release(300);
            }
        }
    }
}
