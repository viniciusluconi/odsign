<?php

namespace App\Services\Firebase;

use App\Jobs\ForgetFirebaseAccount;
use App\Jobs\SyncFirebaseUser;
use App\Models\Setting;
use App\Models\User;
use Throwable;

/**
 * Espelho dos usuários do ODSign no Firebase Authentication, Fase 1 (16/12/2026, docs/integracoes/firebase-auth.md).
 * A entrada continua a do ODSign: o Firebase só recebe uma cópia (e-mail, nome, hash bcrypt da senha, bloqueio pessoal
 * e vínculos do Google e da Apple), atualizada pela fila a cada mudança. Ligado pelo `firebase:import-users` (ajuste
 * MIRROR) e desligado pelo `firebase:purge`. Nunca interrompe cadastro, troca de senha ou exclusão: tudo vai pela fila.
 *
 * Enquanto o Firebase não é a fonte (até a Fase 5), a cópia é regravada inteira (accounts:batchCreate com
 * allowOverwrite), a partir do ODSign. Na Fase 6, com os fatores do MFA guardados só no Firebase, a regravação inteira
 * os apagaria: lá, o espelho passa a usar o accounts:update.
 */
class FirebaseMirror
{
    public const MIRROR = 'firebase.mirror';

    /** Campos do usuário que vão ao Firebase. */
    public const FIELDS = ['email', 'password', 'name', 'status', 'email_verified_at'];

    public function enabled(): bool
    {
        return Setting::get(self::MIRROR) === '1';
    }

    public function turn(bool $on): void
    {
        Setting::put(self::MIRROR, $on ? '1' : '0');
    }

    /** Agenda a cópia do usuário (depois do commit, se houver transação). */
    public function queue(User $user): void
    {
        if ($this->safeEnabled()) {
            SyncFirebaseUser::dispatch($user->getKey())->afterCommit();
        }
    }

    /** Agenda a exclusão do usuário no Firebase (uid lido antes, porque o usuário some). */
    public function forget(User $user): void
    {
        if ($user->firebase_uid && $this->safeEnabled()) {
            ForgetFirebaseAccount::dispatch($user->firebase_uid)->afterCommit();
        }
    }

    protected function safeEnabled(): bool
    {
        try {
            return $this->enabled();
        } catch (Throwable) {
            return false; // tabela de ajustes ainda não migrada
        }
    }
}
