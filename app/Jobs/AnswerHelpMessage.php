<?php

namespace App\Jobs;

use App\Models\HelpConversation;
use App\Services\HelpChat\HelpAgentGateway;
use App\Services\HelpChat\HelpChat;
use App\Services\HelpChat\HelpTools;
use App\Support\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Um turno do agente do chat de ajuda: junta as mensagens da pessoa que ainda não foram para o agente, abre a sessão se
 * preciso (com o contexto da conversa), acompanha o turno executando as ferramentas como a própria pessoa e grava as
 * respostas. Uma conversa por vez (trava); chegou mensagem nova durante o turno, outro job segue. Sem resposta (erro,
 * tempo esgotado, teto de gasto), um aviso na conversa e a equipe é chamada; sessão terminada ou no teto é trocada por
 * uma nova na próxima mensagem.
 */
class AnswerHelpMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $maxExceptions = 1;

    public int $timeout = 200;

    public bool $failOnTimeout = true;

    public function __construct(public int $conversationId) {}

    public function handle(HelpAgentGateway $agent, HelpChat $chat): void
    {
        $lock = Cache::lock('help-chat:turn:'.$this->conversationId, $this->timeout + 10);
        if (! $lock->get()) {
            $this->release(5);

            return;
        }
        try {
            $this->turn($agent, $chat);
        } finally {
            $lock->release();
        }
    }

    protected function turn(HelpAgentGateway $agent, HelpChat $chat): void
    {
        $c = HelpConversation::with(['user', 'account'])->find($this->conversationId);
        if (! $c || ! $c->user) {
            return;
        }
        $pending = $c->messages()->where('source', 'user')->where('id', '>', (int) $c->answered_message_id)->orderBy('id')->get();
        if (! $c->aiActive() || $pending->isEmpty() || ! $agent->configured(preview: (bool) $c->user->is_superadmin)) {
            $this->done($c);

            return;
        }
        $last = $pending->last();
        $screen = $last->screen ? "[Tela do app: {$last->screen}]\n" : '';
        $events = [['type' => 'user.message', 'text' => $screen.$pending->pluck('body')->implode("\n\n")]];
        if (! $c->agent_session_id) {
            // O contexto da pessoa vai junto da primeira mensagem; a API exige o system.message como o último evento.
            $events[] = ['type' => 'system.message', 'text' => $chat->context($c, $pending->first()->id)];
            $c->update(['agent_session_id' => $agent->startSession($c)]);
        }
        $c->update(['answered_message_id' => $last->id]);

        // As ferramentas agem como a pessoa, na conta dela (trilha, permissões e escopo do tenant).
        Auth::setUser($c->user);
        Tenant::set($c->account_id);
        $tools = new HelpTools($c, $c->user);
        try {
            $result = $agent->turn($c->agent_session_id, $events, fn (string $name, array $input) => $tools->run($name, $input));
        } catch (\Throwable $e) {
            Log::warning('Chat de ajuda: turno do agente falhou', ['conversation' => $c->id, 'error' => $e->getMessage()]);
            $result = ['texts' => [], 'ok' => false, 'error' => 'exception'];
        } finally {
            Tenant::clear();
        }

        $c->refresh();
        $texts = $result['texts'];
        foreach ($texts as $i => $text) {
            // Se a equipe assumiu durante o turno, a resposta do agente não vai.
            if ($c->mode !== 'ai' && ! $this->handedOffByTool($tools)) {
                break;
            }
            $chat->aiReply($c, $text, $i === array_key_last($texts) ? $tools->actions : []);
        }
        if (in_array($result['error'], ['terminated', 'budget_reached', 'retries_exhausted'], true)) {
            $c->update(['agent_session_id' => null]);
        }
        if (! $result['ok'] && $texts === [] && $c->aiActive()) {
            $chat->handoff($c, 'O assistente de IA não conseguiu responder ('.($result['error'] ?? 'erro').')');
        }
        $this->done($c);

        if ($c->refresh()->aiActive() && $c->messages()->where('source', 'user')->where('id', '>', (int) $c->answered_message_id)->exists()) {
            Cache::put(HelpChat::pendingKey($c), true, HelpChat::PENDING_SECONDS);
            self::dispatch($c->id);
        }
    }

    protected function handedOffByTool(HelpTools $tools): bool
    {
        return collect($tools->actions)->contains('tool', 'chamar_equipe');
    }

    protected function done(HelpConversation $c): void
    {
        Cache::forget(HelpChat::pendingKey($c));
    }

    public function failed(?\Throwable $e = null): void
    {
        if ($c = HelpConversation::find($this->conversationId)) {
            Cache::forget(HelpChat::pendingKey($c));
            if ($c->aiActive()) {
                app(HelpChat::class)->handoff($c, 'O assistente de IA não conseguiu responder (fila)');
            }
        }
    }
}
