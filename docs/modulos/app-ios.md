# App do iPhone — módulo técnico

Como o app iOS funciona por dentro: o login do aparelho, a API do app, o push, os Universal Links, a exclusão de conta,
o código em `ios/` e o caminho até a App Store sem Mac. Estratégia e regras da Apple:
[`docs/estrategia-app-ios.md`](../estrategia-app-ios.md). Comandos: [`ios/README.md`](../../ios/README.md).

## 1. Login do app

Desde 30/11/2026, login, cadastro e nova senha são **nas telas do app** (e-mail e senha, Iniciar sessão com a Apple,
Continuar com o Google), pela API em [`app-login.md`](app-login.md). O login pelo navegador abaixo (PKCE + código de
uso único) continua no servidor para as versões já publicadas.

O login antigo nunca via a senha: abria o login de sempre no navegador do sistema e recebia um token próprio do aparelho.

```
App                          app.odsign.com.br                                              API do app
 | PKCE (verificador, desafio S256)
 |-- ASWebAuthenticationSession (efêmera) --> GET /app/entrar?challenge=…&method=S256&aparelho=…
 |                             grava app_logins (estado, desafio)
 |                             302 --> /login  ------------>  tela de login (sem Google e sem cadastro)
 |                                                            senha ou código por SMS
 |                                                            LoginHandoffs::complete -> AppLogins::complete
 | <---------------- odsign://entrar?code=… (ou ?erro=conta|bloqueado|suspensa|plano|celular) ---------------
 |-- POST /api/app/sessions {code, code_verifier, device} -------------------------------------> AppLogins::exchange
 | <-- 201 {token, data: me} ------------------------------------------------------------------- token do aparelho
```

- `App\Services\Auth\AppLogins`: `start` (pedido, 15 min), `pending` (o login em andamento é do app? pela marca
  `login.app` na sessão do app), `complete` (código de 48
  caracteres, **120 s**, só o hash), `exchange` (confere `BASE64URL(SHA-256(verificador))`, consome uma vez; verificador
  errado não gasta o código), `refusal` (sem conta → `conta`; o Superadmin com conta entra como administrador dela, como no site, e o token fica
  preso a essa conta; usuário bloqueado; conta aguardando plano ou
  suspensa: o app segue a regra da API, `isActive`; com a confirmação do celular obrigatória e o celular não confirmado →
  `celular`, como o `EnsurePhoneVerified` do site).
- `LoginHandoffs::complete` passa a vez para o `AppLogins` quando há login do app pendente: continua valendo "toda
  entrada passa por `LoginHandoffs::complete`".
- Tabela `app_logins` (limpa todo dia com `model:prune`).
- `LoginController::show` manda `google` e `signup` falsos no login do app (regra 4.8 e app sem cadastro). Desde
  14/11/2026, o endereço direto `/google` também não leva ao Google com um login do app pendente
  (`GoogleController::redirect` volta ao login com "Entrar com o Google não está disponível no app.").
- O desafio é obrigatório e só S256; o esquema `odsign://` não é registrado no Info.plist (o
  ASWebAuthenticationSession entrega a volta só ao app que abriu; quem interceptar o código sem o verificador não
  consegue trocá-lo).

## 2. Token do aparelho e API do app

- `api_tokens.kind`: `personal` (Configurações › API, API REST v1) ou `device` (app). `auth.token` aceita só o pessoal
  e `auth.token:device`, só o do aparelho. Configurações › API lista só os pessoais.
- Conta ou usuário parado com token do aparelho: **403 `{code: inactive}`** (o app mostra "Acesso suspenso" e continua
  conectado); o pessoal segue com 401, como antes.
- `user_devices`: um por token (nome, modelo, iOS, versão do app, token do APNs e ambiente sandbox/production). Sair
  (`DELETE /api/app/sessions/current`) apaga o token e o aparelho; token de aparelho parado há 180 dias
  (`ApiToken::DEVICE_IDLE_DAYS`) sai na limpeza diária (`model:prune`, 04:10).

Rotas em `routes/api.php` (nomes `mobile.*`, **fora do contrato público da API v1**, que só cobre `api.*`):

