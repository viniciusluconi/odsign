<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Folder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pastas da pessoa, no submenu de Envelopes da gaveta (16/12/2026, as do menu lateral do site); a lista abre com folder=f{id}. */
class FolderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $folders = feature('folders', $user) ? Folder::where('user_id', $user->id)->withCount('envelopes')->orderBy('name')->get() : collect();

        return response()->json(['data' => $folders->map(fn (Folder $f) => ['id' => $f->id, 'key' => 'f'.$f->id, 'name' => $f->name, 'count' => (int) $f->envelopes_count])->values()]);
    }
}
