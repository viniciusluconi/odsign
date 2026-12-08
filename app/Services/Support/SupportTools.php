<?php

namespace App\Services\Support;

use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Payment;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\PlanCatalog;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Proofs\ProofManager;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Ferramentas do atendimento no Chatwoot (servidor MCP, docs/integracoes/mcp-atendimento.md). Toda ferramenta recebe o
 * e-mail que a pessoa confirmou por código na conversa e age como ela: só o que ela vê e pode fazer no app, na conta dela.
 *
 * Fora de propósito: excluir, anular, corrigir, plano, cobrança, cupom, senha, e-mail de login, celular, link de assinatura,
 * documentos, fotos e códigos. Superadmin e quem usa a verificação em duas etapas também ficam fora: o código por e-mail
 * não pode valer mais que o segundo fator.
 */
class SupportTools
{
    /** Ferramentas com dados de envelopes (Dados do Cliente no Acordo): só a partir da data do aviso aos clientes. */
    public const ENVELOPE_TOOLS = ['buscar_envelopes', 'ver_envelope', 'reenviar_convite', 'reprocessar_prova'];

    /** Intervalo mínimo entre dois reenvios do mesmo envelope, em segundos: cada um troca o link e pode gastar cota. */
    public const RESEND_COOLDOWN = 600;

    protected const STATUSES = ['rascunho' => ['created'], 'em_curso' => ['sent', 'delivered'], 'concluido' => ['completed'], 'recusado' => ['declined'], 'anulado' => ['voided'], 'expirado' => ['expired'], 'correcao' => ['correct']];

    /** @return list<array<string, mixed>> */
    public static function definitions(): array
    {
        $text = fn (string $description, array $more = []) => ['type' => 'string', 'description' => $description] + $more;
        $tool = fn (string $name, string $description, bool $readOnly, array $properties = [], array $required = []) => [
            'name' => $name,
            'description' => $description,
            'inputSchema' => ['type' => 'object', 'properties' => ['email' => $text('E-mail que a pessoa confirmou por código nesta conversa.')] + $properties, 'required' => ['email', ...$required]],
            'annotations' => ['readOnlyHint' => $readOnly, 'destructiveHint' => false, 'openWorldHint' => false],
        ];
        $envelope = ['envelope_id' => $text('Id do envelope, devolvido por buscar_envelopes.')];

        return [
            $tool('resumo_da_conta', 'Dados da pessoa e da conta dela no ODSign: perfil, plano, situação, uso do mês contra os limites, últimas cobranças (só para administrador) e funcionalidades fora do plano. Use em dúvidas sobre limite, plano, cobrança, bloqueio ou opção que não aparece.', true),
            $tool('buscar_envelopes', 'Lista até 10 envelopes que a pessoa vê no app, dos mais recentes para os mais antigos, com id, assunto, situação, prazo e quem falta assinar.', true, [
                'busca' => $text('Trecho do assunto ou do nome ou e-mail de um destinatário (opcional).'),
                'situacao' => $text('Filtra pela situação (opcional).', ['enum' => array_keys(self::STATUSES)]),
            ]),
            $tool('ver_envelope', 'Diagnóstico de um envelope: situação, prazo, cada destinatário (forma de envio, autenticação, quando recebeu, viu e assinou), entrega por WhatsApp e SMS com o erro, o que impede o envio de um rascunho, provas e os últimos eventos. Use antes de qualquer ação.', true, $envelope, ['envelope_id']),
            $tool('reenviar_convite', 'Reenvia o convite a quem falta assinar na vez atual. O link anterior deixa de valer e o envio pode contar na cota de WhatsApp ou SMS. Só para quem enviou o envelope ou administra a conta. Peça a confirmação da pessoa antes.', false, $envelope, ['envelope_id']),
            $tool('reprocessar_prova', 'Manda de novo para a fila o carimbo do tempo ou o selo eletrônico, parado ou com falha, de um envelope concluído. Só para quem enviou o envelope ou administra a conta.', false, $envelope + [
                'tipo' => $text('timestamp: carimbo do tempo; seal: selo eletrônico.', ['enum' => ['timestamp', 'seal']]),
            ], ['envelope_id', 'tipo']),
        ];
    }

