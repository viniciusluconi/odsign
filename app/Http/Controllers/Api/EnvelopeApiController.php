<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Services\AuditLogger;
use App\Services\EnvelopeService;
use App\Services\Proofs\ProofPackage;
use App\Services\SignerAttachments;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Support\Downloads;
use App\Support\Phone;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** API REST própria — contrato documentado em docs/openapi.yaml. */
class EnvelopeApiController extends Controller
{
    /** Tipos aceitos em GET /envelopes/{id}/documents/{kind} (a referência da API lê esta lista). */
    public const DOCUMENT_KINDS = ['signed', 'original', 'package', 'final', 'certificate', 'timestamp', 'combined'];

    /** Formatos aceitos em POST /envelopes (doc e docx entram com a funcionalidade docx_conversion). */
    public const FILE_TYPES = ['pdf', 'jpg', 'jpeg', 'png'];

    public function __construct(protected EnvelopeService $service) {}

    protected function own(Envelope $e): void
    {
        abort_if($e->is_template, 404, 'Envelope não encontrado.');
        abort_unless($e->sender_id === auth()->id() || auth()->user()->isAdmin(), 403, 'Este token não tem acesso a este envelope: só o remetente e os administradores da conta o gerenciam.');
    }

    public function index(Request $request)
    {
        $request->validate(['from_date' => ['nullable', 'date']]);
        $q = Envelope::envelopes()->with(['recipients', 'sender'])->orderByDesc('updated_at');
        if (! $request->user()->isAdmin()) {
            $q->where('sender_id', $request->user()->id);
        }
        if ($s = $request->input('status')) {
            $q->whereIn('status', explode(',', $s));
        }
        if ($from = $request->input('from_date')) {
            $q->where('updated_at', '>=', $from);
        }
        $page = $q->paginate(min(100, max(1, (int) $request->input('per_page', 25))));

        return response()->json([
            'data' => collect($page->items())->map(fn ($e) => Presenter::envelopeRow($e)),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Envelope $envelope)
    {
        $this->own($envelope);

        return response()->json(['data' => Presenter::envelope($envelope)]);
    }

    /**
     * Cria um envelope (multipart): files[], subject (opcional: sem ele, o nome do primeiro documento sem a extensão, como
     * na tela Preparar), message, recipients[i][name|email|type|routing_order|phone|channel|auth_method|require_tax_id|whatsapp_auth|sms_auth],
     * fields[i][recipient_index|document_index|type|page|x|y|width|height|required]; send=true envia em seguida.
     * auth_method (link|signature|email|sms|whatsapp|document|selfie), ou auth_methods[] com várias (link só sozinho, um código
     * por pessoa): assinatura na trilha de assinaturas, sem campos; sem eles, cada
     * signatário precisa de um campo de assinatura (como antes). require_tax_id=1: o signatário digita o CPF ou o CNPJ
     * antes de assinar (sem ele, não é perguntado; na tela Preparar a opção vem marcada). sign_as[] (códigos de
     * Recipient::SIGN_AS; "other" com sign_as_label): papel na assinatura; initials=1: rubricar todas as páginas;
     * attachment_requests[j][name|help|required]: documentos pedidos a quem assina. Quem recebe pelo WhatsApp ou SMS
     * (channel=whatsapp|sms) dispensa o e-mail e precisa do phone; os demais, o e-mail (a forma de envio padrão).
     */
    public function store(Request $request)
    {
        abort_unless($request->user()->can('send'), 403, 'O usuário dono deste token não pode enviar envelopes (perfil sem envio ou envio não incluído no plano).');
        // DOC e DOCX só com a conversão no plano (a mesma regra da tela e do app), conferidos pelo conteúdo e pelo nome.
        $types = feature('docx_conversion', $request->user()) ? [...self::FILE_TYPES, 'doc', 'docx'] : self::FILE_TYPES;
        $unsupported = 'Formato não suportado. Use: '.implode(', ', $types).'.';
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:10000'],
            'signing_order' => ['boolean'],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'max:25600', 'mimes:'.implode(',', $types), 'extensions:'.implode(',', $types)],
            'recipients' => ['required', 'array', 'min:1', 'max:50'],
            'recipients.*.name' => ['required', 'string', 'max:150'],
            // E-mail só para quem recebe por e-mail (o padrão): pelo WhatsApp ou SMS basta o celular, como na tela Preparar.
            // Mesmos limites da tela Preparar e do app (sem eles, um e-mail longo ou uma ordem fora do inteiro do banco
            // viravam erro 500 em vez da mensagem de validação).
            'recipients.*.email' => ['nullable', 'required_unless:recipients.*.channel,whatsapp,sms', 'email', 'max:190'],
            'recipients.*.type' => ['nullable', Rule::in(array_keys(Recipient::TYPES))],
            'recipients.*.routing_order' => ['nullable', 'integer', 'min:1', 'max:50'],
            'recipients.*.phone' => ['nullable', 'required_if:recipients.*.channel,whatsapp,sms', 'string', 'max:30', Phone::rule()],
            'recipients.*.whatsapp_auth' => ['nullable', 'boolean'],
            'recipients.*.sms_auth' => ['nullable', 'boolean'],
            'recipients.*.channel' => ['nullable', 'in:email,whatsapp,sms'],
            'recipients.*.auth_method' => ['nullable', Rule::in(array_keys(Recipient::AUTH_METHODS))],
            'recipients.*.auth_methods' => ['nullable', 'array', 'max:'.count(Recipient::AUTH_METHODS)],
            'recipients.*.auth_methods.*' => ['string', Rule::in(array_keys(Recipient::AUTH_METHODS))],
            'recipients.*.require_tax_id' => ['nullable', 'boolean'],
            'recipients.*.sign_as' => ['nullable', 'array', 'max:'.Recipient::MAX_SIGN_AS],
            'recipients.*.sign_as.*' => ['string', Rule::in(array_keys(Recipient::SIGN_AS))],
            'recipients.*.sign_as_label' => ['nullable', 'string', 'max:60'],
            'recipients.*.initials' => ['nullable', 'boolean'],
            'recipients.*.attachment_requests' => ['nullable', 'array', 'max:'.SignerAttachments::MAX_REQUESTS],
            'recipients.*.attachment_requests.*.name' => ['nullable', 'string', 'max:80'],
            'recipients.*.attachment_requests.*.help' => ['nullable', 'string', 'max:200'],
            'recipients.*.attachment_requests.*.required' => ['nullable', 'boolean'],
            'fields' => ['nullable', 'array'],
            'fields.*.recipient_index' => ['required', 'integer', 'min:0'],
            'fields.*.document_index' => ['nullable', 'integer', 'min:0'],
            'fields.*.type' => ['required', Rule::in(array_keys(Field::TYPES))],
            'fields.*.page' => ['required', 'integer', 'min:1'],
            'fields.*.x' => ['required', 'numeric', 'min:0'],
            'fields.*.y' => ['required', 'numeric', 'min:0'],
            'fields.*.width' => ['nullable', 'numeric', 'min:8'],
            'fields.*.height' => ['nullable', 'numeric', 'min:8'],
            'fields.*.required' => ['nullable', 'boolean'],
            'send' => ['boolean'],
        ], [
            'files.*.mimes' => $unsupported,
            'files.*.extensions' => $unsupported,
            'files.*.max' => 'Arquivo acima de 25 MB.',
            'recipients.*.email.required_unless' => 'Informe o e-mail do destinatário ou envie pelo WhatsApp ou SMS (channel=whatsapp ou sms, com phone).',
            'recipients.*.phone.required_if' => 'Informe o celular (phone) de quem recebe pelo WhatsApp ou SMS.',
        ]);

