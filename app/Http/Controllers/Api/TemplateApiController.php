<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Services\EnvelopeService;
use App\Services\Notifier;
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
     * continuam como estão no modelo. As variáveis preenchem os campos
     * em branco (ver `TemplateVariables`); não há substituição de texto
     * dentro do PDF.
     *
     * Os papéis enviados são validados ANTES da cópia (ver `matchRoles()`):
     * depois do `duplicate()` já é tarde — a cópia commitou, os documentos
     * foram copiados e `template_use_count` subiu.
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

        // Papéis antes da cópia: papel ausente, desconhecido ou a mais devolve 422 sem criar rascunho e sem
        // tocar em `template_use_count` (a correção do B2 da revisão do PR #2).
        $this->matchRoles($template, $data['recipients'] ?? []);

        $envelope = $this->service->duplicate($template, $request->user(), fromTemplate: true);
        try {
            if (array_key_exists('subject', $data) && $data['subject'] !== null) {
                $envelope->update(['subject' => $data['subject']]);
            }
            if (array_key_exists('message', $data) && $data['message'] !== null) {
                $envelope->update(['message' => $data['message']]);
            }

            $filled = $this->applyRecipients($envelope, $data['recipients'] ?? []);
            app(TemplateVariables::class)->apply($envelope, $data['variables'] ?? [], array_filter(array_map(fn (array $item) => $item['variables'] ?? [], $filled)));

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
     * Casa cada destinatário do pedido com um papel do modelo, pelo nome do papel e, entre papéis de mesmo nome (duas
     * testemunhas), na ordem do modelo. Papel ausente, desconhecido ou a mais devolve 422. Chamar ANTES de `duplicate()`:
     * depois da cópia o contador de usos já subiu e o rascunho já existe.
     *
     * @return array<int|string, int> posição no pedido => posição no modelo (a mesma na cópia dele)
     */
    protected function matchRoles(Envelope $template, array $supplied): array
    {
        $template->loadMissing('recipients');
        $positions = [];
        foreach ($template->recipients->values() as $position => $recipient) {
            $key = TemplateVariables::normalize((string) $recipient->roleLabel());
            if ($key !== '') {
                $positions[$key][] = $position;
            }
        }
        $roles = $template->recipients->map(fn (Recipient $r) => $r->roleLabel())->filter()->implode(', ');

        $match = $used = [];
        foreach ($supplied as $i => $item) {
            $role = TemplateVariables::normalize((string) ($item['role_name'] ?? ''));
            $nth = $used[$role] ?? 0;
            $message = match (true) {
                $role === '' => 'Informe o papel (role_name) do destinatário, igual ao do modelo.',
                ! isset($positions[$role]) => 'Papel "'.$item['role_name'].'" não existe neste modelo. Papéis do modelo: '.($roles ?: 'nenhum — complete os destinatários no app').'.',
                ! isset($positions[$role][$nth]) => 'Papel "'.$item['role_name'].'" informado mais vezes do que existe no modelo ('.count($positions[$role]).').',
                default => null,
            };
            if ($message) {
                throw ValidationException::withMessages(["recipients.{$i}.role_name" => $message]);
            }
            $match[$i] = $positions[$role][$nth];
            $used[$role] = $nth + 1;
        }

        return $match;
    }

    /**
     * Combina os destinatários enviados com os do modelo. O envio parcial não apaga ninguém: a lista completa, na ordem do
     * modelo, vai para `syncRecipients`, e o papel não enviado fica como está (inclusive nome e contato já preenchidos).
     *
     * @return array<int, array<string, mixed>> o que veio no pedido, por id do destinatário criado
     */
    protected function applyRecipients(Envelope $envelope, array $supplied): array
    {
        $recipients = $envelope->loadMissing('recipients')->recipients->values();
        $byRecipient = [];
        foreach ($this->matchRoles($envelope, $supplied) as $i => $position) {
            $byRecipient[$recipients[$position]->id] = $supplied[$i];
        }
        if (! $byRecipient) {
            return [];
        }

        $items = $recipients->map(fn (Recipient $r) => ['id' => $r->id, 'role_name' => $r->role_name]
            + (isset($byRecipient[$r->id]) ? $this->merge($r, $byRecipient[$r->id]) : ['type' => $r->type, 'name' => $r->name, 'email' => $r->email, 'routing_order' => $r->routing_order]));
        $this->service->syncRecipients($envelope, $items->all(), signingOrder: $envelope->signing_order_enabled);

        return $byRecipient;
    }

    /**
     * O destinatário do modelo com o que veio no pedido. O contato é sempre o do pedido: o do modelo é de quem ocupava o
     * papel antes, e só completa o que falta quando o e-mail ou o celular é o mesmo. A forma de envio do modelo vale quando
     * há o celular para ela; sem ele, é o e-mail.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function merge(Recipient $r, array $item): array
    {
        $phone = Phone::normalize($item['phone'] ?? null);
        $same = Notifier::sameEmail($item['email'] ?? null, $r->email) || ($phone !== null && $phone === $r->phone);
        $merged = [
            'type' => $item['type'] ?? $r->type,
            'name' => $item['name'] ?? $r->name,
            'email' => $item['email'] ?? ($same ? $r->email : null),
            'channel' => $item['channel'] ?? ($phone || ($same && $r->phone) ? ($r->getAttributes()['channel'] ?? 'email') : 'email'),
            'routing_order' => $item['routing_order'] ?? $r->routing_order,
        ];
        if ($phone) {
            $merged += ['phone' => $item['phone'], 'whatsapp_auth' => $item['whatsapp_auth'] ?? $r->whatsapp_auth, 'sms_auth' => $item['sms_auth'] ?? $r->sms_auth];
        }
        if (! $same) {
            $merged += ['phone' => null, 'contact_id' => null];
        }
        foreach (['auth_method', 'auth_methods', 'require_tax_id', 'sign_as', 'sign_as_label', 'initials'] as $key) {
            if (array_key_exists($key, $item)) {
                $merged[$key] = $item[$key];
            }
        }
        // Documentos pedidos a quem assina só com a funcionalidade do plano, como na criação de envelope.
        if (isset($item['attachment_requests']) && feature('signer_attachments')) {
            $merged['attachment_requests'] = $item['attachment_requests'];
        }

        return $merged;
    }
}