| Método e caminho | O que faz |
|---|---|
| `POST /api/app/sessions` | Troca o código e o verificador pelo token (20/min) |
| `DELETE /api/app/sessions/current` | Sai do app |
| `GET /api/app/me` | Pessoa (com `superadmin`: todos os módulos do Superadmin, 02/12/2026), conta, formas de envio e de autenticação disponíveis, formatos, contadores, links |
| `PUT /api/app/device` | Dados do aparelho, plataforma (`ios` ou `android`) e token do push (o mesmo token em outro aparelho é retirado de lá) |
| `GET /api/app/home` | Números do Início (`MobileEnvelopes::overview`), o que aguarda a pessoa, `recent` (desde 02/12/2026 os **Últimos envelopes**: os 5 mais recentes que a pessoa enviou ou assinou) e `usage` (`{used, limit}` do mês para o administrador de conta com limite, sem plano nem preço; senão `null`) |
| `GET /api/app/recipients` | Destinatários dos últimos envelopes (um por e-mail ou celular) |
| `POST /api/app/account-deletion` | Pedido de exclusão (um por dia vale como o mesmo; 5/min) |
| `GET /api/app/envelopes?filter=all\|action\|waiting\|completed\|drafts\|ended&q=&page=` | Lista (`MobileEnvelopes`) |
| `POST /api/app/envelopes` | Novo envelope multipart, sem campos; se o envio falhar, nada fica salvo |
| `GET /api/app/envelopes/{id}` | Detalhes (`Presenter::envelope`) + `permissions` (manage, send, resend, void, sign, audit) + `files` |
| `POST …/{id}/send`, `…/resend`, `…/void` | Ações de quem gerencia (remetente ou administrador) |
| `POST …/{id}/sign` | Link da página de assinatura da própria pessoa (`issueToken(1, keepCurrent: true)`: o link do convite continua valendo) |
| `GET …/{id}/audit-events` | Histórico (só quem gerencia) |
| `GET …/{id}/documents/{document}` | PDF do documento enviado |
| `GET …/{id}/files/signed\|original\|package` | Arquivos da conclusão (`ProofPackage`) |
| `GET /api/app/notifications?filter=&cursor=`, `GET …/summary`, `POST …/seen`, `POST …/update` | Central de notificações só com os avisos de envelopes, com `envelope_id`; abas `all` e `unread`; `action` `read`, `unread` ou `delete` com `ids` (`delete` exclui de vez, 02/12/2026), ou com `all: true` ("Marcar todas como lidas" e "Excluir lidas", que exclui só as lidas). Desde 03/12/2026 os apps mandam `delete`; o servidor ainda aceita `archive` (= `delete`), `unarchive` (nada) e `filter=archived` (vazia) só pelos builds antigos das lojas (pendência em `docs/pendencias.md`) |

Regras do app em `App\Support\MobileApp`: tipos de aviso que o app lista (`NOTIFICATION_TYPES`, os de envelopes: os de
conta, plano e cobrança falam em contratar), mensagens sem caminho de contratação (`neutral`, `neutralReason`, sem a
palavra "plano"), recusas do login, links públicos e o apple-app-site-association. O `me` não tem plano nem preço.

### Painel Super Administrador (só iPhone, 02/12/2026)

Em Configurações, a linha **Super Administrador** aparece só com `me.user.superadmin` (o `SuperadminModules::full`: todos
os módulos do Superadmin ligados para a pessoa) e abre o painel nativo: Resumo (indicadores do painel Hoje sem os de
dinheiro, o que precisa de atenção, totais e o uso do servidor), Contas (busca, Ativas/Suspensas, detalhe com os usuários,
Suspender/Reativar), Usuários (só clientes; busca, Ativos/Bloqueados, Bloquear/Desbloquear, link de nova senha, Encerrar
sessões) e Atendimento (filas, conversa, responder, Assumir/Devolver). Rotas `mobile.superadmin.*` em
`/api/app/superadmin/*` com o middleware `app.superadmin` (`EnsureAppSuperadmin`: 403 para quem não é completo e sem o
escopo por conta); o Atendimento usa os endpoints JSON do chat do site (`WhatsAppChatController`). Bloquear ou Encerrar
sessões também apaga os tokens dos aparelhos da pessoa. Sem valores em dinheiro, planos, cobranças, integrações, equipe nem
exclusão (ficam no Superadmin do site; cada detalhe tem "Abrir no site" pelo `web_url`). O Android não tem o painel.

