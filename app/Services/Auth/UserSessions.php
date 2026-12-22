<?php

namespace App\Services\Auth;

use App\Models\ApiToken;
use App\Models\User;
use App\Services\Firebase\FirebaseSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * As sessões abertas de uma pessoa: os navegadores (tabela sessions, "Manter conectado" e cookie do Firebase) e os
 * aparelhos dos apps (token do aparelho e sessão do Firebase dele). Os tokens pessoais da API e os aplicativos conectados
 * não são sessões e continuam valendo.
 */
class UserSessions
{
    public function __construct(protected FirebaseSessions $browsers) {}

    /**
     * Encerra todas. Sem $devices, só as do site: o app de quem foi bloqueado mostra o aviso e volta quando a pessoa é
     * desbloqueada (AuthenticateToken).
     */
    public function end(User $user, bool $devices = true): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        if ($devices) {
            // Um a um, para cada aparelho desconectado aparecer no log de atividades.
            ApiToken::where('user_id', $user->id)->where('kind', 'device')->get()->each->delete();
        }
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        $this->browsers->revoke($user);
    }
}
