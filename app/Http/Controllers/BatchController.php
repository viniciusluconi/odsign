<?php

namespace App\Http\Controllers;

use App\Jobs\VoidEnvelopeBatch;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\EnvelopeBatchRow;
use App\Services\BulkSend;
use App\Services\EnvelopeService;
use App\Support\Csv;
use App\Support\Dates;
use App\Support\ListPage;
use App\Support\NameSearch;
use App\Support\Phone;
use App\Support\Presenter;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Envio em massa por planilha (Modelos › Enviar em massa): planilha de exemplo do modelo, conferência linha a linha,
 * envio pela fila e acompanhamento do lote. Começar um envio pede o plano e a permissão de enviar; acompanhar, cancelar e
 * anular o que já começou, não: o lote é de quem o criou (e dos administradores da conta).
 */
class BatchController extends Controller implements HasMiddleware
{
    public function __construct(protected BulkSend $bulk, protected EnvelopeService $envelopes) {}

    /**
     * O envio em massa é sempre de uma conta. Sem conta (ex.: Superadmin da plataforma) não há tenant e o escopo por conta
     * não vale: a lista, o detalhe, o relatório, cancelar e anular alcançariam os lotes de todas as contas.
     */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->user()?->account_id, 403, 'Os envios em massa pertencem a uma conta.');

            return $next($request);
        }];
    }

    protected function template(Envelope $template): Envelope
    {
        abort_unless($template->is_template, 404);

        return $template;
    }

    protected function authorizeBatch(EnvelopeBatch $batch): void
    {
        $u = auth()->user();
        abort_unless($u->isAdmin() || $batch->user_id === $u->id, 403, 'Você não tem acesso a este envio em massa.');
    }

    public function index(Request $request): Response
    {
        $u = $request->user();
        $page = ListPage::of(EnvelopeBatch::query()->visibleFor($u)->with('user')->latest()->latest('id'));
        $canCreate = $u->can('send') && feature('templates') && feature('bulk_send');

        return Inertia::render('Batches/Index', [
            'canCreate' => $canCreate,
            'batches' => [
                'data' => collect($page->items())->map(fn (EnvelopeBatch $b) => $this->row($b))->values(),
                'meta' => ListPage::meta($page),
            ],
        ]);
    }

    /** Modelos da janela Novo envio em massa. */
    public const TEMPLATES = 25;

    /** Os modelos da conta que podem ser enviados (com documento), pedidos quando a janela abre e a cada pesquisa nela (JSON). */
    public function templates(Request $request): JsonResponse
    {
        $q = Envelope::templates()->whereHas('documents');
        if (($s = NameSearch::typed($request)) !== '') {
            $q->templatesMatching($s);
        }
        $found = $q->orderBy('template_name')->orderBy('id')->limit(self::TEMPLATES + 1)->get(['id', 'template_name']);

        return response()->json([
            'items' => $found->take(self::TEMPLATES)->map(fn (Envelope $t) => ['id' => $t->id, 'name' => $t->template_name ?: 'Modelo sem título'])->values(),
            'more' => $found->count() > self::TEMPLATES,
        ]);
    }

    public function create(Envelope $template): Response
    {
        $this->template($template);
        $account = auth()->user()->account;

        return Inertia::render('Batches/Create', [
            'template' => [
                'id' => $template->id,
                'name' => $template->template_name ?: 'Modelo sem título',
                'subject' => $template->subject,
                'documents' => $template->documents()->count(),
            ],
            'roles' => collect($this->bulk->roles($template))->map(fn ($r) => [
                'label' => $r['label'],
                'type' => $r['type'],
                'fixed' => $r['fixed'],
                'name' => $r['fixed'] ? $r['name'] : null,
                'contact' => $r['fixed'] ? ($r['email'] ?: Phone::format($r['phone'])) : null,
                'channel' => $r['channel'],
            ])->values(),
            'headers' => $this->bulk->headers($template),
            'remaining' => $this->envelopes->remainingThisMonth($account),
            'maxRows' => EnvelopeBatch::MAX_ROWS,
        ]);
    }

    public function sample(Envelope $template): StreamedResponse
    {
        $this->template($template);
        $csv = $this->bulk->sampleCsv($template);
        $name = Str::slug($template->template_name ?: 'modelo').'-envio-em-massa.csv';

        return response()->streamDownload(function () use ($csv) {
            echo $csv;
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Confere a planilha e devolve a prévia (nada é enviado); a prévia fica guardada para a confirmação. */
    public function preview(Request $request, Envelope $template)
    {
        $this->template($template);
        $request->validate(['file' => ['required', 'file', 'max:'.(BulkSend::MAX_BYTES / 1024), 'mimes:csv,txt']], [
            'file.mimes' => 'Envie a planilha em CSV (no Excel: Salvar como › CSV).',
            'file.max' => 'A planilha passa de 2 MB.',
        ], ['file' => 'planilha']);
        $preview = $this->bulk->parse($template, (string) file_get_contents($request->file('file')->getRealPath()), $request->user()->account);
        $token = $this->bulk->remember($template, $request->user(), $preview);

        return response()->json([
            'token' => $token,
            'valid' => $preview['valid'],
            'invalid' => $preview['invalid'],
            'flagged' => $preview['flagged'],
            'warnings' => $preview['warnings'],
            'remaining' => $preview['remaining'],
            'rows' => collect($preview['rows'])->map(fn ($r) => [
                'line' => $r['line'],
                'people' => collect($r['people'])->map(fn ($p) => ['role' => $p['role'], 'name' => $p['name'], 'contact' => $p['channel'] === 'email' ? $p['email'] : Phone::format($p['phone']), 'channel' => $p['channel']])->values(),
                'subject' => $r['subject'],
                'errors' => $r['errors'],
                'warnings' => $r['warnings'],
            ])->values(),
        ]);
    }

    public function store(Request $request, Envelope $template)
    {
        $this->template($template);
        $data = $request->validate(['token' => ['required', 'string', 'size:32'], 'save_contacts' => ['boolean']]);
        try {
            $batch = $this->bulk->create($template, $request->user(), $data['token'], ['save_contacts' => $data['save_contacts'] ?? true]);
        } catch (ValidationException $e) {
            return back()->withErrors(['token' => collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('batches.show', $batch)->with('success', $batch->total === 1 ? 'Envio em massa iniciado: 1 envelope na fila.' : "Envio em massa iniciado: {$batch->total} envelopes na fila.");
    }

    /** Os números do envio inteiro e uma página das linhas: enquanto envia, a tela pede de novo só isso a cada 3 segundos. */
    public function show(Request $request, EnvelopeBatch $batch): Response
    {
        $this->authorizeBatch($batch);
        $batch->load('user');
        $failed = $request->input('linhas') === 'nao-enviadas';
        $byStatus = $batch->rows()->reorder()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $envelopes = $batch->envelopes()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $page = ListPage::of($batch->rows()->with('envelope')->when($failed, fn ($q) => $q->whereIn('status', ['failed', 'canceled'])));

        return Inertia::render('Batches/Show', [
            'batch' => $this->row($batch) + [
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'canceled' => (int) ($byStatus['canceled'] ?? 0),
                'in_progress' => (int) $envelopes->only(Envelope::IN_PROGRESS)->sum(),
                'completed' => (int) ($envelopes['completed'] ?? 0),
                'save_contacts' => (bool) ($batch->options['save_contacts'] ?? true),
                'template_id' => $batch->template_id,
                'whatsapp' => $this->bulk->whatsappWaiting($batch),
            ],
            'filter' => $failed ? 'failed' : 'all',
            'rows' => [
                'data' => collect($page->items())->map(fn (EnvelopeBatchRow $r) => [
                    'id' => $r->id,
                    'line' => $r->line,
                    'status' => $r->status,
                    // Envelope excluído: a linha fica na contagem do lote, sem as pessoas.
                    'status_label' => $r->envelope_id && ! $r->envelope ? 'Envelope excluído' : (EnvelopeBatchRow::STATUS_LABELS[$r->status] ?? $r->status),
                    'error' => $r->error,
                    'people' => collect($r->data['people'] ?? [])->map(fn ($p) => ['role' => $p['role'] ?? '', 'name' => $p['name'] ?? '', 'contact' => ($p['channel'] ?? 'email') === 'email' ? ($p['email'] ?? '') : Phone::format($p['phone'] ?? null)])->values(),
                    'envelope' => $r->envelope ? ['id' => $r->envelope->id, 'status' => $r->envelope->status, 'status_label' => $r->envelope->statusLabel()] : null,
                ])->values(),
                'meta' => ListPage::meta($page),
            ],
        ]);
    }

    public function cancel(EnvelopeBatch $batch)
    {
        $this->authorizeBatch($batch);
        abort_unless($batch->isRunning(), 422, 'Este envio já terminou.');
        $count = $this->bulk->cancel($batch);

        return back()->with('success', $count ? ($count === 1 ? '1 envelope que faltava foi cancelado.' : "{$count} envelopes que faltavam foram cancelados.").' Os já enviados seguem; para pará-los, anule.' : 'Envio cancelado.');
    }

    /** Anula, pela fila, os envelopes do lote que ainda estão em curso (o motivo vai para cada um). */
    public function void(Request $request, EnvelopeBatch $batch)
    {
        $this->authorizeBatch($batch);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Informe o motivo da anulação.']);
        if ($batch->isRunning()) {
            $this->bulk->cancel($batch);
        }
        VoidEnvelopeBatch::dispatch($batch->id, $request->user()->id, $data['reason']);

        return back()->with('success', 'Os envelopes em curso deste envio estão sendo anulados. Atualize a página em alguns instantes.');
    }

    /** Relatório do lote em CSV (abre no Excel): linha, situação, pessoas, envelope e motivo. */
    public function report(EnvelopeBatch $batch): StreamedResponse
    {
        $this->authorizeBatch($batch);
        $people = fn (EnvelopeBatchRow $r) => collect($r->data['people'] ?? [])->map(fn ($p) => ($p['role'] ?? '').': '.($p['name'] ?? '').' <'.(($p['channel'] ?? 'email') === 'email' ? ($p['email'] ?? '') : Phone::format($p['phone'] ?? null)).'>')->implode(' | ');
        $rows = $batch->rows()->with('envelope')->get()
            ->map(fn (EnvelopeBatchRow $r) => [$r->line, EnvelopeBatchRow::STATUS_LABELS[$r->status] ?? $r->status, $people($r), $r->envelope_id ? strtoupper($r->envelope_id) : '', $r->envelope?->statusLabel() ?? '', $r->error ?? '']);

        return Csv::download('envio-em-massa-'.$batch->id.'-'.now(Dates::tz())->format('Ymd-His').'.csv', ['Linha', 'Situação', 'Pessoas', 'Envelope', 'Situação do envelope', 'Motivo'], $rows);
    }

    /** @return array<string, mixed> */
    protected function row(EnvelopeBatch $b): array
    {
        return [
            'id' => $b->id,
            'name' => $b->name,
            'status' => $b->status,
            'status_label' => $b->statusLabel(),
            'running' => $b->isRunning(),
            'total' => $b->total,
            'sent' => $b->sent,
            'failed' => $b->failed,
            'user' => $b->user?->name,
            'user_id' => $b->user_id,
            'user_avatar_url' => $b->user?->avatarUrl(),
            'created_at' => Presenter::date($b->created_at),
            'finished_at' => Presenter::date($b->finished_at),
        ];
    }
}
