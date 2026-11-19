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
use App\Services\Support\AppSupport;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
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
 * - Assistente de IA ligado (SupportAssistant) e conversa com a IA: pedidos de ajuda, texto livre e a nota do
 *   atendimento vão para a IA, que resolve o atendimento sem passar para a equipe; se ela falhar (erro, recusa, sem
 *   texto ou a Meta não aceitou a resposta), sai a confirmação automática e a equipe recebe o aviso por e-mail (pode
 *   assumir pelo Chat). Conversa travada por outra resposta ou pelo lembrete: a fila tenta de novo e, se desistir, sai
 *   a confirmação com o aviso (giveUp). Quem pede para falar com alguém ("Quero ajuda", "Falar com alguém") recebe a
 *   resposta da IA e a equipe recebe o aviso no sino e por e-mail ("a IA continua atendendo" só quando ela respondeu).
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
        $intent = in_array($type, self::SILENT, true) ? 'text' : self::intent($text);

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
        if (! in_array($type, self::SILENT, true)) {
            // Com a IA, espera alguns segundos: quem manda várias mensagens seguidas recebe uma resposta só.
            $job = AnswerWhatsAppReply::dispatch($reply->id);
            if (app(SupportAssistant::class)->handles($conversation, $intent)) {
                $job->delay(now()->addSeconds(SupportAssistant::DEBOUNCE_SECONDS));
            }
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

    /**
     * Resposta (IA ou automática) e aviso ao suporte (chamado pela fila). Com a conversa travada pela IA (outra
     * resposta ou o lembrete), lança AssistantBusyException sem marcar a mensagem: a fila tenta de novo.
     */
    public function answer(WhatsappReply $reply): void
    {
        if ($reply->answered) {
            return;
        }
        $conversation = $reply->conversation;
        $assistant = app(SupportAssistant::class);
        $aiFailed = false;
        if ($this->teamAttending($reply, $assistant)) {
            $reply->update(['answered' => true]);

            return;
        }
        if ($conversation && $assistant->handles($conversation, (string) $reply->intent)) {
            $outcome = $assistant->answer($reply);
            if ($outcome === SupportAssistant::BUSY) {
                throw new AssistantBusyException($reply->id);
            }
            if ($outcome !== SupportAssistant::FAILED) {
                // Pediu para falar com alguém ("Quero ajuda", "Falar com alguém"): a equipe recebe o aviso no sino e
                // por e-mail (pode assumir pelo Chat), dizendo que a IA continua atendendo só quando a resposta da IA
                // saiu (esta ou a que considerou esta mensagem). Sem resposta da IA (limite por hora), o aviso comum;
                // com a equipe já atendendo (assumiu enquanto a IA escrevia), nada.
                if ($reply->intent === 'help') {
                    $conversation->refresh();
                    $aiAnswered = $outcome === SupportAssistant::SENT || (int) $conversation->answered_reply_id >= $reply->id;
                    // Um aviso por resposta da IA: dois pedidos (o botão e a mesma frase digitada) cobertos pela mesma
                    // resposta não mandam dois e-mails.
                    $first = ! $aiAnswered || Cache::add('whatsapp-help-notice:'.$conversation->id.':'.(int) $conversation->answered_reply_id, true, now()->addHour());
                    if (($aiAnswered || $conversation->mode === 'ai') && $first) {
                        $this->notifySupport($reply, $aiAnswered);
                    }
                }
                $reply->update(['answered' => true]);

                return;
            }
            // A IA não conseguiu responder: confirmação automática e aviso técnico à equipe (que pode assumir pelo Chat).
            $aiFailed = true;
        }
        $this->automatic($reply, $aiFailed);
    }

    /**
     * A fila desistiu da resposta (AnswerWhatsAppReply: erro, tempo esgotado ou a conversa travada demais): se a
     * mensagem ainda está sem resposta, sai a confirmação automática e a equipe recebe o aviso, uma vez. Já respondida
     * (também pela resposta da IA que considerou esta mensagem) ou com a equipe atendendo, nada sai.
     */
    public function giveUp(WhatsappReply $reply): void
    {
        $reply->refresh();
        if ($reply->answered) {
            return;
        }
        $conversation = $reply->conversation;
        $assistant = app(SupportAssistant::class);
        if (($conversation && (int) $conversation->answered_reply_id >= $reply->id) || $this->teamAttending($reply, $assistant)) {
            $reply->update(['answered' => true]);

            return;
        }
        $this->automatic($reply, $assistant->handles($conversation, (string) $reply->intent));
    }

    /** Equipe atendendo (alguém assumiu, ou a IA passou a conversa): nada automático, só a confirmação do SAIR. */
    protected function teamAttending(WhatsappReply $reply, SupportAssistant $assistant): bool
    {
        $c = $reply->conversation;

        return $c && $c->mode === 'human' && $reply->intent !== 'optout' && ($c->assigned_to || $assistant->active());
    }

    /**
     * Resposta automática pelo número que recebeu a mensagem e aviso ao suporte. $aiFailed: a IA devia responder e não
     * conseguiu (a confirmação sai sempre e a equipe recebe o aviso).
     */
    protected function automatic(WhatsappReply $reply, bool $aiFailed): void
    {
        $conversation = $reply->conversation;
        $settings = JourneyService::settings();
        $hours = $settings['support_hours'];
        $text = match ($reply->intent) {
            // Quem tem cadastro volta em Meu perfil; quem só conversou pelo chat do site, no próprio chat.
            'optout' => 'Pronto, você não vai mais receber dicas e ofertas do *ODSign* por aqui.'.($reply->user || $this->consent->usersByWhatsapp((string) $reply->from)->isNotEmpty() ? ' Para voltar, acesse Meu perfil › Comunicações.' : ''),
            'help' => "Recebemos o seu pedido de ajuda. Nossa equipe vai entrar em contato com você em {$hours}.",
            'negative' => 'Sentimos muito. Conte o que aconteceu respondendo esta mensagem: nossa equipe vai entrar em contato com você.',
            'positive' => 'Que bom! Obrigado por usar o *ODSign*.'.($settings['review_url'] !== '' ? ' Se puder, deixe a sua avaliação: '.$settings['review_url'] : ''),
            'neutral' => 'Obrigado! O que faltou para ser ótimo? Responda com uma frase.',
            'rating' => 'Obrigado pela avaliação!',
            default => ! $aiFailed && $this->acknowledgedRecently($reply) ? null : "Recebemos a sua mensagem. Nossa equipe vai entrar em contato com você em {$hours}.",
        };
        if (in_array($reply->intent, ['help', 'negative', 'text'], true) || $aiFailed) {
            $this->notifySupport($reply);
        }
        // Para a conversa: o número ou, de quem usa nome de usuário e não mandou o número, o BSUID.
        $to = $conversation?->address() ?: (string) $reply->from;
        // No máximo 3 respostas automáticas por hora para a mesma pessoa (proteção contra conversa em loop com robôs):
        // contam só as que saíram, não as mensagens que a IA respondeu (a confirmação de falha da IA sai sempre).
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

    /**
     * E-mail aos Superadmins ativos com quem escreveu, a conta e a mensagem, com o botão para responder pelo Chat.
     * $aiAnswering: pedido para falar com alguém em conversa que continua com a IA (a equipe pode assumir).
     */
    public function notifySupport(WhatsappReply $reply, bool $aiAnswering = false): void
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
        $team = AppSupport::teamEmails();
        foreach ($team as $to) {
            app(Notifier::class)->plain($to, 'WhatsApp: '.$label.($user ? ' de '.$user->name : ''), $label.' pelo WhatsApp', [], $url ? 'Responder no Chat' : null, $url, null, [
                'icon' => 'lembrete',
                'illustration' => 'atendimento',
                'lead' => $aiAnswering
                    ? 'A pessoa pediu para falar com alguém no WhatsApp da plataforma. A IA continua atendendo; para falar você com a pessoa, assuma a conversa em Superadmin › Atendimento (dentro de 24 h da última mensagem da pessoa).'
                    : 'Mensagem recebida no WhatsApp da plataforma. Responda em Superadmin › Atendimento (dentro de 24 h da última mensagem da pessoa) ou pelo e-mail.',
                'replyToEmail' => $user?->email,
                'details' => $details,
                'messages' => $messages,
            ]);
        }
    }
}
