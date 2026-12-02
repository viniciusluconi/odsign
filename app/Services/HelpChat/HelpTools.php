<?php

namespace App\Services\HelpChat;

use App\Models\EmailSuppression;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\HelpConversation;
use App\Models\Payment;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\AuditLogger;
use App\Services\Billing\PlanCatalog;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Help\HelpCenter;
use App\Services\Proofs\ProofManager;
use App\Support\Dates;
use App\Support\EnvelopeQuota;
use App\Support\Phone;
use App\Support\ShortLink;
use Illuminate\Validation\ValidationException;

/**
 * Ferramentas do agente do chat de ajuda (custom tools do Managed Agent, executadas aqui, no servidor do ODSign). Tudo
 * acontece como a própria pessoa da conversa: só o que ela vê e só o que ela pode fazer no app (o remetente ou o
 * administrador da conta gerenciam o envelope), sempre na conta dela e nunca no "acessar como".
 *
 * Fora de propósito (decisão de 02/12/2026): excluir qualquer coisa, anular envelope, mexer em plano, cobrança, cupom,
 * senha, e-mail de login ou celular, e ver documentos, fotos ou códigos. Cada ação fica na trilha do envelope com
 * "pelo assistente de IA" e no Superadmin › Atendimento (actions da mensagem).
 */
class HelpTools
{
    /** Ações feitas nesta resposta (nome e resumo), para o Superadmin. @var list<array{tool: string, summary: string}> */
    public array $actions = [];

    public function __construct(
        protected HelpConversation $conversation,
        protected User $user,
    ) {}

