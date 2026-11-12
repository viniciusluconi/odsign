<?php

namespace App\Services\WhatsApp;

use App\Models\ActivityLog;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Models\WhatsappTemplate;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Chat do WhatsApp (Superadmin › WhatsApp › Chat): uma conversa por número, com tudo o que a plataforma enviou
 * (convites, códigos, lembretes, jornadas, respostas) e recebeu, quem atende (IA ou equipe) e os registros de cada
 * troca de atendimento no log de atividades (ActivityLog, alvo WhatsappConversation).
 *
 * - Assumir: a equipe atende e nada automático sai; devolver: a IA (ou as respostas automáticas) volta a atender.
 *   A equipe que ficou HUMAN_IDLE_HOURS sem responder devolve sozinha quando a pessoa escreve de novo. A IA nunca
 *   passa a conversa para a equipe: ela resolve o atendimento do começo ao fim.
 * - Atendimento: abre quando a pessoa escreve, termina encerrado (pela nota de 1 a 5 ou sem resposta, ver
 *   SupportAssistant::followUps) e reabre se ela escrever de novo. Notas, encerramentos e reaberturas ficam no log de
 *   atividades e alimentam os números do Chat (stats).
 * - Mensagem livre só dentro da janela de 24 h da Meta; o envio usa WhatsAppService::sendText pelo número que recebeu
 *   a última mensagem.
 */
class WhatsAppChat
{
    public const HUMAN_IDLE_HOURS = 24;

    /** Registros da conversa no log de atividades (o texto da linha do tempo sai daqui). */
    public const EVENTS = ['whatsapp_takeover', 'whatsapp_handback', 'whatsapp_handoff', 'whatsapp_verified', 'whatsapp_identity_code', 'whatsapp_password_link', 'whatsapp_nudge', 'whatsapp_rating', 'whatsapp_closed', 'whatsapp_reopened'];

    /** @var array<string, WhatsappTemplate|null> */
    protected array $templates = [];

    /** Chave da conversa: o número como a Cloud API usa (celular brasileiro sem o 9), igual para enviadas e recebidas. */
    public static function key(?string $number): string
    {
        return mb_substr(Phone::whatsapp($number), 0, 20);
    }

    public function conversation(string $number): WhatsappConversation
    {
        $key = self::key($number);
        try {
            return WhatsappConversation::firstOrCreate(['wa_id' => $key], ['mode' => 'ai']);
        } catch (QueryException) {
            return WhatsappConversation::where('wa_id', $key)->firstOrFail(); // criada ao mesmo tempo por outro processo
        }
    }

