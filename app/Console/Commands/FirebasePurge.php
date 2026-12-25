<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Push\FcmClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Exclui do Firebase Authentication as cópias dos usuários do ODSign (uids "ods-"), que não servem mais desde 25/12/2026
 * (docs/integracoes/firebase-auth.md). Sem --confirm, só conta. Não toca no projeto nem no push do Android. Feito isso, o
 * comando e as colunas do Firebase saem.
 */
class FirebasePurge extends Command
{
    protected const API = 'https://identitytoolkit.googleapis.com/v1/projects/';

    protected const SCOPE = 'https://www.googleapis.com/auth/identitytoolkit';

    protected $signature = 'firebase:purge {--confirm : Exclui de verdade, sem volta}';

    protected $description = 'Exclui do Firebase Authentication as cópias dos usuários do ODSign';

    public function handle(FcmClient $fcm): int
    {
        try {
            $credentials = $fcm->credentials() ?? throw new RuntimeException('Conta de serviço do Firebase não configurada.');
            $api = Http::acceptJson()->timeout(20)->baseUrl(self::API.$credentials['project_id'])->withToken($fcm->accessToken($credentials, self::SCOPE))->throw();
            $users = $this->copies($api);
            if (! $this->option('confirm')) {
                $this->info(count($users).' cópias no Firebase. Para excluir, sem volta, repita com --confirm.');

                return self::SUCCESS;
            }
            $failed = 0;
            foreach (array_chunk($users, 1000) as $chunk) {
                $failed += count((array) $api->post('accounts:batchDelete', ['localIds' => $chunk, 'force' => true])->json('errors', []));
            }
        } catch (RuntimeException|HttpClientException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($failed) {
            $this->error("{$failed} de ".count($users).' cópias não foram excluídas. Repita o comando.');

            return self::FAILURE;
        }
        User::query()->toBase()->update(['firebase_uid' => null, 'firebase_synced_at' => null, 'two_factor_firebase_id' => null]);
        $this->info(count($users).' cópias excluídas do Firebase.');

        return self::SUCCESS;
    }

    /** Os uids das cópias, página por página: no projeto, só elas começam com "ods-". @return list<string> */
    protected function copies(PendingRequest $api): array
    {
        $uids = [];
        $next = null;
        do {
            $page = $api->get('accounts:batchGet', array_filter(['maxResults' => 1000, 'nextPageToken' => $next]))->json();
            array_push($uids, ...array_column((array) ($page['users'] ?? []), 'localId'));
            $next = $page['nextPageToken'] ?? null;
        } while ($next);

        return array_values(array_filter($uids, fn (string $uid) => str_starts_with($uid, 'ods-')));
    }
}
