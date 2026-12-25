<?php

namespace App\Http\Controllers;

use App\Models\ShortUrl;
use App\Models\User;
use App\Services\Links\LinkTarget;
use App\Services\Links\ShortUrls;
use App\Support\ListPage;
use App\Support\NameSearch;
use App\Support\ShortLink;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Links curtos (menu lateral; docs/modulos/links-curtos.md): a conta toda vê os links; cria quem envia envelopes; troca o destino e exclui quem
 * criou ou o administrador. As rotas têm o prefixo `links.` (`short.` é do domínio curto).
 */
class ShortUrlController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless($request->user()?->account_id, 403, 'Os links curtos pertencem a uma conta.');
            abort_unless(app(ShortUrls::class)->available($request->user()), 404);

            return $next($request);
        }];
    }

    public function index(Request $request, ShortUrls $urls): Response
    {
        $user = $request->user();
        $account = $user->account;
        $q = NameSearch::typed($request);
        $page = ListPage::of(ShortUrl::query()->with('user:id,name')->when($q !== '', fn ($links) => $links->search($q))->latest('id'));
        $paused = $urls->pausedCustoms($account);
        $created = $request->session()->get('short_url');

        return Inertia::render('Links/Index', [
            'domain' => ShortLink::domain(),
            'links' => ['data' => collect($page->items())->map(fn (ShortUrl $link) => $this->present($link, $user, in_array($link->id, $paused, true)))->all(), 'meta' => ListPage::meta($page)],
            'filters' => ['q' => $q],
            'standing' => $urls->standing($account),
            'canCreate' => $user->can('send'),
            // Por que não dá para criar agora, com o final sorteado e com o escolhido (null: dá).
            'refusal' => ['link' => $urls->refusal($account, false), 'custom' => $urls->refusal($account, true)],
            // O link que acabou de ser criado, pronto para copiar no alto da página.
            'created' => $created ? ShortUrl::query()->find($created)?->address() : null,
        ]);
    }

    /** O final digitado está livre? Também diz como ele fica no link ("Promoção" vira "promocao"). */
    public function ending(Request $request, ShortUrls $urls): JsonResponse
    {
        try {
            return response()->json(['ending' => $urls->ending(NameSearch::typed($request, 'ending'), $request->user()->account), 'problem' => null]);
        } catch (ValidationException $e) {
            return response()->json(['ending' => null, 'problem' => $e->getMessage()]);
        }
    }

    public function store(Request $request, ShortUrls $urls): RedirectResponse
    {
        $data = $request->validate($this->urlRule() + [
            'ending' => ['nullable', 'string', 'max:100'],
            'price' => ['nullable', 'numeric'],
        ], [], ['url' => 'endereço', 'ending' => 'final do link', 'price' => 'preço']);
        $user = $request->user();
        $price = $urls->standing($user->account)['prices']['custom'] ?? null;
        // O final cobrado por mês só nasce com o preço que a pessoa leu e confirmou.
        if (filled($data['ending'] ?? null) && $price !== null && abs((float) ($data['price'] ?? 0) - $price) > 0.001) {
            throw ValidationException::withMessages(['ending' => 'O final personalizado custa R$ '.number_format($price, 2, ',', '.').' por mês. Confirme para criar.']);
        }
        $link = $urls->create($user, $data['url'], $data['ending'] ?? null);

        return back()->with('success', 'Link curto criado.')->with('short_url', $link->id);
    }

    public function update(Request $request, ShortUrl $link, ShortUrls $urls): RedirectResponse
    {
        abort_unless($this->manages($request->user(), $link), 403, 'Só quem criou o link ou um administrador da conta pode mudá-lo.');
        $urls->retarget($link, $request->validate($this->urlRule(), [], ['url' => 'endereço'])['url']);

        return back()->with('success', 'Destino trocado.');
    }

    public function destroy(Request $request, ShortUrl $link, ShortUrls $urls): RedirectResponse
    {
        abort_unless($this->manages($request->user(), $link), 403, 'Só quem criou o link ou um administrador da conta pode excluí-lo.');
        $urls->delete($link);

        return back()->with('success', 'Link curto excluído.');
    }

    /** @return array<string, list<string>> */
    protected function urlRule(): array
    {
        return ['url' => ['required', 'string', 'max:'.(LinkTarget::MAX * 2)]];
    }

    protected function manages(User $user, ShortUrl $link): bool
    {
        return $user->isAdmin() || (int) $link->user_id === (int) $user->id;
    }

    /** @return array<string, mixed> */
    protected function present(ShortUrl $link, User $user, bool $paused): array
    {
        return [
            'id' => $link->id,
            'link' => $link->address(),
            'label' => $link->activityLabel(),
            'url' => $link->url,
            'custom' => $link->custom,
            'by' => $link->user?->name,
            'created_at' => $link->created_at?->toIso8601String(),
            'situation' => match (true) {
                $link->blocked_at !== null => 'blocked', $paused => 'paused', default => 'active',
            },
            'manages' => $this->manages($user, $link),
        ];
    }
}
