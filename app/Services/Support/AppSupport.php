<?php

namespace App\Services\Support;

use App\Jobs\AnswerSupportMessage;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Docs\ProductReference;
use App\Services\Help\HelpCenter;
use App\Services\Journeys\JourneyService;
use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationCenter;
use App\Services\Notifications\PlatformAlerts;
use App\Services\Notifier;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use App\Support\SiteLinks;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Chat do app (painel Ajuda): o canal "app" do atendimento, com a mesma IA (SupportAssistant) e o mesmo Chat do
 * Superadmin (WhatsAppChat) do WhatsApp. Fase 1 do suporte por IA (docs/estrategia-suporte-ia.md).
 *
 * - Uma conversa contínua por usuário (SupportConversation com channel "app" e user_id do dono), com atendimentos como
 *   no WhatsApp (abre quando a pessoa escreve, encerra pela nota ou sem resposta, reabre se ela voltar).
 * - A identidade é a sessão: o dono da conversa, ativo, com conta e sem ser Superadmin; o "acessar como" não usa o
 *   chat (só leitura). As rotas conferem isso (availableFor) e as ferramentas, de novo (SupportConversation::owner).
 * - A mensagem da pessoa vai para a IA pela fila assistant (AnswerSupportMessage); sem a IA (sem API key) ou com a
 *   equipe atendendo sem ninguém ter assumido, sai a confirmação automática e a equipe recebe o aviso.
 * - Pedir uma pessoa (botão Falar com a equipe ou a ferramenta chamar_equipe) avisa a equipe no sino e por e-mail,
 *   um aviso por TEAM_NOTICE_MINUTES; a IA continua atendendo até alguém assumir pelo Chat.
 * - Resposta da equipe: no painel, no sino da pessoa (support.reply) e, se ela não estiver com o painel aberto, por
 *   e-mail (no máximo um a cada EMAIL_EVERY_MINUTES por conversa).
 * - Liga e desliga pelo ajuste SETTING (Superadmin › Atendimento › Assistente); desligado, o botão Ajuda mostra só
 *   a central de ajuda.
 */
class AppSupport
{
    public const SETTING = 'support.app';

    public const DEFAULTS = ['enabled' => false];

    /** Tamanho máximo da mensagem da pessoa. */
    public const MAX_LENGTH = 2000;

    /** Mensagens da conversa que o painel carrega de uma vez. */
    public const PAGE = 50;

    /** Pedidos seguidos para falar com a equipe na mesma conversa: um aviso neste intervalo. */
    public const TEAM_NOTICE_MINUTES = 60;

    /** E-mail com a resposta da equipe: no máximo um por conversa neste intervalo. */
    public const EMAIL_EVERY_MINUTES = 30;

    /** Confirmação automática (sem a IA): no máximo uma neste intervalo, salvo depois de uma falha da IA. */
    public const ACK_HOURS = 12;

    /** E-mail à equipe sobre a mesma conversa: no máximo um neste intervalo (o sino junta todas as mensagens). */
    public const TEAM_EMAIL_MINUTES = 10;

    /** Resposta da IA na fila: o painel mostra "escrevendo…" e consulta mais vezes até ela sair (ou por este tempo). */
    public const PENDING_SECONDS = 150;

    /** Confirmações automáticas por conversa por hora (proteção contra loop), também depois de falha da IA. */
    public const MAX_ACK_PER_HOUR = 3;

    public function __construct(protected WhatsAppChat $chat) {}

    /** @return array{enabled: bool} */
    public static function settings(): array
    {
        $saved = json_decode((string) Setting::get(self::SETTING, ''), true);
        $s = (is_array($saved) ? $saved : []) + self::DEFAULTS;

        return ['enabled' => (bool) $s['enabled']];
    }

