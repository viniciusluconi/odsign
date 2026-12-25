<?php

namespace App\Services\Support;

use App\Models\ActivityLog;
use App\Models\Envelope;
use App\Models\EnvelopeProof;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Recipient;
use App\Models\SmsMessage;
use App\Models\Subscription;
use App\Models\UsagePrice;
use App\Models\User;
use App\Models\WhatsappMessage;
use App\Services\Auth\PasswordLinks;
use App\Services\Billing\AccountUsage;
use App\Services\Billing\AsaasClient;
use App\Services\Billing\AsaasUncertainException;
use App\Services\Billing\BillingService;
use App\Services\Billing\CouponException;
use App\Services\Billing\Coupons;
use App\Services\Billing\PlanCancellation;
use App\Services\Billing\PlanCatalog;
use App\Services\Billing\PlanChange;
use App\Services\Billing\UsageBilling;
use App\Services\Billing\UsageScreens;
use App\Services\EnvelopeService;
use App\Services\FeatureManager;
use App\Services\Links\ShortUrls;
use App\Services\Notifications\QueuedNotices;
use App\Services\Proofs\ProofManager;
use App\Services\Sms\SmsService;
use App\Services\Support\Concerns\ActsOnAccount;
use App\Services\Support\Concerns\ActsOnEnvelopes;
use App\Services\WhatsApp\WhatsAppService;
use App\Support\Dates;
use App\Support\Phone;
use App\Support\TaxId;
use App\Support\Tenant;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

/**
 * Ferramentas do assistente do atendimento no Libredesk (docs/integracoes/atendimento.md). Cada uma age como a pessoa
 * identificada na conversa (AtendeIdentity), na conta dela e com as mesmas regras do app: o que ela não vê ou não pode
 * fazer no app, também não faz por aqui. Plano e cobrança, só o administrador da conta.
 *
 * O que mexe em dinheiro, avisa alguém ou não tem volta tem duas etapas: a ferramenta devolve só a prévia, e odsign_confirmar
 * a executa, com os dados que a pessoa viu. A confirmação só vale depois de uma mensagem nova da pessoa: o assistente nunca
 * confirma sozinho, na mesma resposta. A prévia vale 30 minutos, uma por conversa. O que custaria à empresa
 * (cortesia, desconto, cupom que a pessoa não tem, estorno, limite acima do plano) não existe aqui. Também ficam de fora o
 * que protege a própria pessoa: e-mail de login, celular, duas etapas, a senha em si (só o link para ela criar outra), dados
 * de cartão, link de assinatura, documentos, fotos e códigos; e a exclusão da conta.
 */
class SupportTools
{
    use ActsOnAccount, ActsOnEnvelopes;

    /** Respondem sem identificar a pessoa. */
    public const PUBLIC = ['odsign_planos_disponiveis'];

    /** Ferramentas com dados de envelopes (Dados do Cliente no Acordo): só a partir da data do fim do aviso aos clientes. */
    public const ENVELOPE_TOOLS = [
        'odsign_buscar_envelopes', 'odsign_ver_envelope', 'odsign_reenviar_convite', 'odsign_lembrar_destinatario', 'odsign_corrigir_envelope', 'odsign_concluir_correcao',
        'odsign_enviar_rascunho', 'odsign_anular_envelope', 'odsign_excluir_envelope', 'odsign_destravar_envelope', 'odsign_reprocessar_prova',
    ];

    /** Intervalo mínimo entre dois reenvios do mesmo envelope, em segundos: cada um pode gastar cota. */
    public const RESEND_COOLDOWN = 600;

    /** Validade da prévia de uma ação em duas etapas. */
    public const PREVIEW_SECONDS = 1800;

    protected const STATUSES = ['rascunho' => ['created'], 'em_curso' => ['sent', 'delivered'], 'concluido' => ['completed'], 'recusado' => ['declined'], 'anulado' => ['voided'], 'expirado' => ['expired'], 'correcao' => ['correct']];

    /** @var array{ferramenta: string, dados: array<string, string>, mensagem: string} o pedido em curso, guardado com a prévia */
    protected array $asked = ['ferramenta' => '', 'dados' => [], 'mensagem' => ''];

    protected const METHODS = ['pix' => 'PIX', 'boleto' => 'BOLETO'];

