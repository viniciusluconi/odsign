# Integrações

Configuradas em Superadmin › Integrações (tabela `integrations`, coluna `credentials` com cast `encrypted:array`). Quando ativas, `App\Services\IntegrationConfigurator` sobrescreve a configuração do `.env` a cada requisição.

| Integração | Campos | Teste de conexão |
|---|---|---|
| Asaas | API key, ambiente (sandbox/produção), token do webhook, dias para suspensão | `GET /myAccount/commercialInfo/` (dados comerciais da conta) |
| S3 / compatível | key, secret, região, bucket, endpoint opcional (MinIO, R2, Wasabi) | grava, lê e apaga um arquivo |
| E-mail | SMTP (host, porta, usuário, senha, segurança) ou SES (key, secret, região); remetente | envia e-mail de teste com as credenciais salvas (mesmo com a integração desligada) |
| Webhooks de saída | tempo limite global de 1 a 60 s (`services.webhooks.timeout`, fallback `WEBHOOK_TIMEOUT`); webhooks por conta em Configurações › API e automações (aba Webhooks) | POST `test.ping` na URL; pré-preenchida com o receptor interno `POST /webhooks/teste` (confere `X-Signature` com segredo derivado da APP_KEY e responde `{ok: true}`); teste aprovado ativa a integração |
| WhatsApp por QR Code (tipo `whatsapp_qr`, WAHA; um por vez com a Cloud API; em uso na produção em 22/12/2026) | endereço, chave e sessão do WAHA, segredo do webhook e limites por hora e por dia ([`integracoes/whatsapp.md`](integracoes/whatsapp.md)) | lê a situação da sessão do número |
| WhatsApp (Cloud API da Meta) | token permanente de usuário do sistema, ID da conta WhatsApp Business, ID do número, ID e segredo do app, token de verificação do webhook (gerado), versão da Graph API (v27.0) | lê conta, números, token (`debug_token`) e inscrição do app; traz os modelos na primeira vez |
| SMS Mais (SMS principal) | token da API (`sbx_` = homologação), SMS longo contratado, token do webhook (gerado; apagar e salvar gera outro; informado, 20 a 80 letras e números) | lê o saldo (R$, preço e SMS equivalentes) |
| Comtele (códigos da conta por SMS, com `PHONE_OTP_PROVIDER=comtele`; em Superadmin › SMS › Conexão) | painel (Novo ou Antigo), chave da API, ID da Rota Premium (vazio, achada pelo nome), identificação nos relatórios, token do webhook (gerado) | lê o saldo e as rotas, e avisa quando a rota não parece ser a Premium |
| Firebase (códigos por SMS no site; tipo `firebase_sms`, em Superadmin › SMS › Conexão) | chave da API Web, ID do projeto e ID do app Web (valores públicos do SDK) | confere a chave no Firebase e o domínio do app entre os autorizados |
| GitHub (código-fonte) | token fine-grained (Contents: leitura; o painel só faz o `git fetch`), fallback `GITHUB_TOKEN` | `git ls-remote --heads origin` com o token salvo (mesmo com a integração desligada) |
| FreeTSA (carimbo do tempo RFC 3161) | nenhum (só ativar) | pela fila e pelo limite de 1/s: carimba um resumo de exemplo e confere a resposta |
| DigiCert (reserva do carimbo do tempo) | nenhum (só ativar; age quando a FreeTSA falha ou está desligada) | o mesmo teste, na própria DigiCert |
| Google (Continuar com o Google; tipo `google`) | Client ID e Client secret de um cliente OAuth do tipo Aplicativo da Web (e, para o app do iPhone, o Client ID de um cliente do tipo iOS); a tela mostra o endereço de retorno para cadastrar no Google | troca um código inválido no endpoint de token: `invalid_grant` = credenciais aceitas, `invalid_client` = recusadas |
| Apple (Iniciar sessão com a Apple no app do iPhone; tipo `apple`) | Team ID (vazio = `IOS_TEAM_ID`), Key ID e a chave .p8 com o serviço Sign in with Apple ([`modulos/app-login.md`](modulos/app-login.md)) | troca um código inválido em `appleid.apple.com/auth/token` com o client_secret assinado: `invalid_grant` = chave aceita, `invalid_client` = recusada |
| Google Ads (conversões; tipo `google_ads`) | nomes das conversões e a senha do arquivo de importação ([`modulos/medicao-e-atribuicao.md`](modulos/medicao-e-atribuicao.md)) | — |
| Anthropic (Preencher com IA; tipo `anthropic`) | chave da API (`sk-ant-`, cifrada) e modelo (vazio = `claude-haiku-5-5`) ([`integracoes/anthropic.md`](integracoes/anthropic.md)) | consulta o modelo na API com a chave salva (`models.retrieve`), sem ler documento |
| Selo eletrônico ICP-Brasil (tipo `icp_seal`) | CNPJ da operadora; certificado SE-S ou e-CNPJ A1 `.pfx/.p12` + senha no cofre do selo (upload multipart) | sela um PDF de exemplo e verifica (cadeia e LCR conferidas agora) |

