<?php

namespace App\Services\Links;

use App\Models\FreeLinkUse;
use App\Models\Setting;
use App\Models\ShortUrl;
use App\Services\Billing\PlanCatalog;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use App\Support\Network;
use App\Support\ShortLink;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links curtos grátis do site, sem conta (26/12/2026; docs/modulos/links-curtos.md): até LIMIT por pessoa, sempre com o final sorteado. O site
 * só mostra o campo; quem cria e quem conta é o app, porque a conta feita no navegador some com um clique.
 *
 * Conta de dois jeitos, e vale o que chegar antes ao limite: pela rede de quem está no site e pelo código que o site guarda no navegador. Os
 * dois ficam só como HMAC e sem o link que saiu: nada aqui diz quem encurtou o quê.
 *
 * Quem cria é anônimo, e o domínio é o dos convites. Por isso, ao contrário da página dos clientes, nenhum link nasce sem a resposta do Google
 * Web Risk, e há um teto por dia para todos.
 */
class FreeLinks
{
    /** Setting do interruptor de Superadmin › Configurações gerais: '1' mostra a criação no site. */
    public const SETTING = 'links.free';

    /** Links por pessoa. */
    public const LIMIT = 3;

    /** Em quantos dias cada conta recomeça: a rede é dividida e muda de dono; o navegador é de uma pessoa só. */
    public const NETWORK_DAYS = 30;

    public const BROWSER_DAYS = 365;

    /** Teto de todos em 24 horas, para quem troca de rede e de navegador a cada pedido. */
    public const A_DAY = 500;

    public function __construct(protected ShortUrls $links, protected WebRisk $webRisk, protected PlanCatalog $plans) {}

    /** O interruptor está ligado (o que não basta: available). */
    public static function on(): bool
    {
        return Setting::get(self::SETTING, '0') === '1';
    }

    /**
     * O que falta para aparecer no site, além do interruptor.
     *
     * @return list<string>
     */
    public function issues(): array
    {
        return array_values(array_filter([
            $this->plans->linksOffered() ? null : 'Os Links curtos ainda não estão ligados para todos, em Planos › Funcionalidades. No limite, o site oferece os planos, e eles precisam ter os links.',
            $this->webRisk->on() ? null : 'O Google Web Risk está desligado, em Integrações. Sem ele, um link de golpe sairia com o mesmo domínio dos convites.',
        ]));
    }

    public function available(): bool
    {
        return ShortLink::domain() !== null && self::on() && $this->issues() === [];
    }

    /**
     * Cria o link, se a pessoa ainda tem algum.
     *
     * @param  string  $ip  o de quem está no site, nunca o do site
     * @param  string|null  $browser  o código que o site guarda no navegador dela
     * @return array{0: ShortUrl|null, 1: int} o link (null: os dela já foram) e quantos ela ainda pode criar
     *
     * @throws ValidationException em `url`
     */
    public function create(?string $url, string $ip, ?string $browser): array
    {
        $keys = self::keys($ip, $browser);
        if (self::left(FreeLinkUse::whereKey(array_keys($keys))->get()) === 0) {
            return [null, 0];
        }
        $url = LinkTarget::of($url);
        if ($this->full()) {
            self::refuse('Muitos links foram criados nas últimas horas. Tente de novo mais tarde.');
        }
        // Fora da transação: ninguém fica travado à espera do Google.
        match ($this->webRisk->safe($url)) {
            true => null,
            false => self::refuse(ShortUrls::DANGEROUS),
            null => self::refuse('Não foi possível conferir este endereço agora. Tente de novo em instantes.'),
        };

        return DB::transaction(function () use ($url, $keys) {
            $uses = self::lock($keys);
            if (self::left($uses) === 0) {
                return [null, 0]; // outro pedido da mesma pessoa terminou antes
            }
            $link = $this->links->free($url);
            $uses->each(fn (FreeLinkUse $use) => $use->increment('used'));

            return [$link, self::left($uses)];
        }, 3);
    }

    /**
     * As contas de quem está no site, cada uma com os dias até recomeçar, sempre na mesma ordem: dois pedidos ao mesmo tempo esperam um pelo
     * outro, em vez de se travarem.
     *
     * @return array<string, int>
     */
    protected static function keys(string $ip, ?string $browser): array
    {
        $hash = fn (string $who) => hash_hmac('sha256', 'free-link:'.$who, (string) config('app.key'));
        $keys = [$hash('rede:'.Network::prefix($ip)) => self::NETWORK_DAYS] + (filled($browser) ? [$hash('navegador:'.$browser) => self::BROWSER_DAYS] : []);
        ksort($keys);

        return $keys;
    }

    /** Quantos ainda restam, pela conta que mais andou. @param  Collection<int, FreeLinkUse>  $uses */
    protected static function left(Collection $uses): int
    {
        return max(0, self::LIMIT - (int) $uses->reject(fn (FreeLinkUse $use) => $use->expired())->max('used'));
    }

    /**
     * As contas da pessoa, travadas até o fim da transação. A que venceu recomeça.
     *
     * @param  array<string, int>  $keys
     * @return Collection<int, FreeLinkUse>
     */
    protected static function lock(array $keys): Collection
    {
        foreach ($keys as $key => $days) {
            FreeLinkUse::insertOrIgnore(['key' => $key, 'used' => 0, 'expires_at' => now()->addDays($days)]);
        }

        return FreeLinkUse::whereKey(array_keys($keys))->orderBy('key')->lockForUpdate()->get()
            ->each(fn (FreeLinkUse $use) => $use->expired() ? $use->update(['used' => 0, 'expires_at' => now()->addDays($keys[$use->key])]) : null);
    }

    /** O teto do dia já foi: ou o site está num dia muito bom, ou alguém está criando em série. A equipe fica sabendo. */
    protected function full(): bool
    {
        if (ShortUrl::withoutGlobalScopes()->whereNull('account_id')->where('created_at', '>', now()->subDay())->count() < self::A_DAY) {
            return false;
        }
        app(PlatformAlerts::class)->shortLinks('free', Dates::today(), ['limit' => self::A_DAY]);

        return true;
    }

    protected static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['url' => $message]);
    }
}
