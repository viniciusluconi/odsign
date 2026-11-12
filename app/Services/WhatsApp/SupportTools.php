<?php

namespace App\Services\WhatsApp;

use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Services\Docs\DocsRepository;
use App\Services\Docs\ProductReference;
use App\Services\Site\PlanCatalog;
use App\Services\Verification\EmailCodes;
use App\Support\Dates;
use App\Support\Phone;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ferramentas do assistente do WhatsApp (SupportAssistant), presas a uma conversa. Reaproveitam o que o app já tem:
 * central de ajuda (DocsRepository), referência do produto gerada do código (ProductReference), catálogo de planos
 * (PlanCatalog), "Esqueci minha senha" (Password broker), códigos por e-mail (EmailCodes) e o atendimento
 * (WhatsAppChat: encerrar e nota). Devolvem fatos; a IA escreve a resposta.
 *
 * Dados da conta só depois de confirmar a identidade com o código enviado ao e-mail da conta (vale
 * WhatsappConversation::VERIFIED_HOURS). Respostas sobre e-mails são sempre neutras (não revelam quem tem conta).
 * Não há ferramenta para passar a conversa para a equipe: a IA resolve o atendimento.
 */
class SupportTools
{
    public function __construct(
        protected WhatsappConversation $conversation,
        protected WhatsappReply $reply,
        protected WhatsAppChat $chat,
        protected DocsRepository $docs,
        protected PlanCatalog $plans,
        protected EmailCodes $codes,
        protected ProductReference $reference,
    ) {}

    /** @return list<array{name: string, description: string, schema: array<string, mixed>}> sempre na mesma ordem (cache do prompt) */
    public static function definitions(): array
    {
        $object = fn (array $props = [], array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required, 'additionalProperties' => false];
        $email = ['type' => 'string', 'description' => 'E-mail que a pessoa informou nesta conversa.'];

        return [
            ['name' => 'buscar', 'description' => 'Busca na referência do produto (gerada do código do app: telas, botões, campos, regras, limites e mensagens de erro) e na central de ajuda. Use antes de explicar qualquer tela, regra, erro ou procedimento.', 'schema' => $object(['consulta' => ['type' => 'string', 'description' => 'Palavras-chave em português (nomes de telas, botões, mensagens de erro).']], ['consulta'])],
            ['name' => 'ler', 'description' => 'Lê uma página inteira: da referência do produto (slug começando com "ref:") ou um artigo da central de ajuda (com o link para mandar à pessoa). Use o slug das listas ou da busca.', 'schema' => $object(['slug' => ['type' => 'string']], ['slug'])],
            ['name' => 'ver_planos', 'description' => 'Planos à venda agora, com preços mensal e anual, economia do anual, limites e link para contratar.', 'schema' => $object()],
            ['name' => 'ver_convites', 'description' => 'Documentos que este número recebeu do ODSign para assinar ou acompanhar (assunto, quem enviou, situação e prazo). Não precisa confirmar identidade: são os mesmos dados do convite que a pessoa recebeu aqui.', 'schema' => $object()],
            ['name' => 'enviar_link_senha', 'description' => 'Envia o link para criar uma nova senha ao e-mail informado, como em "Esqueci minha senha". A resposta é sempre a mesma, exista a conta ou não.', 'schema' => $object(['email' => $email], ['email'])],
            ['name' => 'enviar_codigo_identidade', 'description' => 'Primeiro passo para confirmar a identidade: envia um código de 6 dígitos ao e-mail da conta. A resposta é sempre a mesma, exista a conta ou não.', 'schema' => $object(['email' => $email], ['email'])],
            ['name' => 'confirmar_identidade', 'description' => 'Confere o código de 6 dígitos que a pessoa digitou no chat. Certo: a identidade fica confirmada e volta o resumo da conta.', 'schema' => $object(['email' => $email, 'codigo' => ['type' => 'string', 'description' => 'Os 6 dígitos que a pessoa digitou.']], ['email', 'codigo'])],
            ['name' => 'ver_conta', 'description' => 'Resumo da conta de quem já confirmou a identidade: perfil, plano, assinatura, cobranças e uso do mês.', 'schema' => $object()],
            ['name' => 'ver_envelopes', 'description' => 'Últimos envelopes da conta de quem já confirmou a identidade (administrador vê os da conta; os demais, os próprios), com a situação de cada destinatário.', 'schema' => $object(['busca' => ['type' => 'string', 'description' => 'Trecho do assunto (opcional).']])],
            ['name' => 'encerrar_atendimento', 'description' => 'Use quando a pessoa disser que não precisa de mais nada ou que pode encerrar. Na mesma resposta, despeça-se e peça uma nota de 1 a 5 estrelas para o atendimento.', 'schema' => $object()],
            ['name' => 'registrar_nota', 'description' => 'Registra a nota de 1 a 5 que a pessoa deu ao atendimento (também quando vem dentro de uma frase) e encerra o atendimento.', 'schema' => $object(['nota' => ['type' => 'integer', 'description' => 'De 1 a 5.'], 'comentario' => ['type' => 'string', 'description' => 'O que a pessoa comentou junto com a nota (opcional).']], ['nota'])],
        ];
    }

