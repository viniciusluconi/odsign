<?php

namespace App\Services\WhatsApp;

use App\Jobs\AnswerWhatsAppReply;
use App\Jobs\FetchWhatsAppMedia;
use App\Models\JourneySend;
use App\Models\SupportConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Services\Consent\MarketingConsent;
use App\Services\Journeys\JourneyService;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Services\SignupWhatsApp;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Mensagens recebidas no WhatsApp da plataforma (campo "messages" do webhook) e o "parar ofertas" do próprio WhatsApp
 * (campo "user_preferences", que também avisa quando a pessoa retoma as ofertas):
 *
 * - SAIR (também PARAR, CANCELAR, STOP) ou "Parar promoções": tira a pessoa e o número do marketing na hora (também a
 *   conversa de quem não tem cadastro) e confirma.
 * - "Quero ajuda", "Falar com alguém", "Tive dificuldade" e nota de 0 a 6: resposta automática, e-mail ao suporte
 *   (Superadmins) e marketing suspenso por 7 dias.
 * - "Gostei muito" e nota 9 ou 10: agradecimento (e o link de avaliação, se configurado); "Foi ok" e 7 ou 8: pergunta
 *   o que faltou. Texto livre: confirmação (uma vez a cada 12 h) e e-mail ao suporte.
 *
 * As respostas saem em segundo plano (AnswerWhatsAppReply), pelo número que recebeu, no máximo 3 por hora por conversa
 * (proteção contra conversa em loop com robôs). Cada mensagem entra na conversa da pessoa (WhatsAppChat), que a
 * equipe responde em Superadmin › Atendimento. Quem ativou nome de usuário no WhatsApp pode chegar sem o número, só
 * com o BSUID (from_user_id): a mensagem entra na conversa do BSUID e as respostas vão para ele.
 *
 * - Conversa com a equipe (alguém assumiu): nada automático sai, só a confirmação do SAIR.
 */
class WhatsAppInbound
{
    public const HELP = ['QUERO AJUDA', 'FALAR COM ALGUEM'];

    public const NEGATIVE = ['TIVE DIFICULDADE', 'DE 0 A 6'];

    public const POSITIVE = ['GOSTEI MUITO', '9 OU 10'];

    public const NEUTRAL = ['FOI OK', '7 OU 8'];

    /** Tipos que não pedem resposta (reação, aviso do sistema...). */
    protected const SILENT = ['reaction', 'system', 'unsupported', 'ephemeral', 'request_welcome', 'unknown'];

    public function __construct(protected MarketingConsent $consent, protected WhatsAppChat $chat) {}

    /** @param  array<string, mixed>  $value  valor do campo "messages" (metadata, contacts, messages) */
    public function receive(array $value): void
    {
        $phoneId = is_string($value['metadata']['phone_number_id'] ?? null) ? $value['metadata']['phone_number_id'] : null;
        $contacts = is_array($value['contacts'] ?? null) ? $value['contacts'] : [];
        foreach ($value['messages'] ?? [] as $message) {
            if (! is_array($message)) {
                continue;
            }
            try {
                $this->store($message, $phoneId, $contacts);
            } catch (\Throwable $e) {
                Log::warning('Falha ao tratar mensagem recebida no WhatsApp', ['error' => $e->getMessage()]);
            }
        }
    }

    /** @param  array<string, mixed>  $value  valor do campo "user_preferences" (stop: parou as ofertas; resume: retomou) */
    public function preferences(array $value): void
    {
        foreach ($value['user_preferences'] ?? [] as $p) {
            if (! is_array($p) || ($p['category'] ?? null) !== 'marketing_messages') {
                continue;
            }
            $waId = is_string($p['wa_id'] ?? null) ? $p['wa_id'] : null;
            match ($p['value'] ?? null) {
                'stop' => $this->consent->revokeWhatsapp($waId, 'meta'),
                'resume' => $this->consent->resumeWhatsapp($waId, 'meta'),
                default => null,
            };
        }
    }

    public static function intent(?string $text): string
    {
        if (MarketingConsent::isStop($text)) {
            return 'optout';
        }
        $t = strtoupper(trim((string) preg_replace('/\s+/', ' ', Str::ascii((string) $text))));

        return match (true) {
            in_array($t, self::HELP, true) => 'help',
            in_array($t, self::NEGATIVE, true) => 'negative',
            in_array($t, self::POSITIVE, true) => 'positive',
            in_array($t, self::NEUTRAL, true) => 'neutral',
            default => 'text',
        };
    }

