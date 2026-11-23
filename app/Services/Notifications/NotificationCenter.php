<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Models\UserNotification;
use App\Services\Push\PushNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Central de notificações (sino do cabeçalho): grava os avisos, junta os do mesmo assunto, conta as novas (contador do
 * sino) e as não lidas, lista a caixa de entrada e marca vistas, lidas e arquivadas. Os disparos de cada área ficam em
 * EnvelopeAlerts, AccountAlerts e PlatformAlerts, sempre por `safely`: uma falha aqui nunca interrompe quem chamou.
 */
class NotificationCenter
{
    /** Avisos com mais de 90 dias são apagados (notifications:prune); o histórico do envelope continua na trilha. */
    public const RETENTION_DAYS = 90;

    /** Itens por página (painel e página). */
    public const PAGE = 20;

    /** Janela em que um novo evento do mesmo assunto se junta ao aviso ainda não lido. */
    public const GROUP_DAYS = 7;

    public const FILTERS = ['all', 'unread', 'archived'];

    public const ACTIONS = ['read', 'unread', 'archive', 'unarchive'];

    /** Roda o disparo sem deixar a falha subir (fica no log); nos testes a falha aparece. */
    public static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            report($e);
        }
    }

    /**
     * Grava o aviso para cada pessoa que o quer (tipo relevante para ela e ligado nas preferências). Com $group, junta
     * ao aviso não lido do mesmo assunto (que sobe para o topo e volta a acender o sino; o informativo junta enquanto
     * não for arquivado); com $once, grava um único aviso por $group, lido ou não (limites do mês, falha de um envio).
     *
     * @param  User|iterable<User>|null  $users
     * @param  array<string, mixed>  $data
     * @return int quantas pessoas receberam
     */
    public function send(User|iterable|null $users, string $type, array $data = [], ?string $subjectType = null, string|int|null $subjectId = null, ?string $group = null, bool $once = false): int
    {
        $def = NotificationCatalog::definition($type);
        $count = 0;
        $seen = [];
        foreach ($users instanceof User ? [$users] : ($users ?? []) as $user) {
            if (! $user instanceof User || isset($seen[$user->id]) || $user->trashed() || $user->status !== 'active'
                || ! NotificationCatalog::relevant($user, $type) || ! NotificationCatalog::wants($user, $type)) {
                continue;
            }
            $seen[$user->id] = true;
            $notification = $this->deliver($user, $type, $def, $data, $subjectType, $subjectId === null ? null : (string) $subjectId, $group, $once);
            if ($notification) {
                $count++;
                // No app do celular, o aviso que acende o sino também chega como push (só os de envelopes; ver MobileApp).
                if (! $def['silent']) {
                    self::safely(fn () => PushNotifications::queue($notification));
                }
            }
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $def
     * @return UserNotification|null o aviso gravado ou atualizado (null: o "once" já tinha gravado)
     */
    protected function deliver(User $user, string $type, array $def, array $data, ?string $subjectType, ?string $subjectId, ?string $group, bool $once): ?UserNotification
    {
        return DB::transaction(function () use ($user, $type, $def, $data, $subjectType, $subjectId, $group, $once) {
            // Informativo (silent): entra na lista já visto e lido, sem acender o sino nem contar nas não lidas.
            $silent = $def['silent'] ? now() : null;
            if ($group !== null) {
                // Uma entrega por vez para a pessoa: duas chegadas simultâneas do mesmo evento (webhook reentregue,
                // varredura junto com a tela) não gravam dois avisos "uma vez" nem dois avisos do mesmo assunto.
                User::whereKey($user->id)->lockForUpdate()->value('id');
                $same = UserNotification::where('user_id', $user->id)->where('group_key', $group)->where('type', $type);
                if ($once) {
                    if ($same->exists()) {
                        return null;
                    }
                } elseif ($open = $same->when(! $silent, fn ($q) => $q->whereNull('read_at'))->whereNull('archived_at')->where('created_at', '>=', now()->subDays(self::GROUP_DAYS))->latest('id')->lockForUpdate()->first()) {
                    $open->forceFill(['data' => self::merge($open->data ?? [], $data), 'created_at' => now(), 'seen_at' => $silent])->save();

                    return $open;
                }
            }

            return UserNotification::create([
                'user_id' => $user->id,
                'type' => $type,
                'category' => $def['category'],
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'group_key' => $group,
                'data' => self::merge([], $data),
                'seen_at' => $silent,
                'read_at' => $silent,
            ]);
        });
    }

    /**
     * Junta um novo evento ao aviso: a pessoa da vez vai para o fim de `actors` (a lista mostra a mais recente primeiro),
     * `count` soma e os demais campos ficam com o valor mais novo. `viewer` só continua ligado se todos foram
     * visualizadores.
     *
     * @return array<string, mixed>
     */
    public static function merge(array $old, array $new): array
    {
        $actors = (array) ($old['actors'] ?? []);
        if (isset($new['actor']) && trim((string) $new['actor']) !== '') {
            $actors = [...array_values(array_diff($actors, [$new['actor']])), $new['actor']];
        }
        $merged = array_merge($old, $new);
        if ($actors) {
            $merged['actors'] = array_slice($actors, -20);
        }
        if (array_key_exists('viewer', $old) && array_key_exists('viewer', $new)) {
            $merged['viewer'] = $old['viewer'] && $new['viewer'];
        }
        $merged['count'] = (int) ($old['count'] ?? 0) + 1;

        return $merged;
    }

    /**
     * @param  list<string>|null  $types  só estes tipos (o app do celular lista só os de envelopes)
     * @return array{unseen: int, unread: int} contador do sino e não lidas da caixa de entrada
     */
    public function summary(User $user, ?array $types = null): array
    {
        $row = UserNotification::where('user_id', $user->id)->whereNull('archived_at')->whereNull('read_at')
            ->whereIn('type', $this->visible($user, $types))
            ->selectRaw('count(*) as unread, sum(case when seen_at is null then 1 else 0 end) as unseen')->first();

        return ['unseen' => (int) ($row->unseen ?? 0), 'unread' => (int) ($row->unread ?? 0)];
    }

    /**
     * Uma página da lista, do mais recente para o mais antigo. O cursor ("segundos-id" do último item) não repete nem
     * pula itens quando chegam avisos novos entre uma página e outra.
     *
     * @param  list<string>|null  $types  só estes tipos
     * @return array{items: list<array<string, mixed>>, next: string|null}
     */
    public function feed(User $user, string $filter = 'all', ?string $category = null, ?string $cursor = null, int $limit = self::PAGE, ?array $types = null): array
    {
        $q = UserNotification::where('user_id', $user->id)->whereIn('type', $this->visible($user, $types));
        match ($filter) {
            'unread' => $q->whereNull('archived_at')->whereNull('read_at'),
            'archived' => $q->whereNotNull('archived_at'),
            default => $q->whereNull('archived_at'),
        };
        if ($category !== null && isset(NotificationCatalog::CATEGORIES[$category])) {
            $q->where('category', $category);
        }
        if ($cursor !== null && preg_match('/^(\d{1,12})-(\d{1,20})$/', $cursor, $m)) {
            $at = Carbon::createFromTimestamp((int) $m[1], config('app.timezone', 'UTC'));
            $q->where(fn ($w) => $w->where('created_at', '<', $at)->orWhere(fn ($x) => $x->where('created_at', $at)->where('id', '<', (int) $m[2])));
        }
        $rows = $q->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit)->values();
        $last = $rows->last();

        return [
            'items' => $rows->map(fn (UserNotification $n) => NotificationCatalog::present($n))->all(),
            'next' => $more && $last ? $last->created_at->getTimestamp().'-'.$last->id : null,
        ];
    }

    /**
     * Abriu o painel (ou a página): zera o contador do sino. Os itens continuam não lidos.
     *
     * @param  list<string>|null  $types  só estes tipos (no app do celular, os que ele lista)
     */
    public function markSeen(User $user, ?array $types = null): int
    {
        return UserNotification::where('user_id', $user->id)->whereNull('seen_at')->whereIn('type', $this->visible($user, $types))->update(['seen_at' => now()]);
    }

    /**
     * Tipos que a pessoa pode ver hoje (NotificationCatalog::relevant: papel na conta, Superadmin e módulos), só os de
     * $only quando informado. Quem deixou a equipe ou perdeu um módulo ou o papel não vê mais os avisos já gravados
     * (dados de outras contas, cobranças), que ficam até a limpeza de 90 dias.
     *
     * @param  list<string>|null  $only
     * @return list<string> nunca vazia (um tipo que não existe, para o whereIn não virar "tudo")
     */
    protected function visible(User $user, ?array $only = null): array
    {
        $types = NotificationCatalog::typesFor($user);
        if ($only !== null) {
            $types = array_values(array_intersect($types, $only));
        }

        return $types ?: [''];
    }

    /**
     * A pessoa mudou de conta (Superadmin › Usuários › Mover): os avisos da conta anterior (envelopes, documentos para
     * assinar, plano e cobranças) saem do sino dela. Os da plataforma (equipe do Superadmin) não são de uma conta.
     */
    public function forgetAccount(User $user): int
    {
        return UserNotification::where('user_id', $user->id)->where('category', '!=', 'platform')->delete();
    }

    /**
     * Marca lidas, não lidas, arquiva ou desarquiva. Sem $ids: "Marcar todas como lidas" (read) ou "Arquivar lidas"
     * (archive), na categoria quando informada.
     *
     * @param  list<int>|null  $ids
     * @param  list<string>|null  $types  só estes tipos (no app do celular, os que ele lista)
     * @return list<int> avisos alterados (o "Desfazer" do front usa a lista)
     */
    public function apply(User $user, string $action, ?array $ids = null, ?string $category = null, ?array $types = null): array
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException("Ação desconhecida: {$action}");
        }
        $q = UserNotification::where('user_id', $user->id)->whereIn('type', $this->visible($user, $types));
        if ($ids !== null) {
            $q->whereIn('id', array_slice(array_map('intval', $ids), 0, 500));
        } elseif (in_array($action, ['read', 'archive'], true)) {
            $q->whereNull('archived_at');
            if ($category !== null && isset(NotificationCatalog::CATEGORIES[$category])) {
                $q->where('category', $category);
            }
            if ($action === 'archive') {
                $q->whereNotNull('read_at');
            }
        } else {
            return [];
        }
        match ($action) {
            'read' => $q->whereNull('read_at'),
            'unread' => $q->whereNotNull('read_at'),
            'archive' => $q->whereNull('archived_at'),
            'unarchive' => $q->whereNotNull('archived_at'),
        };
        $changed = $q->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (array_chunk($changed, 500) as $chunk) {
            $rows = UserNotification::whereIn('id', $chunk);
            match ($action) {
                'read' => $rows->update(['read_at' => now()]),
                'unread' => $rows->update(['read_at' => null]),
                'archive' => $rows->update(['archived_at' => now()]),
                'unarchive' => $rows->update(['archived_at' => null]),
            };
            // Lida ou arquivada também conta como vista (não volta a acender o sino); arquivar é dar o aviso por
            // resolvido, então também marca como lida (o "Desfazer" do front devolve "não lida" quando era o caso).
            if (in_array($action, ['read', 'archive'], true)) {
                UserNotification::whereIn('id', $chunk)->whereNull('seen_at')->update(['seen_at' => now()]);
            }
            if ($action === 'archive') {
                UserNotification::whereIn('id', $chunk)->whereNull('read_at')->update(['read_at' => now()]);
            }
        }

        return $changed;
    }

    /**
     * O que o aviso pedia já aconteceu (assinou, o envelope foi concluído, anulado...): marca como lido para quem
     * recebeu, sem acender o sino.
     *
     * @param  list<int>|null  $userIds  só para estas pessoas
     */
    public function resolve(string $type, string $subjectType, string|int $subjectId, ?array $userIds = null): int
    {
        return UserNotification::where('type', $type)->where('subject_type', $subjectType)->where('subject_id', (string) $subjectId)
            ->whereNull('read_at')
            ->when($userIds !== null, fn ($q) => $q->whereIn('user_id', $userIds ?: [0]))
            ->update(['read_at' => now(), 'seen_at' => now()]);
    }

    /** Apaga os avisos com mais de RETENTION_DAYS dias. */
    public function prune(): int
    {
        $total = 0;
        do {
            $ids = UserNotification::where('created_at', '<', now()->subDays(self::RETENTION_DAYS))->limit(1000)->pluck('id');
            $total += $ids->isEmpty() ? 0 : UserNotification::whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        return $total;
    }
}
