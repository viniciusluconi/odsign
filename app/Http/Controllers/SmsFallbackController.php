<?php

namespace App\Http\Controllers;

use App\Services\Sms\SmsCodes;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Reserva dos códigos pelo Firebase (App\Services\Sms\SmsCodes::fallback): o navegador não conseguiu pedir o SMS ao
 * Firebase e o mesmo código sai pela SMS Mais na hora. Vale só para o desafio entregue a esta sessão.
 */
class SmsFallbackController extends Controller
{
    public function __invoke(Request $request, SmsCodes $codes): JsonResponse
    {
        $data = $request->validate(['handle' => ['required', 'string', 'size:40', 'alpha_num'], 'reason' => ['nullable', 'string', 'max:80']]);
        try {
            $row = $codes->fallback($data['handle'], $data['reason'] ?? null);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['sent' => true, 'masked' => Phone::mask($row->phone)]);
    }
}
