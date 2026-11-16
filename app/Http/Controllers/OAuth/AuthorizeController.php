<?php

namespace App\Http\Controllers\OAuth;

use App\Http\Controllers\Controller;
use App\Models\OauthAuthorization;
use App\Models\User;
use App\Services\Billing\AccountUsage;
use App\Services\OAuth\OAuthError;
use App\Services\OAuth\OAuthServer;
use App\Support\AuthDomain;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autorização de um aplicativo (OAuth 2.0, App\Services\OAuth\OAuthServer): o pedido do aplicativo, a tela de
 * consentimento (sempre exibida), Permitir, Cancelar e Entrar com outra conta.
 */
class AuthorizeController extends Controller
{
    public function __construct(protected OAuthServer $server) {}

    /** GET /oauth/authorize */
    public function show(Request $request): Response
    {
        try {
            $params = $this->server->validate($request->query());
        } catch (OAuthError $e) {
            return $this->fail($request, $e);
        }
        $user = $request->user();
        $impersonating = $request->session()->has('impersonator_id');
        // O consentimento nunca é pulado, nem para o aplicativo já conectado (RFC 9700 §4.15).
        if ($params['prompt'] === 'none') {
            return redirect()->away(OAuthServer::returnUrl($params['redirect_uri'], [
                'error' => $user ? 'consent_required' : 'login_required',
                'error_description' => $user ? 'A conexão sempre pede a autorização de um administrador.' : 'Entre no '.config('app.name').' para autorizar.',
                'state' => $params['state'],
            ]));
        }
        if (! $user || ($params['prompt'] === 'login' && ! $impersonating)) {
            if ($user) {
                OAuthServer::logout($request);
            }
            $this->server->rememberPending($request, $params);

            return redirect()->to(AuthDomain::entryUrl($params['screen_hint'] === 'signup' && ! $user ? 'signup' : 'login', ['email' => $params['login_hint']]));
        }
        $request->session()->forget(OAuthServer::PENDING);
        $authorization = $this->server->start($request, $params, $user);

        return $this->page($request, $authorization, $user);
    }

    /** POST /oauth/authorize: Permitir ou Cancelar. */
    public function decide(Request $request): Response
    {
        $data = $request->validate(['authorization' => ['required', 'integer'], 'decision' => ['required', 'in:allow,deny']]);
        $authorization = $this->pending($request, (int) $data['authorization']);
        if (! $authorization) {
            return $this->expired($request);
        }
        $user = $request->user();
        $refusal = $this->server->refusal($user, $request);
        if ($data['decision'] === 'deny' || $refusal) {
            $description = $refusal ? $this->server->refusalInfo($refusal, $user, $authorization->client)['title'].'.' : 'A pessoa cancelou a conexão.';

            return AuthDomain::away($this->server->deny($authorization, $description));
        }

        return AuthDomain::away($this->server->approve($authorization));
    }

    /** POST /oauth/authorize/outra-conta: sai e volta ao login, com o mesmo pedido guardado. */
    public function switchAccount(Request $request): Response
    {
        $data = $request->validate(['authorization' => ['required', 'integer']]);
        $authorization = $this->pending($request, (int) $data['authorization']);
        if (! $authorization || $request->session()->has('impersonator_id')) {
            return $this->expired($request);
        }
        $params = [
            'client' => $authorization->client,
            'redirect_uri' => $authorization->redirect_uri,
            'scopes' => $authorization->scopes,
            'state' => $authorization->state,
            'code_challenge' => $authorization->code_challenge,
        ];
        $authorization->forceFill(['expires_at' => now()])->save();
        OAuthServer::logout($request);
        $this->server->rememberPending($request, $params);

        return AuthDomain::away(AuthDomain::entryUrl('login'));
    }

    /** O pedido aberto por esta pessoa, ainda na tela de consentimento e com o aplicativo ativo. */
    protected function pending(Request $request, int $id): ?OauthAuthorization
    {
        $authorization = OauthAuthorization::with('client')->where('user_id', $request->user()->id)->find($id);

        return $authorization && $authorization->pending() && $authorization->client?->active ? $authorization : null;
    }

    protected function page(Request $request, OauthAuthorization $authorization, User $user): Response
    {
        $client = $authorization->client;
        $account = $user->account;
        $refusal = $this->server->refusal($user, $request);
        $plan = $account ? app(AccountUsage::class)->summary($account) : null;

        return $this->protect(Inertia::render('OAuth/Authorize', [
            'authorization' => $authorization->id,
            'client' => [
                'name' => $client->name,
                'logo_url' => $client->logo_url,
                'homepage_url' => $client->homepage_url,
                'privacy_url' => $client->privacy_url,
                'terms_url' => $client->terms_url,
                'host' => parse_url($authorization->redirect_uri, PHP_URL_HOST),
            ],
            'account' => $account ? ['name' => $account->name] : null,
            'user' => ['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'role_label' => User::ROLES[$user->role] ?? $user->role],
            'plan' => $plan,
            'scopes' => collect($authorization->scopes)->map(fn (string $s) => ['key' => $s] + OAuthServer::SCOPES[$s])->values(),
            'refusal' => $refusal ? $this->server->refusalInfo($refusal, $user, $client) : null,
            'canSwitch' => ! $request->session()->has('impersonator_id'),
        ])->toResponse($request));
    }

    /** Pedido que não vale mais (venceu, já decidido ou de outra pessoa): página de erro, sem voltar ao aplicativo. */
    protected function expired(Request $request): Response
    {
        return $this->fail($request, OAuthError::page('Este pedido de conexão venceu ou já foi respondido. Volte ao aplicativo e comece de novo.'));
    }

    protected function fail(Request $request, OAuthError $e): Response
    {
        if ($e->kind === 'redirect') {
            return redirect()->away($e->redirectUrl());
        }

        return $this->protect(Inertia::render('OAuth/Error', ['message' => $e->getMessage()])->toResponse($request)->setStatusCode(400));
    }

    /** Tela de consentimento: nunca em cache nem dentro de outra página (clickjacking, RFC 9700 §4.16). */
    protected function protect(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