        $e = $this->service->createDraft($request->user());
        try {
            // Sem subject, o addDocument dá ao envelope o nome do primeiro documento, sem a extensão.
            $e->update(['subject' => $data['subject'] ?? null, 'message' => $data['message'] ?? null]);
            $docs = collect($request->file('files'))->map(fn ($f) => $this->service->addDocument($e, $f))->values();
            $this->service->syncRecipients($e, collect($data['recipients'])->map(fn ($r, $i) => ['type' => $r['type'] ?? 'signer', 'name' => $r['name'], 'email' => $r['email'] ?? null, 'routing_order' => $r['routing_order'] ?? $i + 1, 'phone' => $r['phone'] ?? null, 'whatsapp_auth' => (bool) ($r['whatsapp_auth'] ?? false), 'sms_auth' => (bool) ($r['sms_auth'] ?? false)]
                + (isset($r['channel']) ? ['channel' => $r['channel']] : []) + (isset($r['auth_methods']) ? ['auth_methods' => $r['auth_methods']] : (isset($r['auth_method']) ? ['auth_method' => $r['auth_method']] : [])) + (isset($r['require_tax_id']) ? ['require_tax_id' => $r['require_tax_id']] : [])
                // Papel na assinatura, rubrica e documentos pedidos (documentos só com a funcionalidade do plano).
                + (isset($r['sign_as']) ? ['sign_as' => $r['sign_as'], 'sign_as_label' => $r['sign_as_label'] ?? null] : []) + (isset($r['initials']) ? ['initials' => $r['initials']] : [])
                + (isset($r['attachment_requests']) && feature('signer_attachments') ? ['attachment_requests' => $r['attachment_requests']] : []))->all(), (bool) ($data['signing_order'] ?? false));
            $recipients = $e->recipients()->orderBy('id')->get()->values();
            $fields = collect($data['fields'] ?? [])->map(function ($f) use ($recipients, $docs) {
                $def = Field::TYPES[$f['type']];

                return [
                    'recipient_id' => $recipients[$f['recipient_index']]->id ?? 0,
                    'document_id' => $docs[$f['document_index'] ?? 0]->id ?? 0,
                    'type' => $f['type'], 'page' => $f['page'], 'x' => $f['x'], 'y' => $f['y'],
                    'width' => $f['width'] ?? $def['w'], 'height' => $f['height'] ?? $def['h'], 'required' => $f['required'] ?? true,
                ];
            })->all();
            $this->service->syncFields($e, $fields);
            if ($request->boolean('send')) {
                $this->service->send($e->fresh());
            }
        } catch (ValidationException|DocumentStorageException $ex) {
            // Armazenamento fora do ar (503) ou arquivo recusado (422, ex.: conversão do DOCX que falhou): o cliente não
            // recebe o id, então o rascunho pela metade não fica nos Rascunhos do usuário nem os arquivos já gravados no
            // disco. Já enviado (falha depois, na conclusão), fica.
            if ($e->fresh()?->isDraft()) {
                foreach ($e->documents()->get() as $doc) {
                    $this->service->removeDocument($e, $doc);
                }
                $e->delete();
            }

            throw $ex;
        }

