<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AiReading;
use App\Models\User;
use App\Services\Ai\UploadedReadings;
use App\Services\SendingCapabilities;
use App\Support\DocumentUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Preencher com IA nos apps: o app manda os documentos do envelope em montagem depois da resposta à pergunta, consulta a leitura
 * enquanto a IA lê e a apaga ao aplicar as sugestões ou ao cancelar. A leitura é só de quem a pediu.
 */
class AiReadingController extends Controller
{
    public function __construct(protected UploadedReadings $readings) {}

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('send'), 403, 'O seu perfil não envia envelopes. Fale com o administrador da conta.');
        $types = self::fileTypes($user);
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:'.SendingCapabilities::MAX_FILES],
            'files.*' => DocumentUploads::rules($types),
        ], DocumentUploads::messages($types), ['files' => 'documentos']);

        return response()->json(['data' => $this->readings->start($user, $request->file('files'))], 201);
    }

    public function show(Request $request, AiReading $reading): JsonResponse
    {
        $this->own($request->user(), $reading);

        return response()->json(['data' => $this->readings->present($reading)]);
    }

    public function destroy(Request $request, AiReading $reading): JsonResponse
    {
        $this->own($request->user(), $reading);
        $this->readings->forget($reading);

        return response()->json(null, 204);
    }

    /** @return list<string> os formatos do envio (o Word, só com a conversão) */
    public static function fileTypes(User $user): array
    {
        return feature('docx_conversion', $user) ? [...AccountController::FILE_TYPES, 'doc', 'docx'] : AccountController::FILE_TYPES;
    }

    protected function own(User $user, AiReading $reading): void
    {
        abort_unless($reading->user_id === $user->id && $reading->envelope_id === null, 404, 'Leitura não encontrada.');
    }
}
