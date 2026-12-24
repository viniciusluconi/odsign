<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SendOnce;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EnvelopeService;
use App\Services\Mobile\MobileEnvelopes;
use App\Services\Proofs\ProofPackage;
use App\Services\SendingCapabilities;
use App\Services\SendModes;
use App\Services\Storage\DocumentStorage;
use App\Support\DocumentUploads;
use App\Support\Downloads;
use App\Support\MobileApp;
use App\Support\NameSearch;
use App\Support\Phone;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Envelopes no app do celular: lista com busca e filtros, detalhes com o que a pessoa pode fazer, envio de um documento
 * (sem campos: forma de envio e de autenticação por signatário, como na tela Preparar), reenviar, anular, assinar agora
 * (o link da página de assinatura, como o "Assinar agora" do site), histórico e os arquivos.
 */
class EnvelopeController extends Controller
{
    public const PER_PAGE = 20;

    /** Arquivos para baixar ou compartilhar: o documento assinado (com a trilha), o original e o pacote com as provas. */
    public const FILES = ['signed', 'original', 'package'];

    public function __construct(protected EnvelopeService $service) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'filter' => ['bail', 'nullable', 'string', function (string $attribute, mixed $value, \Closure $fail) {
                if (! in_array($value, MobileEnvelopes::FILTERS, true) && MobileEnvelopes::folderId((string) $value) === null) {
                    $fail('Filtro inválido.');
                }
            }],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $page = MobileEnvelopes::filtered($request->user(), $data['filter'] ?? 'all', NameSearch::typed($request))->paginate((int) ($data['per_page'] ?? self::PER_PAGE));

