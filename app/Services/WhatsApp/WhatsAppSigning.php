<?php

namespace App\Services\WhatsApp;

use App\Jobs\HandleWhatsAppSigningReply;
use App\Jobs\SendWhatsAppSigningDocument;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\IdentityDocument;
use App\Models\Recipient;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSigning as SigningRecord;
use App\Services\AuditLogger;
use App\Services\CompletionService;
use App\Services\FeatureManager;
use App\Services\Identity\IdDocumentService;
use App\Services\Notifications\QueuedNotices;
use App\Services\SignerAttachments;
use App\Services\SigningService;
use App\Services\Storage\DocumentStorage;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\ShortLink;
use App\Support\TaxId;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Assinatura feita toda pelo WhatsApp (11/12/2026), forma de autenticação "Assinatura pelo WhatsApp":
 *
 * 1. Na vez do signatário, o modelo signing_whatsapp leva o PDF no cabeçalho (o SHA-256 do arquivo exato fica gravado
 *    antes do envio) e os botões Assinar e Recusar.
 * 2. O clique chega pelo webhook e é casado pelo context.id com a nossa mensagem (nunca pelo número: com o nome de
 *    usuário do WhatsApp, a Meta pode mandar só o identificador por empresa), que precisa ter ido ao celular atual da pessoa.
 * 3. Assinar abre o Flow de confirmação (CPF e "Li o documento e concordo"); a resposta do Flow conclui pela mesma rotina
 *    da página (SigningService::finish). Recusar oferece três motivos em botões e recusa pela rotina de sempre.
 * 4. Na conclusão, o PDF assinado volta na conversa (signing_whatsapp_signed).
 *
 * Exceção estreita à regra de não ler o que a pessoa manda (decisão do dono, 11/12/2026): só o clique nos botões e a
 * resposta do Flow das nossas mensagens de assinatura, e deles só o ID, a hora, o número (ou o identificador da Meta),
 * o nome do perfil, o botão e o CPF com o aceite. Texto livre, mídia e qualquer outra mensagem são descartados sem
 * leitura. Falha da Meta nunca impede o envio: o convite com o link pessoal sai no lugar.
 */
class WhatsAppSigning
{
    /** Tamanho máximo do PDF neste modo (a Meta aceita até 100 MB; no celular, um PDF grande não abre bem). */
    public const MAX_BYTES = 16 * 1024 * 1024;

    /** Botões de motivo da recusa (id do botão => motivo registrado). Até 20 caracteres no texto do botão. */
    public const DECLINE_REASONS = [
        'odsign_motivo_dados' => 'Dados errados',
        'odsign_motivo_desconheco' => 'Não reconheço',
        'odsign_motivo_outro' => 'Outro motivo',
    ];

    public function __construct(protected WhatsAppService $whatsapp, protected AuditLogger $audit) {}

    /**
     * Forma de autenticação disponível agora para a conta (Preparar e a conferência do envio): funcionalidade ligada,
     * modelo aprovado com o Flow e cota no mês.
     *
     * @return array{available: bool, reason: string|null}
     */
    public function availability(?Account $account): array
    {
        $user = auth()->user();
        $fm = app(FeatureManager::class);
        $on = $user ? $fm->enabled('whatsapp_signing', $user) : $fm->enabledForAccount('whatsapp_signing', $account);
        $quota = $this->whatsapp->quota($account);

        // code: off (funcionalidade desligada), plan (o plano não tem WhatsApp), not_ready (ação não pronta), quota (o mês
        // acabou); o item Aceite via WhatsApp do menu lateral some em off e not_ready, tem cadeado em plan e avisa em quota.
        return match (true) {
            ! $on => ['available' => false, 'reason' => 'não está liberada para a sua conta.', 'code' => 'off'],
            $quota['limit'] !== null && $quota['limit'] <= 0 => ['available' => false, 'reason' => 'o envio pelo WhatsApp não está incluído no seu plano.', 'code' => 'plan'],
            ! $this->whatsapp->ready('signing_whatsapp') => ['available' => false, 'reason' => 'ainda não foi ativada na plataforma.', 'code' => 'not_ready'],
            $quota['remaining'] === 0 => ['available' => false, 'reason' => 'o limite mensal pelo WhatsApp do seu plano foi atingido.', 'code' => 'quota'],
            default => ['available' => true, 'reason' => null, 'code' => null],
        };
    }

    /**
     * O que impede o envio deste destinatário pelo WhatsApp (EnvelopeService::sendErrors). O modo serve para o caso
     * simples: um documento, nada a preencher, sem rubrica, sem documentos pedidos e sem outra confirmação.
     *
     * @return list<string>
     */
    public function errors(Envelope $e, Recipient $r): array
    {
        $name = $r->name ?: 'o destinatário';
        $errors = [];
        if ($r->channel() !== 'whatsapp' || ! $r->phone) {
            $errors[] = "A assinatura pelo WhatsApp de {$name} exige o WhatsApp como forma de envio.";
        }
        if ($r->type !== 'signer') {
            $errors[] = "A assinatura pelo WhatsApp vale só para quem assina a distância ({$name}).";
        }
        if ($e->documents->count() !== 1) {
            $errors[] = 'A assinatura pelo WhatsApp aceita um documento só no envelope.';
        } elseif ((int) $e->documents->first()->size > self::MAX_BYTES) {
            $errors[] = 'O documento passa de 16 MB, o limite da assinatura pelo WhatsApp.';
        }
        if ($r->access_code || $r->whatsapp_auth || $r->sms_auth) {
            $errors[] = "Na assinatura pelo WhatsApp, {$name} confirma com o CPF: tire o código de acesso e os códigos pelo celular.";
        }
        if ($r->hasAuth('document') && ! $this->whatsapp->signingDocumentFlowReady()) {
            $errors[] = "A foto do documento pessoal pelo WhatsApp ainda não foi ativada na plataforma: deixe só a Assinatura pelo WhatsApp para {$name} (com o CPF).";
        }
        if ($r->initialsAllPages() || SignerAttachments::requests($r)) {
            $errors[] = "A assinatura pelo WhatsApp não tem rubrica nem documentos pedidos ({$name}).";
        }
        $toFill = $r->fields->reject(fn (Field $f) => $f->read_only || in_array($f->type, [...Field::AUTO, 'signature', 'initials'], true));
        if ($toFill->isNotEmpty()) {
            $errors[] = "A assinatura pelo WhatsApp não tem campos para preencher: tire os campos de {$name} no documento.";
        }

        return $errors;
    }

