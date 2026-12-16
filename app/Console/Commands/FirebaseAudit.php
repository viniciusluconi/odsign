<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Firebase\FirebaseAuth;
use Illuminate\Console\Command;
use Throwable;

/**
 * Confere a cópia dos usuários no Firebase Authentication (Fase 1, docs/integracoes/firebase-auth.md): cada usuário do
 * ODSign tem a cópia com o mesmo e-mail, e-mail confirmado, bloqueio, provedores e a senha. Só lê; antes de cada avanço
 * de fase, precisa sair sem divergências.
 */
class FirebaseAudit extends Command
{
    protected $signature = 'firebase:audit';

    protected $description = 'Confere se a cópia dos usuários no Firebase bate com o ODSign';

    public function handle(FirebaseAuth $firebase): int
    {
        if (! $firebase->configured()) {
            $this->error('Firebase Authentication não configurado: rode php artisan firebase:check.');

            return self::FAILURE;
        }
        $users = User::with('identities')->orderBy('id')->get();
        try {
            $remote = $firebase->lookupMany($users->map(fn (User $u) => $u->firebase_uid ?: FirebaseAuth::uidFor($u))->all());
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $problems = 0;
        foreach ($users as $user) {
            $expected = $firebase->record($user);
            $found = $remote[$expected['localId']] ?? null;
            $diff = [];
            if (! $user->firebase_uid) {
                $diff[] = 'sem vínculo no ODSign';
            }
            if (! $found) {
                $diff[] = 'sem cópia no Firebase';
            } else {
                if (($found['email'] ?? null) !== $expected['email']) {
                    $diff[] = 'e-mail';
                }
                if ((bool) ($found['emailVerified'] ?? false) !== $expected['emailVerified']) {
                    $diff[] = 'e-mail confirmado';
                }
                if ((bool) ($found['disabled'] ?? false) !== $expected['disabled']) {
                    $diff[] = 'bloqueio';
                }
                if (isset($expected['passwordHash']) !== ! empty($found['passwordHash'])) {
                    $diff[] = 'senha';
                }
                $want = collect($expected['providerUserInfo'] ?? [])->map(fn ($p) => $p['providerId'].':'.$p['rawId'])->sort()->values()->all();
                $have = collect($found['providerUserInfo'] ?? [])->reject(fn ($p) => ($p['providerId'] ?? '') === 'password')
                    ->map(fn ($p) => ($p['providerId'] ?? '').':'.($p['rawId'] ?? ''))->sort()->values()->all();
                if ($want !== $have) {
                    $diff[] = 'provedores';
                }
            }
            if ($diff) {
                $problems++;
                $this->warn("Usuário {$user->id}: ".implode(', ', $diff));
            }
        }

        if ($problems) {
            $this->error("{$problems} de {$users->count()} usuários com divergência.");

            return self::FAILURE;
        }
        $this->info("Sem divergências: {$users->count()} usuários conferidos.");

        return self::SUCCESS;
    }
}
