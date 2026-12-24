<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\NeedsAccount;
use App\Models\ActivityLog;
use App\Models\Contact;
use App\Models\Envelope;
use App\Models\EnvelopeBatch;
use App\Models\Folder;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\RecipientAttachment;
use App\Services\Ai\AiReadings;
use App\Services\AuditLogger;
use App\Services\ContactBook;
use App\Services\DraftVersion;
use App\Services\EnvelopeService;
use App\Services\Identity\IdDocumentService;
use App\Services\Pdf\PdfFont;
use App\Services\Proofs\ProofManager;
use App\Services\Proofs\ProofPackage;
use App\Services\SendModes;
use App\Services\SignerAttachments;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use App\Support\DocumentUploads;
use App\Support\Downloads;
use App\Support\EnvelopeCsv;
use App\Support\ListPage;
use App\Support\NameSearch;
use App\Support\Phone;
use App\Support\PlanLocked;
use App\Support\Presenter;
use App\Support\ShortLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EnvelopeController extends Controller implements HasMiddleware
{
    use NeedsAccount;

    public function __construct(protected EnvelopeService $service) {}

    protected function authorizeManage(Envelope $e): void
    {
        $u = auth()->user();
        abort_unless($u->isAdmin() || $e->sender_id === $u->id, 403, 'Você não tem permissão para alterar este envelope.');
    }

    /** Ver, copiar e baixar: só quem enxerga o envelope na listagem (o id na URL não basta). */
    protected function authorizeView(Envelope $e): void
    {
        abort_unless($e->visibleTo(auth()->user()), 403, 'Você não tem acesso a este envelope.');
    }

    /** Superadmin usando o "acessar como" (a sessão guarda quem acessa; auth()->user() é a pessoa acessada). */
    protected function impersonating(): bool
    {
        return session()->has('impersonator_id');
    }

    protected function query(Request $request): Builder
    {
        $u = $request->user();
        $folder = $request->input('folder', 'all');
        $q = Envelope::envelopes()->with(['recipients', 'sender']);

        // Visibilidade: o próprio usuário vê o que enviou e o que recebeu; admin/visualizador podem ver toda a conta.
        $scope = $request->input('sender', self::defaultSender($u, $folder));
        if ($scope === 'me' || ! in_array($u->role, ['admin', 'viewer'], true) && ! $u->is_superadmin) {
            $q->ownOrReceived($u);
        }

        match ($folder) {
            'drafts' => $q->where('status', 'created'),
            'inprogress' => $q->whereIn('status', Envelope::IN_PROGRESS),
            'completed' => $q->where('status', 'completed'),
            'action' => $q->whereIn('status', ['sent', 'delivered'])->whereHas('recipients', fn ($r) => $r->where('email', $u->email)->whereIn('status', ['sent', 'delivered'])->whereColumn('recipients.routing_order', 'envelopes.current_routing_order')),
            'expiring' => $q->whereIn('status', ['sent', 'delivered'])->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(7)),
            default => str_starts_with($folder, 'f') && ctype_digit(substr($folder, 1)) ? $q->where('folder_id', (int) substr($folder, 1)) : null,
        };

        // Envelopes de um envio em massa (Envios em massa › Ver envelopes).
        if ($batch = (int) $request->input('lote')) {
            $q->where('batch_id', $batch);
        }
        if (($s = NameSearch::typed($request)) !== '') {
            $q->matching($s);
        }
        // Categoria escolhida em Preparar (filtro da lista e coluna do CSV).
        if ($category = trim((string) $request->input('category'))) {
            $q->where('category', $category);
        }
        if ($statuses = array_filter(Arr::flatten((array) $request->input('status', [])))) {
            $map = ['inprogress' => Envelope::IN_PROGRESS];
            $q->whereIn('status', collect($statuses)->flatMap(fn ($s) => $map[$s] ?? [$s])->all());
        }
        $date = $request->input('date', self::defaultDate($request));
        $from = match ($date) {
            '24h' => now()->subDay(), '7d' => now()->subDays(7), '15d' => now()->subDays(15), '30d' => now()->subDays(30),
            '6m' => now()->subMonths(6), '12m' => now()->subMonths(12), default => null,
        };
        if ($date === 'custom') {
            $request->validate([
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            ]);
            // O último dia inteiro entra no intervalo, inclusive as horas que já são do dia seguinte em UTC.
            $q->where('updated_at', '>=', $request->date('from', '!Y-m-d', Dates::tz())->utc())
                ->where('updated_at', '<', $request->date('to', '!Y-m-d', Dates::tz())->addDay()->utc());
        } elseif ($from) {
            $q->where('updated_at', '>=', $from);
        }

        $sort = in_array($request->input('sort'), ['subject', 'status', 'updated_at', 'created_at'], true) ? $request->input('sort') : 'updated_at';
        $dir = $request->input('dir') === 'asc' ? 'asc' : 'desc';

        // O id desempata: sem ele, o PostgreSQL repete e pula envelopes entre as páginas quando vários têm a mesma alteração.
        return $q->orderBy($sort, $dir)->orderBy('id', $dir);
    }

    /**
     * Período padrão da lista: os últimos 6 meses; com texto na busca, qualquer data (procurar um contrato antigo pela
     * lista não achava nada fora dos 6 meses, e a busca do cabeçalho já procurava em tudo).
     */
    protected static function defaultDate(Request $request): string
    {
        return NameSearch::typed($request) !== '' ? 'all' : '6m';
    }

    /** Remetente padrão: quem só envia vê o que é seu; os rascunhos, de cada um (o contador do menu conta os seus). */
    protected static function defaultSender($user, string $folder): string
    {
        return $user->role === 'sender' || $folder === 'drafts' ? 'me' : 'all';
    }

    /** Todo filtro da lista é um texto só, menos a situação: uma lista no lugar dele, num endereço montado à mão, é ignorada. */
    protected static function onlyTextFilters(Request $request): void
    {
        $request->query->replace(array_filter($request->query->all(), fn ($value, $key) => $key === 'status' || is_scalar($value), ARRAY_FILTER_USE_BOTH));
    }

    public function index(Request $request): Response|RedirectResponse
    {
        self::onlyTextFilters($request);
        // Pasta que não existe mais (excluída) ou não é sua: volta para Todos os envelopes.
        $folder = (string) $request->input('folder', 'all');
        if (str_starts_with($folder, 'f') && ctype_digit(substr($folder, 1)) && ! Folder::whereKey((int) substr($folder, 1))->where('user_id', $request->user()->id)->exists()) {
            return redirect()->route('envelopes.index');
        }
        $perPage = in_array((int) $request->input('per_page'), [5, 10, 25, 50], true) ? (int) $request->input('per_page') : 25;
        $page = ListPage::of($this->query($request), $perPage);
        $u = $request->user();

        return Inertia::render('Envelopes/Index', [
            'envelopes' => [
                'data' => collect($page->items())->map(fn (Envelope $e) => Presenter::envelopeRow($e) + Presenter::waiting($e))->values(),
                'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $perPage, 'from' => $page->firstItem(), 'to' => $page->lastItem()],
            ],
            'filters' => [
                'folder' => $request->input('folder', 'all'),
                'q' => NameSearch::typed($request),
                'status' => Arr::flatten((array) $request->input('status', [])),
                'date' => $request->input('date', self::defaultDate($request)),
                'from' => $request->input('date') === 'custom' ? $request->input('from') : null,
                'to' => $request->input('date') === 'custom' ? $request->input('to') : null,
                'sender' => $request->input('sender', self::defaultSender($u, $folder)),
                'sort' => $request->input('sort', 'updated_at'),
                'dir' => $request->input('dir', 'desc'),
                'per_page' => $perPage,
                'lote' => ($batch = (int) $request->input('lote')) ? $batch : null,
                'category' => $request->input('category') ?: null,
            ],
            // Categorias já usadas nos envelopes que a pessoa vê (o filtro só aparece com alguma).
            'categories' => Envelope::envelopes()->visibleFor($u)->whereNotNull('category')->where('category', '!=', '')->distinct()->orderBy('category')->limit(50)->pluck('category'),
            // Nome do envio em massa filtrado (chip "Envio em massa" na lista), para quem pode abri-lo.
            'batch' => ($batch = (int) $request->input('lote')) ? EnvelopeBatch::query()->visibleFor($u)->whereKey($batch)->value('name') : null,
            'folders' => Folder::where('user_id', $u->id)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        self::onlyTextFilters($request);

        return EnvelopeCsv::download($this->query($request));
    }

    public function store(Request $request)
    {
        // Arquivos soltos no Início: o envelope já nasce com eles (o assunto vem do nome do primeiro, como em Preparar).
        $files = $request->file('files', []);
        if ($files) {
            DocumentUploads::validate($request);
        }
        // Contatos › Enviar documento: o contato da agenda da conta entra como primeiro destinatário.
        $request->validate(['contact_id' => ['nullable', 'integer']]);
        $contact = $request->filled('contact_id') ? Contact::query()->where('account_id', $request->user()->account_id)->find($request->integer('contact_id')) : null;
        // Modo de assinatura (12/12/2026): o envio padrão dos botões Enviar documento ou o Aceite via WhatsApp do menu
        // lateral (mode=whatsapp), só com a forma disponível na conta e com um documento.
        $request->validate(['mode' => ['nullable', 'string', Rule::in(SendModes::MODES)]]);
        $mode = $request->input('mode');
        if ($mode) {
            $modes = app(SendModes::class);
            $state = $modes->availability($request->user(), $mode);
            if (! $state['available']) {
                return back()->with('error', 'A assinatura pelo WhatsApp está indisponível: '.$state['reason']);
            }
            if ($mode === 'whatsapp' && count($files) > 1) {
                return back()->with('error', 'A assinatura pelo WhatsApp aceita um documento só. Escolha um arquivo.');
            }
        }
        $envelope = $this->service->createDraft($request->user(), contact: $contact);
        if ($mode === 'whatsapp') {
            $envelope->forceFill(['sign_mode' => 'whatsapp'])->save();
        }
        // Conversão do Word que falhou, PDF que não se lê (ValidationException de addDocument) ou armazenamento fora do ar: os
        // outros arquivos entram, e a pessoa segue para o rascunho, que já existe, com o erro de cada um que ficou de fora.
        $failed = [];
        foreach ($files as $file) {
            try {
                $this->service->addDocument($envelope, $file);
            } catch (ValidationException|DocumentStorageException $e) {
                $reason = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
                $failed[] = count($files) > 1 ? $file->getClientOriginalName().': '.$reason : $reason;
            }
        }
        $error = implode(' ', $failed) ?: null;
        // Preparar abre perguntando se a IA pode preencher quem assina (AiReadings::offer).
        if (count($files) > count($failed)) {
            app(AiReadings::class)->offer($envelope, $request->user());
        }
        // O Início envia um arquivo por requisição: o primeiro cria o envelope aqui e os demais vão por documents.store.
        if ($request->wantsJson()) {
            return response()->json(['id' => $envelope->id, 'url' => route('envelopes.prepare', $envelope), 'error' => $error], 201);
        }
        if ($error) {
            return redirect()->route('envelopes.prepare', $envelope)->with('error', $error);
        }

        // Com `ai` no pedido, o envelope nasce com o arquivo e Preparar já abre lendo. A leitura que não começa (IA
        // desligada, leituras do mês acabadas) nunca impede o envio: Preparar abre como sempre, com o motivo.
        if ($request->boolean('ai') && $files) {
            try {
                app(AiReadings::class)->start($envelope, $request->user());
            } catch (ValidationException $e) {
                return redirect()->route('envelopes.prepare', $envelope)->with('error', collect($e->errors())->flatten()->first());
            }
        }

        return redirect()->route('envelopes.prepare', $envelope);
    }

    /** Preencher com IA, na pergunta de Preparar: começa a leitura do documento pela IA. */
    public function aiStart(Request $request, Envelope $envelope, AiReadings $ai): JsonResponse
    {
        $this->authorizeManage($envelope);

        return response()->json(['ai' => $ai->start($envelope, $request->user())]);
    }

    /** A leitura em curso ou a última, que Preparar consulta a cada 1,5 s enquanto a IA lê. */
    public function aiStatus(Envelope $envelope, AiReadings $ai): JsonResponse
    {
        $this->authorizeManage($envelope);

        return response()->json(['ai' => $ai->present($envelope)]);
    }

    /** "Preencher manualmente" (na pergunta ou durante a leitura) ou as sugestões já aplicadas: a leitura sai do envelope (nada do que a IA leu fica). */
    public function aiDiscard(Envelope $envelope): JsonResponse
    {
        $this->authorizeManage($envelope);
        if ($envelope->isDraft()) {
            $envelope->forceFill(['ai_extraction' => null])->save();
        }

        return response()->json(['ai' => null]);
    }

    public function show(Envelope $envelope): Response
    {
        $this->authorizeView($envelope);
        $envelope->load(['auditEvents.recipient', 'documents', 'recipients.identityDocuments', 'recipients.attachments', 'sender']);
        $u = auth()->user();
        // Assinar: só com o envelope em curso (anulado, expirado, recusado ou em correção, o destinatário segue "Enviado").
        $myRecipient = in_array($envelope->status, ['sent', 'delivered'], true)
            ? $envelope->recipients->first(fn (Recipient $r) => $r->email === $u->email && in_array($r->status, ['sent', 'delivered'], true) && $r->routing_order === $envelope->current_routing_order)
            : null;

        $manage = $u->isAdmin() || $envelope->sender_id === $u->id;
        $presented = Presenter::envelope($envelope);
        // Fotos do documento pessoal: só quem gerencia o envelope (remetente ou administrador da conta) vê que existem, e
        // nunca no "acessar como" do Superadmin (ver identityDocument).
        $photos = $manage && ! $this->impersonating();
        $presented['recipients'] = collect($presented['recipients'])->map(function (array $row) use ($envelope, $photos) {
            $r = $envelope->recipients->firstWhere('id', $row['id']);

            $requests = $r ? collect(SignerAttachments::requests($r))->pluck('name', 'id') : collect();

            return $row + ['identity_documents' => $photos && $r ? $r->identityDocuments->map(fn (IdentityDocument $d) => [
                'id' => $d->id,
                'side' => $d->side,
                'side_label' => $d->sideLabel(),
                'type_label' => $d->declaredLabel(),
                'sha256' => $d->sha256,
                'captured_at' => Presenter::date($d->created_at),
                'url' => route('envelopes.identity', [$envelope->id, $d->id]),
            ])->values()->all() : [],
                // Documentos enviados por quem assina: mesma regra das fotos (quem gerencia, fora do "acessar como").
                'attachments' => $photos && $r ? $r->attachments->map(fn (RecipientAttachment $a) => [
                    'id' => $a->id,
                    'request' => $requests[$a->request_id] ?? 'Documento',
                    'name' => $a->name,
                    'mime' => $a->mime,
                    'size' => $a->size,
                    'sha256' => $a->sha256,
                    'uploaded_at' => Presenter::date($a->created_at),
                    'url' => route('envelopes.attachments.show', [$envelope->id, $a->id]),
                ])->values()->all() : []];
        })->all();

        return Inertia::render('Envelopes/Show', [
            'envelope' => $presented,
            'audit' => $envelope->auditEvents->map(fn ($a) => Presenter::audit($a) + ['envelope_status_label' => Envelope::STATUS_LABELS[$a->envelope_status] ?? null])->values(),
            'can' => [
                'manage' => $manage,
                'sign_now' => (bool) $myRecipient,
                // Desistir da correção: enquanto nada foi mudado (EnvelopeService::canCancelCorrection).
                'cancel_correction' => $manage && $this->service->canCancelCorrection($envelope),
                // Lembrar e copiar o link de quem falta (só quem gerencia e fora do "acessar como", que é só leitura).
                'remind' => $manage && ! $this->impersonating() && in_array($envelope->status, ['sent', 'delivered'], true),
            ],
            'waiting' => Presenter::waiting($envelope),
            'templatesEnabled' => feature('templates'),
        ]);
    }

    /**
     * Assinar agora: o destinatário atual é o próprio usuário logado — gera link de sessão. Só com o envelope em curso,
     * como no app do iPhone: anulado ou expirado, o link já foi revogado e não volta a ser emitido; em correção, ninguém
     * assina até as correções saírem.
     */
    public function signNow(Envelope $envelope)
    {
        $u = auth()->user();
        $r = in_array($envelope->status, ['sent', 'delivered'], true)
            ? $envelope->recipients()->where('email', $u->email)->whereIn('status', ['sent', 'delivered'])
                ->where('routing_order', $envelope->current_routing_order)->first()
            : null;
        if (! $r) {
            return back()->with('error', $envelope->status === 'correct'
                ? 'O envelope está em correção: ninguém assina até as correções serem enviadas.'
                : 'Não há assinatura sua aguardando neste envelope.');
        }

        // O link para compartilhar (o mesmo do "Copiar link"): o do convite, no e-mail, continua abrindo.
        return redirect()->route('signing.show', $r->shareToken());
    }

    public function prepare(Envelope $envelope, DraftVersion $versions): Response|SymfonyResponse
    {
        $this->authorizeManage($envelope);
        if (! $envelope->isEditable()) {
            return Inertia::location(route('envelopes.show', $envelope));
        }
        // A versão antes dos dados: se outra aba grava enquanto esta tela é montada, a versão fica velha e o salvamento é
        // recusado. Ao contrário, os dados velhos sairiam com a versão nova e apagariam o que a outra guardou.
        $version = $envelope->is_template || ! $envelope->isDraft() ? null : $versions->of($envelope->refresh());

        return Inertia::render('Envelopes/Prepare', [
            'envelope' => $this->withContacts($envelope, Presenter::envelope($envelope)),
            'accessCodeEnabled' => feature('access_code'),
            // Formas de autenticação: link pessoal e assinatura na tela sempre; token por SMS/WhatsApp e documento pessoal quando prontos.
            'authMethods' => collect($this->service->authOptions($envelope->account))->map(fn ($o, $key) => ['label' => Recipient::AUTH_METHODS[$key]] + $o)->all(),
            // WhatsApp da plataforma: o que está disponível para este remetente e a cota do plano da conta.
            'whatsapp' => app(WhatsAppService::class)->senderOptions($envelope->account),
            // SMS da plataforma (SMS Mais): idem, com a cota de SMS do plano.
            'sms' => app(SmsService::class)->senderOptions($envelope->account),
            'remindersEnabled' => feature('reminders'),
            // Teto de lembretes automáticos de cada vez na ordem (recomeça na vez seguinte e nas correções enviadas).
            'reminderMax' => (int) $envelope->reminder_max,
            'docxEnabled' => feature('docx_conversion'),
            // Letras que a fonte do documento assinado desenha: o nome com emoji ou de outro alfabeto recebe um aviso.
            'pdfLetters' => PdfFont::pattern(),
            // Papéis ("assinar como"), documentos pedidos a quem assina e a correção com assinaturas (documentos travados).
            'signAsOptions' => collect(Recipient::SIGN_AS)->map(fn ($o, $key) => ['value' => $key, 'label' => $o['label'], 'kind' => $o['kind']])->values(),
            'attachmentsEnabled' => feature('signer_attachments'),
            'attachmentSuggestions' => SignerAttachments::SUGGESTIONS,
            'documentsLocked' => $envelope->status === 'correct' && $this->service->hasSignatures($envelope),
            // Envelopes que ainda dá para enviar neste mês (null = sem limite; a correção não conta de novo): o aviso
            // aparece só quando faltam poucos.
            'remaining' => $envelope->is_template || $envelope->status === 'correct' ? null : $this->service->remainingThisMonth($envelope->account),
            // Preencher com IA: se aparece, se dá para ler agora (e o motivo), e a pergunta sem resposta, a leitura em curso ou a última.
            'ai' => $envelope->is_template || ! $envelope->isDraft() ? null : app(AiReadings::class)->state(auth()->user()) + ['extraction' => app(AiReadings::class)->present($envelope)],
            // Rascunho guardado sozinho: a versão que esta tela tem e o sinal de que ela veio do servidor agora, e não do histórico.
            'draft' => $version === null ? null : ['version' => $version, 'opened' => Str::random(12)],
            'categories' => ['Contrato de prestação de serviços', 'Contrato de trabalho', 'Acordo de confidencialidade (NDA)', 'Contrato de compra e venda', 'Locação', 'Procuração', 'Termo de adesão', 'Outro'],
        ]);
    }

    /**
     * Agenda de contatos em Preparar (fora do Presenter, que também serve a API): o contato de cada destinatário (o
     * escolhido, guardado com o rascunho, ou, no envelope, o de mesmo nome que o envio usaria), com o nome do
     * destinatário e o e-mail e o celular do contato (a tela desfaz a ligação quando um deles muda), e a opção "Adicionar
     * aos contatos" (nula: sem decisão).
     */
    protected function withContacts(Envelope $envelope, array $presented): array
    {
        $on = feature('contacts');
        $saved = $on ? Contact::query()->where('account_id', $envelope->account_id)->whereIn('id', $envelope->recipients->pluck('contact_id')->filter())->get()->keyBy('id') : collect();
        $book = app(ContactBook::class);
        $byId = $envelope->recipients->keyBy('id');
        $presented['recipients'] = collect($presented['recipients'])->map(function (array $r) use ($byId, $saved, $on, $book, $envelope) {
            $recipient = $byId->get($r['id']);
            $contact = $recipient?->contact_id ? $saved->get($recipient->contact_id) : null;
            if (! $contact && $on && ! $envelope->is_template && $recipient && filled($recipient->name) && ! $recipient->isDone()) {
                $contact = $book->match($envelope->account_id, $recipient->name, $recipient->email, $recipient->phone);
            }

            return $r + [
                'contact_id' => $contact?->id,
                'contact_name' => $contact ? $recipient->name : null,
                'contact_email' => $contact ? Contact::normalizedEmail($contact->email) : null,
                'contact_phone' => $contact?->phone,
                'save_contact' => $recipient?->save_contact,
                'phone_draft' => $recipient?->phone_draft,
            ];
        })->values()->all();

        return $presented;
    }

    public function update(Request $request, Envelope $envelope, DraftVersion $versions)
    {
        $this->authorizeManage($envelope);
        $send = $request->boolean('send') && ! $envelope->is_template;
        if ($send) {
            abort_unless($request->user()->can('send'), 403, 'Você não tem permissão para enviar envelopes.');
        }
        // Fechar guarda o rascunho com o contato pela metade; a conferência fica para o envio. A correção muda um envelope já
        // enviado, e cada mudança entra na trilha: nela, só dados completos.
        $unfinished = $request->boolean('close') && $envelope->status !== 'correct';
        $data = $request->validate($this->draftRules($unfinished));
        if (! $envelope->isEditable()) {
            return back()->with('error', 'Envelope enviado não pode ser alterado.');
        }
        if (array_key_exists('recipients', $data)) {
            $data['recipients'] = $this->allowedRecipients($envelope, $data['recipients']);
        }
        // Envio da correção que o servidor recusa (forma de autenticação indisponível, celular faltando): nada fica gravado,
        // para a trilha não contar mudanças que ninguém recebeu nem repeti-las na nova tentativa.
        try {
            DB::transaction(function () use ($envelope, $data, $send) {
                $send && $this->service->assertCorrectionLimit($envelope);
                // Correção: assunto, mensagem, prazo e lembretes alterados entram na trilha (os destinatários, no syncRecipients).
                $this->service->logEnvelopeCorrection($envelope, collect($data)->except('recipients')->all());
                if (array_key_exists('recipients', $data)) {
                    $this->service->syncRecipients($envelope, $data['recipients'], (bool) ($data['signing_order_enabled'] ?? $envelope->signing_order_enabled));
                }
                $envelope->update(collect($data)->except('recipients')->all());
                if ($send && $envelope->status === 'correct' && $errors = $this->service->sendErrors($envelope->fresh())) {
                    throw ValidationException::withMessages(['envelope' => $errors]);
                }
            });
        } catch (ValidationException $e) {
            return back()->withErrors(['envelope' => collect($e->errors())->flatten()->unique()->implode(' ')]);
        }
        // Se o envio não der certo, a mesma aba continua guardando sozinha a partir daqui.
        if ($envelope->isDraft() && ! $envelope->is_template && $request->filled('tab')) {
            $versions->saved($envelope, $request->validate(DraftVersion::RULES));
        }

        // "Enviar para assinatura" (no topo de Preparar): salva e envia na mesma ação, sem a etapa de campos.
        if ($send) {
            $corrected = $envelope->status === 'correct';
            try {
                $this->service->send($envelope->fresh());
            } catch (ValidationException $e) {
                return back()->withErrors(['envelope' => collect($e->errors())->flatten()->unique()->implode(' ')]);
            }
            // Agenda de contatos: liga cada destinatário ao contato (o escolhido ou o de mesmo nome) e, com "Adicionar aos
            // contatos", cadastra quem ainda não está. Só depois do envio, que já conferiu nomes, e-mails e celulares.
            app(ContactBook::class)->remember($envelope->fresh(), $request->user());
            // Quem envia e também assina na primeira vez (Sou o único signatário, Incluir-me): segue direto para assinar.
            $sent = $envelope->fresh();
            $mine = $corrected ? null : $sent->recipients()->where('email', $request->user()->email)->whereIn('status', ['sent', 'delivered'])
                ->where('routing_order', $sent->current_routing_order)->first();
            if ($mine) {
                return redirect()->route('signing.show', $mine->shareToken())->with('success', 'Envelope enviado. Agora é a sua vez de assinar.');
            }

            return redirect()->route('envelopes.index', ['sender' => 'me'])->with('success', $corrected ? 'Correções enviadas aos destinatários.' : 'Envelope enviado para assinatura.');
        }
        // Fechar uma correção guarda o que foi mudado e volta para o envelope (ninguém assina até as correções saírem).
        if ($request->boolean('close') && $envelope->status === 'correct') {
            return redirect()->route('envelopes.show', $envelope)->with('success', 'Correção salva. Os destinatários só voltam a assinar depois de você enviar as correções.');
        }
        // Fechar sem ter feito nada (nenhum documento, destinatário ou assunto): o rascunho vazio some, sem "Rascunho salvo".
        if ($request->boolean('close') && $this->isBlank($envelope->fresh())) {
            $template = $envelope->is_template;
            $this->service->discardDraft($envelope);

            return redirect()->route($template ? 'templates.index' : 'envelopes.index');
        }
        if ($request->boolean('close') || ($request->boolean('send') && $envelope->is_template)) {
            return redirect()->route($envelope->is_template ? 'templates.index' : 'envelopes.index', $envelope->is_template ? [] : ['folder' => 'drafts'])
                ->with('success', $envelope->is_template ? 'Modelo salvo.' : 'Rascunho salvo.');
        }

        return back();
    }

    /**
     * Regras do que Preparar manda. Com $unfinished (guardar o rascunho), o contato pode estar pela metade.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function draftRules(bool $unfinished): array
    {
        return [
            'subject' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:10000'],
            'template_name' => ['nullable', 'string', 'max:150'],
            'template_description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', 'string', 'max:100'],
            'signing_order_enabled' => ['boolean'],
            'reminder_enabled' => ['boolean'],
            'reminder_delay_days' => ['integer', 'min:1', 'max:60'],
            'reminder_frequency_days' => ['integer', 'min:1', 'max:60'],
            'expire_enabled' => ['boolean'],
            'expire_after_days' => ['integer', 'min:1', 'max:365'],
            'expire_warn_days' => ['integer', 'min:0', 'max:60'],
            'allow_reassign' => ['boolean'],
            'recipients' => ['array', 'max:50'],
            'recipients.*.id' => ['nullable', 'integer'],
            'recipients.*.type' => ['required', Rule::in(array_keys(Recipient::TYPES))],
            'recipients.*.name' => ['nullable', 'string', 'max:150'],
            'recipients.*.email' => ['nullable', $unfinished ? 'string' : 'email', 'max:190'],
            'recipients.*.role_name' => ['nullable', 'string', 'max:100'],
            'recipients.*.routing_order' => ['nullable', 'integer', 'min:1', 'max:50'],
            'recipients.*.access_code' => ['nullable', 'string', 'max:50'],
            'recipients.*.phone' => ['nullable', 'string', 'max:30', ...($unfinished ? [] : [Phone::rule()])],
            'recipients.*.whatsapp_auth' => ['nullable', 'boolean'],
            'recipients.*.sms_auth' => ['nullable', 'boolean'],
            'recipients.*.channel' => ['nullable', Rule::in(array_keys(Recipient::CHANNELS))],
            'recipients.*.auth_method' => ['nullable', Rule::in(array_keys(Recipient::AUTH_METHODS))],
            // Várias formas de autenticação (28/11/2026): a lista; a combinação passa por Recipient::normalizeAuth.
            'recipients.*.auth_methods' => ['nullable', 'array', 'max:'.count(Recipient::AUTH_METHODS)],
            'recipients.*.auth_methods.*' => ['string', Rule::in(array_keys(Recipient::AUTH_METHODS))],
            'recipients.*.require_tax_id' => ['nullable', 'boolean'],
            'recipients.*.contact_id' => ['nullable', 'integer'],
            'recipients.*.save_contact' => ['nullable', 'boolean'],
            // Papéis ("assinar como"), rubrica de todas as páginas e documentos pedidos a quem assina.
            'recipients.*.sign_as' => ['nullable', 'array', 'max:'.Recipient::MAX_SIGN_AS],
            'recipients.*.sign_as.*' => ['string', Rule::in(array_keys(Recipient::SIGN_AS))],
            'recipients.*.sign_as_label' => ['nullable', 'string', 'max:60'],
            'recipients.*.initials' => ['nullable', 'boolean'],
            'recipients.*.attachment_requests' => ['nullable', 'array', 'max:'.SignerAttachments::MAX_REQUESTS],
            'recipients.*.attachment_requests.*.id' => ['nullable', 'string', 'max:20'],
            'recipients.*.attachment_requests.*.name' => ['nullable', 'string', 'max:80'],
            'recipients.*.attachment_requests.*.help' => ['nullable', 'string', 'max:200'],
            'recipients.*.attachment_requests.*.required' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Destinatários sem o que a conta não tem.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function allowedRecipients(Envelope $envelope, array $items): array
    {
        // Sem a funcionalidade não se define nem troca código; remover um já existente (vindo de modelo/cópia ou
        // de antes de mudar de plano) continua permitido, para o remetente não ficar com uma exigência que não vê.
        if (! feature('access_code')) {
            foreach ($items as &$r) {
                if (! array_key_exists('access_code', $r) || $r['access_code'] !== null) {
                    unset($r['access_code']);
                }
            }
            unset($r);
        }
        // Documentos pedidos, com a mesma regra: sem a funcionalidade não se pede documento novo nem se muda um pedido;
        // manter ou tirar os que já estavam (vindos de modelo/cópia ou de antes de mudar de plano) continua permitido.
        if (! feature('signer_attachments')) {
            $current = $envelope->recipients()->get()->keyBy('id');
            foreach ($items as &$r) {
                if (! array_key_exists('attachment_requests', $r)) {
                    continue;
                }
                $before = ($prev = $current->get((int) ($r['id'] ?? 0))) ? collect(SignerAttachments::requests($prev))->keyBy('id') : collect();
                $r['attachment_requests'] = collect($r['attachment_requests'] ?? [])
                    ->map(fn ($a) => is_array($a) && is_string($a['id'] ?? null) ? $before->get($a['id']) : null)
                    ->filter()->unique('id')->values()->all();
            }
            unset($r);
        }

        return $items;
    }

    /**
     * Preparar guarda o rascunho sozinho, com o que estiver pela metade e sem conferir nada (a conferência é do envio), e só o
     * rascunho: a correção de um envelope enviado e o modelo mudam só quando a pessoa manda (DraftVersion diz se outra aba já
     * guardou outra coisa).
     */
    public function autosave(Request $request, Envelope $envelope, DraftVersion $versions): JsonResponse
    {
        $this->authorizeManage($envelope);
        $from = $request->validate(DraftVersion::RULES);
        $input = $request->except(array_keys(DraftVersion::RULES));
        // O que ainda não vale (um prazo em branco, por exemplo) fica como estava, e o resto entra.
        $rules = ['recipients.*.type' => ['nullable', Rule::in(array_keys(Recipient::TYPES))]] + $this->draftRules(true);
        Arr::forget($input, array_keys(Validator::make($input, $rules)->errors()->messages()));
        $data = Validator::make($input, $rules)->validate();
        if (array_key_exists('recipients', $data)) {
            $data['recipients'] = $this->allowedRecipients($envelope, $data['recipients']);
        }

        return DB::transaction(function () use ($envelope, $data, $from, $versions) {
            if ($envelope->is_template || $envelope->lockStatus() !== 'created') {
                return response()->json(['message' => 'Este envelope não é mais um rascunho'], 409);
            }
            if (! $versions->accepts($envelope->refresh(), $from)) {
                return response()->json(['message' => 'Este rascunho mudou em outra aba'], 409);
            }
            $ids = array_key_exists('recipients', $data)
                ? $this->service->syncRecipients($envelope, $data['recipients'], (bool) ($data['signing_order_enabled'] ?? $envelope->signing_order_enabled)) : null;
            $envelope->update(Arr::except($data, 'recipients'));

            return response()->json(['version' => $versions->saved($envelope, $from), 'ids' => $ids]);
        });
    }

    /**
     * A etapa "Adicionar campos" saiu do fluxo: a assinatura vai para a trilha de assinaturas anexada ao documento.
     * Links antigos para a tela de campos voltam para Preparar.
     */
    public function editor(Envelope $envelope)
    {
        $this->authorizeManage($envelope);

        return redirect()->route($envelope->isEditable() ? 'envelopes.prepare' : 'envelopes.show', $envelope);
    }

    public function send(Envelope $envelope)
    {
        $this->authorizeManage($envelope);
        abort_if($envelope->is_template, 422);

        return $this->act(function () use ($envelope) {
            $this->service->send($envelope);

            return redirect()->route('envelopes.index', ['sender' => 'me'])->with('success', 'Envelope enviado.');
        });
    }

    public function resend(Envelope $envelope)
    {
        $this->authorizeManage($envelope);

        return $this->act(function () use ($envelope) {
            $held = $this->service->resend($envelope)['held'];

            return back()->with('success', $held ?? "\"{$envelope->subject}\" foi reenviado aos destinatários.");
        });
    }

    /** Ação do envelope sem campo na tela: o motivo da recusa sai no aviso do canto. */
    protected function act(callable $action): RedirectResponse
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->with('error', collect($e->errors())->flatten()->first());
        }
    }

    public function void(Request $request, Envelope $envelope)
    {
        $this->authorizeManage($envelope);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Informe o motivo da anulação.']);

        return $this->act(function () use ($envelope, $data) {
            $this->service->void($envelope, $data['reason']);

            return back()->with('success', "\"{$envelope->subject}\" foi anulado.");
        });
    }

    /** Rascunho que ninguém mexeu: sem documento, sem destinatário preenchido e sem assunto ou nome de modelo. */
    protected function isBlank(Envelope $envelope): bool
    {
        return $envelope->isDraft() && ! $envelope->sent_at && ! $envelope->documents()->exists()
            && blank($envelope->subject) && ($envelope->is_template ? in_array($envelope->template_name, [null, '', 'Modelo sem título'], true) : true)
            && ! $envelope->recipients()->get()->contains(fn (Recipient $r) => filled($r->name) || filled($r->email) || filled($r->phone));
    }

    /** Lembrar uma pessoa agora (página do envelope). */
    public function remind(Envelope $envelope, Recipient $recipient)
    {
        $this->authorizeManage($envelope);
        abort_if($this->impersonating(), 403, 'O acesso como cliente é só para consulta.');
        abort_unless($recipient->envelope_id === $envelope->id, 404);

        return $this->act(function () use ($envelope, $recipient) {
            $held = $this->service->remind($envelope, $recipient);

            return back()->with('success', $held ?? "Lembrete enviado a {$recipient->name}.");
        });
    }

    /**
     * Link de assinatura de quem falta, para quem envia mandar pelo próprio WhatsApp ou e-mail: sempre o mesmo enquanto
     * valer (Recipient::shareToken), sem trocar o link do convite. Fica na trilha.
     */
    public function shareLink(Envelope $envelope, Recipient $recipient, AuditLogger $audit)
    {
        $this->authorizeManage($envelope);
        abort_if($this->impersonating(), 403, 'O acesso como cliente é só para consulta.');
        abort_unless($recipient->envelope_id === $envelope->id, 404);
        if (! in_array($envelope->status, ['sent', 'delivered'], true) || ! $recipient->needsAction() || $recipient->isDone() || ! in_array($recipient->status, ['sent', 'delivered'], true)) {
            throw ValidationException::withMessages(['envelope' => 'O link só fica disponível para quem está aguardando para assinar.']);
        }
        $token = $recipient->shareToken();
        $audit->log($envelope, 'link_shared', (auth()->user()?->name ?? 'O remetente')." copiou o link de assinatura de {$recipient->name}", $recipient);

        return response()->json(['url' => ShortLink::signing($token), 'expires_at' => Presenter::date($recipient->share_token_expires_at)]);
    }

    /** Desistir da correção, enquanto nada foi mudado: o envelope volta a ficar em curso, com os mesmos links. */
    public function cancelCorrection(Envelope $envelope)
    {
        $this->authorizeManage($envelope);

        return $this->act(function () use ($envelope) {
            $this->service->cancelCorrection($envelope);

            return redirect()->route('envelopes.show', $envelope)->with('success', 'Correção cancelada. Os destinatários podem assinar de novo.');
        });
    }

    /** Mover um envelope para uma pasta (ou tirar dela), pelo menu da linha, sem depender das ações em lote. */
    public function move(Request $request, Envelope $envelope)
    {
        $u = $request->user();
        abort_unless($u->account_id && ($u->isAdmin() || $envelope->sender_id === $u->id), 403, 'Você não tem permissão para mover este envelope.');
        $data = $request->validate(['folder_id' => ['nullable', 'integer']]);
        $folderId = $data['folder_id'] ?? null;
        if ($folderId) {
            throw_unless(feature('folders'), new PlanLocked($u, 'folders'));
            if (! Folder::whereKey($folderId)->where('user_id', $u->id)->exists()) {
                return back()->with('error', 'A pasta escolhida não existe mais. Atualize a página e tente de novo.');
            }
        }
        $envelope->update(['folder_id' => $folderId]);

        return back()->with('success', $folderId ? 'Envelope movido para a pasta.' : 'Envelope tirado da pasta.');
    }

    public function correct(Envelope $envelope)
    {
        $this->authorizeManage($envelope);

        return $this->act(function () use ($envelope) {
            $this->service->correct($envelope);

            return redirect()->route('envelopes.prepare', $envelope)->with('success', 'Faça as correções e envie novamente.');
        });
    }

    public function duplicate(Envelope $envelope)
    {
        $this->authorizeView($envelope);
        // Um modelo também não vira envelope por aqui sem Modelos no plano.
        throw_if($envelope->is_template && ! feature('templates'), new PlanLocked(auth()->user(), 'templates'));
        $copy = $this->service->duplicate($envelope, auth()->user());

        return redirect()->route('envelopes.prepare', $copy)->with('success', 'Cópia criada como rascunho.');
    }

    public function saveAsTemplate(Envelope $envelope)
    {
        $this->authorizeView($envelope);
        $tpl = $this->service->duplicate($envelope, auth()->user(), asTemplate: true);

        return redirect()->route('envelopes.prepare', $tpl)->with('success', 'Modelo criado a partir do envelope.');
    }

    public function destroy(Envelope $envelope)
    {
        $this->authorizeManage($envelope);

        return $this->act(function () use ($envelope) {
            $this->service->destroy($envelope);
            // Excluído a partir das próprias páginas (preparar, campos, detalhes), "voltar" cairia num 404: vai para a lista.
            $previous = parse_url(url()->previous(), PHP_URL_PATH) ?: '';
            $fromOwnPage = preg_match('#/envelopes/'.preg_quote((string) $envelope->getRouteKey(), '#').'(/|$)#', $previous) === 1;
            $redirect = $fromOwnPage ? redirect()->route($envelope->is_template ? 'templates.index' : 'envelopes.index') : back();

            return $redirect->with('success', $envelope->is_template ? 'Modelo excluído.' : 'Envelope excluído.');
        });
    }

    /**
     * Ações em lote nos envelopes selecionados (funcionalidade `bulk_actions`): excluir (de vez) e mover para uma pasta (ou tirar da pasta). Mesma regra de `authorizeManage`: quem não é administrador só altera o que enviou;
     * os demais selecionados são ignorados.
     */
    public function bulk(Request $request)
    {
        $u = $request->user();
        $data = $request->validate([
            'action' => ['required', Rule::in(['delete', 'move'])],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['string', 'uuid'],
            'folder_id' => ['nullable', 'integer'],
        ]);
        $folderId = $data['action'] === 'move' && ! empty($data['folder_id']) ? (int) $data['folder_id'] : null;
        if ($folderId) {
            // Pôr numa pasta é das Pastas (a tela só mostra "Mover para pasta" com elas); tirar da pasta segue permitido.
            throw_unless(feature('folders'), new PlanLocked($u, 'folders'));
            // Pasta excluída, de outra pessoa ou inexistente: nada muda (antes, os envelopes saíam da pasta em que estavam).
            if (! Folder::whereKey($folderId)->where('user_id', $u->id)->exists()) {
                return back()->with('error', 'A pasta escolhida não existe mais. Atualize a página e tente de novo.');
            }
        }
        $q = Envelope::envelopes()->whereIn('id', $data['ids']);
        if (! $u->isAdmin()) {
            $q->where('sender_id', $u->id);
        }
        $done = [];
        $skipped = 0;
        foreach ($q->get() as $e) {
            try {
                match ($data['action']) {
                    'delete' => $this->service->destroy($e),
                    'move' => $e->update(['folder_id' => $folderId]),
                };
                $done[] = $e->id;
            } catch (ValidationException) {
                $skipped++;
            }
        }
        // Nada alterado (só envelopes de colegas, ou já alterados em outra aba): erro, e não o sucesso com zero.
        if (! $done && ! $skipped) {
            return back()->with('error', 'Nenhum envelope foi alterado: só quem enviou o envelope ou um administrador da conta pode alterá-lo. Atualize a página e confira.');
        }
        $verb = $data['action'] === 'delete' ? 'excluído' : 'movido';
        $msg = match (count($done)) {
            0 => "Nenhum envelope {$verb}.",
            1 => "1 envelope {$verb}.",
            default => count($done)." envelopes {$verb}s.",
        };
        if ($skipped) {
            $msg .= $skipped === 1 ? ' 1 em curso não foi alterado (anule antes).' : " {$skipped} em curso não foram alterados (anule antes).";
        }

        return back()->with($done ? 'success' : 'error', $msg);
    }

    /**
     * Downloads do envelope. Os três da tela: signed (documento assinado = documento + trilha), original e package
     * (trilha completa em ZIP). final, certificate, timestamp e combined continuam para a API e links antigos.
     */
    public function download(Envelope $envelope, string $kind, DocumentStorage $storage)
    {
        abort_unless(in_array($kind, ['signed', 'final', 'certificate', 'combined', 'original', 'timestamp', 'package'], true), 404);
        $this->authorizeView($envelope);
        $envelope->load('proofs');
        $package = app(ProofPackage::class);

        if ($kind === 'original' || ! $envelope->final_document_path) {
            abort_if(in_array($kind, ['timestamp', 'package'], true), 404);
            $file = $package->original($envelope);
            abort_unless($file, 404);
        } elseif ($kind === 'package') {
            $file = $package->zip($envelope);
        } elseif ($kind === 'signed' || $kind === 'combined') {
            $file = $kind === 'combined' ? $package->combined($envelope) : $package->signed($envelope);
            abort_unless($file, 404);
        } else {
            $file = $package->file($envelope, $kind);
            abort_unless($file, 404, $kind === 'timestamp' ? 'O carimbo do tempo ainda não foi emitido.' : 'O comprovante ainda não está disponível.');
        }
        // No "acessar como", quem baixou foi a equipe: fica em Atividades, e a trilha não diz que foi o cliente.
        $this->impersonating()
            ? ActivityLog::record('envelope_downloaded', $envelope, ['arquivo' => $kind])
            : app(AuditLogger::class)->log($envelope, 'downloaded', auth()->user()->name.' transferiu o documento ('.$kind.')');

        return response($file['content'], 200, ['Content-Type' => $file['type'], 'Content-Disposition' => Downloads::disposition($file['name'])]);
    }

    /**
     * Foto do documento pessoal de um signatário (cifrada no armazenamento): só para o remetente ou administrador. No
     * "acessar como" do Superadmin, não: a visualização entraria na trilha do envelope em nome da pessoa acessada.
     */
    public function identityDocument(Envelope $envelope, IdentityDocument $identityDocument, IdDocumentService $docs)
    {
        $this->authorizeManage($envelope);
        abort_if($this->impersonating(), 403, 'As fotos do documento pessoal não podem ser vistas no "acessar como": a visualização ficaria registrada na trilha do envelope em nome de quem foi acessado.');
        abort_unless($identityDocument->envelope_id === $envelope->id, 404);
        $identityDocument->loadMissing('recipient');
        // Lida antes de registrar: com o armazenamento fora do ar (503) a trilha não ganha uma visualização que não houve.
        $photo = $docs->read($identityDocument);
        $what = match ($identityDocument->side) {
            'back' => 'o verso do documento pessoal',
            'selfie' => 'a selfie com o documento pessoal',
            default => 'a frente do documento pessoal',
        };
        app(AuditLogger::class)->log($envelope, 'identity_document_viewed', auth()->user()->name." visualizou {$what} de ".$identityDocument->recipient?->name);

        return response($photo, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="'.($identityDocument->side === 'selfie' ? 'selfie-com-documento' : 'documento-'.$identityDocument->side).'.jpg"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Documento enviado por quem assina (cifrado no armazenamento): só para o remetente ou administrador, e nunca no
     * "acessar como" do Superadmin. Cada abertura vai para a trilha do envelope.
     */
    public function attachment(Request $request, Envelope $envelope, RecipientAttachment $attachment, SignerAttachments $attachments)
    {
        $this->authorizeManage($envelope);
        abort_if($this->impersonating(), 403, 'Os documentos enviados por quem assina não podem ser vistos no "acessar como": a visualização ficaria registrada na trilha do envelope em nome de quem foi acessado.');
        abort_unless($attachment->envelope_id === $envelope->id, 404);
        $attachment->loadMissing('recipient');
        // Lido antes de registrar: com o armazenamento fora do ar (503) a trilha não ganha uma abertura que não houve.
        $content = $attachments->read($attachment);
        $item = collect(SignerAttachments::requests($attachment->recipient))->firstWhere('id', $attachment->request_id);
        $download = $request->boolean('baixar');
        app(AuditLogger::class)->log($envelope, 'attachment_viewed', auth()->user()->name.($download ? ' baixou' : ' abriu').' o documento “'.($item['name'] ?? 'Documento').'” ('.$attachment->name.') enviado por '.$attachment->recipient?->name);
        // O nome vem de quem assina (acentos, "%"): vai em UTF-8 no filename*, com um nome só em ASCII como reserva.
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\"%]+/u', ' ', (string) $attachment->name)) ?: 'documento';
        $fallback = trim((string) preg_replace('/[^\x20-\x7E]+|[\/\\\\"%]+/', '', Str::ascii($name))) ?: 'documento';

        return response($content, 200, [
            'Content-Type' => $attachment->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($download ? 'attachment' : 'inline', $name, $fallback),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Reprocessar uma prova (carimbo ou selo) que falhou ou ficou pendente. */
    public function retryProof(Envelope $envelope, string $kind)
    {
        abort_unless(in_array($kind, ['timestamp', 'seal'], true), 404);
        $this->authorizeManage($envelope);
        $proof = $envelope->proofs()->where('kind', $kind)->firstOrFail();
        if (! app(ProofManager::class)->retry($proof)) {
            return back()->with('error', 'Esta prova já foi emitida e é preservada como está.');
        }

        return back()->with('success', ($kind === 'timestamp' ? 'Carimbo do tempo' : 'Selo eletrônico').' enviado para reprocessamento.');
    }
}