    /**
     * Executa uma ferramenta. Devolve o conteúdo (JSON) e se é erro.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: string, 1: bool}
     */
    public function run(string $name, array $input): array
    {
        try {
            $out = match ($name) {
                'buscar' => $this->search((string) ($input['consulta'] ?? '')),
                'ler' => $this->read((string) ($input['slug'] ?? '')),
                'ver_planos' => $this->planList(),
                'ver_convites' => $this->invites(),
                'enviar_link_senha' => $this->passwordLink((string) ($input['email'] ?? '')),
                'enviar_codigo_identidade' => $this->sendCode((string) ($input['email'] ?? '')),
                'confirmar_identidade' => $this->confirm((string) ($input['email'] ?? ''), (string) ($input['codigo'] ?? '')),
                'ver_conta' => $this->overview($this->verified()),
                'ver_envelopes' => $this->envelopes($this->verified(), trim((string) ($input['busca'] ?? ''))),
                'encerrar_atendimento' => $this->closing(),
                'registrar_nota' => $this->rating((int) ($input['nota'] ?? 0), isset($input['comentario']) ? (string) $input['comentario'] : null),
                default => throw new RuntimeException("Ferramenta desconhecida: {$name}."),
            };

            return [json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '{}', false];
        } catch (RuntimeException $e) {
            return [$e->getMessage(), true];
        } catch (\Throwable $e) {
            Log::warning('Falha numa ferramenta do assistente do WhatsApp', ['tool' => $name, 'error' => $e->getMessage()]);

            return ['Falha interna nesta ferramenta. Continue com o que já sabe.', true];
        }
    }

    // ---------------------------------------------------------------- central de ajuda e planos

    /** Referência do produto (do código) e central de ajuda, juntas. */
    protected function search(string $q): array
    {
        $reference = array_map(fn ($r) => ['fonte' => 'referência do produto'] + $r, $this->reference->search($q, 4));
        $help = array_map(fn ($a) => ['fonte' => 'central de ajuda', 'slug' => $a['slug'], 'titulo' => $a['title'], 'resumo' => $a['description'], 'link' => $a['url']], $this->docs->search($q, 5));

        return $reference || $help ? ['resultados' => [...$reference, ...$help]] : ['resultados' => [], 'observacao' => 'Nada com essas palavras. Tente sinônimos, o nome da tela ou o texto do erro.'];
    }

    protected function read(string $slug): array
    {
        $slug = trim($slug);
        if (str_starts_with($slug, 'ref:')) {
            $p = $this->reference->find($slug) ?? throw new RuntimeException('Página da referência não encontrada. Use o slug exato da lista ou da busca.');

            return ['fonte' => 'referência do produto', 'titulo' => $p['title'], 'texto' => Str::limit($p['markdown'], 20000)];
        }
        $a = $this->docs->markdown($slug) ?? throw new RuntimeException('Artigo não encontrado. Use o slug exato da lista ou da busca.');

        return ['fonte' => 'central de ajuda', 'titulo' => $a['title'], 'link' => $a['url'], 'texto' => Str::limit($a['markdown'], 14000)];
    }

    protected function planList(): array
    {
        return array_map(fn ($o) => array_filter([
            'plano' => $o['name'],
            'descricao' => $o['description'],
            'gratis' => $o['free'],
            'contratacao_online' => $o['purchasable'],
            'mensal' => $o['monthly'] ? ['preco' => PlanCatalog::money($o['monthly']['price']), 'contratar' => $o['monthly']['url']] : null,
            'anual' => $o['yearly'] ? ['preco' => PlanCatalog::money($o['yearly']['price']), 'por_mes' => PlanCatalog::money($o['yearly']['per_month']), 'economia' => $o['yearly']['savings_pct'] ? $o['yearly']['savings_pct'].'%' : null, 'contratar' => $o['yearly']['url']] : null,
            'limites' => array_map(fn ($v) => $v === null ? 'ilimitado' : $v, ['envelopes_por_mes' => $o['limits']['envelopes'], 'usuarios' => $o['limits']['users'], 'whatsapp_por_mes' => $o['limits']['whatsapp'], 'sms_por_mes' => $o['limits']['sms']]),
            'destaques' => $o['highlights'] ?? null,
            'beneficios' => $o['benefits'] ?: null,
        ], fn ($v) => $v !== null), $this->plans->offers());
    }