    /**
     * Convite (e lembrete ou reenvio) de quem assina pelo WhatsApp, no lugar do convite com link. Em segundo plano: subir
     * o PDF à Meta leva alguns segundos. $token: o link pessoal, usado só se o pedido não puder sair (convite de reserva).
     * $notice: o que o aviso é (QueuedNotices).
     */
    public function request(Envelope $e, Recipient $r, string $token, string $notice): void
    {
        if (! $r->phone || $e->is_template) {
            return;
        }
        SendWhatsAppSigningDocument::dispatch('request', $r->id, $token, $notice);
    }

    /** O pedido com o PDF pode sair desta conta? Senão, vai o convite com o link pessoal. */
    public function usable(?Account $account): bool
    {
        return $this->whatsapp->ready('signing_whatsapp') && app(FeatureManager::class)->enabledForAccount('whatsapp_signing', $account);
    }

    /** Envia o pedido com o PDF (job). Sem o modo pronto ou com erro da Meta, cai para o convite com o link pessoal. */
    public function deliverRequest(Recipient $r, string $token, ?string $notice, bool $retry = false): void
    {
        $notices = app(QueuedNotices::class);
        $e = Envelope::withoutGlobalScopes()->with(['documents', 'sender', 'account'])->find($r->envelope_id);
        // Outra tentativa deste mesmo pedido: a anterior não saiu, não conta na cota e não segura o Reenviar.
        $this->dropLastTry($r, 'signing_whatsapp');
        if (! $e || $notices->obsolete('signing_whatsapp', $e->id, $r->id, (string) $r->phone, $notice)) {
            return;
        }
        // Em correção, o documento ainda pode mudar: o pedido vai com a versão nova, ao enviar as correções. A falha fica gravada
        // para ele sair de novo se a pessoa desistir delas (EnvelopeService::cancelCorrection).
        if ($e->status === 'correct') {
            WhatsappMessage::create(['action' => 'signing_whatsapp', 'to' => (string) $r->phone, 'status' => 'failed', 'failed_at' => now(), 'error' => 'O envelope entrou em correção antes do envio.'] + $this->context($e, $r));

            return;
        }
        if (! $this->usable($e->account)) {
            $this->fallback($e, $r, $token, $notice);

            return;
        }
        if (! $this->whatsapp->hasQuota($e->account)) {
            WhatsappMessage::create(['action' => 'signing_whatsapp', 'to' => (string) $r->phone, 'account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id,
                'status' => 'skipped', 'error' => 'Limite mensal de mensagens por WhatsApp do plano atingido.']);

            return;
        }
        try {
            $signing = $this->signingFor($e, $r);
            $extras = ['document' => ['id' => (string) $signing->media_id, 'filename' => $signing->filename], 'replies' => array_values(WhatsAppActions::SIGNING_REPLIES)];
            [$message, $components] = $this->whatsapp->prepare('signing_whatsapp', (string) $r->phone, $this->values($e, $r) + ['verificacao' => $signing->shortHash()], $this->context($e, $r), true, $extras);
        } catch (MetaApiException $ex) {
            if ($retry && $ex->transient()) {
                throw $ex;
            }
            Log::warning('Falha ao subir o PDF da assinatura pelo WhatsApp', ['recipient' => $r->id, 'error' => $ex->getMessage()]);
            $this->fallback($e, $r, $token, $notice);

            return;
        }
        $message->update(['whatsapp_signing_id' => $signing->id]);
        $error = $this->whatsapp->deliver($message, $components, $retry);
        // Sem confirmação, o pedido pode ter chegado: o convite com o link seria o segundo.
        $error && ! $error->unconfirmed ? $this->fallback($e, $r, $token, $notice) : $notices->left($message, $notice);
    }

    /** Registro do PDF enviado (o arquivo exato, com o SHA-256), com a mídia na Meta válida (sobe de novo depois de 25 dias). */
    protected function signingFor(Envelope $e, Recipient $r): SigningRecord
    {
        $doc = $e->documents->first();
        $bytes = app(DocumentStorage::class)->get($doc->pdf_path);
        $sha = hash('sha256', $bytes);
        $filename = Str::limit(Str::ascii(pathinfo((string) $doc->name, PATHINFO_FILENAME)) ?: 'documento', 120, '').'.pdf';
        $signing = SigningRecord::firstOrCreate(['recipient_id' => $r->id, 'pdf_sha256' => $sha], ['account_id' => $e->account_id, 'envelope_id' => $e->id, 'filename' => $filename, 'status' => 'sent']);
        if (! $signing->mediaValid()) {
            $signing->update(['media_id' => $this->whatsapp->client()->uploadMedia($bytes, 'application/pdf', $filename), 'media_uploaded_at' => now()]);
        }

        return $signing;
    }

