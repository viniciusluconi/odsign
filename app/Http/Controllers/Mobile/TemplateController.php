<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Middleware\SendOnce;
use App\Models\Envelope;
use App\Models\Recipient;
use App\Support\NameSearch;
use App\Support\Phone;
use App\Support\Presenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modelos no app do celular (16/12/2026): a lista da conta com a busca, o modelo (documentos e os papéis de quem assina)
 * e Usar modelo, que duplica o modelo como no site (EnvelopeService::duplicate), preenche quem ocupa cada papel e envia;
 * se o envio falhar, o rascunho sai e nada fica pela metade. Criar e editar modelos seguem no site (precisam dos campos).
 */
class TemplateController extends EnvelopeController
{
    public function templates(Request $request): JsonResponse
    {
        $this->allowed($request);
        $request->validate(['q' => ['nullable', 'string']]);
        $q = Envelope::templates()->with(['sender', 'recipients', 'documents']);
        if (($s = NameSearch::typed($request)) !== '') {
            $q->templatesMatching($s);
        }
        $page = $q->orderByDesc('updated_at')->orderByDesc('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())->map(fn (Envelope $t) => self::row($t))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function template(Request $request, Envelope $template): JsonResponse
    {
        $this->allowed($request);
        $this->isTemplate($template);
        $template->loadMissing(['sender', 'recipients', 'documents']);

        return response()->json(['data' => self::row($template) + [
            'subject' => $template->subject,
            'message' => $template->message,
            'signing_order' => (bool) $template->signing_order_enabled,
            'documents_list' => $template->documents->sortBy('order')->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'pages' => $d->pages])->values(),
            'recipients' => self::roles($template)->map(fn (Recipient $r) => [
                'id' => $r->id,
                'role' => $r->role_name ?: ($r->name ?: 'Destinatário'),
                'type' => $r->type,
                'name' => $r->name,
                'email' => $r->email,
                'phone' => $r->phone,
                'channel' => $r->channel(),
                'auth_method' => $r->authMethod(),
                'routing_order' => $r->routing_order,
            ])->values(),
        ]]);
    }

    /** Modelo sem assunto: o app não o pergunta, e vale o nome do modelo ou, sem ele, o do documento. */
    protected static function subjectFor(Envelope $template): string
    {
        $name = $template->template_name === 'Modelo sem título' ? '' : (string) $template->template_name;

        return Str::limit($name ?: (string) $template->documents()->orderBy('order')->first()?->baseName(), 100, '');
    }

    /**
     * Usar modelo: o envelope do modelo, com cada papel preenchido, enviado em seguida. Cada pessoa vem com o `id` do papel que
     * ela ocupa; nas versões do app que ainda não o mandam, vale a ordem do modelo.
     */
    public function useTemplate(Request $request, Envelope $template): JsonResponse
    {
        $this->allowed($request);
        $this->isTemplate($template);
        $user = $request->user();
        abort_unless($user->can('send'), 403, 'O seu perfil não envia envelopes. Fale com o administrador da conta.');
        if (! $template->documents()->exists()) {
            throw ValidationException::withMessages(['template' => 'Adicione um documento ao modelo, no site, para usá-lo.']);
        }
        $roles = self::roles($template)->values();
        $data = $request->validate([
            'subject' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:10000'],
            // Modelo só com o documento, sem papéis: quem recebe é dito aqui, como em Preparar.
            'recipients' => ['required', 'array', ...($roles->isEmpty() ? ['min:1', 'max:50'] : ['size:'.$roles->count()])],
            'recipients.*.id' => ['nullable', 'integer'],
            'recipients.*.name' => ['required', 'string', 'max:150'],
            'recipients.*.email' => ['nullable', 'email', 'max:190'],
            'recipients.*.phone' => ['nullable', 'string', 'max:30', Phone::rule()],
            'recipients.*.channel' => ['nullable', Rule::in(array_keys(Recipient::CHANNELS))],
        ], ['recipients.size' => 'Preencha todos os papéis do modelo.'], ['recipients' => 'destinatários']);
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
        $people = collect($data['recipients'])->values();
        if ($roles->isNotEmpty() && $people->pluck('id')->filter()->isNotEmpty()) {
            $byRole = $people->keyBy('id');
            // Editado depois de aberto no app, com outros papéis: ninguém pode cair no papel de outra pessoa.
            if ($roles->pluck('id')->diff($byRole->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['recipients' => 'O modelo mudou depois que você o abriu. Volte, abra o modelo de novo e confira quem fica em cada papel.']);
            }
            $people = $roles->map(fn (Recipient $r) => $byRole[$r->id]);
        }

        $envelope = $this->service->duplicate($template, $user, fromTemplate: true);
        SendOnce::began($request, $envelope);
        try {
            $envelope->update(array_filter([
                'subject' => $data['subject'] ?? ($template->subject ? null : self::subjectFor($template)),
                'message' => $data['message'] ?? null,
            ], fn ($v) => $v !== null));
            if ($roles->isEmpty()) {
                $this->service->syncRecipients($envelope, $people->map(fn (array $r, int $i) => [
                    'type' => 'signer', 'name' => $r['name'], 'email' => $r['email'] ?? null, 'phone' => $r['phone'] ?? null,
                    'channel' => $r['channel'] ?? 'email', 'routing_order' => $i + 1, 'auth_methods' => ['link'], 'require_tax_id' => false,
                ])->all(), false);
            }
            foreach ($roles->isEmpty() ? [] : self::roles($envelope)->values() as $i => $recipient) {
                $r = $people[$i];
                $recipient->forceFill([
                    'name' => trim($r['name']),
                    'email' => filled($r['email'] ?? null) ? mb_strtolower(trim($r['email'])) : null,
                    'phone' => Phone::normalize($r['phone'] ?? null),
                    'channel' => $r['channel'] ?? 'email',
                ])->save();
            }
            $this->service->send($envelope->fresh());
        } catch (\Throwable $e) {
            // Como no envio de um documento: o app não recebeu o envelope, então nada fica pela metade.
            $this->service->discardDraft($envelope);
            throw $e instanceof ValidationException ? self::neutral($e) : $e;
        }

        return response()->json(['data' => $this->present($user, $envelope->fresh())], 201);
    }

    /** @return array<string, mixed> o modelo na lista */
    protected static function row(Envelope $t): array
    {
        return [
            'id' => $t->id,
            'name' => $t->template_name ?: 'Modelo sem título',
            'description' => $t->template_description,
            'owner' => $t->sender?->name,
            'roles' => $t->recipients->map(fn ($r) => $r->role_name ?: $r->name)->filter()->values(),
            'documents' => $t->documents->count(),
            'uses' => (int) $t->template_use_count,
            'updated_at' => Presenter::date($t->updated_at),
        ];
    }

    /** Os destinatários do modelo na ordem de assinatura (a mesma do envelope duplicado). */
    protected static function roles(Envelope $envelope)
    {
        return $envelope->recipients()->orderBy('routing_order')->orderBy('id')->get();
    }

    protected function isTemplate(Envelope $template): void
    {
        abort_unless($template->is_template, 404, 'Modelo não encontrado.');
    }

    protected function allowed(Request $request): void
    {
        abort_unless($request->user()->account_id, 403, 'Os modelos pertencem a uma conta.');
        abort_unless(feature('templates', $request->user()), 403, 'Os modelos não estão disponíveis para esta conta.');
    }
}
