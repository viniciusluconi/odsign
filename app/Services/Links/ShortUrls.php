<?php

namespace App\Services\Links;

use App\Models\Account;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\ShortUrl;
use App\Models\ShortUrlRecord;
use App\Models\UsageInvoice;
use App\Models\UsagePrice;
use App\Models\User;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\UsageBilling;
use App\Services\FeatureManager;
use App\Services\Notifications\AccountAlerts;
use App\Services\Notifications\PlatformAlerts;
use App\Support\Dates;
use App\Support\PlanLocks;
use App\Support\ShortLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Links curtos dos clientes (ods.li/{código}; docs/modulos/links-curtos.md): quem pode criar, quantos, por quanto, quando cada um abre e o que
 * sobra dele.
 *
 * Nos planos com mensalidade, há um limite de links por mês, que excluir não devolve, e, à parte, um número de finais personalizados ao mesmo
 * tempo. No Pague pelo uso não há limite: cada link comum é cobrado uma vez, e cada final personalizado, por mês (renew). O registro que conta e
 * que se cobra (ShortUrlRecord) nasce junto com o link, na mesma transação e com a conta travada.
 */
class ShortUrls
{
    public const FEATURE = 'short_links';

    /** Por que um link não abre. */
    public const MISSING = 'missing';

    public const BLOCKED = 'blocked';

    public const PAUSED = 'paused';

    /** Código sorteado: 7 letras e números, sem vogais (não formam palavras) nem os que se confundem (0 e o, 1 e l). */
    protected const ALPHABET = 'bcdfghjkmnpqrstvwxyz23456789';

    protected const LENGTH = 7;

    /** Final escolhido pela pessoa: de 3 a 40 letras, números e hifens, sem hífen nas pontas. */
    protected const ENDING = '/^[a-z0-9](?:[a-z0-9-]{1,38})[a-z0-9]$/';

    public const ENDING_MAX = 40;

    /** Teto de links por mês, no Pague pelo uso, até a primeira fatura paga (Setting usage.new_account_link_cap). */
    public const NEW_ACCOUNT_CAP = 100;

    /**
     * Finais personalizados novos por mês num plano com mensalidade. O plano cobre um certo número por vez, e quem exclui cria outro; como o final
     * excluído não passa para mais ninguém, sem um teto uma conta só gastaria os bons finais de todos.
     */
    public const NEW_ENDINGS_A_MONTH = 10;

    /** Conferência de rotina: quantos links de cada vez (cabe nas consultas grátis do mês) e de quanto em quanto tempo cada um. */
    protected const CHECKS_AN_HOUR = 100;

    protected const RECHECK_DAYS = 7;

    public const DANGEROUS = 'O Google aponta este endereço como perigoso, por golpe ou vírus. Ele não pode virar um link curto.';

    public function __construct(protected FeatureManager $features, protected WebRisk $webRisk) {}

    /** As tabelas já existem? A migration cria a chave junto delas: antes disso, nenhuma rotina as consulta. */
    public static function installed(): bool
    {
        return app(FeatureManager::class)->explain(self::FEATURE)['level'] !== 'unknown';
    }

    /**
     * Liberado para a pessoa: com o domínio curto no ar e a funcionalidade ligada. A chave precisa existir: a que o banco ainda não tem conta
     * como ligada em FeatureManager::enabled, e a página abriria antes da hora.
     */
    public function available(?User $user): bool
    {
        return $user?->account_id && $this->offered($user);
    }

    /** O mesmo para a conta, sem ninguém entrado (rotinas e telas da equipe). */
    public function offered(User|Account|null $subject): bool
    {
        if (! $subject || ShortLink::domain() === null) {
            return false;
        }
        $why = $this->features->explain(self::FEATURE, $subject);

        return $why['enabled'] && $why['level'] !== 'unknown';
    }

