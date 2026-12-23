<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Recipient;
use App\Models\User;
use App\Support\NameSearch;
use App\Support\Phone;
use App\Support\TaxId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Collection;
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
        // Sem o dado da coluna (empresa, por exemplo), o contato vai para o fim nas duas ordens.
        $page = $q->orderByRaw("{$sort} is null")->orderBy($sort, $dir)->orderBy('id')->paginate(25)->withQueryString();

        return Inertia::render('Contacts/Index', [
            'contacts' => ['data' => collect($page->items())->map(fn (Contact $c) => $c->present())->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()]],
            'filters' => ['q' => $request->input('q', ''), 'sort' => $sort, 'dir' => $dir],
        ]);
    }

    /**
     * Sugestões do campo Nome dos destinatários (Preparar): contatos da conta (com o id, para ligar o destinatário ao
     * contato) e, depois, pessoas que já receberam envelopes (recentPeople). Vale o nome (sem diferença de acentos, com
     * as palavras em qualquer ordem; antes, quem começa com o texto); com números, "@", ponto ou "_" no texto, também o
     * e-mail, o celular e o CPF ou CNPJ. Todo contato aparece, mesmo com o e-mail de outro.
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

        return response()->json($contacts->concat($this->recentPeople($request->user(), $s, $byName, $contacts))->take(8)->values());
    }

    /**
     * Pessoas que já receberam envelopes e que os contatos sugeridos não cobrem, pela tela ou pela API, com e-mail ou só
     * com celular: o administrador, das que a conta enviou (ele já vê todos os envelopes); os demais, das que eles mesmos
     * enviaram. Os envios da mesma pessoa (mesmo nome, sem e-mail ou celular diferente) viram um só, com o que cada um
     * tem de mais recente; o mesmo e-mail aparece uma vez.
     *
     * @param  Collection<int, array{contact_id: ?int, name: string, email: ?string, phone: ?string}>  $contacts
     * @return Collection<int, array{contact_id: null, name: string, email: ?string, phone: ?string}>
     */
    private function recentPeople(User $user, string $s, bool $byName, Collection $contacts): Collection
    {
        $like = '%'.addcslashes($s, '%_\\').'%';
        $digits = preg_match('/[\p{L}@_]/u', $s) ? '' : (string) preg_replace('/\D+/', '', $s);
        $rows = Recipient::query()
            ->whereHas('envelope', fn ($e) => $e->where('account_id', $user->account_id)->where('is_template', false)->where('test_link', false)
                ->when(! $user->isAdmin(), fn ($q) => $q->where('sender_id', $user->id)))
            ->whereNotNull('name')->where(fn ($w) => $w->whereNotNull('email')->orWhereNotNull('phone'))
            ->when($s !== '', fn ($q) => $q->where(fn ($w) => $w->where(fn ($n) => NameSearch::apply($n, $s))
                ->when(! $byName, fn ($e) => $e->orWhereLike('email', $like))
                ->when(strlen($digits) >= 3, fn ($p) => $p->orWhereLike('phone', "%{$digits}%"))))
            ->when($s !== '', fn ($q) => NameSearch::rank($q, $s))
            ->latest('id')->limit(40)->get(['id', 'name', 'email', 'phone']);

        $differs = fn (?string $a, ?string $b) => $a !== null && $b !== null && $a !== $b;
        $same = fn (array $a, array $b) => Contact::nameKey($a['name']) === Contact::nameKey($b['name'])
            && ! $differs(Contact::normalizedEmail($a['email']), Contact::normalizedEmail($b['email'])) && ! $differs($a['phone'], $b['phone']);
        $people = [];
        foreach ($rows as $r) {
            $row = ['contact_id' => null, 'name' => $r->name, 'email' => $r->email ?: null, 'phone' => $r->phone ?: null];
            $known = array_find_key($people, fn (array $p) => $same($p, $row));
            if ($known === null) {
                $people[] = $row;
            } else {
                $people[$known]['email'] ??= $row['email'];
                $people[$known]['phone'] ??= $row['phone'];
            }
        }
        // O contato de mesmo nome só dispensa a pessoa se já tem o e-mail e o celular dela: um número a mais ajuda a escolher.
        $covers = fn (array $c, array $p) => Contact::nameKey($c['name']) === Contact::nameKey($p['name'])
            && in_array(Contact::normalizedEmail($p['email']), [null, Contact::normalizedEmail($c['email'])], true) && in_array($p['phone'], [null, $c['phone']], true);
        $emails = $contacts->map(fn (array $c) => Contact::normalizedEmail($c['email']))->filter();

        return collect($people)
            ->reject(fn (array $p) => $emails->contains(Contact::normalizedEmail($p['email'])) || $contacts->contains(fn (array $c) => $covers($c, $p)))
            ->unique(fn (array $p) => Contact::normalizedEmail($p['email']) ?? 'c:'.$p['phone'].Contact::nameKey($p['name']))
            ->values();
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
