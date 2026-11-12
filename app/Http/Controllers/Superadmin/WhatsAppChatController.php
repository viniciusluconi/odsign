<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\WhatsApp\SupportAssistant;
use App\Services\WhatsApp\WhatsAppChat;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Superadmin › WhatsApp › Chat: lista de conversas, conversa aberta (atualizadas pela tela a cada poucos segundos),
 * resposta da equipe (texto, emoji, arquivo e modelo aprovado), agenda e contatos, assumir e devolver para a IA,
 * respostas rápidas e os ajustes do assistente de IA.
 */
class WhatsAppChatController extends Controller
{
    public function __construct(protected WhatsAppChat $chat) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'limit' => ['nullable', 'integer', 'min:10', 'max:400']]);

        return response()->json($this->chat->listing($request->user(), (string) ($data['q'] ?? ''), (int) ($data['limit'] ?? 40)));
    }

    /** Conversa aberta: cabeçalho e mensagens (com before, as anteriores a essa data). Abrir marca como lida. */
    public function show(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $before = $request->filled('before') ? Carbon::parse((string) $request->input('before')) : null;
        if (! $before && $conversation->unread) {
            $conversation->update(['unread' => 0]);
            // ✓✓ azuis para a pessoa, depois da resposta (a tela não espera a Meta).
            defer(fn () => $this->chat->markRead($conversation));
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

    /** Arquivo da equipe (imagem, vídeo, áudio ou documento), com legenda; só dentro da janela de 24 h. */
    public function media(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $data = $request->validate(['file' => ['required', 'file', 'max:25600'], 'caption' => ['nullable', 'string', 'max:1024']], ['file.max' => 'Arquivo de até 25 MB.'], ['file' => 'arquivo', 'caption' => 'legenda']);
        try {
            $this->chat->sendMedia($conversation, $request->user(), $data['file'], $data['caption'] ?? null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        return response()->json($this->thread($conversation->refresh()));
    }

    /** Arquivo de uma mensagem (in-{id} recebida, out-{id} enviada): imagem, vídeo e áudio na página; o resto baixa. */
    public function file(Request $request, WhatsappConversation $conversation, string $item): Response
    {
        [$kind, $id] = explode('-', $item, 2);
        $record = ($kind === 'in' ? WhatsappReply::query() : WhatsappMessage::query())->where('conversation_id', $conversation->id)->findOrFail((int) $id);
        try {
            [$contents, $mime, $name] = $this->chat->file($record);
        } catch (RuntimeException $e) {
            abort(404, $e->getMessage());
        }
        $inline = ! $request->boolean('baixar') && WhatsAppChat::inline($mime);
        // O nome vem de quem enviou: sem barras, aspas, "%" nem caracteres de controle no cabeçalho.
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\"%]+/u', ' ', $name)) ?: 'arquivo';
        $fallback = trim((string) preg_replace('/[^\x20-\x7E]+/', '', Str::ascii($name))) ?: 'arquivo';

        return response($contents, 200, [
            'Content-Type' => $inline ? $mime : 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $name, $fallback),
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; sandbox",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** Modelos aprovados que a equipe pode enviar nesta conversa, com os campos já preenchidos com o que se sabe. */
    public function templates(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        return response()->json(['templates' => $this->chat->templates($conversation, $request->user())]);
    }

    /** Modelo aprovado: começa a conversa com um número ou contato e retoma depois da janela de 24 h. */
    public function template(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $data = $request->validate(['template_id' => ['required', 'integer'], 'values' => ['nullable', 'array', 'max:20'], 'values.*.key' => ['required', 'string', 'max:40'], 'values.*.value' => ['nullable', 'string', 'max:1000']], [], ['template_id' => 'modelo']);
        $template = WhatsappTemplate::find($data['template_id']) ?? throw ValidationException::withMessages(['template_id' => 'Escolha o modelo.']);
        try {
            $this->chat->sendTemplate($conversation, $request->user(), $template, collect($data['values'] ?? [])->mapWithKeys(fn ($v) => [$v['key'] => $v['value'] ?? ''])->all());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['template_id' => $e->getMessage()]);
        }

        return response()->json($this->thread($conversation->refresh()));
    }

    /** "Digitando…" para a pessoa enquanto a equipe escreve (a tela pede no máximo a cada 20 s). */
    public function typing(WhatsappConversation $conversation): Response
    {
        $this->chat->markRead($conversation, true);

        return response()->noContent();
    }

    /** Agenda da Nova conversa: contatos salvos, usuários, cadastro público e signatários com celular. */
    public function contacts(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'limit' => ['nullable', 'integer', 'min:10', 'max:400']]);

        return response()->json($this->chat->contacts((string) ($data['q'] ?? ''), (int) ($data['limit'] ?? 40)));
    }

    /** Abre a conversa com um número ou contato (a primeira mensagem é um modelo); com o nome, salva o contato. */
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30', Phone::rule()], 'name' => ['nullable', 'string', 'max:120']], [], ['phone' => 'celular', 'name' => 'nome']);
        try {
            $conversation = $this->chat->start($data['phone'], $data['name'] ?? null);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['phone' => $e->getMessage()]);
        }

        return response()->json($this->thread($conversation->refresh()));
    }

    /** Salva (ou, vazio, tira) o nome do contato. */
    public function contact(Request $request, WhatsappConversation $conversation): JsonResponse
    {
        $data = $request->validate(['name' => ['nullable', 'string', 'max:120']], [], ['name' => 'nome']);
        $this->chat->saveContact($conversation, $data['name'] ?? null);

        return response()->json($this->thread($conversation->refresh()));
    }

    /** Respostas rápidas da equipe (atalho "/" na caixa de mensagem): a lista inteira é salva de uma vez. */
    public function quickReplies(Request $request): JsonResponse
    {
        $data = $request->validate(['replies' => ['present', 'array', 'max:100'], 'replies.*.shortcut' => ['required', 'string', 'max:30'], 'replies.*.text' => ['required', 'string', 'max:4096']], [], ['replies.*.shortcut' => 'atalho', 'replies.*.text' => 'texto']);

        return response()->json(['replies' => WhatsAppChat::saveQuickReplies($data['replies'])]);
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