    /**
     * Como a conta está: links comuns criados no mês (used e limit; null = sem limite), finais personalizados que ela tem agora e, no Pague pelo
     * uso, os dois preços e o teto da conta nova.
     *
     * @return array{links: array{used: int, limit: int|null}, custom: array{used: int, limit: int|null}, prices: array{link: float, custom: float}|null, cap: int|null}
     */
    public function standing(Account $account): array
    {
        $usage = UsageBilling::onUsage($account);
        $price = $usage ? UsagePrice::forMonth(UsageBilling::monthOf(now())) : null;

        return [
            'links' => ['used' => $this->created($account, ShortUrlRecord::LINK, $usage), 'limit' => $account->limit('max_short_links_month')],
            'custom' => ['used' => $this->customs($account)->count(), 'limit' => $account->limit('max_custom_links')],
            'prices' => $price ? ['link' => (float) $price->link_price, 'custom' => (float) $price->custom_link_price] : null,
            'cap' => $usage ? self::cap($account) : null,
        ];
    }

    /** O que a conta já criou neste mês. $charged: o que vai para a fatura ou o que o plano cobre, que nunca se somam. */
    protected function created(Account $account, ?string $kind, bool $charged): int
    {
        return ShortUrlRecord::where('account_id', $account->id)->when($kind, fn ($q) => $q->where('kind', $kind))->where('charged', $charged)
            ->whereDate('month', UsageBilling::monthOf(now()))->count();
    }

    /** No Pague pelo uso, o teto da conta que ainda não pagou nenhuma fatura, como o dos envelopes (UsageBilling::cap); o limite próprio vale no lugar. */
    protected static function cap(Account $account): ?int
    {
        return $account->limit('max_short_links_month') !== null || UsageInvoice::where('account_id', $account->id)->where('status', 'paid')->exists()
            ? null : (int) Setting::get('usage.new_account_link_cap', self::NEW_ACCOUNT_CAP);
    }

    /** Por que a conta não pode criar outro agora; null: pode. */
    public function refusal(Account $account, bool $custom): ?string
    {
        if ($account->sendingPaused() || $account->mustSubscribe()) {
            return $account->pausedForDebt()
                ? 'Há uma cobrança vencida. Para voltar a criar links curtos, um administrador da conta precisa pagar em Configurações › Plano e cobrança.'
                : mb_ucfirst($account->planEndReason()).'. Para voltar a criar links curtos, um administrador da conta precisa contratar um plano em Configurações › Plano e cobrança.';
        }
        $standing = $this->standing($account);
        ['used' => $used, 'limit' => $limit] = $standing[$custom ? 'custom' : 'links'];
        $usage = $standing['prices'] !== null;

        return match (true) {
            $limit !== null && $used >= $limit => match (true) {
                $custom && $limit === 0 => 'O seu plano não inclui final personalizado.'.(($plan = PlanLocks::withLimit($account, 'max_custom_links')) ? " Ele vem a partir do plano {$plan}." : ''),
                $custom => 'O seu plano inclui '.self::amount($limit, 'final personalizado', 'finais personalizados').' por vez. Exclua um para criar outro.',
                $limit === 0 => 'O seu plano não inclui links curtos.',
                default => ($limit === 1 ? 'O link curto deste mês já foi.' : 'Os '.PlanCatalog::number($limit).' links curtos deste mês já foram.').' Você cria outros a partir do dia 1º.',
            },
            $standing['cap'] !== null && $this->created($account, null, true) >= $standing['cap'] => 'Até a primeira fatura paga, a conta cria '.self::amount($standing['cap'], 'link curto', 'links curtos').' por mês, e os deste mês já foram.',
            $custom && ! $usage && $this->created($account, ShortUrlRecord::CUSTOM, false) >= self::NEW_ENDINGS_A_MONTH => 'A conta já criou '.self::NEW_ENDINGS_A_MONTH.' finais personalizados neste mês. Você cria outro a partir do dia 1º.',
            default => null,
        };
    }

    protected static function amount(int $n, string $one, string $many): string
    {
        return $n === 1 ? "1 {$one}" : PlanCatalog::number($n)." {$many}";
    }

