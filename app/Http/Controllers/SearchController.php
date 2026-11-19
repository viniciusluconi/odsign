<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use App\Models\Envelope;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Busca global do cabeçalho: envelopes (todos os estados), modelos e contatos. */
class SearchController extends Controller
{
    protected const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $s = trim((string) $request->input('q'));
        if (mb_strlen($s) < 2) {
            return response()->json(['envelopes' => [], 'templates' => [], 'contacts' => []]);
        }
        $u = $request->user();
        $like = '%'.addcslashes($s, '%_\\').'%';

        $envelopes = Envelope::envelopes()->visibleFor($u)->with('recipients')
            ->where(fn ($w) => $w->whereLike('subject', $like)->when(Str::isUuid($s), fn ($q) => $q->orWhere('id', $s))
                ->orWhereHas('recipients', fn ($r) => $r->whereLike('name', $like)->orWhereLike('email', $like)))
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Envelope $e) => [
                'id' => $e->id,
                'title' => $e->subject ?: '(sem assunto)',
                'subtitle' => $e->recipients->pluck('name')->filter()->implode(', '),
                'status' => $e->status,
                'status_label' => $e->statusLabel(),
                'url' => route('envelopes.show', $e),
            ]);

        $templates = ! feature('templates') ? collect() : Envelope::templates()
            ->where(fn ($w) => $w->whereLike('template_name', $like)->orWhereLike('template_description', $like))
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Envelope $t) => [
                'id' => $t->id,
                'title' => $t->template_name ?: 'Modelo sem título',
                'subtitle' => $t->template_description,
                'url' => route('envelopes.prepare', $t),
            ]);

        // Contatos: todos os da conta (a agenda não tem contato pessoal). Sem conta não há agenda: sem o tenant, o escopo
        // por conta não vale e a busca traria os contatos de todas as contas.
        $contacts = ! feature('contacts') || ! $u->account_id ? collect() : Contact::query()->where('account_id', $u->account_id)->search($s)
            ->orderBy('name')->limit(self::LIMIT)->get()
            ->map(fn (Contact $c) => [
                'id' => $c->id,
                'title' => $c->name,
                'subtitle' => collect([$c->email ?: Phone::format($c->phone), $c->company])->filter()->implode(' · '),
                'url' => route('contacts.index', ['q' => $c->email ?: $c->name]),
            ]);

        return response()->json(['envelopes' => $envelopes, 'templates' => $templates, 'contacts' => $contacts]);
    }
}
