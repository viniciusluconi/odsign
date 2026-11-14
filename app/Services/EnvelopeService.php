<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Models\User;
use App\Services\Identity\IdDocumentService;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Pdf\DocumentConverter;
use App\Services\Pdf\PdfService;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Storage\DocumentStorageException;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnvelopeService
{
    public function __construct(
        protected DocumentStorage $storage,
        protected DocumentConverter $converter,
        protected PdfService $pdf,
        protected AuditLogger $audit,
        protected Notifier $notifier,
        protected WebhookDispatcher $webhooks,
    ) {}

    // ---------------------------------------------------------------- rascunho

    public function createDraft(User $user, bool $template = false): Envelope
    {
        $acc = $user->account;
        $envelope = Envelope::create([
            'account_id' => $user->account_id,
            'sender_id' => $user->id,
            'is_template' => $template,
            'template_name' => $template ? 'Modelo sem título' : null,
            'status' => 'created',
            'reminder_enabled' => (bool) $acc?->setting('reminders.enabled', false),
            'reminder_delay_days' => (int) $acc?->setting('reminders.delay', 1),
            'reminder_frequency_days' => (int) $acc?->setting('reminders.frequency', 2),
            'expire_enabled' => (bool) $acc?->setting('expiration.enabled', true),
            'expire_after_days' => (int) $acc?->setting('expiration.days', 120),
            'expire_warn_days' => (int) $acc?->setting('expiration.warn', 3),
        ]);
        if (! $template) {
            $this->audit->log($envelope, 'created', "O envelope foi criado por {$user->name}");
        }

        return $envelope;
    }

    public function addDocument(Envelope $envelope, UploadedFile $file): Document
    {
        $this->assertEditable($envelope);
        $pdfPath = $this->converter->toPdf($file);
        $base = "envelopes/{$envelope->account_id}/{$envelope->id}/".Str::random(12);
        $originalExt = strtolower($file->getClientOriginalExtension() ?: 'bin');
        try {
            $info = $this->pdf->inspect($pdfPath);
            $pdfBytes = (string) file_get_contents($pdfPath);
        } finally {
            // PDF convertido/normalizado é temporário (o upload em si o PHP apaga sozinho).
            if ($pdfPath !== $file->getRealPath()) {
                @unlink($pdfPath);
            }
        }
        $this->storage->put("{$base}-original.{$originalExt}", file_get_contents($file->getRealPath()));
        try {
            $this->storage->put("{$base}.pdf", $pdfBytes);
        } catch (DocumentStorageException $e) {
            $this->storage->delete("{$base}-original.{$originalExt}");

            throw $e;
        }

        $name = $file->getClientOriginalName();
        $doc = $envelope->documents()->create([
            'order' => ($envelope->documents()->max('order') ?? 0) + 1,
            'name' => preg_replace('/\.[^.]+$/', '', $name).'.pdf',
            'original_path' => "{$base}-original.{$originalExt}",
            'pdf_path' => "{$base}.pdf",
            'mime' => $file->getMimeType(),
            'size' => strlen($pdfBytes),
            'pages' => $info['pages'],
            'page_sizes' => $info['sizes'],
            'sha256' => hash('sha256', $pdfBytes),
        ]);

        if (! $envelope->subject && ! $envelope->is_template) {
            $envelope->update(['subject' => Str::limit('Assine: '.$doc->name, 100, '')]);
        }

        return $doc;
    }

    public function removeDocument(Envelope $envelope, Document $doc): void
    {
        $this->assertEditable($envelope);
        // Remoção definitiva (rascunho/correção, sem desfazer): registro primeiro, depois os arquivos.
        // Se o disco falhar, sobra um arquivo órfão (fica no log), nunca um documento apontando para arquivo apagado.
        $doc->delete();
        $this->storage->delete($doc->pdf_path);
        if ($doc->original_path) {
            $this->storage->delete($doc->original_path);
        }
    }

    public function reorderDocuments(Envelope $envelope, array $ids): void
    {
        foreach (array_values($ids) as $i => $id) {
            $envelope->documents()->whereKey($id)->update(['order' => $i + 1]);
        }
    }

    /**
     * Sincroniza destinatários. Cada item: id?, type, name, email, role_name, routing_order, access_code?, private_message?,
     * phone?, channel?, auth_method? (forma de autenticação: só para quem assina; ausente mantém a atual),
     * require_tax_id? (pedir o CPF ou CNPJ antes de assinar: só para quem assina; ausente mantém a atual e, em quem
     * entra agora, fica sem decisão: não é perguntado; Preparar sempre manda, marcado por padrão), contact_id? (contato
     * da agenda escolhido nas sugestões de Preparar; só um contato da conta do envelope) e save_contact? ("Adicionar aos
     * contatos"); ausentes mantêm os atuais. A ligação com a agenda acontece no envio (ContactBook::remember).
     *
     * @param  array<int, array<string,mixed>>  $items
     */
    public function syncRecipients(Envelope $envelope, array $items, bool $signingOrder): void
    {
        $this->assertEditable($envelope);
        // Contatos escolhidos que são mesmo da conta do envelope (e não foram eliminados).
        $contactIds = collect($items)->pluck('contact_id')->map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) ?: null)->filter()->unique()->values();
        $contacts = $contactIds->isEmpty() ? [] : Contact::query()->where('account_id', $envelope->account_id)->whereIn('id', $contactIds)->pluck('id')->all();
        DB::transaction(function () use ($envelope, $items, $signingOrder, $contacts) {
            $keep = [];
            foreach (array_values($items) as $i => $item) {
                $data = [
                    'type' => $item['type'] ?? 'signer',
                    'name' => $item['name'] ?? null,
                    'email' => isset($item['email']) ? mb_strtolower(trim($item['email'])) : null,
                    'role_name' => $item['role_name'] ?? null,
                    'routing_order' => $signingOrder ? max(1, (int) ($item['routing_order'] ?? $i + 1)) : 1,
                    'private_message' => $item['private_message'] ?? null,
                    'color_index' => $i % 6,
                ];
                // Código de acesso: sempre o texto digitado (nunca um hash pronto vindo de fora), guardado só como hash.
                // Ausente = mantém o atual; vazio/nulo = remove. A cópia de modelos copia o hash direto (duplicate).
                if (array_key_exists('access_code', $item)) {
                    $code = is_string($item['access_code']) ? trim($item['access_code']) : '';
                    $data['access_code'] = $code !== '' ? Hash::make($code) : null;
                }
                // Celular (WhatsApp ou SMS): convite e lembretes também pelo celular; o código exige o celular.
                if (array_key_exists('phone', $item)) {
                    $data['phone'] = Phone::normalize($item['phone'] ?? null);
                    $data['whatsapp_auth'] = $data['phone'] && filter_var($item['whatsapp_auth'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    $data['sms_auth'] = $data['phone'] && filter_var($item['sms_auth'] ?? false, FILTER_VALIDATE_BOOLEAN);
                }
                // Forma de envio escolhida (e-mail, WhatsApp ou SMS). WhatsApp e SMS vão só pelo celular.
                if (array_key_exists('channel', $item)) {
                    $channel = in_array($item['channel'], array_keys(Recipient::CHANNELS), true) ? $item['channel'] : 'email';
                    $data['channel'] = $channel;
                    if ($channel === 'sms') {
                        $data['whatsapp_auth'] = false;
                    } elseif ($channel === 'whatsapp') {
                        $data['sms_auth'] = false;
                    }
                }
                // Forma de autenticação (link pessoal, assinatura manuscrita, token por e-mail, SMS ou WhatsApp, documento pessoal): só quem assina.
                if (array_key_exists('auth_method', $item)) {
                    $method = is_string($item['auth_method']) && isset(Recipient::AUTH_METHODS[$item['auth_method']]) ? $item['auth_method'] : 'signature';
                    $data['auth_method'] = in_array($data['type'], Recipient::SIGNER_TYPES, true) ? $method : null;
                }
                // Contato da agenda (Preparar): o escolhido nas sugestões e a opção "Adicionar aos contatos" (nula: sem decisão).
                if (array_key_exists('contact_id', $item)) {
                    $id = filter_var($item['contact_id'], FILTER_VALIDATE_INT) ?: null;
                    $data['contact_id'] = in_array($id, $contacts, true) ? $id : null;
                }
                if (array_key_exists('save_contact', $item)) {
                    $data['save_contact'] = $item['save_contact'] === null ? null : filter_var($item['save_contact'], FILTER_VALIDATE_BOOLEAN);
                }
                $recipient = ! empty($item['id']) ? $envelope->recipients()->whereKey($item['id'])->first() : null;
                // CPF ou CNPJ antes de assinar: só quem assina. Preparar sempre manda a opção (marcada por padrão); sem ela
                // no pedido (API sem require_tax_id), quem entra fica sem decisão (nulo: não é perguntado, e Preparar a
                // mostra marcada) e quem já estava mantém a sua.
                $signs = in_array($data['type'], Recipient::SIGNER_TYPES, true);
                if (array_key_exists('require_tax_id', $item) && $item['require_tax_id'] !== null) {
                    $data['require_tax_id'] = $signs ? filter_var($item['require_tax_id'], FILTER_VALIDATE_BOOLEAN) : null;
                } elseif (! $signs) {
                    $data['require_tax_id'] = null;
                }
                if ($recipient && $recipient->isDone()) {
                    $keep[] = $recipient->id; // destinatário que já concluiu não é alterado

                    continue;
                }
                if ($recipient) {
                    // Já convidado (correção) e mudou e-mail (ou o celular, no envio pelo WhatsApp), tipo ou ordem: o link antigo deixa de valer (não fica com o
                    // endereço anterior) e ele volta a "Aguardando" para receber um novo convite na vez dele.
                    if ($recipient->status !== 'created' && (! Notifier::sameEmail($recipient->email, $data['email'])
                        || (! $data['email'] && array_key_exists('phone', $data) && $recipient->phone !== $data['phone'])
                        || (array_key_exists('channel', $data) && $recipient->channel() !== $data['channel'])
                        || $recipient->type !== $data['type'] || (int) $recipient->routing_order !== $data['routing_order'])) {
                        $data += ['status' => 'created', 'token_hash' => null, 'token_expires_at' => null];
                    }
                    $reset = ($data['status'] ?? null) === 'created' && $recipient->status !== 'created';
                    // Fotos do documento pessoal e a selfie só valem para a pessoa e a forma de autenticação em que foram
                    // tiradas (trocar documento por selfie, ou o contrário, também descarta).
                    if ($recipient->identityDocuments()->exists() && ($reset
                        || (array_key_exists('auth_method', $data) && $data['auth_method'] !== $recipient->authMethod()))) {
                        app(IdDocumentService::class)->forget($recipient);
                    }
                    // CPF ou CNPJ digitado vale para a mesma pessoa: sai quando ela é reiniciada ou o remetente deixa de pedir.
                    if ($recipient->tax_id && ($reset || (array_key_exists('require_tax_id', $data) && $data['require_tax_id'] !== true))) {
                        $data['tax_id'] = null;
                    }
                    $recipient->update($data);
                } else {
                    $recipient = $envelope->recipients()->create($data);
                }
                $keep[] = $recipient->id;
            }
            $removed = $envelope->recipients()->whereNotIn('id', $keep)->whereNotIn('status', ['signed', 'completed', 'declined']);
            // Quem sai do envelope leva as fotos do documento pessoal: a exclusão em massa apagaria só os registros (chave
            // estrangeira), e os arquivos cifrados ficariam no armazenamento sem dono.
            foreach ((clone $removed)->whereHas('identityDocuments')->get() as $gone) {
                app(IdDocumentService::class)->forget($gone);
            }
            $removed->delete();
            $envelope->update(['signing_order_enabled' => $signingOrder]);
        });
    }

    /**
     * Substitui os campos do envelope (autosave do editor).
     *
     * @param  array<int, array<string,mixed>>  $items
     */
    public function syncFields(Envelope $envelope, array $items): void
    {
        $this->assertEditable($envelope);
        $recipientIds = $envelope->recipients()->pluck('id')->all();
        $doneIds = $envelope->recipients()->whereIn('status', ['signed', 'completed', 'declined'])->pluck('id')->all();
        $documentIds = $envelope->documents()->pluck('id')->all();

        DB::transaction(function () use ($envelope, $items, $recipientIds, $doneIds, $documentIds) {
            $envelope->fields()->whereNotIn('recipient_id', $doneIds)->delete();
            foreach ($items as $f) {
                if (! in_array((int) $f['recipient_id'], $recipientIds, true) || in_array((int) $f['recipient_id'], $doneIds, true) || ! in_array((int) $f['document_id'], $documentIds, true)) {
                    continue;
                }
                if (! array_key_exists($f['type'], Field::TYPES)) {
                    continue;
                }
                $envelope->fields()->create([
                    'document_id' => $f['document_id'],
                    'recipient_id' => $f['recipient_id'],
                    'type' => $f['type'],
                    'page' => max(1, (int) $f['page']),
                    'x' => round((float) $f['x'], 2),
                    'y' => round((float) $f['y'], 2),
                    'width' => max(8, round((float) $f['width'], 2)),
                    'height' => max(8, round((float) $f['height'], 2)),
                    'required' => (bool) ($f['required'] ?? true),
                    'read_only' => (bool) ($f['read_only'] ?? false),
                    'label' => $f['label'] ?? null,
                    'tooltip' => $f['tooltip'] ?? null,
                    'default_value' => $f['default_value'] ?? null,
                    'value' => in_array($f['type'], ['text', 'number', 'dropdown', 'note'], true) && ($f['read_only'] ?? false) ? ($f['default_value'] ?? null) : null,
                    'options' => $f['options'] ?? null,
                    'validation' => $f['validation'] ?? 'none',
                    'max_length' => min(4000, max(1, (int) ($f['max_length'] ?? 4000))),
                    'font' => $f['font'] ?? 'helvetica',
                    'font_size' => min(72, max(6, (int) ($f['font_size'] ?? 10))),
                    'font_color' => preg_match('/^#[0-9a-f]{6}$/i', $f['font_color'] ?? '') ? $f['font_color'] : '#0E132F',
                ]);
            }
            $envelope->touch();
        });
    }

    // ---------------------------------------------------------------- envio

    /** @return array<int,string> lista de pendências que impedem o envio */
    public function sendErrors(Envelope $envelope): array
    {
        $envelope->load(['documents', 'recipients.fields']);
        $errors = [];
        if (! $envelope->subject) {
            $errors[] = 'Informe o assunto.';
        }
        if ($envelope->documents->isEmpty()) {
            $errors[] = 'Adicione pelo menos um documento.';
        }
        if ($envelope->recipients->isEmpty()) {
            $errors[] = 'Adicione pelo menos um destinatário.';
        }
        foreach ($envelope->recipients as $r) {
            if (! $r->name || ($r->channel() === 'email' && ! filter_var($r->email, FILTER_VALIDATE_EMAIL))) {
                $errors[] = 'Preencha nome e e-mail (ou celular) válidos de todos os destinatários.';
                break;
            }
        }
        // Forma de envio WhatsApp ou SMS (só celular): o convite tem de estar pronto e incluído no plano.
        if ($envelope->recipients->contains(fn (Recipient $r) => $r->channel() === 'whatsapp' && ! $r->isDone())) {
            $wa = app(WhatsAppService::class)->senderOptions($envelope->account);
            if (! $wa['available'] || ! $wa['invite']) {
                $errors[] = 'O envio pelo WhatsApp não está disponível. Use o e-mail como forma de envio.';
            }
        }
        $bySms = $envelope->recipients->filter(fn (Recipient $r) => $r->channel() === 'sms' && ! $r->isDone());
        if ($bySms->isNotEmpty()) {
            $sms = app(SmsService::class)->senderOptions($envelope->account);
            if (! $sms['available'] || ! $sms['invite']) {
                $errors[] = 'O envio por SMS não está disponível. Use o e-mail como forma de envio.';
            } elseif ($sms['remaining'] !== null && $sms['remaining'] < $bySms->count()) {
                $errors[] = 'O limite mensal de SMS do seu plano não comporta os convites deste envelope. Use o e-mail como forma de envio ou fale com o administrador da conta.';
            }
        }
        // Sem forma de autenticação (destinatário criado pela API sem auth_method ou anterior a ela): assina pelo campo
        // posicionado no documento, como antes. Com ela, a assinatura vai para a trilha de assinaturas (sem campos).
        foreach ($envelope->recipients->whereIn('type', Recipient::SIGNER_TYPES) as $r) {
            if (! $r->isDone() && ! $r->authMethod() && $r->fields->where('type', 'signature')->isEmpty()) {
                $errors[] = "Escolha a forma de autenticação de {$r->name}.";
            }
        }
        $pending = $envelope->recipients->reject(fn (Recipient $r) => $r->isDone());
        foreach ($pending->filter(fn (Recipient $r) => $r->usesMobileToken() && ! $r->phone) as $r) {
            $errors[] = "Informe o celular de {$r->name} para o token de assinatura.";
        }
        // Token por e-mail: vai para o e-mail da forma de envio (quem recebe pelo celular não tem e-mail no envelope).
        foreach ($pending->filter(fn (Recipient $r) => $r->authMethod() === 'email' && ($r->channel() !== 'email' || ! $r->email)) as $r) {
            $errors[] = "O token por e-mail de {$r->name} exige o e-mail como forma de envio.";
        }
        $methods = $pending->toBase()->map(fn (Recipient $r) => $r->authMethod())->intersect(['sms', 'whatsapp', 'document', 'selfie'])->unique();
        $auth = $methods->isNotEmpty() ? $this->authOptions($envelope->account) : [];
        foreach (['sms' => 'O token por SMS', 'whatsapp' => 'O token pelo WhatsApp', 'document' => 'A autenticação por documento pessoal', 'selfie' => 'A autenticação por selfie com documento'] as $method => $name) {
            if ($methods->contains($method) && ! $auth[$method]['available']) {
                $errors[] = "{$name} está indisponível: {$auth[$method]['reason']} Escolha outra forma de autenticação.";
            }
        }
        // Código pelo WhatsApp: precisa do envio pronto e de cota no plano (o código sai mesmo se a cota acabar
        // depois do envio, para a assinatura não travar).
        $withCode = $envelope->recipients->filter(fn (Recipient $r) => $r->whatsapp_auth && ! $r->isDone());
        if ($withCode->isNotEmpty()) {
            $whatsapp = app(WhatsAppService::class);
            if (! $whatsapp->ready('signing_code')) {
                $errors[] = 'O código pelo WhatsApp está indisponível no momento: desmarque a opção nos destinatários.';
            } elseif (! $whatsapp->hasQuota($envelope->account, 1)) {
                $errors[] = 'O limite mensal de mensagens por WhatsApp do seu plano foi atingido: desmarque o código pelo WhatsApp.';
            }
        }

        // Código por SMS: mesma regra do WhatsApp (o código sai mesmo se a cota acabar depois do envio).
        if ($envelope->recipients->contains(fn (Recipient $r) => $r->sms_auth && ! $r->isDone())) {
            $sms = app(SmsService::class);
            if (! $sms->ready('signing_code')) {
                $errors[] = 'O código por SMS está indisponível no momento: desmarque a opção nos destinatários.';
            } elseif (! $sms->hasQuota($envelope->account, 1)) {
                $errors[] = 'O limite mensal de SMS do seu plano foi atingido: desmarque o código por SMS.';
            }
        }

        return array_values(array_unique($errors));
    }

    /**
     * Formas de autenticação que o remetente pode escolher agora (tela Preparar e conferência do envio).
     *
     * @return array<string, array{available: bool, reason: string|null}>
     */
    public function authOptions(?Account $account): array
    {
        $sms = app(SmsService::class);
        $whatsapp = app(WhatsAppService::class);
        $smsQuota = $sms->quota($account);
        $waQuota = $whatsapp->quota($account);
        $mobile = function (bool $ready, array $quota, string $channel): array {
            return match (true) {
                $quota['limit'] !== null && $quota['limit'] <= 0 => ['available' => false, 'reason' => "o envio de códigos {$channel} não está incluído no seu plano."],
                ! $ready => ['available' => false, 'reason' => "o envio de códigos {$channel} ainda não foi ativado na plataforma."],
                $quota['remaining'] === 0 => ['available' => false, 'reason' => "o limite mensal {$channel} do seu plano foi atingido."],
                default => ['available' => true, 'reason' => null],
            };
        };
        $document = match (true) {
            ! feature('auth_document') => ['available' => false, 'reason' => 'não está incluída no seu plano.'],
            ! app(IdDocumentService::class)->available() => ['available' => false, 'reason' => 'o reconhecimento de documentos não está instalado no servidor.'],
            default => ['available' => true, 'reason' => null],
        };
        $selfie = match (true) {
            ! feature('auth_selfie') => ['available' => false, 'reason' => 'não está incluída no seu plano.'],
            ! app(IdDocumentService::class)->selfieAvailable() => ['available' => false, 'reason' => 'a detecção de rosto não está instalada no servidor.'],
            default => ['available' => true, 'reason' => null],
        };

        return [
            'link' => ['available' => true, 'reason' => null],
            'signature' => ['available' => true, 'reason' => null],
            'email' => ['available' => true, 'reason' => null],
            'sms' => $mobile($sms->ready('signing_code'), $smsQuota, 'por SMS'),
            'whatsapp' => $mobile($whatsapp->ready('signing_code'), $waQuota, 'pelo WhatsApp'),
            'document' => $document,
            'selfie' => $selfie,
        ];
    }

    public function send(Envelope $envelope): void
    {
        if (! in_array($envelope->status, ['created', 'correct'], true)) {
            throw ValidationException::withMessages(['envelope' => 'Este envelope já foi enviado.']);
        }
        if ($errors = $this->sendErrors($envelope)) {
            throw ValidationException::withMessages(['envelope' => $errors]);
        }
        $this->assertMonthlyLimit($envelope);

        $corrected = $envelope->status === 'correct';
        $original = $this->pdf->merge($envelope->documents->map(fn ($d) => $this->storage->get($d->pdf_path))->all());
        $envelope->forceFill([
            'status' => 'sent',
            'sent_at' => $envelope->sent_at ?? now(),
            'status_changed_at' => now(),
            'expires_at' => $envelope->expire_enabled ? now()->addDays($envelope->expire_after_days) : null,
            // Novo prazo (envio ou reenvio corrigido): o aviso "expira em breve" vale para ele.
            'expire_warned' => false,
            'original_sha256' => $envelope->original_sha256 ?? hash('sha256', $original),
        ])->save();

        $this->audit->log($envelope, $corrected ? 'corrected' : 'sent', $corrected ? 'O envelope foi corrigido e reenviado' : 'O envelope foi enviado', null, [], $envelope->original_sha256);
        $this->webhooks->envelope($envelope, 'envelope.sent');
        $this->activateRoutingOrder($envelope, corrected: $corrected);
        // Sino dos administradores: 80% e 100% dos envelopes do mês do plano (uma vez por mês).
        app(AccountAlerts::class)->usage($envelope->account);
    }

    /** Ativa (envia) os destinatários da menor ordem pendente; conclui se não houver mais. */
    public function activateRoutingOrder(Envelope $envelope, bool $corrected = false): void
    {
        $envelope->load('recipients');
        $pending = $envelope->recipients->filter(fn (Recipient $r) => $r->needsAction() && ! $r->isDone());

        if ($pending->isEmpty()) {
            app(CompletionService::class)->complete($envelope);

            return;
        }

        $order = $pending->min('routing_order');
        $envelope->update(['current_routing_order' => $order]);

        foreach ($pending->where('routing_order', $order) as $r) {
            // Na correção, "Corrigido:" só para quem já tinha recebido o convite; destinatário novo (ou com o e-mail
            // trocado, que voltou a "Aguardando") nunca viu a versão anterior e recebe o convite normal.
            $alreadyInvited = $r->status !== 'created';
            // Convite uma vez só: a troca "created" → "sent" é atômica, então duas assinaturas simultâneas da ordem
            // anterior não mandam dois convites (o segundo token invalidaria o link do primeiro).
            $claimed = $corrected || ($r->status === 'created'
                && Recipient::whereKey($r->id)->where('status', 'created')->update(['status' => 'sent', 'sent_at' => now()]) === 1);
            if ($claimed) {
                $token = $r->issueToken(max(1, (int) ($envelope->expire_after_days ?: 30)));
                $r->update(['status' => $r->status === 'created' ? 'sent' : $r->status, 'sent_at' => now()]);
                $this->notifier->invitation($envelope, $r, $token, corrected: $corrected && $alreadyInvited);
                $this->audit->log($envelope, 'sent', "Convite enviado a {$r->name} [{$r->contactLabel()}]", $r);
                $this->webhooks->envelope($envelope, 'recipient.sent', $r);
                // Destinatário que é usuário da conta: "documento para você assinar" no sino dele.
                app(EnvelopeAlerts::class)->actionRequired($envelope, $r, $corrected);
            }
        }
    }

    public function resend(Envelope $envelope): void
    {
        if (! $envelope->isInProgress()) {
            throw ValidationException::withMessages(['envelope' => 'Só é possível reenviar envelopes em curso.']);
        }
        if ($envelope->status === 'correct') {
            // Em correção o link mostra "em correção": o novo convite ("Corrigido:") sai ao enviar as correções.
            throw ValidationException::withMessages(['envelope' => 'Envie as correções para reenviar o envelope.']);
        }
        $envelope->load('recipients');
        foreach ($envelope->recipients as $r) {
            if ($r->needsAction() && ! $r->isDone() && $r->routing_order === $envelope->current_routing_order) {
                $token = $r->issueToken(max(1, (int) ($envelope->expire_after_days ?: 30)));
                // Novo convite: o próximo lembrete conta a partir dele (senão poderia sair logo depois e trocar o link).
                $r->update(['sent_at' => now()]);
                $this->notifier->invitation($envelope, $r, $token, resent: true);
                $this->audit->log($envelope, 'resent', "Convite reenviado a {$r->name} [{$r->contactLabel()}]", $r);
            }
        }
    }

    public function void(Envelope $envelope, string $reason): void
    {
        if (! $envelope->isInProgress()) {
            throw ValidationException::withMessages(['envelope' => 'Só é possível anular envelopes em curso.']);
        }
        $envelope->forceFill(['status' => 'voided', 'voided_at' => now(), 'status_changed_at' => now(), 'void_reason' => mb_substr($reason, 0, 200)])->save();
        $envelope->load('recipients');
        // Só quem já foi notificado recebe o aviso, uma vez por e-mail (o remetente que anulou não recebe).
        $notified = [$envelope->sender?->email];
        foreach ($envelope->recipients as $r) {
            if (in_array($r->status, ['sent', 'delivered', 'signed'], true)
                && ! collect($notified)->contains(fn ($email) => Notifier::sameEmail($email, $r->email))) {
                $notified[] = $r->email;
                $this->notifier->voided($envelope, $r);
            }
            $r->update(['token_hash' => null]);
        }
        $this->audit->log($envelope, 'voided', 'O envelope foi anulado. Motivo: '.$envelope->void_reason);
        $this->webhooks->envelope($envelope, 'envelope.voided');
        app(EnvelopeAlerts::class)->voided($envelope, auth()->user());
    }

    /** Volta o envelope para edição (somente enquanto ninguém assinou). */
    public function correct(Envelope $envelope): void
    {
        if (! $envelope->isInProgress() || $envelope->status === 'correct') {
            throw ValidationException::withMessages(['envelope' => 'Só é possível corrigir envelopes em curso.']);
        }
        if ($envelope->recipients()->whereIn('status', ['signed', 'completed'])->exists()) {
            throw ValidationException::withMessages(['envelope' => 'Já há assinaturas neste envelope. Anule e envie uma cópia corrigida.']);
        }
        $envelope->update(['status' => 'correct', 'status_changed_at' => now()]);
    }

    public function softDelete(Envelope $envelope): void
    {
        if ($envelope->isInProgress()) {
            throw ValidationException::withMessages(['envelope' => 'Anule o envelope antes de eliminá-lo.']);
        }
        $envelope->delete();
        if (! $envelope->is_template) {
            $this->audit->log($envelope, 'deleted', 'O envelope foi movido para a lixeira');
        }
    }

    public function restore(Envelope $envelope): void
    {
        $envelope->restore();
        if (! $envelope->is_template) {
            $this->audit->log($envelope, 'restored', 'O envelope foi restaurado da lixeira');
        }
    }

    // ---------------------------------------------------------------- cópia / modelos

    public function duplicate(Envelope $source, User $user, bool $asTemplate = false, bool $fromTemplate = false): Envelope
    {
        $written = [];
        try {
            return $this->duplicateInTransaction($source, $user, $asTemplate, $fromTemplate, $written);
        } catch (\Throwable $e) {
            // A transação desfaz os registros; os arquivos já copiados no disco também saem (sem órfãos no S3).
            foreach ($written as $path) {
                $this->storage->delete($path);
            }

            throw $e;
        }
    }

    /** @param  array<int, string>  $written  caminhos gravados no disco (para limpeza em caso de falha) */
    protected function duplicateInTransaction(Envelope $source, User $user, bool $asTemplate, bool $fromTemplate, array &$written): Envelope
    {
        return DB::transaction(function () use ($source, $user, $asTemplate, $fromTemplate, &$written) {
            $source->load(['documents', 'recipients', 'fields']);
            $copy = $this->createDraft($user, $asTemplate);
            $copy->update([
                'subject' => $source->subject,
                'message' => $source->message,
                'signing_order_enabled' => $source->signing_order_enabled,
                'reminder_enabled' => $source->reminder_enabled,
                'reminder_delay_days' => $source->reminder_delay_days,
                'reminder_frequency_days' => $source->reminder_frequency_days,
                'expire_enabled' => $source->expire_enabled,
                'expire_after_days' => $source->expire_after_days,
                'expire_warn_days' => $source->expire_warn_days,
                'category' => $source->category,
                'template_name' => $asTemplate ? ($source->is_template ? $source->template_name.' (cópia)' : ($source->subject ?: 'Modelo')) : null,
                'template_description' => $asTemplate ? $source->template_description : null,
                'template_id' => $fromTemplate ? $source->id : null,
            ]);

            $docMap = [];
            foreach ($source->documents as $d) {
                $base = "envelopes/{$copy->account_id}/{$copy->id}/".Str::random(12);
                $ext = pathinfo($d->original_path, PATHINFO_EXTENSION);
                $written[] = $this->storage->put("{$base}.pdf", $this->storage->get($d->pdf_path));
                $written[] = $this->storage->put("{$base}-original.{$ext}", $this->storage->get($d->original_path));
                $docMap[$d->id] = $copy->documents()->create([
                    'order' => $d->order, 'name' => $d->name, 'original_path' => "{$base}-original.{$ext}", 'pdf_path' => "{$base}.pdf",
                    'mime' => $d->mime, 'size' => $d->size, 'pages' => $d->pages, 'page_sizes' => $d->page_sizes, 'sha256' => $d->sha256,
                ])->id;
            }

            $recMap = [];
            foreach ($source->recipients as $i => $r) {
                $recMap[$r->id] = $copy->recipients()->create([
                    'type' => $r->type,
                    'role_name' => $asTemplate ? ($r->role_name ?: ($r->name ?: 'Signatário '.($i + 1))) : $r->role_name,
                    'name' => $r->name,
                    'email' => $r->email,
                    'routing_order' => $r->routing_order,
                    'private_message' => $r->private_message,
                    'access_code' => $r->access_code,
                    'phone' => $r->phone,
                    'channel' => $r->getAttributes()['channel'] ?? null,
                    'auth_method' => $r->getAttributes()['auth_method'] ?? null,
                    // A opção do CPF ou CNPJ vai junto; o número digitado por quem assinou o original, nunca.
                    'require_tax_id' => $r->getAttributes()['require_tax_id'] ?? null,
                    // Contato da agenda e a opção "Adicionar aos contatos" seguem na cópia dentro da mesma conta.
                    'contact_id' => $source->account_id === $copy->account_id ? $r->contact_id : null,
                    'save_contact' => $r->save_contact,
                    'whatsapp_auth' => $r->whatsapp_auth,
                    'sms_auth' => (bool) $r->sms_auth,
                    'color_index' => $r->color_index,
                ])->id;
            }

            foreach ($source->fields as $f) {
                if (! isset($docMap[$f->document_id], $recMap[$f->recipient_id])) {
                    continue;
                }
                $copy->fields()->create(collect($f->getAttributes())->except(['id', 'envelope_id', 'document_id', 'recipient_id', 'value', 'filled_at', 'created_at', 'updated_at'])->all() + [
                    'document_id' => $docMap[$f->document_id],
                    'recipient_id' => $recMap[$f->recipient_id],
                    'value' => $f->read_only ? $f->default_value : null,
                ]);
            }

            if ($fromTemplate) {
                $source->increment('template_use_count');
                $source->update(['template_last_used_at' => now()]);
            }

            return $copy->fresh();
        });
    }

    // ---------------------------------------------------------------- utilitários

    protected function assertEditable(Envelope $envelope): void
    {
        if (! $envelope->isEditable()) {
            throw ValidationException::withMessages(['envelope' => 'Envelope enviado não pode ser alterado. Use "Corrigir".']);
        }
    }

    protected function assertMonthlyLimit(Envelope $envelope): void
    {
        $limit = $envelope->account?->limit('max_envelopes_month');
        if ($limit === null) {
            return;
        }
        $account = $envelope->account;
        if ($limit === 0 && $account?->mustSubscribe()) {
            throw ValidationException::withMessages(['envelope' => ($account->trialEnded() ? 'Seu teste grátis terminou.' : 'Os dias grátis da conta terminaram.')
                .' Para voltar a enviar envelopes, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.']);
        }
        $sent = Envelope::withoutGlobalScopes()->where('account_id', $envelope->account_id)->where('is_template', false)
            ->whereNotNull('sent_at')->where('sent_at', '>=', now()->startOfMonth())->count();
        if ($sent >= $limit) {
            throw ValidationException::withMessages(['envelope' => "Limite de {$limit} envelopes por mês do seu plano atingido."]);
        }
    }
}