Atendimento no iPhone como o WhatsApp (02/12/2026): sem a barra de abas na conversa, balões e checks nas cores do
WhatsApp, emojis e mensagem de voz (`.m4a`, `audio/mp4`) por `POST …/support/conversations/{id}/media`; os arquivos das
mensagens (áudio, imagem, documento) saem por `GET …/support/conversations/{id}/files/{in|out-id}` com o token do aparelho.
Mensagem nova no Atendimento (`platform.whatsapp_support`, `MobileApp::SUPERADMIN_PUSH_TYPES`) chega como push só no
iPhone do Superadmin completo, com `conversation_id` (abre a conversa ao tocar; `thread-id` `support-{id}`), pelas mesmas
regras de texto do push (sem o conteúdo enquanto a Apple não for suboperadora); não entra na central de notificações do app.

A forma de envio por destinatário segue as regras do site: e-mail pede e-mail; WhatsApp e SMS pedem celular; o código
por e-mail só com o envio por e-mail. O app confere antes (`DraftRecipient.problems`) e o servidor de novo.

## 3. Push (APNs)

No app do Android o mesmo aviso sai pelo Firebase Cloud Messaging, sempre só com o tipo do aviso
([`docs/modulos/app-android.md`](app-android.md) § 3); `PushNotifications::deliver` escolhe pela plataforma do aparelho.

- `App\Services\Push\ApnsClient`: chave .p8 com JWT ES256 (Team ID e Key ID, renovado a cada 50 min), HTTP/2
  (`api.push.apple.com` ou sandbox conforme o aparelho), tópico = Bundle ID. Credenciais lidas **na hora do envio**:
  integração `apns` (Superadmin, quando existir a tela) ou `config/mobile.php` (`IOS_TEAM_ID`, `IOS_BUNDLE_ID`,
  `APNS_KEY_ID`, `APNS_KEY` com o conteúdo do .p8, aceita `\n` ou base64, ou `APNS_KEY_PATH`).
- `PushNotifications::queue` é chamado pelo `NotificationCenter::send` para cada aviso gravado que não é informativo
  (`silent`) e é de envelope; só vai para a fila (`SendPushNotification`) se a pessoa tem aparelho com push. O texto é o
  do `NotificationCatalog::present`; `badge` = não lidas do app; `thread-id` por envelope; `apns-collapse-id` por
  aviso; dados `envelope_id`, `notification_id`, `type` (o toque abre o envelope).
- O texto passa pela Apple, que é suboperadora dos Dados do Cliente só a partir de 14/12/2026 (aviso de 30 dias do
  Acordo de tratamento de dados, documentos legais 2.7): até lá, `PushNotifications::alert` manda só o tipo do aviso
  (o `label` do catálogo, como "Destinatário assinou", e "Toque para ver no ODSign."), sem o assunto nem os nomes;
  a partir do dia (`LegalInfo::appleSubprocessor`, meia-noite de Brasília), o texto completo do sino.
- Resposta `BadDeviceToken`, `Unregistered`, `DeviceTokenNotForTopic` ou `ExpiredToken`: o token sai do aparelho (o app
  manda outro ao abrir). Sem credenciais, nada sai e nada quebra.
- O push segue a preferência "no app" de cada tipo (Configurações › Preferências de notificação): quem desliga o aviso do sino não
  recebe o push.

## 4. Universal Links

`GET /.well-known/apple-app-site-association` (registrado em `bootstrap/app.php`, fora do grupo web) responde com
`applinks` para `/envelopes/*` (menos `/baixar/*` e `/documentos/*`) e `/notificacoes`, e `webcredentials`, a partir de
`IOS_TEAM_ID` + `IOS_BUNDLE_ID`; sem o Team ID, 404. O app declara `applinks:app.odsign.com.br` nos entitlements. Os
links de assinatura (`/assinar`, `/s/`) **não** abrem no app: o signatário segue no navegador.

## 5. Exclusão de conta pelo app

`POST /api/app/account-deletion` registra `account_deletion_requested` no log, avisa os Superadmins com o módulo Contas
(`platform.account_deletion`, com link para a conta) e manda à pessoa o e-mail "Recebemos o seu pedido" pelo
`Notifier::plain`. A equipe confere e exclui pelo Superadmin; documentos assinados e trilhas seguem o prazo legal
(Política de privacidade). No sino do site o aviso usa o ícone `Trash2` (mapa do `NotificationItem.vue`).

