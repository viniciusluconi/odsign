<?php

namespace App\Http\Controllers;

use App\Models\SupportConversation;
use App\Models\User;
use App\Services\Docs\DocsRepository;
use App\Services\Support\AppSupport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

/**
 * Painel Ajuda do app: a conversa com o atendimento (a mesma IA e o mesmo Chat do Superadmin do WhatsApp, canal "app")
 * e a busca na central de ajuda. A conversa é da própria pessoa: Superadmin e "acessar como" recebem 403
 * (AppSupport::availableFor). A tela consulta a conversa a cada 2 s esperando a IA e a cada 10 a 15 s parada.
 */
class SupportChatController extends Controller
{
    public function __construct(protected AppSupport $support) {}

    /** Mensagens (com depois, só as novas), quem está escrevendo e o andamento. Com o painel aberto, conta como visto. */
    public function show(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['depois' => ['nullable', 'integer', 'min:0'], 'aberto' => ['nullable', 'boolean']]);
        $c = SupportConversation::where('channel', 'app')->where('user_id', $user->id)->first();

        return response()->json($c ? $this->support->thread($c, (int) ($data['depois'] ?? 0), $request->boolean('aberto', true)) : self::empty());
    }

    /** Mensagem da pessoa (ou o botão Falar com a equipe, intent "human"), com a tela em que ela está. */
    public function send(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'text' => ['nullable', 'required_unless:intent,human', 'string', 'max:'.AppSupport::MAX_LENGTH],
            'intent' => ['nullable', 'in:text,human'],
            'tela' => ['nullable', 'string', 'max:60'],
            'depois' => ['nullable', 'integer', 'min:0'],
        ], [], ['text' => 'mensagem']);
        $human = ($data['intent'] ?? 'text') === 'human';
        $text = $human ? 'Falar com a equipe' : trim((string) $data['text']);
        if ($text === '') {
            throw ValidationException::withMessages(['text' => 'Escreva a mensagem.']);
        }
        $message = $this->support->receive($user, $text, $human ? 'human' : 'text', $data['tela'] ?? null);

        return response()->json($this->support->thread($message->conversation()->firstOrFail(), (int) ($data['depois'] ?? 0)));
    }

    /** Nota de 1 a 5 do atendimento (os botões que aparecem depois que a IA encerra). */
    public function rate(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['nota' => ['required', 'integer', 'min:1', 'max:5']], [], ['nota' => 'nota']);
        $c = SupportConversation::where('channel', 'app')->where('user_id', $user->id)->firstOrFail();
        if (! $this->support->rate($c, (int) $data['nota'])) {
            throw ValidationException::withMessages(['nota' => 'Este atendimento não está esperando uma nota.']);
        }

        return response()->json($this->support->thread($c->refresh()));
    }

    /**
     * Central de ajuda no painel: os artigos da busca (sem a consulta, os primeiros passos), só com título, resumo,
     * categoria e link. Sem o site ligado, a central não existe (available false).
     */
    public function articles(Request $request, DocsRepository $docs): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        if (! config('site.enabled') || ! Route::has('docs.article')) {
            return response()->json(['available' => false, 'articles' => [], 'home' => null]);
        }
        $q = trim((string) ($data['q'] ?? ''));
        $list = $q !== '' ? $docs->search($q, 8) : array_slice($docs->categories()[0]['articles'] ?? [], 0, 6);

        return response()->json([
            'available' => true,
            'home' => Route::has('docs.home') ? route('docs.home') : null,
            'articles' => array_map(fn (array $a) => [
                'title' => (string) $a['title'],
                'description' => (string) ($a['description'] ?? ''),
                'category' => (string) ($a['category_title'] ?? ''),
                'url' => (string) $a['url'],
            ], $list),
        ]);
    }

    protected function user(Request $request): User
    {
        $user = $request->user();
        abort_unless(AppSupport::availableFor($user), 403, 'O chat do atendimento não está disponível nesta sessão.');

        return $user;
    }

    /** @return array<string, mixed> painel sem conversa ainda */
    protected static function empty(): array
    {
        return ['messages' => [], 'typing' => false, 'team' => false, 'closed' => false, 'awaiting_rating' => false, 'rating' => null, 'pending' => false];
    }
}