    /** Convite de reserva: o de sempre, com o link pessoal (o WhatsApp do pedido com o PDF não saiu). */
    protected function fallback(Envelope $e, Recipient $r, string $token, ?string $notice): void
    {
        $reminder = in_array($notice, [QueuedNotices::REMINDER, QueuedNotices::SCHEDULED, QueuedNotices::EXPIRING], true);
        $this->whatsapp->notifyRecipient($reminder ? 'signing_reminder' : 'signing_invite', $e, $r, $token, $notice);
    }

    /** Fim das tentativas da fila (o armazenamento fora do ar, por exemplo): vai o aviso com o link no lugar do PDF. */
    public function gaveUp(string $operation, int $recipientId, string $token, ?string $notice): void
    {
        $r = Recipient::find($recipientId);
        $e = $r ? Envelope::withoutGlobalScopes()->with(['sender', 'account'])->find($r->envelope_id) : null;
        if ($e) {
            $operation === 'signed' ? $this->completedByLink($e, $r) : $this->fallback($e, $r, $token, $notice);
        }
    }

    /** Documento concluído com o link, para quem não o recebeu por e-mail (o que o Notifier faria). */
    protected function completedByLink(Envelope $e, Recipient $r): void
    {
        if (! $r->email) {
            $this->whatsapp->notifyRecipient('envelope_completed', $e, $r, $r->issueToken(now()->addDays(CompletionService::LINK_DAYS), keepCurrent: true), QueuedNotices::COMPLETED);
        }
    }

    /** "Lida" na mensagem com o PDF: vai para a trilha uma vez por PDF, sem valer como assinatura. */
    public function read(WhatsappMessage $m): void
    {
        $signing = $m->signing;
        $r = $signing && ! $signing->read_at ? Recipient::find($signing->recipient_id) : null;
        if (! $r || ! self::sentToCurrent($m, $r)) {
            return;
        }
        $signing->update(['read_at' => $m->read_at ?? now()]);
        $e = Envelope::withoutGlobalScopes()->find($r->envelope_id);
        if ($e) {
            $this->audit->log($e, 'whatsapp_signing_read', "{$r->name} visualizou no WhatsApp a mensagem com o documento", $r);
        }
    }

    // ---------------------------------------------------------------- o que chega pelo webhook

    /**
     * Mensagens que chegam ao número: só os cliques nos botões e as respostas do Flow das nossas mensagens de assinatura
     * seguem para a fila, com o mínimo. Todo o resto é descartado aqui, sem ser lido nem guardado.
     *
     * @param  array<string, mixed>  $value  value do campo "messages" do webhook (messages e contacts)
     */
    public function incoming(array $value): void
    {
        $profiles = null;
        foreach ((array) ($value['messages'] ?? []) as $m) {
            $reply = is_array($m) ? $this->extract($m) : null;
            if ($reply && WhatsappMessage::where('wamid', $reply['context'])->whereNotNull('whatsapp_signing_id')->exists()) {
                $profiles ??= self::profiles($value);
                HandleWhatsAppSigningReply::dispatch(['profile' => $profiles[$reply['from']] ?? null] + $reply);
            }
        }
    }