## 6. Código em `ios/`

| Pasta | Conteúdo |
|---|---|
| `ODSignCore/` | Pacote Swift só com Foundation: modelos da API (`Models`), cliente (`API/APIClient`, erros em português, multipart), PKCE e SHA-256 puro (`Auth`), regras e textos (`Domain`: situações, formas de envio e de autenticação, telefone igual ao `App\Support\Phone`, datas em pt-BR), dados de exemplo e servidor falso (`Mock`). Testes com as respostas reais da API em `Tests/ODSignCoreTests/Fixtures`. |
| `ODSign/App` | Entrada, `AppModel` (sessão, navegação, push, Face ID), Keychain, configuração. |
| `ODSign/Design` | Liquid Glass do iOS 26 (05/12/2026, § Design abaixo): `Theme` (a paleta do ODSign em claro e escuro, as cores de situação, raios e margens), `Glass` (o vidro com o equivalente de antes no iOS 17 e 18: `actionButton`, `toolbarProminent`, `CloseButton`, `GlassGroup`, `minimizingTabBar`), `Components` (selos de situação, progresso, avatar, ícone em bloco, cabeçalho de seção, estado vazio, aviso, aviso rápido no vidro e a confirmação no alerta do sistema), `Controls` (campo de texto, caixas do código, chips de filtro e o estado pressionado das linhas), telas do sistema (Safari, compartilhar, scanner, PDF). |
| `ODSign/Features` | Login (`Login/`: boas-vindas com o painel de opções `WelcomeView`, entrar, criar conta, nova senha, Apple e Google, verificação em duas etapas `TwoFactorView`; `AuthComponents` com a moldura, os campos, os botões de vidro, o fundo do site e as peças das telas de código; [`app-login.md`](app-login.md) › Telas), Início, Envelopes (lista, detalhes, anular, histórico), Enviar (documentos, destinatários, contatos), Notificações (Todas e Não lidas; deslizar para lida ou não lida e para Excluir, e Excluir lidas no menu, sempre com a janela de confirmação antes; excluir é definitivo, sem Arquivar), Conta (Face ID, notificações, ajuda, sair, excluir). |
| `ODSign/Resources` | Catálogo (ícone do app claro/escuro/tingido, logotipos, o símbolo claro e escuro, as cores com a variante escura e, em `Icons`, só a marca do WhatsApp, gerada por `scripts/icons/build.mjs`, com a licença do Bootstrap Icons), `PrivacyInfo.xcprivacy`. |
| `ODSign/Supporting` | Entitlements (push e associated domains; Info.plist gerado pelo XcodeGen). |
| `ODSignTests`, `ODSignUITests` | Testes no simulador (estado do app; telas com os dados de exemplo e as capturas da loja). |
| `scripts/brand.php` | Gera logotipos, cores e ícone do app a partir dos arquivos do site (os ícones vêm do gerador do app web). |
| `scripts/asc.php` | Bundle ID, capacidades, certificado e perfil pela API do App Store Connect, e os secrets do GitHub. |
| `scripts/ci/` | Seleção do Xcode, simulador com barra de status limpa, assinatura no runner, nomes das capturas. |
| `metadata/` | Textos da página da App Store, notas para a revisão e respostas de privacidade. |

### Design (Liquid Glass do iOS 26, 05/12/2026)

Só o app do iPhone (o Android segue no Material 3 de 04/12/2026, [`app-android.md`](app-android.md) › Design). O app usa
os componentes do próprio iOS, que ganham o Liquid Glass sozinhos no iOS 26 (barra de abas, barras de navegação e de
ferramentas, busca, folhas, alertas, menus e o teclado), sem aparência própria nas barras nem fundo próprio nas folhas;
no iOS 17 e 18 os mesmos componentes ficam no estilo de antes do sistema.

- **Cores**: só a paleta do ODSign (`Theme`: o ultramar `#2F4BE3` no `AccentColor`, no escuro `#5F78F0`, a mistura com
  o azul claro do logotipo; tinta, azul claro e as cores de situação), com os fundos, textos e separadores do sistema;
  nada de hex solto nas telas (só no `Theme.swift` e no catálogo, gerado por `scripts/brand.php`).