    /**
     * Executa a ferramenta como a pessoa do e-mail. O que ela não pode fazer vira SupportToolDenied, com o texto para o
     * atendimento explicar.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function run(string $name, array $input): array
    {
        $user = $this->person($input['email'] ?? null);
        if (in_array($name, self::ENVELOPE_TOOLS, true)) {
            $this->requireEnvelopeAccess($user);
        }
        Auth::setUser($user);
        Tenant::set($user->account_id);
        try {
            return match ($name) {
                'resumo_da_conta' => $this->overview($user),
                'buscar_envelopes' => $this->search($user, $this->string($input, 'busca'), $this->string($input, 'situacao')),
                'ver_envelope' => $this->details($user, $this->find($user, $this->string($input, 'envelope_id'))),
                'reenviar_convite' => $this->resend($user, $this->find($user, $this->string($input, 'envelope_id'))),
                'reprocessar_prova' => $this->retryProof($user, $this->find($user, $this->string($input, 'envelope_id')), $this->string($input, 'tipo')),
            };
        } catch (ValidationException $e) {
            throw new SupportToolDenied((string) collect($e->errors())->flatten()->first());
        } finally {
            Tenant::clear();
            Auth::forgetUser();
        }
    }

    // ---------------------------------------------------------------- quem é a pessoa

    protected function person(mixed $email): User
    {
        $email = is_string($email) ? mb_strtolower(trim($email)) : '';
        $user = $email === '' ? null : User::with('account.plan')->where('email', $email)->first();
        if (! $user || ! $user->account) {
            throw new SupportToolDenied('Não há usuário do ODSign com este e-mail. Quem só recebeu um documento para assinar não tem conta: quem resolve é o remetente.');
        }
        if ($user->is_superadmin || $user->two_factor_confirmed_at) {
            throw new SupportToolDenied('Os dados deste usuário não podem ser consultados pelo chat, por segurança. Oriente pela central de ajuda ou passe para a equipe.');
        }

        return $user;
    }

    protected function requireEnvelopeAccess(User $user): void
    {
        if (! SupportMcp::envelopesAllowed()) {
            throw new SupportToolDenied('A consulta de envelopes pelo chat ainda não está disponível. Oriente a pessoa a ver o envelope no app.');
        }
        if (! $user->isActive()) {
            throw new SupportToolDenied('O acesso desta pessoa ou da conta está suspenso. Consulte resumo_da_conta para ver o motivo.');
        }
    }

    // ---------------------------------------------------------------- leitura

    /** @return array<string, mixed> */
    protected function overview(User $user): array
    {
        $account = $user->account;
        $usage = app(AccountUsage::class);
        $status = $usage->status($account);
        $labels = ['envelopes' => 'envelopes_enviados', 'users' => 'usuarios', 'whatsapp' => 'whatsapp', 'sms' => 'sms'];

        return [
            'usuario' => [
                'nome' => $user->name,
                'perfil' => User::ROLES[$user->role] ?? $user->role,
                'situacao' => $user->status === 'active' ? 'ativo' : 'bloqueado',
                'pode_enviar' => $user->canSend(),
                'celular_confirmado' => (bool) $user->phone_verified_at,
            ],
            'conta' => [
                'nome' => $account->name,
                'plano' => $account->plan?->name ?? 'sem plano',
                'situacao' => $status['status_label'],
                'valido_ate' => $status['until'] ? Dates::date($status['until']) : null,
                'uso_do_mes' => collect($usage->usage($account))->mapWithKeys(fn (array $u, string $key) => [$labels[$key] => $u['limit'] === null ? "{$u['used']} (ilimitado)" : "{$u['used']} de {$u['limit']}"])->all(),
                'ultimas_cobrancas' => $user->isAdmin() ? $account->payments()->latest('due_date')->limit(3)->get()
                    ->map(fn (Payment $p) => PlanCatalog::money((float) $p->value).', vencimento '.Dates::date($p->due_date?->toDateString()).', '.(Payment::STATUS_LABELS[$p->status] ?? $p->status))->all() : 'só o administrador da conta vê',
            ],
            'funcionalidades_fora_do_plano' => array_keys(array_filter(app(FeatureManager::class)->all($user), fn ($on) => ! $on)),
            'onde_ver_no_app' => route('settings.plan'),
        ];
    }