    // ---------------------------------------------------------------- destinatários

    protected function invites(): array
    {
        $ids = WhatsappMessage::where('conversation_id', $this->conversation->id)->whereNotNull('recipient_id')->latest('id')->limit(30)->pluck('recipient_id')->unique()->take(10);
        $list = Recipient::with(['envelope' => fn ($q) => $q->withoutGlobalScopes()->withTrashed()->with(['sender:id,name', 'account:id,name'])])->whereIn('id', $ids)->get()
            ->filter(fn (Recipient $r) => $r->envelope)
            ->map(fn (Recipient $r) => [
                'documento' => $r->envelope->subject ?: '(sem assunto)',
                'enviado_por' => $r->envelope->sender?->name,
                'empresa' => $r->envelope->account?->name,
                'situacao_do_documento' => $r->envelope->deleted_at ? 'Excluído pelo remetente' : $r->envelope->statusLabel(),
                'situacao_desta_pessoa' => Recipient::STATUS_LABELS[$r->status] ?? $r->status,
                'enviado_em' => Dates::date($r->envelope->sent_at),
                'prazo' => $r->envelope->expires_at ? Dates::date($r->envelope->expires_at) : 'sem prazo',
            ])->values()->all();

        return $list ? ['documentos' => $list, 'observacao' => 'O link pessoal está na mensagem do convite. Reenviar, corrigir o contato ou mudar o prazo cabe a quem enviou.']
            : ['documentos' => [], 'observacao' => 'Este número não recebeu convites de documentos pelo WhatsApp.'];
    }

    // ---------------------------------------------------------------- senha e identidade

    protected function passwordLink(string $email): array
    {
        $email = $this->email($email);
        $key = 'whatsapp-chat-password:'.$this->conversation->id;
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw new RuntimeException('Limite de pedidos de nova senha nesta conversa atingido (3 por hora). A pessoa pode usar "Esqueci minha senha" na tela de entrada.');
        }
        RateLimiter::hit($key, 3600);
        Password::sendResetLink(['email' => $email]); // como a tela "Esqueci minha senha": mesma resposta sempre
        ActivityLog::record('whatsapp_password_link', $this->conversation, ['detalhe' => self::maskEmail($email)]);

