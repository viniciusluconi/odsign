<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\ContactController as WebContacts;
use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Support\NameSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contatos no app do celular (16/12/2026): a agenda da conta, com a busca, adicionar, editar e excluir (de vez, com a
 * confirmação no app), as mesmas regras do site (ContactController::fields). Só com a funcionalidade `contacts` e conta.
 */
class ContactController extends Controller
{
    public const PER_PAGE = 30;

    public function index(Request $request): JsonResponse
    {
        $this->allowed($request);
        $q = Contact::query();
        if (($s = NameSearch::typed($request)) !== '') {
            $q->search($s);
            // As sugestões do nome em Preparar: antes, os que começam com o texto.
            if ($request->boolean('suggest')) {
                NameSearch::rank($q, $s);
            }
        }
        $page = $q->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (Contact $c) => $c->present())->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->allowed($request);
        $contact = Contact::create(WebContacts::fields($request) + ['user_id' => $request->user()->id]);

        return response()->json(['message' => 'Contato adicionado.', 'data' => $contact->present()], 201);
    }

    public function update(Request $request, Contact $contact): JsonResponse
    {
        $this->allowed($request);
        $contact->update(WebContacts::fields($request));

        return response()->json(['message' => 'Contato atualizado.', 'data' => $contact->fresh()->present()]);
    }

    public function destroy(Request $request, Contact $contact): JsonResponse
    {
        $this->allowed($request);
        $contact->delete();

        return response()->json(['message' => 'Contato excluído.']);
    }

    protected function allowed(Request $request): void
    {
        abort_unless($request->user()->account_id, 403, 'Os contatos pertencem a uma conta.');
        abort_unless(feature('contacts', $request->user()), 403, 'Os contatos não estão disponíveis para esta conta.');
    }
}