        return response()->json([
            'data' => collect($page->items())->map(fn ($e) => Presenter::envelopeRow($e))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, Envelope $envelope): JsonResponse
    {
        $this->view($request->user(), $envelope);

        return response()->json(['data' => $this->present($request->user(), $envelope)]);
    }

    /**
     * Novo envelope pelo app (multipart): subject, message, files[], recipients[i][name|email|phone|channel|auth_method|
     * require_tax_id|sign_as[]|sign_as_label|type|routing_order], signing_order; send=true envia em seguida (se o envio falhar, nada fica salvo).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('send'), 403, 'O seu perfil não envia envelopes. Fale com o administrador da conta.');
        $types = AiReadingController::fileTypes($user);
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:10000'],
            'signing_order' => ['nullable', 'boolean'],
            'files' => ['required', 'array', 'min:1', 'max:'.SendingCapabilities::MAX_FILES],
            'files.*' => DocumentUploads::rules($types),
            'recipients' => ['required', 'array', 'min:1', 'max:50'],
            'recipients.*.name' => ['required', 'string', 'max:150'],
            'recipients.*.email' => ['nullable', 'email', 'max:190'],
            'recipients.*.phone' => ['nullable', 'string', 'max:30', Phone::rule()],
            'recipients.*.type' => ['nullable', Rule::in(['signer', 'cc', 'viewer'])],
            'recipients.*.channel' => ['nullable', Rule::in(array_keys(Recipient::CHANNELS))],
            'recipients.*.auth_method' => ['nullable', Rule::in(array_keys(Recipient::AUTH_METHODS))],
            // Várias formas por destinatário (como no site): no Aceite via WhatsApp, a assinatura pelo WhatsApp e o documento pessoal.
            'recipients.*.auth_methods' => ['nullable', 'array', 'max:6'],
            'recipients.*.auth_methods.*' => [Rule::in(array_keys(Recipient::AUTH_METHODS))],
            'recipients.*.require_tax_id' => ['nullable', 'boolean'],
            // Papel na assinatura (24/12/2026): o que a IA sugere ou a pessoa escolhe, como em Preparar.
            'recipients.*.sign_as' => ['nullable', 'array', 'max:'.Recipient::MAX_SIGN_AS],
            'recipients.*.sign_as.*' => ['string', Rule::in(array_keys(Recipient::SIGN_AS))],
            'recipients.*.sign_as_label' => ['nullable', 'string', 'max:60'],
            'recipients.*.routing_order' => ['nullable', 'integer', 'min:1', 'max:50'],
            'send' => ['nullable', 'boolean'],
            // Aceite via WhatsApp (16/12/2026, o item do menu): o envelope no modo WhatsApp, com um documento só.
            'mode' => ['nullable', Rule::in(SendModes::MODES)],
        ], DocumentUploads::messages($types), ['subject' => 'assunto', 'message' => 'mensagem', 'files' => 'documentos', 'recipients' => 'destinatários']);
        $errors = [];
        foreach ($data['recipients'] as $i => $r) {
            $channel = $r['channel'] ?? 'email';
            if ($channel === 'email' && blank($r['email'] ?? null)) {
                $errors["recipients.{$i}.email"] = "Informe o e-mail de {$r['name']} ou escolha o envio pelo WhatsApp ou SMS.";
            } elseif ($channel !== 'email' && blank($r['phone'] ?? null)) {
                $errors["recipients.{$i}.phone"] = "Informe o celular de {$r['name']} para o envio pelo ".Recipient::CHANNELS[$channel].'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $whatsapp = ($data['mode'] ?? null) === 'whatsapp';
        if ($whatsapp) {
            $state = app(SendModes::class)->availability($user, 'whatsapp');
            if (! $state['available']) {
                throw ValidationException::withMessages(['mode' => MobileApp::neutral('A assinatura pelo WhatsApp está indisponível: '.$state['reason'])]);
            }
            if (count($request->file('files', [])) > 1) {
                throw ValidationException::withMessages(['files' => 'A assinatura pelo WhatsApp aceita um documento só. Escolha um arquivo.']);
            }
        }

        $e = $this->service->createDraft($user);
        SendOnce::began($request, $e);
        if ($whatsapp) {
            $e->forceFill(['sign_mode' => 'whatsapp'])->save();
        }
        try {
            $e->update(['subject' => $data['subject'], 'message' => $data['message'] ?? null]);
            foreach ($request->file('files') as $file) {
                $this->service->addDocument($e, $file);
            }
            $this->service->syncRecipients($e, collect($data['recipients'])->map(function ($r, $i) {
                $type = $r['type'] ?? 'signer';

                return [
                    'type' => $type,
                    'name' => $r['name'],
                    'email' => $r['email'] ?? null,
                    'phone' => $r['phone'] ?? null,
                    'routing_order' => $r['routing_order'] ?? $i + 1,
                    'channel' => $r['channel'] ?? 'email',
                    'whatsapp_auth' => false,
                    'sms_auth' => false,
                ] + (in_array($type, Recipient::SIGNER_TYPES, true) ? [
                    'auth_methods' => array_values(array_unique($r['auth_methods'] ?? [$r['auth_method'] ?? 'link'])),
                    'require_tax_id' => (bool) ($r['require_tax_id'] ?? false),
                    'sign_as' => $r['sign_as'] ?? [],
                    'sign_as_label' => $r['sign_as_label'] ?? null,
                ] : []);
            })->all(), (bool) ($data['signing_order'] ?? false));
            if ($request->boolean('send', true)) {
                $this->service->send($e->fresh());
            }
        } catch (\Throwable $ex) {
            // O app não recebeu o envelope: nada de rascunho pela metade nem arquivos no disco.
            $this->service->discardDraft($e);
            throw $ex instanceof ValidationException ? self::neutral($ex) : $ex;
        }

        return response()->json(['data' => $this->present($user, $e->fresh())], 201);
    }

    public function send(Request $request, Envelope $envelope): JsonResponse
    {
        $this->manage($request->user(), $envelope);
        abort_unless($request->user()->can('send'), 403, 'O seu perfil não envia envelopes. Fale com o administrador da conta.');
        $this->guard(fn () => $this->service->send($envelope));

        return response()->json(['data' => $this->present($request->user(), $envelope->fresh())]);
    }

    public function resend(Request $request, Envelope $envelope): JsonResponse
    {
        $this->manage($request->user(), $envelope);
        ['sent' => $sent, 'held' => $held] = $this->guard(fn () => $this->service->resend($envelope));
        // Ninguém recebeu ainda (o canal está parado): os apps só mostram a frase do servidor quando a resposta não é um sucesso.
        if ($held && ! $sent) {
            throw ValidationException::withMessages(['envelope' => $held]);
        }

        return response()->json(['message' => $held ?? 'Reenviado para quem ainda não assinou.', 'data' => $this->present($request->user(), $envelope->fresh())]);
    }

    public function void(Request $request, Envelope $envelope): JsonResponse
    {
        $this->manage($request->user(), $envelope);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], [], ['reason' => 'motivo']);
        $this->guard(fn () => $this->service->void($envelope, $data['reason']));

        return response()->json(['data' => $this->present($request->user(), $envelope->fresh())]);
    }

    /** Assinar agora: o link para compartilhar de quem está logado (Recipient::shareToken; o do convite continua valendo). */
    public function sign(Request $request, Envelope $envelope): JsonResponse
    {
        $recipient = $this->pendingFor($request->user(), $envelope);
        abort_unless($recipient, 404, 'Não há assinatura sua aguardando neste envelope.');

        return response()->json(['data' => ['url' => route('signing.show', $recipient->shareToken())]]);
    }

    public function audit(Request $request, Envelope $envelope): JsonResponse
    {
        $this->manage($request->user(), $envelope);

        return response()->json(['data' => $envelope->loadMissing('auditEvents.recipient')->auditEvents->map(fn ($a) => Presenter::audit($a))->values()]);
    }

    /** O documento enviado (PDF), para ver no app. */
    public function document(Request $request, Envelope $envelope, Document $document, DocumentStorage $storage): Response
    {
        $this->view($request->user(), $envelope);
        abort_unless($document->envelope_id === $envelope->id, 404, 'Documento não encontrado.');

        return response($storage->get($document->pdf_path), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.addslashes($document->name).'"',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    /** Arquivos da conclusão: o assinado (os bytes do SHA-256), o original e o pacote .zip com as provas. */
    public function file(Request $request, Envelope $envelope, string $kind, ProofPackage $package): Response
    {
        $this->view($request->user(), $envelope);
        abort_unless(in_array($kind, self::FILES, true), 404, 'Tipo de arquivo inválido.');
        if ($kind !== 'original') {
            abort_unless((bool) $envelope->final_document_path, 404, 'O documento ainda não foi concluído.');
        }
        $file = match ($kind) {
            'package' => $package->zip($envelope),
            'signed' => $package->signed($envelope),
            default => $package->original($envelope),
        };
        abort_unless($file, 404, 'Arquivo indisponível.');
        app(AuditLogger::class)->log($envelope, 'downloaded', $request->user()->name.' transferiu o documento ('.$kind.')');

        return response($file['content'], 200, ['Content-Type' => $file['type'], 'Content-Disposition' => Downloads::disposition($file['name']), 'Cache-Control' => 'private, no-store']);
    }

    // ---------------------------------------------------------------- regras

    protected function view(User $user, Envelope $envelope): void
    {
        abort_if($envelope->is_template, 404, 'Envelope não encontrado.');
        abort_unless($envelope->visibleTo($user), 403, 'Você não tem acesso a este envelope.');
    }

    protected function manage(User $user, Envelope $envelope): void
    {
        $this->view($user, $envelope);
        abort_unless(self::canManage($user, $envelope), 403, 'Só o remetente e os administradores da conta gerenciam este envelope.');
    }

    protected static function canManage(User $user, Envelope $envelope): bool
    {
        return $envelope->sender_id === $user->id || $user->isAdmin();
    }

    protected function pendingFor(User $user, Envelope $envelope): ?Recipient
    {
        if (! in_array($envelope->status, ['sent', 'delivered'], true)) {
            return null;
        }

        return $envelope->recipients()->where('email', $user->email)->whereIn('status', ['sent', 'delivered'])
            ->where('routing_order', $envelope->current_routing_order)->first();
    }

    /** @return array<string, mixed> o envelope como o site mostra, mais o que a pessoa pode fazer nele */
    protected function present(User $user, Envelope $envelope): array
    {
        $data = Presenter::envelope($envelope);
        unset($data['fields']);
        // O endereço do site exige a sessão do navegador: o app baixa pela própria rota.
        $data['documents'] = collect($data['documents'])->map(fn ($d) => array_merge($d, ['url' => null]))->values();
        $manage = self::canManage($user, $envelope);
        $inProgress = $envelope->isInProgress();
        $data['permissions'] = [
            'manage' => $manage,
            'send' => $manage && $envelope->isDraft() && $user->can('send'),
            'resend' => $manage && in_array($envelope->status, ['sent', 'delivered'], true),
            'void' => $manage && $inProgress,
            'sign' => $this->pendingFor($user, $envelope) !== null,
            'audit' => $manage,
        ];
        $data['files'] = $envelope->final_document_path ? self::FILES : ['original'];

        return $data;
    }

    /** Erros do serviço sem a chamada para contratar (MobileApp::neutral). */
    protected function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            throw self::neutral($e);
        }
    }

    protected static function neutral(ValidationException $e): ValidationException
    {
        return ValidationException::withMessages(collect($e->errors())->map(fn ($messages) => array_map([MobileApp::class, 'neutral'], (array) $messages))->all());
    }
}
