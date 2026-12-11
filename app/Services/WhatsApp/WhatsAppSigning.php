<?php

namespace App\Services\WhatsApp;

use App\Jobs\HandleWhatsAppSigningReply;
use App\Jobs\SendWhatsAppSigningDocument;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Field;
use App\Models\Recipient;
use App\Models\WhatsappMessage;
use App\Models\WhatsappSigning as SigningRecord;
use App\Services\AuditLogger;
use App\Services\FeatureManager;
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
 *    usuário do WhatsApp, a Meta pode mandar só o identificador por empresa).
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

        return match (true) {
            ! $on => ['available' => false, 'reason' => 'não está liberada para a sua conta.'],
            $quota['limit'] !== null && $quota['limit'] <= 0 => ['available' => false, 'reason' => 'o envio pelo WhatsApp não está incluído no seu plano.'],
            ! $this->whatsapp->ready('signing_whatsapp') => ['available' => false, 'reason' => 'ainda não foi ativada na plataforma.'],
            $quota['remaining'] === 0 => ['available' => false, 'reason' => 'o limite mensal pelo WhatsApp do seu plano foi atingido.'],
            default => ['available' => true, 'reason' => null],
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
     */
    public function request(Envelope $e, Recipient $r, string $token, ?string $audit = null): void
    {
        if (! $r->phone || $e->is_template) {
            return;
        }
        SendWhatsAppSigningDocument::dispatch('request', $r->id, $token, $audit);
    }

    /** Envia o pedido com o PDF (job). Sem o modo pronto ou com erro da Meta, cai para o convite com o link pessoal. */
    public function deliverRequest(Recipient $r, string $token, ?string $audit, bool $retry = false): void
    {
        $e = Envelope::withoutGlobalScopes()->with(['documents', 'sender', 'account'])->find($r->envelope_id);
        if (! $e || app(SigningService::class)->state($r->setRelation('envelope', $e)) !== 'sign') {
            return;
        }
        if (! $this->whatsapp->ready('signing_whatsapp') || ! app(FeatureManager::class)->enabledForAccount('whatsapp_signing', $e->account)) {
            $this->fallback($e, $r, $token, $audit);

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
            $this->fallback($e, $r, $token, $audit);

            return;
        }
        $message->update(['whatsapp_signing_id' => $signing->id]);
        $error = $this->whatsapp->deliver($message, $components, $retry);
        if ($error) {
            $this->fallback($e, $r, $token, $audit);

            return;
        }
        $this->audit->log($e, 'whatsapp_signing_sent', ($audit ?: 'Pedido de assinatura').' enviado pelo WhatsApp a '.$r->name.' ['.Phone::mask($r->phone).'], com o documento em PDF (SHA-256 '.$signing->pdf_sha256.')', $r, ['pdf_sha256' => $signing->pdf_sha256], $signing->pdf_sha256);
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
    protected function fallback(Envelope $e, Recipient $r, string $token, ?string $audit): void
    {
        $this->whatsapp->notifyRecipient(str_starts_with((string) $audit, 'Lembrete') ? 'signing_reminder' : 'signing_invite', $e, $r, $token, $audit ?: 'Convite');
    }

    /** "Lida" na mensagem com o PDF: vai para a trilha uma vez por PDF, sem valer como assinatura. */
    public function read(WhatsappMessage $m): void
    {
        $signing = $m->signing;
        if (! $signing || $signing->read_at) {
            return;
        }
        $signing->update(['read_at' => $m->read_at ?? now()]);
        $r = Recipient::find($signing->recipient_id);
        $e = $r ? Envelope::withoutGlobalScopes()->find($r->envelope_id) : null;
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
            // Só os campos do nosso Flow: o token da sessão, o CPF e o aceite.
            $value = ['flow_token' => is_string($json['flow_token'] ?? null) ? $json['flow_token'] : '', 'cpf' => is_scalar($json['cpf'] ?? null) ? (string) $json['cpf'] : '',
                'aceite' => filter_var($json['aceite'] ?? false, FILTER_VALIDATE_BOOLEAN)];

            return ['kind' => 'flow', 'value' => $value] + $base;
        }

        return null;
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
     * Trata um clique ou uma resposta do Flow (job), uma vez por mensagem da Meta (a Meta reenvia o webhook).
     *
     * @param  array{kind: string, wamid: string, context: string, from: string|null, profile: string|null, at: int, value: mixed}  $reply
     */
    public function handle(array $reply): void
    {
        if (! Cache::add('whatsapp-signing-reply:'.$reply['wamid'], 1, now()->addDays(3))) {
            return;
        }
        $message = WhatsappMessage::with('signing')->where('wamid', $reply['context'])->first();
        $signing = $message?->signing;
        $r = $signing ? Recipient::find($signing->recipient_id) : null;
        $e = $r ? Envelope::withoutGlobalScopes()->with(['documents', 'sender', 'account'])->find($r->envelope_id) : null;
        if (! $message || ! $signing || ! $r || ! $e) {
            return;
        }
        $r->setRelation('envelope', $e);
        if ($problem = $this->closed($e, $r, $signing)) {
            $this->say($e, $r, $problem, $reply['wamid'], $signing);

            return;
        }
        match (true) {
            $reply['kind'] === 'button' && $message->action === 'signing_whatsapp' && $reply['value'] === WhatsAppActions::SIGNING_REPLIES['sign'] => $this->clickedSign($e, $r, $signing, $reply),
            $reply['kind'] === 'button' && $message->action === 'signing_whatsapp' && $reply['value'] === WhatsAppActions::SIGNING_REPLIES['decline'] => $this->clickedDecline($e, $r, $signing, $reply),
            $reply['kind'] === 'reason' && $message->action === 'signing_whatsapp_reply' && isset(self::DECLINE_REASONS[$reply['value']]) => $this->declined($e, $r, $signing, $reply),
            $reply['kind'] === 'flow' && $signing->flow_message_id === $message->id => $this->confirmed($e, $r, $signing, $reply),
            default => null,
        };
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

    /** Assinar: grava o toque e abre o Flow de confirmação (CPF e aceite), com um token novo da sessão. */
    protected function clickedSign(Envelope $e, Recipient $r, SigningRecord $signing, array $reply): void
    {
        $flowToken = Str::random(40);
        $signing->update(['status' => 'confirming', 'clicked_at' => Carbon::createFromTimestamp($reply['at']), 'click_wamid' => $reply['wamid'], 'click_from' => $reply['from'], 'click_profile' => $reply['profile'],
            'flow_token_hash' => hash('sha256', $flowToken), 'confirmed_at' => null]);
        $this->audit->log($e, 'whatsapp_signing_clicked', "{$r->name} tocou em Assinar no WhatsApp".($reply['profile'] ? " (perfil {$reply['profile']})" : ''), $r, ['wamid' => $reply['wamid']]);
        $flowId = (string) $this->whatsapp->action('signing_whatsapp')?->option('flow_id');
        $sent = $this->whatsapp->sendSession('signing_whatsapp_flow', (string) $r->phone, ['type' => 'interactive', 'interactive' => [
            'type' => 'flow',
            'body' => ['text' => mb_substr("Para assinar *{$e->subject}*, confirme o seu CPF e o aceite. Código de verificação do documento: {$signing->shortHash()}.", 0, 1024)],
            'footer' => ['text' => 'A confirmação abre no celular.'],
            'action' => ['name' => 'flow', 'parameters' => [
                'flow_message_version' => '3',
                'flow_token' => $flowToken,
                'flow_id' => $flowId,
                'flow_cta' => 'Confirmar assinatura',
                'flow_action' => 'navigate',
                'flow_action_payload' => ['screen' => 'CONFIRMAR', 'data' => ['documento' => mb_substr((string) $e->subject, 0, 200), 'codigo' => $signing->shortHash()]],
            ]],
        ]], $this->context($e, $r), $reply['wamid']);
        if (! $sent) {
            // Sem o Flow, a pessoa assina pela página: um link pessoal novo (o pedido com o PDF não leva link).
            $token = $r->issueToken(max(1, (int) ($e->expire_after_days ?: 30)), keepCurrent: true);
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

    /** Resposta do Flow: confere o token da sessão, o aceite e o CPF, e conclui como a página (SigningService::finish). */
    protected function confirmed(Envelope $e, Recipient $r, SigningRecord $signing, array $reply): void
    {
        $v = (array) $reply['value'];
        if (! $signing->flow_token_hash || ! hash_equals($signing->flow_token_hash, hash('sha256', (string) ($v['flow_token'] ?? '')))) {
            return; // resposta de uma confirmação antiga (a pessoa tocou em Assinar de novo)
        }
        $cpf = TaxId::normalize((string) ($v['cpf'] ?? ''));
        $expected = $r->contact_id ? TaxId::normalize((string) $r->contact()->withoutGlobalScopes()->value('tax_id')) : '';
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
            app(SigningService::class)->finish($r, origin: ['channel' => 'whatsapp', 'user_agent' => 'WhatsApp (Cloud API da Meta) · mensagem '.$reply['wamid']]);
        } catch (ValidationException $ex) {
            $signing->update(['confirmed_at' => null, 'confirm_wamid' => null]);
            $this->say($e, $r, collect($ex->errors())->flatten()->first() ?: 'Não foi possível concluir a assinatura.', $reply['wamid'], $signing);

            return;
        }
        $signing->update(['status' => 'signed']);
        $this->say($e, $r, 'Assinado. Você recebe aqui o documento assinado quando todos assinarem.', $reply['wamid']);
    }

    /** Resposta curta na conversa (dentro da janela aberta pelo clique), registrada sem o texto. */
    protected function say(Envelope $e, Recipient $r, string $text, ?string $replyTo = null, ?SigningRecord $signing = null): void
    {
        $this->whatsapp->sendSession('signing_whatsapp_reply', (string) $r->phone, ['type' => 'text', 'text' => ['body' => $text]], $this->context($e, $r), $replyTo)
            ?->update(['whatsapp_signing_id' => $signing?->id]);
    }

    // ---------------------------------------------------------------- documento assinado

    /**
     * Na conclusão, o PDF assinado na conversa de quem assinou pelo WhatsApp. Falso quando não sai por aqui (ação não
     * pronta, ou a pessoa assinou pelo link de reserva): o Notifier manda o aviso de concluído com o link.
     */
    public function completed(Envelope $e, Recipient $r): bool
    {
        if (! $r->phone || ! $r->hasAuth('whatsapp_sign') || ! $e->final_document_path || ! $this->whatsapp->ready('signing_whatsapp_signed') || ! $r->signedByWhatsApp()) {
            return false;
        }
        SendWhatsAppSigningDocument::dispatch('signed', $r->id);

        return true;
    }

    /** Sobe o PDF assinado e envia o modelo signing_whatsapp_signed (job). */
    public function deliverSigned(Recipient $r, bool $retry = false): void
    {
        $e = Envelope::withoutGlobalScopes()->with(['sender', 'account'])->find($r->envelope_id);
        if (! $e || ! $e->final_document_path) {
            return;
        }
        $account = $e->account;
        if (! $this->whatsapp->hasQuota($account)) {
            WhatsappMessage::create(['action' => 'signing_whatsapp_signed', 'to' => (string) $r->phone, 'account_id' => $e->account_id, 'recipient_id' => $r->id, 'envelope_id' => $e->id, 'user_id' => $e->sender_id,
                'status' => 'skipped', 'error' => 'Limite mensal de mensagens por WhatsApp do plano atingido.']);

            return;
        }
        $filename = Str::limit(Str::ascii((string) $e->subject) ?: 'documento', 110, '').' - assinado.pdf';
        try {
            $media = $this->whatsapp->client()->uploadMedia(app(DocumentStorage::class)->get($e->final_document_path), 'application/pdf', $filename);
        } catch (MetaApiException $ex) {
            if ($retry && $ex->transient()) {
                throw $ex;
            }
            Log::warning('Falha ao subir o documento assinado pelo WhatsApp', ['recipient' => $r->id, 'error' => $ex->getMessage()]);

            return;
        }
        [$message, $components] = $this->whatsapp->prepare('signing_whatsapp_signed', (string) $r->phone, $this->values($e, $r) + ['verificacao' => ShortLink::verifyCode((string) $e->final_sha256)],
            $this->context($e, $r), true, ['document' => ['id' => $media, 'filename' => $filename]]);
        if (! $this->whatsapp->deliver($message, $components, $retry)) {
            $this->audit->log($e, 'whatsapp_sent', "Documento assinado enviado por WhatsApp a {$r->name} [".Phone::mask($r->phone).']', $r);
        }
    }

    // ---------------------------------------------------------------- apoio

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
