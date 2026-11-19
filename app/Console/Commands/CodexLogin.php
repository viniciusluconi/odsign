<?php

namespace App\Console\Commands;

use App\Services\Ai\CodexAccount;
use Illuminate\Console\Command;

class CodexLogin extends Command
{
    protected $signature = 'odsign:codex-login {user} {attempt}';

    protected $description = 'Acompanha uma autorização do Codex iniciada no Superadmin';

    public function handle(): void
    {
        $mask = umask(0077);
        try {
            (new CodexAccount((int) $this->argument('user')))->login($this->argument('attempt'));
        } finally {
            umask($mask);
        }
    }
}