## Asaas
- Cliente criado sob demanda (`asaas_customer_id`), assinatura (`/subscriptions`), cobrança avulsa (`/payments`), cancelar, `receiveInCash` para "marcar como paga". Uma assinatura em vigor por conta (pedido pendente ou cancelado nunca é a "em vigor"); a troca de plano e a ativação do pedido pago cancelam as outras aqui e no Asaas. O próximo vencimento acompanha as mensalidades do Asaas.
- Webhook: `POST /webhooks/asaas`, cabeçalho `asaas-access-token` igual ao token configurado (sem token configurado, tudo é recusado). Eventos `PAYMENT_*` atualizam a cobrança (pelo evento ou por `payment.status`), de forma idempotente (paga não volta a vencida; estornada é final); vencida → assinatura inadimplente; quitada → assinatura ativa e conta reativada se a suspensão foi a automática.
- Comando `billing:pending-orders` (de hora em hora) confere os pedidos sem resposta do Asaas e cancela os não pagos 7 dias depois do vencimento.
- Comando `billing:suspend-overdue` (diário, 03:00) suspende contas com cobrança vencida há mais de N dias, exceto a conta da equipe do Superadmin. Os dias valem também com o Asaas desligado: antes, o comando marca como vencidas (e a assinatura como inadimplente) as cobranças só locais pendentes com vencimento anterior a hoje.
- Conta excluída no Superadmin (exclusão definitiva, 02/12/2026): a assinatura no Asaas é cancelada pela fila (`App\Jobs\CancelAsaasSubscription`); falha lá nunca impede a exclusão.
- Detalhes, regras e registro de integridade: [integracoes/asaas.md](integracoes/asaas.md).

## S3 / compatível
- Disco de documentos (`config('filesystems.documents')`): `local` por padrão; `s3` com a integração ativa **e com bucket** ou com `DOCUMENTS_DISK=s3`. Todo acesso passa por `App\Services\Storage\DocumentStorage`; falha do S3 vira erro claro (503 / toast) e nunca deixa registro apontando para arquivo não gravado. A conclusão que falhar por armazenamento é refeita por `envelopes:process-schedules`.
- Credenciais: região (código, como `sa-east-1` ou `auto`), bucket (só o nome) e endpoint (endereço completo com `https://`) validados ao salvar; ativar exige bucket.
- Downloads e visualização de documentos seguem a visibilidade da listagem (`Envelope::visibleTo`); envelope excluído sai com todos os arquivos (exclusão definitiva, 02/12/2026); o download do signatário exige o código de acesso, quando houver.
- A trilha de assinaturas e o comprovante nunca saem sem a imagem da assinatura ou as fotos do documento pessoal: falha ao lê-las interrompe a conclusão, refeita depois.
- Detalhes, regras e registro de integridade: [integracoes/s3.md](integracoes/s3.md).

## E-mail (SMTP ou SES)
- Todos os e-mails (convites, lembretes, avisos de visualização/recusa/anulação/expiração/conclusão, cópias, redefinição de senha) passam pelo `App\Services\Notifier` → `App\Mail\EnvelopeNotification` na fila; falha no envio fica no log (sem credenciais) e não interrompe o fluxo.
- Links sempre a partir do `APP_URL` (nunca do Host da requisição). Remetente: Configurações gerais › E-mail > integração E-mail > `.env`.
- Segurança do SMTP: TLS = STARTTLS obrigatório (sem ele o envio falha); SSL = conexão `smtps`; Nenhuma = sem STARTTLS; vazio = STARTTLS quando o servidor oferece.
- Detalhes, regras e registro de integridade: [integracoes/mail.md](integracoes/mail.md).

## Webhooks de saída
Eventos `envelope.sent|delivered|completed|declined|voided`, `recipient.sent|delivered|signed|declined`. Corpo JSON assinado com HMAC-SHA256 (`X-Signature`), evento em `X-Event` e id da entrega em `X-Delivery` (o mesmo em todas as tentativas), tentativas por 6 horas com intervalos crescentes e aviso no sino do administrador, histórico de entregas por webhook.
- Cada webhook só recebe eventos da própria conta e só os marcados; segredo exibido uma vez ao criar (cifrado, nunca listado).
- URLs só `http/https` públicas (sem localhost, IPs privados, metadados de nuvem), conferidas no cadastro e em cada entrega; redirecionamentos não são seguidos.
- Excluir é definitivo (02/12/2026), com confirmação antes, e leva as entregas do webhook; o botão Testar envia um `test.ping` assinado (até 10 por minuto).
- Detalhes, regras e registro de integridade: [integracoes/webhooks.md](integracoes/webhooks.md).

