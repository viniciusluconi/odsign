<?php

namespace App\Services;

use App\Jobs\CompleteEnvelope;
use App\Models\Account;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Models\UsageRecord;
use App\Models\User;
use App\Services\Billing\UsageBilling;
use App\Services\Identity\IdDocumentService;
use App\Services\Marketing\ConversionTracker;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\EnvelopeAlerts;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\QueuedNotices;
use App\Services\Pdf\DocumentConverter;
use App\Services\Pdf\PdfService;
use App\Services\Proofs\ProofPackage;
use App\Services\Sms\SmsCodes;
use App\Services\Sms\SmsService;
use App\Services\Storage\DocumentStorage;
use App\Services\Verification\EmailCodes;
use App\Services\WhatsApp\WhatsAppCodes;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppSigning;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\PlanLocks;
use App\Support\RowLock;
use App\Support\Text;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnvelopeService
{
    /** Tamanho de todos os documentos de um envelope, somados. */
    public const MAX_TOTAL_MB = 100;

    /** A mesma no lote inteiro: com o armazenamento fora do ar, só a primeira exclusão espera por ele. */
    protected ?Erasure $erasure = null;

    public function __construct(
        protected DocumentStorage $storage,
        protected DocumentConverter $converter,
        protected PdfService $pdf,
        protected AuditLogger $audit,
        protected Notifier $notifier,
        protected WebhookDispatcher $webhooks,
    ) {}

    // ---------------------------------------------------------------- rascunho

    /** $contact: contato da agenda (Contatos › Enviar documento), que entra como primeiro destinatário, ligado a ele. */
    public function createDraft(User $user, bool $template = false, ?Contact $contact = null): Envelope
    {
        $acc = $user->account;
        $envelope = Envelope::create([
            'account_id' => $user->account_id,
            'sender_id' => $user->id,
            'is_template' => $template,
            'template_name' => $template ? 'Modelo sem título' : null,
            'status' => 'created',
            'reminder_enabled' => (bool) $acc?->setting('reminders.enabled', true),
            'reminder_delay_days' => (int) $acc?->setting('reminders.delay', 1),
            'reminder_frequency_days' => (int) $acc?->setting('reminders.frequency', 2),
            'expire_enabled' => (bool) $acc?->setting('expiration.enabled', true),
            'expire_after_days' => (int) $acc?->setting('expiration.days', 120),
            'expire_warn_days' => (int) $acc?->setting('expiration.warn', 3),
        ]);
        if (! $template) {
            $this->audit->log($envelope, 'created', "O envelope foi criado por {$user->name}");
        }
        if ($contact && ! $template) {
            $this->syncRecipients($envelope, [['type' => 'signer', 'name' => $contact->name, 'email' => $contact->email, 'phone' => Phone::format($contact->phone), 'contact_id' => $contact->id]], false);
        }

        return $envelope;
    }

    /**
     * O arquivo recebido como PDF pronto para o envelope (e para a leitura dos apps pela IA), com as páginas dele. O que não se lê
     * é erro do arquivo, com a frase para a tela.
     *
     * @return array{pdf: string, info: array<string, mixed>, restricted: bool} restricted: o arquivo veio com restrição de edição
     */
    public function readPdf(UploadedFile $file): array
    {
        $protection = $this->pdf->protection($file->getRealPath());
        if ($protection === 'password') {
            throw ValidationException::withMessages(['files' => DocumentConverter::PROTECTED]);
        }
        // Conversão que falha ou arquivo que não se lê (corrompido): erro do arquivo, nunca 500, nos três canais (tela, API
        // e app).
        try {
            $pdfPath = $this->converter->toPdf($file);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['files' => $e->getMessage()]);
        }
        try {
            try {
                $info = $this->pdf->inspect($pdfPath);
            } catch (\Throwable $e) {
                Log::info('Documento enviado que não pode ser montado', ['reason' => $e->getMessage()]);
                throw ValidationException::withMessages(['files' => 'Não foi possível ler o arquivo '.$file->getClientOriginalName().'. Confira se ele abre no computador, salve de novo como PDF e envie outra vez.']);
            }

            return ['pdf' => (string) file_get_contents($pdfPath), 'info' => $info, 'restricted' => $protection === 'restricted'];
        } finally {
            // PDF convertido/normalizado é temporário (o upload em si o PHP apaga sozinho).
            if ($pdfPath !== $file->getRealPath()) {
                @unlink($pdfPath);
            }
        }
    }

    public function addDocument(Envelope $envelope, UploadedFile $file): Document
    {
        $this->assertDocumentsEditable($envelope);
        ['pdf' => $pdfBytes, 'info' => $info, 'restricted' => $restricted] = $this->readPdf($file);
        $base = "envelopes/{$envelope->account_id}/{$envelope->id}/".Str::random(12);
        $originalExt = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $name = (string) Text::nfc($file->getClientOriginalName());
        $written = [];
        try {
            $written[] = $this->storage->put("{$base}-original.{$originalExt}", file_get_contents($file->getRealPath()));
            $written[] = $this->storage->put("{$base}.pdf", $pdfBytes);
            $doc = DB::transaction(function () use ($envelope, $file, $name, $base, $originalExt, $pdfBytes, $info) {
                // Outra requisição pode ter enviado o envelope enquanto o arquivo era convertido.
                $envelope->lockStatus();
                $this->assertDocumentsEditable($envelope);
                // O documento assinado junta todos: acima disto, ele não cabe na memória do servidor e nunca sairia.
                if ($envelope->documents()->sum('size') + strlen($pdfBytes) > self::MAX_TOTAL_MB * 1024 * 1024) {
                    throw ValidationException::withMessages(['files' => $name.': os documentos deste envelope passariam de '.self::MAX_TOTAL_MB.' MB. Divida em mais de um envelope.']);
                }
                $doc = $envelope->documents()->create([
                    'order' => ($envelope->documents()->max('order') ?? 0) + 1,
                    'name' => Str::limit(preg_replace('/\.[^.]+$/', '', $name), 200, '').'.pdf',
                    'original_path' => "{$base}-original.{$originalExt}",
                    'pdf_path' => "{$base}.pdf",
                    'mime' => $file->getMimeType(),
                    'size' => strlen($pdfBytes),
                    'pages' => $info['pages'],
                    'page_sizes' => $info['sizes'],
                    'sha256' => hash('sha256', $pdfBytes),
                ]);
                $this->logDocumentCorrection($envelope, 'incluiu o documento “'.$doc->name.'”');

                return $doc;
            });
        } catch (\Throwable $e) {
            // Sem o registro, os arquivos já gravados saem (nada de documento sem dono no armazenamento).
            foreach ($written as $path) {
                $this->storage->delete($path);
            }

            throw $e;
        }

        $notices = array_filter(['restricted' => $restricted, 'digitally_signed' => PdfService::isDigitallySigned($file->getRealPath())]);
        if ($notices) {
            // Só avisos para quem envia, em Preparar: nunca impedem o envio.
            rescue(fn () => $doc->forceFill($notices)->save());
        }

        // Nome sugerido do envelope: o do primeiro documento, sem a extensão (nos modelos, não).
        $title = Str::limit($doc->baseName(), 100, '');
        if ($title !== '' && ! $envelope->subject && ! $envelope->is_template) {
            $envelope->update(['subject' => $title]);
        }

        return $doc;
    }

    public function removeDocument(Envelope $envelope, Document $doc): void
    {
        $this->assertDocumentsEditable($envelope);
        // Remoção definitiva (rascunho/correção, sem desfazer): registro primeiro, depois os arquivos.
        // Se o disco falhar, sobra um arquivo órfão (fica no log), nunca um documento apontando para arquivo apagado.
        DB::transaction(function () use ($envelope, $doc) {
            $envelope->lockStatus();
            $this->assertDocumentsEditable($envelope);
            $doc->delete();
            $this->logDocumentCorrection($envelope, 'retirou o documento “'.$doc->name.'”');
        });
        $this->storage->delete($doc->pdf_path);
        if ($doc->original_path) {
            $this->storage->delete($doc->original_path);
        }
        // O arquivo do "Documento original" que saiu no envio tem o documento retirado dentro: sai já, porque a correção pode não ser enviada.
        if ($envelope->status === 'correct') {
            rescue(fn () => app(ProofPackage::class)->forgetOldOriginals($envelope->fresh()));
        }
    }

    public function reorderDocuments(Envelope $envelope, array $ids): void
    {
        DB::transaction(function () use ($envelope, $ids) {
            $envelope->lockStatus();
            $this->assertDocumentsEditable($envelope);
            $before = $envelope->documents()->pluck('id')->all();
            foreach (array_values($ids) as $i => $id) {
                $envelope->documents()->whereKey($id)->update(['order' => $i + 1]);
            }
            if ($envelope->documents()->pluck('id')->all() !== $before) {
                $this->logDocumentCorrection($envelope, 'mudou a ordem dos documentos');
            }
        });
    }

    /**
     * Na correção, toda mudança nos documentos fica na trilha. É também o que impede desistir dela depois
     * (canCancelCorrection): sem isso, o mesmo link passaria a mostrar outro contrato sem ninguém ser avisado. Quem ainda não
     * assinou lê e aceita de novo.
     */
    protected function logDocumentCorrection(Envelope $envelope, string $what): void
    {
        if ($envelope->status === 'correct') {
            $this->audit->log($envelope, 'envelope_corrected', 'Correção: '.(auth()->user()?->name ?? 'O remetente').' '.$what);
            foreach ($envelope->recipients()->whereNotIn('status', ['signed', 'completed', 'declined'])->get() as $r) {
                $r->update($this->dropAgreement($r));
            }
        }
    }

    /**
     * Tira o que a pessoa deu depois de ler: o aceite do termo, o desenho, a rubrica e a confirmação aberta no WhatsApp. Vale
     * para aquele documento e aquele papel; se um deles muda na correção, ela confirma de novo. A identidade (fotos, CPF e
     * documentos enviados) é dela e continua.
     *
     * @return array<string, null> o que gravar no destinatário
     */
    protected function dropAgreement(Recipient $r): array
    {
        $r->fields()->whereIn('type', ['signature', 'initials'])->update(['value' => null, 'filled_at' => null]);
        app(WhatsAppSigning::class)->withdraw($r);

        return array_fill_keys(['consent_at', 'signature_type', 'signature_path', 'signature_hash', 'initials_path', 'initialed_at'], null);
    }

    /** O papel ou a rubrica que a pessoa leu antes de aceitar deixou de ser o pedido. */
    protected static function roleChanged(Recipient $r, array $data): bool
    {
        $after = (clone $r)->fill($data);

        return $after->signAsLabel() !== $r->signAsLabel() || $after->initialsAllPages() !== $r->initialsAllPages();
    }

    /**
     * Sincroniza destinatários. Cada item: id?, type, name, email, role_name, routing_order, access_code?,
     * phone?, channel?, auth_method? ou auth_methods? (forma de autenticação, ou várias desde 28/11/2026: só para quem
     * assina; ausente mantém a atual; a combinação passa por Recipient::normalizeAuth),
     * require_tax_id? (pedir o CPF ou CNPJ antes de assinar: só para quem assina; ausente mantém a atual e, em quem
     * entra agora, fica sem decisão: não é perguntado; Preparar sempre manda, marcado por padrão), contact_id? (contato
     * da agenda escolhido nas sugestões de Preparar; só um contato da conta do envelope) e save_contact? ("Adicionar aos
     * contatos"); ausentes mantêm os atuais. A ligação com a agenda acontece no envio (ContactBook::remember).
     *
     * @param  array<int, array<string,mixed>>  $items
     * @return list<int> os ids, na ordem de $items
     */
    public function syncRecipients(Envelope $envelope, array $items, bool $signingOrder): array
    {
        $this->assertEditable($envelope);
        // Contatos escolhidos que são mesmo da conta do envelope (e não foram excluídos).
        $contactIds = collect($items)->pluck('contact_id')->map(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) ?: null)->filter()->unique()->values();
        $contacts = $contactIds->isEmpty() ? [] : Contact::query()->where('account_id', $envelope->account_id)->whereIn('id', $contactIds)->pluck('id')->all();
        // Correção com assinaturas: ninguém pendente passa à frente de quem já assinou (a ordem mínima é a do último que
        // assinou; a mesma ordem vale como "em paralelo").
        $floor = $envelope->status === 'correct' ? max(1, (int) $envelope->recipients()->whereIn('status', ['signed', 'completed'])->max('routing_order')) : 1;

        return DB::transaction(function () use ($envelope, $items, $signingOrder, $contacts, $floor) {
            // O mesmo pedido chegando duas vezes (rede que cai, duas abas): se o primeiro já enviou, este não mexe em ninguém.
            $envelope->lockStatus();
            $this->assertEditable($envelope);
            $keep = [];
            foreach (array_values($items) as $i => $item) {
                $data = [
                    'type' => $item['type'] ?? 'signer',
                    'name' => $item['name'] ?? null,
                    'email' => isset($item['email']) ? mb_strtolower(trim($item['email'])) : null,
                    'role_name' => $item['role_name'] ?? null,
                    'routing_order' => $signingOrder ? max($floor, (int) ($item['routing_order'] ?? $i + 1)) : 1,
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
                // Formas de autenticação (link pessoal, assinatura na tela, token por e-mail, SMS ou WhatsApp, documento pessoal,
                // selfie): só quem assina. auth_method guarda a principal (a primeira etapa) e auth_methods, a lista quando há
                // mais de uma; sem nenhuma válida, o link pessoal (o padrão de Preparar).
                if (array_key_exists('auth_methods', $item) || array_key_exists('auth_method', $item)) {
                    $list = is_array($item['auth_methods'] ?? null) ? $item['auth_methods'] : [$item['auth_method'] ?? null];
                    $methods = Recipient::normalizeAuth($list) ?: ['link'];
                    $isSigner = in_array($data['type'], Recipient::SIGNER_TYPES, true);
                    $data['auth_method'] = $isSigner ? $methods[0] : null;
                    if (Recipient::storesAuthList()) {
                        $data['auth_methods'] = $isSigner && count($methods) > 1 ? $methods : null;
                    }
                }
                // Contato da agenda (Preparar): o escolhido nas sugestões e a opção "Adicionar aos contatos" (nula: sem decisão).
                if (array_key_exists('contact_id', $item)) {
                    $id = filter_var($item['contact_id'], FILTER_VALIDATE_INT) ?: null;
                    $data['contact_id'] = in_array($id, $contacts, true) ? $id : null;
                }
                if (array_key_exists('save_contact', $item)) {
                    $data['save_contact'] = $item['save_contact'] === null ? null : filter_var($item['save_contact'], FILTER_VALIDATE_BOOLEAN);
                }
                $signer = in_array($data['type'], Recipient::SIGNER_TYPES, true);
                $recipient = ! empty($item['id']) ? $envelope->recipients()->whereKey($item['id'])->first() : null;
                // Rascunho e modelo: o celular pela metade fica à parte, só para Preparar mostrá-lo como a pessoa o deixou.
                if (array_key_exists('phone', $item)) {
                    $half = ! $data['phone'] && $envelope->isDraft() ? (Str::limit(trim((string) $item['phone']), 30, '') ?: null) : null;
                    $data += $half || $recipient?->phone_draft ? ['phone_draft' => $half] : [];
                }
                // O mesmo código digitado de novo (ou remover quem não tem código) não é mudança: o hash fica, a liberação
                // de quem já informou o código continua valendo e a correção não registra troca na trilha.
                if ($recipient && array_key_exists('access_code', $data) && $this->sameAccessCode($recipient, $item['access_code'])) {
                    unset($data['access_code']);
                }
                // Papéis na assinatura ("assinar como"): só quem assina; "Outro" leva o texto livre. Ausente mantém o atual.
                $roles = $recipient && $signer ? $recipient->signAs() : [];
                if (array_key_exists('sign_as', $item)) {
                    $label = Str::limit(trim((string) ($item['sign_as_label'] ?? '')), 60, '');
                    $roles = $signer ? Recipient::cleanSignAs($item['sign_as'], $label) : [];
                    $data['sign_as'] = $roles ?: null;
                    $data['sign_as_label'] = in_array('other', $roles, true) ? $label : null;
                }
                // Testemunha sempre informa o CPF antes de assinar (também quando o pedido não traz os papéis).
                if (in_array('witness', $roles, true)) {
                    $item['require_tax_id'] = true;
                }
                // Rubricar todas as páginas e documentos pedidos: só quem assina. Ausentes mantêm os atuais.
                if (array_key_exists('initials', $item)) {
                    $data['initials'] = $signer && filter_var($item['initials'], FILTER_VALIDATE_BOOLEAN) ? true : null;
                }
                if (array_key_exists('attachment_requests', $item)) {
                    $requests = $signer ? SignerAttachments::normalize($item['attachment_requests']) : [];
                    $data['attachment_requests'] = $requests ?: null;
                }
                if (! $signer) {
                    $data += ['sign_as' => null, 'sign_as_label' => null, 'initials' => null, 'attachment_requests' => null];
                }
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
                    if ($envelope->status === 'correct') {
                        $data = self::withOtherContact($recipient, $data);
                    }
                    $newEmail = ($recipient->email || $data['email']) && ! Notifier::sameEmail($recipient->email, $data['email']);
                    $newPhone = array_key_exists('phone', $data) && $recipient->phone !== $data['phone'];
                    // Já convidado (correção) e mudou o contato que recebe o convite (o e-mail ou, pelo WhatsApp ou SMS, o
                    // celular), o tipo ou a ordem: o link antigo deixa de valer (não fica com o endereço anterior) e ele volta a
                    // "Aguardando" para receber um novo convite na vez dele.
                    $moved = ($data['channel'] ?? $recipient->channel()) === 'email' ? $newEmail : $newPhone;
                    if ($recipient->status !== 'created' && ($moved
                        || (array_key_exists('channel', $data) && $recipient->channel() !== $data['channel'])
                        || $recipient->type !== $data['type'] || (int) $recipient->routing_order !== $data['routing_order'])) {
                        $data += ['status' => 'created', 'token_hash' => null, 'token_expires_at' => null];
                    }
                    $reset = (($data['status'] ?? null) === 'created' && $recipient->status !== 'created') || ! self::samePerson($recipient->name, $data['name']);
                    if ($reset) {
                        // Outra pessoa (ou outro contato): o aceite do termo, o desenho, a rubrica e o que ela digitou nos campos
                        // são de quem estava antes. Com só o nome trocado, o link do convite continua valendo.
                        // O valor, a data e a cidade que vieram no pedido da API são do contrato e continuam; o nome e o CPF ou CNPJ,
                        // só no papel que ainda não tinha ninguém.
                        foreach ($recipient->fields()->where('read_only', false)->get() as $field) {
                            $field->update(['value' => filled($recipient->name) && TemplateVariables::ofPerson($field) ? null : $field->default_value, 'filled_at' => null]);
                        }
                    }
                    if ($reset || self::roleChanged($recipient, $data)) {
                        $data += $this->dropAgreement($recipient);
                    }
                    // O código que saiu para o contato antigo não confirma a pessoa certa.
                    if ($newEmail || $newPhone) {
                        foreach ([EmailCodes::class, SmsCodes::class, WhatsAppCodes::class] as $codes) {
                            app($codes)->cancel('signing', $recipient);
                        }
                    }
                    // Fotos do documento pessoal e a selfie só valem para a pessoa e a forma de autenticação em que foram
                    // tiradas (trocar documento por selfie, ou o contrário, também descarta).
                    if ($recipient->identityDocuments()->exists() && ($reset
                        || (array_key_exists('auth_method', $data) && self::photoMethods($data) !== array_values(array_intersect($recipient->authMethods(), Recipient::PHOTO_METHODS))))) {
                        app(IdDocumentService::class)->forget($recipient);
                    }
                    // CPF ou CNPJ digitado vale para a mesma pessoa: sai quando ela é reiniciada ou o remetente deixa de pedir.
                    if ($recipient->tax_id && ($reset || (array_key_exists('require_tax_id', $data) && $data['require_tax_id'] !== true))) {
                        $data['tax_id'] = null;
                    }
                    // Documentos enviados valem para a mesma pessoa e para os pedidos que continuam na lista com o mesmo nome
                    // (o pedido renomeado é outro documento: o arquivo de antes não vale por ele, nem na trilha).
                    if ($reset) {
                        app(SignerAttachments::class)->forget($recipient);
                    } elseif (array_key_exists('attachment_requests', $data)) {
                        $names = collect(SignerAttachments::requests($recipient))->mapWithKeys(fn ($a) => [$a['id'] => mb_strtolower($a['name'])]);
                        app(SignerAttachments::class)->forget($recipient, collect($data['attachment_requests'] ?? [])
                            ->filter(fn ($a) => $names->get($a['id']) === mb_strtolower($a['name']))->pluck('id')->values()->all());
                    }
                    if ($envelope->status === 'correct') {
                        $this->logCorrection($envelope, $recipient, $data);
                    }
                    $recipient->update($data);
                } else {
                    $recipient = $envelope->recipients()->create($data);
                    if ($envelope->status === 'correct') {
                        $this->audit->log($envelope, 'recipient_added', 'Correção: '.auth()->user()?->name." incluiu {$recipient->name} [{$recipient->contactLabel()}]".$this->roleSuffix($recipient), $recipient);
                    }
                }
                $keep[] = $recipient->id;
            }
            $removed = $envelope->recipients()->whereNotIn('id', $keep)->whereNotIn('status', ['signed', 'completed', 'declined']);
            // Quem sai do envelope leva as fotos do documento pessoal e os documentos enviados: a exclusão em massa apagaria
            // só os registros (chave estrangeira), e os arquivos cifrados ficariam no armazenamento sem dono.
            foreach ((clone $removed)->get() as $gone) {
                if ($gone->identityDocuments()->exists()) {
                    app(IdDocumentService::class)->forget($gone);
                }
                app(SignerAttachments::class)->forget($gone);
                if ($envelope->status === 'correct') {
                    $this->audit->log($envelope, 'recipient_removed', 'Correção: '.auth()->user()?->name." retirou {$gone->name} [{$gone->contactLabel()}] do envelope");
                }
            }
            $removed->delete();
            $envelope->update(['signing_order_enabled' => $signingOrder]);

            return $keep;
        });
    }

    /**
     * Na correção, Preparar manda só o contato da forma de envio. O outro, que a API ou o app tinha guardado, continua com a mesma
     * pessoa: ninguém o tirou, e a trilha não registra uma troca que não houve.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected static function withOtherContact(Recipient $r, array $data): array
    {
        if (! self::samePerson($r->name, $data['name']) || $r->channel() !== ($data['channel'] ?? $r->channel())) {
            return $data;
        }
        if ($r->channel() !== 'email') {
            $data['email'] ??= $r->phone === ($data['phone'] ?? $r->phone) ? $r->email : null;
        } elseif (array_key_exists('phone', $data) && ! array_intersect($r->authMethods(), ['sms', 'whatsapp'])) {
            $data['phone'] ??= Notifier::sameEmail($r->email, $data['email']) ? $r->phone : null;
        }

        return $data;
    }

    /** O mesmo nome, sem contar acento, maiúscula nem espaço a mais: corrigir a grafia não apaga o que a pessoa já fez. */
    protected static function samePerson(?string $before, ?string $after): bool
    {
        $plain = fn (?string $name) => mb_strtolower(Str::ascii(Str::squish((string) $name)));

        return $plain($before) === $plain($after);
    }

    /** O código pedido (texto digitado; vazio/nulo = sem código) é o que o destinatário já tem. */
    protected function sameAccessCode(Recipient $recipient, mixed $code): bool
    {
        $code = is_string($code) ? trim($code) : '';
        if (! $recipient->access_code || $code === '') {
            return ! $recipient->access_code && $code === '';
        }
        try {
            return Hash::check($code, $recipient->access_code);
        } catch (\RuntimeException) {
            return false; // valor gravado fora do formato bcrypt: o novo código substitui
        }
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
        return $this->sendErrorsOf($envelope->load(['documents', 'recipients.fields']));
    }

    /**
     * As mesmas pendências com os documentos e os destinatários que já estão no objeto: o envio em massa confere assim cada
     * linha da planilha, antes de o envelope existir.
     *
     * @return list<string>
     */
    public function sendErrorsOf(Envelope $envelope): array
    {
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
        $byWhatsApp = $envelope->recipients->filter(fn (Recipient $r) => $r->channel() === 'whatsapp' && ! $r->isDone());
        if ($byWhatsApp->isNotEmpty()) {
            $wa = app(WhatsAppService::class)->senderOptions($envelope->account);
            if (! $wa['available'] || ! $wa['invite']) {
                $errors[] = 'O envio pelo WhatsApp não está disponível. Use o e-mail como forma de envio.';
            } elseif ($wa['remaining'] !== null && $wa['remaining'] < $byWhatsApp->count()) {
                $errors[] = 'O limite mensal de mensagens por WhatsApp do seu plano não comporta os convites deste envelope. Use o e-mail como forma de envio ou fale com o administrador da conta.';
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
        // Os códigos de quem assina também saem da cota: cabem os convites e um código para cada um, ou o envelope não sai.
        foreach (['whatsapp' => [$byWhatsApp, WhatsAppService::class, 'mensagens por WhatsApp'], 'sms' => [$bySms, SmsService::class, 'SMS']] as $channel => [$invited, $service, $what]) {
            $codes = $envelope->recipients->reject(fn (Recipient $r) => $r->isDone())->sum(fn (Recipient $r) => $r->codesBy($channel));
            $left = $codes ? app($service)->quota($envelope->account)['remaining'] : null;
            if ($left !== null && $left > 0 && $left >= $invited->count() && $left < $invited->count() + $codes) {
                $errors[] = "O limite mensal de {$what} do seu plano não comporta os convites e os códigos deste envelope. Escolha outra forma de autenticação ou fale com o administrador da conta.";
            }
        }
        // Sem forma de autenticação (destinatário criado pela API sem auth_method ou anterior a ela): assina pelo campo
        // posicionado no documento, como antes. Com ela, a assinatura vai para a trilha de assinaturas (sem campos).
        foreach ($envelope->recipients->whereIn('type', Recipient::SIGNER_TYPES) as $r) {
            if (! $r->isDone() && ! $r->authMethods() && $r->fields->where('type', 'signature')->isEmpty()) {
                $errors[] = "Escolha a forma de autenticação de {$r->name}.";
            }
        }
        $pending = $envelope->recipients->reject(fn (Recipient $r) => $r->isDone());
        foreach ($pending->filter(fn (Recipient $r) => $r->usesMobileToken() && ! $r->phone) as $r) {
            $errors[] = "Informe o celular de {$r->name} para o código de assinatura.";
        }
        // Token por e-mail: vai para o e-mail da forma de envio (quem recebe pelo celular não tem e-mail no envelope).
        foreach ($pending->filter(fn (Recipient $r) => $r->hasAuth('email') && ($r->channel() !== 'email' || ! $r->email)) as $r) {
            $errors[] = "O código por e-mail de {$r->name} exige o e-mail como forma de envio.";
        }
        // Envelope do Aceite via WhatsApp (item do menu lateral, 12/12/2026): quem assina, assina pelo WhatsApp (com o documento pessoal,
        // se marcado), nunca por outra forma.
        if ($envelope->sign_mode === 'whatsapp') {
            foreach ($pending->filter(fn (Recipient $r) => $r->signs() && ! $r->hasAuth('whatsapp_sign')) as $r) {
                $errors[] = "No envio pelo WhatsApp, {$r->name} assina pelo WhatsApp: marque a Assinatura pelo WhatsApp.";
            }
        }
        // Assinatura pelo WhatsApp: só o caso simples (um documento, nada a preencher, WhatsApp como forma de envio).
        foreach ($pending->filter(fn (Recipient $r) => $r->hasAuth('whatsapp_sign')) as $r) {
            array_push($errors, ...app(WhatsAppSigning::class)->errors($envelope, $r));
        }
        $methods = $pending->toBase()->flatMap(fn (Recipient $r) => $r->authMethods())->intersect(['sms', 'whatsapp', 'document', 'selfie', 'whatsapp_sign'])->unique();
        $auth = $methods->isNotEmpty() ? $this->authOptions($envelope->account) : [];
        foreach (['sms' => 'O código por SMS', 'whatsapp' => 'O código pelo WhatsApp', 'document' => 'A autenticação por documento pessoal', 'selfie' => 'A autenticação por selfie com documento', 'whatsapp_sign' => 'A assinatura pelo WhatsApp'] as $method => $name) {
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
        // Documento pessoal e selfie seguem o plano (fora do gratuito desde 30/11/2026): fora do plano, o motivo diz o plano
        // mais barato que tem (PlanLocks); desligadas pelo Superadmin na conta ou no usuário, não fala em plano. Sem
        // ninguém logado (fila, envio em massa), vale o que a conta tem.
        $user = auth()->user();
        $photo = function (string $key) use ($user, $account): ?string {
            $fm = app(FeatureManager::class);
            if ($user ? $fm->enabled($key, $user) : $fm->enabledForAccount($key, $account)) {
                return null;
            }
            $plan = $user ? (PlanLocks::for($user)[$key] ?? null) : null;
            $level = $fm->explain($key, $user ?? $account)['level'];

            return match (true) {
                $plan !== null => "faz parte do plano {$plan}.",
                $level === 'plan' => 'não está incluída no seu plano.',
                default => 'não está liberada para a sua conta.',
            };
        };
        $document = match (true) {
            // Sem dependência no servidor: sem o reconhecimento pelo texto (OCR) desde 16/11/2026; a conferência mínima
            // de 02/12/2026 (luz, forma de documento e nitidez) é só GD.
            ($why = $photo('auth_document')) !== null => ['available' => false, 'reason' => $why],
            default => ['available' => true, 'reason' => null],
        };
        $selfie = match (true) {
            ($why = $photo('auth_selfie')) !== null => ['available' => false, 'reason' => $why],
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
            'whatsapp_sign' => app(WhatsAppSigning::class)->availability($account),
        ];
    }

    /** Correções enviadas por hora em cada envelope. */
    public const CORRECTIONS_PER_HOUR = 5;

    /**
     * Cada correção avisa de novo quem está na vez, sem o intervalo do Reenviar: a pessoa precisa saber que pode assinar. Conferido
     * antes de gravar o que mudou, para a trilha não contar duas vezes o que a nova tentativa manda de novo.
     */
    public function assertCorrectionLimit(Envelope $envelope): void
    {
        $corrections = "envelope-corrections:{$envelope->id}";
        if ($envelope->status === 'correct' && RateLimiter::tooManyAttempts($corrections, self::CORRECTIONS_PER_HOUR)) {
            throw ValidationException::withMessages(['envelope' => 'Este envelope já teve '.self::CORRECTIONS_PER_HOUR.' correções enviadas na última hora, e cada uma avisa todos de novo. Envie a partir das '
                .Dates::local(now()->addSeconds(RateLimiter::availableIn($corrections))->addMinute()->startOfMinute())->format('H:i').'.']);
        }
    }

    public function send(Envelope $envelope): void
    {
        if (! in_array($envelope->status, ['created', 'correct'], true)) {
            throw ValidationException::withMessages(['envelope' => 'Este envelope já foi enviado.']);
        }
        if ($errors = $this->sendErrors($envelope)) {
            throw ValidationException::withMessages(['envelope' => $errors]);
        }
        $corrected = $envelope->status === 'correct';
        $corrections = "envelope-corrections:{$envelope->id}";
        $this->assertCorrectionLimit($envelope);
        // A correção não é um envelope novo: não conta de novo no limite do mês (com o limite cheio, travaria o reenvio).
        if (! $corrected) {
            $this->assertMonthlyLimit($envelope);
        }

        // O SHA-256 original é o do arquivo que se baixa em Documento original. A correção que trocou documentos o muda; com os
        // mesmos documentos, fica o de antes.
        $original = app(ProofPackage::class)->keepOriginal($envelope);
        // Envio uma vez só: a troca da situação é atômica, então dois pedidos ao mesmo tempo (clique duplo, nova tentativa
        // da API) não registram o envio duas vezes na trilha nem disparam o webhook envelope.sent em dobro. Na mesma
        // transação da gravação: se ela falhar, o envelope continua como estava (nunca "enviado" sem convites).
        DB::transaction(function () use ($envelope, $corrected, $original) {
            // Uma hora só para o envio e para a cobrança dele: na virada do mês, os dois ficam no mesmo.
            $sentAt = $envelope->sent_at ?? now();
            if ($envelope->newQueryWithoutScopes()->whereKey($envelope->getKey())->where('status', $envelope->status)->update(['status' => 'sent']) !== 1) {
                throw ValidationException::withMessages(['envelope' => 'Este envelope já foi enviado.']);
            }
            // Conferido de novo com a conta travada: dois envios ao mesmo tempo com um só no saldo não passam os dois.
            if (! $corrected && $envelope->account) {
                $this->lockAccount($envelope);
                app(UsageBilling::class)->record($envelope, $this->assertMonthlyLimit($envelope), $sentAt);
            }
            $envelope->forceFill([
                'status' => 'sent',
                'sent_at' => $sentAt,
                'status_changed_at' => now(),
                // O dia do prazo vale inteiro (Envelope::deadline).
                'expires_at' => $envelope->expire_enabled ? Dates::local(now()->addDays($envelope->expire_after_days))->endOfDay()->utc() : null,
                // Novo prazo (envio ou reenvio corrigido): o aviso "expira em breve" vale para ele.
                'expire_warned' => false,
                'original_sha256' => $original,
                // Sugestões da IA (Preencher com IA) só valem até o envio: nada do que ela leu fica guardado depois dele.
                'ai_extraction' => null,
            ])->save();
        });

        if ($corrected) {
            RateLimiter::hit($corrections, 3600);
            rescue(fn () => app(ProofPackage::class)->forgetOldOriginals($envelope->fresh()));
        }
        $this->audit->log($envelope, $corrected ? 'corrected' : 'sent', $corrected ? 'O envelope foi corrigido e reenviado' : 'O envelope foi enviado', null, ['expires_at' => $envelope->expires_at?->toIso8601String()], $envelope->original_sha256);
        $this->webhooks->envelope($envelope, 'envelope.sent');
        $this->activateRoutingOrder($envelope, corrected: $corrected);
        // Funil: o 1º envelope enviado a outra pessoa (a correção e o envio só para si não contam).
        if (! $corrected && $envelope->recipients->contains(fn (Recipient $r) => ! Notifier::sameEmail($r->email, $envelope->sender?->email))) {
            ConversionTracker::safely(fn (ConversionTracker $t) => $t->record($envelope->account, 'ativacao', 'primeiro'));
        }
        // Sino dos administradores: 80% e 100% dos envelopes do mês do plano (uma vez por mês).
        app(AccountAlerts::class)->usage($envelope->account);
    }

    /**
     * Ativa (envia) os destinatários da menor ordem pendente. Sem mais ninguém, pede a conclusão à fila (CompleteEnvelope): quem
     * assinou por último vê "Finalizando o documento…", que se atualiza sozinho. O pedido que se perder a rotina
     * envelopes:process-schedules refaz.
     */
    public function activateRoutingOrder(Envelope $envelope, bool $corrected = false): void
    {
        // Recusado, anulado, expirado ou em correção nesse meio-tempo: ninguém mais é chamado e nada é concluído.
        if (! in_array($envelope->newQueryWithoutScopes()->whereKey($envelope->getKey())->value('status'), Envelope::SIGNABLE, true)) {
            return;
        }
        $envelope->load('recipients');
        $pending = $envelope->recipients->filter(fn (Recipient $r) => $r->needsAction() && ! $r->isDone());

        if ($pending->isEmpty()) {
            try {
                CompleteEnvelope::dispatch($envelope->id);
            } catch (\Throwable $e) {
                // A assinatura já está registrada e vale: a falha em pedir a conclusão não chega a quem assinou.
                report($e);
            }

            return;
        }

        $order = $pending->min('routing_order');
        // Vez de outra ordem ou correções enviadas: o teto de lembretes automáticos (reminder_max) recomeça para quem
        // passa a estar na vez. Antes, a primeira ordem podia gastar todos e a seguinte não recebia nenhum.
        $newTurn = $corrected || (int) $order !== (int) $envelope->current_routing_order;
        $envelope->update(['current_routing_order' => $order] + ($newTurn ? ['reminders_sent' => 0] : []));

        foreach ($pending->where('routing_order', $order) as $r) {
            // Na correção, "Corrigido:" só para quem já tinha recebido o convite; destinatário novo (ou com o e-mail
            // trocado, que voltou a "Aguardando") nunca viu a versão anterior e recebe o convite normal.
            $alreadyInvited = $r->status !== 'created';
            // Convite uma vez só: a troca "created" → "sent" é atômica, então duas assinaturas simultâneas da ordem
            // anterior não mandam dois convites (o segundo token invalidaria o link do primeiro).
            $claimed = $corrected || ($r->status === 'created'
                && Recipient::whereKey($r->id)->where('status', 'created')
                    ->whereIn('envelope_id', Envelope::withoutGlobalScopes()->whereKey($envelope->getKey())->whereIn('status', Envelope::SIGNABLE)->select('id'))
                    ->update(['status' => 'sent', 'sent_at' => now()]) === 1);
            if ($claimed) {
                // Correção de quem já tinha o convite: o link anterior continua abrindo (quem trocou de contato, tipo ou
                // ordem já o perdeu em syncRecipients).
                $r->setRelation('envelope', $envelope); // com o prazo que acabou de ser gravado
                $token = $corrected && $alreadyInvited ? $r->repeatToken() : $r->issueToken();
                $r->update(['status' => $r->status === 'created' ? 'sent' : $r->status, 'sent_at' => now()]);
                $this->notifier->invitation($envelope, $r, $token, corrected: $corrected && $alreadyInvited);
                $this->webhooks->envelope($envelope, 'recipient.sent', $r);
                // Destinatário que é usuário da conta: "documento para você assinar" no sino dele.
                app(EnvelopeAlerts::class)->actionRequired($envelope, $r, $corrected);
            }
        }
    }

    /**
     * Minutos entre dois avisos à mesma pessoa pelo Reenviar e pelo Lembrar: repetida, a mensagem incomoda quem recebe, gasta a
     * cota e é o que mais faz o WhatsApp bloquear o número.
     */
    public const RESEND_MINUTES = 5;

    /**
     * Por que esta pessoa não recebe outro aviso agora (null: recebe). Conta o último que saiu: convite, reenvio ou lembrete,
     * também o automático. O que não chegou não conta: quem corrigiu o problema reenvia na hora.
     */
    protected function noticeBlocked(Envelope $envelope, Recipient $r): ?string
    {
        $notices = app(QueuedNotices::class);
        if ($notices->isWaiting($r)) {
            return "O aviso de {$r->name} ainda está na fila por ".$r->channelLabel().' e sai sozinho, sem precisar reenviar.';
        }
        $last = collect([$r->sent_at, $envelope->last_reminder_at])->filter()->max();
        $from = $last?->copy()->addMinutes(self::RESEND_MINUTES)->startOfMinute();

        return $from?->isFuture() && ! $notices->lastFailed($r) ? "{$r->name} recebeu um aviso agora há pouco. Tente de novo a partir das ".Dates::local($from)->format('H:i').'.' : null;
    }

    /** Reserva o aviso desta pessoa: dois pedidos ao mesmo tempo (duas abas, clique duplo na API) mandam um só. */
    protected function claimNotice(Recipient $r): bool
    {
        $claimed = Recipient::whereKey($r->id)->when($r->sent_at, fn ($q, $at) => $q->where('sent_at', $at), fn ($q) => $q->whereNull('sent_at'))->update(['sent_at' => now()]) === 1;
        $r->refresh();

        return $claimed;
    }

    /**
     * Reenvia o convite a quem está na vez.
     *
     * @return array{sent: bool, held: string|null} se o convite saiu para alguém e o que dizer no lugar de "reenviado", quando o canal
     *                                              de alguém não envia agora (NotificationCatalog::held)
     */
    public function resend(Envelope $envelope): array
    {
        if (! $envelope->isInProgress()) {
            throw ValidationException::withMessages(['envelope' => 'Só é possível reenviar envelopes em curso.']);
        }
        if ($envelope->status === 'correct') {
            // Em correção o link mostra "em correção": o novo convite ("Corrigido:") sai ao enviar as correções.
            throw ValidationException::withMessages(['envelope' => 'Envie as correções para reenviar o envelope.']);
        }
        // Alguém nunca foi chamado (o processo caiu logo depois de uma assinatura ou no meio dos convites): chama agora.
        $resumed = $this->resumeOrder($envelope);
        $envelope->load('recipients');
        if (! $envelope->recipients->contains(fn (Recipient $r) => $r->needsAction() && ! $r->isDone())) {
            throw ValidationException::withMessages(['envelope' => 'Todos já assinaram. O documento final está sendo montado e chega em instantes.']);
        }
        $notices = app(QueuedNotices::class);
        [$sent, $queued, $blocked, $held] = [0, 0, null, []];
        foreach ($envelope->recipients as $r) {
            if (! $r->needsAction() || $r->isDone() || $r->routing_order !== $envelope->current_routing_order) {
                continue;
            }
            $obstacle = $notices->obstacle($envelope, $r, 'signing_invite'); // antes de enviar: este mesmo aviso gasta a cota
            // Novo convite: o próximo lembrete conta a partir dele (sent_at), senão poderia sair logo depois.
            if (($why = $this->noticeBlocked($envelope, $r)) || (! $this->claimNotice($r) && $why = $this->noticeBlocked($envelope, $r))) {
                $blocked ??= $why;
                // Com o canal parado, o aviso de antes ainda está na fila: a pessoa também não recebeu.
                if ($obstacle === 'waiting' && $notices->isWaiting($r)) {
                    $held[$r->channel()][$obstacle][] = $r->name;
                }

                continue;
            }
            $this->notifier->invitation($envelope, $r, $r->repeatToken(), resent: true);
            if ($obstacle) {
                $held[$r->channel()][$obstacle][] = $r->name;
                $queued += (int) ($obstacle === 'waiting');
            } else {
                $sent++;
            }
        }
        // Nenhum aviso novo saiu nem vai sair: a recusa diz por quê.
        $refused = array_filter($held, fn (array $problems) => array_diff_key($problems, ['waiting' => true]));
        if (! $sent && ! $queued && ($refused || ($blocked && ! $resumed))) {
            throw ValidationException::withMessages(['envelope' => $refused ? NotificationCatalog::held($held) : $blocked]);
        }

        return ['sent' => $sent > 0 || ($resumed && ! $held), 'held' => $held ? NotificationCatalog::held($held, resent: $sent ? $envelope->subject : null) : null];
    }

    /**
     * Retoma o envelope com alguém que nunca foi chamado: ninguém da vez atual falta assinar, mas há quem falte depois, ou parte
     * da vez atual ficou sem o convite. Acontece quando o processo é interrompido logo depois de gravar a assinatura ou no meio
     * dos convites. true: quem faltava foi chamado.
     */
    public function resumeOrder(Envelope $envelope): bool
    {
        $pending = $envelope->recipients()->get()->filter(fn (Recipient $r) => $r->needsAction() && ! $r->isDone());
        $turn = $pending->where('routing_order', $envelope->current_routing_order);
        if (! in_array($envelope->status, Envelope::SIGNABLE, true) || $pending->isEmpty() || ($turn->isNotEmpty() && ! $turn->contains('status', 'created'))) {
            return false;
        }
        $this->activateRoutingOrder($envelope);

        return true;
    }

    /**
     * Lembrete agora para uma pessoa só (Lembrar, na página do envelope): o convite de novo, pela forma de envio dela,
     * com o texto de lembrete. Só para quem falta assinar na vez atual; o link do convite continua valendo, como no
     * lembrete automático.
     *
     * @return string|null o que dizer no lugar de "enviado", quando o canal da pessoa está parado e o lembrete espera na fila
     */
    public function remind(Envelope $envelope, Recipient $recipient): ?string
    {
        if (! $envelope->isInProgress() || $envelope->status === 'correct') {
            throw ValidationException::withMessages(['envelope' => $envelope->status === 'correct' ? 'Envie as correções para lembrar os destinatários.' : 'Só é possível lembrar em envelopes em curso.']);
        }
        if ($recipient->envelope_id !== $envelope->id || ! $recipient->needsAction() || $recipient->isDone() || $recipient->routing_order !== $envelope->current_routing_order) {
            throw ValidationException::withMessages(['envelope' => 'Esta pessoa não está aguardando para assinar agora.']);
        }
        $first = $recipient->status === 'created';
        $obstacle = app(QueuedNotices::class)->obstacle($envelope, $recipient, $first ? 'signing_invite' : 'signing_reminder'); // antes: este aviso gasta a cota
        // Ainda sem o primeiro convite (o processo caiu no meio do envio): é ele que sai, e não um lembrete.
        if (! $first || ! $this->resumeOrder($envelope)) {
            if (($why = $this->noticeBlocked($envelope, $recipient)) || (! $this->claimNotice($recipient) && $why = $this->noticeBlocked($envelope, $recipient))) {
                throw ValidationException::withMessages(['envelope' => $why]);
            }
            $this->notifier->invitation($envelope, $recipient, $recipient->repeatToken(), reminder: true);
        }
        if (! $obstacle) {
            return null;
        }
        $held = NotificationCatalog::held([$recipient->channel() => [$obstacle => [$recipient->name]]], reminder: ! $first);

        return $obstacle === 'waiting' ? $held : throw ValidationException::withMessages(['envelope' => $held]);
    }

    /**
     * Desistir da correção (página do envelope): enquanto nada foi mudado, o envelope volta a ficar em curso como
     * estava, com os mesmos links (a correção não troca links: só o envio das correções troca).
     */
    public function canCancelCorrection(Envelope $envelope): bool
    {
        if ($envelope->status !== 'correct') {
            return false;
        }
        $started = $envelope->auditEvents()->where('action', 'correction_started')->max('id');

        return ! $started || ! $envelope->auditEvents()->where('id', '>', $started)
            ->whereIn('action', ['recipient_corrected', 'recipient_added', 'recipient_removed', 'envelope_corrected'])->exists();
    }

    public function cancelCorrection(Envelope $envelope): void
    {
        if (! $this->canCancelCorrection($envelope)) {
            throw ValidationException::withMessages(['envelope' => $envelope->status === 'correct'
                ? 'A correção já mudou o envelope: envie as correções para os destinatários voltarem a assinar.'
                : 'Este envelope não está em correção.']);
        }
        DB::transaction(function () use ($envelope) {
            if ($envelope->lockStatus() !== 'correct') {
                throw ValidationException::withMessages(['envelope' => 'Este envelope não está em correção.']);
            }
            $envelope->update(['status' => $envelope->delivered_at ? 'delivered' : 'sent', 'status_changed_at' => now()]);
            $this->audit->log($envelope, 'correction_canceled', (auth()->user()?->name ?? 'O remetente').' desistiu da correção sem mudar nada');
        });
        // O convite que esperava a correção pode ter vencido ou falhado nesse tempo: quem está na vez e não o recebeu é chamado de novo.
        // Com folga: a falha de minutos antes de a correção abrir ainda não tinha ido ao sino (notifications:sweep, a cada 5 minutos).
        $started = $envelope->auditEvents()->where('action', 'correction_started')->latest('id')->first()?->created_at?->copy()->subMinutes(10);
        foreach ($envelope->load('recipients')->recipients as $r) {
            if ($r->status !== 'created' && $r->needsAction() && ! $r->isDone() && $r->routing_order === $envelope->current_routing_order && app(QueuedNotices::class)->lastFailed($r, $started)) {
                $this->notifier->invitation($envelope, $r->setRelation('envelope', $envelope), $r->repeatToken());
            }
        }
    }

    /** Prazo vencido sem todas as assinaturas. false: alguém concluiu, recusou, anulou ou abriu a correção antes. */
    public function expire(Envelope $envelope): bool
    {
        return DB::transaction(function () use ($envelope) {
            // Todos assinaram até o último minuto do prazo: a conclusão está na fila.
            if (! in_array($envelope->lockStatus(), Envelope::SIGNABLE, true) || $envelope->recipients()->get()->every(fn (Recipient $r) => ! $r->needsAction() || $r->isDone())) {
                return false;
            }
            $envelope->update(['status' => 'expired', 'status_changed_at' => now()]);
            $this->audit->log($envelope, 'expired', 'O envelope expirou sem ser concluído');

            return true;
        });
    }

    public function void(Envelope $envelope, string $reason): void
    {
        DB::transaction(function () use ($envelope, $reason) {
            $envelope->lockStatus();
            if (! $envelope->isInProgress()) {
                throw ValidationException::withMessages(['envelope' => $envelope->status === 'completed'
                    ? 'Este envelope acabou de ser concluído e não pode mais ser anulado.'
                    : 'Só é possível anular envelopes em curso.']);
            }
            $envelope->forceFill(['status' => 'voided', 'voided_at' => now(), 'status_changed_at' => now(), 'void_reason' => mb_substr($reason, 0, 200)])->save();
            $this->audit->log($envelope, 'voided', 'O envelope foi anulado. Motivo: '.$envelope->void_reason);
        });
        $envelope->load('recipients');
        // Só quem já foi notificado recebe o aviso, uma vez por e-mail (o remetente que anulou não recebe).
        $notified = [$envelope->watcher()?->email];
        foreach ($envelope->recipients as $r) {
            if (in_array($r->status, ['sent', 'delivered', 'signed'], true)
                && ! collect($notified)->contains(fn ($email) => Notifier::sameEmail($email, $r->email))) {
                $notified[] = $r->email;
                $this->notifier->voided($envelope, $r);
            }
            // O link continua abrindo, só para dizer que o documento foi anulado (SigningService::showsDocument): quem recebe
            // pelo celular não tem outro aviso.
        }
        $this->webhooks->envelope($envelope, 'envelope.voided');
        app(EnvelopeAlerts::class)->voided($envelope, auth()->user());
    }

    /**
     * Volta o envelope para edição, também depois de alguém assinar (como a Clicksign e a Docusign): quem já assinou fica
     * travado e mantém a assinatura; os pendentes podem ser trocados, retirados ou incluídos, e o prazo, os lembretes e a
     * mensagem mudam. Os documentos só mudam enquanto ninguém assinou (assertDocumentsEditable). Durante a correção
     * ninguém assina; ao enviar, os pendentes da vez recebem o convite de novo.
     */
    public function correct(Envelope $envelope): void
    {
        DB::transaction(function () use ($envelope) {
            $envelope->lockStatus();
            if (! in_array($envelope->status, Envelope::SIGNABLE, true)) {
                throw ValidationException::withMessages(['envelope' => $envelope->status === 'completed'
                    ? 'Este envelope acabou de ser concluído e não pode mais ser corrigido.'
                    : 'Só é possível corrigir envelopes em curso.']);
            }
            // Todos já assinaram e o documento final está sendo gerado: não há mais o que corrigir.
            if ($envelope->recipients()->get()->every(fn (Recipient $r) => ! $r->needsAction() || $r->isDone())) {
                throw ValidationException::withMessages(['envelope' => 'Todos já assinaram: o documento está sendo finalizado.']);
            }
            $envelope->update(['status' => 'correct', 'status_changed_at' => now()]);
            $this->audit->log($envelope, 'correction_started', (auth()->user()?->name ?? 'O remetente').' abriu o envelope para correção');
        });
    }

    /**
     * As formas com fotos (documento pessoal, selfie) de um destinatário a gravar: trocar esse conjunto descarta as
     * fotos já tiradas.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    protected static function photoMethods(array $data): array
    {
        return array_values(array_intersect(Recipient::normalizeAuth($data['auth_methods'] ?? [$data['auth_method'] ?? null]), Recipient::PHOTO_METHODS));
    }

    /** Já há assinatura no envelope (em correção, os documentos ficam travados). */
    public function hasSignatures(Envelope $envelope): bool
    {
        return $envelope->recipients()->whereIn('status', ['signed', 'completed'])->exists();
    }

    /**
     * Registra na trilha o que a correção mudou num destinatário que ainda não assinou: quem mudou, o quê, de e para
     * (celulares sempre parcialmente ocultos).
     *
     * @param  array<string, mixed>  $data
     */
    protected function logCorrection(Envelope $envelope, Recipient $r, array $data): void
    {
        $changes = [];
        $text = fn ($v) => is_string($v) && trim($v) !== '' ? trim($v) : '—';
        if (array_key_exists('name', $data) && $text($data['name']) !== $text($r->name)) {
            $changes[] = 'nome de '.$text($r->name).' para '.$text($data['name']);
        }
        if (array_key_exists('email', $data) && ! Notifier::sameEmail($r->email, $data['email']) && ($r->email || $data['email'])) {
            $changes[] = 'e-mail de '.$text($r->email).' para '.$text($data['email']);
        }
        if (array_key_exists('phone', $data) && $r->phone !== $data['phone'] && ($r->phone || $data['phone'])) {
            $changes[] = 'celular de '.($r->phone ? Phone::mask($r->phone) : '—').' para '.($data['phone'] ? Phone::mask($data['phone']) : '—');
        }
        if (array_key_exists('channel', $data) && $r->channel() !== $data['channel']) {
            $changes[] = 'forma de envio de '.Recipient::CHANNELS[$r->channel()].' para '.(Recipient::CHANNELS[$data['channel']] ?? $data['channel']);
        }
        if (array_key_exists('auth_method', $data) && $data['auth_method']) {
            $new = Recipient::normalizeAuth($data['auth_methods'] ?? [$data['auth_method']]);
            if ($new !== $r->authMethods()) {
                $changes[] = 'forma de autenticação de '.($r->authLabel() ?? '—').' para '.implode(' + ', array_map(fn ($m) => Recipient::AUTH_METHODS[$m], $new));
            }
        }
        if ($r->type !== $data['type']) {
            $changes[] = 'participação de “'.(Recipient::TYPES[$r->type] ?? $r->type).'” para “'.(Recipient::TYPES[$data['type']] ?? $data['type']).'”';
        }
        if ((int) $r->routing_order !== (int) $data['routing_order']) {
            $changes[] = 'ordem de '.$r->routing_order.' para '.$data['routing_order'];
        }
        if (array_key_exists('sign_as', $data)) {
            $after = (new Recipient(['type' => $data['type'], 'sign_as' => $data['sign_as'], 'sign_as_label' => $data['sign_as_label'] ?? null]))->signAsLabel();
            if ($after !== $r->signAsLabel()) {
                $changes[] = 'papel de '.($r->signAsLabel() ?? 'Assinar').' para '.($after ?? 'Assinar');
            }
        }
        if (array_key_exists('initials', $data) && (bool) $data['initials'] !== $r->initialsAllPages()) {
            $changes[] = $data['initials'] ? 'passou a rubricar todas as páginas' : 'deixou de rubricar as páginas';
        }
        if (array_key_exists('attachment_requests', $data)) {
            // Com "(opcional)": deixar um documento obrigatório (ou opcional) também é mudança do pedido.
            $label = fn (array $a) => $a['name'].($a['required'] ? '' : ' (opcional)');
            $before = collect(SignerAttachments::requests($r))->map($label)->all();
            $after = collect($data['attachment_requests'] ?? [])->map($label)->all();
            if ($before !== $after) {
                $changes[] = 'documentos pedidos: '.($after ? implode(', ', $after) : 'nenhum');
            }
        }
        if (array_key_exists('require_tax_id', $data) && $data['require_tax_id'] !== null && (bool) $data['require_tax_id'] !== (bool) $r->require_tax_id) {
            $changes[] = $data['require_tax_id'] ? 'passou a pedir o CPF ou CNPJ' : 'deixou de pedir o CPF ou CNPJ';
        }
        if (array_key_exists('access_code', $data)) {
            $changes[] = $data['access_code'] ? ($r->access_code ? 'código de acesso trocado' : 'código de acesso definido') : 'código de acesso removido';
        }
        if ($changes) {
            $this->audit->log($envelope, 'recipient_corrected', 'Correção: '.(auth()->user()?->name ?? 'O remetente')." alterou {$r->name}: ".implode('; ', $changes), $r);
        }
    }

    /**
     * Mudanças do envelope numa correção (assunto, mensagem, prazo e lembretes), na trilha.
     *
     * @param  array<string, mixed>  $data
     */
    public function logEnvelopeCorrection(Envelope $envelope, array $data): void
    {
        if ($envelope->status !== 'correct') {
            return;
        }
        $changes = [];
        if (array_key_exists('subject', $data) && (string) $data['subject'] !== (string) $envelope->subject) {
            $changes[] = 'assunto de “'.$envelope->subject.'” para “'.$data['subject'].'”';
        }
        if (array_key_exists('message', $data) && trim((string) $data['message']) !== trim((string) $envelope->message)) {
            $changes[] = 'mensagem alterada';
        }
        if ((array_key_exists('expire_enabled', $data) && (bool) $data['expire_enabled'] !== (bool) $envelope->expire_enabled)
            || (array_key_exists('expire_after_days', $data) && (int) $data['expire_after_days'] !== (int) $envelope->expire_after_days)) {
            $changes[] = ($data['expire_enabled'] ?? $envelope->expire_enabled) ? 'prazo de '.($data['expire_after_days'] ?? $envelope->expire_after_days).' dias a partir do reenvio' : 'sem prazo de expiração';
        }
        if ((array_key_exists('reminder_enabled', $data) && (bool) $data['reminder_enabled'] !== (bool) $envelope->reminder_enabled)
            || (array_key_exists('reminder_frequency_days', $data) && (int) $data['reminder_frequency_days'] !== (int) $envelope->reminder_frequency_days)
            || (array_key_exists('reminder_delay_days', $data) && (int) $data['reminder_delay_days'] !== (int) $envelope->reminder_delay_days)) {
            $changes[] = ($data['reminder_enabled'] ?? $envelope->reminder_enabled) ? 'lembretes automáticos alterados' : 'lembretes automáticos desligados';
        }
        if ($changes) {
            $this->audit->log($envelope, 'envelope_corrected', 'Correção: '.(auth()->user()?->name ?? 'O remetente').' alterou o envelope: '.implode('; ', $changes));
        }
    }

    /** " como testemunha" para o registro da inclusão. */
    protected function roleSuffix(Recipient $r): string
    {
        return $r->signAsLabel() ? ', papel: '.$r->signAsLabel() : '';
    }

    /** Exclusão definitiva, com os arquivos (Erasure::envelope); em curso, só depois de anulado. */
    public function destroy(Envelope $envelope): void
    {
        ($this->erasure ??= app(Erasure::class))->envelope($envelope);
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
                $stored = $this->storage->get($d->pdf_path);
                $bytes = $this->pdf->delivered($stored, strict: true);
                $written[] = $this->storage->put("{$base}.pdf", $bytes);
                $written[] = $this->storage->put("{$base}-original.{$ext}", $this->storage->get($d->original_path));
                $docMap[$d->id] = $copy->documents()->create([
                    'order' => $d->order, 'name' => $d->name, 'original_path' => "{$base}-original.{$ext}", 'pdf_path' => "{$base}.pdf",
                    'mime' => $d->mime, 'pages' => $d->pages, 'page_sizes' => $d->page_sizes,
                    ...($bytes === $stored ? ['size' => $d->size, 'sha256' => $d->sha256] : ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)]),
                    ...($d->restricted ? ['restricted' => true] : []),
                    ...($d->digitally_signed ? ['digitally_signed' => true] : []),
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
                    'access_code' => $r->access_code,
                    'phone' => $r->phone,
                    ...($r->phone_draft ? ['phone_draft' => $r->phone_draft] : []),
                    'channel' => $r->getAttributes()['channel'] ?? null,
                    'auth_method' => $r->getAttributes()['auth_method'] ?? null,
                    ...(Recipient::storesAuthList() ? ['auth_methods' => $r->auth_methods] : []),
                    // A opção do CPF ou CNPJ vai junto; o número digitado por quem assinou o original, nunca.
                    'require_tax_id' => $r->getAttributes()['require_tax_id'] ?? null,
                    // Papéis, rubrica e documentos pedidos seguem na cópia; os arquivos enviados, nunca.
                    'sign_as' => $r->sign_as,
                    'sign_as_label' => $r->sign_as_label,
                    'initials' => $r->initials,
                    'attachment_requests' => $r->attachment_requests,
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
                $copy->fields()->create(collect($f->getAttributes())->except(['id', 'envelope_id', 'document_id', 'recipient_id', 'options', 'value', 'filled_at', 'created_at', 'updated_at'])->all() + [
                    'document_id' => $docMap[$f->document_id],
                    'recipient_id' => $recMap[$f->recipient_id],
                    'options' => $f->options,
                    'value' => $f->read_only ? $f->default_value : null,
                ]);
            }

            // Usar não altera o modelo: a "Última alteração" da lista (updated_at) fica como estava.
            if ($fromTemplate) {
                Envelope::withoutTimestamps(fn () => $source->increment('template_use_count', 1, ['template_last_used_at' => now()]));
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

    /** Documentos só mudam no rascunho, no modelo e na correção sem nenhuma assinatura. */
    protected function assertDocumentsEditable(Envelope $envelope): void
    {
        $this->assertEditable($envelope);
        if ($envelope->status === 'correct' && $this->hasSignatures($envelope)) {
            throw ValidationException::withMessages(['envelope' => 'Já há assinaturas neste envelope: os documentos não podem mudar. Para trocar um documento, anule o envelope e envie uma cópia corrigida.']);
        }
    }

    /** Trava a conta do envelope. Se o plano, a situação ou os ajustes dela mudaram desde que foi lida, vale o que está gravado agora. */
    protected function lockAccount(Envelope $envelope): void
    {
        $fresh = RowLock::on(Account::whereKey($envelope->account_id))->first();
        $rules = fn (?Account $a) => Arr::only($a?->getAttributes() ?? [], ['plan_id', 'status', 'custom_limits', 'settings']);
        if ($fresh && $rules($fresh) != $rules($envelope->account)) {
            $envelope->setRelation('account', $fresh);
        }
    }

    /** Envelopes que a conta ainda pode enviar neste mês (null = sem limite; 0 também quando o plano está parado). */
    public function remainingThisMonth(?Account $account): ?int
    {
        // Com o excedente ligado, também os que ele deixa enviar além do plano (UsageBilling::standing).
        return $account ? app(UsageBilling::class)->standing($account)['left'] : null;
    }

    /**
     * Apaga um rascunho que nunca saiu (criação que falhou na API ou no app, linha do envio em massa que não foi enviada,
     * rascunho vazio): os arquivos e o registro (Erasure). Vale a situação gravada agora: o que já foi enviado fica.
     */
    public function discardDraft(Envelope $envelope): void
    {
        $envelope = $envelope->fresh(['documents']);
        if (! $envelope || $envelope->sent_at || ! $envelope->isDraft()) {
            return;
        }
        $this->destroy($envelope);
    }

    /** Recusa o envio que passa do limite do mês. Devolve como se cobra este envelope: null, dentro do plano (UsageBilling::standing). */
    protected function assertMonthlyLimit(Envelope $envelope): ?string
    {
        $account = $envelope->account;
        $limit = $account?->limit('max_envelopes_month');
        if ($limit === null && ! UsageBilling::onUsage($account)) {
            return null;
        }
        if ($account->sendingPaused() || ($limit === 0 && $account->mustSubscribe())) {
            throw ValidationException::withMessages(['envelope' => $account->pausedMessage()]);
        }
        $standing = app(UsageBilling::class)->standing($account);
        if ($standing['left'] === 0) {
            throw ValidationException::withMessages(['envelope' => $standing['next'] === UsageRecord::OVERAGE ? 'Limite de envelopes excedentes do mês atingido.' : "Limite de {$limit} envelopes por mês do seu plano atingido."]);
        }

        return $standing['next'];
    }
}
