<?php

namespace App\Http\Controllers;

use App\Models\Folder;
use Illuminate\Http\Request;

class FolderController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        $folder = Folder::create(['user_id' => $request->user()->id] + $data);

        return redirect()->route('envelopes.index', ['folder' => 'f'.$folder->id])->with('success', 'Pasta criada.');
    }

    public function update(Request $request, Folder $folder)
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        $folder->update($request->validate(['name' => ['required', 'string', 'max:80']]));

        return back()->with('success', 'Pasta renomeada.');
    }

    /**
     * Exclusão reversível, como o resto do app (Desfazer no aviso): os envelopes continuam ligados à pasta, aparecem em
     * "Todos os envelopes" enquanto ela está eliminada e voltam com ela.
     */
    public function destroy(Request $request, Folder $folder)
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        $folder->delete();

        return redirect()->route('envelopes.index')
            ->with('success', 'Pasta eliminada. Os envelopes continuam em "Todos os envelopes".')
            ->with('undo', ['url' => route('folders.restore', $folder->id), 'label' => 'Desfazer']);
    }

    public function restore(Request $request, Folder $folder)
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        $folder->restore();

        return redirect()->route('envelopes.index', ['folder' => 'f'.$folder->id])->with('success', 'Pasta restaurada.');
    }
}