## Aplicativos conectados (OAuth 2.0)
Sistemas de outras empresas (aplicativos conectados) se conectam a uma conta pelo botão "Conectar com ODSign": Authorization Code com PKCE S256, consentimento de um administrador, access token de 1 h com escopos e refresh token rotativo. Não usam a tabela `integrations`: o aplicativo é cadastrado com `php artisan oauth:client` (o segredo aparece uma única vez) e ligado ou desligado em Superadmin › Integrações, na lista Aplicativos OAuth.
- As contas veem e desconectam os aplicativos em Configurações › API e automações, aba Aplicativos conectados, em qualquer plano.
- Os eventos do aplicativo vão à URL de eventos dele, assinados com o segredo dele, pelo mesmo `DeliverWebhook` dos webhooks (também sem a funcionalidade `webhooks`).
- Detalhes, regras e referências: [integracoes/oauth.md](integracoes/oauth.md).

## Provas do envelope (carimbo do tempo e selo ICP-Brasil)
- Independentes: o carimbo do tempo (FreeTSA, com a DigiCert de reserva) cobre os bytes exatos do contrato final (o documento com a trilha de assinaturas no fim); o selo PAdES cobre o comprovante. Uma não espera a outra; cada falha tem o próprio motivo e Reprocessar na página do envelope.
- Downloads da tela: **Documento assinado** (`signed`), **Documento original** (`original`) e **Trilha completa (.zip)** (`package`: documento assinado, original, comprovante selado quando emitido, `.tsr` com os certificados públicos e LEIA-ME). `final`, `certificate` e `timestamp` continuam nas rotas e na API; nos envelopes anteriores à trilha sem prova emitida, `signed` junta o contrato final e o comprovante.
- Detalhes: [integracoes/freetsa.md](integracoes/freetsa.md) e [integracoes/selo-icp-brasil.md](integracoes/selo-icp-brasil.md).

## GitHub (código-fonte)
O modal "Alterar versão" mostra a situação do código pelo `git fetch` com o token (o commit, o push e o pull são feitos no servidor, fora do painel, desde 01/12/2026); com `RELEASE_REQUIRE_GIT=true` (padrão) a troca de versão exige o código igual ao `origin`. O token vai só no ambiente da chamada autenticada e só para `https://github.com/` (nunca na linha de comando, no `.git/config`, em mensagens ou para outro host); o **Testar** recusa `origin` que não seja do GitHub por HTTPS.
- Detalhes, regras e registro de integridade: [integracoes/github.md](integracoes/github.md).

## WhatsApp (Cloud API da Meta ou QR Code)
- **Exclusivo do Superadmin**: um único WhatsApp da plataforma para todas as contas (ninguém conecta o próprio), pela Cloud API da Meta ou por um número comum no WAHA, um por vez. Credenciais e método em **Superadmin › WhatsApp › Conexão**; o resto (números, modelos, texto e modelo de cada ação, envios com falha) nas outras abas.
- Ações: confirmação do celular (obrigatória antes de liberar o app, quando ligada), recuperação de senha e verificação em duas etapas por código, código do signatário (em envelopes antigos, código para abrir o documento), convite com link pessoal (também no reenvio e na correção), lembrete (também o de expira em breve), concluído para quem não tem e-mail e, só na Cloud API, a Assinatura pelo WhatsApp.
- Webhook `GET/POST /webhooks/whatsapp` (verificação `hub.challenge` e assinatura `X-Hub-Signature-256` com o segredo do app); `whatsapp:sync` de hora em hora.
- Cota mensal por plano (`max_whatsapp_month`: 0 = não incluído, vazio = ilimitado) e limite personalizado por conta.
- Detalhes, plano, passo a passo na Meta, regras e diagnóstico da conexão real: [integracoes/whatsapp.md](integracoes/whatsapp.md).