- **Claro e escuro** pela escolha do iPhone. As boas-vindas ficam sempre no escuro (o fundo do topo do site) e o que
  abre por cima delas segue o iPhone (`systemColorScheme()`); a faixa do Início fica no ultramar nos dois modos.
- **Fonte**: SF Pro, a do sistema, nos estilos de texto do iOS (`.largeTitle` a `.caption`), com Dynamic Type; números
  com `monospacedDigit`. A Google Sans Flex saiu do app.
- **Ícones**: SF Symbols (`Image(systemName:)` e `Label`; `symbol` nos tipos do núcleo: situação, forma de envio,
  autenticação e aviso). Só a marca do WhatsApp segue no catálogo (`Icons`, pelo gerador do app web, `ios` no
  `scripts/icons/map.json`); o Google com o logotipo dele e a Apple com o `apple.logo`.
- **Vidro** (`Design/Glass.swift`), sempre dentro de `if #available(iOS 26.0, *)` e com o equivalente de antes:
  `actionButton(.primary)` (`.glassProminent`; antes, a cápsula cheia), `.secondary` e `.neutral` (`.glass`; antes, a
  cápsula com borda) e `.destructive`; `toolbarProminent()` (Enviar, Salvar e Anular no vidro colorido da barra);
  `CloseButton` (o X redondo dos painéis); `GlassGroup` (vidros vizinhos que se fundem); `minimizingTabBar()` (a barra
  de abas recolhe ao rolar). O vidro fica só no que flutua sobre o conteúdo (botões, o aviso rápido, o campo do
  Atendimento), nunca em listas ou cartões.
- **Telas**: lista e formulário do sistema (`List` agrupada ou simples, `Form`); título grande nas abas e centralizado
  nas telas abertas a partir delas; os filtros em chips (`ChipBar`) como primeira linha da lista; deslizar e o menu de
  contexto nas notificações; estados vazios por `EmptyStateView`; o envio em folha, com Fechar (X) e Enviar na barra,
  aberto pelo botão da faixa do Início ou pelo + de Envelopes. Tocar na aba aberta volta ao começo dela; a conversa do
  Atendimento esconde a barra de abas.
- **Janelas**: confirmações no alerta do sistema (`DialogRequest` em `AppModel.dialog`, `.dialogAlert`); descartar o
  envio e remover o destinatário no `confirmationDialog`; anular e o destinatário em folha com o formulário do sistema;
  aviso rápido no vidro, no topo (`ToastView`, com a resposta tátil).
- **Telas de código** (código por SMS do cadastro, código por e-mail da nova senha e a verificação em duas etapas,
  `TwoFactorView`, [`app-login.md`](app-login.md) › Verificação em duas etapas): o símbolo grande na primária, o
  título, o texto com o celular ou o e-mail mascarado em destaque, seis caixas (`VerificationCodeField`, preenchimento
  automático do código da SMS e colar), o botão principal no vidro, "Reenviar código" com a contagem e "Tentar de outra
  forma" no cartão agrupado do sistema.
- **Atendimento**: a conversa mantém as cores do WhatsApp (decisão de 02/12/2026), nos tons claro e escuro dele, com o
  campo da mensagem e o botão de enviar no vidro.
- **Toque e acessibilidade**: resposta tátil ao enviar, nos filtros, nas escolhas e no erro do destinatário; botões só
  de ícone com o nome em português para o VoiceOver; tudo segue o tamanho de texto do iPhone.

Modo de demonstração: com o argumento `-ODSignMock` o app usa o `MockTransport` (sem rede nem login), base dos testes
de interface e das capturas; `-ODSignWelcome` abre nas boas-vindas e `-ODSignDark` força o modo escuro (capturas de
conferência 90 a 96, fora da loja).

Contrato entre o servidor e o app: `tests/Feature/MobileAppFixturesTest.php` confere as respostas e, com
`MOBILE_FIXTURES_OUT=ios/ODSignCore/Tests/ODSignCoreTests/Fixtures`, grava os JSON que os testes do núcleo decodificam.
Mudou um campo da API do app: rode com a variável e os testes do núcleo.

