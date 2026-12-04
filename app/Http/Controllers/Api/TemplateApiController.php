<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Services\EnvelopeService;
use App\Services\SignerAttachments;
use App\Services\Storage\DocumentStorageException;
use App\Services\TemplateVariables;
use App\Support\Phone;
use App\Support\Presenter;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modelos de envelope na API v1 (roadmap v3, P0.1): listar e detalhar modelos
 * da conta e criar um envelope a partir de um modelo, com destinatários por
 * papel (`role_name`) e variáveis mínimas.
 *
 * Escopos: leitura com `envelopes:read`, criação com `envelopes:write` (os
 * mesmos dos envelopes; não há escopo próprio de modelos).
 * Funcionalidade do plano: `templates` (desde o Team).
 */
class TemplateApiController extends Controller
{
    public function __construct(protected EnvelopeService $service) {}

    /**
     * Guarda de plano/conta comum aos três endpoints.
     */
    protected function requireTemplates(): void
    {
        abort_unless(auth()->user()->account_id, 403, 'Os modelos pertencem a uma conta.');
        abort_unless(feature('templates'), 403, 'Modelos não estão incluídos no plano da conta.');
    }

    /**
     * O modelo existe, é mesmo um modelo e é da conta do token (404 nos três casos).
     */
    protected function ownTemplate(Envelope $template): void
    {
        abort_unless($template->is_template && $template->account_id === auth()->user()->account_id, 404, 'Modelo não encontrado.');
    }

    public function index(Request $request)
    {
        $this->requireTemplates();

        $q = Envelope::templates()->with(['sender', 'recipients', 'documents'])->orderByDesc('updated_at');
        if ($s = trim((string) $request->input('q'))) {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->whereLike('template_name', $like)->orWhereLike('template_description', $like));
        }
        $page = $q->paginate(min(100, max(1, (int) $request->input('per_page', 25))));

        return response()->json([
            'data' => collect($page->items())->map(fn (Envelope $e) => Presenter::templateRow($e)),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Envelope $template)
    {
        $this->requireTemplates();
        $this->ownTemplate($template);

        return response()->json(['data' => Presenter::template($template->loadMissing(['sender', 'recipients', 'documents']))]);
    }

    /**
     * Cria um envelope a partir de um modelo (POST /templates/{template}/envelopes).
     *
     * O envelope nasce como cópia do modelo (`EnvelopeService::duplicate`):
     * documentos, destinatários e campos. Os destinatários enviados são
     * combinados com os do modelo por `role_name`; os papéis não enviados
     * ficam em branco, como no uso pelo app. As variáveis preenchem os campos
     * em branco (ver `TemplateVariables`); não há substituição de texto
     * dentro do PDF.
     *
     * Os papéis enviados são validados ANTES da cópia (ver
     * `validateSuppliedRoles()`): depois do `duplicate()` já é tarde — a cópia
     * commitou, os documentos foram copiados e `template_use_count` subiu.
     */
    public function storeEnvelope(Request $request, Envelope $template)
    {
        $this->requireTemplates();
        $this->ownTemplate($template);
        abort_unless($request->user()->can('send'), 403, 'O usuário dono deste token não pode enviar envelopes (perfil sem envio ou envio não incluído no plano).');
        if (! $template->documents()->exists()) {
            throw ValidationException::withMessages(['template' => 'Adicione um documento ao modelo para usá-lo.']);
        }

        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:10000'],
            'send' => ['nullable', 'boolean'],
            'recipients' => ['nullable', 'array', 'max:50'],
            'recipients.*.role_name' => ['nullable', 'string', 'max:150'],
            'recipients.*.name' => ['nullable', 'string', 'max:150'],
            // E-mail só para quem recebe por e-mail (o padrão): pelo WhatsApp ou SMS basta o celular, como na tela Preparar
            // e no POST /envelopes. O destinatário enviado precisa trazer o contato do canal; o papel não enviado mantém
            // os dados do modelo.
            'recipients.*.email' => ['nullable', 'required_unless:recipients.*.channel,whatsapp,sms', 'email', 'max:190'],
            'recipients.*.type' => ['nullable', Rule::in(array_keys(Recipient::TYPES))],
            'recipients.*.routing_order' => ['nullable', 'integer', 'min:1', 'max:50'],
            'recipients.*.phone' => ['nullable', 'required_if:recipients.*.channel,whatsapp,sms', 'string', 'max:30', Phone::rule()],
            'recipients.*.whatsapp_auth' => ['nullable', 'boolean'],
            'recipients.*.sms_auth' => ['nullable', 'boolean'],
            'recipients.*.channel' => ['nullable', Rule::in(array_keys(Recipient::CHANNELS))],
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
            'variables' => ['nullable', 'array'],
            'variables.*' => ['nullable', 'string', 'max:1000'],
            'recipients.*.variables' => ['nullable', 'array'],
            'recipients.*.variables.*' => ['nullable', 'string', 'max:1000'],
        ], [
            'recipients.*.email.required_unless' => 'Informe o e-mail do destinatário ou envie pelo WhatsApp ou SMS (channel=whatsapp ou sms, com phone).',
            'recipients.*.phone.required_if' => 'Informe o celular (phone) de quem recebe pelo WhatsApp ou SMS.',
        ]);

        // Papéis antes da cópia: papel ausente, desconhecido ou duplicado devolve 422 sem criar rascunho e sem
        // tocar em `template_use_count` (a correção do B2 da revisão do PR #2).
        $this->validateSuppliedRoles($template, $data['recipients'] ?? []);