## SMS (Comtele, Firebase e SMS Mais)
- **Exclusivo do Superadmin**: um único SMS da plataforma para todas as contas. Desde 04/12/2026, o **Firebase** é o principal dos códigos digitados no site em que a pessoa já sabe o número (confirmação do celular e código do signatário), pedido pelo navegador e conferido pelo token do Firebase, com a **SMS Mais** de reserva automática; a SMS Mais envia todo o resto (avisos, apps do celular, código para entrar e senha). O código do cadastro vai só por e-mail (07/12/2026). Com `PHONE_OTP_PROVIDER=comtele` (25/12/2026, desligado de início), os códigos da conta (entrar, celular e senha) são gerados e conferidos pelo ODSign e saem pela Rota Premium da **Comtele**, com a SMS Mais de reserva. Tudo em **Superadmin › SMS** (provedor, liga/desliga, pausa, saldo, credenciais e webhook; o cartão do Firebase; texto de cada ação; histórico com o provedor e as tentativas).
- Sem confirmação (tempo esgotado depois do envio), nada é reenviado na hora: a SMS Mais é consultada pelo identificador (`ext_id`, que ela não duplica). A reserva do Firebase só envia quando o navegador avisa que o Firebase não enviou.
- SMS Mais: `https://smsmais.com`, `Authorization: Bearer`, `POST /send`, `GET /status`, `GET /saldo`, `GET /buscar_respostas`; webhook `POST /webhooks/smsmais/{token}`.
- Comtele: `https://api.comtele.com.br`, `x-api-key`, `POST /messages/sms/send`, `GET /balance`, `GET /routes` (Painel Novo) ou `https://sms.comtele.com.br/api/v2`, `auth-key`, `POST /send`, `GET /credits` (Painel Antigo); webhook `POST /webhooks/comtele/{token}`.
- Firebase: SDK web `firebase` (reCAPTCHA invisível), token conferido pelas chaves `securetoken`; reserva `POST /codigo/sms/reserva`; o usuário criado no Firebase é apagado pela conta de serviço (integração `fcm`).
- `sms:sync` de hora em hora (saldos, rotas da Comtele, situações e respostas da SMS Mais); `sms:test-code` manda um código de verdade pela Comtele e mede a entrega.
- Usos: confirmação do celular e recuperação de senha, forma de envio SMS e código do signatário (o da assinatura), avisos ao remetente (quando o WhatsApp não está pronto) e lembretes de cobrança.
- Cota mensal por plano (`max_sms_month`: 0 = não incluído, vazio = ilimitado) e limite personalizado por conta.
- Detalhes, passo a passo na Comtele, no Firebase e na SMS Mais e regras: [integracoes/sms.md](integracoes/sms.md).

## Google (Continuar com o Google)
- Login e cadastro com a conta Google no app, pelo OAuth com PKCE e só os escopos `openid`, `email` e `profile`; nenhum script do Google na página e nenhum token guardado. Regras de vínculo (pelo `sub`, confirmação única em conta já usada; o Superadmin também entra, desde 01/12/2026) em `App\Services\Auth\GoogleLogin`.
- Detalhes, configuração no Google Cloud e testes: [integracoes/google.md](integracoes/google.md).

## API REST v1 e webhooks (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

API REST v1 e webhooks: contrato em `App\Services\Docs\OpenApiSpec` (fonte única; `php artisan api:spec` grava `docs/openapi.yaml`, conferido por `tests/Feature/ApiReferenceTest.php`), servido em `/api/openapi.json` e `/api/openapi.yaml`; a referência interativa com console de testes (`odsign.com.br/ajuda/api`) fica no site, e os guias de integração, na central de ajuda, desligada por decisão de 22/12/2026 (os dois fora deste repositório). Tokens (pessoais; Revogar vale na hora, sem Desfazer) e webhooks da conta ficam em Configurações › API e automações (`settings.api`, `Pages/Settings/Api.vue` + `Components/Settings`, abas com `?tab=webhooks`; `/configuracoes/webhooks` só redireciona); a API é sempre de uma conta (usuário sem `account_id`: 403 na página e 401 no token). Rota, campo, situação ou evento novo na API = atualizar o contrato e rodar `api:spec`. Erros da API em português e sem nomes internos (`bootstrap/app.php`; as frases do próprio Laravel, em `ErrorPage`), com 404 para o que não existe e 422 para o que não é aceito, nunca 500. Documentos legais (Termos, Privacidade e Acordo de tratamento de dados em `/tratamento-de-dados`): ficam no site, fora deste repositório; daqui vão o prestador, o CNPJ e o encarregado, de `App\Support\LegalInfo` (`.env` `LEGAL_*`), pela API pública, e as propostas de texto ficam em `docs/legal`.

Exclusão definitiva (02/12/2026): um envelope excluído deixa de existir na API v1 (404 em `GET /api/v1/envelopes/{id}` e fora das listas); os campos `deleted` (sempre `false`) e `deleted_at` (sempre `null`) continuam só pela compatibilidade.

## Integrações que saíram (01/12/2026)

OpenAI (com a assinatura ChatGPT pelo Codex, o SIWC e o `codex:login`), Google Ads, Meta (Conversions API) e Microsoft Ads saíram por decisão do dono (o Google Ads voltou em 05/12/2026, só pela importação de cliques, e está ligado, `docs/modulos/medicao-e-atribuicao.md`), com as Revisões de IA. A migração `2026_12_01_120000_remove_ai_modules` apaga as linhas `openai`, `google_ads`, `meta_ads`, `microsoft_ads` e `openai_grant_*` da tabela `integrations`.