    /**
     * Cria o link. $ending: o final escolhido pela pessoa; vazio, um código sorteado.
     *
     * @throws ValidationException em `url` ou `ending`
     */
    public function create(User $user, ?string $url, ?string $ending = null): ShortUrl
    {
        $account = Account::with('plan')->findOrFail($user->account_id);
        $custom = filled($ending);
        $field = $custom ? 'ending' : 'url';
        $url = LinkTarget::of($url);
        $code = $custom ? $this->ending((string) $ending, $account) : null;
        if ($refusal = $this->refusal($account, $custom)) {
            throw ValidationException::withMessages([$field => $refusal]);
        }
        // Fora da transação: a conta não fica travada à espera do Google.
        $checked = $this->check($url);

        return DB::transaction(function () use ($account, $user, $url, $custom, $code, $checked, $field) {
            Account::lockForBilling($account->id);
            $account = Account::with('plan')->findOrFail($account->id);
            if ($refusal = $this->refusal($account, $custom)) {
                throw ValidationException::withMessages([$field => $refusal]);
            }
            $link = $this->insert(['account_id' => $account->id, 'user_id' => $user->id, 'url' => $url, 'custom' => $custom, 'checked_at' => $checked], $code);
            $this->record($account, $link);

            return $link;
        });
    }

    /** Link grátis do site, sem conta e com o final sorteado. O destino e quantos a pessoa já criou, o FreeLinks confere antes. */
    public function free(string $url): ShortUrl
    {
        // Fora de Atividades: não é uma ação de ninguém da casa, e a lista de links da equipe já mostra cada um.
        return ActivityLog::withoutRecording(fn () => $this->insert(['account_id' => null, 'user_id' => null, 'url' => $url, 'custom' => false, 'checked_at' => now()], null));
    }

    /** Grava com o código escolhido ou com um sorteado, tentando outro se ele já existe. @param  array<string, mixed>  $data */
    protected function insert(array $data, ?string $code): ShortUrl
    {
        for ($try = 0; $try < 5; $try++) {
            $drawn = $code ?? static::random();
            try {
                // Transação própria: no PostgreSQL, o código repetido desfaria tudo.
                return DB::transaction(function () use ($data, $code, $drawn) {
                    $link = ShortUrl::create($data + ['code' => $drawn]);
                    // Um código excluído só volta para a conta que o tinha, e só quando ela o escolhe; o sorteio tira outro. Conferido depois de
                    // gravar: como o código é único, quem o estava excluindo neste instante já terminou, e o registro dele já aparece aqui.
                    $retired = DB::table('retired_short_codes')->where('hash', self::hash($drawn));
                    if ($retired->exists() && ($code === null || (int) $retired->value('account_id') !== (int) $data['account_id'])) {
                        throw ValidationException::withMessages(['ending' => self::TAKEN]);
                    }
                    $retired->delete();

                    return $link;
                });
            } catch (UniqueConstraintViolationException|ValidationException) {
                if ($code !== null) {
                    throw ValidationException::withMessages(['ending' => self::TAKEN]);
                }
            }
        }
        throw ValidationException::withMessages(['url' => 'Não foi possível criar o link agora. Tente de novo.']);
    }

    public const TAKEN = 'Este final já está em uso. Escolha outro.';

    /** O que o link gasta: o limite do plano ou, no Pague pelo uso, a fatura. O final excluído e criado de novo no mesmo mês já está contado. */
    protected function record(Account $account, ShortUrl $link): void
    {
        self::count($account, $link, UsageBilling::monthOf(now()), UsageBilling::onUsage($account));
    }

    /** O registro do link no mês, se ainda não há. */
    protected static function count(Account $account, ShortUrl $link, string $month, bool $charged): bool
    {
        $record = ['code_hash' => self::hash($link->code), 'kind' => $link->custom ? ShortUrlRecord::CUSTOM : ShortUrlRecord::LINK];
        if (ShortUrlRecord::where($record)->whereDate('month', $month)->exists()) {
            return false;
        }
        ShortUrlRecord::create($record + ['account_id' => $account->id, 'month' => $month, 'charged' => $charged]);

        return true;
    }

