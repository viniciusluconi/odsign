<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ModuleReview;
use App\Models\Setting;
use App\Services\Ai\AiRouting;
use App\Services\FeatureManager;
use App\Services\Review\ModuleReviewService;
use App\Services\Review\ReviewCatalog;
use App\Services\Review\ReviewTarget;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin › Revisões de IA: todas as revisões pela IA num lugar só (interface, funcionalidades, módulos do Superadmin,
 * outros módulos e integrações), com a fila, o histórico e a gaveta de cada revisão. Exige o módulo Sistema: a revisão
 * altera o código local.
 */
class ModuleReviewController extends Controller
{
    public function index(Request $request, ModuleReviewService $reviews, FeatureManager $fm): Response
    {
        $reviews->tick();
        $item = $request->filled('item') ? (string) $request->input('item') : null;
        $category = in_array($request->input('categoria'), array_keys(ReviewCatalog::CATEGORIES), true) ? (string) $request->input('categoria') : null;
        $open = $request->integer('revisao') ?: null;
        $openReview = $open ? ModuleReview::find($open, ['id', 'feature_key']) : null;

        return Inertia::render('Superadmin/Reviews/Index', [
            'aiSettings' => AiRouting::current(),
            'modelCatalog' => ['openai' => AiRouting::models('openai_api'), 'anthropic' => AiRouting::models('anthropic_api')],
            'effortCatalog' => ['openai' => AiRouting::efforts('openai_api'), 'anthropic' => AiRouting::efforts('anthropic_api')],
            'categories' => ReviewCatalog::categories(),
            // As funcionalidades novas do catálogo entram na tabela antes de listar (só na visita inteira; as
            // atualizações parciais da página não pedem os itens).
            'items' => function () use ($fm) {
                $fm->sync();

                return ReviewCatalog::items();
            },
            'reviews' => fn () => $reviews->overview(),
            'queue' => fn () => $reviews->queue(),
            'history' => fn () => $reviews->history($item, $category, max(1, $request->integer('page', 1))),
            'historyFilter' => ['item' => $item, 'category' => $category],
            'blockers' => fn () => $reviews->blockers(),
            'averageMinutes' => fn () => $reviews->averageMinutes(),
            'tab' => (string) $request->input('tab', 'interface'),
            // ?revisao= (aviso do sino, link direto): a página abre a gaveta dessa revisão.
            'open' => $openReview ? ['id' => $openReview->id, 'key' => $openReview->feature_key] : null,
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (['reviews' => ['anthropic_api', 'openai_api', 'claude', 'codex'], 'support' => ['anthropic_api', 'openai_api']] as $area => $choices) {
            // O esforço só se escolhe nas revisões; o atendimento segue com o da integração.
            $rules[$area] = ['required', $area === 'reviews' ? 'array:connection,model,effort' : 'array:connection,model'];
            $rules[$area.'.connection'] = ['required', 'string', Rule::in($choices)];
            $key = $request->input($area.'.connection');
            $key = is_string($key) ? $key : '';
            $rules[$area.'.model'] = ['required', 'string', Rule::in(array_keys(AiRouting::models($key)))];
            if ($area === 'reviews') {
                // Sem esforço (a tela de antes do build novo), a revisão segue com o da integração, no mínimo high.
                $rules[$area.'.effort'] = ['nullable', 'string', Rule::in(array_keys(AiRouting::efforts($key)))];
            }
        }
        Setting::put(AiRouting::KEY, json_encode($request->validate($rules), JSON_THROW_ON_ERROR));

        return back()->with('success', 'Configurações de IA salvas.');
    }

    /** Um item (`key`) ou vários (`keys`, a revisão de uma categoria inteira): o primeiro começa e os outros vão à fila. */
    public function store(Request $request, ModuleReviewService $reviews): RedirectResponse
    {
        $exists = function (string $attr, mixed $value, Closure $fail) {
            if (! is_string($value) || ! ReviewTarget::find($value)) {
                $fail('Item não encontrado no catálogo de revisões.');
            }
        };
        $data = $request->validate([
            'key' => ['required_without:keys', 'nullable', 'string', 'max:100', $exists],
            'keys' => ['required_without:key', 'nullable', 'array', 'min:1', 'max:'.ModuleReviewService::MAX_BATCH],
            'keys.*' => ['string', 'max:100', $exists],
        ]);
        $keys = isset($data['key']) ? [$data['key']] : array_values($data['keys']);
        $result = $reviews->request($request->user(), $keys);

        foreach ($result['created'] as $review) {
            $changes = ['key' => $review->feature_key, 'review' => $review->id];
            if ($result['started']?->is($review)) {
                ActivityLog::record('module_review_started', null, $changes, $review->feature_key);
            } else {
                ActivityLog::record('module_review_queued', null, $changes, $review->feature_key);
            }
        }

        return back()->with('success', $this->message($result));
    }

    /** JSON da gaveta (atualizada a cada 4 s enquanto roda); aberto no navegador, leva à página com a gaveta aberta. */
    public function show(Request $request, ModuleReview $review, ModuleReviewService $reviews): JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            return redirect()->route('superadmin.reviews.index', ['revisao' => $review->id]);
        }
        $reviews->tick();

        return response()->json($reviews->present($review->fresh()));
    }

    /** Em andamento: para no próximo passo. Na fila: sai da fila. */
    public function cancel(ModuleReview $review, ModuleReviewService $reviews): RedirectResponse
    {
        $done = $reviews->cancel($review);
        $changes = ['key' => $review->feature_key, 'review' => $review->id];
        if ($done === 'dequeued') {
            ActivityLog::record('module_review_dequeued', null, $changes, $review->feature_key);

            return back()->with('success', 'Revisão tirada da fila.');
        }
        ActivityLog::record('module_review_canceled', null, $changes, $review->feature_key);

        return back()->with('success', 'Cancelamento solicitado: a revisão para no próximo passo.');
    }

    public function clearQueue(ModuleReviewService $reviews): RedirectResponse
    {
        $count = $reviews->clearQueue();
        if ($count) {
            ActivityLog::record('module_review_queue_cleared', null, ['count' => $count], $count === 1 ? '1 revisão' : "{$count} revisões");
        }

        return back()->with('success', match ($count) {
            0 => 'A fila já estava vazia.',
            1 => '1 revisão saiu da fila. A que está em andamento continua.',
            default => "{$count} revisões saíram da fila. A que está em andamento continua.",
        });
    }

    /** @param  array{created: list<ModuleReview>, started: ?ModuleReview, skipped: array<string, string>}  $result */
    protected function message(array $result): string
    {
        $created = $result['created'];
        $startedOurs = $result['started'] && collect($created)->contains(fn (ModuleReview $r) => $r->is($result['started']));
        if (count($created) === 1) {
            $name = ReviewTarget::find($created[0]->feature_key)?->name ?? $created[0]->feature_key;

            return $startedOurs
                ? "Revisão de {$name} iniciada."
                : "{$name} entrou na fila: a revisão começa sozinha quando a atual terminar.";
        }
        $n = count($created);
        $text = $startedOurs
            ? "{$n} revisões pedidas: a primeira já começou e as outras seguem na fila, uma por vez."
            : "{$n} revisões na fila: começam sozinhas, uma por vez, quando a atual terminar.";
        if ($skipped = count($result['skipped'])) {
            $text .= ' '.($skipped === 1 ? '1 item ficou de fora' : "{$skipped} itens ficaram de fora").' (em andamento, na fila ou revisado há menos de 1 hora).';
        }

        return $text;
    }
}
