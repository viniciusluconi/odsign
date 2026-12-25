<?php

namespace App\Services\Auth;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * As sessões abertas de uma pessoa: os navegadores (tabela sessions e "Manter conectado") e os aparelhos dos apps (token do
 * aparelho). Toda troca de senha termina aqui: quem trocou continua onde está, e os outros navegadores e aparelhos entram
 * de novo. Os tokens pessoais da API e os aplicativos conectados não são sessões e continuam valendo.
 */
class UserSessions
{
    /** Duração do "Manter conectado" do Laravel (o padrão dele), em minutos. */
    protected const REMEMBER_MINUTES = 576000;

    /**
     * Encerra todas. Sem $devices, os tokens dos aparelhos ficam: o app de quem foi bloqueado mostra o aviso, em vez de
     * voltar ao login (AuthenticateToken).
     */
    public function end(User $user, bool $devices = true): void
    {
        $this->cut($user, devices: $devices);
    }

    /** Encerra todas, menos a deste pedido quando ela é da própria pessoa: este navegador ou este aparelho. */
    public function endOthers(Request $request, User $user): void
    {
        $token = $request->attributes->get('api_token');
        if ($token instanceof ApiToken && $token->isDevice() && (int) $token->user_id === (int) $user->id) {
            $this->cut($user, keepDevice: $token->id);

            return;
        }
        if (! $request->hasSession() || $request->session()->has('impersonator_id') || ! $request->user()?->is($user)) {
            $this->cut($user);

            return;
        }
        $remember = $request->cookies->has(Auth::guard('web')->getRecallerName());
        $request->session()->regenerate(true);
        $this->cut($user, keepSession: $request->session()->getId());
        if ($remember) {
            self::remember($user);
        }
    }

    /** O cookie do "Manter conectado" neste navegador, que leva a senha e a marca da pessoa. */
    public static function remember(User $user): void
    {
        $guard = Auth::guard('web');
        if ((string) $user->getRememberToken() === '') {
            $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        }
        $value = implode('|', [$user->id, $user->getRememberToken(), $guard->hashPasswordForCookie($user->getAuthPassword())]);
        Cookie::queue($guard->getRecallerName(), $value, self::REMEMBER_MINUTES);
        // Neste pedido também: Sair o apaga e a troca de senha o refaz.
        request()->cookies->set($guard->getRecallerName(), $value);
    }

    protected function cut(User $user, ?string $keepSession = null, ?int $keepDevice = null, bool $devices = true): void
    {
        DB::table('sessions')->where('user_id', $user->id)->when($keepSession, fn ($q) => $q->where('id', '!=', $keepSession))->delete();
        if ($devices) {
            // Um a um, para cada aparelho desconectado aparecer no log de atividades.
            ApiToken::where('user_id', $user->id)->where('kind', 'device')->when($keepDevice, fn ($q) => $q->whereKeyNot($keepDevice))->get()->each->delete();
        }
        // tokens_valid_after corta também o cookie do Firebase de quem ainda não voltou (RetiredFirebaseSession).
        $user->forceFill(['remember_token' => Str::random(60), 'tokens_valid_after' => now()])->saveQuietly();
    }
}
