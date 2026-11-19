<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Recipient;
use App\Support\Phone;
use App\Support\TaxId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Agenda de contatos da conta: todos os usuários da conta veem, usam, editam, excluem e restauram qualquer contato
 * (não há contato pessoal). Só o nome é obrigatório.
 */
class ContactController extends Controller implements HasMiddleware
{
    /** Colunas ordenáveis da lista. */
    public const SORTS = ['name', 'email', 'phone', 'company'];

    /**
     * A agenda é sempre de uma conta. Sem conta (ex.: Superadmin da plataforma) não há tenant e o escopo por conta não
     * vale: a lista, a edição e as sugestões alcançariam os contatos de todas as contas (e cadastrar falharia).
     */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->user()?->account_id, 403, 'Os contatos pertencem a uma conta.');

            return $next($request);
        }];
    }

    /** Ações em lote nos contatos selecionados: excluir (com Desfazer) e restaurar. */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['delete', 'restore'])],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);
        $q = Contact::query()->whereIn('id', $data['ids']);
        if ($data['action'] === 'restore') {
            $q->onlyTrashed();
        }
        $contacts = $q->orderBy('id')->get();
        foreach ($contacts as $c) {
            $data['action'] === 'delete' ? $c->delete() : $c->restore();
        }
        $n = $contacts->count();
        $back = back()->with('success', $data['action'] === 'delete' ? "{$n} contato(s) excluído(s)." : "{$n} contato(s) restaurado(s).");

        return $data['action'] === 'delete' && $n
            ? $back->with('undo', ['url' => route('contacts.bulk'), 'label' => 'Desfazer', 'data' => ['action' => 'restore', 'ids' => $contacts->pluck('id')->values()->all()]])
            : $back;
    }

    public function index(Request $request): Response
    {
        $q = Contact::query();
        if ($request->input('view') === 'deleted') {
            $q->onlyTrashed();
        }
        // Comparado com '' (e não pela verdade do texto): a pesquisa "0" também filtra.
        if (($s = trim((string) $request->input('q'))) !== '') {
            $q->search($s);
        }
        // Ordenação por coluna (A–Z por padrão); o id desempata para a paginação não repetir nem pular contatos.
        $sort = in_array($request->input('sort'), self::SORTS, true) ? $request->input('sort') : 'name';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $page = $q->orderBy($sort, $dir)->orderBy('id')->paginate(25)->withQueryString();

        return Inertia::render('Contacts/Index', [
            'contacts' => ['data' => collect($page->items())->map(fn (Contact $c) => $c->present())->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]],
            'filters' => ['q' => $request->input('q', ''), 'view' => $request->input('view', 'all'), 'sort' => $sort, 'dir' => $dir],
        ]);
    }

    /**
     * Sugestões do campo Nome dos destinatários (Preparar): contatos da conta (com o id, para ligar o destinatário ao
     * contato) e pessoas para quem o usuário enviou recentemente. O mesmo e-mail aparece uma vez, com o contato antes.
     */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        $typed = $s !== '';
        $contacts = Contact::query()->when($typed, fn ($q) => $q->search($s, company: false))
            ->orderBy('name')->orderBy('id')->limit(8)->get()
            ->map(fn (Contact $c) => ['contact_id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone]);
        $like = '%'.addcslashes($s, '%_\\').'%';
        $recent = Recipient::query()->whereHas('envelope', fn ($e) => $e->where('sender_id', $request->user()->id))
            ->when($typed, fn ($q) => $q->where(fn ($w) => $w->whereLike('name', $like)->orWhereLike('email', $like)))
            ->whereNotNull('email')->whereNotNull('name')->latest('id')->limit(20)->get(['name', 'email'])
            ->map(fn (Recipient $r) => ['contact_id' => null, 'name' => $r->name, 'email' => $r->email, 'phone' => null]);

        return response()->json($contacts->concat($recent)
            ->unique(fn (array $x) => $x['email'] ? 'e:'.mb_strtolower($x['email']) : 'c:'.$x['contact_id'])
            ->take(8)->values());
    }

    public function store(Request $request)
    {
        Contact::create($this->validated($request) + ['user_id' => $request->user()->id]);

        return back()->with('success', 'Contato adicionado.');
    }

    public function update(Request $request, Contact $contact)
    {
        $contact->update($this->validated($request));

        return back()->with('success', 'Contato atualizado.');
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();

        return back()->with('success', 'Contato excluído.')->with('undo', ['url' => route('contacts.restore', $contact->id), 'label' => 'Desfazer']);
    }

    public function restore(Contact $contact)
    {
        // Desfazer clicado duas vezes (ou contato já restaurado em outra aba): nada muda e o log não ganha um "restaurado".
        if ($contact->trashed()) {
            $contact->restore();
        }

        return back()->with('success', 'Contato restaurado.');
    }

    /** Nome obrigatório; e-mail, celular, CPF ou CNPJ e empresa opcionais, guardados sem pontuação. */
    protected function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30', Phone::rule()],
            'tax_id' => ['nullable', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                if (! TaxId::valid((string) $value)) {
                    $fail(match (TaxId::kind((string) $value)) {
                        'cpf' => 'CPF inválido. Confira os números.',
                        'cnpj' => 'CNPJ inválido. Confira os números.',
                        default => 'Informe o CPF com 11 números ou o CNPJ com 14 caracteres.',
                    });
                }
            }],
            'company' => ['nullable', 'string', 'max:150'],
        ], [], ['tax_id' => 'CPF ou CNPJ', 'phone' => 'celular']);

        return [
            'name' => Str::squish($data['name']),
            'email' => Contact::normalizedEmail($data['email'] ?? null),
            'phone' => Contact::normalizedPhone($data['phone'] ?? null),
            'tax_id' => filled($data['tax_id'] ?? null) ? TaxId::normalize($data['tax_id']) : null,
            'company' => filled($data['company'] ?? null) ? trim($data['company']) : null,
        ];
    }
}
