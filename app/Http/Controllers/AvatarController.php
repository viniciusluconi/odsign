<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Storage\DocumentStorage;
use App\Support\Avatar;
use Illuminate\Http\Request;

class AvatarController extends Controller
{
    /** Foto de perfil: visível para usuários da mesma conta e para superadmins. */
    public function show(Request $request, User $user, DocumentStorage $storage)
    {
        $viewer = $request->user();
        abort_unless($viewer->is_superadmin || $viewer->id === $user->id || ($user->account_id && $viewer->account_id === $user->account_id), 404);
        try {
            $exists = $user->avatar_path && $storage->disk()->exists($user->avatar_path);
        } catch (\Throwable) {
            $exists = false; // S3 indisponível: a tela cai nas iniciais
        }
        abort_unless($exists, 404);

        return response($storage->get($user->avatar_path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(
            ['avatar' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.Avatar::MAX_KB]],
            ['avatar.mimes' => 'Envie uma imagem JPG, PNG ou WebP.', 'avatar.max' => 'A imagem deve ter no máximo 5 MB.'],
        );
        $jpeg = Avatar::process($request->file('avatar'));
        if (! $jpeg) {
            return back()->withErrors(['avatar' => 'Não foi possível ler a imagem. Envie um JPG, PNG ou WebP válido.']);
        }
        Avatar::store($request->user(), $jpeg);

        return back()->with('success', 'Foto de perfil atualizada.');
    }

    public function destroy(Request $request)
    {
        Avatar::remove($request->user());

        return back()->with('success', 'Foto de perfil removida.');
    }
}