    /** @return array<string, mixed> */
    protected function search(User $user, string $search, string $status): array
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $list = $this->visible($user)->with('recipients')
            ->when(isset(self::STATUSES[$status]), fn (Builder $q) => $q->whereIn('status', self::STATUSES[$status]))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereLike('subject', $like)
                ->orWhereHas('recipients', fn (Builder $r) => $r->where(fn (Builder $p) => $p->whereLike('name', $like)->orWhereLike('email', $like)))))
            ->latest('updated_at')->limit(10)->get();

        return ['envelopes' => $list->map(fn (Envelope $e) => [
            'id' => $e->id,
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'enviado_em' => Dates::dateTime($e->sent_at),
            'prazo' => Dates::date($e->expires_at),
            'falta_assinar' => $e->isInProgress() ? $e->recipients->filter(fn (Recipient $r) => $this->pending($e, $r))->pluck('name')->values()->all() : [],
            'link_no_app' => route('envelopes.show', $e->id),
        ])->all()];
    }

    /** @return array<string, mixed> */
    protected function details(User $user, Envelope $e): array
    {
        $e->load(['recipients', 'sender', 'proofs']);
        $ids = $e->recipients->pluck('id');
        $whatsapp = WhatsappMessage::whereIn('recipient_id', $ids)->latest('id')->get()->groupBy('recipient_id');
        $sms = SmsMessage::whereIn('recipient_id', $ids)->latest('id')->get()->groupBy('recipient_id');
        $delivery = fn (WhatsappMessage|SmsMessage $m) => ($m::STATUS_LABELS[$m->status] ?? $m->status).' em '.Dates::dateTime($m->created_at).($m->error ? ' ('.mb_substr($m->error, 0, 160).')' : '');

        return [
            'id' => $e->id,
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'remetente' => $e->sender?->name,
            'a_pessoa_gerencia' => $this->manages($user, $e),
            'enviado_em' => Dates::dateTime($e->sent_at),
            'prazo' => Dates::dateTime($e->expires_at),
            'concluido_em' => Dates::dateTime($e->completed_at),
            'motivo_da_anulacao' => $e->void_reason,
            'impede_o_envio' => $e->isDraft() && $this->manages($user, $e) ? array_values(app(EnvelopeService::class)->sendErrors($e)) : [],
            'destinatarios' => $e->recipients->map(fn (Recipient $r) => [
                'nome' => $r->name,
                'email' => $r->email,
                'celular' => $r->phone ? Phone::mask($r->phone) : null,
                'papel' => Recipient::TYPES[$r->type] ?? $r->type,
                'situacao' => Recipient::STATUS_LABELS[$r->status] ?? $r->status,
                'na_vez_de_assinar' => $e->isInProgress() && $this->pending($e, $r),
                'forma_de_envio' => $r->channelLabel(),
                'autenticacao' => $r->authLabel(),
                'convite_enviado_em' => Dates::dateTime($r->sent_at),
                'visualizou_em' => Dates::dateTime($r->delivered_at),
                'assinou_em' => Dates::dateTime($r->signed_at),
                'motivo_da_recusa' => $r->decline_reason,
                'entregas_whatsapp' => ($whatsapp[$r->id] ?? collect())->take(3)->map($delivery)->values()->all(),
                'entregas_sms' => ($sms[$r->id] ?? collect())->take(3)->map($delivery)->values()->all(),
            ])->values()->all(),
            'provas' => $e->proofs->map(fn (EnvelopeProof $p) => ['tipo' => $p->kind, 'situacao' => $p->status])->values()->all(),
            'ultimos_eventos' => $e->auditEvents()->reorder()->latest('id')->limit(10)->get()->map(fn ($a) => Dates::dateTime($a->created_at).': '.$a->description)->all(),
            'link_no_app' => route('envelopes.show', $e->id),
        ];
    }

    // ---------------------------------------------------------------- ações

    /** @return array<string, mixed> */
    protected function resend(User $user, Envelope $e): array
    {
        $this->mustManage($user, $e);
        $key = 'support-mcp-resend:'.$e->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw new SupportToolDenied('O convite deste envelope acabou de ser reenviado. Espere '.(int) ceil(RateLimiter::availableIn($key) / 60).' min para reenviar de novo.');
        }
        app(EnvelopeService::class)->resend($e);
        RateLimiter::hit($key, self::RESEND_COOLDOWN);
        Log::info('Convite reenviado pelo atendimento.', ['envelope' => $e->id, 'user' => $user->id]);

        return ['ok' => 'Convite reenviado a quem falta assinar na vez atual. Os links anteriores deixaram de valer.'];
    }

    /** @return array<string, mixed> */
    protected function retryProof(User $user, Envelope $e, string $kind): array
    {
        $this->mustManage($user, $e);
        $proof = $e->proofs()->where('kind', $kind)->first() ?? throw new SupportToolDenied('Este envelope não tem essa prova.');
        if (! app(ProofManager::class)->retry($proof)) {
            return ['ok' => 'Esta prova já foi emitida; não há o que refazer.'];
        }
        Log::info('Prova reprocessada pelo atendimento.', ['envelope' => $e->id, 'user' => $user->id, 'kind' => $kind]);

        return ['ok' => 'A prova voltou para a fila e costuma sair em alguns minutos.'];
    }

    // ---------------------------------------------------------------- apoio

    /** @param  array<string, mixed>  $input */
    protected function string(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    }

    protected function visible(User $user): Builder
    {
        return Envelope::where('account_id', $user->account_id)->envelopes()->visibleFor($user);
    }

    protected function find(User $user, string $id): Envelope
    {
        $e = preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $id) ? $this->visible($user)->whereKey($id)->first() : null;

        return $e ?? throw new SupportToolDenied('Envelope não encontrado entre os que esta pessoa vê.');
    }

    protected function pending(Envelope $e, Recipient $r): bool
    {
        return $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order;
    }

    protected function manages(User $user, Envelope $e): bool
    {
        return $user->isAdmin() || $e->sender_id === $user->id;
    }

    protected function mustManage(User $user, Envelope $e): void
    {
        if (! $this->manages($user, $e)) {
            throw new SupportToolDenied('Só quem enviou o envelope ou um administrador da conta pode fazer isso.');
        }
    }
}