    /**
     * Contrato das ferramentas: o que o agente na plataforma da Anthropic precisa declarar (custom tools) para o app
     * executar. Mudou aqui, atualize o agente no Console (nova versão); o Testar da integração aponta o que falta.
     *
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        $obj = fn (array $props, array $required = []) => ['type' => 'object', 'properties' => $props, 'required' => $required];
        $tool = fn (string $name, string $description, array $schema) => ['type' => 'custom', 'name' => $name, 'description' => $description, 'input_schema' => $schema];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $uuid = fn (string $d) => ['type' => 'string', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];

        return [
            $tool('resumo_da_conta', 'Dados de quem está no chat e da conta: perfil (Administrador, Remetente ou Visualizador), plano, situação da assinatura, uso do mês (envelopes, WhatsApp, SMS, usuários) contra os limites, últimas cobranças e funcionalidades ligadas ou fora do plano. Use no começo de qualquer dúvida sobre limite, plano, cobrança, opção que não aparece ou bloqueio.', $obj(['motivo' => $str('Para que você precisa dos dados (opcional).')])),
            $tool('buscar_envelopes', 'Lista até 10 envelopes que a pessoa vê no app (os mais recentes primeiro), com id, assunto, situação, datas e quem falta. Filtra pelo assunto, nome ou e-mail de destinatário e pela situação.', $obj([
                'busca' => $str('Trecho do assunto, do nome ou do e-mail de um destinatário (opcional).'),
                'situacao' => ['type' => 'string', 'enum' => ['rascunho', 'em_curso', 'concluido', 'recusado', 'anulado', 'expirado', 'correcao'], 'description' => 'Filtra pela situação (opcional).'],
            ])),
            $tool('ver_envelope', 'Diagnóstico completo de um envelope: situação, prazo, cada destinatário (forma de envio, autenticação, situação, quando recebeu, viu e assinou), entrega dos avisos (WhatsApp e SMS com o erro da operadora, e-mail bloqueado por devolução), o que impede o envio de um rascunho, provas (carimbo do tempo e selo) e os últimos eventos da trilha. Use antes de qualquer ação.', $obj(['envelope_id' => $uuid('Id do envelope (de buscar_envelopes).')], ['envelope_id'])),
            $tool('reenviar_convite', 'Reenvia o convite: para uma pessoa (destinatario_id, um lembrete com link novo) ou para todos que faltam na vez atual (sem destinatario_id). O link anterior deixa de valer. Só em envelope em curso, por quem gerencia o envelope. Confirme com a pessoa antes.', $obj([
                'envelope_id' => $uuid('Id do envelope.'),
                'destinatario_id' => $int('Id do destinatário (opcional; sem ele, todos que faltam na vez atual).'),
            ], ['envelope_id'])),
            $tool('link_de_assinatura', 'Gera o link de assinatura de quem falta para a pessoa mandar ela mesma (WhatsApp, e-mail); não troca o link do convite. Fica na trilha. Só para quem gerencia o envelope.', $obj([
                'envelope_id' => $uuid('Id do envelope.'),
                'destinatario_id' => $int('Id do destinatário que falta assinar.'),
            ], ['envelope_id', 'destinatario_id'])),
            $tool('reprocessar_prova', 'Manda de novo para a fila o carimbo do tempo ou o selo eletrônico de um envelope concluído cuja prova falhou ou está parada. Só para quem gerencia o envelope.', $obj([
                'envelope_id' => $uuid('Id do envelope.'),
                'tipo' => ['type' => 'string', 'enum' => ['timestamp', 'seal'], 'description' => 'timestamp: carimbo do tempo; seal: selo eletrônico.'],
            ], ['envelope_id', 'tipo'])),
            $tool('buscar_central', 'Busca artigos na central de ajuda do ODSign. Devolve título, resumo, slug e o endereço para mandar à pessoa como link.', $obj(['consulta' => $str('Palavras da dúvida, em português.')], ['consulta'])),
            $tool('ler_artigo', 'Lê um artigo da central de ajuda em Markdown (pelo slug de buscar_central), para responder com precisão.', $obj(['slug' => $str('Slug do artigo.')], ['slug'])),
            $tool('registrar_problema', 'Registra para a equipe técnica um defeito do ODSign que você confirmou e não conseguiu resolver (erro na tela, algo que não funciona como a central descreve). Não encerra a conversa: diga à pessoa que a equipe vai corrigir.', $obj([
                'titulo' => $str('Resumo curto do defeito.'),
                'descricao' => $str('O que acontece, o que deveria acontecer, onde (tela) e o que você já conferiu, com os ids envolvidos.'),
                'gravidade' => ['type' => 'string', 'enum' => ['baixa', 'media', 'alta'], 'description' => 'alta: impede assinar ou enviar.'],
            ], ['titulo', 'descricao', 'gravidade'])),
            $tool('chamar_equipe', 'Passa a conversa para a equipe humana. Use só quando a pessoa pedir uma pessoa explicitamente, ou para o que está fora do seu alcance (reembolso, contestação de cobrança, exclusão de conta, questão jurídica, suspeita de fraude). Depois disso você não responde mais nesta conversa.', $obj(['motivo' => $str('Por que a equipe precisa assumir, em uma frase.')], ['motivo'])),
        ];
    }

    /** Executa uma ferramenta; erro de uso volta como resultado com "erro" (o agente explica ou tenta outra coisa). @return array<string, mixed> */
    public function run(string $name, array $input): array
    {
        try {
            return match ($name) {
                'resumo_da_conta' => $this->overview(),
                'buscar_envelopes' => $this->envelopes((string) ($input['busca'] ?? ''), $input['situacao'] ?? null),
                'ver_envelope' => $this->envelope($this->find((string) ($input['envelope_id'] ?? ''))),
                'reenviar_convite' => $this->resend($this->find((string) ($input['envelope_id'] ?? '')), isset($input['destinatario_id']) ? (int) $input['destinatario_id'] : null),
                'link_de_assinatura' => $this->shareLink($this->find((string) ($input['envelope_id'] ?? '')), (int) ($input['destinatario_id'] ?? 0)),
                'reprocessar_prova' => $this->retryProof($this->find((string) ($input['envelope_id'] ?? '')), (string) ($input['tipo'] ?? '')),
                'buscar_central' => $this->search((string) ($input['consulta'] ?? '')),
                'ler_artigo' => $this->article((string) ($input['slug'] ?? '')),
                'registrar_problema' => $this->report($input),
                'chamar_equipe' => $this->handoff((string) ($input['motivo'] ?? '')),
                default => ['erro' => 'Ferramenta desconhecida.'],
            };
        } catch (ValidationException $e) {
            return ['erro' => collect($e->errors())->flatten()->first() ?? 'Não foi possível fazer isso.'];
        } catch (HelpToolDenied $e) {
            return ['erro' => $e->getMessage()];
        }
    }

    // ---------------------------------------------------------------- leitura