        return response()->json(['data' => Presenter::envelope($e->fresh())], 201);
    }

    public function send(Request $request, Envelope $envelope)
    {
        $this->own($envelope);
        abort_unless($request->user()->can('send'), 403, 'O seu perfil não tem permissão para enviar envelopes.');
        $this->service->send($envelope);

        return response()->json(['data' => Presenter::envelope($envelope->fresh())]);
    }

    public function resend(Envelope $envelope)
    {
        $this->own($envelope);
        $this->service->resend($envelope);

        return response()->json(['message' => 'Reenviado.']);
    }

    public function void(Request $request, Envelope $envelope)
    {
        $this->own($envelope);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->service->void($envelope, $data['reason']);

        return response()->json(['data' => Presenter::envelope($envelope->fresh())]);
    }

    public function audit(Envelope $envelope)
    {
        $this->own($envelope);

        return response()->json(['data' => $envelope->loadMissing('auditEvents.recipient')->auditEvents->map(fn ($a) => Presenter::audit($a))]);
    }

    public function download(Envelope $envelope, string $kind, DocumentStorage $storage)
    {
        $this->own($envelope);
        abort_unless(in_array($kind, self::DOCUMENT_KINDS, true), 404, 'Tipo de documento inválido. Use '.implode(', ', self::DOCUMENT_KINDS).'.');
        abort_unless((bool) $envelope->final_document_path, 404, 'Documento ainda não concluído.');
        $package = app(ProofPackage::class);
        $file = match ($kind) {
            'package' => $package->zip($envelope),
            'combined' => $package->combined($envelope),
            'signed' => $package->signed($envelope),
            'original' => $package->original($envelope),
            default => $package->file($envelope, $kind),
        };
        abort_unless($file, 404, $kind === 'timestamp' ? 'Carimbo do tempo ainda não emitido.' : 'Documento ainda não concluído.');
        app(AuditLogger::class)->log($envelope, 'downloaded', auth()->user()->name.' transferiu o documento ('.$kind.')');

        return response($file['content'], 200, ['Content-Type' => $file['type'], 'Content-Disposition' => Downloads::disposition($file['name'])]);
    }
}
