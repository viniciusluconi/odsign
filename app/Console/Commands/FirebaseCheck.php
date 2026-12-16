<?php

namespace App\Console\Commands;

use App\Services\Firebase\FirebaseAuth;
use Illuminate\Console\Command;
use Throwable;

/**
 * Confere a base da entrada pelo Firebase (docs/integracoes/firebase-auth.md, Fase 0): a configuração Web (integração
 * firebase_sms) e a conta de serviço (integração fcm) são do mesmo projeto e administram o Authentication. Só lê.
 */
class FirebaseCheck extends Command
{
    protected $signature = 'firebase:check';

    protected $description = 'Confere se o servidor administra o Firebase Authentication do projeto';

    public function handle(FirebaseAuth $firebase): int
    {
        try {
            $this->info($firebase->test());
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