    protected function overview(): array
    {
        $user = $this->user;
        $account = $user->account;
        $plan = $account?->plan;
        $sub = $account?->subscription;
        $use = fn (int $used, ?int $limit) => $limit === null ? "{$used} (ilimitado)" : "{$used} de {$limit}";
        $features = app(FeatureManager::class)->all($user);

        return [
            'usuario' => [
                'nome' => $user->name,
                'email' => $user->email,
                'perfil' => User::ROLES[$user->role] ?? $user->role,
                'pode_enviar' => $user->canSend(),
                'administrador' => $user->isAdmin(),
                'celular' => $user->phone ? Phone::mask($user->phone).($user->phone_verified_at ? ' (confirmado)' : ' (não confirmado)') : 'não informado',
            ],
            'conta' => $account ? [
                'nome' => $account->name,
                'situacao' => $account->status === 'active' ? 'ativa' : ($account->awaitingPlan() ? 'suspensa até contratar um plano pago (reativa sozinha ao pagar, em Configurações › Plano e cobrança)' : 'suspensa'),
                'plano' => $plan ? $plan->name.($plan->cycle === 'yearly' ? ' (anual)' : '') : 'sem plano',
                'assinatura' => match (true) {
                    $sub?->status === 'trial' => 'Teste grátis até '.Dates::date($sub->trial_ends_at?->toDateString()),
                    (bool) $sub?->canceledButActive() => 'Cancelada; o plano segue até '.Dates::date($sub->ends_at?->toDateString()).', sem renovação',
                    (bool) $sub => (Subscription::STATUS_LABELS[$sub->status] ?? $sub->status).', '.PlanCatalog::money((float) $sub->effectiveValue()).($sub->next_due_date ? ', próximo vencimento '.Dates::date($sub->next_due_date->toDateString()) : ''),
                    $account->free_until && $account->onFreePlan() => 'plano gratuito até '.Dates::date($account->free_until->toDateString()),
                    default => 'sem assinatura paga',
                },
                'uso_do_mes' => [
                    'envelopes_enviados' => $use(EnvelopeQuota::sentThisMonth($account->id), $account->limit('max_envelopes_month')),
                    'whatsapp' => $use(WhatsappMessage::countingQuota($account->id)->count(), $account->limit('max_whatsapp_month')),
                    'sms' => $use(SmsMessage::countingQuota($account->id)->count(), $account->limit('max_sms_month')),
                    'usuarios' => $use($account->users()->count(), $account->limit('max_users')),
                ],
                'ultimas_cobrancas' => $user->isAdmin() ? $account->payments()->latest('due_date')->limit(3)->get()
                    ->map(fn (Payment $p) => PlanCatalog::money((float) $p->value).', vence '.Dates::date($p->due_date?->toDateString()).', '.(Payment::STATUS_LABELS[$p->status] ?? $p->status))->all() : 'só o administrador da conta vê',
            ] : null,
            'funcionalidades_ligadas' => array_keys(array_filter($features)),
            'funcionalidades_fora_do_plano' => array_keys(array_filter($features, fn ($on) => ! $on)),
        ];
    }

