<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\WhatsappConversation;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\WhatsAppChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Superadmin › WhatsApp › Chat: lista de conversas, conversa aberta (atualizadas pela tela a cada poucos segundos),
 * resposta da equipe, assumir e devolver para a IA, e os ajustes do assistente de IA.
 */
class WhatsAppChatController extends Controller
{
    public function __construct(protected WhatsAppChat $chat) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['view' => ['nullable', 'string', 'max:20'], 'q' => ['nullable', 'string', 'max:100'], 'limit' => ['nullable', 'integer', 'min:10', 'max:400']]);

        return response()->json($this->chat->listing($request->user(), $data['view'] ?? 'conversations', (string) ($data['q'] ?? ''), (int) ($data['limit'] ?? 40)));
    }

    /** Conversa aberta: cabeçalho e mensagens (com before, as anteriores a essa data). Abrir marca como lida. */
    public function show(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $before = $request->filled('before') ? Carbon::parse((string) $request->input('before')) : null;
        if (! $before && $conversation->unread) {
            $conversation->update(['unread' => 0]);
        }

        return response()->json($this->thread($conversation, $before));
    }

    public function send(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:4096']], [], ['text' => 'mensagem']);
        try {
            $this->chat->send($conversation, $request->user(), $data['text']);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['text' => $e->getMessage()]);
        }

        return response()->json($this->thread($conversation->refresh()));
    }

    /** Assumir: a equipe atende e a IA para de responder nesta conversa. */
    public function take(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $this->chat->takeOver($conversation, $request->user());

        return response()->json($this->thread($conversation->refresh()));
    }

    /** Devolver para a IA (ou para as respostas automáticas, com ela desligada). */
    public function release(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $this->chat->handBack($conversation, $request->user());

        return response()->json($this->thread($conversation->refresh()));
    }

    public function assistant(Request $request)
    {
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'instructions' => ['nullable', 'string', 'max:3000']], [], ['instructions' => 'orientações']);
        SupportAssistant::save(['enabled' => $data['enabled'], 'instructions' => trim((string) ($data['instructions'] ?? ''))]);
        $status = app(SupportAssistant::class)->status();

        return back()->with($data['enabled'] && ! $status['ready'] ? 'error' : 'success', match (true) {
            ! $data['enabled'] => 'Assistente de IA desligado: as mensagens recebem as respostas automáticas e a equipe responde pelo Chat.',
            ! $status['ready'] => 'Assistente salvo como ligado, mas ainda não responde. '.$status['issues'][0],
            default => 'Assistente de IA ligado: ele responde às conversas que estão com a IA.',
        });
    }

    /** @return array<string, mixed> */
    protected function thread(WhatsappConversation $c, ?Carbon $before = null): array
    {
        return ['conversation' => $this->chat->detail($c), 'counts' => $this->chat->counts(request()->user())] + $this->chat->items($c, $before);
    }
}
