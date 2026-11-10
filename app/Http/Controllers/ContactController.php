<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Recipient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    /** Colunas ordenáveis da lista. */
    public const SORTS = ['name', 'email', 'company', 'shared'];

    /** Só o dono do contato ou um administrador da conta altera, elimina ou compartilha. */
    protected function canEdit(Request $request, Contact $contact): bool
    {
        return $contact->user_id === $request->user()->id || $request->user()->isAdmin();
    }

    /**
     * Ações em lote nos contatos selecionados: eliminar (com Desfazer), restaurar, compartilhar com a conta e tornar
     * pessoal. Contatos de outra pessoa (compartilhados) são ignorados quando quem pede não é administrador.
     */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['delete', 'restore', 'share', 'unshare'])],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);
        $q = $this->visible($request)->whereIn('id', $data['ids']);
        if ($data['action'] === 'restore') {
            $q->onlyTrashed();
        }
        $contacts = $q->get();
        $allowed = $contacts->filter(fn (Contact $c) => $this->canEdit($request, $c));
        foreach ($allowed as $c) {
            match ($data['action']) {
                'delete' => $c->delete(),
                'restore' => $c->restore(),
                'share' => $c->update(['shared' => true]),
                'unshare' => $c->update(['shared' => false]),
            };
        }
        $n = $allowed->count();
        $msg = match ($data['action']) {
            'delete' => "{$n} contato(s) eliminado(s).",
            'restore' => "{$n} contato(s) restaurado(s).",
            'share' => "{$n} contato(s) compartilhado(s) com a conta.",
            'unshare' => "{$n} contato(s) agora pessoal(is).",
        };
        if ($skipped = $contacts->count() - $n) {
            $msg .= " {$skipped} de outras pessoas não foram alterados.";
        }
        $back = back()->with('success', $msg);

        return $data['action'] === 'delete' && $n
            ? $back->with('undo', ['url' => route('contacts.bulk'), 'label' => 'Desfazer', 'data' => ['action' => 'restore', 'ids' => $allowed->pluck('id')->values()->all()]])
            : $back;
    }

    protected function visible(Request $request)
    {
        return Contact::query()->visibleFor($request->user());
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
        // Ordenação por coluna (A–Z por padrão); o id desempata para a paginação não repetir nem pular contatos.
        $sort = in_array($request->input('sort'), self::SORTS, true) ? $request->input('sort') : 'name';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $page = $q->orderBy($sort, $dir)->orderBy('id')->paginate(25)->withQueryString();
        $user = $request->user();

        return Inertia::render('Contacts/Index', [
            'contacts' => ['data' => collect($page->items())->map(fn (Contact $c) => $c->toArray() + ['can_edit' => $this->canEdit($request, $c)])->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]],
            'filters' => ['q' => $request->input('q', ''), 'view' => $request->input('view', 'all'), 'sort' => $sort, 'dir' => $dir],
            'isAdmin' => $user->isAdmin(),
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
        abort_unless($this->canEdit($request, $contact), 403);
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