## 7. Testes

- Servidor: `tests/Feature/MobileAppLoginTest.php` (login, PKCE, uso único, prazo, recusas),
  `MobileAppApiTest.php` (envio sem campos, listas, assinar agora, reenviar, anular, arquivos, notificações só de
  envelopes, push com JWT conferido e token morto, Universal Links, tokens que não se cruzam, conta suspensa, exclusão,
  recentes, nada de plano) e `MobileAppFixturesTest.php`; o novo aviso da equipe em `NotificationCenterTest.php`.
- Núcleo (Linux): `docker run --rm -v "$PWD/ios/ODSignCore":/pkg:ro swift:6.2-noble bash -c 'cp -r /pkg /tmp/p && cd /tmp/p && swift test'`.
- App (macOS, CI): testes de unidade e de interface no simulador (`.github/workflows/ios.yml`).

## 8. Publicação (passo a passo)

1. **Conta Apple Developer como organização** (a empresa que opera o ODSign; precisa do número D-U-N-S, gratuito, alguns dias) e o
   pagamento anual.
2. **Chave da API do App Store Connect** (Usuários e acesso › Integrações › chave de equipe, papel Admin): baixar o
   `AuthKey_XXXX.p8` (uma única vez).
3. `export ASC_KEY_ID=… ASC_ISSUER_ID=… ASC_KEY_PATH=…/AuthKey_XXXX.p8` e, na raiz do repositório:
   `php ios/scripts/asc.php check`, `bundle`, `certificate`, `profile` e `secrets --gh` (grava os secrets e a variável
   `IOS_TEAM_ID` no GitHub; sem `--gh`, mostra os nomes para criar à mão).
4. **App no App Store Connect** (Apps › + › Novo app, Bundle ID `br.com.odsign.app`, SKU `odsign-ios`): a API não cria.
5. **Chave do push** (Certificates, Identifiers & Profiles › Keys › APNs): no `.env` de produção, `IOS_TEAM_ID`,
   `APNS_KEY_ID` e `APNS_KEY`; depois `php artisan config:clear` e `optimize`. O mesmo `IOS_TEAM_ID` liga o
   apple-app-site-association. A chave do ODSign ("ODSign Push", desde 27/11/2026) é só de **produção** (o ambiente do
   TestFlight e da App Store) e restrita ao tópico `br.com.odsign.app` (a Apple só deixa restringir o tópico com um
   ambiente; assim ela não envia para outros apps da equipe); o teste de Superadmin › Integrações usa produção.
6. **GitHub Actions** › iOS › Run workflow › `testes`: confere a compilação, os testes e baixa as capturas (artefato
   `capturas-app-store`). Depois `testflight`: o build aparece no TestFlight em 5–30 min; instalar no iPhone e testar.
   **Codemagic** (alternativa ao `testflight`, desde 30/11/2026, na conta pessoal do Codemagic, ao lado do app do
   Orvya, da mesma empresa): app `odsign` ligado ao repositório, workflow `ios-app-store` do `codemagic.yaml`
   (XcodeGen, perfil "ODSign App Store", número do build acima do último do App Store Connect e envio sem mandar
   para a revisão). Credenciais só no Codemagic: integração Developer Portal "ODSign App Store Connect" (chave da
   API) e, em Code signing identities, o certificado Apple Distribution `odsign_distribution_cm` (gerado pelo
   Codemagic, que guarda a chave) e o perfil `odsign_app_store` (buscado da Apple). O perfil "ODSign App Store" leva
   os dois certificados, o do GitHub Actions e o do Codemagic (`asc.php profile --extra-certificates=6D95LLJ3D9`);
   ao gerar de novo, atualizar o secret `IOS_PROFILE_BASE64` e buscar o perfil de novo no Codemagic.
