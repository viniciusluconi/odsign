<?php

namespace App\Services\WhatsApp;

use App\Models\ActivityLog;
use App\Models\Coupon;
use App\Models\Envelope;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\SupportConversation;
use App\Models\SupportMessage;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Models\WhatsappReply;
use App\Services\Ai\AiRouting;
use App\Services\Ai\OpenAiService;
use App\Services\Billing\Coupons;
use App\Services\Billing\PlanCatalog;
use App\Services\Docs\ProductReference;
use App\Services\Help\HelpCenter;
use App\Services\Support\AppSupport;
use App\Services\Verification\EmailCodes;
use App\Support\Dates;
use App\Support\LegalInfo;
use App\Support\Phone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Ferramentas do assistente do WhatsApp (SupportAssistant), presas a uma conversa. Reaproveitam o que o app já tem:
 * central de ajuda (HelpCenter), referência do produto gerada do código (ProductReference), catálogo de planos
 * (PlanCatalog), "Esqueci minha senha" (Password broker), códigos por e-mail (EmailCodes) e o atendimento
 * (WhatsAppChat: encerrar e nota). Devolvem fatos; a IA escreve a resposta.
 *
 * Dados da conta só depois de confirmar a identidade com o código enviado ao e-mail da conta (vale
 * SupportConversation::VERIFIED_HOURS). Respostas sobre e-mails são sempre neutras (não revelam quem tem conta).
 * Não há ferramenta para passar a conversa para a equipe: a IA resolve o atendimento.
 *
 * No app (painel Ajuda) a identidade é a sessão: o conjunto de ferramentas é outro (APP_TOOLS: sem convites, senha e
 * código, com chamar_equipe, que avisa a equipe para responder no painel), ver_conta e ver_envelopes leem a conta do dono
 * da conversa e ver_envelopes segue o que ele vê na lista de envelopes (Envelope::visibleFor).
 *
 * Dados do Cliente (assuntos de envelopes, nomes de quem enviou ou recebeu e a empresa de quem enviou, que para quem se
 * cadastrou sem empresa é o próprio nome) só vão à API da Anthropic depois do aviso de 30 dias do Acordo de tratamento
 * de dados (LegalInfo::anthropicSubprocessor): até lá ver_envelopes e ver_convites mostram que eles existem, mas
 * ocultos. Os dados da própria conta da pessoa (ver_conta) continuam.
 */
class SupportTools
{
    /** Assunto, nome ou empresa oculto até a Anthropic valer como suboperadora (customerDataHidden). */
    public const HIDDEN_IN_APP = 'oculto (aparece no app)';

    public const HIDDEN_IN_INVITE = 'oculto (aparece no convite)';

    /**
     * Dia em que a máscara dos Dados do Cliente entrou (0h em Brasília): as respostas da IA de antes podem ter assuntos
     * e nomes e ficam ocultas no histórico enquanto customerDataHidden (SupportAssistant::history).
     */
    public const HIDDEN_SINCE = '2026-11-13';

    /** Ferramentas do app, na ordem global (cache do prompt): a lista nunca muda no meio da conversa. */
    public const APP_TOOLS = ['buscar', 'ler', 'ver_planos', 'ver_conta', 'ver_envelopes', 'encerrar_atendimento', 'registrar_nota', 'chamar_equipe'];

    /**
     * Ferramentas do chat do site e da central de ajuda, na ordem global: as do WhatsApp sem os convites (o site não
     * sabe de quem é o celular) mais chamar_equipe. A conta só com a identidade confirmada pelo código no e-mail.
     */
    public const SITE_TOOLS = ['buscar', 'ler', 'ver_planos', 'enviar_link_senha', 'enviar_codigo_identidade', 'confirmar_identidade', 'ver_conta', 'ver_envelopes', 'encerrar_atendimento', 'registrar_nota', 'chamar_equipe'];

    /** Os Dados do Cliente ainda ficam fora da API (antes do fim do aviso de 30 dias)? Depois da data, tudo volta sozinho. */
    public static function customerDataHidden(?bool $openai = null): bool
    {
        return ! LegalInfo::anthropicSubprocessor() || ($openai ?? AiRouting::support() instanceof OpenAiService);
    }

    /** Dia em que os Dados do Cliente passam a ir à API (13/12/2026). */
    public static function customerDataFrom(): string
    {
        return implode('/', array_reverse(explode('-', LegalInfo::ANTHROPIC_SUBPROCESSOR_FROM)));
    }

