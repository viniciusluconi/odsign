<?php

namespace App\Http\Controllers;

use App\Models\HelpConversation;
use App\Models\User;
use App\Services\Help\HelpCenter;
use App\Services\HelpChat\HelpChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat de ajuda do app web (o botão no canto da tela): Início, conversas com o assistente de IA e com a equipe, e a
 * central de ajuda (busca e artigo dentro da janela). Só a própria pessoa vê as conversas dela; "acessar como" recebe
 * 403. A janela consulta a conversa aberta a cada 2 s enquanto o assistente responde e a cada 10 s parada.
 */
class HelpChatController extends Controller
{
    public function __construct(protected HelpChat $chat) {}

    /** Início: conversas, artigos em destaque e se o assistente está ligado. */
    public function home(Request $request, HelpCenter $docs): JsonResponse
    {
        $user = $this->user($request);
        $categories = $docs->available() ? $docs->categories() : [];

        return response()->json([
            'enabled' => $this->chat->enabled($user),
            'first_name' => strtok($user->name, ' ') ?: $user->name,
            'conversations' => $this->chat->conversations($user)->map(fn (HelpConversation $c) => HelpChat::summary($c))->values(),
            'help_url' => HelpCenter::url(),
            'featured' => collect($categories)->flatMap(fn (array $c) => array_slice($c['articles'] ?? [], 0, 1))->take(4)->map(fn (array $a) => self::presentArticle($a))->values(),
            'categories' => collect($categories)->map(fn (array $c) => ['slug' => $c['slug'], 'title' => $c['title'], 'description' => $c['description'] ?? '', 'count' => count($c['articles'] ?? [])])->values(),
        ]);
    }

    public function articles(Request $request, HelpCenter $docs): JsonResponse
    {
        $this->user($request);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'categoria' => ['nullable', 'string', 'max:80']]);
        if (! $docs->available()) {
            return response()->json(['articles' => [], 'help_url' => HelpCenter::url()]);
        }
        $q = trim((string) ($data['q'] ?? ''));
        $list = match (true) {
            $q !== '' => $docs->search($q, 12),
            ! empty($data['categoria']) => collect($docs->categories())->firstWhere('slug', $data['categoria'])['articles'] ?? [],
            default => [],
        };

        return response()->json(['articles' => array_map(fn (array $a) => self::presentArticle($a), $list), 'help_url' => HelpCenter::url()]);
    }

    public function article(Request $request, HelpCenter $docs, string $slug): JsonResponse
    {
        $this->user($request);
        $a = $docs->markdown($slug);
        abort_unless($a, 404);

        return response()->json($a);
    }

    public function start(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $this->message($request);
        $c = $this->chat->start($user, $data['text'], $data['tela'] ?? null);

        return response()->json($this->chat->thread($c->refresh()));
    }

    public function show(Request $request, HelpConversation $conversation): JsonResponse
    {
        $this->own($request, $conversation);
        $after = (int) ($request->validate(['depois' => ['nullable', 'integer', 'min:0']])['depois'] ?? 0);
        $this->chat->markSeenByUser($conversation);

        return response()->json($this->chat->thread($conversation->refresh(), $after));
    }

    public function send(Request $request, HelpConversation $conversation): JsonResponse
    {
        $user = $this->own($request, $conversation);
        $data = $this->message($request) + $request->validate(['depois' => ['nullable', 'integer', 'min:0']]);
        $this->chat->receive($conversation, $user, $data['text'], $data['tela'] ?? null);

        return response()->json($this->chat->thread($conversation->refresh(), (int) ($data['depois'] ?? 0)));
    }

    public function rate(Request $request, HelpConversation $conversation): JsonResponse
    {
        $this->own($request, $conversation);
        $data = $request->validate(['nota' => ['required', 'integer', 'min:1', 'max:5']]);
        $this->chat->rate($conversation, (int) $data['nota']);

        return response()->json(['conversation' => HelpChat::summary($conversation->refresh())]);
    }

    public function close(Request $request, HelpConversation $conversation): JsonResponse
    {
        $this->own($request, $conversation);
        $this->chat->closeByUser($conversation);

        return response()->json(['conversation' => HelpChat::summary($conversation->refresh())]);
    }

    /** @return array{text: string, tela?: string|null} */
    protected function message(Request $request): array
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:'.HelpChat::MAX_LENGTH],
            'tela' => ['nullable', 'string', 'max:120'],
        ], ['text.required' => 'Escreva a mensagem.'], ['text' => 'mensagem']);
        $data['text'] = trim($data['text']);
        abort_if($data['text'] === '', 422, 'Escreva a mensagem.');

        return $data;
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless(HelpChat::availableFor($user) && $this->chat->enabled($user), 403, 'O chat de ajuda não está disponível nesta sessão.');

        return $user;
    }

    protected function own(Request $request, HelpConversation $conversation): User
    {
        $user = $this->user($request);
        abort_unless($conversation->user_id === $user->id, 404);

        return $user;
    }

    /** @return array{slug: string, title: string, description: string, category: string, url: string} */
    protected static function presentArticle(array $a): array
    {
        return ['slug' => (string) $a['slug'], 'title' => (string) $a['title'], 'description' => (string) ($a['description'] ?? ''), 'category' => (string) ($a['category_title'] ?? ''), 'url' => (string) $a['url']];
    }
}
