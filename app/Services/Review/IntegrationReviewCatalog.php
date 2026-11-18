<?php

namespace App\Services\Review;

/**
 * Integrações que podem ser revisadas pela IA (Superadmin › Revisões de IA › Integrações), com o escopo
 * específico de cada uma: arquivos e métodos envolvidos, onde a integração é usada no sistema e o que
 * conferir. A Anthropic fica de fora: é o próprio mecanismo da revisão.
 */
final class IntegrationReviewCatalog
{
    /**
     * doc: arquivo de registro da integridade quando não é docs/integracoes/<tipo>.md.
     *
     * @var array<string, array{name: string, description: string, terms: list<string>, guidance: string, doc?: string}>
     */
    public const TARGETS = [
        'asaas' => [
            'name' => 'Asaas (cobranças)',
            'description' => 'Assinaturas, cobranças avulsas, boleto e Pix, webhook de pagamentos e suspensão automática por inadimplência.',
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
            'description' => 'Documentos, PDFs assinados e certificados no S3 ou compatível (MinIO, Cloudflare R2, Wasabi).',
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
            'description' => 'Convites de assinatura, lembretes, avisos de conclusão, recusa e anulação, e os e-mails de conta.',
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
            'description' => 'Eventos enviados aos sistemas dos clientes e dos aplicativos conectados, com assinatura HMAC e retentativas.',
            'terms' => ['WebhookDispatcher', 'DeliverWebhook', 'WebhookDelivery', 'services.webhooks', 'storeWebhook'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\WebhookDispatcher::envelope (monta o payload e cria uma WebhookDelivery por webhook inscrito no evento).
            - App\Jobs\DeliverWebhook::handle (POST assinado com HMAC-SHA256 no cabeçalho X-Signature, X-Event, 3 tentativas com backoff, tempo limite global da integração).
            - Modelos Webhook e WebhookDelivery; SettingsController (api, apiAccountId, storeWebhook, updateWebhook, destroyWebhook, restoreWebhook, testWebhook) e a aba Webhooks da página Configurações › API (Settings/Api.vue, Components/Settings/ApiWebhooks.vue); funcionalidade "webhooks" dos planos.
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
            'description' => 'Commit e push do código pelo painel antes da troca de versão, com o remoto sincronizado.',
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
            'description' => 'WhatsApp da plataforma: códigos, convites, lembretes, Atendimento, assistente de IA e jornadas.',
            'terms' => ['WhatsAppService', 'MetaClient', 'WhatsAppCodes', 'TemplateSchema', 'TemplateBuilder', 'services.whatsapp', 'max_whatsapp_month', 'phone.verified'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\WhatsApp\MetaClient: fromCredentials, configured, account, phoneNumbers, subscribedApps, subscribeApp, subscribeAppWebhook, debugToken, registerNumber, templates, template, createTemplate, editTemplate, deleteTemplate, sendTemplate, validSignature (Graph API v27.0, appsecret_proof, "+" no número).
            - App\Services\WhatsApp\WhatsAppService: status/ready (ação pronta), phoneVerificationRequired, quota/hasQuota/senderOptions (cota mensal por plano), sendNow (códigos), queue/notifyRecipient (convite, lembrete e concluído, só forma de envio WhatsApp), deliver, refreshSnapshot (com watchQuality: aviso de queda da qualidade do número), syncTemplates, createTemplate, editTemplate, deleteTemplate, handleWebhook.
            - TemplateBuilder (formulário → corpo da Meta, variáveis nomeadas viram {{1}}…), TemplateSchema (parâmetros, associação automática, components do envio), WhatsAppActions (catálogo de ações e modelos recomendados), WhatsAppCodes (códigos de 6 dígitos com HMAC, validade, tentativas e intervalo).
            - Controllers: Superadmin\WhatsAppController, WhatsAppWebhookController (GET hub.challenge, POST com X-Hub-Signature-256), Auth\PhoneVerificationController, PasswordController (recuperação pelo WhatsApp), SigningController (código do signatário); middleware EnsurePhoneVerified; job SendWhatsAppMessage; IntegrationController (salvar/testar) e IntegrationConfigurator.
            Aplicações: confirmação obrigatória do celular antes de liberar o app, recuperação de senha por código, código para o signatário abrir o documento, convite com link pessoal, lembretes, avisos de expiração e conclusão, cota de mensagens por plano, telas Superadmin › WhatsApp (visão geral e números, mensagens de cada ação, modelos, jornadas, envios com falha e a conexão com as credenciais).
            O que conferir:
            - Integração exclusiva do Superadmin: nenhuma conta ou usuário conecta o próprio WhatsApp; rotas do Superadmin protegidas por superadmin:integrations (as do Atendimento, /atendimento, /whatsapp/chat e /whatsapp/assistente, por superadmin:support).
            - Webhook: assinatura conferida com o corpo bruto e o segredo do app (sem segredo, tudo recusado), status de mensagens que só avançam (lida não volta a entregue), idempotência em reentregas, idioma "pt-BR" do webhook casando com "pt_BR".
            - Códigos: guardados só como HMAC, expiram em 10 minutos, 5 tentativas, reenvio a cada 60 s; a recuperação de senha não revela se o e-mail existe.
            - Cota: só ações de envelope contam (códigos da conta não), mensagens com falha não contam, o código do signatário nunca trava a assinatura; plano com 0 esconde a opção.
            - Token e segredo nunca aparecem em mensagens, logs ou telas (MetaApiException sem o token); erros da Meta traduzidos.
            - Testes com Http::fake (tests/Feature/WhatsAppIntegrationTest.php). Não chame a Graph API real.
            TXT,
        ],
        'sms' => [
            'name' => 'SMS (SMS Mais e Comtele)',
            'description' => 'SMS da plataforma pela SMS Mais, com a Comtele de reserva automática: as duas revisadas juntas.',
            'terms' => ['SmsService', 'SmsProviders', 'SmsProvider', 'SmsMaisClient', 'ComteleClient', 'SmsException', 'SmsCodes', 'SmsActions', 'SmsText', 'BillingReminders', 'SignupService', 'services.sms', 'services.smsmais', 'max_sms_month'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Sms\SmsMaisClient (principal): fromCredentials, configured, sandbox, maxChars (160 sem SMS longo), send (https://smsmais.com, Authorization: Bearer, POST /send com messages[{id: ext_id, destinations[{to}], msg}] e Idempotency-Key), account (GET /saldo), lookup (GET /status?ext_id=, 404 = não recebeu), replies (GET /buscar_respostas), events (webhook de entrega).
            - App\Services\Sms\ComteleClient (reserva): fromCredentials, configured, balance, routes, account, send, cancel (Painel Novo: https://api.comtele.com.br, x-api-key, POST /messages/sms/send com receivers/message/route/tag/custom; Painel Antigo: https://sms.comtele.com.br/api/v2, auth-key, POST /send e GET /credits).
            - App\Services\Sms\SmsException (rejected, unavailable, uncertain; pausa) e SmsProviders (ordem, liga/desliga, credenciais lidas na hora, pausa em cache).
            - App\Services\Sms\SmsService: status/ready/resolve (ação pronta ou reserva), quota/hasQuota/senderOptions (cota mensal por plano), compose (texto enviado e texto do histórico com código e token mascarados), sendNow (códigos), queue/notifyRecipient (convite, lembrete e concluído, só forma de envio SMS), deliver (ordem, reserva, pausa, tentativas), reconcile/check/syncStatuses (sem confirmação e consulta da situação), syncReplies, refreshSnapshot (saldo e rotas por provedor), handleWebhook (Comtele: Status e Replies), handleSmsMaisWebhook, applyProviderStatus.
            - SmsActions (catálogo de ações e textos padrão), SmsText (variáveis, remoção de acentos, partes GSM-7/Unicode), SmsCodes e VerificationCodes (códigos de 6 dígitos com HMAC, validade, tentativas e intervalo, compartilhados com o WhatsApp).
            - Controllers: Superadmin\SmsController, SmsWebhookController (POST /webhooks/sms/{token} da Comtele e POST /webhooks/smsmais/{token} da SMS Mais), SignupController (cadastro público), Auth\PhoneVerificationController e PasswordController (canal SMS), SigningController (código do signatário por SMS); BillingReminders e o comando billing:sms-reminders; job SendSmsMessage; IntegrationController (salvar/testar) e IntegrationConfigurator.
            Aplicações: código do cadastro público (a conta só nasce depois dele), confirmação do celular e recuperação de senha por SMS, forma de envio SMS do destinatário (convite, lembretes e documento concluído sem e-mail), código do signatário por SMS, lembretes de cobrança antes do vencimento (exceto cartão) e em atraso, cota de SMS por plano, telas Superadmin › SMS (provedores e rotas, mensagens, histórico, envios com falha e a conexão com as credenciais de cada provedor).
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
        'freetsa' => [
            'name' => 'Carimbo do tempo (FreeTSA)',
            'description' => 'Carimbo do tempo RFC 3161 sobre o PDF final de cada envelope concluído (só o SHA-256 sai).',
            'terms' => ['TimestampService', 'FreeTsa', 'TimestampToken', 'EgressThrottle', 'IssueTimestamp', 'proofs.timestamp', "'freetsa'"],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Proofs\Timestamp\FreeTsa: url, buildRequest (TimeStampReq RFC 3161 com nonce e certReq, só o SHA-256 binário do contrato final), newNonce, stamp (POST application/timestamp-query), verifyResponse (status, nonce, imprint, política, certificado da TSA), verifyFile, publicInfo; TimestampToken (genTime, serial, política, TSA).
            - App\Services\Proofs\TimestampService: enabled, issue (envelope concluído → envelope_proofs kind timestamp, subject_sha256 = final_sha256), test (teste de Superadmin › Integrações › FreeTSA).
            - App\Services\Proofs\EgressThrottle::freeTsa/run (1 requisição por segundo por IP, também no teste), OpenSsl (chamadas ao binário openssl), ProofException.
            - Job App\Jobs\IssueTimestamp (fila, tentativas e backoff), ProofManager (register, dispatch, queue, retry, sweep) e o comando proofs:sweep; IntegrationController (aba freetsa, testar) e IntegrationConfigurator.
            - Quem usa: CompletionService (registra as provas na conclusão), EnvelopeController (download do carimbo .tsr e reprocessar), SigningController e Api\EnvelopeApiController (downloads), VerifyController (verificação pública do carimbo), resources/views/pdf/certificate.blade.php.
            Aplicações: carimbo do tempo independente sobre o contrato final de cada envelope concluído, conferido na verificação pública e incluído no pacote ZIP do download completo.
            O que conferir:
            - Só o SHA-256 sai do servidor (nunca o PDF, nomes ou dados do envelope); o pedido e a resposta batem (nonce, imprint, algoritmo) e o token é guardado como emitido só depois de verificado.
            - O carimbo vale para o arquivo final exato (caminho endereçado pelo conteúdo final-{sha16}.pdf; subject_sha256 = final_sha256); uma prova de cada tipo por envelope, sem duplicar em reentrega ou reprocessamento simultâneo.
            - Limite de 1 requisição/s por IP respeitado em todos os caminhos; FreeTSA fora do ar deixa a prova pendente ou com falha e o proofs:sweep tenta de novo, sem travar a conclusão do envelope.
            - Isolamento: downloads e reprocessamento só para quem tem acesso ao envelope; tenant correto nos jobs (fila sem sessão).
            - Testes com Http::fake e a TSA de desenvolvimento (tests/Feature/Proofs/*). Não chame a FreeTSA real (FreeTsaLiveTest só roda com FREETSA_LIVE=1).
            TXT,
        ],
        'icp_seal' => [
            'name' => 'Selo eletrônico ICP-Brasil',
            'description' => 'Selo da operadora (SE-S ou e-CNPJ A1) em PAdES sobre o documento assinado e o comprovante.',
            'terms' => ['SealService', 'SealVault', 'SealCredential', 'SealCredentialValidator', 'PadesSigner', 'PadesVerifier', 'ChainValidator', 'SealCompletionCertificate', 'SealCertificateController', 'DevPki', 'proofs.seal'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Proofs\SealService: enabled, operatorCnpj, install (envio do .pfx/.p12), remove, test (PDF de teste), sealEnvelope (selo PAdES no comprovante de conclusão).
            - App\Services\Proofs\Seal: SealVault (protect/open: PFX e senha cifrados, únicos que os leem), Pkcs12Reader, SealCredential, SealCredentialValidator (SE-S ou e-CNPJ A1 da operadora, validade, uso de chave, CNPJ), CertificateInspector, ChainValidator (cadeia ICP-Brasil, LCR, raiz de desenvolvimento só fora de produção), SealPolicies (PA_PAdES_AD_RB v1.3), PdfStructure, PadesSigner (sign, cms), PadesVerifier (verify), DevPki (PKI fictícia dos testes), SealValidationException.
            - Superadmin\SealCertificateController (store, destroy, sample) e as telas Superadmin › Integrações › Selo ICP-Brasil (SealCertificatePanel.vue); job App\Jobs\SealCompletionCertificate; ProofManager e proofs:sweep.
            - Quem usa: CompletionService (registra a prova), EnvelopeController/SigningController/Api\EnvelopeApiController (download do comprovante selado e do pacote ZIP), VerifyController (verificação pública do selo), resources/views/pdf/certificate.blade.php.
            Aplicações: selo eletrônico da empresa operadora sobre o comprovante de conclusão de cada envelope concluído, conferido na verificação pública.
            O que conferir:
            - O PFX e a senha só passam pelo SealVault: nunca em tela, log, auditoria, mensagem de erro, payload de fila ou resposta JSON; o arquivo enviado é descartado depois de cifrado; erro de senha não revela nada do certificado.
            - Validação do certificado antes de aceitar: tipo (SE-S ou e-CNPJ A1), validade, cadeia ICP-Brasil, revogação, CNPJ da operadora; raiz de desenvolvimento recusada em produção.
            - Assinatura PAdES correta (ByteRange cobrindo todo o arquivo menos o conteúdo da assinatura, política e atributos assinados), PDF selado continua abrindo e verificável; o comprovante é o mesmo do download (subject_sha256 = final_sha256 do envelope).
            - Selo removido ou vencido: novas provas ficam pendentes/com falha com motivo claro e reprocessáveis; provas já emitidas continuam válidas.
            - Rotas do Superadmin protegidas (superadmin:integrations), upload com limite e throttle; isolamento de envelopes nos downloads.
            - Testes com a PKI fictícia DevPki (tests/Feature/Proofs/*). Não use certificado real nem acesse LCRs reais (Http::fake).
            TXT,
            'doc' => 'docs/integracoes/selo-icp-brasil.md',
        ],
        'google' => [
            'name' => 'Google (Continuar com o Google)',
            'description' => 'Entrar e criar conta com o Google pelo OAuth com PKCE, com o vínculo pelo sub e nenhum token guardado.',
            'terms' => ['GoogleOAuth', 'GoogleLogin', 'GoogleController', 'UserIdentity', 'user_identities', "'login.google'", "'google'", 'unlinkGoogle', 'GoogleConfirm', 'LoginAlternatives'],
            'guidance' => <<<'TXT'
            Métodos e arquivos:
            - App\Services\Auth\GoogleOAuth: credentials/configured (integração "google", lida na hora), redirectUri (AuthDomain::root() + /google/retorno), authorizationUrl (código com PKCE S256, state, escopos openid email profile, prompt=select_account, sem login_hint), challenge, profile (troca do código em oauth2.googleapis.com/token com o client_secret e o code_verifier; confere iss, aud = Client ID, exp, sub e email do id_token), claims, test (código inválido: invalid_grant = credenciais aceitas, invalid_client = recusadas).
            - App\Services\Auth\GoogleProfile (claims usados: sub, e-mail em minúsculas, email_verified, nome e hd; toArray/fromArray para a sessão do fluxo, sem tokens) e App\Services\Auth\GoogleLogin: resolve (vínculo pelo sub, convite que nunca entrou, confirmação de conta já usada, cadastro, recusas), refusal (Superadmin, bloqueado, canSignIn/signInRefusal, funcionalidade login.google), link (transação; e-mail confirmado; no convite, senha aleatória e sessões encerradas; log google_linked), touch.
            - App\Http\Controllers\Auth\GoogleController: redirect (GET /google, state e verificador na sessão), callback (GET /google/retorno), confirmForm, confirmPassword, sendSms, confirmCode e cancel (/google/vincular: senha atual ou código por SMS da ação login_code), enter (LoginHandoffs::complete com o método google), askConfirmation, startSignup, confirmLink, pending; rotas e limitadores em routes/secure.php (login.state, throttle).
            - SignupController (cadastro pelo Google: sessão signup.google por 30 minutos, e-mail travado, sem senha, vínculo ao criar a conta), SettingsController (logins e unlinkGoogle, DELETE /configuracoes/perfil/google), LoginController (botão só com a integração pronta e nunca no login aberto pelo app do iPhone, AppLogins), LoginHandoffs, modelo UserIdentity e a migração de user_identities (únicos provider + subject e user_id + provider), User::identities, funcionalidade login.google (FeatureManager), IntegrationController (aba google: client_id e client_secret, validação, máscara, testar) e SecureHeaders (CSP do secure., sem script do Google).
            - Telas: Components/Auth/LoginAlternatives.vue (em Auth/Login.vue e Auth/Signup.vue), Components/icons/GoogleIcon.vue, Pages/Auth/GoogleConfirm.vue, Pages/Settings/Profile.vue (Formas de entrar, Desvincular) e a aba Google de Pages/Superadmin/Integrations.vue.
            Aplicações: Continuar com o Google no login e no cadastro do endereço do login (secure.odsign.com.br, AUTH_DOMAIN; sem ele, as mesmas rotas no app), confirmação única do vínculo numa conta já usada, cadastro com o nome e o e-mail do Google, Formas de entrar no perfil (ver e desvincular) e o teste das credenciais em Superadmin › Integrações › Google.
            O que conferir:
            - OAuth: state aleatório, de uso único, comparado em tempo constante e válido por 10 minutos; PKCE S256 com o verificador só na sessão; o mesmo redirect_uri na ida, na troca e no teste; só os escopos openid, email e profile; nenhum script do Google na página; access_token e id_token nunca guardados (sessão, banco, log ou fila), só os claims do GoogleProfile.
            - id_token: emissor do Google, aud igual ao Client ID, validade, sub e e-mail obrigatórios; e-mail não confirmado pelo Google é recusado; erro do Google, cancelamento (access_denied) e falha de rede viram mensagens claras na tela de entrada, sem expor o Client secret.
            - Vínculo: achado só pelo sub (nunca pelo e-mail depois de vinculado; e-mail trocado no Google não muda o do ODSign); conta já usada só vincula depois da senha atual ou do código por SMS, com limite de tentativas e as recusas conferidas de novo antes de vincular (pré-sequestro e domínio de empresa comprado por outra pessoa); convite que nunca entrou: senha aleatória e sessões encerradas; dois retornos ao mesmo tempo ou o mesmo Google já ligado a outra conta não viram erro 500 (índices únicos de user_identities).
            - Recusas: o Superadmin nunca entra pelo Google; usuário bloqueado, excluído (soft delete), que não pode entrar (User::canSignIn: conta suspensa; na conta aguardando plano, só o administrador entra), com outro Google já vinculado, com login.google desligada (usuário > conta > plano > global) ou sem cadastro público: as mesmas mensagens do login com senha e nenhuma sessão aberta.
            - Endereço do login: toda entrada pelo LoginHandoffs::complete (nunca Auth::login direto); endereço do app só por AuthDomain::appUrl; ida ao Google e a outro host em página inteira (<a> ou UiButton external, nunca <Link>; a partir do Inertia, AuthDomain::away); o login aberto pelo app do iPhone não mostra o Google.
            - Cadastro pelo Google: o e-mail do Google não muda no formulário; celular e código por SMS continuam obrigatórios; o vínculo só nasce com a conta criada para o mesmo e-mail; vencida a sessão signup.google (30 minutos), o cadastro pede senha e não vincula.
            - Perfil: desvincular vale na hora, fica no log de atividades (google_unlinked) e não vale no "acessar como"; quem entrou só pelo Google (senha aleatória) continua com um caminho de volta (código por SMS ou Esqueci minha senha).
            - Superadmin: Client secret mascarado na tela (IntegrationController::SECRETS) e nunca em mensagens, logs, auditoria ou respostas; rotas protegidas por superadmin:integrations; o teste não faz login de ninguém.
            - Testes com Http::fake e id_token montado no próprio teste (tests/Feature/GoogleLoginTest.php, LoginMethodsTest.php e, para o app do iPhone, MobileAppLoginTest.php). Não chame o Google real.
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
            docPath: $t['doc'] ?? 'docs/integracoes/'.$type.'.md',
            terms: $t['terms'],
            guidance: $t['guidance'],
        );
    }

    /** Lista para a aba Integrações de Revisões de IA. @return list<array{key: string, name: string, description: string}> */
    public static function list(): array
    {
        return collect(self::TARGETS)->map(fn ($t, $type) => ['key' => ReviewTarget::INTEGRATION_PREFIX.$type, 'name' => $t['name'], 'description' => $t['description']])->values()->all();
    }

    /** @return list<string> chaves de revisão ("integration.<tipo>") */
    public static function keys(): array
    {
        return array_map(fn ($t) => ReviewTarget::INTEGRATION_PREFIX.$t, array_keys(self::TARGETS));
    }
}
