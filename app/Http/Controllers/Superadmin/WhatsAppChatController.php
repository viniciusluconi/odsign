<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\HelpConversation;
use App\Models\SupportConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Services\Journeys\JourneyService;
use App\Services\WhatsApp\WhatsAppChat;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Superadmin › Atendimento (item próprio do menu; antes, a aba Chat de WhatsApp): lista de conversas do WhatsApp,
 * conversa aberta (atualizadas pela tela a cada poucos segundos), resposta da equipe (texto, emoji, arquivo e modelo
 * aprovado), agenda e contatos, assumir e devolver para as respostas automáticas e as respostas rápidas.
 */
class WhatsAppChatController extends Controller
{
    public function __construct(protected WhatsAppChat $chat) {}

    /** GET /superadmin/atendimento: a tela do Chat (com ?conversa=, abre essa conversa; com ?fila=, só essa fila). */
    public function page(Request $request): InertiaResponse
    {
        $app = $request->input('canal') === 'app';

        return Inertia::render('Superadmin/Support/Index', [
            'chat' => $this->screen($request->merge($app ? ['conversa' => null] : [])),
            // Sem o WhatsApp conectado, a Nova conversa fica desligada (só ele começa conversa).
            'configured' => app(WhatsAppService::class)->configured(),
            // Chat de ajuda do app web (HelpInboxController): o canal do link e a conversa pedida.
            'channel' => $app ? 'app' : 'whatsapp',
            'helpOpen' => $app ? ($request->integer('conversa') ?: null) : null,
            'helpWaiting' => HelpConversation::where('status', 'open')->where('mode', 'human')->whereNull('assigned_to')->count(),
        ]);
    }

    /**
     * Dados da tela: contadores, primeira página de conversas, a conversa pedida no link (?conversa=), as respostas
     * rápidas e os arquivos que a Meta aceita.
     */
    protected function screen(Request $request): array
    {
        return [
            'support_hours' => JourneyService::settings()['support_hours'],
            'open' => $request->integer('conversa') ?: null,
            // Fila da triagem (aguardando, comigo, nao-lidas): a do link, quando é uma das filas; senão, todas.
            'queue' => $queue = in_array($request->input('fila'), WhatsAppChat::QUEUES, true) ? $request->input('fila') : null,
            'me' => $request->user()->id,
            'quick_replies' => WhatsAppChat::quickReplies(),
            'media' => WhatsAppChat::mediaRules(),
        ] + $this->chat->listing($request->user(), queue: $queue);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:10', 'max:400'],
            'fila' => ['nullable', 'in:'.implode(',', WhatsAppChat::QUEUES)],
        ]);

        return response()->json($this->chat->listing($request->user(), (string) ($data['q'] ?? ''), (int) ($data['limit'] ?? 40), $data['fila'] ?? null));
    }

    /**
     * Conversa aberta: cabeçalho e mensagens (com before, as de até essa data, a do item mais antigo na tela; a tela
     * descarta as que já tem). Abrir marca como lida.
     */
    public function show(Request $request, SupportConversation $conversation): JsonResponse
    {
        $data = $request->validate(['before' => ['nullable', 'date']], [], ['before' => 'data']);
        // No fuso do banco (o item vem em ISO 8601 com o deslocamento): a comparação é feita com o texto da data.
        $before = filled($data['before'] ?? null) ? Carbon::parse((string) $data['before'])->setTimezone(config('app.timezone')) : null;
        if (! $before && $conversation->unread) {
            $conversation->update(['unread' => 0]);
            // ✓✓ azuis para a pessoa, depois da resposta (a tela não espera a Meta).
            defer(fn () => $this->chat->markRead($conversation));
        }

        return response()->json($this->thread($conversation, $before));
    }

    public function send(Request $request, SupportConversation $conversation): JsonResponse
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
    public function media(Request $request, SupportConversation $conversation): JsonResponse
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
    public function file(Request $request, SupportConversation $conversation, string $item): Response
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
    public function templates(Request $request, SupportConversation $conversation): JsonResponse
    {
        return response()->json(['templates' => $this->chat->templates($conversation, $request->user())]);
    }

    /** Modelo aprovado: começa a conversa com um número ou contato e retoma depois da janela de 24 h. */
    public function template(Request $request, SupportConversation $conversation): JsonResponse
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
    public function typing(SupportConversation $conversation): Response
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
    public function contact(Request $request, SupportConversation $conversation): JsonResponse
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

    /** Assumir: a equipe atende e as respostas automáticas param nesta conversa. */
    public function take(Request $request, SupportConversation $conversation): JsonResponse
    {
        $this->chat->takeOver($conversation, $request->user());

        return response()->json($this->thread($conversation->refresh()));
    }

    /** Devolver para as respostas automáticas. */
    public function release(Request $request, SupportConversation $conversation): JsonResponse
    {
        $this->chat->handBack($conversation, $request->user());

        return response()->json($this->thread($conversation->refresh()));
    }

    /** @return array<string, mixed> conversa, contadores das filas, resumo da conta (pelos módulos de quem vê) e mensagens */
    protected function thread(SupportConversation $c, ?Carbon $before = null): array
    {
        $me = request()->user();

        return ['conversation' => $this->chat->detail($c), 'counts' => $this->chat->counts($me), 'summary' => $this->chat->summary($c, $me)] + $this->chat->items($c, $before);
    }
}
