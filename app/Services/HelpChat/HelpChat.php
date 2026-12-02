<?php

namespace App\Services\HelpChat;

use App\Jobs\AnswerHelpMessage;
use App\Models\ActivityLog;
use App\Models\HelpConversation;
use App\Models\HelpMessage;
use App\Models\User;
use App\Services\Notifications\NotificationCenter;
use App\Support\Dates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Chat de ajuda do app web (docs/modulos/chat-de-ajuda.md), no estilo dos mensageiros de atendimento: botão no canto,
 * Início, Mensagens e Ajuda (central). O agente de IA (HelpAgent, Managed Agents) atende primeiro e resolve; a equipe
 * vê tudo em Superadmin › Atendimento › App e assume quando quiser ou quando o agente chama.
 *
 * - Só no app web, para quem está logado com uma conta, fora do "acessar como". Liga com a integração Anthropic ativa
 *   e os ids do agente criado na plataforma da Anthropic; sem isso, o botão não aparece (só o Superadmin testa).
 * - Cada conversa tem a sessão própria do agente. Mensagens seguidas da pessoa vão juntas no próximo turno
 *   (AnswerHelpMessage, uma conversa por vez).
 * - A equipe respondeu ou assumiu: o agente fica quieto até a equipe devolver a conversa à IA.
 */
class HelpChat
{
    public const MAX_LENGTH = 4000;

    /** Mensagens que a janela carrega de uma vez. */
    public const PAGE = 100;

    /** Enquanto o agente responde, a janela mostra "digitando…" (no máximo por este tempo). */
    public const PENDING_SECONDS = 180;

    /** Conversas abertas por pessoa ao mesmo tempo (proteção contra abuso). */
    public const MAX_OPEN = 20;

    /** Mensagens por pessoa por hora (proteção de custo). */
    public const MAX_PER_HOUR = 60;

    public function __construct(protected HelpAgentGateway $agent) {}

    /**
     * O chat (com o agente) está ligado para a pessoa: integração ativa ou, para o Superadmin, pronta mesmo desligada
     * (para testar antes de ligar para os clientes). Recurso novo nasce desligado: sem isso o botão nem aparece.
     */
    public function enabled(?User $user = null): bool
    {
        return $this->agent->configured(preview: (bool) $user?->is_superadmin);
    }

    /** O chat vale para esta pessoa agora: logada com conta, ativa e fora do "acessar como". */
    public static function availableFor(?User $user): bool
    {
        return $user && $user->status === 'active' && $user->account_id && ! session()->has('impersonator_id');
    }

    /** A tela do app (componente do Inertia) só quando é uma página que existe. */
    public static function validScreen(?string $component): ?string
    {
        $component = trim((string) $component);

        return preg_match('#^[A-Z][A-Za-z0-9]*(/[A-Z][A-Za-z0-9]*){0,3}$#', $component) && is_file(resource_path("js/Pages/{$component}.vue")) ? $component : null;
    }

    public static function pendingKey(HelpConversation $c): string
    {
        return 'help-chat:pending:'.$c->id;
    }

    // ---------------------------------------------------------------- pessoa

    /** @return Collection<int, HelpConversation> */
    public function conversations(User $user): Collection
    {
        return HelpConversation::where('user_id', $user->id)->latest('last_message_at')->latest('id')->limit(50)->get();
    }

    public function start(User $user, string $text, ?string $screen): HelpConversation
    {
        abort_if(HelpConversation::where('user_id', $user->id)->where('status', 'open')->count() >= self::MAX_OPEN, 429, 'Você tem muitas conversas abertas. Continue numa delas.');
        $c = HelpConversation::create(['user_id' => $user->id, 'account_id' => $user->account_id, 'title' => mb_substr(trim(preg_replace('/\s+/', ' ', $text)), 0, 120)]);
        $this->receive($c, $user, $text, $screen);

        return $c;
    }