    /** Início da máscara (HIDDEN_SINCE, 0h em Brasília). */
    public static function hiddenSince(): Carbon
    {
        return Carbon::parse(self::HIDDEN_SINCE, Dates::tz())->startOfDay();
    }

    /** Observação que acompanha os resultados com dados ocultos. */
    protected function hiddenNote(): string
    {
        return (($this->openai ?? AiRouting::support() instanceof OpenAiService) ? 'Neste atendimento, ' : 'Até '.self::customerDataFrom().' ').'assuntos de envelopes e nomes de pessoas e de empresas ficam ocultos aqui (proteção dos dados dos clientes): diga que eles aparecem no app ou no próprio convite (e-mail ou mensagem), sem adivinhar.';
    }

    public function __construct(
        protected SupportConversation $conversation,
        protected WhatsappReply|SupportMessage|null $reply,
        protected WhatsAppChat $chat,
        protected HelpCenter $docs,
        protected PlanCatalog $plans,
        protected EmailCodes $codes,
        protected ProductReference $reference,
        protected ?bool $openai = null,
    ) {}

    /**
     * Sempre os mesmos nomes, na mesma ordem (cache do prompt). Com a referência do produto inteira nas instruções
     * ($referenceInline, o modo que SupportAssistant::reference usou), buscar e ler servem para achar e mandar o artigo
     * da central de ajuda (com o link) e para o que não estiver nas instruções; só com o mapa, para consultar a
     * referência antes de explicar. As descrições só mudam com o modo: estáveis em cada configuração. No app ($channel
     * 'app'), o conjunto APP_TOOLS, com as descrições do app; no site ('site'), SITE_TOOLS, com as do site.
     *
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    public static function definitions(bool $referenceInline = false, string $channel = 'whatsapp'): array
    {
        if ($channel === 'app') {
            return self::appDefinitions($referenceInline);
        }
        if ($channel === 'site') {
            return self::siteDefinitions($referenceInline);
        }
        $object = fn (array $props = [], array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required, 'additionalProperties' => false];
        $email = ['type' => 'string', 'description' => 'E-mail que a pessoa informou nesta conversa.'];
        [$search, $read] = $referenceInline ? [
            'Busca na central de ajuda e na referência do produto. A referência inteira já está nas instruções: use para achar o artigo da central de ajuda (com o link para mandar à pessoa) ou o que não encontrar nas instruções.',
            'Lê um artigo inteiro da central de ajuda, com o link para mandar à pessoa (as páginas "ref:" da referência do produto já estão nas instruções). Use o slug da lista de artigos ou da busca.',
        ] : [
            'Busca na referência do produto (gerada do código do app: telas, botões, campos, regras, limites e mensagens de erro) e na central de ajuda. Use antes de explicar qualquer tela, regra, erro ou procedimento.',
            'Lê uma página inteira: da referência do produto (slug começando com "ref:") ou um artigo da central de ajuda (com o link para mandar à pessoa). Use o slug das listas ou da busca.',
        ];

        return [
            ['name' => 'buscar', 'description' => $search, 'schema' => $object(['consulta' => ['type' => 'string', 'description' => 'Palavras-chave em português (nomes de telas, botões, mensagens de erro).']], ['consulta'])],
            ['name' => 'ler', 'description' => $read, 'schema' => $object(['slug' => ['type' => 'string']], ['slug'])],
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
     * Ferramentas do app: as do WhatsApp sem convites, senha e código (a sessão já identifica), com as descrições do app,
     * mais chamar_equipe.
     *
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    protected static function appDefinitions(bool $referenceInline): array
    {
        $object = fn (array $props = [], array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required, 'additionalProperties' => false];
        $app = [
            'ver_conta' => 'Resumo da conta de quem está logado: perfil, plano, assinatura, cobranças e uso do mês.',
            'ver_envelopes' => 'Últimos envelopes que quem está logado vê na lista de envelopes do app (administrador e visualizador veem os da conta; os demais, os que enviaram ou receberam), com a situação de cada destinatário.',
            'encerrar_atendimento' => 'Use quando a pessoa disser que não precisa de mais nada ou que pode encerrar. Na mesma resposta, despeça-se: o painel mostra os botões da nota de 1 a 5.',
        ];
        $list = [];
        foreach (self::definitions($referenceInline) as $tool) {
            if (in_array($tool['name'], self::APP_TOOLS, true)) {
                $list[] = isset($app[$tool['name']]) ? ['description' => $app[$tool['name']]] + $tool : $tool;
            }
        }
        $list[] = ['name' => 'chamar_equipe', 'description' => 'Avisa a equipe do ODSign que a pessoa quer falar com alguém (pedido de um atendente, frustração forte ou algo que você não resolve). A equipe responde aqui no painel Ajuda, com um aviso no sino. Use uma vez por pedido.', 'schema' => $object(['motivo' => ['type' => 'string', 'description' => 'O pedido da pessoa em uma frase, para a equipe.']], ['motivo'])];

        return $list;
    }

    /**
     * Ferramentas do chat do site: as do WhatsApp sem os convites, com as descrições do site (o código e o link de senha
     * vão ao e-mail da conta, a nota é nos botões do chat), mais chamar_equipe (a resposta vem no chat e no e-mail).
     *
     * @return list<array{name: string, description: string, schema: array<string, mixed>}>
     */
    protected static function siteDefinitions(bool $referenceInline): array
    {
        $object = fn (array $props = [], array $required = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $required, 'additionalProperties' => false];
        $site = [
            'enviar_codigo_identidade' => 'Primeiro passo para confirmar a identidade: envia um código de 6 dígitos ao e-mail da conta, que a pessoa digita aqui no chat. Use o e-mail de acesso que ela disser. A resposta é sempre a mesma, exista a conta ou não.',
            'encerrar_atendimento' => 'Use quando a pessoa disser que não precisa de mais nada ou que pode encerrar. Na mesma resposta, despeça-se: o chat mostra os botões da nota de 1 a 5.',
        ];
        $list = [];
        foreach (self::definitions($referenceInline) as $tool) {
            if (in_array($tool['name'], self::SITE_TOOLS, true)) {
                $list[] = isset($site[$tool['name']]) ? ['description' => $site[$tool['name']]] + $tool : $tool;
            }
        }
        $list[] = ['name' => 'chamar_equipe', 'description' => 'Avisa a equipe do ODSign que a pessoa quer falar com alguém (pedido de um atendente, frustração forte ou algo que você não resolve). A equipe responde aqui no chat e, se a pessoa sair dele, pelo WhatsApp que ela informou. Use uma vez por pedido.', 'schema' => $object(['motivo' => ['type' => 'string', 'description' => 'O pedido da pessoa em uma frase, para a equipe.']], ['motivo'])];

        return $list;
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
            // Cada canal só executa o próprio conjunto (a lista que o modelo recebeu).
            $allowed = match (true) {
                $this->conversation->isApp() => self::APP_TOOLS,
                $this->conversation->isSite() => self::SITE_TOOLS,
                default => null,
            };
            if ($allowed !== null && ! in_array($name, $allowed, true)) {
                throw new RuntimeException("Ferramenta desconhecida: {$name}.");
            }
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
                'chamar_equipe' => $this->conversation->usesPanel() ? $this->callTeam(trim((string) ($input['motivo'] ?? ''))) : throw new RuntimeException("Ferramenta desconhecida: {$name}."),
                default => throw new RuntimeException("Ferramenta desconhecida: {$name}."),
            };

