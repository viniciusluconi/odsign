<?php

namespace App\Services\WhatsApp;

use App\Jobs\AnswerWhatsAppReply;
use App\Jobs\FetchWhatsAppMedia;
use App\Models\JourneySend;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Services\Consent\MarketingConsent;
use App\Services\Journeys\JourneyService;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Support\Phone;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Mensagens recebidas no WhatsApp da plataforma (campo "messages" do webhook) e o "parar ofertas" do próprio WhatsApp
 * (campo "user_preferences"):
 *
 * - SAIR (também PARAR, CANCELAR, STOP) ou "Parar promoções": tira o aceite na hora e confirma.
 * - "Quero ajuda", "Falar com alguém", "Tive dificuldade" e nota de 0 a 6: resposta automática, e-mail ao suporte
 *   (Superadmins) e marketing suspenso por 7 dias.
 * - "Gostei muito" e nota 9 ou 10: agradecimento (e o link de avaliação, se configurado); "Foi ok" e 7 ou 8: pergunta
 *   o que faltou. Texto livre: confirmação (uma vez a cada 12 h) e e-mail ao suporte.
 *
 * As respostas saem em segundo plano (AnswerWhatsAppReply), pelo número que recebeu, no máximo 3 por hora por número
 * (proteção contra conversa em loop com robôs). Cada mensagem entra na conversa do número (WhatsAppChat), que a
 * equipe responde em Superadmin › WhatsApp › Chat:
 *
 * - Assistente de IA ligado (SupportAssistant) e conversa com a IA: pedidos de ajuda, texto livre e a nota do
 *   atendimento vão para a IA, que resolve o atendimento sem passar para a equipe; se ela falhar, sai a confirmação
 *   automática e a equipe recebe o aviso por e-mail (pode assumir pelo Chat).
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

    /** @param  array<string, mixed>  $value  valor do campo "user_preferences" */
    public function preferences(array $value): void
    {
        foreach ($value['user_preferences'] ?? [] as $p) {
            if (is_array($p) && ($p['category'] ?? null) === 'marketing_messages' && ($p['value'] ?? null) === 'stop') {
                $this->consent->revokeWhatsapp(is_string($p['wa_id'] ?? null) ? $p['wa_id'] : null, 'meta');
            }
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
     * @param  list<array<string, mixed>>  $contacts  contatos do evento (nome do perfil no WhatsApp)
     */
    protected function store(array $msg, ?string $phoneId, array $contacts = []): void
    {
        $wamid = is_string($msg['id'] ?? null) ? $msg['id'] : null;
        $from = is_string($msg['from'] ?? null) ? (string) preg_replace('/\D+/', '', $msg['from']) : '';
        if (! $wamid || $from === '' || WhatsappReply::where('wamid', $wamid)->exists()) {
            return; // reentrega do mesmo evento
        }
        $type = is_string($msg['type'] ?? null) ? $msg['type'] : 'unknown';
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
        // Resposta a um aviso de envelope: o user_id da mensagem é quem enviou o documento, não quem escreve.
        $user = ($original && ! $original->recipient_id ? $original->user : null) ?? $this->consent->usersByWhatsapp($from)->first();
        $intent = in_array($type, self::SILENT, true) ? 'text' : self::intent($text);

        $reply = WhatsappReply::create([
            'wamid' => $wamid,
            'from' => mb_substr($from, 0, 20),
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
            $this->consent->revokeWhatsapp($from, 'whatsapp');
        }
        if ($user && in_array($intent, ['help', 'negative'], true)) {
            $this->consent->pause($user, 7);
        }
        $profile = collect($contacts)->first(fn ($c) => is_array($c) && preg_replace('/\D+/', '', (string) ($c['wa_id'] ?? '')) === $from) ?? ($contacts[0] ?? []);
        $conversation = $this->chat->received($reply, is_string($profile['profile']['name'] ?? null) ? $profile['profile']['name'] : null, $user);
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

    /** Resposta (IA ou automática) e aviso ao suporte (chamado pela fila). */
    public function answer(WhatsappReply $reply): void
    {
        if ($reply->answered) {
            return;
        }
        $conversation = $reply->conversation;
        $assistant = app(SupportAssistant::class);
        $aiFailed = false;
        // Equipe atendendo (alguém assumiu, ou a IA passou a conversa): nada automático, só a confirmação do SAIR.
        if ($conversation && $conversation->mode === 'human' && $reply->intent !== 'optout' && ($conversation->assigned_to || $assistant->active())) {
            $reply->update(['answered' => true]);

            return;
        }
        if ($assistant->handles($conversation, (string) $reply->intent)) {
            if ($assistant->answer($reply)) {
                $reply->update(['answered' => true]);

                return;
            }
            // A IA não conseguiu responder: confirmação automática e aviso técnico à equipe (que pode assumir pelo Chat).
            $aiFailed = true;
        }
        $settings = JourneyService::settings();
        $hours = $settings['support_hours'];
        $text = match ($reply->intent) {
            'optout' => 'Pronto, você não vai mais receber dicas e ofertas do *ODSign* por aqui. Para voltar, acesse Meu perfil › Comunicações.',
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
        $answeredLastHour = WhatsappReply::where('from', $reply->from)->where('answered', true)->where('updated_at', '>=', now()->subHour())->count();
        if ($text && ($answeredLastHour < 3 || $reply->intent === 'optout')) {
            $user = $reply->user;
            app(WhatsAppService::class)->sendText($reply->from, $text, $reply->phone_number_id, ['user_id' => $user?->id, 'account_id' => $user?->account_id]);
        }
        $reply->update(['answered' => true]);
    }

    protected function acknowledgedRecently(WhatsappReply $reply): bool
    {
        return WhatsappReply::where('from', $reply->from)->where('intent', 'text')->where('answered', true)->whereKeyNot($reply->id)->where('updated_at', '>=', now()->subHours(12))->exists();
    }

    /** E-mail aos Superadmins ativos com quem escreveu, a conta e a mensagem, com o botão para responder pelo Chat. */
    public function notifySupport(WhatsappReply $reply): void
    {
        $user = $reply->user;
        $conversation = $reply->conversation;
        $label = WhatsappReply::INTENT_LABELS[$reply->intent] ?? 'Mensagem';
        $details = array_values(array_filter([
            ['label' => 'Celular', 'value' => Phone::format($conversation?->phone ?: Phone::fromWaId($reply->from))],
            $conversation?->name ? ['label' => 'Nome no WhatsApp', 'value' => $conversation->name] : null,
            $user ? ['label' => 'Cadastro com o celular', 'value' => $user->name.' · '.$user->email] : null,
            $user?->account ? ['label' => 'Conta', 'value' => $user->account->name] : null,
            $reply->journey ? ['label' => 'Respondeu à mensagem', 'value' => WhatsAppActions::label($reply->journey->step)] : null,
        ]));
        $messages = $reply->text ? [['label' => 'Mensagem', 'text' => $reply->text]] : [];
        $url = $conversation ? route('superadmin.whatsapp.index', ['tab' => 'chat', 'conversa' => $conversation->id]) : null;
        // Sino da equipe (módulo Integrações): junta as mensagens da mesma conversa enquanto ninguém abre o aviso.
        app(PlatformAlerts::class)->whatsappSupport($reply);
        $team = User::where('is_superadmin', true)->where('status', 'active')->pluck('email')->filter()->unique();
        foreach ($team as $to) {
            app(Notifier::class)->plain($to, 'WhatsApp: '.$label.($user ? ' de '.$user->name : ''), $label.' pelo WhatsApp', [], $url ? 'Responder no Chat' : null, $url, null, [
                'icon' => 'lembrete',
                'lead' => 'Mensagem recebida no WhatsApp da plataforma. Responda pelo Chat em Superadmin › WhatsApp (dentro de 24 h da última mensagem da pessoa) ou pelo e-mail.',
                'replyToEmail' => $user?->email,
                'details' => $details,
                'messages' => $messages,
            ]);
        }
    }
}