7. **Página do app** com os textos de `ios/metadata/pt-BR`, as capturas, as respostas de privacidade
   (`ios/metadata/privacidade.md`), a classificação etária, a conta de demonstração e as notas de
   `ios/metadata/revisao.md`; **Enviar para revisão**. A conta de demonstração sai de
   `php artisan ios:review-account` (rodar de novo antes de cada envio: deixa um documento aguardando a assinatura do
   revisor; a saída com a senha vai para `ios/signing/revisao-apple.txt`, fora do git).
   **Atualizações pelo GitHub Actions** (07/12/2026, iOS › Run workflow, no Linux): `situacao` mostra versões, builds e
   envios (só leitura); `preparar` (versão, build e o id da execução com as capturas) cria a versão com a descrição, as
   novidades "Versão X.Y.Z" de `textos.md`, as notas de `revisao.md` e as capturas, sem enviar; `revisao` (versão e
   build) envia para a Apple. O lançamento é sempre manual. Renovando só a conta (sem `--senha`), não grave a saída por
   cima do `revisao-apple.txt`, que guarda a senha.
8. Depois de publicado: `IOS_APP_STORE_ID` no `.env` (link "Baixar o app") e a página da central de ajuda.

## Resumo das regras

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

App do iPhone (`ios/`, desde 14/11/2026; estratégia e regras da App Store em `docs/estrategia-app-ios.md`, técnica em `docs/modulos/app-ios.md`, comandos em `ios/README.md`): SwiftUI, iOS 17+, só iPhone, claro e escuro pelo sistema; núcleo `ios/ODSignCore` só com Foundation (modelos, cliente, PKCE, telefone igual ao `App\Support\Phone`, dados de exemplo; testes no Linux com `docker run swift:6.2-noble`), projeto pelo XcodeGen (`ios/project.yml`, `.xcodeproj` fora do git) e marca por `php ios/scripts/brand.php` (logotipos, cores e ícone do app de `06-icone-app`); Liquid Glass do iOS 26 desde 05/12/2026 (componentes do sistema, SF Pro com Dynamic Type e SF Symbols; só a paleta do ODSign como cor, em `Theme.swift`; o vidro próprio em `Design/Glass.swift`; só a marca do WhatsApp pelo gerador do app web, `node scripts/icons/build.mjs`, "ios" no `scripts/icons/map.json`). É complemento gratuito de serviço B2B (regra 3.1.3(c); a 3.1.3(f) não cobre mais assinatura eletrônica): nada de plano, preço, teste grátis, cadastro ou compra no app nem nas respostas da API do app (`MobileApp::neutral`/`neutralReason`). Login do app pelo navegador do sistema com PKCE (`/app/entrar` → login de sempre, sem Google e sem cadastro → `odsign://entrar?code=`): `AppLogins`, chamado pelo `LoginHandoffs::complete`, troca o código de 120 s em `POST /api/app/sessions` por token do aparelho (`api_tokens.kind = device`, `auth.token:device`; o token pessoal não abre o app e vice-versa; conta parada = 403 `inactive`, sem desconectar). API do app em `/api/app/*` (nomes `mobile.*`, fora do contrato da API v1), conferida e gravada como fixtures do núcleo pelo `MobileAppFixturesTest` (`MOBILE_FIXTURES_OUT`). Push = o aviso de envelope do sino (`MobileApp::NOTIFICATION_TYPES`, não informativo, preferência "no app") por `PushNotifications`/`ApnsClient` (credenciais lidas na hora: integração `apns` ou `IOS_TEAM_ID`/`APNS_*`), só com o tipo do aviso até a Apple valer como suboperadora (`LegalInfo::appleSubprocessor`, 14/12/2026, documentos legais 2.7); Universal Links pelo `/.well-known/apple-app-site-association` (com `IOS_TEAM_ID`); Excluir minha conta é pedido à equipe (`platform.account_deletion`). Conta da revisão da Apple: `php artisan ios:review-account` (`ReviewAccount`; marca `accounts.settings.app_review`, cortesia, exemplos com destinatários em example.com e os e-mails retidos; rodar de novo antes de cada envio; saída com a senha só em `ios/signing/`). CI em `.github/workflows/ios.yml` (núcleo no Linux a cada push; simulador, capturas e TestFlight no `macos-26` só por disparo manual ou tag `ios-v*`); ou o build de envio pelo Codemagic, `codemagic.yaml`, na conta pessoal por exceção do dono); certificado e perfil sem Mac por `php ios/scripts/asc.php` (arquivos em `ios/signing/`, fora do git). Mudou a API do app = fixtures + testes do núcleo; tela nova = APIs do iOS 17, e as do iOS 26 só dentro de `if #available(iOS 26.0, *)` com o equivalente de antes (o app só compila no CI).
