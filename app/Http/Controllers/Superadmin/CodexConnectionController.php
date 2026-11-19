<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Integration;
use App\Services\Ai\CodexAccount;
use Illuminate\Http\Request;
use RuntimeException;

class CodexConnectionController extends Controller
{
    public function status(Request $request)
    {
        return response()->json((new CodexAccount($request->user()->id))->status())->header('Cache-Control', 'private, no-store');
    }

    public function connect(Request $request)
    {
        try {
            (new CodexAccount($request->user()->id))->begin();
        } catch (RuntimeException) {
            return response()->json(['message' => 'Não foi possível iniciar o Codex nesta instalação.'], 503);
        }

        return $this->status($request);
    }

    public function disconnect(Request $request)
    {
        try {
            (new CodexAccount($request->user()->id))->disconnect();
        } catch (RuntimeException) {
            return response()->json(['message' => 'Confira a situação da conexão. O Codex não confirmou a saída.'], 409);
        }

        return $this->status($request);
    }

    public function test(Request $request)
    {
        $account = new CodexAccount($request->user()->id, Integration::where('type', 'openai')->first()?->credentials ?? []);
        try {
            $account->complete('Teste de conexão do ODSign.', 'Responda OK.');
        } catch (RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        return response()->json(['message' => 'O Codex respondeu usando sua conta ChatGPT.']);
    }
}