    protected function envelopes(string $search, ?string $status): array
    {
        $map = ['rascunho' => ['created'], 'em_curso' => ['sent', 'delivered'], 'concluido' => ['completed'], 'recusado' => ['declined'], 'anulado' => ['voided'], 'expirado' => ['expired'], 'correcao' => ['correct']];
        $search = trim($search);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
        $list = $this->baseQuery()->with('recipients')
            ->when($status && isset($map[$status]), fn ($q) => $q->whereIn('status', $map[$status]))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereLike('subject', $like)
                ->orWhereHas('recipients', fn ($r) => $r->whereLike('name', $like)->orWhereLike('email', $like))))
            ->latest('updated_at')->limit(10)->get();

        if ($list->isEmpty()) {
            return ['resultado' => $search !== '' || $status ? 'Nenhum envelope com esse filtro.' : 'A pessoa ainda não tem envelopes.'];
        }

        return ['envelopes' => $list->map(fn (Envelope $e) => [
            'id' => $e->id,
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'enviado_em' => Dates::dateTime($e->sent_at) ?? 'não enviado',
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo',
            'falta' => $e->isInProgress() ? $e->recipients->filter(fn (Recipient $r) => $r->needsAction() && ! $r->isDone() && $r->routing_order === $e->current_routing_order)->pluck('name')->values()->all() : [],
            'link_no_app' => route('envelopes.show', $e->id),
        ])->values()->all()];
    }

    protected function envelope(Envelope $e): array
    {
        $e->load(['recipients', 'sender', 'proofs']);
        $manage = $this->canManage($e);
        $wa = WhatsappMessage::whereIn('recipient_id', $e->recipients->pluck('id'))->latest('id')->get()->groupBy('recipient_id');
        $sms = SmsMessage::whereIn('recipient_id', $e->recipients->pluck('id'))->latest('id')->get()->groupBy('recipient_id');
        $blocked = EmailSuppression::whereIn('email', $e->recipients->pluck('email')->filter()->map(fn ($m) => mb_strtolower($m)))->get()->keyBy('email');
        $msg = fn ($m) => trim(($m->action ?? '').': '.$m->status.(($m->error ?? $m->status_detail ?? null) ? ' ('.mb_substr((string) ($m->error ?? $m->status_detail), 0, 160).')' : '').' em '.Dates::dateTime($m->created_at));

        return [
            'id' => $e->id,
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'remetente' => $e->sender?->name,
            'voce_gerencia' => $manage,
            'enviado_em' => Dates::dateTime($e->sent_at),
            'prazo' => $e->expires_at ? Dates::dateTime($e->expires_at) : 'sem prazo',
            'concluido_em' => Dates::dateTime($e->completed_at),
            'motivo_da_anulacao' => $e->void_reason,
            'ordem_de_assinatura' => (bool) $e->signing_order_enabled,
            'vez_atual' => $e->current_routing_order,
            'lembretes_automaticos' => $e->reminder_enabled ? "a cada {$e->reminder_frequency_days} dia(s), começando {$e->reminder_delay_days} dia(s) depois do envio" : 'desligados',
            'impede_o_envio' => $e->status === 'created' ? array_values(app(EnvelopeService::class)->sendErrors($e)) : null,
            'destinatarios' => $e->recipients->map(fn (Recipient $r) => [
                'id' => $r->id,
                'nome' => $r->name,
                'email' => $r->email,
                'celular' => $r->phone ? Phone::mask($r->phone) : null,
                'papel' => Recipient::TYPES[$r->type] ?? $r->type,
                'ordem' => $r->routing_order,
                'situacao' => Recipient::STATUS_LABELS[$r->status] ?? $r->status,
                'forma_de_envio' => $r->channelLabel(),
                'autenticacao' => $r->authLabel(),
                'convite_enviado_em' => Dates::dateTime($r->sent_at),
                'visualizou_em' => Dates::dateTime($r->delivered_at),
                'assinou_em' => Dates::dateTime($r->signed_at),
                'recusou' => $r->declined_at ? Dates::dateTime($r->declined_at).($r->decline_reason ? " ({$r->decline_reason})" : '') : null,
                'whatsapp' => ($wa[$r->id] ?? collect())->take(3)->map($msg)->values()->all(),
                'sms' => ($sms[$r->id] ?? collect())->take(3)->map($msg)->values()->all(),
                'email_bloqueado' => ($b = $blocked[mb_strtolower((string) $r->email)] ?? null) && (! $b->suppressed_until || $b->suppressed_until->isFuture())
                    ? "sim: {$b->reason}".($b->detail ? " ({$b->detail})" : '').' — o endereço devolveu e-mails; peça um e-mail correto e use a correção do envelope' : 'não',
            ])->values()->all(),
            'provas' => $e->proofs->map(fn (EnvelopeProof $p) => [
                'tipo' => $p->kind === 'timestamp' ? 'carimbo do tempo' : 'selo eletrônico',
                'situacao' => $p->status,
                'tentativas' => $p->attempts,
                'erro' => $p->status === 'issued' ? null : $p->last_error,
            ])->values()->all(),
            'trilha_recente' => $e->auditEvents()->latest('id')->limit(15)->get()->map(fn ($a) => Dates::dateTime($a->created_at).' — '.$a->description)->all(),
            'link_no_app' => route('envelopes.show', $e->id),
        ];
    }

    protected function search(string $q): array
    {
        $docs = app(HelpCenter::class);
        if (trim($q) === '' || ! $docs->available()) {
            return ['resultado' => 'A central de ajuda não está disponível agora.', 'central' => HelpCenter::url()];
        }
        $list = $docs->search($q, 6);

        return $list ? ['artigos' => array_map(fn (array $a) => ['titulo' => $a['title'], 'slug' => $a['slug'], 'resumo' => $a['description'] ?? '', 'url' => $a['url']], $list)]
            : ['resultado' => 'Nenhum artigo encontrado; tente outras palavras.', 'central' => HelpCenter::url()];
    }

    protected function article(string $slug): array
    {
        $a = app(HelpCenter::class)->markdown($slug);

        return $a ? ['titulo' => $a['title'], 'url' => $a['url'], 'markdown' => mb_substr($a['markdown'], 0, 15000)] : ['erro' => 'Artigo não encontrado.'];
    }

    // ---------------------------------------------------------------- ações

    protected function resend(Envelope $e, ?int $recipientId): array
    {
        $this->mustManage($e);
        $service = app(EnvelopeService::class);
        if ($recipientId) {
            $r = $e->recipients()->whereKey($recipientId)->first() ?? throw new HelpToolDenied('Destinatário não encontrado neste envelope.');
            $service->remind($e, $r);
            $this->did('reenviar_convite', "Lembrete a {$r->name} no envelope #{$e->id}");

            return ['ok' => "Lembrete enviado a {$r->name} pela forma de envio dela ({$r->channelLabel()}). O link anterior deixou de valer."];
        }
        $service->resend($e);
        $this->did('reenviar_convite', "Convites reenviados no envelope #{$e->id}");

        return ['ok' => 'Convites reenviados a quem falta assinar na vez atual. Os links anteriores deixaram de valer.'];
    }

    protected function shareLink(Envelope $e, int $recipientId): array
    {
        $this->mustManage($e);
        $r = $e->recipients()->whereKey($recipientId)->first() ?? throw new HelpToolDenied('Destinatário não encontrado neste envelope.');
        if (! in_array($e->status, ['sent', 'delivered'], true) || ! $r->needsAction() || $r->isDone() || ! in_array($r->status, ['sent', 'delivered'], true)) {
            return ['erro' => 'O link só existe para quem está aguardando para assinar.'];
        }
        $url = ShortLink::signing($r->shareToken());
        app(AuditLogger::class)->log($e, 'link_shared', "{$this->user->name} pediu ao assistente de IA o link de assinatura de {$r->name}", $r, ['via' => 'help_chat']);
        $this->did('link_de_assinatura', "Link de {$r->name} no envelope #{$e->id}");

        return ['link' => $url, 'observacao' => 'Mande à pessoa como link; vale até o prazo do envelope e não troca o link do convite.'];
    }

    protected function retryProof(Envelope $e, string $kind): array
    {
        $this->mustManage($e);
        if (! in_array($kind, ['timestamp', 'seal'], true)) {
            return ['erro' => 'Tipo de prova inválido.'];
        }
        $proof = $e->proofs()->where('kind', $kind)->first();
        if (! $proof) {
            return ['erro' => 'Este envelope não tem essa prova.'];
        }
        if (! app(ProofManager::class)->retry($proof)) {
            return ['resultado' => 'Esta prova já foi emitida e é preservada como está.'];
        }
        $this->did('reprocessar_prova', ($kind === 'timestamp' ? 'Carimbo do tempo' : 'Selo').' do envelope #'.$e->id);

        return ['ok' => 'Enviado para reprocessamento; costuma levar alguns minutos.'];
    }

    protected function report(array $input): array
    {
        $title = mb_substr(trim((string) ($input['titulo'] ?? '')), 0, 150);
        $text = mb_substr(trim((string) ($input['descricao'] ?? '')), 0, 4000);
        if ($title === '' || $text === '') {
            return ['erro' => 'Informe o título e a descrição.'];
        }
        app(HelpChat::class)->reportProblem($this->conversation, $title, $text, (string) ($input['gravidade'] ?? 'media'));
        $this->did('registrar_problema', $title);

        return ['ok' => 'Registrado para a equipe técnica, com o link desta conversa.'];
    }

    protected function handoff(string $reason): array
    {
        app(HelpChat::class)->handoff($this->conversation, mb_substr(trim($reason) ?: 'Pedido de atendimento humano', 0, 300));
        $this->did('chamar_equipe', $reason);

        return ['ok' => 'A equipe foi chamada e vai responder nesta conversa. Avise a pessoa com uma frase curta e não responda mais.'];
    }

    // ---------------------------------------------------------------- apoio

    protected function baseQuery()
    {
        return Envelope::withoutGlobalScopes()->where('account_id', $this->user->account_id)->where('is_template', false)->visibleFor($this->user);
    }

    protected function find(string $id): Envelope
    {
        $e = preg_match('/^[0-9a-f-]{36}$/i', $id) ? $this->baseQuery()->whereKey($id)->first() : null;
        if (! $e || ! $e->visibleTo($this->user)) {
            throw new HelpToolDenied('Envelope não encontrado entre os que esta pessoa vê.');
        }

        return $e;
    }

    protected function canManage(Envelope $e): bool
    {
        return $this->user->isAdmin() || $e->sender_id === $this->user->id;
    }

    protected function mustManage(Envelope $e): void
    {
        if (! $this->canManage($e)) {
            throw new HelpToolDenied('Só quem enviou o envelope ou o administrador da conta pode fazer isso. Explique e sugira pedir a essa pessoa.');
        }
    }

    protected function did(string $tool, string $summary): void
    {
        $this->actions[] = ['tool' => $tool, 'summary' => mb_substr($summary, 0, 200)];
    }
}