            return [json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?: '{}', false];
        } catch (RuntimeException $e) {
            return [$e->getMessage(), true];
        } catch (\Throwable $e) {
            Log::warning('Falha numa ferramenta do assistente de IA', ['tool' => $name, 'channel' => $this->conversation->channel, 'error' => $e->getMessage()]);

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
        $offers = $this->plans->offers();
        // Cupons liberados para o assistente (Superadmin › Planos › Cupons): só aparecem no ciclo em que valem; sem nenhum
        // liberado, a lista sai igual à de antes.
        $coupons = app(Coupons::class)->forAssistant();
        $plans = $coupons ? Plan::whereIn('id', collect($offers)->flatMap(fn ($o) => [$o['monthly']['plan_id'] ?? null, $o['yearly']['plan_id'] ?? null])->filter()->all())->get()->keyBy('id') : collect();
        $couponsFor = fn (?array $cycle) => $cycle && $plans->has($cycle['plan_id']) ? $this->couponsFor($coupons, $plans[$cycle['plan_id']], $cycle['url']) : null;

        return array_map(fn ($o) => array_filter([
            'plano' => $o['name'],
            'descricao' => $o['description'],
            'gratis' => $o['free'],
            'duracao_do_gratuito' => $o['free'] ? PlanCatalog::days((int) $o['free_days']).', só no cadastro e uma vez por conta; no fim, sem contratar um plano pago, a conta é suspensa até contratar' : null,
            'contratacao_online' => $o['purchasable'],
            // Preços já com o desconto do plano; o de tabela, o teste grátis (sem cartão) e os cupons só quando existem.
            'mensal' => $o['monthly'] ? array_filter(['preco' => PlanCatalog::money($o['monthly']['price']), ...$this->planExtras($o['monthly']), 'cupons_liberados' => $couponsFor($o['monthly']), 'contratar' => $o['monthly']['url']], fn ($v) => $v !== null) : null,
            'anual' => $o['yearly'] ? array_filter(['preco' => PlanCatalog::money($o['yearly']['price']), 'por_mes' => PlanCatalog::money($o['yearly']['per_month']), 'economia' => $o['yearly']['savings_pct'] ? $o['yearly']['savings_pct'].'%' : null, ...$this->planExtras($o['yearly']), 'cupons_liberados' => $couponsFor($o['yearly']), 'contratar' => $o['yearly']['url']], fn ($v) => $v !== null) : null,
            'limites' => array_map(fn ($v) => $v === null ? 'ilimitado' : $v, ['envelopes_por_mes' => $o['limits']['envelopes'], 'usuarios' => $o['limits']['users'], 'whatsapp_por_mes' => $o['limits']['whatsapp'], 'sms_por_mes' => $o['limits']['sms']]),
            'destaques' => $o['highlights'] ?? null,
            'beneficios' => $o['benefits'] ?: null,
        ], fn ($v) => $v !== null), $offers);
    }

    /**
     * Cupons liberados que valem no plano (ciclo) do catálogo, com o preço final, a validade e a descrição do Superadmin
     * como orientação de quando oferecer. Null quando nenhum vale.
     *
     * @param  list<Coupon>  $coupons
     */
    protected function couponsFor(array $coupons, Plan $plan, string $url): ?array
    {
        $list = [];
        foreach ($coupons as $coupon) {
            $quote = Coupons::quote($plan, $coupon);
            if (! $coupon->coversPlan($plan) || ! $coupon->coversCycle($plan->cycle) || $quote['value'] < Coupons::MIN_CHARGE) {
                continue;
            }
            $list[] = array_filter([
                'codigo' => $coupon->code,
                'desconto' => $coupon->discount_pct.'%'.($quote['plan_discount'] > 0 ? ' sobre o preço já com o desconto do plano' : ''),
                'preco_com_cupom' => PlanCatalog::money($quote['value']),
                'valido_ate' => $coupon->ends_at ? Coupons::when($coupon->ends_at) : null,
                'quando_oferecer' => $coupon->description,
                'contratar_com_cupom' => $url.'?cupom='.$coupon->code,
                'regras' => 'Ofereça só conforme "quando_oferecer" e nunca invente outro código. A pessoa digita o código em "Cupom de desconto", na página de pagamento (ou usa o link). Vale uma vez por conta e em todas as renovações enquanto o plano e o ciclo forem mantidos.',
            ], fn ($v) => $v !== null);
        }

        return $list ?: null;
    }

    /** Desconto e teste grátis de um ciclo do catálogo (vazio quando não há). */
    protected function planExtras(array $cycle): array
    {
        return [
            'desconto' => ($cycle['discount_pct'] ?? 0) > 0 ? $cycle['discount_pct'].'% sobre '.PlanCatalog::money((float) $cycle['list_price']) : null,
            'teste_gratis' => ($cycle['trial_days'] ?? 0) > 0 ? PlanCatalog::days((int) $cycle['trial_days']).', sem cartão, uma vez por conta' : null,
        ];
    }

    // ---------------------------------------------------------------- destinatários

    protected function invites(): array
    {
        $ids = WhatsappMessage::where('conversation_id', $this->conversation->id)->whereNotNull('recipient_id')->latest('id')->limit(30)->pluck('recipient_id')->unique()->take(10);
        $hide = self::customerDataHidden($this->openai);
        $list = Recipient::with(['envelope' => fn ($q) => $q->withoutGlobalScopes()->withTrashed()->with(['sender:id,name', 'account:id,name'])])->whereIn('id', $ids)->get()
            ->filter(fn (Recipient $r) => $r->envelope)
            ->map(fn (Recipient $r) => [
                'documento' => $hide ? self::HIDDEN_IN_INVITE : ($r->envelope->subject ?: '(sem assunto)'),
                'enviado_por' => $hide ? self::HIDDEN_IN_INVITE : $r->envelope->sender?->name,
                // Sem empresa no cadastro, a conta tem o nome da pessoa (SignupService): também é Dado do Cliente.
                'empresa' => $hide ? self::HIDDEN_IN_INVITE : $r->envelope->account?->name,
                'situacao_do_documento' => $r->envelope->deleted_at ? 'Excluído pelo remetente' : $r->envelope->statusLabel(),
                'situacao_desta_pessoa' => Recipient::STATUS_LABELS[$r->status] ?? $r->status,
                'enviado_em' => Dates::date($r->envelope->sent_at),
                'prazo' => $r->envelope->expires_at ? Dates::date($r->envelope->expires_at) : 'sem prazo',
            ])->values()->all();

        return $list ? ['documentos' => $list, 'observacao' => 'O link pessoal está na mensagem do convite. Reenviar, corrigir o contato ou mudar o prazo cabe a quem enviou.'.($hide ? ' '.$this->hiddenNote() : '')]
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
                $this->codes->send('support', $user, $user->email, ['user_id' => $user->id, 'account_id' => $user->account_id], $this->conversation->isSite()
                    ? ['canal' => 'site']
                    : ['telefone' => Phone::mask($this->conversation->phone ?: $this->conversation->wa_id)]);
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
        // Site: o contato vira o usuário confirmado só quando o WhatsApp informado no chat é o celular do cadastro (ou, nas
        // conversas antigas, o e-mail do formulário é o mesmo): outra conta pode ser de outra pessoa da empresa, e a
        // conversa já fica com a identidade confirmada.
        $contact = $this->conversation->isSite() ? $this->conversation->contact : null;
        $same = $contact && (($contact->phone && $contact->phone === $user->phone) || ($contact->email && mb_strtolower($contact->email) === mb_strtolower($user->email)));
        if ($same) {
            $contact->forceFill(['user_id' => $user->id, 'verified_at' => now()])->save();
        }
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
        $user = $this->conversation->fresh()?->verified();
        if ($this->conversation->isApp()) {
            return $user ?? throw new RuntimeException('A conta de quem está logado não pode ser consultada pelo atendimento agora (usuário inativo ou sem conta).');
        }

        return $user ?? throw new RuntimeException('Identidade não confirmada nesta conversa. Peça o e-mail de acesso e use enviar_codigo_identidade.');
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
                'situacao' => $account->status === 'active' ? 'ativa' : ($account->awaitingPlan() ? 'suspensa até contratar um plano pago (os dias grátis, o teste ou o plano cancelado terminaram); reativa sozinha ao pagar, em Plano e cobrança' : 'suspensa'),
                'plano' => $plan ? $plan->name.($plan->cycle === 'yearly' ? ' (anual)' : '') : 'sem plano',
                'assinatura' => match (true) {
                    $sub?->status === 'trial' => 'Teste grátis até '.Dates::date($sub->trial_ends_at?->toDateString()).' (sem cobrança; sem assinar, a conta sai do plano depois)',
                    (bool) $sub?->canceledButActive() => 'Cancelada pelo cliente em '.Dates::date($sub->canceled_at).': a cobrança recorrente já foi cancelada e o plano segue até '.Dates::date($sub->ends_at?->toDateString()).', sem renovação; depois, sem um plano contratado, a conta fica suspensa até contratar',
                    (bool) $sub => (Subscription::STATUS_LABELS[$sub->status] ?? $sub->status).', '.PlanCatalog::money((float) $sub->effectiveValue()).($sub->next_due_date ? ', próximo vencimento '.Dates::date($sub->next_due_date->toDateString()) : ''),
                    $account->trialEnded() => 'teste grátis encerrado sem assinatura: envio de envelopes pausado até assinar um plano',
                    $account->freeEnded() => 'dias grátis encerrados (o plano gratuito vale só no cadastro): é preciso contratar um plano pago',
                    $account->free_until && $account->onFreePlan() => 'plano gratuito de entrada até '.Dates::date($account->free_until->toDateString()).' (só no cadastro, sem renovação; sem contratar um plano pago até lá, a conta é suspensa)',
                    default => 'sem assinatura paga',
                },
                'pedido_aguardando_pagamento' => $pending ? ($pending->plan?->name ?? 'plano').', '.PlanCatalog::money($pending->effectiveValue()) : null,
                'uso_do_mes' => [
                    'envelopes_enviados' => $use($sent, $account->limit('max_envelopes_month')),
                    'whatsapp' => $use(WhatsappMessage::countingQuota($account->id)->count(), $account->limit('max_whatsapp_month')),
                    'sms' => $use(SmsMessage::countingQuota($account->id)->count(), $account->limit('max_sms_month')),
                    'usuarios' => $use($account->users()->count(), $account->limit('max_users')),
                ],
                'ultimas_cobrancas' => $account->payments()->latest('due_date')->limit(3)->get()->map(fn (Payment $p) => PlanCatalog::money((float) $p->value).', vence '.Dates::date($p->due_date?->toDateString()).', '.(Payment::STATUS_LABELS[$p->status] ?? $p->status))->all(),
            ] : null,
        ];
    }

    protected function envelopes(User $user, string $search): array
    {
        // Assunto oculto até a data do Acordo: a busca por ele também espera (o resultado revelaria o que o assunto tem).
        $ignored = self::customerDataHidden($this->openai) && $search !== '';
        if ($ignored) {
            $search = '';
        }
        // No app, o que a pessoa vê na lista de envelopes; no WhatsApp, administrador vê a conta e os demais, os próprios.
        $q = Envelope::withoutGlobalScopes()->with('recipients')->where('account_id', $user->account_id)->where('is_template', false)->whereNull('deleted_at')
            ->when($this->conversation->isApp(), fn ($q) => $q->visibleFor($user), fn ($q) => $q->when(! $user->isAdmin(), fn ($q) => $q->where('sender_id', $user->id)))
            ->when($search !== '', fn ($q) => $q->whereLike('subject', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->latest('updated_at')->limit(8);
        // Dados do Cliente ocultos: o assunto e os destinatários na ordem de assinatura ("Destinatário 1"), com a situação.
        $hide = self::customerDataHidden($this->openai);
        $list = $q->get()->map(fn (Envelope $e) => [
            'assunto' => $hide ? self::HIDDEN_IN_APP : ($e->subject ?: '(sem assunto)'),
            'situacao' => $e->statusLabel(),
            'enviado_em' => Dates::date($e->sent_at) ?? 'não enviado',
            'prazo' => $e->expires_at ? Dates::date($e->expires_at) : 'sem prazo',
            'concluido_em' => Dates::date($e->completed_at),
            'destinatarios' => $e->recipients->values()->map(fn (Recipient $r, int $i) => ($hide ? 'Destinatário '.($i + 1) : $r->name).': '.(Recipient::STATUS_LABELS[$r->status] ?? $r->status))->all(),
        ])->all();

        $note = $hide ? $this->hiddenNote().($ignored ? ' A busca pelo assunto também só volta nessa data: estes são os últimos envelopes.' : '') : null;

        return $list ? ['envelopes' => $list] + ($note ? ['observacao' => $note] : [])
            : ['resultado' => $search !== '' ? 'Nenhum envelope com esse assunto.' : 'A conta ainda não tem envelopes.'];
    }

    // ---------------------------------------------------------------- encerramento

    protected function closing(): array
    {
        $this->chat->requestRating($this->conversation->fresh() ?? $this->conversation);

        return ['estado' => 'aguardando a nota de 1 a 5'];
    }

    /** App e site: avisa a equipe (uma vez por pedido; AppSupport::requestTeam junta os pedidos seguidos). */
    protected function callTeam(string $reason): array
    {
        $notified = app(AppSupport::class)->requestTeam($this->conversation->fresh() ?? $this->conversation, $reason !== '' ? mb_substr($reason, 0, 300) : null);
        $how = $this->conversation->isSite()
            ? 'A equipe responde aqui no chat e, se a pessoa sair dele, pelo WhatsApp que ela informou, quando puder (sem prazo garantido). Enquanto isso, siga ajudando.'
            : 'A equipe responde aqui no painel Ajuda, com um aviso no sino, quando puder (sem prazo garantido). Enquanto isso, siga ajudando.';

        return ['resultado' => $notified ? 'equipe avisada' : 'a equipe já tinha sido avisada há pouco', 'como_funciona' => $how];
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
