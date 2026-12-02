<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\HelpConversation;
use App\Models\HelpMessage;
use App\Models\User;
use App\Services\HelpChat\HelpChat;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Superadmin › Atendimento › App: as conversas do chat de ajuda do app web, com o que o assistente de IA respondeu e fez
 * (ações), e a equipe respondendo, assumindo, devolvendo à IA e encerrando. A conversa assumida deixa o assistente
 * quieto até ser devolvida.
 */
class HelpInboxController extends Controller
{
    public const QUEUES = ['equipe', 'ia', 'encerradas', 'todas'];

    public function __construct(protected HelpChat $chat) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'fila' => ['nullable', 'in:'.implode(',', self::QUEUES)]]);
        $q = trim((string) ($data['q'] ?? ''));
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $list = HelpConversation::with(['user:id,name,email', 'account:id,name', 'assignee:id,name'])
            ->when(($data['fila'] ?? 'todas') === 'equipe', fn ($w) => $w->where('status', 'open')->where('mode', 'human'))
            ->when(($data['fila'] ?? null) === 'ia', fn ($w) => $w->where('status', 'open')->where('mode', 'ai'))
            ->when(($data['fila'] ?? null) === 'encerradas', fn ($w) => $w->where('status', 'closed'))
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->whereLike('title', $like)
                ->orWhereHas('user', fn ($u) => $u->whereLike('name', $like)->orWhereLike('email', $like))
                ->orWhereHas('account', fn ($a) => $a->whereLike('name', $like))))
            ->latest('last_message_at')->latest('id')->limit(200)->get();

        return response()->json([
            'enabled' => $this->chat->enabled(),
            'counts' => [
                'equipe' => HelpConversation::where('status', 'open')->where('mode', 'human')->count(),
                'ia' => HelpConversation::where('status', 'open')->where('mode', 'ai')->count(),
                'unread' => (int) HelpConversation::where('status', 'open')->sum('unread_team'),
            ],
            'conversations' => $list->map(fn (HelpConversation $c) => self::row($c))->values(),
        ]);
    }

    public function show(Request $request, HelpConversation $conversation): JsonResponse
    {
        $after = (int) ($request->validate(['depois' => ['nullable', 'integer', 'min:0']])['depois'] ?? 0);
        if ($conversation->unread_team > 0) {
            $conversation->update(['unread_team' => 0]);
        }

        return response()->json($this->payload($conversation->refresh(), $after));
    }

    public function send(Request $request, HelpConversation $conversation): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:'.HelpChat::MAX_LENGTH], 'depois' => ['nullable', 'integer', 'min:0']], [], ['text' => 'mensagem']);
        $this->chat->teamReply($conversation, $request->user(), $data['text']);
        ActivityLog::record('help_chat.reply', $conversation);

        return response()->json($this->payload($conversation->refresh(), (int) ($data['depois'] ?? 0)));
    }

    public function take(Request $request, HelpConversation $conversation): JsonResponse
    {
        $this->chat->assign($conversation, $request->user());

        return response()->json($this->payload($conversation->refresh()));
    }

    public function release(HelpConversation $conversation): JsonResponse
    {
        $this->chat->returnToAi($conversation);

        return response()->json($this->payload($conversation->refresh()));
    }

    public function close(HelpConversation $conversation): JsonResponse
    {
        $this->chat->closeByTeam($conversation);

        return response()->json($this->payload($conversation->refresh()));
    }

    /** @return array<string, mixed> */
    protected function payload(HelpConversation $c, int $after = 0): array
    {
        $c->loadMissing(['user', 'account.plan', 'assignee:id,name']);
        $messages = $c->messages()->with('author:id,name')->when($after > 0, fn ($q) => $q->where('id', '>', $after))->latest('id')->limit(300)->get()->reverse()->values();

        return [
            'conversation' => self::row($c) + [
                'handoff_reason' => $c->handoff_reason,
                'session_url' => $c->agent_session_id ? 'https://platform.claude.com/workspaces/default/sessions/'.$c->agent_session_id : null,
                'customer' => [
                    'name' => $c->user?->name,
                    'email' => $c->user?->email,
                    'phone' => $c->user?->phone ? Phone::format($c->user->phone) : null,
                    'role' => $c->user ? (User::ROLES[$c->user->role] ?? $c->user->role) : null,
                    'account' => $c->account?->name,
                    'account_id' => $c->account_id,
                    'plan' => $c->account?->plan?->name,
                ],
            ],
            'messages' => $messages->map(fn (HelpMessage $m) => HelpChat::message($m) + [
                'author' => $m->source === 'team' ? $m->author?->name : ($m->source === 'user' ? $c->user?->name : null),
                'screen' => $m->screen,
                'actions' => $m->actions ?? [],
            ])->all(),
            'typing' => (bool) cache()->get(HelpChat::pendingKey($c)),
        ];
    }

    /** @return array<string, mixed> */
    protected static function row(HelpConversation $c): array
    {
        return HelpChat::summary($c) + [
            'user' => $c->user?->name,
            'email' => $c->user?->email,
            'account' => $c->account?->name,
            'unread_team' => $c->unread_team,
            'handoff' => (bool) $c->handoff_at,
        ];
    }
}