    /** Mensagem enviada entra na conversa do número (chamado ao criar o registro; nunca interrompe o envio). */
    public function track(WhatsappMessage $m): void
    {
        try {
            if ($m->conversation_id || ! $m->to) {
                return;
            }
            $c = $this->conversation($m->to);
            $m->conversation_id = $c->id;
            $m->saveQuietly();
            $user = $m->user_id ? $m->user : null;
            $c->fill(array_filter([
                'phone' => $c->phone ?: $m->to,
                'name' => $c->name ?: ($m->recipient?->name ?: $user?->name),
                'user_id' => $c->user_id ?: ($user && ! $user->is_superadmin ? $user->id : null),
                // Conta só de quem usa a plataforma; a de quem enviou um convite fica na própria mensagem.
                'account_id' => $c->account_id ?: ($user && ! $user->is_superadmin ? $user->account_id : null),
            ]) + ['last_message_at' => $m->created_at ?? now(), 'last_direction' => 'out', 'last_preview' => $this->preview($m)])->save();
        } catch (\Throwable $e) {
            Log::warning('Falha ao ligar a mensagem do WhatsApp à conversa', ['message_id' => $m->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Mensagem recebida: conversa do número, nome do perfil, cadastro com o mesmo celular, a janela de 24 h e o
     * atendimento (abre um novo depois de encerrado; a nota pedida pela IA, mesmo depois do encerramento, é registrada
     * e a mensagem fica com a intenção "rating").
     */
    public function received(WhatsappReply $r, ?string $profileName = null, ?User $user = null): WhatsappConversation
    {
        $c = $this->conversation($r->from);
        $r->update(['conversation_id' => $c->id]);
        $rating = $c->rating_requested_at ? self::parseRating($r->text) : null;
        $profileName = trim((string) $profileName);
        $c->fill(array_filter([
            'phone' => $c->phone ?: Phone::fromWaId($r->from),
            'name' => $profileName !== '' ? mb_substr($profileName, 0, 120) : $c->name,
            'user_id' => $c->user_id ?: $user?->id,
            'account_id' => $c->account_id ?: $user?->account_id,
            'phone_number_id' => $r->phone_number_id ?: $c->phone_number_id,
        ]) + ['last_inbound_at' => now(), 'last_message_at' => now(), 'last_direction' => 'in', 'last_preview' => mb_substr($r->display(), 0, 160), 'unread' => min(9999, $c->unread + 1)])->save();

        if ($rating !== null) {
            $r->update(['intent' => 'rating']);
            $this->rate($c, $rating);

            return $c;
        }
        if ($c->closed_at || ! $c->opened_at) {
            $this->open($c);
        }

        // Equipe sem responder há HUMAN_IDLE_HOURS: a pessoa voltou a escrever, a IA volta a atender.
        if ($c->mode === 'human' && $this->lastTeamActivity($c)?->lt(now()->subHours(self::HUMAN_IDLE_HOURS))) {
            $this->handBack($c, null, 'A equipe ficou '.self::HUMAN_IDLE_HOURS.' h sem responder');
        }

        return $c;
    }

    // ---------------------------------------------------------------- quem atende

    public function takeOver(WhatsappConversation $c, User $by): WhatsappConversation
    {
        $c->update(['mode' => 'human', 'assigned_to' => $by->id]);
        ActivityLog::record('whatsapp_takeover', $c);

        return $c;
    }

    public function handBack(WhatsappConversation $c, ?User $by = null, ?string $why = null): WhatsappConversation
    {
        $c->update(['mode' => 'ai', 'assigned_to' => null, 'handoff_reason' => null]);
        ActivityLog::record('whatsapp_handback', $c, $why ? ['motivo' => $why] : []);

        return $c;
    }

    // ---------------------------------------------------------------- atendimento

    /** Novo atendimento (primeira mensagem ou depois de encerrado): sem lembrete nem pedido de nota. */
    protected function open(WhatsappConversation $c): void
    {
        $closed = $c->closed_at;
        $c->update(['opened_at' => now(), 'nudged_at' => null, 'rating_requested_at' => null, 'closed_at' => null]);
        if ($closed) {
            ActivityLog::record('whatsapp_reopened', $c, ['horas' => (int) floor($closed->diffInMinutes(now()) / 60)]);
        }
    }

    /** A IA perguntou se pode encerrar e pediu a nota; o atendimento encerra com a nota (ou sem resposta). */
    public function requestRating(WhatsappConversation $c): void
    {
        $c->update(['rating_requested_at' => now()]);
    }

    public function rate(WhatsappConversation $c, int $rating, ?string $comment = null): void
    {
        $rating = max(1, min(5, $rating));
        $c->update(['rating' => $rating, 'rating_requested_at' => null]);
        ActivityLog::record('whatsapp_rating', $c, array_filter(['nota' => $rating, 'comentario' => $comment ? mb_substr(trim($comment), 0, 300) : null]));
        $this->close($c, 'nota');
    }

    /** Encerra o atendimento; "resolvido pela IA" quando ninguém da equipe assumiu durante ele. */
    public function close(WhatsappConversation $c, string $reason): void
    {
        if ($c->closed_at) {
            return;
        }
        $teamJoined = ActivityLog::where('target_type', class_basename($c))->where('target_id', (string) $c->id)->where('action', 'whatsapp_takeover')
            ->where('created_at', '>=', $c->opened_at ?? $c->created_at)->exists();
        $c->update(['closed_at' => now()]);
        ActivityLog::record('whatsapp_closed', $c, ['motivo' => $reason, 'resolvida_pela_ia' => ! $teamJoined]);
    }

    /** Nota de 1 a 5 escrita pela pessoa: "5", "nota 4", "4/5", "5 estrelas" ou só as estrelas (⭐⭐⭐). */
    public static function parseRating(?string $text): ?int
    {
        $t = trim((string) $text);
        $stars = preg_match_all('/[⭐★]/u', $t);
        if ($stars >= 1 && $stars <= 5 && trim((string) preg_replace('/[⭐★\x{FE0F}\s]+/u', '', $t)) === '') {
            return $stars;
        }
        $t = trim((string) preg_replace('/[!.,]+$/', '', mb_strtolower(Str::ascii($t))));

        return preg_match('/^(nota\s*)?([1-5])(\s*(\/|de)\s*5)?(\s*estrelas?)?$/', $t, $m) ? (int) $m[2] : null;
    }

    /**
     * Números do Chat nos últimos $days dias: atendimentos encerrados, resolvidos pela IA, notas (média e 4 ou 5) e
     * pessoas que voltaram até 24 h depois do encerramento.
     *
     * @return array{closed: int, resolved_by_ai: int, ratings: int, rating_avg: float|null, rating_good: int, reopened_24h: int}
     */
    public function stats(int $days = 30): array
    {
        $events = ActivityLog::where('target_type', 'WhatsappConversation')->whereIn('action', ['whatsapp_closed', 'whatsapp_rating', 'whatsapp_reopened'])
            ->where('created_at', '>=', now()->subDays($days))->get(['action', 'changes']);
        $closed = $events->where('action', 'whatsapp_closed');
        $ratings = $events->where('action', 'whatsapp_rating')->map(fn (ActivityLog $e) => (int) ($e->changes['nota'] ?? 0))->filter();

        return [
            'closed' => $closed->count(),
            'resolved_by_ai' => $closed->filter(fn (ActivityLog $e) => ! empty($e->changes['resolvida_pela_ia']))->count(),
            'ratings' => $ratings->count(),
            'rating_avg' => $ratings->count() ? round((float) $ratings->avg(), 1) : null,
            'rating_good' => $ratings->filter(fn (int $n) => $n >= 4)->count(),
            'reopened_24h' => $events->where('action', 'whatsapp_reopened')->filter(fn (ActivityLog $e) => (int) ($e->changes['horas'] ?? 99) < 24)->count(),
        ];
    }

    /** Último sinal da equipe na conversa: mensagem enviada, quando alguém assumiu ou quando a IA passou para ela. */
    protected function lastTeamActivity(WhatsappConversation $c): ?Carbon
    {
        $sent = WhatsappMessage::where('conversation_id', $c->id)->where('action', 'chat_reply')->max('created_at');
        $took = ActivityLog::where('target_type', class_basename($c))->where('target_id', (string) $c->id)->whereIn('action', ['whatsapp_takeover', 'whatsapp_handoff'])->max('created_at');

        return collect([$sent, $took])->filter()->map(fn ($d) => Carbon::parse($d))->max();
    }

    // ---------------------------------------------------------------- envio pela equipe

    /**
     * Mensagem da equipe. Com a IA atendendo, quem escreve assume a conversa antes (a IA para de responder).
     * Lança RuntimeException com a mensagem para a tela (janela fechada, WhatsApp desligado, recusa da Meta).
     */
    public function send(WhatsappConversation $c, User $by, string $text): WhatsappMessage
    {
        $text = trim($text);
        if ($text === '') {
            throw new RuntimeException('Escreva a mensagem.');
        }
        if (! $c->windowOpen()) {
            throw new RuntimeException('A janela de 24 h está fechada: a Meta só aceita mensagem livre até 24 h depois da última mensagem da pessoa. Ela precisa escrever de novo.');
        }
        $whatsapp = app(WhatsAppService::class);
        if (! $whatsapp->configured()) {
            throw new RuntimeException('Conecte o WhatsApp em Integrações › WhatsApp.');
        }
        if ($c->mode !== 'human' || (int) $c->assigned_to !== $by->id) {
            $this->takeOver($c, $by);
        }
        $before = (int) WhatsappMessage::max('id');
        $message = $whatsapp->sendText((string) ($c->phone ?: $c->wa_id), $text, $c->phone_number_id, ['user_id' => $c->user_id, 'account_id' => $c->account_id, 'sender_id' => $by->id], 'chat_reply');
        if (! $message) {
            $error = WhatsappMessage::where('id', '>', $before)->where('conversation_id', $c->id)->where('action', 'chat_reply')->latest('id')->value('error');

            throw new RuntimeException($error ?: 'A Meta não aceitou a mensagem. Tente de novo.');
        }

        return $message;
    }

    // ---------------------------------------------------------------- lista e conversa (telas)

    /** Filtros da lista: conversas (alguém escreveu), aguardando a equipe, comigo, com a IA, não lidas, com falha, todas. */
    public const VIEWS = ['conversations', 'waiting', 'mine', 'ai', 'unread', 'failed', 'all'];

    /** @return array{conversations: list<array<string, mixed>>, more: bool, counts: array<string, int>} */
    public function listing(User $me, string $view = 'conversations', string $search = '', int $limit = 40): array
    {
        $q = WhatsappConversation::with(['user:id,name,avatar_path', 'account:id,name', 'assignee:id,name']);
        match (in_array($view, self::VIEWS, true) ? $view : 'conversations') {
            'all' => null,
            'waiting' => $q->where('mode', 'human')->whereNull('assigned_to'),
            'mine' => $q->where('assigned_to', $me->id),
            'ai' => $q->where('mode', 'ai')->whereNotNull('last_inbound_at'),
            'unread' => $q->where('unread', '>', 0),
            'failed' => $q->whereHas('messages', fn ($m) => $m->where('status', 'failed')),
            default => $q->whereNotNull('last_inbound_at'),
        };
        if (($search = trim($search)) !== '') {
            $digits = (string) preg_replace('/\D+/', '', $search);
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%")->orWhere('wa_id', 'like', "%{$digits}%"))
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhereHas('account', fn ($a) => $a->where('name', 'like', $like)));
        }
        $rows = $q->orderByDesc('last_message_at')->orderByDesc('id')->limit($limit + 1)->get();

        return ['conversations' => $rows->take($limit)->map(fn (WhatsappConversation $c) => $this->row($c))->values()->all(), 'more' => $rows->count() > $limit, 'counts' => $this->counts($me)];
    }

    /** @return array<string, int> */
    public function counts(User $me): array
    {
        return [
            'waiting' => WhatsappConversation::where('mode', 'human')->whereNull('assigned_to')->count(),
            'mine' => WhatsappConversation::where('assigned_to', $me->id)->count(),
            'unread' => WhatsappConversation::where('unread', '>', 0)->count(),
        ];
    }

    /** @return array<string, mixed> linha da lista de conversas */
    public function row(WhatsappConversation $c): array
    {
        return [
            'id' => $c->id,
            'title' => $c->title(),
            'phone' => Phone::format($c->phone ?: $c->wa_id),
            'avatar_url' => $c->user?->avatarUrl(),
            'preview' => $c->last_preview,
            'direction' => $c->last_direction,
            'last_message_at' => $c->last_message_at?->toIso8601String(),
            'unread' => $c->unread,
            'mode' => $c->mode,
            'assignee' => $c->assignee ? ['id' => $c->assignee->id, 'name' => $c->assignee->name] : null,
            'window_open' => $c->windowOpen(),
            'verified' => $c->verified_user_id && $c->verified_at?->gt(now()->subHours(WhatsappConversation::VERIFIED_HOURS)),
            'account' => $c->account?->name,
            'has_inbound' => (bool) $c->last_inbound_at,
            'rating' => $c->rating,
            'closed' => (bool) $c->closed_at,
        ];
    }

    /** @return array<string, mixed> cabeçalho da conversa aberta: cadastro, conta, identidade, janela e número */
    public function detail(WhatsappConversation $c): array
    {
        $c->loadMissing(['user', 'account.plan', 'assignee:id,name', 'verifiedUser']);
        $verified = $c->verified();
        $number = collect(app(WhatsAppService::class)->snapshot()['numbers'] ?? [])->first(fn ($n) => $c->phone_number_id && (string) ($n['id'] ?? '') === (string) $c->phone_number_id);

        return $this->row($c) + [
            'name' => $c->name,
            'user' => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name, 'email' => $c->user->email, 'phone_verified' => (bool) $c->user->phone_verified_at, 'superadmin' => (bool) $c->user->is_superadmin] : null,
            'account_info' => $c->account ? ['id' => $c->account->id, 'name' => $c->account->name, 'plan' => $c->account->plan?->name, 'status' => $c->account->status] : null,
            'verified_user' => $verified ? ['id' => $verified->id, 'name' => $verified->name, 'email' => $verified->email, 'at' => $c->verified_at?->toIso8601String()] : null,
            'window_ends_at' => $c->windowEndsAt()?->toIso8601String(),
            'handoff_reason' => $c->mode === 'human' ? $c->handoff_reason : null,
            'opened_at' => $c->opened_at?->toIso8601String(),
            'closed_at' => $c->closed_at?->toIso8601String(),
            'awaiting_rating' => (bool) $c->rating_requested_at,
            'number' => $number['display_phone_number'] ?? null,
        ];
    }

    // ---------------------------------------------------------------- linha do tempo

    /**
     * Itens da conversa em ordem (mensagens enviadas, recebidas e registros de atendimento), os últimos $limit antes de
     * $before. Cada item: kind (in|out|event), at, text e os detalhes de cada tipo.
     *
     * @return array{items: list<array<string, mixed>>, has_more: bool}
     */
    public function items(WhatsappConversation $c, ?Carbon $before = null, int $limit = 60): array
    {
        $scope = fn (Builder $q, string $column = 'created_at') => $before ? $q->where($column, '<', $before) : $q;
        $out = $scope(WhatsappMessage::with(['sender:id,name', 'account:id,name'])->where('conversation_id', $c->id))->latest('created_at')->latest('id')->limit($limit + 1)->get();
        $in = $scope(WhatsappReply::where('conversation_id', $c->id))->latest('created_at')->latest('id')->limit($limit + 1)->get();
        $events = $scope(ActivityLog::with('user:id,name')->where('target_type', class_basename($c))->where('target_id', (string) $c->id)->whereIn('action', self::EVENTS))->latest('created_at')->latest('id')->limit($limit + 1)->get();

        $items = $out->map(fn (WhatsappMessage $m) => $this->outItem($m))
            ->concat($in->map(fn (WhatsappReply $r) => $this->inItem($r)))
            ->concat($events->map(fn (ActivityLog $l) => $this->eventItem($l)))
            ->sortBy([['at', 'asc'], ['order', 'asc'], ['seq', 'asc']])->values();
        $more = $items->count() > $limit;

        return ['items' => $items->slice(-$limit)->map(fn ($i) => array_diff_key($i, ['order' => true, 'seq' => true]))->values()->all(), 'has_more' => $more];
    }

    /** @return array<string, mixed> */
    protected function outItem(WhatsappMessage $m): array
    {
        $source = match ($m->action) {
            'chat_ai' => 'ai',
            'chat_reply' => 'team',
            'relationship_reply' => 'auto',
            default => 'template',
        };
        $template = $m->template_name ? $this->template($m->template_name, (string) $m->language) : null;

        return [
            'key' => 'out-'.$m->id,
            'kind' => 'out',
            'at' => $m->created_at?->toIso8601String(),
            'order' => 1, // no mesmo segundo: recebida, enviada, registro (e a ordem de criação)
            'seq' => $m->id,
            'text' => $m->body,
            'source' => $source,
            'label' => match ($source) {
                'ai' => 'IA',
                'team' => $m->sender?->name ?? 'Equipe',
                default => WhatsAppActions::label($m->action),
            },
            'template' => $m->template_name,
            'account' => $source === 'template' ? $m->account?->name : null,
            // Mesma regra de WhatsappMessage::countingQuota: falhas e não enviadas não contam.
            'counts_quota' => $m->counts_quota && $m->account_id && ! in_array($m->status, ['failed', 'skipped'], true),
            'buttons' => $template ? array_values(array_filter(array_column(TemplateSchema::preview($template)['buttons'], 'text'))) : [],
            'status' => $m->status,
            'status_label' => WhatsappMessage::STATUS_LABELS[$m->status] ?? $m->status,
            'error' => $m->error,
        ];
    }

    /** @return array<string, mixed> */
    protected function inItem(WhatsappReply $r): array
    {
        return [
            'key' => 'in-'.$r->id,
            'kind' => 'in',
            'at' => $r->created_at?->toIso8601String(),
            'order' => 0,
            'seq' => $r->id,
            'id' => $r->id,
            'text' => $r->text,
            'type' => $r->type,
            'type_label' => WhatsappReply::TYPE_LABELS[$r->type] ?? null,
            'intent' => in_array($r->intent, ['optout', 'help', 'positive', 'neutral', 'negative', 'rating'], true) ? (WhatsappReply::INTENT_LABELS[$r->intent] ?? null) : null,
        ];
    }

    /** @return array<string, mixed> */
    protected function eventItem(ActivityLog $l): array
    {
        $who = $l->user?->name;
        $why = $l->changes['motivo'] ?? null;
        $detail = $l->changes['detalhe'] ?? null;

        return [
            'key' => 'ev-'.$l->id,
            'kind' => 'event',
            'at' => $l->created_at?->toIso8601String(),
            'order' => 2,
            'seq' => $l->id,
            'action' => $l->action,
            'text' => match ($l->action) {
                'whatsapp_takeover' => ($who ?? 'A equipe').' assumiu a conversa',
                'whatsapp_handback' => ($who ? "{$who} devolveu a conversa para a IA" : 'A conversa voltou para a IA').($why ? " ({$why})" : ''),
                'whatsapp_handoff' => 'A IA passou a conversa para a equipe'.($why ? ": {$why}" : ''),
                'whatsapp_verified' => 'Identidade confirmada pelo código no e-mail'.($detail ? ": {$detail}" : ''),
                'whatsapp_identity_code' => 'Código de confirmação de identidade enviado por e-mail'.($detail ? " ({$detail})" : ''),
                'whatsapp_password_link' => 'Link para criar nova senha pedido'.($detail ? " ({$detail})" : ''),
                'whatsapp_nudge' => 'A IA perguntou se ficou alguma dúvida (a pessoa não respondia)',
                'whatsapp_rating' => 'Nota do atendimento: '.($l->changes['nota'] ?? '?').' de 5'.(! empty($l->changes['comentario']) ? ' · “'.$l->changes['comentario'].'”' : ''),
                'whatsapp_closed' => 'Atendimento encerrado'.match ($l->changes['motivo'] ?? null) {
                    'nota' => '',
                    'sem resposta' => ' (sem resposta da pessoa)',
                    default => '',
                },
                'whatsapp_reopened' => 'Novo atendimento',
                default => $l->description ?? $l->action,
            },
        ];
    }

    protected function template(string $name, string $language): ?WhatsappTemplate
    {
        return $this->templates["{$name}|{$language}"] ??= WhatsappTemplate::where('name', $name)->where('language', $language)->first();
    }

    /** Resumo de uma mensagem enviada para a lista de conversas. */
    public function preview(WhatsappMessage $m): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', str_replace('*', '', (string) $m->body)));

        return mb_substr($text !== '' ? $text : WhatsAppActions::label($m->action), 0, 160);
    }
}
