<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\IntegrationConfigurator;
use App\Services\WhatsApp\MetaApiException;
use App\Services\WhatsApp\MetaClient;
use App\Services\WhatsApp\MetaLogin;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Superadmin › WhatsApp › Conexão › Pela tela da Meta: a ida ao Facebook, a volta com o código e a escolha do número
 * (MetaLogin). As credenciais em uso só são trocadas em finish(), depois de as novas responderem na Meta.
 */
class WhatsAppMetaController extends Controller
{
    public function __construct(protected MetaLogin $login, protected WhatsAppService $whatsapp) {}

    /** POST: abre a tela da Meta. */
    public function start(Request $request): Response
    {
        if (! $this->login->ready()) {
            return back()->with('error', 'Salve o ID do aplicativo, o segredo e o ID da configuração do login antes de conectar.');
        }

        return Inertia::location($this->login->start($request->session()));
    }

    /** GET: a volta da Meta, com o código ou o motivo de não ter vindo. */
    public function callback(Request $request): RedirectResponse
    {
        if (! $this->login->returned($request->session(), $request->query('state'))) {
            return $this->tab()->with('error', $request->query('error') === 'access_denied' ? 'Conexão pela Meta cancelada. Nada mudou.' : 'A conexão com a Meta expirou. Tente de novo.');
        }
        $code = $request->query('code');
        if (! is_string($code) || $code === '') {
            return $this->tab()->with('error', $request->query('error') === 'access_denied' ? 'Conexão pela Meta cancelada. Nada mudou.' : 'A Meta não confirmou a conexão. Confira a configuração do login no aplicativo e tente de novo.');
        }
        try {
            $this->login->accept($request->session(), $code);
        } catch (MetaApiException $e) {
            return $this->tab()->with('error', $e->getMessage());
        }

        return $this->tab();
    }

    /** POST: gera o token permanente, confere, salva e liga a integração com o número escolhido. */
    public function finish(Request $request): RedirectResponse
    {
        $data = $request->validate(['phone_number_id' => ['required', 'string', 'max:40'], 'system_user_id' => ['nullable', 'string', 'max:40']],
            [], ['phone_number_id' => 'número', 'system_user_id' => 'usuário do sistema']);
        try {
            $new = $this->login->credentialsFor($request->session(), $data['phone_number_id'], $data['system_user_id'] ?? null);
        } catch (MetaApiException $e) {
            return $this->tab()->with('error', $e->getMessage());
        }

        $i = Integration::firstOrNew(['type' => 'whatsapp']);
        $current = $i->credentials ?? [];
        // Aplicativo só no .env: vai junto, porque a integração ligada no painel substitui o .env inteiro.
        $env = $this->whatsapp->credentials();
        if (blank($current['app_id'] ?? null)) {
            $current = ['app_id' => $env['app_id'] ?? null, 'app_secret' => $env['app_secret'] ?? null] + $current;
        }
        $i->replaceCredentials($new + ['connected_via' => 'meta',
            'verify_token' => ($current['verify_token'] ?? null) ?: Str::random(40),
            'api_version' => ($current['api_version'] ?? null) ?: MetaClient::DEFAULT_VERSION] + $current);
        $i->active = true;
        $i->save();
        app(IntegrationConfigurator::class)->apply();
        $this->whatsapp->forget();
        $this->login->forget($request->session());

        // Conectado; o webhook e a leitura da conta podem ser repetidos pelos botões da tela.
        $pending = null;
        try {
            $this->whatsapp->connectWebhook();
        } catch (MetaApiException $e) {
            $pending = 'Conectado, mas o webhook não foi configurado: '.$e->getMessage();
        }
        try {
            $message = IntegrationController::testWhatsApp($i->credentials);
            $i->update(['last_tested_at' => now(), 'last_test_ok' => true, 'last_error' => null]);
        } catch (RuntimeException $e) {
            $message = 'Credenciais salvas.';
            $pending ??= 'Conectado, mas o teste falhou: '.$e->getMessage();
            $i->update(['last_tested_at' => now(), 'last_test_ok' => false, 'last_error' => $e->getMessage()]);
        }

        return $pending ? $this->tab()->with('error', $pending) : $this->tab()->with('success', $message);
    }

    /** DELETE: desiste da escolha do número; o acesso da pessoa é descartado. */
    public function cancel(Request $request): RedirectResponse
    {
        $this->login->forget($request->session());

        return $this->tab();
    }

    protected function tab(): RedirectResponse
    {
        return redirect()->route('superadmin.whatsapp.index', ['tab' => 'conexao']);
    }
}
