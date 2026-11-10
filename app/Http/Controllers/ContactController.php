<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Recipient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    protected function visible(Request $request)
    {
        return Contact::query()->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhere('shared', true));
    }

    public function index(Request $request): Response
    {
        $q = $this->visible($request);
        if ($request->input('view') === 'deleted') {
            $q->onlyTrashed();
        }
        if ($s = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")->orWhere('company', 'like', "%{$s}%"));
        }
        $page = $q->orderBy('name')->paginate(25)->withQueryString();

        return Inertia::render('Contacts/Index', [
            'contacts' => ['data' => $page->items(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]],
            'filters' => ['q' => $request->input('q', ''), 'view' => $request->input('view', 'all')],
        ]);
    }

    /** Autocomplete do formulário de destinatários: contatos + destinatários usados recentemente. */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        $contacts = $this->visible($request)
            ->when($s, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->limit(8)->get(['name', 'email']);
        $recent = Recipient::query()->whereHas('envelope', fn ($e) => $e->where('sender_id', $request->user()->id))
            ->when($s, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->whereNotNull('email')->latest('id')->limit(20)->get(['name', 'email']);

        return response()->json($contacts->concat($recent)->unique('email')->take(8)->values());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:150'],
            'shared' => ['boolean'],
        ]);
        Contact::create($data + ['user_id' => $request->user()->id]);

        return back()->with('success', 'Contato adicionado.');
    }

    public function update(Request $request, Contact $contact)
    {
        abort_unless($contact->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $contact->update($request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190'],
            'company' => ['nullable', 'string', 'max:150'],
            'shared' => ['boolean'],
        ]));

        return back()->with('success', 'Contato atualizado.');
    }

    public function destroy(Request $request, Contact $contact)
    {
        abort_unless($contact->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $contact->delete();

        return back()->with('success', 'Contato eliminado.')->with('undo', ['url' => route('contacts.restore', $contact->id), 'label' => 'Desfazer']);
    }

    public function restore(Request $request, Contact $contact)
    {
        abort_unless($contact->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $contact->restore();

        return back()->with('success', 'Contato restaurado.');
    }
}