    /**
     * O mínimo de um clique ou de uma resposta do Flow (null: qualquer outra coisa).
     *
     * @param  array<string, mixed>  $m
     * @return array{kind: string, wamid: string, context: string, from: string|null, profile: string|null, at: int, value: mixed}|null
     */
    protected function extract(array $m): ?array
    {
        $type = $m['type'] ?? null;
        $context = $m['context']['id'] ?? null;
        $wamid = $m['id'] ?? null;
        if (! is_string($context) || ! is_string($wamid) || ! in_array($type, ['button', 'interactive'], true)) {
            return null;
        }
        $base = ['wamid' => $wamid, 'context' => $context, 'from' => is_string($m['from'] ?? null) ? $m['from'] : (is_string($m['user_id'] ?? null) ? $m['user_id'] : null),
            'profile' => null, 'at' => is_numeric($m['timestamp'] ?? null) ? (int) $m['timestamp'] : now()->timestamp];
        if ($type === 'button' && is_string($m['button']['payload'] ?? null)) {
            return ['kind' => 'button', 'value' => $m['button']['payload']] + $base;
        }
        $interactive = is_array($m['interactive'] ?? null) ? $m['interactive'] : [];
        if (($interactive['type'] ?? null) === 'button_reply' && is_string($interactive['button_reply']['id'] ?? null)) {
            return ['kind' => 'reason', 'value' => $interactive['button_reply']['id']] + $base;
        }
        if (($interactive['type'] ?? null) === 'nfm_reply' && is_string($interactive['nfm_reply']['response_json'] ?? null)) {
            $json = json_decode($interactive['nfm_reply']['response_json'], true);
            if (! is_array($json)) {
                return null;
            }
            // Só os campos dos nossos Flows: o token da sessão, o CPF, o aceite e, no Flow com a foto, o tipo do documento e
            // o ID das duas fotos na Meta (nada do arquivo vem no webhook).
            $photos = self::photoIds($json['fotos'] ?? null);
            $value = ['flow_token' => is_string($json['flow_token'] ?? null) ? $json['flow_token'] : '', 'cpf' => is_scalar($json['cpf'] ?? null) ? (string) $json['cpf'] : '',
                'aceite' => filter_var($json['aceite'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'tipo' => is_string($json['tipo'] ?? null) && isset(IdentityDocument::TYPES[$json['tipo']]) ? $json['tipo'] : null, 'fotos' => $photos];

            // Sem a foto ou o tipo, a forma da resposta (só os nomes dos campos e os tipos, nunca os valores) vai ao log,
            // para ver como a Meta mandou o PhotoPicker.
            if (array_key_exists('fotos', $json) && (! $photos || ! $value['tipo'])) {
                Log::warning('Resposta do Flow da assinatura pelo WhatsApp sem a foto ou o tipo reconhecidos', ['shape' => self::shape($json)]);
            }

            return ['kind' => 'flow', 'value' => $value] + $base;
        }

        return null;
    }

    /**
     * ID das fotos do PhotoPicker na resposta do Flow (até 2): a lista de objetos com `id` (ou `media_id`), um objeto
     * solto, ou a lista em texto JSON; só o ID, nada do arquivo.
     *
     * @return list<string>
     */
    public static function photoIds(mixed $raw): array
    {
        if (is_string($raw) && in_array(substr(ltrim($raw), 0, 1), ['[', '{'], true)) {
            $raw = json_decode($raw, true);
        }
        if (is_array($raw) && ! array_is_list($raw)) {
            $raw = [$raw];
        }
        if (! is_array($raw)) {
            return [];
        }

        return collect($raw)->map(function ($f) {
            $id = is_array($f) ? ($f['id'] ?? $f['media_id'] ?? null) : null;

            return is_string($id) || is_int($id) ? (string) $id : null;
        })->filter()->take(2)->values()->all();
    }

    /** Forma de um valor para o log: os nomes dos campos e os tipos, sem nenhum valor. */
    protected static function shape(mixed $v, int $depth = 0): mixed
    {
        if (! is_array($v) || $depth > 3) {
            return get_debug_type($v).(is_string($v) ? '('.strlen($v).')' : '');
        }

        return array_map(fn ($x) => self::shape($x, $depth + 1), array_is_list($v) ? array_slice($v, 0, 2) : $v);
    }

    /** Nome do perfil de quem tocou (contacts[].profile.name), guardado na trilha como evidência. */
    public static function profiles(array $value): array
    {
        $out = [];
        foreach ((array) ($value['contacts'] ?? []) as $c) {
            $id = $c['wa_id'] ?? $c['user_id'] ?? null;
            if (is_string($id) && is_string($c['profile']['name'] ?? null)) {
                $out[$id] = mb_substr($c['profile']['name'], 0, 191);
            }
        }

        return $out;
    }

    /**
     * Trata um clique ou uma resposta do Flow (job), uma vez por mensagem da Meta (a Meta reenvia o webhook). A mensagem só fica
     * como tratada no fim: se algo falhar no meio, a nova tentativa da fila conclui o que a pessoa confirmou.
     *
     * @param  array{kind: string, wamid: string, context: string, from: string|null, profile: string|null, at: int, value: mixed}  $reply
     */
    public function handle(array $reply): void
    {
        $handled = 'whatsapp-signing-reply:'.$reply['wamid'];
        $lock = Cache::lock($handled.':lock', 120);
        if (Cache::has($handled) || ! $lock->get()) {
            return;
        }
        try {
            $this->process($reply);
            Cache::put($handled, 1, now()->addDays(3));
        } finally {
            $lock->release();
        }
    }

    /** Fim das tentativas de tratar um clique ou uma resposta: a pessoa sabe que precisa tentar de novo. */
    public function replyFailed(array $reply): void
    {
        $message = WhatsappMessage::where('wamid', $reply['context'])->first();
        [$e, $r, $signing] = $this->subject($message);
        if ($e && $r && self::sentToCurrent($message, $r) && app(SigningService::class)->state($r) === 'sign') {
            $this->say($e, $r, 'Não conseguimos registrar a sua resposta agora. Espere alguns minutos e toque de novo no botão da mensagem com o documento.', $reply['wamid'], $signing);
        }
    }

    /** @return array{0: Envelope|null, 1: Recipient|null, 2: SigningRecord|null} de quem é a mensagem de assinatura */
    protected function subject(?WhatsappMessage $message): array
    {
        $signing = $message?->signing;
        $r = $signing ? Recipient::find($signing->recipient_id) : null;
        $e = $r ? Envelope::withoutGlobalScopes()->with(['documents', 'sender', 'account'])->find($r->envelope_id) : null;

        return $e ? [$e, $r->setRelation('envelope', $e), $signing] : [null, null, null];
    }

    /** @param  array{kind: string, wamid: string, context: string, from: string|null, profile: string|null, at: int, value: mixed}  $reply */
    protected function process(array $reply): void
    {
        $message = WhatsappMessage::where('wamid', $reply['context'])->first();
        [$e, $r, $signing] = $this->subject($message);
        if (! $e || ! $r || ! $signing) {
            return;
        }
        // O celular foi corrigido depois: quem responde não é mais a pessoa. O aviso vai para quem tocou, sem dizer do que se trata.
        if (! self::sentToCurrent($message, $r)) {
            $this->say($e, $r, 'Este pedido de assinatura não vale mais.', $reply['wamid'], to: $message->to);

            return;
        }
        if ($problem = $this->closed($e, $r, $signing)) {
            $this->say($e, $r, $problem, $reply['wamid'], $signing);

            return;
        }
        match (true) {
            $reply['kind'] === 'button' && $message->action === 'signing_whatsapp' && $reply['value'] === WhatsAppActions::SIGNING_REPLIES['sign'] => $this->clickedSign($e, $r, $signing, $reply),
            $reply['kind'] === 'button' && $message->action === 'signing_whatsapp' && $reply['value'] === WhatsAppActions::SIGNING_REPLIES['decline'] => $this->clickedDecline($e, $r, $signing, $reply),
            $reply['kind'] === 'reason' && $message->action === 'signing_whatsapp_reply' && isset(self::DECLINE_REASONS[$reply['value']]) => $this->declined($e, $r, $signing, $reply),
            // Tocou em Assinar mais de uma vez: qualquer uma das confirmações iguais na conversa vale.
            $reply['kind'] === 'flow' && $message->action === 'signing_whatsapp_flow' && self::opened($signing, $reply) => $this->confirmed($e, $r, $signing, $reply),
            // Confirmação aberta antes de uma correção: sem resposta, a pessoa acharia que assinou.
            $reply['kind'] === 'flow' => $this->say($e, $r, 'Esta confirmação não vale mais. Para assinar, toque em Assinar na mensagem com o documento.', $reply['wamid'], $signing),
            default => null,
        };
    }

    /** A mensagem foi para o celular que o destinatário tem agora. */
    protected static function sentToCurrent(WhatsappMessage $m, Recipient $r): bool
    {
        return in_array($m->to, [(string) $r->phone, Phone::normalize($r->phone)], true);
    }

    /** A resposta é da confirmação que está aberta (o token dela). */
    protected static function opened(SigningRecord $signing, array $reply): bool
    {
        return $signing->flow_token_hash && hash_equals($signing->flow_token_hash, hash('sha256', (string) ($reply['value']['flow_token'] ?? '')));
    }

    /**
     * Correção que trocou a pessoa, o celular, o papel ou o documento: a confirmação aberta antes deixa de valer, e o toque e a
     * leitura do pedido anterior não contam para o próximo (a trilha guarda o que houve).
     */
    public function withdraw(Recipient $r): void
    {
        $r->whatsappSignings()->update(['status' => 'sent'] + array_fill_keys([
            'read_at', 'clicked_at', 'click_wamid', 'click_from', 'click_profile', 'flow_token_hash', 'flow_message_id', 'confirmed_at', 'confirm_wamid',
        ], null));
    }

    /** Por que este pedido não vale mais (null: vale). O PDF tem de ser o mesmo que está no envelope agora. */
    protected function closed(Envelope $e, Recipient $r, SigningRecord $signing): ?string
    {
        $state = app(SigningService::class)->state($r);
        if ($state !== 'sign') {
            return match ($state) {
                'signed', 'finalizing', 'completed' => 'Você já assinou este documento.',
                'declined' => 'Este documento foi recusado e não pode mais ser assinado.',
                'expired' => 'O prazo para assinar este documento acabou. Peça a quem enviou um novo envio.',
                'correcting' => 'Quem enviou está corrigindo este documento. Você recebe a nova versão aqui.',
                default => 'Este documento não está mais disponível para assinatura.',
            };
        }
        if (in_array($signing->status, ['signed', 'declined'], true)) {
            return 'Este pedido de assinatura já foi respondido.';
        }
        $doc = $e->documents->first();
        if ($e->documents->count() !== 1 || ! $r->hasAuth('whatsapp_sign') || ($doc->sha256 ?: hash('sha256', app(DocumentStorage::class)->get($doc->pdf_path))) !== $signing->pdf_sha256) {
            return 'Este documento mudou depois do envio. Use a mensagem mais recente para assinar.';
        }

        return null;
    }

    /**
     * Token do Flow de confirmação: o mesmo em todas as confirmações do que a pessoa tem na conversa (pessoa, PDF, papel e o que é
     * pedido), sem guardar o valor. Depois de uma correção, é outro.
     */
    protected static function flowToken(SigningRecord $signing, Recipient $r): string
    {
        return substr(hash_hmac('sha256', "whatsapp-signing|{$signing->id}|{$signing->recipient_id}|{$signing->pdf_sha256}|".app(SigningService::class)->version($r), (string) config('app.key')), 0, 40);
    }

    /** Assinar: grava o toque e abre o Flow de confirmação (CPF e aceite). */
    protected function clickedSign(Envelope $e, Recipient $r, SigningRecord $signing, array $reply): void
    {
        $flowToken = self::flowToken($signing, $r);
        $signing->update(['status' => 'confirming', 'clicked_at' => Carbon::createFromTimestamp($reply['at']), 'click_wamid' => $reply['wamid'], 'click_from' => $reply['from'], 'click_profile' => $reply['profile'],
            'flow_token_hash' => hash('sha256', $flowToken), 'confirmed_at' => null]);
        $this->audit->log($e, 'whatsapp_signing_clicked', "{$r->name} tocou em Assinar no WhatsApp".($reply['profile'] ? " (perfil {$reply['profile']})" : ''), $r, ['wamid' => $reply['wamid']]);
        // Com a forma Documento pessoal, o Flow com a foto da frente e do verso (12/12/2026); senão, o do CPF.
        $photo = $r->hasAuth('document');
        $flowId = (string) $this->whatsapp->action('signing_whatsapp')?->option($photo ? 'flow_document_id' : 'flow_id');
        // O papel escolhido por quem enviou aparece antes de confirmar, como na página.
        $what = match ($r->signKind()) {
            'approve' => 'aprovar', 'ratify' => 'homologar', 'receipt' => 'confirmar o recebimento de', default => 'assinar',
        }." *{$e->subject}*".$r->signAsPhrase();
        $sent = ! $flowId ? null : $this->whatsapp->sendSession('signing_whatsapp_flow', (string) $r->phone, ['type' => 'interactive', 'interactive' => [
            'type' => 'flow',
            'body' => ['text' => mb_substr($photo
                ? "Para {$what}, confirme o seu CPF, fotografe o seu documento com foto (o lado com a sua foto) e confirme o aceite. Código de verificação do documento: {$signing->shortHash()}."
                : "Para {$what}, confirme o seu CPF e o aceite. Código de verificação do documento: {$signing->shortHash()}.", 0, 1024)],
            'footer' => ['text' => 'A confirmação abre no celular.'],
            'action' => ['name' => 'flow', 'parameters' => [
                'flow_message_version' => '3',
                'flow_token' => $flowToken,
                'flow_id' => $flowId,
                'flow_cta' => 'Confirmar assinatura',
                'flow_action' => 'navigate',
                'flow_action_payload' => ['screen' => $photo ? 'DADOS' : 'CONFIRMAR', 'data' => ['documento' => mb_substr((string) $e->subject, 0, 200), 'codigo' => $signing->shortHash()]],
            ]],
        ]], $this->context($e, $r), $reply['wamid']);
        if (! $sent) {
            // Sem o Flow, a pessoa assina pela página: um link pessoal novo (o pedido com o PDF não leva link).
            $token = $r->issueToken(keepCurrent: true);
            $this->say($e, $r, 'Não foi possível abrir a confirmação agora. Para assinar, use este link: '.ShortLink::signing($token), $reply['wamid'], $signing);

            return;
        }
        $sent->update(['whatsapp_signing_id' => $signing->id]);
        $signing->update(['flow_message_id' => $sent->id]);
    }

    /** Recusar: oferece os motivos em botões (só cliques: nenhum texto da pessoa é lido). */
    protected function clickedDecline(Envelope $e, Recipient $r, SigningRecord $signing, array $reply): void
    {
        $this->audit->log($e, 'whatsapp_signing_decline_clicked', "{$r->name} tocou em Recusar no WhatsApp", $r, ['wamid' => $reply['wamid']]);
        $sent = $this->whatsapp->sendSession('signing_whatsapp_reply', (string) $r->phone, ['type' => 'interactive', 'interactive' => [
            'type' => 'button',
            'body' => ['text' => mb_substr("Por que você recusa *{$e->subject}*? Quem enviou recebe o motivo. Se tocou por engano, é só não responder.", 0, 1024)],
            'action' => ['buttons' => collect(self::DECLINE_REASONS)->map(fn ($title, $id) => ['type' => 'reply', 'reply' => ['id' => $id, 'title' => $title]])->values()->all()],
        ]], $this->context($e, $r), $reply['wamid']);
        $sent?->update(['whatsapp_signing_id' => $signing->id]);
    }

    protected function declined(Envelope $e, Recipient $r, SigningRecord $signing, array $reply): void
    {
        $reason = self::DECLINE_REASONS[$reply['value']].' (informado pelo WhatsApp)';
        try {
            app(SigningService::class)->decline($r, $reason);
        } catch (ValidationException $ex) {
            $this->say($e, $r, collect($ex->errors())->flatten()->first() ?: 'Não foi possível registrar a recusa.', $reply['wamid'], $signing);

            return;
        }
        $signing->update(['status' => 'declined', 'declined_at' => now()]);
        $this->say($e, $r, 'Recusa registrada. Quem enviou o documento foi avisado.', $reply['wamid']);
    }

    /** Resposta do Flow de confirmação: confere o aceite e o CPF, e conclui como a página (SigningService::finish). */
    protected function confirmed(Envelope $e, Recipient $r, SigningRecord $signing, array $reply): void
    {
        $v = (array) $reply['value'];
        $cpf = TaxId::normalize((string) ($v['cpf'] ?? ''));
        // Só o CPF que o remetente informou: o que o contato guardou de uma assinatura anterior veio da própria pessoa.
        $contact = $r->contact_id ? $r->contact()->withoutGlobalScopes()->first() : null;
        $expected = $contact && ! $contact->tax_id_from_signature ? TaxId::normalize((string) $contact->tax_id) : '';
        $problem = match (true) {
            empty($v['aceite']) => 'Para assinar, marque "Li o documento e concordo em assiná-lo". Toque em Assinar de novo.',
            TaxId::kind($cpf) !== 'cpf' || ! TaxId::valid($cpf) => 'CPF inválido. Toque em Assinar de novo e confira os números.',
            $expected !== '' && TaxId::kind($expected) === 'cpf' && $expected !== $cpf => 'O CPF não confere com o informado por quem enviou o documento. Toque em Assinar de novo para corrigir, ou fale com quem enviou.',
            default => null,
        };
        if ($problem) {
            $this->audit->log($e, 'whatsapp_signing_failed', "Confirmação da assinatura de {$r->name} pelo WhatsApp não aceita: ".rtrim(strtok($problem, '.'), '.'), $r);
            $this->say($e, $r, $problem, $reply['wamid'], $signing);

            return;
        }
        if ($r->hasAuth('document') && ($problem = $this->photos($e, $r, $v, $reply['wamid']))) {
            $this->audit->log($e, 'whatsapp_signing_failed', "Confirmação da assinatura de {$r->name} pelo WhatsApp não aceita: ".rtrim(strtok($problem, '.'), '.'), $r);
            $this->say($e, $r, $problem, $reply['wamid'], $signing);

            return;
        }
        $at = Carbon::createFromTimestamp($reply['at']);
        if (! $r->consent_at) {
            $r->update(['consent_at' => $at]);
            $this->audit->log($e, 'consented', "{$r->name} aceitou o termo de uso de assinatura eletrônica no WhatsApp", $r);
        }
        if ($r->tax_id !== $cpf) {
            $r->update(['tax_id' => $cpf]);
            $this->audit->log($e, 'tax_id_informed', "{$r->name} informou o CPF ".TaxId::mask($cpf).' para assinar, no WhatsApp', $r, ['kind' => 'cpf']);
        }
        $signing->update(['confirmed_at' => $at, 'confirm_wamid' => $reply['wamid']]);
        try {
            $service = app(SigningService::class);
            // A versão que este pedido acabou de conferir (closed): uma correção que chegue agora barra a assinatura.
            $service->finish($r, origin: ['channel' => 'whatsapp', 'user_agent' => 'WhatsApp (Cloud API da Meta) · mensagem '.$reply['wamid']], seen: $service->version($r));
        } catch (ValidationException $ex) {
            $signing->update(['confirmed_at' => null, 'confirm_wamid' => null]);
            $this->say($e, $r, collect($ex->errors())->flatten()->first() ?: 'Não foi possível concluir a assinatura.', $reply['wamid'], $signing);

            return;
        }
        $signing->update(['status' => 'signed']);
        $this->say($e, $r, 'Assinado. Você recebe aqui o documento assinado quando todos assinarem.', $reply['wamid']);
    }

    /**
     * Foto do documento do Flow (12/12/2026: uma só, o lado com a foto, guardada como a frente; a resposta do Flow antigo,
     * com a frente e o verso, ainda é aceita): baixa da Meta e passa pela mesma conferência mínima da página
     * (IdDocumentService: luz, a forma de um documento e a nitidez), guardada cifrada. Devolve o que a pessoa precisa
     * refazer (null: aceita).
     *
     * @param  array<string, mixed>  $v
     */
    protected function photos(Envelope $e, Recipient $r, array $v, string $wamid): ?string
    {
        $ids = array_values((array) ($v['fotos'] ?? []));
        if (! in_array(count($ids), [1, 2], true) || ! ($v['tipo'] ?? null)) {
            return 'Para assinar, escolha o tipo do documento e tire a foto do lado com a sua foto. Toque em Assinar de novo.';
        }
        $single = count($ids) === 1;
        $service = app(IdDocumentService::class);
        $origin = ['ip' => null, 'user_agent' => 'WhatsApp (Cloud API da Meta) · mensagem '.$wamid];
        foreach (array_combine(array_slice(['front', 'back'], 0, count($ids)), $ids) as $side => $id) {
            try {
                $media = $this->whatsapp->client()->downloadMedia((string) $id);
            } catch (MetaApiException $ex) {
                Log::warning('Falha ao baixar a foto do documento da assinatura pelo WhatsApp', ['recipient' => $r->id, 'side' => $side, 'error' => $ex->getMessage()]);

                return 'Não conseguimos receber as fotos agora. Toque em Assinar de novo e tire as fotos outra vez.';
            }
            try {
                $result = $service->captureBytes($r, $side, (string) $v['tipo'], $media['bytes'], ['source' => 'whatsapp', 'device' => 'whatsapp'], $origin);
            } catch (ValidationException $ex) {
                return (string) collect($ex->errors())->flatten()->first(); // assinado por outro caminho, anulado ou em correção enquanto a foto era conferida
            }
            if (! $result['accepted']) {
                // As mensagens da página falam da moldura, que o WhatsApp não tem.
                $what = $single ? 'A foto do documento' : ($side === 'front' ? 'A foto da frente' : 'A foto do verso');
                $why = match ($result['reason'] ?? null) {
                    'dark' => "{$what} ficou escura: procure um lugar mais iluminado.",
                    'no_document' => "{$what} não mostra o documento inteiro: deixe o documento todo na foto, de perto.",
                    'blur' => "{$what} ficou tremida ou fora de foco: apoie o documento e segure firme.",
                    'rate_limit' => $result['message'],
                    default => "{$what} não abriu.",
                };

                return $why.' Toque em Assinar de novo e tire '.($single ? 'a foto' : 'as 2 fotos').' outra vez.';
            }
        }

        return null;
    }

    /** Resposta curta na conversa (dentro da janela aberta pelo clique), registrada sem o texto. */
    protected function say(Envelope $e, Recipient $r, string $text, ?string $replyTo = null, ?SigningRecord $signing = null, ?string $to = null): void
    {
        $this->whatsapp->sendSession('signing_whatsapp_reply', $to ?? (string) $r->phone, ['type' => 'text', 'text' => ['body' => $text]], $this->context($e, $r), $replyTo)
            ?->update(['whatsapp_signing_id' => $signing?->id]);
    }

    // ---------------------------------------------------------------- documento assinado

    /**
     * Na conclusão, o PDF assinado na conversa de quem assinou pelo WhatsApp. Falso quando não sai por aqui (ação não
     * pronta, ou a pessoa assinou pelo link de reserva): o Notifier manda o aviso de concluído com o link.
     */
    public function completed(Envelope $e, Recipient $r): bool
    {
        // WhatsApp por QR Code: o PDF na conversa é da Cloud API; vai o aviso de concluído com o link, pelo número do QR.
        if ($this->whatsapp->qrMode()) {
            return false;
        }
        // Sem o modelo, só com a conversa aberta (a mensagem comum não precisa de modelo); fechada, o aviso com o link.
        $template = $this->whatsapp->ready('signing_whatsapp_signed');
        if (! $r->phone || ! $r->hasAuth('whatsapp_sign') || ! $e->final_document_path || ! $r->signedByWhatsApp() || (! $template && ! ($this->windowOpenUntil($r)?->isFuture() ?? false))) {
            return false;
        }
        SendWhatsAppSigningDocument::dispatch('signed', $r->id);

        return true;
    }

    /**
     * Janela de atendimento: a Meta não cobra a mensagem comum (fora de modelo) até 24 h depois da última mensagem da
     * pessoa (aqui, a resposta do Flow ou o toque nos botões). Margem de 1 h para a fila e o relógio.
     */
    public const SESSION_WINDOW_HOURS = 23;

    /** Até quando a conversa com quem assinou está aberta (null: fechada ou nunca aberta). */
    public function windowOpenUntil(Recipient $r): ?Carbon
    {
        $last = $r->whatsappSignings()->get()->flatMap(fn (SigningRecord $s) => [$s->confirmed_at, $s->clicked_at])->filter()->max();

        return $last ? Carbon::parse($last)->addHours(self::SESSION_WINDOW_HOURS) : null;
    }

    /**
     * Sobe o PDF assinado e envia na conversa (job): com a conversa aberta (24 h da última mensagem da pessoa), como
     * mensagem comum, que a Meta não cobra e não conta na cota (12/12/2026); fechada, ou se a mensagem comum falhar, pelo
     * modelo signing_whatsapp_signed; se ele também não sair, o aviso de documento concluído com o link.
     */
    public function deliverSigned(Recipient $r, bool $retry = false): void
    {
        $e = Envelope::withoutGlobalScopes()->with(['sender', 'account'])->find($r->envelope_id);
        if (! $e || ! $e->final_document_path) {
            return;
        }
        $filename = Str::limit(Str::ascii((string) $e->subject) ?: 'documento', 110, '').' - assinado.pdf';
        $open = $this->windowOpenUntil($r)?->isFuture() ?? false;
        if ($open) {
            try {
                $media = $this->whatsapp->client()->uploadMedia(app(DocumentStorage::class)->get($e->final_document_path), 'application/pdf', $filename);
            } catch (MetaApiException $ex) {
                if ($retry && $ex->transient()) {
                    throw $ex;
                }
                Log::warning('Falha ao subir o documento assinado pelo WhatsApp', ['recipient' => $r->id, 'error' => $ex->getMessage()]);
                $this->completedByLink($e, $r);

                return;
            }
            $caption = 'Documento *'.($e->subject ?: 'Documento').'* assinado por todos os participantes no *'.config('app.name').'*. Segue a via assinada, com a trilha de assinaturas. Para conferir a autenticidade, acesse verificar.odsign.com.br.';
            $sent = $this->whatsapp->sendSession('signing_whatsapp_document', (string) $r->phone, ['type' => 'document', 'document' => ['id' => $media, 'filename' => $filename, 'caption' => mb_substr($caption, 0, 1024)]], $this->context($e, $r));
            if ($sent) {
                app(QueuedNotices::class)->left($sent);

                return;
            }
            // A Meta recusou a mensagem comum (a conversa fechou antes do previsto): vai pelo modelo.
            $this->sendSignedTemplate($e, $r, $media, $filename, $retry);

            return;
        }
        $this->sendSignedTemplate($e, $r, null, $filename, $retry);
    }

    /** Documento assinado pelo modelo signing_whatsapp_signed (conversa fechada): conta na cota e a Meta cobra. */
    protected function sendSignedTemplate(Envelope $e, Recipient $r, ?string $media, string $filename, bool $retry): void
    {
        if (! $this->whatsapp->ready('signing_whatsapp_signed')) {
            $this->completedByLink($e, $r);

            return;
        }
        $account = $e->account;
        if (! $this->whatsapp->hasQuota($account)) {
            WhatsappMessage::create(['action' => 'signing_whatsapp_signed', 'to' => (string) $r->phone, 'account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id,
                'status' => 'skipped', 'error' => 'Limite mensal de mensagens por WhatsApp do plano atingido.']);

            return;
        }
        try {
            $media ??= $this->whatsapp->client()->uploadMedia(app(DocumentStorage::class)->get($e->final_document_path), 'application/pdf', $filename);
        } catch (MetaApiException $ex) {
            if ($retry && $ex->transient()) {
                throw $ex;
            }
            Log::warning('Falha ao subir o documento assinado pelo WhatsApp', ['recipient' => $r->id, 'error' => $ex->getMessage()]);
            $this->completedByLink($e, $r);

            return;
        }
        $this->dropLastTry($r, 'signing_whatsapp_signed');
        [$message, $components] = $this->whatsapp->prepare('signing_whatsapp_signed', (string) $r->phone, $this->values($e, $r) + ['verificacao' => ShortLink::verifyCode((string) $e->final_sha256)],
            $this->context($e, $r), true, ['document' => ['id' => $media, 'filename' => $filename]]);
        $error = $this->whatsapp->deliver($message, $components, $retry);
        $error && ! $error->unconfirmed ? $this->completedByLink($e, $r) : app(QueuedNotices::class)->left($message);
    }

    // ---------------------------------------------------------------- apoio

    /** A tentativa anterior da mesma mensagem, que não saiu: fica cancelada, fora da cota. */
    protected function dropLastTry(Recipient $r, string $action): void
    {
        WhatsappMessage::where('envelope_id', $r->envelope_id)->where('recipient_id', $r->id)->where('action', $action)->where('status', 'queued')->update(['status' => 'canceled']);
    }

    /** @return array<string, string> variáveis comuns dos modelos de assinatura */
    protected function values(Envelope $e, Recipient $r): array
    {
        return [
            'nome' => (string) $r->name,
            'remetente' => $e->sender?->name ?: (string) config('app.name'),
            'empresa' => $e->account?->name ?: (string) config('app.name'),
            'documento' => $e->subject ?: 'Documento',
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo definido',
        ];
    }

    /** @return array{account_id: int|null, recipient_id: int, envelope_id: string, user_id: int|null} */
    protected function context(Envelope $e, Recipient $r): array
    {
        return ['account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id];
    }
}