    /** @param  array<string, mixed>  $data */
    public static function save(array $data): void
    {
        Setting::put(self::SETTING, json_encode(array_intersect_key($data, self::DEFAULTS) + self::settings(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * O chat do app vale para esta pessoa agora? Ligado, usuário ativo e com conta, sem ser Superadmin (não é atendido
     * pela IA) e fora do "acessar como" (só leitura).
     */
    public static function availableFor(?User $user): bool
    {
        return $user && ! $user->is_superadmin && $user->status === 'active' && $user->account_id
            && ! session()->has('impersonator_id') && self::settings()['enabled'];
    }

    /**
     * A tela do app (o componente do Inertia), só quando é uma página que existe: nunca um texto livre do navegador.
     */
    public static function validScreen(?string $component): ?string
    {
        $component = trim((string) $component);

        return preg_match('#^[A-Z][A-Za-z0-9]*(/[A-Z][A-Za-z0-9]*){0,3}$#', $component) && is_file(resource_path("js/Pages/{$component}.vue")) ? $component : null;
    }

    /** Nome da tela para a IA e para o Chat: a área da referência do produto que a descreve (e o componente). */
    public static function screenLabel(?string $component): ?string
    {
        $component = self::validScreen($component);
        if (! $component) {
            return null;
        }
        $file = "resources/js/Pages/{$component}.vue";
        foreach (ProductReference::AREAS as $area) {
            foreach ($area['files'] as $pattern) {
                if (fnmatch($pattern, $file)) {
                    return $area['title'].' ('.$component.')';
                }
            }
        }

        return $component;
    }

    /** A conversa do usuário (uma só, criada na primeira mensagem ou na primeira abertura do painel). */
    public function conversation(User $user): SupportConversation
    {
        $find = fn () => SupportConversation::where('channel', 'app')->where('user_id', $user->id)->first();

        return $find() ?? Cache::lock('support-app-conversation:'.$user->id, 10)->block(5, fn () => $find() ?? SupportConversation::create([
            'channel' => 'app', 'user_id' => $user->id, 'account_id' => $user->account_id, 'name' => mb_substr($user->name, 0, 120), 'mode' => 'ai',
        ]));
    }

    /**
     * Mensagem da pessoa no painel: entra na conversa, abre o atendimento e vai para a IA (ou para a equipe).
     * $intent "human": o botão Falar com a equipe (a equipe é avisada na hora).
     */
    public function receive(User $user, string $text, string $intent = 'text', ?string $screen = null): SupportMessage
    {
        $c = $this->conversation($user);
        $screen = self::validScreen($screen);
        $text = trim(mb_substr($text, 0, self::MAX_LENGTH));
        $message = SupportMessage::create([
            'conversation_id' => $c->id, 'direction' => 'in', 'user_id' => $user->id, 'body' => $text,
            'intent' => $intent === 'human' ? 'human' : 'text', 'screen' => $screen,
        ]);
        $c->fill([
            'account_id' => $user->account_id,
            'name' => mb_substr($user->name, 0, 120),
            'last_inbound_at' => now(), 'last_message_at' => now(), 'last_direction' => 'in',
            'last_preview' => self::preview($text), 'unread' => min(9999, $c->unread + 1),
            'last_seen_at' => now(), 'screen' => $screen ?? $c->screen,
        ])->save();
        $this->route($c, $message);

        return $message;
    }

    /**
     * Depois de cada mensagem recebida no painel (app ou site): abre o atendimento, devolve para a IA quando a equipe
     * ficou HUMAN_IDLE_HOURS sem responder, avisa a equipe do pedido para falar com ela e manda a mensagem para a IA
     * (ou, sem a IA, a confirmação automática e o aviso).
     */
    protected function route(SupportConversation $c, SupportMessage $message): void
    {
        if ($c->closed_at || ! $c->opened_at) {
            $this->chat->open($c);
        }
        if ($c->mode === 'human' && $this->chat->lastTeamActivity($c)?->lt(now()->subHours(WhatsAppChat::HUMAN_IDLE_HOURS))) {
            $this->chat->handBack($c, null, 'A equipe ficou '.WhatsAppChat::HUMAN_IDLE_HOURS.' h sem responder');
        }
        $c->refresh();
        $aiAnswers = $c->mode === 'ai' && app(SupportAssistant::class)->activeFor($c);
        // Falar com a equipe: um aviso por pedido, dizendo se a IA continua atendendo.
        $notified = $message->intent === 'human' && $this->requestTeam($c, null, $message, $aiAnswers);
        if ($aiAnswers) {
            Cache::put(self::pendingKey($c), $message->id, now()->addSeconds(self::PENDING_SECONDS));
            AnswerSupportMessage::dispatch($message->id);
        } elseif (! ($c->mode === 'human' && $c->assigned_to)) {
            // Sem a IA no canal, ou aguardando alguém da equipe assumir: confirmação automática e aviso (sem repetir o do
            // pedido). Com alguém atendendo, a mensagem só aparece no Chat (não lida).
            $this->acknowledge($c, $message, false, ! $notified);
        }
    }

    /** Resposta da IA na fila para esta conversa (o painel mostra "escrevendo…"); AnswerSupportMessage apaga ao terminar. */
    public static function pendingKey(SupportConversation $c): string
    {
        return 'support-pending:'.$c->id;
    }

    /** Mensagem para a pessoa no painel: da IA, da equipe ou automática. */
    public function deliver(SupportConversation $c, string $text, string $source, ?User $by = null): SupportMessage
    {
        $message = SupportMessage::create(['conversation_id' => $c->id, 'direction' => 'out', 'source' => $source, 'user_id' => $by?->id, 'body' => $text]);
        $c->forceFill([
            'last_message_at' => now(), 'last_direction' => 'out', 'last_preview' => self::preview(str_replace('*', '', $text)),
            'user_unread' => min(9999, (int) $c->user_unread + 1), 'typing_until' => null,
        ])->save();

        return $message;
    }

    /** Resposta da equipe pelo Chat: no painel, no sino da pessoa e, se ela não estiver online, por e-mail. */
    public function teamReply(SupportConversation $c, User $by, string $text): SupportMessage
    {
        $message = $this->deliver($c, mb_substr($text, 0, 4096), 'team', $by);
        $this->notifyOwner($c, $message);

        return $message;
    }

    /**
     * A pessoa quer falar com alguém (botão ou chamar_equipe): aviso à equipe no sino e por e-mail, uma vez por
     * TEAM_NOTICE_MINUTES. $aiAnswering: a IA continua atendendo (o texto do e-mail diz isso só quando é verdade; sem
     * informar, vale o estado da conversa). Devolve false quando a equipe já tinha sido avisada há pouco.
     */
    public function requestTeam(SupportConversation $c, ?string $reason = null, ?SupportMessage $message = null, ?bool $aiAnswering = null): bool
    {
        if (! Cache::add('support-team-request:'.$c->id, true, now()->addMinutes(self::TEAM_NOTICE_MINUTES))) {
            return false;
        }
        ActivityLog::record('support_team_requested', $c, array_filter(['motivo' => $reason ? mb_substr($reason, 0, 300) : null]));
        $aiAnswering ??= $c->mode === 'ai' && app(SupportAssistant::class)->activeFor($c);
        $this->notifyTeam($c, $message?->body ?: $reason, 'Pedido para falar com a equipe', $aiAnswering);

        return true;
    }

    /** A IA não conseguiu responder (erro, recusa ou a fila desistiu): confirmação automática e aviso à equipe. */
    public function fallback(SupportMessage $message): void
    {
        $c = $message->conversation;
        if (! $c || (int) $c->answered_reply_id >= $message->id || $c->mode !== 'ai') {
            return;
        }
        $this->acknowledge($c, $message, true);
    }

    /**
     * Confirmação automática no painel e aviso à equipe ($notify false: a equipe acabou de ser avisada pelo pedido). Sem
     * falha da IA, no máximo uma a cada ACK_HOURS; sempre no máximo MAX_ACK_PER_HOUR por hora.
     */
    protected function acknowledge(SupportConversation $c, SupportMessage $message, bool $aiFailed = false, bool $notify = true): void
    {
        if ($notify) {
            $this->notifyTeam($c, $message->body, $aiFailed ? 'A IA não conseguiu responder' : 'Mensagem para a equipe', false);
        }
        $auto = fn (int $hours) => SupportMessage::where('conversation_id', $c->id)->where('direction', 'out')->where('source', 'auto')->where('created_at', '>=', now()->subHours($hours));
        if ($auto(1)->count() >= self::MAX_ACK_PER_HOUR || (! $aiFailed && $auto(self::ACK_HOURS)->exists())) {
            return;
        }
        $hours = JourneyService::settings()['support_hours'];
        $this->deliver($c, $c->isSite()
            ? 'Recebemos a sua mensagem. A equipe do *ODSign* responde por aqui e '.($c->contact?->phone ? 'pelo WhatsApp' : 'no e-mail')." que você informou, em {$hours}."
            : "Recebemos a sua mensagem. A equipe do *ODSign* responde por aqui, em {$hours}, e você recebe um aviso no sino.", 'auto');
    }

    /**
     * O que o painel mostra: as mensagens (as últimas PAGE ou as novas depois de $after), quem está escrevendo e o
     * andamento do atendimento. Com $seen, a pessoa viu: as mensagens para ela ficam vistas e ela conta como online.
     *
     * @return array<string, mixed>
     */
    public function thread(SupportConversation $c, int $after = 0, bool $seen = true): array
    {
        $q = SupportMessage::with('user:id,name')->where('conversation_id', $c->id);
        $rows = $after > 0
            ? $q->where('id', '>', $after)->orderBy('id')->limit(self::PAGE)->get()
            : $q->latest('id')->limit(self::PAGE)->get()->reverse()->values();
        if ($seen) {
            $this->seen($c);
        }

        return [
            'messages' => $rows->map(fn (SupportMessage $m) => [
                'id' => $m->id,
                'from' => $m->inbound() ? 'me' : ($m->source ?: 'auto'),
                // Da equipe, só o primeiro nome de quem respondeu.
                'author' => match (true) {
                    $m->inbound() => null,
                    $m->source === 'team' => trim(strtok((string) $m->user?->name, ' ') ?: 'Equipe'),
                    $m->source === 'ai' => 'Assistente virtual',
                    default => 'ODSign',
                },
                'text' => (string) $m->body,
                'at' => $m->created_at?->toIso8601String(),
            ])->all(),
            'typing' => (bool) $c->typing_until?->isFuture(),
            // Quem escreve agora: a IA ou alguém da equipe (o "digitando…" do Chat).
            'typing_by' => WhatsAppChat::typingBy($c),
            'team' => $c->mode === 'human',
            'closed' => (bool) $c->closed_at,
            'awaiting_rating' => (bool) $c->rating_requested_at && ! $c->closed_at,
            'rating' => $c->closed_at ? $c->rating : null,
            // Resposta da IA na fila para a última mensagem da pessoa: o painel consulta mais vezes.
            'pending' => $c->last_direction === 'in' && Cache::has(self::pendingKey($c)),
        ];
    }

    /** Nota de 1 a 5 nos botões do painel (só depois de a IA pedir). */
    public function rate(SupportConversation $c, int $rating): bool
    {
        if (! $c->rating_requested_at || $c->closed_at) {
            return false;
        }
        $this->chat->rate($c, $rating);

        return true;
    }

    /**
     * E-mails da equipe que atende (Superadmins ativos com o módulo Atendimento): os avisos de conversa por e-mail vão só
     * para quem pode abrir o Chat, como os do sino.
     *
     * @return Collection<int, string>
     */
    public static function teamEmails(): Collection
    {
        return User::where('is_superadmin', true)->where('status', 'active')->get()
            ->filter(fn (User $u) => feature('superadmin.support', $u))->pluck('email')->filter()->unique()->values();
    }

    /** Mensagens da pessoa que ela ainda não viu, para o botão Ajuda (0 sem conversa). */
    public static function unread(User $user): int
    {
        return (int) SupportConversation::where('channel', 'app')->where('user_id', $user->id)->value('user_unread');
    }

    /** A pessoa viu o painel: mensagens vistas, contador zerado e online agora (sem mexer no updated_at da conversa). */
    protected function seen(SupportConversation $c): void
    {
        try {
            if ($c->user_unread > 0) {
                SupportMessage::where('conversation_id', $c->id)->where('direction', 'out')->whereNull('read_at')->toBase()->update(['read_at' => now()]);
            }
            if ($c->user_unread > 0 || ! $c->last_seen_at || $c->last_seen_at->lt(now()->subSeconds(10))) {
                SupportConversation::whereKey($c->id)->toBase()->update(['user_unread' => 0, 'last_seen_at' => now()]);
                $c->forceFill(['user_unread' => 0, 'last_seen_at' => now()])->syncOriginalAttributes(['user_unread', 'last_seen_at']);
            }
        } catch (\Throwable $e) {
            Log::info('Chat do app: não foi possível marcar como visto', ['conversation_id' => $c->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Sino da pessoa e, se ela não estiver com o painel aberto, o e-mail com a resposta da equipe (no site, o WhatsApp
     * informado no chat, notifyContact). Nunca lança.
     */
    protected function notifyOwner(SupportConversation $c, SupportMessage $message): void
    {
        if ($c->isSite()) {
            $this->notifyContact($c, $message);

            return;
        }
        $user = $c->owner();
        if (! $user) {
            return;
        }
        $author = trim(strtok((string) $message->user?->name, ' ') ?: 'A equipe');
        NotificationCenter::safely(fn () => app(NotificationCenter::class)->send($user, 'support.reply', ['actor' => $author, 'text' => $message->body], 'conversation', $c->id, 'support-reply:'.$c->id));
        if ($c->online() || ! NotificationCatalog::wants($user, 'support.reply', 'email') || ! Cache::add('support-reply-email:'.$c->id, true, now()->addMinutes(self::EMAIL_EVERY_MINUTES))) {
            return;
        }
        try {
            app(Notifier::class)->plain($user->email, 'Resposta do atendimento do ODSign', 'A equipe do ODSign respondeu', [], 'Abrir a conversa', route('home', ['ajuda' => 1]), null, [
                'icon' => 'lembrete',
                'illustration' => 'atendimento',
                'lead' => 'Você pediu ajuda no painel Ajuda do ODSign e a equipe respondeu. A conversa continua no app, no botão Ajuda.',
                'messages' => [['label' => $author, 'text' => (string) $message->body]],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao mandar o e-mail com a resposta do atendimento do app', ['conversation_id' => $c->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Site: quando a pessoa não está com o chat aberto, a resposta da equipe vai para o WhatsApp informado no chat (ação
     * support_reply, modelo de utilidade com o texto da resposta; quem responder continua pelo WhatsApp) ou, nas
     * conversas antigas sem celular, para o e-mail do formulário, com o botão que abre o chat no domínio onde a conversa
     * começou. No máximo um aviso a cada EMAIL_EVERY_MINUTES por conversa. Nunca lança.
     */
    protected function notifyContact(SupportConversation $c, SupportMessage $message): void
    {
        $contact = $c->contact;
        if ($contact?->phone) {
            if ($c->online() || ! Cache::add('support-reply-whatsapp:'.$c->id, true, now()->addMinutes(self::EMAIL_EVERY_MINUTES))) {
                return;
            }
            try {
                $whatsapp = app(WhatsAppService::class);
                $first = trim((string) strtok(trim((string) ($c->name ?: $contact->name)), ' '));
                $sent = $whatsapp->queue('support_reply', $contact->phone, ['nome' => $first !== '' ? $first : 'tudo bem', 'resposta' => self::templateText((string) $message->body)], ['phone_number_id' => $whatsapp->relationshipNumberId()]);
                if (! $sent) {
                    Log::info('Resposta do chat do site sem aviso pelo WhatsApp: a ação support_reply não está pronta', ['conversation_id' => $c->id]);
                }
            } catch (\Throwable $e) {
                Log::warning('Falha ao avisar pelo WhatsApp a resposta do atendimento do site', ['conversation_id' => $c->id, 'error' => $e->getMessage()]);
            }

            return;
        }
        $email = $contact?->email;
        if (! $email || $c->online() || ! Cache::add('support-reply-email:'.$c->id, true, now()->addMinutes(self::EMAIL_EVERY_MINUTES))) {
            return;
        }
        $author = trim(strtok((string) $message->user?->name, ' ') ?: 'A equipe');
        try {
            // O token fica no navegador, por domínio: o link volta para onde a conversa começou (site ou central).
            $docs = str_starts_with((string) ($c->origin['page'] ?? ''), mb_strtolower((string) config('site.docs_domain')).'/') || ($c->origin['page'] ?? '') === mb_strtolower((string) config('site.docs_domain'));
            $home = $docs ? HelpCenter::url() : SiteLinks::url();
            $url = $home ? rtrim($home, '/').'/?atendimento=1' : (string) config('app.url');
            app(Notifier::class)->plain($email, 'Resposta do atendimento do ODSign', 'A equipe do ODSign respondeu', [], 'Continuar no site', $url, 'Se não foi você que escreveu no chat do site do ODSign, ignore este e-mail.', [
                'icon' => 'lembrete',
                'illustration' => 'atendimento',
                'lead' => 'Você escreveu no chat do site do ODSign e a equipe respondeu. A conversa continua no chat do site, no mesmo navegador em que você escreveu.',
                'messages' => [['label' => $author, 'text' => (string) $message->body]],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Falha ao mandar o e-mail com a resposta do atendimento do site', ['conversation_id' => $c->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Sino da equipe (junta as mensagens da mesma conversa) e e-mail aos Superadmins ativos com quem escreveu, a conta,
     * a tela e a mensagem, com o botão para responder pelo Chat: no máximo um e-mail por conversa a cada
     * TEAM_EMAIL_MINUTES (o pedido para falar com a equipe sempre manda). Nunca lança.
     */
    protected function notifyTeam(SupportConversation $c, ?string $text, string $label, bool $aiAnswering): void
    {
        try {
            app(PlatformAlerts::class)->supportApp($c, $text, $label);
            $request = $label === 'Pedido para falar com a equipe';
            if (! Cache::add('support-team-email:'.$c->id, true, now()->addMinutes(self::TEAM_EMAIL_MINUTES)) && ! $request) {
                return;
            }
            $site = $c->isSite();
            $user = $c->user;
            $contact = $site ? $c->contact : null;
            // No site, o nome informado nesta conversa (o do contato pode ser de outra conversa do mesmo celular).
            $who = $site ? ($c->name ?: $contact?->name) : $user?->name;
            $url = route('superadmin.support.index', ['conversa' => $c->id]);
            $details = array_values(array_filter($site ? [
                $contact ? ['label' => 'Contato', 'value' => ($c->name ?: $contact->name).($contact->phone ? ' · WhatsApp '.Phone::format($contact->phone) : '').($contact->email ? ' · '.$contact->email : '')] : null,
                $user ? ['label' => 'Cadastro', 'value' => 'Celular do cadastro de '.$user->name.' ('.$user->email.'), identidade não confirmada'] : null,
                $c->verified() ? ['label' => 'Identidade', 'value' => 'Confirmada pelo código no e-mail: '.$c->verified()->email] : null,
                $contact?->company ? ['label' => 'Empresa', 'value' => $contact->company] : null,
                ! empty($c->origin['page']) ? ['label' => 'Página', 'value' => (string) $c->origin['page']] : null,
            ] : [
                $user ? ['label' => 'Usuário', 'value' => $user->name.' · '.$user->email] : null,
                $c->account ? ['label' => 'Conta', 'value' => $c->account->name.($c->account->plan ? ' · '.$c->account->plan->name : '')] : null,
                ($screen = self::screenLabel($c->screen)) ? ['label' => 'Tela', 'value' => $screen] : null,
            ]));
            $where = $site ? 'no chat do site' : 'no painel Ajuda do app';
            $answer = $site ? 'a resposta aparece no chat do site e, se a pessoa não estiver nele, vai também '.($contact?->phone ? 'pelo WhatsApp' : 'para o e-mail').' que ela informou' : 'a resposta aparece no painel da pessoa, com aviso no sino';
            foreach (self::teamEmails() as $to) {
                app(Notifier::class)->plain($to, ($site ? 'Site: ' : 'App: ').$label.($who ? ' de '.$who : ''), $label.($site ? ' pelo chat do site' : ' pelo chat do app'), [], 'Responder no Chat', $url, null, [
                    'icon' => 'lembrete',
                    'illustration' => 'atendimento',
                    'lead' => $aiAnswering
                        ? "A pessoa pediu para falar com alguém {$where}. A IA continua atendendo; para falar você com a pessoa, assuma a conversa em Superadmin › Atendimento: {$answer}."
                        : "Mensagem recebida {$where}. Responda em Superadmin › Atendimento: {$answer}.",
                    'replyToEmail' => $site ? $contact?->email : $user?->email,
                    'details' => $details,
                    'messages' => $text ? [['label' => 'Mensagem', 'text' => $text]] : [],
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar a equipe sobre o chat do app', ['conversation_id' => $c->id, 'error' => $e->getMessage()]);
        }
    }

    protected static function preview(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 160);
    }

    /** Texto para a variável de um modelo do WhatsApp: numa linha só (a Meta recusa quebra de linha) e até 700 caracteres. */
    public static function templateText(string $text): string
    {
        $flat = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($flat) > 700 ? rtrim(mb_substr($flat, 0, 699)).'…' : $flat;
    }
}