    /**
     * @param  array<string, mixed>  $msg
     * @param  list<array<string, mixed>>  $contacts  contatos do evento (nome do perfil no WhatsApp e BSUID)
     */
    protected function store(array $msg, ?string $phoneId, array $contacts = []): void
    {
        $wamid = is_string($msg['id'] ?? null) ? $msg['id'] : null;
        if (! $wamid || WhatsappReply::where('wamid', $wamid)->exists()) {
            return; // reentrega do mesmo evento
        }
        $type = is_string($msg['type'] ?? null) ? $msg['type'] : 'unknown';
        // Quem ativou nome de usuário pode vir sem o número (from), só com o BSUID (from_user_id).
        $from = is_string($msg['from'] ?? null) ? (string) preg_replace('/\D+/', '', $msg['from']) : '';
        [$bsuid, $profile] = $this->sender($msg, $contacts, $from);
        if ($from === '' && ! $bsuid) {
            Log::warning('Mensagem recebida no WhatsApp sem número e sem BSUID: não entrou no Chat', ['wamid' => $wamid, 'type' => $type, 'bsuid_length' => is_string($msg['from_user_id'] ?? null) ? strlen($msg['from_user_id']) : null]);

            return;
        }
        // Arquivo: a legenda (ou o nome do arquivo) é o texto; o arquivo vem da Meta pela fila (FetchWhatsAppMedia).
        $text = match ($type) {
            'button' => $msg['button']['text'] ?? $msg['button']['payload'] ?? null,
            'text' => $msg['text']['body'] ?? null,
            'interactive' => $msg['interactive']['button_reply']['title'] ?? $msg['interactive']['list_reply']['title'] ?? null,
            'image', 'video', 'document' => $msg[$type]['caption'] ?? $msg[$type]['filename'] ?? null,
            'location' => trim(($msg['location']['name'] ?? '').' '.($msg['location']['address'] ?? '')) ?: null,
            'contacts' => $msg['contacts'][0]['name']['formatted_name'] ?? null,
            'reaction' => $msg['reaction']['emoji'] ?? null,
            default => null,
        };
        $text = is_string($text) ? mb_substr(trim($text), 0, 1000) : null;
        $contextId = is_string($msg['context']['id'] ?? null) ? $msg['context']['id'] : null;
        $original = $contextId ? WhatsappMessage::where('wamid', $contextId)->first() : null;
        $journey = $original ? JourneySend::where('whatsapp_message_id', $original->id)->first() : null;
        // Só com o BSUID: vale o número que a conversa dele já conhece (de uma mensagem anterior com os dois).
        $number = $from !== '' ? $from : (string) SupportConversation::where('bsuid', $bsuid)->value('wa_id');
        // Resposta a um aviso de envelope: o user_id da mensagem é quem enviou o documento, não quem escreve.
        $user = ($original && ! $original->recipient_id ? $original->user : null) ?? $this->consent->usersByWhatsapp($number)->first();
        // Confirmar/Cancelar da confirmação do cadastro: não é pedido para parar ("CANCELAR") nem conversa para a equipe.
        $signupAnswer = SignupWhatsApp::isAnswer($type, $original);
        $intent = in_array($type, self::SILENT, true) || $signupAnswer ? 'text' : self::intent($text);

        $reply = WhatsappReply::create([
            'wamid' => $wamid,
            'from' => $from !== '' ? mb_substr($from, 0, 20) : null,
            'bsuid' => $bsuid,
            'user_id' => $user?->id,
            'whatsapp_message_id' => $original?->id,
            'journey_send_id' => $journey?->id,
            'phone_number_id' => $phoneId,
            'type' => mb_substr($type, 0, 20),
            'text' => $text,
            'media' => $media = $this->media($type, $msg),
            'intent' => $intent,
        ]);
        if ($journey && in_array($intent, ['help', 'negative', 'positive', 'neutral'], true)) {
            $journey->update(['reply' => mb_substr((string) $text, 0, 60), 'replied_at' => now()]);
        }
        if ($intent === 'optout') {
            $this->consent->revokeWhatsapp($number, 'whatsapp', $bsuid);
            // Sem número conhecido: sai o usuário que recebeu a mensagem respondida (jornada, boas-vindas).
            if ($number === '' && $user) {
                $this->consent->revoke($user, ['whatsapp'], 'whatsapp');
            }
        }
        if ($user && in_array($intent, ['help', 'negative'], true)) {
            $this->consent->pause($user, 7);
        }
        $conversation = $this->chat->received($reply, is_string($profile['profile']['name'] ?? null) ? $profile['profile']['name'] : null, $user);
        if ($intent === 'optout' && ! $conversation->marketing_stopped_at) {
            // Primeira mensagem do número: a conversa nasceu agora e guarda o pedido (o modelo de marketing do Chat confere).
            $conversation->forceFill(['marketing_stopped_at' => now()])->save();
        }
        if ($signupAnswer) {
            app(SignupWhatsApp::class)->answer($reply, $original, is_string($msg['button']['payload'] ?? null) ? $msg['button']['payload'] : $text);
        } elseif (! in_array($type, self::SILENT, true)) {
            AnswerWhatsAppReply::dispatch($reply->id);
        }
        if (! empty($media['id'])) {
            try {
                Bus::dispatch(new FetchWhatsAppMedia($reply->id));
            } catch (\Throwable $e) {
                Log::warning('Falha ao baixar o arquivo recebido no WhatsApp', ['reply_id' => $reply->id, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * BSUID de quem escreveu (from_user_id ou o user_id do contato) e o contato do evento (nome do perfil): o do mesmo
     * número ou do mesmo BSUID; sem como conferir, o primeiro do evento. O BSUID do contato só vale para o contato que
     * corresponde à mensagem (ou o único do evento, quando ela não traz o número).
     *
     * @param  array<string, mixed>  $msg
     * @param  list<mixed>  $contacts
     * @return array{0: string|null, 1: array<string, mixed>}
     */
    protected function sender(array $msg, array $contacts, string $from): array
    {
        $bsuid = WhatsAppChat::bsuid($msg['from_user_id'] ?? null);
        $contacts = array_values(array_filter($contacts, 'is_array'));
        $match = collect($contacts)->first(fn (array $c) => ($from !== '' && is_string($c['wa_id'] ?? null) && preg_replace('/\D+/', '', $c['wa_id']) === $from)
            || ($bsuid && ($c['user_id'] ?? null) === $bsuid));
        $bsuid ??= WhatsAppChat::bsuid(($match ?? ($from === '' && count($contacts) === 1 ? $contacts[0] : []))['user_id'] ?? null);

        return [$bsuid, $match ?? ($contacts[0] ?? [])];
    }

    /**
     * Arquivo recebido (id na Meta, formato, nome do documento e se o áudio é mensagem de voz) e a localização.
     *
     * @param  array<string, mixed>  $msg
     * @return array<string, mixed>|null
     */
    protected function media(string $type, array $msg): ?array
    {
        $m = is_array($msg[$type] ?? null) ? $msg[$type] : [];
        $text = fn (string $key) => is_string($m[$key] ?? null) && trim($m[$key]) !== '' ? mb_substr(trim($m[$key]), 0, 200) : null;

        return match ($type) {
            'image', 'video', 'audio', 'document', 'sticker' => $text('id') ? array_filter(['type' => $type, 'id' => $text('id'), 'mime' => $text('mime_type'), 'name' => $type === 'document' ? $text('filename') : null, 'voice' => $type === 'audio' && ! empty($m['voice']) ? true : null]) : null,
            'location' => is_numeric($m['latitude'] ?? null) && is_numeric($m['longitude'] ?? null) ? ['type' => 'location', 'lat' => (float) $m['latitude'], 'lng' => (float) $m['longitude']] : null,
            default => null,
        };
    }

    /** Resposta automática e aviso ao suporte (chamado pela fila). */
    public function answer(WhatsappReply $reply): void
    {
        if ($reply->answered) {
            return;
        }
        if ($this->teamAttending($reply)) {
            $reply->update(['answered' => true]);

            return;
        }
        $this->automatic($reply);
    }

    /**
     * A fila desistiu da resposta (AnswerWhatsAppReply: erro ou tempo esgotado): se a mensagem ainda está sem resposta,
     * sai a confirmação automática e a equipe recebe o aviso, uma vez. Já respondida ou com a equipe atendendo, nada sai.
     */
    public function giveUp(WhatsappReply $reply): void
    {
        $reply->refresh();
        if ($reply->answered) {
            return;
        }
        if ($this->teamAttending($reply)) {
            $reply->update(['answered' => true]);

            return;
        }
        $this->automatic($reply, true);
    }

    /** Equipe atendendo (alguém assumiu a conversa): nada automático, só a confirmação do SAIR. */
    protected function teamAttending(WhatsappReply $reply): bool
    {
        $c = $reply->conversation;

        return $c && $c->assigned_to && $reply->intent !== 'optout';
    }

    /**
     * Resposta automática pelo número que recebeu a mensagem e aviso ao suporte. $failed: a fila desistiu da resposta
     * (a confirmação sai sempre e a equipe recebe o aviso).
     */
    protected function automatic(WhatsappReply $reply, bool $failed = false): void
    {
        $conversation = $reply->conversation;
        $settings = JourneyService::settings();
        $hours = $settings['support_hours'];
        $text = match ($reply->intent) {
            // Quem tem cadastro volta em Meu perfil.
            'optout' => 'Pronto, você não vai mais receber dicas e ofertas do *ODSign* por aqui.'.($reply->user || $this->consent->usersByWhatsapp((string) $reply->from)->isNotEmpty() ? ' Para voltar, acesse Meu perfil › Comunicações.' : ''),
            'help' => "Recebemos o seu pedido de ajuda. Nossa equipe vai entrar em contato com você em {$hours}.",
            'negative' => 'Sentimos muito. Conte o que aconteceu respondendo esta mensagem: nossa equipe vai entrar em contato com você.',
            'positive' => 'Que bom! Obrigado por usar o *ODSign*.'.($settings['review_url'] !== '' ? ' Se puder, deixe a sua avaliação: '.$settings['review_url'] : ''),
            'neutral' => 'Obrigado! O que faltou para ser ótimo? Responda com uma frase.',
            default => ! $failed && $this->acknowledgedRecently($reply) ? null : "Recebemos a sua mensagem. Nossa equipe vai entrar em contato com você em {$hours}.",
        };
        if (in_array($reply->intent, ['help', 'negative', 'text'], true) || $failed) {
            $this->notifySupport($reply);
        }
        // Para a conversa: o número ou, de quem usa nome de usuário e não mandou o número, o BSUID.
        $to = $conversation?->address() ?: (string) $reply->from;
        // No máximo 3 respostas automáticas por hora para a mesma pessoa (proteção contra conversa em loop com robôs):
        // contam só as que saíram.
        $sentLastHour = WhatsappMessage::where('action', 'relationship_reply')->where('created_at', '>=', now()->subHour())
            ->when($conversation, fn ($q) => $q->where('conversation_id', $conversation->id), fn ($q) => $q->where('to', $to))->count();
        if ($text && $to !== '' && ($sentLastHour < 3 || $reply->intent === 'optout')) {
            $user = $reply->user;
            app(WhatsAppService::class)->sendText($to, $text, $reply->phone_number_id, ['user_id' => $user?->id, 'account_id' => $user?->account_id]);
        }
        $reply->update(['answered' => true]);
    }

    protected function acknowledgedRecently(WhatsappReply $reply): bool
    {
        return $this->samePerson($reply)->where('intent', 'text')->where('answered', true)->whereKeyNot($reply->id)->where('updated_at', '>=', now()->subHours(12))->exists();
    }

    /** Mensagens recebidas da mesma pessoa: as da conversa (com número ou só o BSUID) ou, sem ela, as do mesmo número. */
    protected function samePerson(WhatsappReply $reply): Builder
    {
        return $reply->conversation_id ? WhatsappReply::where('conversation_id', $reply->conversation_id) : WhatsappReply::where('from', (string) $reply->from);
    }

    /** E-mail aos Superadmins ativos com quem escreveu, a conta e a mensagem, com o botão para responder pelo Chat. */
    public function notifySupport(WhatsappReply $reply): void
    {
        $user = $reply->user;
        $conversation = $reply->conversation;
        $label = WhatsappReply::INTENT_LABELS[$reply->intent] ?? 'Mensagem';
        $details = array_values(array_filter([
            ['label' => 'Celular', 'value' => $conversation ? $conversation->numberLabel() : Phone::format(Phone::fromWaId($reply->from))],
            $conversation?->name ? ['label' => 'Nome no WhatsApp', 'value' => $conversation->name] : null,
            $user ? ['label' => 'Cadastro com o celular', 'value' => $user->name.' · '.$user->email] : null,
            $user?->account ? ['label' => 'Conta', 'value' => $user->account->name] : null,
            $reply->journey ? ['label' => 'Respondeu à mensagem', 'value' => WhatsAppActions::label($reply->journey->step)] : null,
        ]));
        $messages = $reply->text ? [['label' => 'Mensagem', 'text' => $reply->text]] : [];
        $url = $conversation ? route('superadmin.support.index', ['conversa' => $conversation->id]) : null;
        // Sino da equipe (módulo Atendimento): junta as mensagens da mesma conversa enquanto ninguém abre o aviso. O e-mail
        // vai para as mesmas pessoas (quem pode abrir o Chat).
        app(PlatformAlerts::class)->whatsappSupport($reply);
        $team = PlatformAlerts::supportEmails();
        foreach ($team as $to) {
            app(Notifier::class)->plain($to, 'WhatsApp: '.$label.($user ? ' de '.$user->name : ''), $label.' pelo WhatsApp', [], $url ? 'Responder no Chat' : null, $url, null, [
                'icon' => 'lembrete',
                'illustration' => 'atendimento',
                'lead' => 'Mensagem recebida no WhatsApp da plataforma. Responda em Superadmin › Atendimento (dentro de 24 h da última mensagem da pessoa) ou pelo e-mail.',
                'replyToEmail' => $user?->email,
                'details' => $details,
                'messages' => $messages,
            ]);
        }
    }
}
