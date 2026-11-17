<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\SupportConversation;
use App\Models\User;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\SuperadminModules;
use App\Support\TaxId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Busca global do cabeçalho do Superadmin (Ctrl/⌘+K) e os seletores com busca no servidor (conta, pessoa). Cada grupo só
 * para quem tem o módulo dele: Clientes e Envelopes (Contas), Usuários (Usuários), Cobranças (Cobranças) e Conversas
 * (Atendimento). CPF, CNPJ e celular comparados só pelos caracteres que contam (accounts.document_digits, users.phone).
 */
class SearchController extends Controller
{
    public const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $s = self::term($request);
        $me = $request->user();
        $out = ['accounts' => [], 'users' => [], 'payments' => [], 'envelopes' => [], 'conversations' => []];
        if (mb_strlen($s) < 2) {
            return response()->json($out);
        }
        if (feature('superadmin.accounts', $me)) {
            $out['accounts'] = self::accountQuery($s)->with('plan:id,name')->orderBy('name')->limit(self::LIMIT)->get()->map(fn (Account $a) => [
                'id' => $a->id, 'title' => $a->name,
                'subtitle' => implode(' · ', array_filter([$a->email, $a->document ? TaxId::format($a->document) : null, $a->plan?->name, $a->trashed() ? 'na lixeira' : ($a->status === 'suspended' ? 'suspensa' : null)])),
                'url' => route('superadmin.accounts.show', $a->id),
            ]);
            $out['envelopes'] = self::envelopes($s);
        }
        if (feature('superadmin.users', $me)) {
            $out['users'] = self::userQuery($s)->where('is_superadmin', false)->with('account:id,name')->orderBy('name')->limit(self::LIMIT)->get()->map(fn (User $u) => [
                'id' => $u->id, 'title' => $u->name,
                'subtitle' => implode(' · ', array_filter([$u->email, $u->phone ? Phone::format($u->phone) : null, $u->account?->name])),
                'url' => route('superadmin.users.show', $u->id),
            ]);
        }
        if (feature('superadmin.billing', $me) && mb_strlen($s) >= 4) {
            $like = '%'.self::escape($s).'%';
            $out['payments'] = Payment::with('account:id,name')->where('asaas_payment_id', 'like', $like)->latest('due_date')->limit(self::LIMIT)->get()->map(fn (Payment $p) => [
                'id' => $p->id, 'title' => 'R$ '.number_format((float) $p->value, 2, ',', '.').' · '.($p->account?->name ?? 'sem conta'),
                'subtitle' => implode(' · ', array_filter([$p->asaas_payment_id, 'vence '.Dates::date($p->due_date?->toDateString()), Payment::STATUS_LABELS[$p->status] ?? $p->status])),
                'url' => route('superadmin.billing.index', ['q' => $p->asaas_payment_id]),
            ]);
        }
        if (SuperadminModules::canSupport($me)) {
            $out['conversations'] = self::conversations($s);
        }