    public function receive(HelpConversation $c, User $user, string $text, ?string $screen): HelpMessage
    {
        $key = 'help-chat:rate:'.$user->id;
        abort_if(Cache::get($key, 0) >= self::MAX_PER_HOUR, 429, 'Muitas mensagens em pouco tempo. Tente de novo daqui a pouco.');
        Cache::add($key, 0, now()->addHour());
        Cache::increment($key);

        if (! $c->isOpen()) {
            // Escrever numa conversa encerrada reabre, com a IA atendendo de novo.
            $c->update(['status' => 'open', 'closed_at' => null, 'mode' => 'ai', 'assigned_to' => null, 'handoff_at' => null, 'rating' => null]);
        }
        $message = $c->messages()->create(['source' => 'user', 'user_id' => $user->id, 'body' => trim($text), 'screen' => self::validScreen($screen)]);
        $this->touch($c, $message, unreadTeam: $c->mode === 'human');

        if ($c->aiActive() && $this->enabled($user)) {
            Cache::put(self::pendingKey($c), $message->id, self::PENDING_SECONDS);
            AnswerHelpMessage::dispatch($c->id);
        } elseif ($c->mode === 'human') {
            $this->notifyTeam($c, $text);
        } else {
            $this->system($c, 'O assistente está indisponível agora. Chamamos a equipe, que vai responder aqui mesmo.');
            $this->handoff($c, 'Assistente de IA indisponível', silent: true);
        }

        return $message;
    }

    /** @return array<string, mixed> a conversa para a janela (com depois, só as mensagens novas) */
    public function thread(HelpConversation $c, int $after = 0): array
    {
        $messages = $c->messages()->with('author:id,name')->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->latest('id')->limit(self::PAGE)->get()->reverse()->values();

        return [
            'conversation' => self::summary($c),
            'messages' => $messages->map(fn (HelpMessage $m) => self::message($m))->all(),
            'typing' => (bool) Cache::get(self::pendingKey($c)),
        ];
    }

    public function markSeenByUser(HelpConversation $c): void
    {
        if ($c->unread_user > 0) {
            $c->update(['unread_user' => 0]);
        }
    }

    public function rate(HelpConversation $c, int $rating): void
    {
        $c->update(['rating' => max(1, min(5, $rating))]);
    }

    public function closeByUser(HelpConversation $c): void
    {
        $c->update(['status' => 'closed', 'closed_at' => now()]);
        Cache::forget(self::pendingKey($c));
    }

    // ---------------------------------------------------------------- agente

    /** Resposta do agente (uma mensagem por bloco de texto do turno). */
    public function aiReply(HelpConversation $c, string $text, array $actions = []): HelpMessage
    {
        $m = $c->messages()->create(['source' => 'ai', 'body' => $text, 'actions' => $actions ?: null]);
        $this->touch($c, $m, unreadUser: true);

        return $m;
    }

    /** O agente (ou a falta dele) passou a conversa para a equipe. */
    public function handoff(HelpConversation $c, string $reason, bool $silent = false): void
    {
        $c->update(['mode' => 'human', 'handoff_at' => now(), 'handoff_reason' => mb_substr($reason, 0, 300), 'unread_team' => max(1, $c->unread_team)]);
        if (! $silent) {
            $this->system($c, 'Chamamos a equipe do ODSign. Ela vai responder aqui mesmo, e você recebe um aviso no sino.');
        }
        $this->notifyTeam($c, $reason);
    }

    public function reportProblem(HelpConversation $c, string $title, string $text, string $severity): void
    {
        NotificationCenter::safely(fn () => app(NotificationCenter::class)->send(self::team(), 'platform.help_problem', [
            'actor' => $c->user?->name, 'account' => $c->account?->name, 'title' => $title, 'text' => $text,
            'severity' => ['baixa' => 'baixa', 'media' => 'média', 'alta' => 'alta'][$severity] ?? 'média',
        ], 'help_conversation', $c->id));
        ActivityLog::record('help_chat.problem', $c, ['severity' => $severity, 'description' => $text], "Defeito registrado pelo assistente de IA: {$title}", system: true);
    }

