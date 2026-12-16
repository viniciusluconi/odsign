<?php

namespace App\Services\Mobile;

use App\Models\Envelope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Listas de envelopes do app do celular, com as mesmas regras do site: quem vê o quê (Envelope::visibleTo), o que
 * aguarda a assinatura da pessoa (o Início do site) e os filtros da tela Envelopes.
 */
class MobileEnvelopes
{
    /** Filtros da lista: todos, para você assinar, em curso, concluídos, rascunhos e encerrados sem conclusão. */
    public const FILTERS = ['all', 'action', 'waiting', 'completed', 'drafts', 'ended'];

    public const ENDED = ['declined', 'voided', 'expired'];

    /** Envelopes que a pessoa vê: administradores e visualizadores, os da conta; os demais, os seus e os que recebeu. */
    public static function visible(User $user): Builder
    {
        $q = Envelope::envelopes();
        if (! in_array($user->role, ['admin', 'viewer'], true)) {
            $q->where(fn ($w) => $w->where('sender_id', $user->id)
                ->orWhereHas('recipients', fn ($r) => $r->where('email', $user->email)->where('status', '!=', 'created')));
        }

        // Rascunho é só de quem o criou.
        return $q->where(fn ($w) => $w->where('status', '!=', 'created')->orWhere('sender_id', $user->id));
    }

    /** Aguardando a assinatura (ou visualização) da pessoa agora: é a vez dela na ordem de assinatura. */
    public static function tasks(User $user): Builder
    {
        return Envelope::envelopes()->whereIn('status', ['sent', 'delivered'])
            ->whereHas('recipients', fn ($r) => $r->where('email', $user->email)->whereIn('status', ['sent', 'delivered'])
                ->whereColumn('recipients.routing_order', 'envelopes.current_routing_order'));
    }

    public static function filtered(User $user, string $filter, ?string $search = null): Builder
    {
        $q = match ($filter) {
            'action' => self::tasks($user),
            'drafts' => Envelope::envelopes()->where('sender_id', $user->id)->where('status', 'created'),
            'waiting' => self::visible($user)->whereIn('status', Envelope::IN_PROGRESS),
            'completed' => self::visible($user)->where('status', 'completed'),
            'ended' => self::visible($user)->whereIn('status', self::ENDED),
            // Pasta da pessoa (f{id}, como no site): só as dela; a de outra pessoa fica vazia.
            default => ($folder = self::folderId($filter)) !== null
                ? self::visible($user)->where('folder_id', $folder)->whereHas('folder', fn ($f) => $f->where('user_id', $user->id))
                : self::visible($user),
        };
        $search = trim((string) $search);
        if ($search !== '') {
            $like = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $q->where(fn ($w) => $w->whereLike('subject', $like)
                ->orWhereHas('recipients', fn ($r) => $r->whereLike('name', $like)->orWhereLike('email', $like)));
        }

        return $q->with(['recipients', 'sender'])->orderByDesc('updated_at');
    }

    /** O id da pasta num filtro "f{id}" (null nos outros). */
    public static function folderId(string $filter): ?int
    {
        return preg_match('/^f(\d{1,10})$/', $filter, $m) ? (int) $m[1] : null;
    }

    /** @return array{action: int, waiting: int, expiring: int, completed: int, drafts: int} números do Início */
    public static function overview(User $user): array
    {
        $mineInProgress = fn () => Envelope::envelopes()->where('sender_id', $user->id)->whereIn('status', Envelope::IN_PROGRESS);

        return [
            'action' => self::tasks($user)->count(),
            'waiting' => $mineInProgress()->count(),
            'expiring' => $mineInProgress()->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(7))->count(),
            'completed' => self::visible($user)->where('status', 'completed')->where('completed_at', '>=', now()->subMonths(6))->count(),
            'drafts' => Envelope::envelopes()->where('sender_id', $user->id)->where('status', 'created')->count(),
        ];
    }
}