        $envelope = $this->service->duplicate($template, $request->user(), fromTemplate: true);
        try {
            if (array_key_exists('subject', $data) && $data['subject'] !== null) {
                $envelope->update(['subject' => $data['subject']]);
            }
            if (array_key_exists('message', $data) && $data['message'] !== null) {
                $envelope->update(['message' => $data['message']]);
            }

            $this->applyRecipients($envelope, $data['recipients'] ?? []);

            $byRole = [];
            foreach ($data['recipients'] ?? [] as $item) {
                if (! empty($item['variables']) && ! empty($item['role_name'])) {
                    $byRole[TemplateVariables::normalize($item['role_name'])] = $item['variables'];
                }
            }
            app(TemplateVariables::class)->apply($envelope, $data['variables'] ?? [], $byRole);

            if ($request->boolean('send')) {
                $this->service->send($envelope->fresh());
            }
        } catch (ValidationException|DocumentStorageException $ex) {
            // Como no POST /envelopes: sem o id na resposta, o rascunho pela metade não fica nos Rascunhos do
            // usuário nem os arquivos já gravados no disco. O contador de usos não volta — a pré-validação acima
            // é o que impede o 422 de chegar aqui.
            $this->service->discardDraft($envelope);

            throw $ex;
        }

        return response()->json(['data' => Presenter::envelope($envelope->fresh())], 201);
    }

    /**
     * Valida os papéis enviados contra os papéis do modelo e devolve o mapa papel normalizado => destinatário
     * do modelo. Papel ausente, desconhecido ou duplicado devolve 422. Chamar ANTES de `duplicate()`: depois
     * da cópia o contador de usos já subiu e o rascunho já existe.
     *
     * @return array<string, Recipient>
     */
    protected function validateSuppliedRoles(Envelope $template, array $supplied): array
    {
        $template->loadMissing('recipients');
        $byRole = [];
        foreach ($template->recipients as $recipient) {
            if ($recipient->role_name) {
                $byRole[TemplateVariables::normalize($recipient->role_name)] = $recipient;
            }
        }
        $roles = $template->recipients->map(fn (Recipient $r) => $r->role_name)->filter()->values()->implode(', ');

        $seen = [];
        foreach ($supplied as $i => $item) {
            $role = isset($item['role_name']) ? TemplateVariables::normalize($item['role_name']) : null;
            if ($role === null || $role === '') {
                throw ValidationException::withMessages(["recipients.{$i}.role_name" => 'Informe o papel (role_name) do destinatário, igual ao do modelo.']);
            }
            if (! isset($byRole[$role])) {
                throw ValidationException::withMessages(["recipients.{$i}.role_name" => 'Papel "'.$item['role_name'].'" não existe neste modelo. Papéis do modelo: '.($roles ?: 'nenhum — complete os destinatários no app').'.']);
            }
            if (isset($seen[$role])) {
                throw ValidationException::withMessages(["recipients.{$i}.role_name" => 'Papel "'.$item['role_name'].'" informado mais de uma vez.']);
            }
            $seen[$role] = true;
        }

        return $byRole;
    }

    /**
     * Combina os destinatários enviados com os do modelo, por `role_name`.
     * Papéis do modelo não enviados ficam em branco (o envelope continua
     * rascunho e é completado no app). Os papéis já foram pré-validados em
     * `storeEnvelope()`; a checagem aqui é a segunda barreira (a cópia tem os
     * mesmos papéis do modelo). O envio parcial não apaga ninguém: a lista
     * completa vai para `syncRecipients`.
     */
    protected function applyRecipients(Envelope $envelope, array $supplied): void
    {
        $envelope->loadMissing('recipients');
        $byRole = $this->validateSuppliedRoles($envelope, $supplied);

        $items = [];
        $seen = [];
        foreach ($supplied as $item) {
            $role = TemplateVariables::normalize($item['role_name']);
            $seen[$role] = true;

            $tpl = $byRole[$role];
            $merged = [
                'id' => $tpl->id,
                'role_name' => $tpl->role_name,
                'type' => $item['type'] ?? $tpl->type,
                'name' => $item['name'] ?? $tpl->name,
                'email' => $item['email'] ?? $tpl->email,
                'routing_order' => $item['routing_order'] ?? $tpl->routing_order,
            ];
            foreach (['phone', 'channel', 'whatsapp_auth', 'sms_auth', 'auth_method', 'auth_methods', 'require_tax_id', 'sign_as', 'sign_as_label', 'initials'] as $key) {
                if (array_key_exists($key, $item)) {
                    $merged[$key] = $item[$key];
                }
            }
            // Documentos pedidos a quem assina só com a funcionalidade do plano, como na criação de envelope.
            if (isset($item['attachment_requests']) && feature('signer_attachments')) {
                $merged['attachment_requests'] = $item['attachment_requests'];
            }
            $items[] = $merged;
        }

        foreach ($envelope->recipients as $recipient) {
            $role = $recipient->role_name ? TemplateVariables::normalize($recipient->role_name) : null;
            if ($role === null || ! isset($seen[$role])) {
                // Papel não enviado: fica como está no modelo (inclusive nome e e-mail pré-preenchidos).
                $items[] = ['id' => $recipient->id, 'role_name' => $recipient->role_name, 'type' => $recipient->type, 'name' => $recipient->name, 'email' => $recipient->email, 'routing_order' => $recipient->routing_order];
            }
        }

        if ($items) {
            $this->service->syncRecipients($envelope, $items, signingOrder: $envelope->signing_order_enabled);
        }
    }
}
