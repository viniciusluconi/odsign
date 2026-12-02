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

    /** Exclusão definitiva: os envelopes da pasta saem dela e continuam em "Todos os envelopes". */
    public function destroy(Request $request, Folder $folder)
    {
        abort_unless($folder->user_id === $request->user()->id, 403);
        $folder->delete();

        return redirect()->route('envelopes.index')
            ->with('success', 'Pasta excluída. Os envelopes continuam em "Todos os envelopes".');
    }
}
