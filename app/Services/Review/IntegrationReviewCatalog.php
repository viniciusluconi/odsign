<?php

namespace App\Services\Review;

/**
 * Integrações que podem ser revisadas pela IA (Superadmin › Integrações › Revisar integração), com o escopo
 * específico de cada uma: arquivos e métodos envolvidos, onde a integração é usada no sistema e o que
 * conferir. A Anthropic fica de fora: é o próprio mecanismo da revisão.
 */
final class IntegrationReviewCatalog
{
    /** @var array<string, array{name: string, terms: list<string>, guidance: string}> */
    public const TARGETS = [
        'asaas' => [
            'name' => 'Asaas (cobranças)',
            'terms' => ['AsaasClient', 'BillingService', 'AsaasWebhookController', "'asaas'", 'services.asaas', 'suspendOverdue'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Billing\AsaasClient: fromConfig, configured, baseUrl (sandbox/produção), testConnection, createCustomer, createSubscription, updateSubscription, cancelSubscription, createPayment, cancelPayment, receiveInCash, subscriptionPayments.
            - App\Services\Billing\BillingService: ensureCustomer, subscribe, oneOff, cancelPayment, markPaid, handleWebhook, suspendOverdue.
            - App\Http\Controllers\AsaasWebhookController (POST /webhooks/asaas, token no cabeçalho asaas-access-token) e o agendamento da suspensão em routes/console.php.
            - Modelos Account, Subscription e Payment; IntegrationConfigurator (credenciais do painel > .env); IntegrationController (salvar/testar).
            Aplicações: cobrança de planos e avulsas no Superadmin › Faturamento, assinatura do plano da conta, baixa manual (receiveInCash), suspensão automática por inadimplência e reativação quando o pagamento entra.
            O que conferir:
            - Webhook: comparação do token em tempo constante, rejeição sem token configurado, idempotência (o mesmo evento entregue duas vezes não duplica pagamento nem muda status de volta), eventos desconhecidos ignorados sem erro, tenant limpo (Tenant::clear) e nenhuma consulta vazando entre contas.
            - Mapeamento de status do Asaas (PENDING, RECEIVED, CONFIRMED, OVERDUE, REFUNDED, DELETED…) para os status locais; valores em centavos x reais; datas de vencimento.
            - Erros HTTP do Asaas viram mensagens claras, sem expor a API key; timeouts definidos; sandbox x produção corretos.
            - Suspensão por inadimplência: respeita overdue_days (0 desliga), não suspende conta paga nem a conta do Superadmin, reativa quando quita.
            - Testes com Http::fake cobrindo cliente, webhook e suspensão. Não chame a API real do Asaas.
            TXT,
        ],
        's3' => [
            'name' => 'Armazenamento S3',
            'terms' => ['DocumentStorage', 'filesystems.documents', 'DOCUMENTS_DISK', "'s3'", 'Storage::'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Storage\DocumentStorage: disk, put, get, toTemp, delete (disco de documentos: local em dev, S3 com a integração ativa ou DOCUMENTS_DISK=s3).
            - App\Services\IntegrationConfigurator (aplica key/secret/region/bucket/endpoint e use_path_style_endpoint para compatíveis), config/filesystems.php, IntegrationController (teste grava, lê e apaga um arquivo).
            - Quem grava e lê documentos: envio/preparo de envelopes, aplicação dos campos no PDF (PdfService), certificado, download do signatário (SigningController), logotipos (SettingsController, Branding).
            Aplicações: PDFs originais, PDFs assinados e certificados dos envelopes; logotipos do app e das contas.
            O que conferir:
            - Todo acesso a documentos passa pelo disco configurado (nenhum caminho local fixo que quebre com S3); arquivos temporários (toTemp) são apagados depois do uso.
            - Caminhos isolados por conta, sem permitir ler documento de outra conta por id/caminho manipulado; downloads só para quem tem acesso ao envelope.
            - Exclusão (soft delete + desfazer) não apaga o arquivo antes da hora; exclusão definitiva remove o arquivo.
            - Falha do S3 (credencial errada, bucket inexistente) gera erro claro e não corrompe o envelope.
            - Testes com Storage::fake. Não acesse um bucket real.
            TXT,
        ],
        'mail' => [
            'name' => 'E-mail (SMTP ou SES)',
            'terms' => ['Notifier', 'EnvelopeNotification', 'Mail::', 'mail.mailers', 'from_address'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Notifier: invitation, completed, carbonCopy, declined, voided, viewedBySender, expiring, plain.
            - App\Mail\EnvelopeNotification (envelope, content) e as views de e-mail; IntegrationConfigurator (SMTP ou SES, remetente); IntegrationController (envio de teste).
            - Quem envia: EnvelopeService (envio, correção, anulação), SigningService (visualização, recusa, assinatura), CompletionService (conclusão com PDF assinado), ProcessEnvelopeSchedules (lembretes e expiração), redefinição de senha.
            Aplicações: convites de assinatura, lembretes, avisos de conclusão/recusa/anulação, cópias (CC) e e-mails de conta.
            O que conferir:
            - Cada evento envia para as pessoas certas, uma vez só (sem duplicar em reenvio, lembrete ou retentativa de fila) e respeitando a ordem de assinatura.
            - Links nos e-mails apontam para APP_URL com o token correto do destinatário, sem expor tokens de outra pessoa; nada de dados sensíveis desnecessários no corpo.
            - Remetente, nome e logotipo vêm da configuração (painel > .env); assunto e textos em pt-BR, sem placeholders quebrados.
            - Falha no envio não derruba o fluxo de assinatura; erro registrado.
            - Testes com Mail::fake cobrindo cada tipo de aviso.
            TXT,
        ],
        'webhooks' => [
            'name' => 'Webhooks de saída',
            'terms' => ['WebhookDispatcher', 'DeliverWebhook', 'WebhookDelivery', 'services.webhooks', 'storeWebhook'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\WebhookDispatcher::envelope (monta o payload e cria uma WebhookDelivery por webhook inscrito no evento).
            - App\Jobs\DeliverWebhook::handle (POST assinado com HMAC-SHA256 no cabeçalho X-Signature, X-Event, 3 tentativas com backoff, tempo limite global da integração).
            - Modelos Webhook e WebhookDelivery; SettingsController (webhooks, storeWebhook, updateWebhook, destroyWebhook, testWebhook) e a página Settings/Webhooks.vue; funcionalidade "webhooks" dos planos.
            - Quem dispara: EnvelopeService, SigningService e CompletionService (eventos do envelope e do destinatário).
            Aplicações: avisar os sistemas dos clientes sobre envio, visualização, assinatura, recusa, anulação e conclusão de envelopes.
            O que conferir:
            - Isolamento: um webhook só recebe eventos da própria conta (o dispatcher roda sem escopo de tenant; confira o filtro por conta) e só os eventos marcados.
            - Assinatura HMAC calculada sobre exatamente o corpo enviado; segredo nunca exibido nem registrado.
            - Proteção contra SSRF ao cadastrar/testar URL (bloquear localhost, IPs privados e de metadados, esquemas não http/https), validação de URL e limites.
            - Retentativas: status/attempts/resposta registrados corretamente, sem reentregar o que já teve sucesso; timeout respeitado.
            - Testes com Http::fake e Queue::fake.
            TXT,
        ],
        'github' => [
            'name' => 'GitHub (código-fonte)',
            'terms' => ['GitRepository', 'GitAssistant', 'services.github', 'releaseBlocker'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Git\GitRepository: fromIntegration, path, hasToken, isRepo, run (auth com token), out, branch, remoteUrl, pending, fetch, aheadBehind, status, releaseBlocker, clean.
            - App\Services\Git\GitAssistant (commit com mensagens geradas pela IA, sync com o remoto) e ReleaseController (git, commit, push, troca de versão exigindo código sincronizado — services.github.require_sync).
            - IntegrationController (token fine-grained; teste com git ls-remote) e o bloco de Git do SystemPanel.vue.
            Aplicações: commit e push pelo painel antes da troca de versão, bloqueio da troca de versão com código diferente do GitHub.
            O que conferir:
            - O token nunca aparece em mensagens, logs, saídas de erro nem na URL do remote gravada; é passado só na chamada autenticada.
            - Argumentos do git montados como lista (sem interpolação em shell); caminhos e nomes de branch validados.
            - Estados de borda: sem remote origin, branch divergente, conflito, repositório sujo, sem token — mensagens claras e nenhuma perda de alteração local.
            - releaseBlocker coerente com require_sync.
            - Testes com repositórios git temporários (sem rede). Não faça push real nem altere o repositório do projeto: as ferramentas de git aqui são só leitura.
            TXT,
        ],
        'whatsapp' => [
            'name' => 'WhatsApp (Cloud API da Meta)',
            'terms' => ['WhatsAppService', 'MetaClient', 'WhatsAppCodes', 'TemplateSchema', 'TemplateBuilder', 'services.whatsapp', 'max_whatsapp_month', 'phone.verified'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\WhatsApp\MetaClient: fromCredentials, configured, account, phoneNumbers, subscribedApps, subscribeApp, subscribeAppWebhook, debugToken, registerNumber, templates, template, createTemplate, editTemplate, deleteTemplate, sendTemplate, validSignature (Graph API v27.0, appsecret_proof, "+" no número).
            - App\Services\WhatsApp\WhatsAppService: status/ready (ação pronta), phoneVerificationRequired, quota/hasQuota/senderOptions (cota mensal por plano), sendNow (códigos), queue/notifyRecipient (avisos de envelope), deliver, refreshSnapshot, syncTemplates, createTemplate, editTemplate, deleteTemplate, handleWebhook.
            - TemplateBuilder (formulário → corpo da Meta, variáveis nomeadas viram {{1}}…), TemplateSchema (parâmetros, associação automática, components do envio), WhatsAppActions (catálogo de ações e modelos recomendados), WhatsAppCodes (códigos de 6 dígitos com HMAC, validade, tentativas e intervalo).
            - Controllers: Superadmin\WhatsAppController, WhatsAppWebhookController (GET hub.challenge, POST com X-Hub-Signature-256), Auth\PhoneVerificationController, PasswordController (recuperação pelo WhatsApp), SigningController (código do signatário); middleware EnsurePhoneVerified; job SendWhatsAppMessage; IntegrationController (salvar/testar) e IntegrationConfigurator.
            Aplicações: confirmação obrigatória do celular antes de liberar o app, recuperação de senha por código, código para o signatário abrir o documento, convite com link pessoal, lembretes, avisos de expiração e conclusão, cota de mensagens por plano, telas Superadmin › WhatsApp (números, modelos, ações, mensagens).
            O que conferir:
            - Integração exclusiva do Superadmin: nenhuma conta ou usuário conecta o próprio WhatsApp; rotas do Superadmin protegidas por superadmin:integrations.
            - Webhook: assinatura conferida com o corpo bruto e o segredo do app (sem segredo, tudo recusado), status de mensagens que só avançam (lida não volta a entregue), idempotência em reentregas, idioma "pt-BR" do webhook casando com "pt_BR".
            - Códigos: guardados só como HMAC, expiram em 10 minutos, 5 tentativas, reenvio a cada 60 s; a recuperação de senha não revela se o e-mail existe.
            - Cota: só ações de envelope contam (códigos da conta não), mensagens com falha não contam, o código do signatário nunca trava a assinatura; plano com 0 esconde a opção.
            - Token e segredo nunca aparecem em mensagens, logs ou telas (MetaApiException sem o token); erros da Meta traduzidos.
            - Testes com Http::fake (tests/Feature/WhatsAppIntegrationTest.php). Não chame a Graph API real.
            TXT,
        ],
        'sms' => [
            'name' => 'SMS (SMS Mais e Comtele)',
            'terms' => ['SmsService', 'SmsProviders', 'SmsProvider', 'SmsMaisClient', 'ComteleClient', 'SmsException', 'SmsCodes', 'SmsActions', 'SmsText', 'BillingReminders', 'SignupService', 'services.sms', 'services.smsmais', 'max_sms_month'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Sms\SmsMaisClient (principal): fromCredentials, configured, sandbox, maxChars (160 sem SMS longo), send (https://smsmais.com, Authorization: Bearer, POST /send com messages[{id: ext_id, destinations[{to}], msg}] e Idempotency-Key), account (GET /saldo), lookup (GET /status?ext_id=, 404 = não recebeu), replies (GET /buscar_respostas), events (webhook de entrega).
            - App\Services\Sms\ComteleClient (reserva): fromCredentials, configured, balance, routes, account, send, cancel (Painel Novo: https://api.comtele.com.br, x-api-key, POST /messages/sms/send com receivers/message/route/tag/custom; Painel Antigo: https://sms.comtele.com.br/api/v2, auth-key, POST /send e GET /credits).
            - App\Services\Sms\SmsException (rejected, unavailable, uncertain; pausa) e SmsProviders (ordem, liga/desliga, credenciais lidas na hora, pausa em cache).
            - App\Services\Sms\SmsService: status/ready/resolve (ação pronta ou reserva), quota/hasQuota/senderOptions (cota mensal por plano), compose (texto enviado e texto do histórico com código e token mascarados), sendNow (códigos), queue/notifyRecipient/notifySender (avisos), deliver (ordem, reserva, pausa, tentativas), reconcile/check/syncStatuses (sem confirmação e consulta da situação), syncReplies, refreshSnapshot (saldo e rotas por provedor), handleWebhook (Comtele: Status e Replies), handleSmsMaisWebhook, applyProviderStatus.
            - SmsActions (catálogo de ações e textos padrão), SmsText (variáveis, remoção de acentos, partes GSM-7/Unicode), SmsCodes e VerificationCodes (códigos de 6 dígitos com HMAC, validade, tentativas e intervalo, compartilhados com o WhatsApp).
            - Controllers: Superadmin\SmsController, SmsWebhookController (POST /webhooks/sms/{token} da Comtele e POST /webhooks/smsmais/{token} da SMS Mais), SignupController (cadastro público), Auth\PhoneVerificationController e PasswordController (canal SMS), SigningController (código do signatário por SMS); BillingReminders e o comando billing:sms-reminders; job SendSmsMessage; IntegrationController (salvar/testar) e IntegrationConfigurator.
            Aplicações: código do cadastro público (a conta só nasce depois dele), confirmação do celular e recuperação de senha por SMS, forma de envio SMS do destinatário (convite, lembretes, avisos), código do signatário por SMS, avisos ao remetente quando o WhatsApp não está pronto, lembretes de cobrança antes do vencimento (exceto cartão) e em atraso, cota de SMS por plano, telas Superadmin › SMS (rotas, mensagens, histórico).
            O que conferir:
            - Integração exclusiva do Superadmin; rotas do Superadmin protegidas por superadmin:integrations.
            - Reserva: a Comtele só envia quando a SMS Mais com certeza não aceitou; "uncertain" (tempo esgotado depois do envio) nunca é reenviado por outro provedor; reenvio só pela SMS Mais com o mesmo externalId depois da consulta mostrar que ela não recebeu; nada em dobro.
            - Webhooks: os provedores não assinam; o token secreto da URL é comparado em tempo constante (sem token, tudo recusado; na SMS Mais, o Bearer, quando vem, precisa bater); status que só avançam; falhas traduzidas; mensagem achada pelo externalId (e "odsign:{id}" antigo) e só pelo provedor que a enviou.
            - Cadastro público: só celular brasileiro, limites por IP e por número (SMS pumping), armadilha para robôs, e-mail conferido de novo ao criar a conta, celular confirmado = o que recebeu o código.
            - Códigos e links pessoais nunca ficam em texto no histórico (sms_messages.body mascarado); a API key não aparece em mensagens, logs ou telas.
            - Cota: só ações de envelope contam; falhas, não enviados e cancelados não contam; o código do signatário nunca trava a assinatura; plano com 0 esconde a opção SMS.
            - Testes com Http::fake (tests/Feature/SmsIntegrationTest.php e SmsProvidersTest.php). Não chame as APIs reais da SMS Mais nem da Comtele.
            TXT,
        ],
    ];

    public static function target(string $type): ?ReviewTarget
    {
        $t = self::TARGETS[$type] ?? null;
        if (! $t) {
            return null;
        }

        return new ReviewTarget(
            key: ReviewTarget::INTEGRATION_PREFIX.$type,
            name: $t['name'],
            kind: 'integration',
            scope: 'integração externa "'.$type.'" (Superadmin › Integrações)',
            docPath: 'docs/integracoes/'.$type.'.md',
            terms: $t['terms'],
            guidance: $t['guidance'],
        );
    }

    /** @return list<string> chaves de revisão ("integration.<tipo>") */
    public static function keys(): array
    {
        return array_map(fn ($t) => ReviewTarget::INTEGRATION_PREFIX.$t, array_keys(self::TARGETS));
    }
}
