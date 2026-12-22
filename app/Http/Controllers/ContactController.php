<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Recipient;
use App\Support\NameSearch;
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

    /** Ação em lote nos contatos selecionados: excluir (de vez). */
    public function bulk(Request $request)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['delete'])],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer'],
        ]);
        $contacts = Contact::query()->whereIn('id', $data['ids'])->orderBy('id')->get();
        $contacts->each(fn (Contact $c) => $c->delete());

        return back()->with('success', "{$contacts->count()} contato(s) excluído(s).");
    }

    public function index(Request $request): Response
    {
        $q = Contact::query();
        // Comparado com '' (e não pela verdade do texto): a pesquisa "0" também filtra.
        if (($s = trim((string) $request->input('q'))) !== '') {
            $q->search($s);
        }
        // Ordenação por coluna (A–Z por padrão); o id desempata para a paginação não repetir nem pular contatos.
        $sort = in_array($request->input('sort'), self::SORTS, true) ? $request->input('sort') : 'name';
        $dir = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $page = $q->orderBy($sort, $dir)->orderBy('id')->paginate(25)->withQueryString();

        return Inertia::render('Contacts/Index', [
            'contacts' => ['data' => collect($page->items())->map(fn (Contact $c) => $c->present())->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()]],
            'filters' => ['q' => $request->input('q', ''), 'sort' => $sort, 'dir' => $dir],
        ]);
    }

    /**
     * Sugestões do campo Nome dos destinatários (Preparar): contatos da conta (com o id, para ligar o destinatário ao
     * contato) e pessoas para quem o usuário enviou recentemente. Vale o nome (sem diferença de acentos, com as palavras
     * em qualquer ordem; antes, quem começa com o texto); com números, "@", ponto ou "_" no texto, também o e-mail, o
     * celular e o CPF ou CNPJ. Todo contato aparece, mesmo com o e-mail de outro; o envio recente, só com um e-mail que
     * ainda não está na lista.
     */
    public function search(Request $request)
    {
        $s = trim((string) $request->input('q'));
        $typed = $s !== '';
        $byName = ! preg_match('/[\d@._]/', $s);
        $contacts = Contact::query()
            ->when($typed, fn ($q) => $byName ? NameSearch::apply($q, $s) : $q->search($s, company: false))
            ->when($typed, fn ($q) => NameSearch::rank($q, $s))
            ->orderBy('name')->orderBy('id')->limit(8)->get()
            ->map(fn (Contact $c) => ['contact_id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone]);
        $like = '%'.addcslashes($s, '%_\\').'%';
        $recent = Recipient::query()->whereHas('envelope', fn ($e) => $e->where('sender_id', $request->user()->id))
            ->when($typed, fn ($q) => $q->where(fn ($w) => $w->where(fn ($n) => NameSearch::apply($n, $s))->when(! $byName, fn ($e) => $e->orWhereLike('email', $like))))
            ->whereNotNull('email')->whereNotNull('name')->latest('id')->limit(20)->get(['name', 'email'])
            ->map(fn (Recipient $r) => ['contact_id' => null, 'name' => $r->name, 'email' => $r->email, 'phone' => null]);

        $emails = $contacts->pluck('email')->filter()->map(fn (string $e) => mb_strtolower($e));
        $recent = $recent->unique(fn (array $x) => mb_strtolower($x['email']))->reject(fn (array $x) => $emails->contains(mb_strtolower($x['email'])));

        return response()->json($contacts->concat($recent)->take(8)->values());
    }

    public function store(Request $request)
    {
        Contact::create(self::fields($request) + ['user_id' => $request->user()->id]);

        return back()->with('success', 'Contato adicionado.');
    }

    public function update(Request $request, Contact $contact)
    {
        $contact->update(self::fields($request));

        return back()->with('success', 'Contato atualizado.');
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();

        return back()->with('success', 'Contato excluído.');
    }

    /** Nome obrigatório; e-mail, celular, CPF ou CNPJ e empresa opcionais, guardados sem pontuação. */
    public static function fields(Request $request): array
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