    /** @return list<array{name: string, title: string, description: string, read_only: bool, parameters: array<string, mixed>}> */
    public static function definitions(): array
    {
        $text = fn (string $description, array $more = []) => ['type' => 'string', 'description' => $description] + $more;
        $tool = fn (string $name, string $title, string $description, bool $readOnly, array $properties = [], array $required = []) => [
            'name' => $name, 'title' => $title, 'description' => $description, 'read_only' => $readOnly,
            'parameters' => ['type' => 'object', 'properties' => $properties === [] ? new stdClass : $properties, 'required' => $required, 'additionalProperties' => false],
        ];
        $envelope = ['envelope_id' => $text('Id do envelope, devolvido por odsign_buscar_envelopes.')];

        return [
            $tool('odsign_identificar_pessoa', 'Identificar a pessoa',
                'Manda um código de 6 dígitos ao e-mail que a pessoa usa para entrar no ODSign, para confirmar que a conta é dela. Use quando outra ferramenta responder que a identidade não foi confirmada: peça o e-mail, chame esta ferramenta e depois peça o código que chegou. Nunca peça a senha.',
                false, ['email' => $text('E-mail que a pessoa usa para entrar no ODSign.')], ['email']),
            $tool('odsign_confirmar_codigo', 'Confirmar o código',
                'Confere o código de 6 dígitos que a pessoa recebeu por e-mail. Confirmado, as outras ferramentas passam a agir na conta dela nesta conversa.',
                false, ['codigo' => $text('Código de 6 dígitos, como a pessoa escreveu.')], ['codigo']),
            $tool('odsign_esquecer_identidade', 'Esquecer a identificação',
                'Desliga a conversa da conta confirmada, quando a pessoa pede, diz que a conta não é dela ou quer tratar de outra conta.', false),
            $tool('odsign_confirmar', 'Confirmar a prévia',
                'Executa a última prévia mostrada nesta conversa, com os mesmos dados. Use só depois que a pessoa disser claramente que sim, na mensagem seguinte à prévia. Não precisa repetir nada.', false),
            $tool('odsign_planos_disponiveis', 'Planos disponíveis',
                'Planos à venda agora, com o id, o preço por mês, os limites do mês (envelopes, usuários, WhatsApp e SMS) e a descrição. Não precisa identificar a pessoa.', true),
            $tool('odsign_resumo_da_conta', 'Resumo da conta',
                'Quem é a pessoa, o perfil dela (administrador, remetente ou visualizador), a conta, o plano, a situação, o teste grátis, o cancelamento, o uso do mês contra os limites, o pedido de plano aguardando pagamento e as funcionalidades fora do plano. Use primeiro em qualquer assunto da conta: acesso, limite, plano, cobrança, bloqueio ou opção que não aparece.', true),
            $tool('odsign_cobrancas', 'Cobranças',
                'As últimas 12 cobranças da conta, com o id, a descrição, o valor, o vencimento, a situação e o link da fatura das que estão em aberto. Só para o administrador da conta.', true),
            $tool('odsign_segunda_via', 'Segunda via da cobrança',
                'Pix copia e cola, linha digitável do boleto e link da fatura de uma cobrança em aberto (pendente ou vencida). Só para o administrador da conta.',
                true, ['cobranca_id' => $text('Id da cobrança, devolvido por odsign_cobrancas.')], ['cobranca_id']),
            $tool('odsign_enviar_link_de_senha', 'Enviar link para criar nova senha',
                'Manda ao e-mail de login da própria pessoa identificada o link para criar uma nova senha (vale 7 dias e só uma vez). Use quando ela esqueceu a senha ou não consegue entrar. Você nunca vê, define nem informa senhas.', false),
            $tool('odsign_alterar_plano', 'Contratar ou mudar de plano',
                'Contrata ou muda o plano da conta. Plano maior: por Pix ou boleto, vale quando a primeira cobrança é paga, e até lá o atual continua; no cartão de crédito, devolve o link da página de pagamento do app, onde a própria pessoa digita o cartão. Plano menor: começa no próximo vencimento, sem pagar agora. Devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false, [
                    'plano_id' => $text('Id do plano, devolvido por odsign_planos_disponiveis.'),
                    'forma_de_pagamento' => $text('pix, boleto ou cartao. Não precisa no plano menor.', ['enum' => ['pix', 'boleto', 'cartao']]),
                    'cupom' => $text('Código de cupom que a própria pessoa informou (opcional). Nunca sugira nem invente um.'),
                ], ['plano_id']),
            $tool('odsign_desistir_da_mudanca', 'Desistir da mudança de plano',
                'Desiste da mudança para um plano menor, já marcada para o próximo vencimento. Devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false),
            $tool('odsign_cancelar_pedido', 'Cancelar o pedido de plano',
                'Cancela o pedido de plano que ainda aguarda pagamento, com a cobrança dele. O plano atual não muda. Devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false),
            $tool('odsign_trocar_forma_de_pagamento', 'Trocar a forma de pagamento',
                'Troca a forma de pagamento da assinatura sem mudar de plano, também nas cobranças em aberto. Para o cartão, devolve o link da página do app. Devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false, ['forma_de_pagamento' => $text('pix, boleto ou cartao.', ['enum' => ['pix', 'boleto', 'cartao']])], ['forma_de_pagamento']),
            $tool('odsign_cancelar_plano', 'Cancelar o plano',
                'Cancela a renovação do plano pago: a cobrança recorrente para e o plano segue até o fim do período pago. Devolve a prévia (até quando vale e o que acontece depois), e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false),
            $tool('odsign_desfazer_cancelamento', 'Desfazer o cancelamento',
                'Desfaz o cancelamento do plano, enquanto ele ainda está em vigor: a renovação volta, com o valor e o vencimento de sempre. Devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false),
            $tool('odsign_atualizar_dados_da_conta', 'Atualizar os dados da conta',
                'Muda o nome, o CPF ou CNPJ ou o e-mail de contato da empresa, usados nas cobranças. Não muda o e-mail de login de ninguém. Devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false, ['nome' => $text('Nome novo da conta (opcional).'), 'documento' => $text('CPF ou CNPJ novo (opcional).'), 'email' => $text('E-mail de contato novo (opcional).')]),
            $tool('odsign_usuarios', 'Usuários da conta',
                'Os usuários da conta, com o id, o perfil, a situação, o convite e o último acesso, e quantos o plano permite. Só para o administrador da conta.', true),
            $tool('odsign_gerenciar_usuario', 'Gerenciar um usuário',
                'Convida alguém para a conta ou, num usuário que já existe, manda o link para entrar ou criar nova senha, muda o perfil, bloqueia, desbloqueia ou exclui. Menos enviar_link, tudo devolve a prévia, e só acontece com odsign_confirmar. Só para o administrador da conta.',
                false, [
                    'acao' => $text('O que fazer.', ['enum' => ['convidar', 'enviar_link', 'mudar_perfil', 'bloquear', 'desbloquear', 'excluir']]),
                    'usuario_id' => $text('Id do usuário, devolvido por odsign_usuarios. Não precisa em convidar.'),
                    'nome' => $text('Nome de quem vai ser convidado.'),
                    'email' => $text('E-mail de quem vai ser convidado.'),
                    'perfil' => $text('admin: administrador; sender: remetente, que envia envelopes; viewer: visualizador, que só consulta. Em convidar e mudar_perfil.', ['enum' => array_keys(User::ROLES)]),
                ], ['acao']),
            $tool('odsign_webhooks', 'Webhooks da conta',
                'Sem acao: os webhooks da conta, com a situação e as últimas entregas e erros. Com acao: manda um teste, liga ou desliga um deles. Só para o administrador da conta.',
                false, ['webhook_id' => $text('Id do webhook, devolvido por esta ferramenta.'), 'acao' => $text('testar, ligar ou desligar (opcional).', ['enum' => ['testar', 'ligar', 'desligar']])]),
            $tool('odsign_buscar_envelopes', 'Buscar envelopes',
                'Lista até 10 envelopes que a pessoa vê no app, dos mais recentes para os mais antigos, com id, assunto, situação, prazo e quem falta assinar.',
                true, [
                    'busca' => $text('Trecho do assunto ou do nome ou e-mail de um destinatário (opcional).'),
                    'situacao' => $text('Filtra pela situação (opcional).', ['enum' => array_keys(self::STATUSES)]),
                ]),
            $tool('odsign_ver_envelope', 'Ver envelope',
                'Diagnóstico de um envelope: situação, prazo, cada destinatário (forma de envio, autenticação, quando recebeu, viu e assinou), entrega por WhatsApp e SMS com o erro, o que impede o envio de um rascunho, provas e os últimos eventos. Use antes de qualquer ação no envelope.',
                true, $envelope, ['envelope_id']),
            $tool('odsign_reenviar_convite', 'Reenviar convite',
                'Reenvia o convite a quem falta assinar na vez atual. O link que a pessoa já tem continua valendo, e o envio pode contar na cota de WhatsApp ou SMS. Só para quem enviou o envelope ou administra a conta. Peça a confirmação da pessoa antes.',
                false, $envelope, ['envelope_id']),
            $tool('odsign_lembrar_destinatario', 'Lembrar um destinatário',
                'Manda um lembrete a uma pessoa só, que está na vez de assinar. Pode contar na cota de WhatsApp ou SMS. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope + ['destinatario_id' => $text('Id do destinatário, devolvido por odsign_ver_envelope.')], ['envelope_id', 'destinatario_id']),
            $tool('odsign_corrigir_envelope', 'Corrigir envelope',
                'Corrige um rascunho ou um envelope em curso: contato, nome, forma de envio ou autenticação de um destinatário, inclui ou retira alguém, muda o assunto, a mensagem, o prazo ou os lembretes. No envelope em curso, as correções saem na mesma hora. Use quando o convite não chegou por e-mail ou celular errado, ou para trocar o canal. Mande só o que muda. Os documentos só mudam no app. Devolve a prévia, e só acontece com odsign_confirmar. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope + [
                    'acao' => $text('corrigir (padrão), incluir ou retirar um destinatário.', ['enum' => ['corrigir', 'incluir', 'retirar']]),
                    'destinatario_id' => $text('Id do destinatário a corrigir ou retirar, devolvido por odsign_ver_envelope.'),
                    'nome' => $text('Nome do destinatário.'),
                    'email' => $text('E-mail do destinatário.'),
                    'celular' => $text('Celular do destinatário, com o DDD.'),
                    'forma_de_envio' => $text('Por onde o convite vai.', ['enum' => array_keys(Recipient::CHANNELS)]),
                    'autenticacao' => $text('Como a pessoa se identifica ao assinar, uma ou mais, separadas por vírgula: link (só o link pessoal), signature (assinatura na tela), email, sms ou whatsapp (código), document (foto do documento), selfie.'),
                    'assunto' => $text('Assunto novo, até 100 letras.'),
                    'mensagem' => $text('Mensagem nova aos destinatários, até 500 letras.'),
                    'prazo_em_dias' => $text('Prazo para assinar, em dias a partir de agora (1 a 365).'),
                    'lembrete_a_cada_dias' => $text('Intervalo dos lembretes automáticos, em dias (1 a 60); 0 desliga.'),
                ], ['envelope_id']),
            $tool('odsign_concluir_correcao', 'Concluir a correção',
                'Resolve o envelope parado em correção, em que ninguém consegue assinar. enviar: manda o que foi mudado no app; devolve a prévia, e só acontece com odsign_confirmar. desistir: desfaz a correção, só se nada foi mudado. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope + ['acao' => $text('enviar ou desistir.', ['enum' => ['enviar', 'desistir']])], ['envelope_id', 'acao']),
            $tool('odsign_enviar_rascunho', 'Enviar um rascunho',
                'Envia para assinatura um rascunho pronto. Se faltar algo, responde o quê. Conta no limite de envelopes do mês. Devolve a prévia, e só acontece com odsign_confirmar. Só para quem criou o envelope ou administra a conta.',
                false, $envelope, ['envelope_id']),
            $tool('odsign_anular_envelope', 'Anular envelope',
                'Anula um envelope em curso: ninguém mais assina, e quem já recebeu é avisado. Não tem volta. Devolve a prévia, e só acontece com odsign_confirmar. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope + ['motivo' => $text('Motivo, que os destinatários veem (até 200 letras).')], ['envelope_id', 'motivo']),
            $tool('odsign_excluir_envelope', 'Excluir envelope',
                'Exclui de vez um rascunho ou um envelope que já terminou, com todos os arquivos. Ninguém recupera. Use só quando a pessoa pedir para excluir. Devolve a prévia, e só acontece com odsign_confirmar. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope, ['envelope_id']),
            $tool('odsign_destravar_envelope', 'Destravar envelope',
                'Retoma o envelope em que todos assinaram e o documento final não saiu, ou em que alguém da vez nunca recebeu o convite. Se não houver nada travado, diz o que falta. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope, ['envelope_id']),
            $tool('odsign_reprocessar_prova', 'Reprocessar prova',
                'Manda de novo para a fila o carimbo do tempo ou o selo eletrônico, parado ou com falha, de um envelope concluído. Só para quem enviou o envelope ou administra a conta.',
                false, $envelope + ['tipo' => $text('timestamp: carimbo do tempo; seal: selo eletrônico.', ['enum' => ['timestamp', 'seal']])], ['envelope_id', 'tipo']),
        ];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::definitions(), 'name');
    }

    /**
     * Executa a ferramenta como a pessoa. O que ela não pode fazer vira SupportToolDenied, com o texto para o assistente
     * explicar. $conversation separa as prévias de conversas diferentes, e $message é a mensagem da pessoa que está sendo
     * respondida.
     *
     * @param  array<string, string>  $input
     * @return array<string, mixed>
     */
    public function run(string $name, ?User $user, array $input, string $conversation, string $message = ''): array
    {
        // O código da prévia nunca vem de fora: só odsign_confirmar o põe.
        unset($input['codigo_da_previa']);
        if ($name === 'odsign_confirmar') {
            [$name, $input] = $this->confirmed($user, $conversation, $message);
        }
        $this->asked = ['ferramenta' => $name, 'dados' => array_diff_key($input, ['codigo_da_previa' => 1]), 'mensagem' => $message];
        if ($name === 'odsign_planos_disponiveis') {
            return $this->plans();
        }
        if (! $user) {
            throw new SupportToolDenied('Identifique a pessoa antes.');
        }
        $user->loadMissing('account.plan');
        if (in_array($name, self::ENVELOPE_TOOLS, true)) {
            if (! SupportAtende::envelopesAllowed()) {
                throw new SupportToolDenied('A consulta de envelopes pelo chat ainda não está disponível. Oriente a pessoa a ver o envelope no app ('.route('envelopes.index').') ou passe para a equipe.');
            }
            if (! $user->isActive()) {
                throw new SupportToolDenied('O acesso desta pessoa ou da conta está suspenso. Consulte odsign_resumo_da_conta para ver o motivo.');
            }
        }
        Auth::setUser($user);
        Tenant::set($user->account_id);
        try {
            $s = fn (string $key) => trim((string) ($input[$key] ?? ''));
            $preview = $s('codigo_da_previa');

            return match ($name) {
                'odsign_resumo_da_conta' => $this->overview($user),
                'odsign_cobrancas' => $this->payments($this->admin($user)),
                'odsign_segunda_via' => $this->secondCopy($this->admin($user), $s('cobranca_id')),
                'odsign_enviar_link_de_senha' => $this->passwordLink($user),
                'odsign_alterar_plano' => $this->changePlan($this->admin($user), $s('plano_id'), $s('forma_de_pagamento'), $s('cupom'), $preview, $conversation),
                'odsign_desistir_da_mudanca' => $this->keepPlan($this->admin($user), $preview, $conversation),
                'odsign_cancelar_pedido' => $this->cancelOrder($this->admin($user), $preview, $conversation),
                'odsign_trocar_forma_de_pagamento' => $this->changeMethod($this->admin($user), $s('forma_de_pagamento'), $preview, $conversation),
                'odsign_atualizar_dados_da_conta' => $this->updateCompany($this->admin($user), $input, $preview, $conversation),
                'odsign_usuarios' => $this->people($this->admin($user)),
                'odsign_gerenciar_usuario' => $this->managePerson($this->admin($user), $input, $preview, $conversation),
                'odsign_webhooks' => $this->webhooks($this->admin($user), $input),
                'odsign_cancelar_plano' => $this->cancelPlan($this->admin($user), $preview, $conversation),
                'odsign_desfazer_cancelamento' => $this->resumePlan($this->admin($user), $preview, $conversation),
                'odsign_buscar_envelopes' => $this->search($user, $s('busca'), $s('situacao')),
                'odsign_ver_envelope' => $this->details($user, $this->find($user, $s('envelope_id'))),
                'odsign_reenviar_convite' => $this->resend($user, $this->find($user, $s('envelope_id'))),
                'odsign_lembrar_destinatario' => $this->remind($user, $this->find($user, $s('envelope_id')), $s('destinatario_id')),
                'odsign_corrigir_envelope' => $this->correctEnvelope($user, $this->find($user, $s('envelope_id')), $input, $preview, $conversation),
                'odsign_concluir_correcao' => $this->finishCorrection($user, $this->find($user, $s('envelope_id')), $s('acao'), $preview, $conversation),
                'odsign_enviar_rascunho' => $this->sendDraft($user, $this->find($user, $s('envelope_id')), $preview, $conversation),
                'odsign_anular_envelope' => $this->voidEnvelope($user, $this->find($user, $s('envelope_id')), $s('motivo'), $preview, $conversation),
                'odsign_excluir_envelope' => $this->deleteEnvelope($user, $this->find($user, $s('envelope_id')), $preview, $conversation),
                'odsign_destravar_envelope' => $this->unstick($user, $this->find($user, $s('envelope_id'))),
                'odsign_reprocessar_prova' => $this->retryProof($user, $this->find($user, $s('envelope_id')), $s('tipo')),
                default => throw new SupportToolDenied('Ferramenta desconhecida.'),
            };
        } catch (ValidationException $e) {
            throw new SupportToolDenied((string) collect($e->errors())->flatten()->first());
        } catch (LockTimeoutException) {
            throw new SupportToolDenied('Já há uma mudança em andamento nesta conta. Espere alguns instantes e confira em odsign_resumo_da_conta antes de tentar de novo.');
        } finally {
            Tenant::clear();
            Auth::forgetUser();
        }
    }

    // ---------------------------------------------------------------- leitura

    /** @return array<string, mixed> */
    protected function plans(): array
    {
        $plans = Plan::where('active', true)->where('is_public', true)->orderBy('sort_order')->orderBy('price')->get();
        $limit = fn (?int $n) => $n === null ? 'ilimitado' : (string) $n;
        // Links curtos: só depois de ligados para todos, como no site (PlanCatalog).
        $links = app(PlanCatalog::class)->linksOffered() ? UsagePrice::forMonth(UsageBilling::monthOf(now())) : null;

        return [
            'planos' => $plans->map(fn (Plan $p) => [
                'id' => (string) $p->id,
                'nome' => $p->name,
                'preco' => $p->usage_based ? 'sem mensalidade, cobrado por envelope no mês seguinte' : ((float) $p->price <= 0 ? 'grátis' : PlanCatalog::money($p->effectivePrice()).($p->cycle === 'yearly' ? ' por ano' : ' por mês')),
                'contratavel_online' => $p->selfServiceAvailable(),
                'envelopes_por_mes' => $limit($p->max_envelopes_month),
                'usuarios' => $limit($p->max_users),
                'whatsapp_por_mes' => $limit($p->max_whatsapp_month),
                'sms_por_mes' => $limit($p->max_sms_month),
            ] + ($links ? [
                'links_curtos_por_mes' => $p->usage_based ? 'sem limite, '.PlanCatalog::money((float) $links->link_price).' cada' : $limit($p->max_short_links_month),
                'finais_personalizados' => $p->usage_based ? 'sem limite, '.PlanCatalog::money((float) $links->custom_link_price).' por mês cada' : $limit($p->max_custom_links),
            ] : []) + [
                'descricao' => $p->description,
                'beneficios' => array_values((array) $p->benefits),
            ])->values()->all(),
            'comparar_no_site' => 'https://odsign.com.br/planos',
        ];
    }

    /** @return array<string, mixed> */
    protected function overview(User $user): array
    {
        $account = $user->account;
        $usage = app(AccountUsage::class);
        $status = $usage->status($account);
        $labels = ['envelopes' => 'envelopes_enviados', 'users' => 'usuarios', 'whatsapp' => 'whatsapp', 'sms' => 'sms', 'links' => 'links_curtos', 'custom' => 'finais_personalizados'];
        $links = app(ShortUrls::class)->available($user) ? Arr::only(app(ShortUrls::class)->standing($account), ['links', 'custom']) : [];
        $sub = $account->subscription;
        $pending = $account->pendingSubscription?->load('plan');
        $cancellation = app(PlanCancellation::class);

        return [
            'usuario' => [
                'nome' => $user->name,
                'email' => $user->email,
                'perfil' => User::ROLES[$user->role] ?? $user->role,
                'situacao' => $user->status === 'active' ? 'ativo' : 'bloqueado',
                'pode_enviar' => $user->canSend(),
                'verificacao_em_duas_etapas' => (bool) $user->two_factor_confirmed_at,
                'ultimo_acesso' => Dates::dateTime($user->last_login_at),
            ],
            'conta' => [
                'nome' => $account->name,
                'plano' => $account->plan?->name ?? 'sem plano',
                'situacao' => $status['status_label'],
                'valido_ate' => $status['until'] ? Dates::date($status['until']) : null,
                'assinatura' => $sub && $sub->status !== 'canceled' ? [
                    'situacao' => Subscription::STATUS_LABELS[$sub->status] ?? $sub->status,
                    'valor' => PlanCatalog::money($sub->effectiveValue()),
                    'proximo_vencimento' => Dates::date($sub->next_due_date?->toDateString()),
                    'cancelada_vale_ate' => $sub->canceledButActive() ? Dates::date($sub->ends_at?->toDateString()) : null,
                    'teste_gratis_ate' => $sub->status === 'trial' ? Dates::date($sub->trial_ends_at?->toDateString()) : null,
                ] : null,
                'uso_na_fatura_do_mes' => UsageBilling::involved($account) ? app(UsageScreens::class)->menu($account) : null,
                'mudanca_marcada' => $sub?->next_plan_id ? ['plano' => $sub->nextPlan?->name, 'comeca_em' => Dates::date($sub->next_plan_on?->toDateString())] : null,
                'envios_parados' => $account->sendingPaused() ? $account->pausedMessage() : null,
                'pode_cancelar' => $user->isAdmin() && $cancellation->cancelable($account) !== null,
                'pode_desfazer_cancelamento' => $user->isAdmin() && $cancellation->resumable($account) !== null,
                'pedido_aguardando_pagamento' => $pending ? ['plano' => $pending->plan?->name, 'valor' => PlanCatalog::money($pending->effectiveValue())] : null,
                'uso_do_mes' => collect($usage->usage($account) + $links)->mapWithKeys(fn (array $u, string $key) => [$labels[$key] ?? $key => $u['limit'] === null ? "{$u['used']} (ilimitado)" : "{$u['used']} de {$u['limit']}"])->all(),
                'administradores' => $user->isAdmin() ? null : User::where('account_id', $account->id)->where('role', 'admin')->where('status', 'active')->pluck('name')->all(),
            ],
            'canais_de_envio' => [
                'email' => 'disponível',
                'whatsapp' => $this->channel(app(WhatsAppService::class)->senderOptions($account)),
                'sms' => $this->channel(app(SmsService::class)->senderOptions($account)),
            ],
            'funcionalidades_fora_do_plano' => array_keys(array_filter(app(FeatureManager::class)->all($user), fn ($on) => ! $on)),
            'onde_ver_no_app' => ['plano_e_cobranca' => route('settings.plan'), 'meu_perfil' => route('settings.profile')],
        ];
    }

    /** @param  array<string, mixed>  $options */
    protected function channel(array $options): string
    {
        return match (true) {
            $options['limit'] !== null && $options['limit'] <= 0 => 'fora do plano',
            ! $options['invite'] => 'indisponível agora na plataforma',
            $options['remaining'] === 0 => 'limite do mês atingido',
            default => 'disponível'.($options['remaining'] === null ? '' : ", restam {$options['remaining']} neste mês"),
        };
    }

    /** @return array<string, mixed> */
    protected function payments(User $user): array
    {
        return ['cobrancas' => $user->account->payments()->latest('due_date')->limit(12)->get()->map(fn (Payment $p) => [
            'id' => (string) $p->id,
            'descricao' => $p->description,
            'valor' => PlanCatalog::money((float) $p->value),
            'vencimento' => Dates::date($p->due_date?->toDateString()),
            'situacao' => Payment::STATUS_LABELS[$p->status] ?? $p->status,
            'paga_em' => Dates::date($p->paid_at?->toDateString()),
            'link_da_fatura' => $this->open($p) ? $p->invoice_url : null,
        ])->all(), 'onde_ver_no_app' => route('settings.plan')];
    }

    /** @return array<string, mixed> */
    protected function secondCopy(User $user, string $id): array
    {
        $p = ctype_digit($id) ? $user->account->payments()->whereKey((int) $id)->first() : null;
        if (! $p) {
            throw new SupportToolDenied('Cobrança não encontrada nesta conta. Use odsign_cobrancas para ver os ids.');
        }
        if (! $this->open($p)) {
            return ['situacao' => Payment::STATUS_LABELS[$p->status] ?? $p->status, 'orientacao' => 'Esta cobrança não está em aberto: não há o que pagar.'];
        }
        $billing = app(BillingService::class);

        return [
            'valor' => PlanCatalog::money((float) $p->value),
            'vencimento' => Dates::date($p->due_date?->toDateString()),
            'situacao' => Payment::STATUS_LABELS[$p->status] ?? $p->status,
            'link_da_fatura' => $p->invoice_url,
            'pix_copia_e_cola' => rescue(fn () => $billing->pixFor($p)['payload'] ?? null, null, false),
            'linha_digitavel_do_boleto' => rescue(fn () => $billing->boletoFor($p)['line'] ?? null, null, false),
            'orientacao' => 'Passe o link, o Pix ou a linha digitável exatamente como estão aqui. A baixa do Pix costuma sair em minutos; a do boleto, em até 3 dias úteis.',
        ];
    }

    // ---------------------------------------------------------------- ações da conta

    /** @return array<string, mixed> */
    protected function passwordLink(User $user): array
    {
        if (! app(PasswordLinks::class)->send($user, $user)) {
            throw new SupportToolDenied('Um link acabou de ser enviado. Peça para a pessoa conferir a caixa de entrada e o spam e, se não chegar, tentar de novo em um minuto.');
        }
        Log::info('Link de senha enviado pelo atendimento.', ['user' => $user->id]);

        return ['feito' => true, 'enviado_para' => $user->email, 'orientacao' => 'Diga que o link chegou nesse e-mail, vale por '.PasswordLinks::DAYS.' dias e só uma vez, e que é só abrir, criar a senha e entrar em '.route('login').'.'];
    }

    /** @return array<string, mixed> */
    protected function changePlan(User $user, string $planId, string $method, string $code, string $preview, string $conversation): array
    {
        $plan = ctype_digit($planId) ? Plan::find((int) $planId) : null;
        if (! $plan || ! $plan->selfServiceAvailable()) {
            throw new SupportToolDenied('Este plano não está disponível para contratação online. Use odsign_planos_disponiveis.');
        }
        if (! AsaasClient::fromConfig()->configured()) {
            throw new SupportToolDenied('A contratação online está indisponível no momento. Ofereça passar para a equipe.');
        }
        $account = $user->account;
        $current = $account->subscription;
        if ($current?->canceledButActive()) {
            throw new SupportToolDenied('O plano atual está cancelado e ainda em vigor. Para mudar de plano, desfaça o cancelamento antes (odsign_desfazer_cancelamento) ou espere o fim do período.');
        }
        if (app(PlanChange::class)->available($account, $plan)) {
            return $this->scheduleSmallerPlan($user, $plan, $preview, $conversation);
        }
        if ($current?->status === 'active' && (int) $current->plan_id === (int) $plan->id) {
            throw new SupportToolDenied('A conta já está neste plano.');
        }
        if ($method === 'cartao') {
            return [
                'link_para_pagar' => route('settings.plan.payment', ['plano' => $plan->id]),
                'orientacao' => 'No cartão, a própria pessoa digita os dados na página de pagamento do app. Nunca peça nem aceite dados de cartão no chat.',
            ];
        }
        if (! isset(self::METHODS[$method])) {
            throw new SupportToolDenied('Escolha pix, boleto ou cartao.');
        }
        if (! TaxId::valid($account->document)) {
            throw new SupportToolDenied('A conta ainda não tem um CPF ou CNPJ válido, que o Pix e o boleto exigem. Passe o link '.route('settings.plan.payment', ['plano' => $plan->id]).': a pessoa informa o documento e paga por lá.');
        }
        try {
            $coupon = $code !== '' ? app(Coupons::class)->check($code, $account, $plan) : null;
        } catch (CouponException $e) {
            throw new SupportToolDenied($e->getMessage());
        }
        $value = $coupon ? Coupons::quote($plan, $coupon)['value'] : $plan->effectivePrice();
        $data = ['plano' => $plan->id, 'forma' => $method, 'valor' => $value, 'cupom' => $coupon?->code];
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_alterar_plano', $user, $data, [
                'plano_atual' => $account->plan?->name,
                'plano_novo' => $plan->name,
                'valor' => PlanCatalog::money($value).($plan->cycle === 'yearly' ? ' por ano' : ' por mês').($coupon ? ', com o cupom '.$coupon->code : ''),
                'forma_de_pagamento' => $method === 'pix' ? 'Pix' : 'boleto',
                'quando_muda' => 'O plano novo vale assim que a primeira cobrança for paga. Até lá, o plano atual continua. Os dias já pagos do plano atual não são descontados.',
                'pedido_anterior' => $account->pendingSubscription ? 'O pedido que aguarda pagamento ('.$account->pendingSubscription->plan?->name.') será substituído por este.' : null,
            ]);
        }
        $this->consume($conversation, 'odsign_alterar_plano', $user, $data, $preview);
        try {
            [$sub] = app(BillingService::class)->checkout($account, $plan, self::METHODS[$method], couponCode: $coupon?->code, shown: $value);
        } catch (AsaasUncertainException) {
            // Sem resposta do Asaas: o pedido fica, e a cobrança aparece em Plano e cobrança assim que ele responder.
            $sub = Subscription::where('account_id', $account->id)->latest('id')->firstOrFail();
        } catch (CouponException|RuntimeException $e) {
            throw new SupportToolDenied($e->getMessage());
        }
        $sub->refresh();
        $billing = app(BillingService::class);
        $payment = $sub->asaas_subscription_id ? $billing->firstPayment($sub) : null;
        ActivityLog::record('support_action', $account, ['plan' => $plan->name, 'method' => $method], 'Pedido do plano '.$plan->name.' por '.($method === 'pix' ? 'Pix' : 'boleto').' feito pelo chat do atendimento');

        return [
            'feito' => true,
            'pedido' => ['plano' => $plan->name, 'valor' => PlanCatalog::money($sub->effectiveValue()), 'vencimento' => Dates::date($payment?->due_date?->toDateString())],
            'link_da_fatura' => $payment?->invoice_url,
            'pix_copia_e_cola' => $payment && $method === 'pix' ? rescue(fn () => $billing->pixFor($payment)['payload'] ?? null, null, false) : null,
            'linha_digitavel_do_boleto' => $payment && $method === 'boleto' ? rescue(fn () => $billing->boletoFor($payment)['line'] ?? null, null, false) : null,
            'acompanhar_no_app' => route('settings.plan'),
            'orientacao' => $payment ? 'Passe o link, o Pix ou a linha digitável exatamente como estão aqui. O plano muda sozinho quando o pagamento for confirmado.' : 'O pedido foi criado e a cobrança aparece em instantes em '.route('settings.plan').'. Não faça outro pedido.',
        ];
    }

    /** @return array<string, mixed> */
    protected function cancelPlan(User $user, string $preview, string $conversation): array
    {
        $account = $user->account;
        $cancellation = app(PlanCancellation::class);
        $sub = $cancellation->cancelable($account) ?? throw new SupportToolDenied('Não há um plano pago com renovação para cancelar.');
        if ($preview === '') {
            $ends = PlanCancellation::endsAt($sub);
            $withdrawal = PlanCancellation::withdrawalUntil($sub);

            return $this->preview($conversation, 'odsign_cancelar_plano', $user, ['sub' => $sub->id], [
                'plano' => $sub->plan?->name,
                'vale_ate' => Dates::date($ends),
                'mensalidade_em_aberto' => PlanCancellation::unpaid($sub) ? 'Há mensalidade vencida: o plano vale só até hoje.' : null,
                'direito_de_arrependimento' => $withdrawal ? 'Até '.Dates::date($withdrawal).', quem contratou pela internet pode receber o valor de volta (Código de Defesa do Consumidor, art. 49). Conte isso à pessoa: se ela quiser a devolução, passe para a equipe, que faz o estorno.' : null,
                'depois' => 'A cobrança recorrente para agora e nada mais é cobrado. Depois do último dia, a conta vai para o plano gratuito, se ainda tiver direito, ou para de enviar envelopes até contratar outro plano. Dá para desfazer até o último dia.',
            ]);
        }
        $this->consume($conversation, 'odsign_cancelar_plano', $user, ['sub' => $sub->id], $preview);
        try {
            $sub = $cancellation->cancel($account, $user);
        } catch (RuntimeException $e) {
            throw new SupportToolDenied($e->getMessage());
        }
        Log::info('Plano cancelado pelo atendimento.', ['account' => $account->id, 'user' => $user->id]);

        return ['feito' => true, 'plano' => $sub->plan?->name, 'vale_ate' => Dates::date($sub->ends_at?->toDateString()), 'depois' => $cancellation->fallbackPlan($sub)?->name ?? 'envios parados até contratar um plano'];
    }

    /** @return array<string, mixed> */
    protected function resumePlan(User $user, string $preview, string $conversation): array
    {
        $account = $user->account;
        $cancellation = app(PlanCancellation::class);
        $sub = $cancellation->resumable($account) ?? throw new SupportToolDenied('Não há um cancelamento para desfazer.');
        if ($preview === '') {
            return $this->preview($conversation, 'odsign_desfazer_cancelamento', $user, ['sub' => $sub->id], [
                'plano' => $sub->plan?->name,
                'valor' => PlanCatalog::money($sub->effectiveValue()),
                'proxima_cobranca' => Dates::date(PlanCancellation::resumeDue($sub)),
            ]);
        }
        $this->consume($conversation, 'odsign_desfazer_cancelamento', $user, ['sub' => $sub->id], $preview);
        try {
            [$sub, $viaLink] = $cancellation->resume($account, $user);
        } catch (RuntimeException $e) {
            throw new SupportToolDenied($e->getMessage());
        }

        return ['feito' => true, 'plano' => $sub->plan?->name, 'proxima_cobranca' => Dates::date($sub->next_due_date?->toDateString()), 'a_proxima_chega_com_link_para_pagar' => $viaLink];
    }

    // ---------------------------------------------------------------- envelopes

    /** @return array<string, mixed> */
    protected function search(User $user, string $search, string $status): array
    {
        $list = $this->visible($user)->with('recipients')
            ->when(isset(self::STATUSES[$status]), fn (Builder $q) => $q->whereIn('status', self::STATUSES[$status]))
            ->when($search !== '', fn (Builder $q) => $q->matching($search))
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
        $notices = app(QueuedNotices::class);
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
                'id' => (string) $r->id,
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
                'aviso_na_fila' => $e->isInProgress() && $notices->isWaiting($r),
                'ultimo_aviso_nao_chegou' => $e->isInProgress() && $notices->lastFailed($r),
                'entregas_whatsapp' => ($whatsapp[$r->id] ?? collect())->take(3)->map($delivery)->values()->all(),
                'entregas_sms' => ($sms[$r->id] ?? collect())->take(3)->map($delivery)->values()->all(),
            ])->values()->all(),
            'provas' => $e->proofs->map(fn (EnvelopeProof $p) => ['tipo' => $p->kind, 'situacao' => $p->status])->values()->all(),
            'ultimos_eventos' => $e->auditEvents()->reorder()->latest('id')->limit(10)->get()->map(fn ($a) => Dates::dateTime($a->created_at).': '.$a->description)->all(),
            'link_no_app' => route('envelopes.show', $e->id),
        ];
    }

    /** @return array<string, mixed> */
    protected function resend(User $user, Envelope $e): array
    {
        $this->mustManage($user, $e);
        $key = 'support-resend:'.$e->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            throw new SupportToolDenied('O convite deste envelope acabou de ser reenviado. Espere '.(int) ceil(RateLimiter::availableIn($key) / 60).' min para reenviar de novo.');
        }
        $held = app(EnvelopeService::class)->resend($e)['held'];
        RateLimiter::hit($key, self::RESEND_COOLDOWN);
        Log::info('Convite reenviado pelo atendimento.', ['envelope' => $e->id, 'user' => $user->id]);

        return ['feito' => true, 'orientacao' => ($held ?? 'Convite reenviado a quem falta assinar na vez atual.').' O link do convite anterior continua valendo.'];
    }

    /** @return array<string, mixed> */
    protected function retryProof(User $user, Envelope $e, string $kind): array
    {
        $this->mustManage($user, $e);
        $proof = $e->proofs()->where('kind', $kind)->first() ?? throw new SupportToolDenied('Este envelope não tem essa prova.');
        if (! app(ProofManager::class)->retry($proof)) {
            return ['feito' => false, 'orientacao' => 'Esta prova já foi emitida; não há o que refazer.'];
        }
        Log::info('Prova reprocessada pelo atendimento.', ['envelope' => $e->id, 'user' => $user->id, 'kind' => $kind]);

        return ['feito' => true, 'orientacao' => 'A prova voltou para a fila e costuma sair em alguns minutos.'];
    }

    // ---------------------------------------------------------------- apoio

    protected function admin(User $user): User
    {
        if (! $user->isAdmin()) {
            throw new SupportToolDenied('Plano e cobrança são só para o administrador da conta. Diga quem são os administradores (odsign_resumo_da_conta mostra) para a pessoa falar com eles.');
        }

        return $user;
    }

    protected function open(Payment $p): bool
    {
        return in_array($p->status, ['pending', 'overdue'], true);
    }

    /**
     * Guarda a prévia e o pedido que a gerou, para odsign_confirmar executar exatamente o que a pessoa viu. Uma por conversa: a
     * nova toma o lugar da anterior.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $details
     * @return array<string, mixed>
     */
    protected function preview(string $conversation, string $action, User $user, array $data, array $details): array
    {
        $code = bin2hex(random_bytes(16));
        Cache::put($this->previewKey($conversation, $action, $user, $data), $code, self::PREVIEW_SECONDS);
        Cache::put($this->pendingKey($conversation), ['usuario' => $user->id, 'codigo' => $code] + $this->asked, self::PREVIEW_SECONDS);

        return [
            'previa' => array_filter($details, fn ($v) => $v !== null),
            'orientacao' => 'Nada foi feito ainda. Conte à pessoa o que vai mudar, pergunte se pode fazer e encerre a mensagem. Quando ela disser que sim, use odsign_confirmar.',
        ];
    }

    /**
     * O pedido da prévia que a pessoa acabou de confirmar. Na mesma mensagem que gerou a prévia não há confirmação possível.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    protected function confirmed(?User $user, string $conversation, string $message): array
    {
        $pending = Cache::get($this->pendingKey($conversation));
        if (! $user || ! is_array($pending) || $pending['usuario'] !== $user->id) {
            throw new SupportToolDenied('Não há prévia esperando confirmação nesta conversa, ou ela venceu. Chame de novo a ferramenta da ação e mostre a prévia à pessoa.');
        }
        if ($message === '' || $message === $pending['mensagem']) {
            throw new SupportToolDenied('A pessoa ainda não respondeu a esta prévia. Mostre a prévia, pergunte se pode fazer e encerre a mensagem: a confirmação só vale na resposta dela.');
        }
        Cache::forget($this->pendingKey($conversation));

        return [$pending['ferramenta'], $pending['dados'] + ['codigo_da_previa' => $pending['codigo']]];
    }

    protected function pendingKey(string $conversation): string
    {
        return 'atende-pending:'.hash('sha256', $conversation);
    }

    /** @param  array<string, mixed>  $data */
    protected function consume(string $conversation, string $action, User $user, array $data, string $code): void
    {
        $key = $this->previewKey($conversation, $action, $user, $data);
        $stored = Cache::get($key);
        if (! is_string($stored) || ! hash_equals($stored, $code)) {
            throw new SupportToolDenied('O que a prévia mostrava mudou nesse meio tempo, e nada foi feito. Chame de novo a ferramenta da ação e mostre a prévia nova à pessoa.');
        }
        Cache::forget($key);
    }

    /** @param  array<string, mixed>  $data */
    protected function previewKey(string $conversation, string $action, User $user, array $data): string
    {
        return 'atende-preview:'.hash('sha256', implode('|', [$conversation, $action, $user->id, json_encode($data)]));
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