    /**
     * Contexto da conversa para o agente, no começo da sessão (system.message): quem é a pessoa e, se a conversa já
     * tinha mensagens numa sessão anterior (que terminou), o histórico recente.
     */
    public function context(HelpConversation $c, ?int $beforeMessageId = null): string
    {
        $u = $c->user;
        $lines = [
            'Contexto desta conversa (do sistema, não da pessoa):',
            '- Pessoa: '.$u?->name.' ('.$u?->email.'), perfil '.(User::ROLES[$u?->role] ?? $u?->role).' na conta "'.$c->account?->name.'".',
            '- Agora: '.Dates::dateTime(now()).' (horário de Brasília).',
        ];
        $history = $beforeMessageId ? $c->messages()->where('id', '<', $beforeMessageId)->latest('id')->limit(20)->get()->reverse() : collect();
        if ($history->isNotEmpty()) {
            $lines[] = '- A conversa já tinha estas mensagens antes de agora (continue de onde parou):';
            foreach ($history as $m) {
                $lines[] = '  ['.(HelpMessage::SOURCES[$m->source] ?? $m->source).'] '.mb_substr($m->body, 0, 600);
            }
        }

        return implode("\n", $lines);
    }

    // ---------------------------------------------------------------- equipe

    public function teamReply(HelpConversation $c, User $agent, string $text): HelpMessage
    {
        $m = $c->messages()->create(['source' => 'team', 'user_id' => $agent->id, 'body' => trim($text)]);
        $c->update(['mode' => 'human', 'assigned_to' => $c->assigned_to ?: $agent->id, 'status' => 'open', 'closed_at' => null]);
        Cache::forget(self::pendingKey($c));
        $this->touch($c, $m, unreadUser: true);
        $c->update(['unread_team' => 0]);

        return $m;
    }

    public function assign(HelpConversation $c, User $agent): void
    {
        $c->update(['mode' => 'human', 'assigned_to' => $agent->id, 'unread_team' => 0]);
        Cache::forget(self::pendingKey($c));
    }

    /** A equipe devolve a conversa ao agente (que responde à próxima mensagem da pessoa). */
    public function returnToAi(HelpConversation $c): void
    {
        $c->update(['mode' => 'ai', 'assigned_to' => null, 'handoff_at' => null, 'handoff_reason' => null, 'unread_team' => 0,
            'answered_message_id' => $c->messages()->where('source', 'user')->max('id')]);
    }

    public function closeByTeam(HelpConversation $c): void
    {
        $c->update(['status' => 'closed', 'closed_at' => now(), 'unread_team' => 0]);
        Cache::forget(self::pendingKey($c));
    }

    // ---------------------------------------------------------------- apresentação

    /** @return array<string, mixed> */
    public static function summary(HelpConversation $c): array
    {
        return [
            'id' => $c->id,
            'title' => $c->title ?: 'Conversa',
            'status' => $c->status,
            'mode' => $c->mode,
            'preview' => $c->last_preview,
            'last_source' => $c->last_source,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'unread' => $c->unread_user,
            'rating' => $c->rating,
            'assignee' => $c->assigned_to ? $c->assignee?->name : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function message(HelpMessage $m): array
    {
        return [
            'id' => $m->id,
            'source' => $m->source,
            'author' => $m->source === 'team' ? ($m->author?->name ? strtok($m->author->name, ' ') : 'Equipe') : null,
            'body' => $m->body,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    protected function system(HelpConversation $c, string $text): HelpMessage
    {
        $m = $c->messages()->create(['source' => 'system', 'body' => $text]);
        $this->touch($c, $m);

        return $m;
    }

    protected function touch(HelpConversation $c, HelpMessage $m, bool $unreadUser = false, bool $unreadTeam = false): void
    {
        $c->forceFill([
            'last_preview' => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($m->body))), 0, 200),
            'last_source' => $m->source,
            'last_message_at' => $m->created_at ?? now(),
        ]);
        if ($unreadUser) {
            $c->unread_user = min(999, $c->unread_user + 1);
        }
        if ($unreadTeam) {
            $c->unread_team = min(999, $c->unread_team + 1);
        }
        $c->save();
    }

    protected function notifyTeam(HelpConversation $c, string $text): void
    {
        NotificationCenter::safely(fn () => app(NotificationCenter::class)->send(self::team(), 'platform.help_chat', [
            'actor' => $c->user?->name, 'account' => $c->account?->name, 'text' => $text,
        ], 'help_conversation', $c->id, 'help_chat:'.$c->id));
    }

    /** @return Collection<int, User> Superadmins ativos com o módulo Atendimento */
    protected static function team(): Collection
    {
        return User::where('is_superadmin', true)->where('status', 'active')->get()->filter(fn (User $u) => feature('superadmin.support', $u))->values();
    }
}