    /**
     * Confere o final digitado, na hora de criar e enquanto a pessoa digita: a forma, os reservados e quem já o usa.
     *
     * @return string o final como fica no link
     *
     * @throws ValidationException em `ending`
     */
    public function ending(string $typed, Account $account): string
    {
        $refuse = fn (string $message) => throw ValidationException::withMessages(['ending' => $message]);
        $code = mb_strtolower(Str::ascii(trim($typed)));
        // Colado com o domínio, vale só o final.
        $code = (string) preg_replace('#^(?:https?://)?'.preg_quote((string) ShortLink::domain(), '#').'/#', '', $code);
        $code = (string) preg_replace('/\s+/', '-', $code);
        if (strlen($code) < 3 || strlen($code) > self::ENDING_MAX) {
            $refuse('Use de 3 a '.self::ENDING_MAX.' letras e números.');
        }
        if (! preg_match(self::ENDING, $code)) {
            $refuse('Use só letras, números e hífen, sem hífen no começo nem no fim.');
        }
        if (self::reserved($code) && ! ($account->operatorAccount() && ! self::reserved($code, house: true))) {
            $refuse('Este final é reservado. Escolha outro.');
        }
        $retired = DB::table('retired_short_codes')->where('hash', self::hash($code))->first();
        if (ShortUrl::withoutGlobalScopes()->where('code', $code)->exists() || ($retired && (int) $retired->account_id !== (int) $account->id)) {
            $refuse(self::TAKEN);
        }

        return $code;
    }

