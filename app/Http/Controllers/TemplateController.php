<?php

namespace App\Http\Controllers;

use App\Models\Envelope;
use App\Services\EnvelopeService;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TemplateController extends Controller
{
    public function __construct(protected EnvelopeService $service) {}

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
            $q->where(fn ($w) => $w->where('template_name', 'like', "%{$s}%")->orWhere('template_description', 'like', "%{$s}%"));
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
        $envelope = $this->service->duplicate($template, auth()->user(), fromTemplate: true);

        return redirect()->route('envelopes.prepare', $envelope)->with('success', 'Modelo aplicado. Preencha os destinatários e envie.');
    }

    public function duplicate(Envelope $template)
    {
        $copy = $this->service->duplicate($template, auth()->user(), asTemplate: true);

        return redirect()->route('envelopes.prepare', $copy)->with('success', 'Cópia do modelo criada.');
    }

    public function destroy(Envelope $template)
    {
        abort_unless(auth()->user()->isAdmin() || $template->sender_id === auth()->id(), 403);
        $template->delete();

        return back()->with('success', 'Modelo eliminado.')->with('undo', ['url' => route('templates.restore', $template->id), 'label' => 'Desfazer']);
    }

    public function restore(Envelope $template)
    {
        abort_unless(auth()->user()->isAdmin() || $template->sender_id === auth()->id(), 403);
        $template->restore();

        return back()->with('success', 'Modelo restaurado.');
    }
}
