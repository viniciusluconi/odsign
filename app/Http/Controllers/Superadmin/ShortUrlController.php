<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Superadmin\Concerns\CustomersShell;
use App\Models\ShortUrl;
use App\Services\Links\ShortUrls;
use App\Services\Notifications\AccountAlerts;
use App\Support\Dates;
use App\Support\ListPage;
use App\Support\NameSearch;
use App\Support\ShortLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Superadmin › Contas e usuários › Links curtos (módulo Contas): os links de todos os clientes e os grátis do site, sem conta, para achar de quem
 * é um link denunciado e bloquear ou liberar. O domínio é um só: um link de golpe prejudica todos, e também os convites do app.
 */
class ShortUrlController extends Controller
{
    use CustomersShell;

    public const VIEWS = ['all' => 'Todos', 'custom' => 'Com final personalizado', 'site' => 'Grátis no site', 'blocked' => 'Bloqueados'];

    public function index(Request $request): Response
    {
        $q = NameSearch::typed($request);
        $view = isset(self::VIEWS[(string) $request->input('view')]) ? (string) $request->input('view') : 'all';
        $scoped = fn (string $view) => ShortUrl::withoutGlobalScopes()->when($view === 'custom', fn ($l) => $l->where('custom', true))
            ->when($view === 'site', fn ($l) => $l->whereNull('account_id'))->when($view === 'blocked', fn ($l) => $l->whereNotNull('blocked_at'));
        $links = $scoped($view)->with(['account:id,name', 'user:id,name'])
            ->when($q !== '', fn ($l) => $l->where(fn ($w) => $w->where(fn ($s) => $s->search($q))->orWhereIn('account_id', SearchController::accountQuery($q)->select('id'))));
        $page = ListPage::of($links->latest('id'));

        return Inertia::render('Superadmin/Customers/Index', $this->shell($request) + [
            'tab' => 'links',
            'links' => ['data' => collect($page->items())->map(fn (ShortUrl $l) => $this->present($l))->all(), 'meta' => ListPage::meta($page)],
            'views' => self::VIEWS,
            'filters' => ['q' => $q, 'view' => $view],
            'counts' => collect(self::VIEWS)->map(fn ($label, string $key) => $scoped($key)->count())->all(),
            // Um link que já foi excluído continua tendo dono, para uma denúncia que chega depois.
            'retired' => $page->isEmpty() && $q !== '' ? $this->retired($q) : null,
        ]);
    }

    /** Bloquear ou desbloquear. Fica em Atividades, com quem fez. */
    public function block(Request $request, string $link, ShortUrls $urls, AccountAlerts $alerts): RedirectResponse
    {
        // De qualquer conta: o escopo aqui seria o da conta de quem é da equipe.
        $link = (new ShortUrl)->resolveRouteBindingQuery(ShortUrl::withoutGlobalScopes(), $link)->firstOrFail();
        $blocked = $request->validate(['blocked' => ['required', 'boolean']])['blocked'];
        if (! $blocked) {
            $urls->unblock($link);
        } elseif ($urls->block($link, ShortUrl::TEAM)) {
            $alerts->linkBlocked($link, ShortUrl::TEAM);
        }

        return back()->with('success', $blocked ? 'Link bloqueado: ele não abre mais.' : 'Link desbloqueado: ele voltou a abrir.');
    }

    /** @return array{label: string, at: string|null, account: array{id: int, name: string}|null}|null */
    protected function retired(string $q): ?array
    {
        $code = basename($q);
        $found = ShortUrls::retiredOwner($code);

        return $found ? [
            'label' => (ShortLink::domain() ?? 'ods.li').'/'.mb_strtolower($code),
            'at' => Dates::date($found['at']),
            'account' => $found['account'] ? ['id' => $found['account']->id, 'name' => $found['account']->name] : null,
        ] : null;
    }

    /** @return array<string, mixed> */
    protected function present(ShortUrl $l): array
    {
        return [
            'id' => $l->id,
            'link' => $l->address(),
            'label' => $l->activityLabel(),
            'url' => $l->url,
            'custom' => $l->custom,
            'account' => $l->account ? ['id' => $l->account->id, 'name' => $l->account->name] : null,
            'by' => $l->user?->name,
            'created_at' => $l->created_at?->toIso8601String(),
            'checked_at' => $l->checked_at?->toIso8601String(),
            'blocked_at' => $l->blocked_at?->toIso8601String(),
            'blocked_by' => $l->blocked_reason,
        ];
    }
}