    /**
     * Final que ninguém escolhe (config/links.php): as palavras de confiança, inteiras; os nomes que os golpes imitam, também entre hifens ou em
     * qualquer parte. $house: a conta da operação, que pode usar os nomes da casa.
     */
    public static function reserved(string $code, bool $house = false): bool
    {
        $list = (array) config('links.reserved');
        // "nub4nk" e "1tau" passam por nubank e itau aos olhos de quem recebe.
        foreach (array_unique([$code, strtr($code, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't'])]) as $text) {
            $plain = str_replace('-', '', $text);
            if (in_array($plain, $list['whole'], true) || array_intersect([$plain, ...explode('-', $text)], $list['words'])
                || array_any([...$list['anywhere'], ...($house ? [] : $list['house'])], fn (string $name) => str_contains($plain, $name))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Troca o destino, só no final personalizado: quem recebe um link sorteado conta que ele leva sempre ao mesmo lugar.
     *
     * @throws ValidationException em `url`
     */
    public function retarget(ShortUrl $link, ?string $url): void
    {
        $url = LinkTarget::of($url);
        $allow = function (ShortUrl $link) {
            $refusal = match (true) {
                ! $link->custom => 'Só dá para trocar o destino de um link com final personalizado. Crie outro link.',
                $link->blocked_at !== null => 'Este link está bloqueado e não muda mais. Exclua-o e crie outro.',
                default => null,
            };
            if ($refusal) {
                throw ValidationException::withMessages(['url' => $refusal]);
            }

            return $link;
        };
        $allow($link);
        // Fora da transação: o link não fica travado à espera do Google.
        $checked = $this->check($url);
        DB::transaction(fn () => $allow(self::current($link) ?? abort(404))->update(['url' => $url, 'checked_at' => $checked]));
    }

    /**
     * O link como está agora, travado até o fim da transação; null: acabou de ser excluído. Excluir, bloquear, trocar o destino e conferir
     * podem acontecer ao mesmo tempo, e o que cada um leu antes já pode ter mudado.
     */
    protected static function current(ShortUrl $link): ?ShortUrl
    {
        return ShortUrl::withoutGlobalScopes()->lockForUpdate()->find($link->id);
    }

    /** Exclui de vez. O código nunca passa para outra conta; o de um link bloqueado, nem para a mesma. */
    public function delete(ShortUrl $link): void
    {
        DB::transaction(function () use ($link) {
            if ($now = self::current($link)) {
                self::retire(ShortUrl::withoutGlobalScopes()->whereKey($now->id), $now->blocked_at ? null : $now->account_id);
                $now->delete();
            }
        });
    }

    /** Guarda, só como hash, os códigos que vão sair. $account: quem pode voltar a usá-los (null: ninguém). */
    public static function retire(Builder $links, ?int $account): void
    {
        $links->pluck('code')->chunk(500)->each(fn (Collection $codes) => DB::table('retired_short_codes')->upsert(
            $codes->map(fn (string $code) => ['hash' => self::hash($code), 'account_id' => $account, 'created_at' => now()])->all(), ['hash'], ['account_id', 'created_at'],
        ));
    }

    /**
     * Para onde o link leva ou por que não abre. Quem abre não tem conta: nada aqui diz de quem é o link.
     *
     * @return array{0: string|null, 1: string}
     */
    public function open(string $code): array
    {
        $link = ShortUrl::withoutGlobalScopes()->with('account.plan')->where('code', mb_strtolower($code))->first();

        return match (true) {
            ! $link => [null, self::MISSING],
            $link->blocked_at !== null => [null, self::BLOCKED],
            $this->paused($link) => [null, self::PAUSED],
            default => [$link->url, ''],
        };
    }

    /** Não abre agora: a equipe fechou a conta ou o final personalizado passou do que o plano dela inclui. O grátis do site não tem conta. */
    public function paused(ShortUrl $link): bool
    {
        $account = $link->account;
        if (! $account) {
            return false;
        }
        if ($account->blocked()) {
            return true;
        }
        $covered = $link->custom ? $this->covered($account) : null;

        return $covered !== null && ($covered === 0 || $this->customs($account)->where('id', '<', $link->id)->count() >= $covered);
    }

    /**
     * Quantos finais personalizados da conta abrem agora, dos mais antigos aos mais novos; null: todos. O plano com mensalidade cobre o limite
     * dele, também com os envios parados. No Pague pelo uso, que os cobra por mês, nenhum abre nem é cobrado enquanto a conta não regulariza.
     */
    public function covered(Account $account): ?int
    {
        return UsageBilling::onUsage($account) && $account->sendingPaused() ? 0 : $account->limit('max_custom_links');
    }

    /** Os finais personalizados pausados da conta: os que passam do que ela tem direito. @return list<int> */
    public function pausedCustoms(Account $account): array
    {
        $covered = $this->covered($account);

        return $covered === null ? [] : $this->customs($account)->orderBy('id')->pluck('id')->slice($covered)->values()->all();
    }

    /** Quantos finais personalizados a conta tem, para dizer o que muda numa troca de plano. */
    public function customCount(Account $account): int
    {
        return $this->customs($account)->count();
    }

    /**
     * O que acontece com os finais personalizados se a conta for para outro plano ($to; null: fica sem plano, com o Pague pelo uso parado), para a
     * pessoa ler antes de confirmar. Null: todos continuam abrindo.
     */
    public function customsAfter(Account $account, ?Plan $to): ?string
    {
        // Sem o domínio curto, nenhum link existe nem abre: não há o que dizer.
        if (ShortLink::domain() === null) {
            return null;
        }
        $own = $account->custom_limits['max_custom_links'] ?? null;
        $kept = $to ? ($own !== null && $own !== '' ? (int) $own : $to->max_custom_links) : 0;
        $have = $kept === null ? 0 : $this->customCount($account);

        return match (true) {
            $kept === null, $have <= $kept => null,
            $kept === 0 => ($have === 1 ? 'O seu final personalizado de link curto deixa de abrir' : "Os seus {$have} finais personalizados de link curto deixam de abrir").($to ? ": o plano {$to->name} não inclui nenhum." : ' até a conta ter um plano em dia.'),
            $kept === 1 => "Dos seus {$have} finais personalizados de link curto, só o mais antigo continua abrindo. Os outros ficam pausados.",
            default => "Dos seus {$have} finais personalizados de link curto, só os {$kept} mais antigos continuam abrindo. Os outros ficam pausados.",
        };
    }

    /** O mesmo para cada plano à venda, nas telas em que a pessoa escolhe um: {id do plano: frase}, só os que mudam algo. @return array<int, string> */
    public function customsByPlan(Account $account): array
    {
        return ShortLink::domain() !== null && $this->customCount($account) > 0
            ? Plan::where('active', true)->whereKeyNot($account->plan_id)->get()->mapWithKeys(fn (Plan $p) => [$p->id => $this->customsAfter($account, $p)])->filter()->all() : [];
    }

    protected function customs(Account $account): Builder
    {
        return ShortUrl::withoutGlobalScopes()->where('account_id', $account->id)->where('custom', true);
    }

    /**
     * O mês de cada final personalizado do Pague pelo uso (links:renew, todo dia): cria o registro que ainda falta neste mês. Repetir não cobra
     * de novo. O final que já existia quando a conta entrou no Pague pelo uso só começa a ser cobrado no dia 1º seguinte; o da conta com os envios
     * parados não abre nem é cobrado.
     *
     * @return int finais que entraram na conta do mês
     */
    public function renew(): int
    {
        $month = UsageBilling::monthOf(now());
        $renewed = 0;
        Account::with('plan')->whereHas('plan', fn (Builder $p) => $p->where('usage_based', true))
            ->whereIn('id', ShortUrl::withoutGlobalScopes()->where('custom', true)->select('account_id'))->orderBy('id')->get()
            ->each(function (Account $account) use ($month, &$renewed) {
                try {
                    $renewed += DB::transaction(fn () => $this->renewAccount($account, $month));
                } catch (\Throwable $e) {
                    report($e); // uma conta que falha não segura as outras, e é tentada de novo no dia seguinte
                }
            });

        return $renewed;
    }

    protected function renewAccount(Account $account, string $month): int
    {
        Account::lockForBilling($account->id);
        $account = Account::with('plan')->findOrFail($account->id);
        if (! UsageBilling::onUsage($account) || $account->status !== 'active' || ! $this->offered($account)) {
            return 0;
        }
        $since = $account->setting(UsageBilling::MARK)['since'] ?? null;
        $joined = $since ? Carbon::parse($since)->utc() : null;
        $before = $joined && UsageBilling::monthOf($joined) === $month ? $joined : null;

        return $this->customs($account)->whereNull('blocked_at')->whereKeyNot($this->pausedCustoms($account))
            ->when($before, fn (Builder $q) => $q->where('created_at', '>=', $before))->orderBy('id')->get()
            ->filter(fn (ShortUrl $link) => self::count($account, $link, $month, true))->count();
    }

    /**
     * Confere o destino no Google e devolve quando foi (null: ainda não deu).
     *
     * @throws ValidationException em `url`, com o endereço perigoso
     */
    protected function check(string $url): ?Carbon
    {
        $safe = $this->webRisk->safe($url);
        if ($safe === false) {
            throw ValidationException::withMessages(['url' => self::DANGEROUS]);
        }

        return $safe ? now() : null;
    }

    /**
     * Bloqueio pela conferência do Google ou pela equipe: o link deixa de abrir na hora. $by: ShortUrl::GOOGLE ou TEAM.
     *
     * @return bool se foi agora, para avisar a conta: false no que já estava bloqueado ou acabou de ser excluído
     */
    public function block(ShortUrl $link, string $by): bool
    {
        return DB::transaction(function () use ($link, $by) {
            $now = self::current($link);
            if ($now?->blocked_at) {
                return false;
            }
            if ($now) {
                $now->fill(['blocked_at' => now(), 'blocked_reason' => $by])->saveQuietly();
            } else {
                // Excluído neste instante: o código também não volta para quem o tinha.
                DB::table('retired_short_codes')->where('hash', self::hash($link->code))->update(['account_id' => null]);
            }
            ActivityLog::record('short_link_blocked', $link, ['destino' => $link->host()], $link->activityLabel().($by === ShortUrl::GOOGLE ? ', pelo Google Web Risk' : ', pela equipe'));

            return $now !== null;
        });
    }

    public function unblock(ShortUrl $link): void
    {
        if ($link->blocked_at) {
            // Conferido de novo só daqui a uns dias: quem libera já olhou o destino.
            $link->fill(['blocked_at' => null, 'blocked_reason' => null, 'checked_at' => now()])->saveQuietly();
            ActivityLog::record('short_link_unblocked', $link, ['destino' => $link->host()]);
        }
    }

    /**
     * Confere de novo os destinos (links:check, de hora em hora): os que nasceram sem resposta do Google e os conferidos há mais de
     * RECHECK_DAYS dias, os mais atrasados antes, e o próprio domínio curto. O grátis do site é conferido todo dia nos primeiros RECHECK_DAYS: quem
     * o criou é anônimo, e uma página de golpe costuma levar uns dias para entrar na lista do Google. O perigoso é bloqueado, com o aviso aos
     * administradores da conta e à equipe. Sem resposta várias vezes seguidas, para e continua na próxima hora.
     *
     * @return array{checked: int, blocked: int}
     */
    public function recheck(): array
    {
        $done = ['checked' => 0, 'blocked' => 0];
        if (! $this->webRisk->on() || ($domain = ShortLink::domain()) === null) {
            return $done;
        }
        if ($this->webRisk->safe('https://'.$domain.'/') === false) {
            app(PlatformAlerts::class)->shortLinks('domain', Dates::today(), ['domain' => $domain]);
        }
        $links = ShortUrl::withoutGlobalScopes()->with('account')->whereNull('blocked_at')
            ->where(fn (Builder $q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subDays(self::RECHECK_DAYS))
                ->orWhere(fn (Builder $free) => $free->whereNull('account_id')->where('created_at', '>', now()->subDays(self::RECHECK_DAYS))->where('checked_at', '<', now()->subDay())))
            ->orderByRaw('case when checked_at is null then 0 else 1 end')->orderBy('checked_at')->orderByDesc('id')->limit(self::CHECKS_AN_HOUR)->get();
        $silent = 0;
        foreach ($links as $link) {
            $safe = $this->webRisk->safe($link->url);
            if ($safe === null) {
                if (++$silent === 5) {
                    break;
                }

                continue;
            }
            $silent = 0;
            // A resposta vale para o endereço perguntado: o link que mudou de destino ou saiu enquanto ela vinha fica para a próxima vez.
            $same = DB::transaction(function () use ($link, $safe) {
                $now = self::current($link);
                if (! $now || $now->blocked_at || $now->url !== $link->url) {
                    return false;
                }
                // Direto na linha: a conferência de rotina não é uma mudança do link.
                ShortUrl::withoutGlobalScopes()->whereKey($link->id)->toBase()->update(['checked_at' => now()]);
                $safe || $this->block($link, ShortUrl::GOOGLE);

                return true;
            });
            if (! $same) {
                continue;
            }
            $done['checked']++;
            if (! $safe) {
                $done['blocked']++;
                app(AccountAlerts::class)->linkBlocked($link, ShortUrl::GOOGLE);
                app(PlatformAlerts::class)->shortLinks('blocked', (string) $link->id, ['link' => $link->activityLabel(), 'account' => $link->account?->name, 'host' => $link->host()], $link->account_id);
            }
        }

        return $done;
    }

    /** Quem tinha um código já excluído, para a equipe achar de quem era um link denunciado. @return array{account: Account|null, at: string}|null */
    public static function retiredOwner(string $code): ?array
    {
        $row = DB::table('retired_short_codes')->where('hash', self::hash(mb_strtolower($code)))->first();

        return $row ? ['account' => $row->account_id ? Account::find($row->account_id) : null, 'at' => (string) $row->created_at] : null;
    }

    protected static function random(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)], range(1, self::LENGTH)));
    }

    /** O código como ele fica depois de o link sair: com a chave do app, para ninguém descobri-lo por tentativa. */
    public static function hash(string $code): string
    {
        return hash_hmac('sha256', 'short-url:'.$code, (string) config('app.key'));
    }
}