        return response()->json($out);
    }

    /** Seletor de conta (Cobranças, Usuários, Log): nome, e-mail de cobrança ou CPF/CNPJ. */
    public function accounts(Request $request): JsonResponse
    {
        abort_unless(SuperadminModules::any($request->user(), 'accounts', 'users', 'billing'), 403);
        $s = self::term($request);
        if (mb_strlen($s) < 2) {
            return response()->json([]);
        }

        return response()->json(self::accountQuery($s)->orderBy('name')->limit(10)->get(['id', 'name', 'email', 'document'])->map(fn (Account $a) => [
            'id' => $a->id, 'name' => $a->name, 'detail' => implode(' · ', array_filter([$a->email, $a->document ? TaxId::format($a->document) : null])) ?: null,
        ]));
    }

    /** Filtro Pessoa do Log de atividades: qualquer pessoa (a equipe primeiro), por nome, e-mail ou celular. */
    public function people(Request $request): JsonResponse
    {
        $s = self::term($request);
        if (mb_strlen($s) < 2) {
            return response()->json([]);
        }

        return response()->json(self::userQuery($s)->withTrashed()->with('account:id,name')->orderByDesc('is_superadmin')->orderBy('name')->limit(10)->get()->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->name, 'detail' => implode(' · ', array_filter([$u->email, $u->is_superadmin ? 'Equipe' : $u->account?->name])),
        ]));
    }

    protected static function term(Request $request): string
    {
        return mb_substr(trim((string) $request->input('q')), 0, 100);
    }

    /**
     * Texto para LIKE: sem o "%" digitado (ele casaria com tudo). O "_" fica (casa com qualquer caractere, inclusive ele
     * mesmo): escapar com barra não vale no SQLite dos testes, que não tem caractere de escape por padrão.
     */
    public static function escape(string $s): string
    {
        return str_replace('%', '', $s);
    }

    /**
     * Contas por nome, e-mail de cobrança ou CPF/CNPJ (só os caracteres que contam, com ao menos 3 e um número). Com
     * $people, também pelo nome, e-mail e celular das pessoas da conta (a busca da lista de Clientes).
     */
    public static function accountQuery(string $s, bool $people = false, ?Builder $q = null): Builder
    {
        $like = '%'.self::escape($s).'%';
        $doc = TaxId::normalize($s);
        $digits = (string) preg_replace('/\D+/', '', $s);
        $q ??= Account::query();

        return $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
            ->when(strlen($doc) >= 3 && $digits !== '', fn ($w) => $w->orWhere('document_digits', 'like', '%'.$doc.'%'))
            ->when($people, fn ($w) => $w->orWhereHas('users', fn ($u) => $u->where('email', 'like', $like)->orWhere('name', 'like', $like)
                ->when(strlen($digits) >= 4, fn ($u) => $u->orWhere('phone', 'like', '%'.$digits.'%')))));
    }

    /** Pessoas por nome, e-mail ou celular (só os dígitos, com ao menos 4). */
    public static function userQuery(string $s, ?Builder $q = null): Builder
    {
        $like = '%'.self::escape($s).'%';
        $digits = (string) preg_replace('/\D+/', '', $s);
        $q ??= User::query();

        return $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)
            ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%')));
    }

    /** Envelope pelo ID (o UUID inteiro ou o começo, com 8 ou mais caracteres): leva à conta. @return list<array<string, mixed>> */
    protected static function envelopes(string $s): array
    {
        $id = strtolower($s);
        if (! preg_match('/^[0-9a-f-]{8,36}$/', $id)) {
            return [];
        }

        // Sem os escopos globais: todas as contas e também os excluídos.
        return Envelope::withoutGlobalScopes()->with('account:id,name')->where('id', 'like', self::escape($id).'%')->limit(self::LIMIT)->get(['id', 'account_id', 'status', 'sent_at', 'is_template'])
            ->map(fn (Envelope $e) => [
                'id' => $e->id, 'title' => 'Envelope '.substr($e->id, 0, 8).($e->is_template ? ' (modelo)' : ''),
                'subtitle' => implode(' · ', array_filter([$e->account?->name, $e->statusLabel(), $e->sent_at ? 'enviado em '.Dates::date($e->sent_at->toDateString()) : null])),
                'url' => route('superadmin.accounts.show', $e->account_id),
            ])->all();
    }

    /** Conversas do Atendimento por nome (do perfil, do contato ou da pessoa) ou número. @return list<array<string, mixed>> */
    protected static function conversations(string $s): array
    {
        $like = '%'.self::escape($s).'%';
        $digits = (string) preg_replace('/\D+/', '', $s);

        return SupportConversation::with(['user:id,name,email', 'contact:id,name,email,phone'])->whereNotNull('last_message_at')
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('contact_name', 'like', $like)
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.$digits.'%')->orWhere('wa_id', 'like', '%'.$digits.'%'))
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orWhereHas('contact', fn ($k) => $k->where('name', 'like', $like)->when(strlen($digits) >= 4, fn ($k) => $k->orWhere('phone', 'like', '%'.$digits.'%'))))
            ->orderByDesc('last_message_at')->limit(self::LIMIT)->get()
            ->map(fn (SupportConversation $c) => [
                'id' => $c->id, 'title' => $c->title(),
                'subtitle' => implode(' · ', array_filter([$c->numberLabel(), ['whatsapp' => 'WhatsApp', 'app' => 'Chat do app', 'site' => 'Chat do site'][$c->channel] ?? null])),
                'url' => route('superadmin.support.index', ['conversa' => $c->id]),
            ])->all();
    }
}
