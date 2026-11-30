<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Services\EnvelopeService;
use App\Support\Presenter;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller implements HasMiddleware
{
    public function __construct(protected EnvelopeService $service) {}

    /**
     * Os modelos são sempre de uma conta. Sem conta (ex.: Superadmin da plataforma) não há tenant e o escopo por conta não
     * vale: a lista, usar, duplicar, excluir e restaurar alcançariam os modelos de todas as contas.
     */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->user()?->account_id, 403, 'Os modelos pertencem a uma conta.');

            return $next($request);
        }];
    }

    public function index(Request $request): Response
    {
        $view = $request->input('view', 'all');
        $q = Envelope::templates()->with(['sender', 'recipients', 'documents']);
        if ($view === 'deleted') {
            $q->onlyTrashed();
        } elseif ($view === 'mine') {
            $q->where('sender_id', $request->user()->id);
        }
        if ($s = trim((string) $request->input('q'))) {
            // % e _ digitados valem como texto (como na busca do cabeçalho), não como curingas.
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->whereLike('template_name', $like)->orWhereLike('template_description', $like));
        }
        $sort = in_array($request->input('sort'), ['template_name', 'created_at', 'updated_at', 'template_use_count'], true) ? $request->input('sort') : 'updated_at';
        $page = $q->orderBy($sort, $request->input('dir') === 'asc' ? 'asc' : 'desc')->paginate(25)->withQueryString();

        return Inertia::render('Templates/Index', [
            'templates' => [
                'data' => collect($page->items())->map(fn (Envelope $t) => [
                    'id' => $t->id,
                    'name' => $t->template_name ?: 'Modelo sem título',
                    'description' => $t->template_description,
                    'owner' => $t->sender?->name,
                    'owner_id' => $t->sender_id,
                    'owner_avatar_url' => $t->sender?->avatarUrl(),
                    'roles' => $t->recipients->map(fn ($r) => $r->role_name ?: $r->name)->filter()->values(),
                    'documents' => $t->documents->count(),
                    'uses' => $t->template_use_count,
                    'created_at' => Presenter::date($t->created_at),
                    'updated_at' => Presenter::date($t->updated_at),
                    'deleted' => (bool) $t->deleted_at,
                ])->values(),
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            ],
            'filters' => ['view' => $view, 'q' => $request->input('q', ''), 'sort' => $sort, 'dir' => $request->input('dir', 'desc')],
        ]);
    }

    public function store(Request $request)
    {
        $tpl = $this->service->createDraft($request->user(), template: true);

        return redirect()->route('envelopes.prepare', $tpl);
    }

    public function use(Envelope $template)
    {
        abort_if($template->trashed(), 404);
        // Sem documento o modelo não serve para enviar (a lista desabilita "Usar"; o envio em massa também recusa).
        if (! $template->documents()->exists()) {
            return back()->with('error', 'Adicione um documento ao modelo para usá-lo.');
        }
        $envelope = $this->service->duplicate($template, auth()->user(), fromTemplate: true);

        return redirect()->route('envelopes.prepare', $envelope)->with('success', 'Modelo aplicado. Preencha os destinatários e envie.');
    }

    public function duplicate(Envelope $template)
    {
        // A rota aceita a lixeira só por causa do restaurar: modelo excluído não se duplica.
        abort_if($template->trashed(), 404);
        $copy = $this->service->duplicate($template, auth()->user(), asTemplate: true);

        return redirect()->route('envelopes.prepare', $copy)->with('success', 'Modelo duplicado.');
    }

    public function destroy(Envelope $template)
    {
        abort_if($template->trashed(), 404);
        abort_unless(auth()->user()->isAdmin() || $template->sender_id === auth()->id(), 403);
        $template->delete();

        return back()->with('success', 'Modelo excluído.')->with('undo', ['url' => route('templates.restore', $template->id), 'label' => 'Desfazer']);
    }

    public function restore(Envelope $template)
    {
        abort_unless(auth()->user()->isAdmin() || $template->sender_id === auth()->id(), 403);
        $template->restore();

        return back()->with('success', 'Modelo restaurado.');
    }
}
