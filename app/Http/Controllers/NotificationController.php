<?php

namespace App\Http\Controllers;

use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Central de notificações: página "Notificações", lista e contador do painel do sino, marcações (vista, lida, não
 * lida, arquivada) e Configurações › Notificações. No "acessar como" tudo fica só para leitura: abrir o painel não
 * zera o contador da pessoa e as marcações são recusadas.
 */
class NotificationController extends Controller
{
    public function __construct(protected NotificationCenter $center) {}

    public function index(Request $request): Response
    {
        $u = $request->user();
        $categories = NotificationCatalog::categoriesFor($u);

        return Inertia::render('Notifications/Index', [
            'categories' => array_map(fn ($c) => ['key' => $c, 'label' => NotificationCatalog::CATEGORIES[$c]['short']], $categories),
            'filter' => in_array($request->query('filter'), NotificationCenter::FILTERS, true) ? $request->query('filter') : 'all',
            'category' => in_array($request->query('category'), $categories, true) ? $request->query('category') : null,
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filter' => ['nullable', Rule::in(NotificationCenter::FILTERS)],
            'category' => ['nullable', Rule::in(array_keys(NotificationCatalog::CATEGORIES))],
            'cursor' => ['nullable', 'string', 'max:40'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $u = $request->user();

        return response()->json($this->center->feed($u, $data['filter'] ?? 'all', $data['category'] ?? null, $data['cursor'] ?? null, (int) ($data['limit'] ?? NotificationCenter::PAGE))
            + ['summary' => $this->center->summary($u)]);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json($this->center->summary($request->user()));
    }

    /** Abriu o painel ou a página: o contador do sino zera (no "acessar como", não). */
    public function seen(Request $request): JsonResponse
    {
        if (! $this->impersonating($request)) {
            $this->center->markSeen($request->user());
        }

        return response()->json($this->center->summary($request->user()));
    }

    /** Lida, não lida, arquivar (também marca como lida), desarquivar; com `all`: "Marcar todas como lidas" e "Arquivar lidas". */
    public function update(Request $request): JsonResponse
    {
        abort_if($this->impersonating($request), 403, 'No "acessar como" as notificações ficam só para leitura.');
        $data = $request->validate([
            'action' => ['required', Rule::in(NotificationCenter::ACTIONS)],
            'ids' => ['required_without:all', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'all' => ['nullable', 'boolean'],
            'category' => ['nullable', Rule::in(array_keys(NotificationCatalog::CATEGORIES))],
        ]);
        $u = $request->user();
        $all = (bool) ($data['all'] ?? false);
        $ids = $this->center->apply($u, $data['action'], $all ? null : array_values($data['ids'] ?? []), $data['category'] ?? null);

        return response()->json(['ids' => $ids, 'summary' => $this->center->summary($u)]);
    }

    // ---------------------------------------------------------------- Configurações › Notificações

    public function preferences(Request $request): Response
    {
        $u = $request->user();
        $types = NotificationCatalog::typesFor($u);
        $viewedByAccount = (bool) $u->account?->setting('notify.viewed', true);

        return Inertia::render('Settings/Notifications', [
            'groups' => array_map(fn ($c) => [
                'key' => $c,
                'label' => NotificationCatalog::CATEGORIES[$c]['label'],
                'description' => NotificationCatalog::CATEGORIES[$c]['description'],
                'types' => array_values(array_map(function ($t) use ($u, $viewedByAccount) {
                    $d = NotificationCatalog::definition($t);

                    return [
                        'key' => $t,
                        'label' => $d['label'],
                        'description' => $d['description'],
                        'icon' => $d['icon'],
                        'tone' => $d['tone'],
                        'locked' => $d['locked'],
                        'app' => NotificationCatalog::wants($u, $t, 'app'),
                        'email' => $d['email'] ? NotificationCatalog::wants($u, $t, 'email') : null,
                        // O aviso de abertura por e-mail também depende da conta (Configurações da conta).
                        'email_note' => $t === 'envelope.viewed' && ! $viewedByAccount ? 'O administrador desligou este e-mail para a conta toda.' : null,
                    ];
                }, array_filter($types, fn ($t) => NotificationCatalog::TYPES[$t]['category'] === $c))),
            ], NotificationCatalog::categoriesFor($u)),
            'impersonating' => $this->impersonating($request),
        ]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        abort_if($this->impersonating($request), 403, 'As preferências são da própria pessoa: não podem ser alteradas no "acessar como".');
        $request->validate(['app' => ['nullable', 'array'], 'email' => ['nullable', 'array']]);
        $u = $request->user();
        $prefs = NotificationCatalog::normalizePreferences($u, ['app' => (array) $request->input('app', []), 'email' => (array) $request->input('email', [])]);
        $u->update(['notification_preferences' => $prefs ?: null]);

        return back()->with('success', 'Preferências de notificação salvas.');
    }

    protected function impersonating(Request $request): bool
    {
        return $request->session()->has('impersonator_id');
    }
}