        return ['resultado' => 'pedido feito', 'como_funciona' => 'Se houver conta com esse e-mail, o link chega em alguns minutos, vale 60 minutos e só pode ser usado uma vez. Pode cair no spam. A resposta é a mesma exista a conta ou não.'];
    }

    protected function sendCode(string $email): array
    {
        $email = $this->email($email);
        $user = $this->user($email);
        $note = null;
        if ($user) {
            try {
                $this->codes->send('support', $user, $user->email, ['user_id' => $user->id, 'account_id' => $user->account_id], ['telefone' => Phone::mask($this->conversation->phone ?: $this->conversation->wa_id)]);
                ActivityLog::record('whatsapp_identity_code', $this->conversation, ['detalhe' => self::maskEmail($email)]);
            } catch (RuntimeException $e) {
                $note = $e->getMessage();
            }
        }

        // Mesma resposta exista a conta ou não (a observação também vale para quem não tem conta).
        return ['resultado' => 'pedido feito', 'como_funciona' => 'Se o e-mail estiver cadastrado, chega um código de 6 dígitos (vale 10 minutos) que a pessoa digita aqui no chat. A resposta é a mesma exista a conta ou não.']
            + ($note ? ['observacao' => 'Um código pode ter sido pedido há pouco: vale o último que chegou; outro só depois de um minuto.'] : []);
    }

    protected function confirm(string $email, string $code): array
    {
        $email = $this->email($email);
        $user = $this->user($email);
        if (! $user) {
            throw new RuntimeException('Código incorreto ou expirado. Confira o e-mail e o código ou peça um novo.');
        }
        $this->codes->verify('support', $user, $code); // erro: tentativas restantes, expirado...
        $this->conversation->fill(['verified_user_id' => $user->id, 'verified_at' => now()] + ($this->conversation->user_id ? [] : ['user_id' => $user->id, 'account_id' => $user->account_id]))->save();
        ActivityLog::record('whatsapp_verified', $this->conversation, ['detalhe' => $user->name.' ('.self::maskEmail($user->email).')']);

        return ['resultado' => 'Identidade confirmada.'] + $this->overview($user);
    }

    /** Usuário que pode ser atendido pelo chat (ativo e cliente: Superadmins não são atendidos por aqui). */
    protected function user(string $email): ?User
    {
        return User::where('email', $email)->where('status', 'active')->where('is_superadmin', false)->first();
    }

    protected function email(string $email): string
    {
        $email = mb_strtolower(trim($email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : throw new RuntimeException('E-mail inválido. Peça o e-mail de acesso completo.');
    }

    protected function verified(): User
    {
        return $this->conversation->fresh()?->verified() ?? throw new RuntimeException('Identidade não confirmada nesta conversa. Peça o e-mail de acesso e use enviar_codigo_identidade.');
    }

    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).str_repeat('•', max(2, min(6, mb_strlen($name) - 1))).'@'.$domain;
    }

    // ---------------------------------------------------------------- conta (identidade confirmada)

    protected function overview(User $user): array
    {
        $account = $user->account;
        $plan = $account?->plan;
        $sub = $account?->subscription;
        $pending = $account?->pendingSubscription;
        $month = now()->startOfMonth();
        $sent = $account ? Envelope::withoutGlobalScopes()->where('account_id', $account->id)->where('is_template', false)->whereNotNull('sent_at')->where('sent_at', '>=', $month)->count() : 0;
        $use = fn (int $used, ?int $limit) => $limit === null ? "{$used} (ilimitado)" : "{$used} de {$limit}";

        return [
            'usuario' => [
                'nome' => $user->name,
                'email' => $user->email,
                'perfil' => User::ROLES[$user->role] ?? $user->role,
                'celular' => $user->phone ? Phone::mask($user->phone).($user->phone_verified_at ? ' (confirmado)' : ' (não confirmado)') : 'não informado',
                'ultimo_acesso' => Dates::dateTime($user->last_login_at) ?? 'nunca',
            ],
            'conta' => $account ? [
                'nome' => $account->name,
                'situacao' => $account->status === 'active' ? 'ativa' : 'suspensa',
                'plano' => $plan ? $plan->name.($plan->cycle === 'yearly' ? ' (anual)' : '') : 'sem plano',
                'assinatura' => $sub ? (Subscription::STATUS_LABELS[$sub->status] ?? $sub->status).', '.PlanCatalog::money((float) $sub->effectiveValue()).($sub->next_due_date ? ', próximo vencimento '.Dates::date($sub->next_due_date) : '') : 'sem assinatura paga',
                'pedido_aguardando_pagamento' => $pending ? ($pending->plan?->name ?? 'plano').', '.PlanCatalog::money((float) $pending->value) : null,
                'uso_do_mes' => [
                    'envelopes_enviados' => $use($sent, $account->limit('max_envelopes_month')),
                    'whatsapp' => $use(WhatsappMessage::countingQuota($account->id)->count(), $account->limit('max_whatsapp_month')),
                    'sms' => $use(SmsMessage::countingQuota($account->id)->count(), $account->limit('max_sms_month')),
                    'usuarios' => $use($account->users()->count(), $account->limit('max_users')),
                ],
                'ultimas_cobrancas' => $account->payments()->latest('due_date')->limit(3)->get()->map(fn (Payment $p) => PlanCatalog::money((float) $p->value).', vence '.Dates::date($p->due_date).', '.(Payment::STATUS_LABELS[$p->status] ?? $p->status))->all(),
            ] : null,
        ];
    }

    protected function envelopes(User $user, string $search): array
    {
        $q = Envelope::withoutGlobalScopes()->with('recipients')->where('account_id', $user->account_id)->where('is_template', false)->whereNull('deleted_at')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('sender_id', $user->id))
            ->when($search !== '', fn ($q) => $q->where('subject', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->latest('updated_at')->limit(8);
        $list = $q->get()->map(fn (Envelope $e) => [
            'assunto' => $e->subject ?: '(sem assunto)',
            'situacao' => $e->statusLabel(),
            'enviado_em' => Dates::date($e->sent_at) ?? 'não enviado',
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo',
            'concluido_em' => Dates::date($e->completed_at),
            'destinatarios' => $e->recipients->map(fn (Recipient $r) => $r->name.': '.(Recipient::STATUS_LABELS[$r->status] ?? $r->status))->all(),
        ])->all();

        return $list ? ['envelopes' => $list] : ['resultado' => $search !== '' ? 'Nenhum envelope com esse assunto.' : 'A conta ainda não tem envelopes.'];
    }

    // ---------------------------------------------------------------- encerramento

    protected function closing(): array
    {
        $this->chat->requestRating($this->conversation->fresh() ?? $this->conversation);

        return ['estado' => 'aguardando a nota de 1 a 5'];
    }

    protected function rating(int $rating, ?string $comment): array
    {
        if ($rating < 1 || $rating > 5) {
            throw new RuntimeException('A nota precisa ser de 1 a 5.');
        }
        $this->chat->rate($this->conversation->fresh() ?? $this->conversation, $rating, $comment);

        return ['estado' => 'atendimento encerrado', 'nota' => $rating];
    }
}
