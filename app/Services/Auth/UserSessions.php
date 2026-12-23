<?php

namespace App\Services\Auth;

use App\Models\ApiToken;
use App\Models\User;
use App\Services\Firebase\FirebaseDeviceSessions;
use App\Services\Firebase\FirebaseSessions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * As sessões abertas de uma pessoa: os navegadores (tabela sessions, "Manter conectado" e cookie do Firebase) e os
 * aparelhos dos apps (token do aparelho e sessão do Firebase dele). Toda troca de senha termina aqui: quem trocou continua
 * onde está, e os outros navegadores e aparelhos entram de novo. Os tokens pessoais da API e os aplicativos conectados não
 * são sessões e continuam valendo.
 */
class UserSessions
{
    /** Duração do "Manter conectado" do Laravel (o padrão dele), em minutos. */
    protected const REMEMBER_MINUTES = 576000;

    public function __construct(protected FirebaseSessions $browsers, protected FirebaseDeviceSessions $devices) {}

    /**
     * Encerra todas. Sem $devices, os tokens dos aparelhos ficam: o app de quem foi bloqueado mostra o aviso, em vez de
     * voltar ao login (AuthenticateToken).
     */
    public function end(User $user, bool $devices = true): void
    {
        $this->cut($user, devices: $devices);
    }

    /**
     * Encerra todas, menos a deste pedido quando ela é da própria pessoa: este navegador ou este aparelho. A sessão nova
     * dele no Firebase sai antes do corte, para não haver um instante sem nenhuma.
     *
     * @return array{id_token: string, refresh_token: string, expires_in: int}|null a sessão do Firebase que o aparelho guarda
     */
    public function endOthers(Request $request, User $user): ?array
    {
        $token = $request->attributes->get('api_token');
        if ($token instanceof ApiToken && $token->isDevice() && (int) $token->user_id === (int) $user->id) {
            $session = $this->devices->renew($token, $user);
            $this->cut($user, keepDevice: $token->id, at: FirebaseSessions::bornAt($session['id_token'] ?? null));

            return $session;
        }
        if (! $request->hasSession() || $request->session()->has('impersonator_id') || ! $request->user()?->is($user)) {
            $this->cut($user);

            return null;
        }
        $guard = Auth::guard('web');
        $remember = $request->cookies->has($guard->getRecallerName()) || $this->browsers->remembered($request);
        $born = $this->browsers->renew($request, $user, $remember);
        $request->session()->regenerate(true);
        $this->cut($user, keepSession: $request->session()->getId(), at: $born);
        // Sem o cookie do Firebase, o "Manter conectado" é o do Laravel, que leva a senha e a marca da pessoa.
        if ($born === null && $remember) {
            Cookie::queue($guard->getRecallerName(), implode('|', [$user->id, $user->getRememberToken(), $guard->hashPasswordForCookie($user->getAuthPassword())]), self::REMEMBER_MINUTES);
        }

        return null;
    }

    protected function cut(User $user, ?string $keepSession = null, ?int $keepDevice = null, bool $devices = true, ?int $at = null): void
    {
        DB::table('sessions')->where('user_id', $user->id)->when($keepSession, fn ($q) => $q->where('id', '!=', $keepSession))->delete();
        if ($devices) {
            // Um a um, para cada aparelho desconectado aparecer no log de atividades.
            ApiToken::where('user_id', $user->id)->where('kind', 'device')->when($keepDevice, fn ($q) => $q->whereKeyNot($keepDevice))->get()->each->delete();
        }
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        $this->browsers->revoke($user, $at);
    }
}
