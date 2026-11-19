<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Ai\ChatGptGrant;
use App\Services\Ai\OpenAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class OpenAiConnectionController extends Controller
{
    public function connect(Request $request)
    {
        $c = Integration::where('type', 'openai')->first()?->credentials ?? [];
        if (empty($c['client_id']) || $c['client_id'] === 'dynamic_agent_client') {
            return back()->with('error', 'Salve o Client ID fornecido pela OpenAI.');
        }
        try {
            $endpoint = ChatGptGrant::metadata()['authorization_endpoint'];
        } catch (\Throwable) {
            return back()->with('error', 'Não foi possível iniciar a conexão com a OpenAI. Tente novamente.');
        }
        $v = Str::random(80);
        $nonce = Str::random(48);
        $state = Str::random(48);
        $request->session()->put('openai.connect', ['state' => $state, 'nonce' => $nonce, 'verifier' => $v, 'client_id' => $c['client_id'], 'user' => $request->user()->id, 'expires' => time() + 600]);
        $params = array_filter(['client_id' => $c['client_id'], 'response_type' => 'code', 'redirect_uri' => ChatGptGrant::callback(), 'scope' => ChatGptGrant::SCOPES, 'resource' => ChatGptGrant::RESOURCE, 'state' => $state, 'nonce' => $nonce, 'code_challenge_method' => 'S256', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $v, true)), '+/', '-_'), '=')]);

        if ((new ChatGptGrant($request->user()->id))->selected()) {
            $params['prompt'] = 'consent';
        }

        return Inertia::location($endpoint.'?'.http_build_query($params, encoding_type: PHP_QUERY_RFC3986));
    }

    public function callback(Request $request)
    {
        $back = redirect()->route('superadmin.integrations.index', ['tab' => 'openai']);
        $t = $request->session()->get('openai.connect');
        $state = $request->query('state');
        if (! $t || ! is_string($state) || ! hash_equals($t['state'], $state)) {
            return $back->with('error', 'Retorno de autorização inválido. Inicie uma nova conexão.');
        }
        $request->session()->forget('openai.connect');
        $c = Integration::where('type', 'openai')->first()?->credentials ?? [];
        if ($t['expires'] < time() || $t['user'] !== $request->user()->id || ($t['client_id'] ?? '') !== ($c['client_id'] ?? null) || $request->has('error') || ($request->has('client_id') && $request->query('client_id') !== $t['client_id']) || ! is_string($code = $request->query('code')) || $code === '') {
            return $back->with('error', 'Autorização cancelada ou expirada. Inicie uma nova conexão.');
        }
        try {
            (new ChatGptGrant($request->user()->id))->authorize($t['client_id'], $code, $t['verifier'], $t['nonce']);
        } catch (\Throwable) {
            return $back->with('error', 'Não foi possível validar a autorização do plano ChatGPT. Confira o cliente, a URI de retorno e os escopos concedidos.');
        }

        return $back->with('success', 'Plano ChatGPT conectado.');
    }

    public function test(Request $request)
    {
        $settings = Integration::where('type', 'openai')->first()?->credentials ?? [];
        try {
            (new OpenAiService($settings, new ChatGptGrant($request->user()->id)))->complete('Teste de conexão do ODSign.', 'Responda OK.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable) {
            return back()->with('error', 'Não foi possível completar o teste com a assinatura.');
        }

        return back()->with('success', 'A assinatura concluiu o teste com o modelo selecionado.');
    }

    public function disconnect(Request $request)
    {
        $request->session()->forget('openai.connect');
        if (! (new ChatGptGrant($request->user()->id))->disconnect()) {
            return back()->with('error', 'Conexão removida do ODSign. Confirme a revogação em Configurações do ChatGPT.');
        }

        return back()->with('success', 'Acesso ao plano ChatGPT removido desta instalação.');
    }
}
