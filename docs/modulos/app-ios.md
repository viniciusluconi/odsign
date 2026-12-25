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
  preso a essa conta; usuário bloqueado; conta
  suspensa pela equipe: o app segue a regra da API, `isActive`; com a confirmação do celular obrigatória e o celular não confirmado →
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

- `api_tokens.kind`: `personal` (Configurações › API e automações, API REST v1) ou `device` (app). `auth.token` aceita só o pessoal
  e `auth.token:device`, só o do aparelho. Configurações › API e automações lista só os pessoais.
- Conta suspensa pela equipe ou usuário bloqueado, com token do aparelho: **403 `{code: inactive}`** (o app mostra "Acesso suspenso" e continua
  conectado); o pessoal segue com 401, como antes.
- `user_devices`: um por token (nome, modelo, iOS, versão do app, token do APNs e ambiente sandbox/production). Sair
  (`DELETE /api/app/sessions/current`) apaga o token e o aparelho, como a troca da senha faz com os outros aparelhos
  (`App\Services\Auth\UserSessions`, 22/12/2026); token de aparelho parado há 180 dias (`ApiToken::DEVICE_IDLE_DAYS`) sai na
  limpeza diária (`model:prune`, 04:10).

Rotas em `routes/api.php` (nomes `mobile.*`, **fora do contrato público da API v1**, que só cobre `api.*`):

| Método e caminho | O que faz |
|---|---|
| `POST /api/app/sessions` | Troca o código e o verificador pelo token (20/min) |
| `DELETE /api/app/sessions/current` | Sai do app |
| `GET /api/app/me` | Pessoa, conta, formas de envio e de autenticação disponíveis, formatos, contadores, links |
| `PUT /api/app/device` | Dados do aparelho, plataforma (`ios` ou `android`) e token do push (o mesmo token em outro aparelho é retirado de lá) |
| `GET /api/app/home` | Números do Início (`MobileEnvelopes::overview`), o que aguarda a pessoa, `recent` (desde 02/12/2026 os **Últimos envelopes**: os 5 mais recentes que a pessoa enviou ou assinou) e `usage` (`{used, limit}` do mês para o administrador de conta com limite, sem plano nem preço; senão, e com o excedente ligado, `null`) |
| `GET /api/app/recipients` | Destinatários dos últimos envelopes (um por e-mail ou celular) |
| `POST /api/app/account-deletion` | Pedido de exclusão (um por dia vale como o mesmo; 5/min) |
| `GET /api/app/envelopes?filter=all\|action\|waiting\|completed\|drafts\|ended&q=&page=` | Lista (`MobileEnvelopes`) |
| `POST /api/app/envelopes` | Novo envelope multipart, sem campos; se o envio falhar, nada fica salvo. Com o cabeçalho `Idempotency-Key`, a nova tentativa do mesmo envio devolve o envelope que já saiu (200), por 24 h (`SendOnce`; o mesmo em Usar modelo) |
| `GET /api/app/envelopes/{id}` | Detalhes (`Presenter::envelope`) + `permissions` (manage, send, resend, void, sign, audit) + `files` |
| `POST …/{id}/send`, `…/resend`, `…/void` | Ações de quem gerencia (remetente ou administrador). O `resend` que ninguém recebeu ainda, com o canal fora, responde `422` com o motivo (`docs/integracoes/mail.md`) |
| `POST …/{id}/sign` | Link da página de assinatura da própria pessoa (`issueToken(1, keepCurrent: true)`: o link do convite continua valendo) |
| `GET …/{id}/audit-events` | Histórico (só quem gerencia) |
| `GET …/{id}/documents/{document}` | PDF do documento enviado |
| `GET …/{id}/files/signed\|original\|package` | Arquivos da conclusão (`ProofPackage`) |
| `GET /api/app/notifications?filter=&cursor=`, `GET …/summary`, `POST …/seen`, `POST …/update` | Central de notificações só com os avisos de envelopes, com `envelope_id`; abas `all` e `unread`; `action` `read`, `unread` ou `delete` com `ids` (`delete` exclui de vez, 02/12/2026), ou com `all: true` ("Marcar todas como lidas" e "Excluir lidas", que exclui só as lidas). Desde 03/12/2026 os apps mandam `delete`; o servidor ainda aceita `archive` (= `delete`), `unarchive` (nada) e `filter=archived` (vazia) só pelos builds antigos das lojas (pendência em `docs/pendencias.md`) |

Desde 16/12/2026 a API do app tem também Meu perfil, Segurança (senha e verificação em duas etapas), pastas, modelos,
contatos, relatórios, `me.features`, `links.plan` e o `POST /envelopes` no modo WhatsApp: o contrato e o que cada tela faz
estão em [`app-menu-e-configuracoes.md`](app-menu-e-configuracoes.md).

Regras do app em `App\Support\MobileApp`: tipos de aviso que o app lista (`NOTIFICATION_TYPES`, os de envelopes: os de
conta, plano e cobrança falam em contratar), mensagens sem caminho de contratação (`neutral`, `neutralReason`, sem a
palavra "plano"), recusas do login, links públicos e o apple-app-site-association. O `me` leva o `links.plan` e o nome do
plano nos itens com cadeado só para o Android: o iPhone não os mostra e tira o plano das mensagens que o servidor escreve
como no site (`PlainText.withoutPlan`, 23/12/2026). O `AppStoreTextsTest` confere que nenhuma tela dele fala em plano, preço
ou compra.

O app não tem painel do Superadmin (o do iPhone, de 02/12/2026, saiu em 07/12/2026, com as rotas `/api/app/superadmin/*` e o
campo `me.user.superadmin`; sem o campo, as versões 1.2.0 e 1.3.0 escondem o painel): o Superadmin é só no site, e quem é
Superadmin usa o app como administrador da própria conta.

A forma de envio por destinatário segue as regras do site: e-mail pede e-mail; WhatsApp e SMS pedem celular; o código
por e-mail só com o envio por e-mail. Destinatário novo começa no WhatsApp, quando disponível para a conta (senão, e-mail), e
no Link pessoal, e as formas de autenticação indisponíveis não aparecem (08/12/2026, `Capabilities.defaultChannel` e
`visibleMethods`; o mesmo no Android). O app confere antes (`DraftRecipient.problems`) e o servidor de novo.

### Regras comuns aos dois apps (22/12/2026)

As regras ficam nos dois núcleos (`ios/ODSignCore` e `android/core`), com os mesmos testes; as telas só ligam.

- **Celular:** o número guardado (dígitos com o código do país) entra no campo por `PhoneNumber.editable`: o brasileiro com a
  máscara e o de outro país com o "+", como o `phoneFieldValue` do site. Vale nos recentes, nos contatos, nos papéis do modelo
  e na agenda do aparelho; sem o "+", o servidor leria o número como brasileiro. Ao digitar, a máscara nunca tira o cursor do
  lugar: no Android, ele fica atrás dos mesmos algarismos (`PhoneField`); no iPhone, em que trocar o texto leva o cursor para o
  fim, a correção no meio fica como foi digitada (`PhoneNumber.typing(_:previous:)`). Com o celular completo, o algarismo a mais
  é ignorado.
- **Caixas do código** (`OneTimeCode`): o cursor não aparece nelas, então cada algarismo entra no fim, também depois de um toque
  no meio, e colar um código inteiro troca o que havia.
- **Texto** (`PlainText`): o nome do arquivo e o que vai no envio saem com o acento junto da letra (NFC), porque o arquivo do iPhone ou
  do Mac pode vir com ele separado, e a busca não o acharia; os limites (assunto, motivos) contam como o servidor, em que um emoji
  usa vários caracteres, e o corte não parte uma letra.
- **O envelope em montagem** mora no pedido de abrir Preparar (`NewEnvelopeRequest`), e não na tela. O modo dele (o envio padrão
  ou o Aceite via WhatsApp) é o único que vale para a tela, as conferências e o formulário, também em Enviar outro documento.
- **Rascunho:** quem pode enviar vê, no envelope, "Continue este rascunho no site.", com Abrir no site (Preparar, no navegador do
  app; `EnvelopeDetail.draftAddress`); ao voltar, o envelope é lido de novo (23/12/2026).
- **Tamanho do envio:** as conferências antes de enviar somam os documentos e avisam acima do limite de um pedido
  (`max_total_mb` das capacidades: 30 MB; sem ele, no servidor que ainda não informa, 28). A recusa por tamanho (413) vem do
  servidor web, antes do app, e tem texto próprio.
- **Envio em curso:** o X, o Descartar, o voltar do Android e o formulário ficam desativados, porque o que está na tela é o que
  está saindo. Se a tela fechar por outro motivo (a sessão que caiu) ou a pessoa sair de Usar modelo, o envio termina assim
  mesmo e um aviso diz como terminou. Na confirmação, os contadores ainda atualizam, mas Enviar outro documento já está livre.
  No iPhone, Enviar espera todas as fotos escolhidas chegarem, também as de duas escolhas seguidas.
- **O que chega de fora do app** (`Arrivals`: o arquivo do Compartilhar, o link e o aviso tocado) espera a conta carregar, a
  pessoa entrar, a conta ser reativada ou o envio em curso terminar. Com Preparar aberto, o arquivo entra no envelope em
  montagem, e o link ou o aviso pergunta antes de descartar (Descartar e abrir). O arquivo que chegou no meio de um envio é de
  outro envelope: se o envio falha, ele espera este sair ou fechar, e nunca abre para outra pessoa que entre depois (o dono é
  quem usou o app por último, também com o app aberto sem rede). Enquanto espera, Preparar diz o nome dele e que abre depois;
  compartilhado de novo, ele não entra no envelope aberto.
- **Aberto sem rede:** o app entra sem a conta, e o `ensureAccount` a carrega quando a rede volta: ao carregar o Início (também
  ao puxar para atualizar), ao abrir a gaveta e ao voltar para o app. As opções de entrar que não vieram são lidas de novo ao
  abrir o painel da entrada.
- **Listas com páginas** (`PagedList`: envelopes, contatos, modelos, notificações e a busca): a página seguinte vem ao chegar
  perto do fim, uma vez só; a resposta de outra lista (outra situação, aba ou busca) é descartada; sem resposta boa aparece só
  o erro, com o Tentar de novo, nunca o "Nenhum … ainda". Ao voltar de um envelope ou de um modelo, a lista vem de novo (até 5
  páginas) e a pessoa continua onde estava, com o resto emendado depois do último item que veio de novo (o que mudou e subiu
  para o topo não leva os outros junto); o envelope aberto que já não é da situação sai dela; puxar para atualizar recomeça do topo. A busca começa vazia ao
  ser aberta de novo. Sair da tela ou trocar de lista antes da
  resposta não é erro, e a lista que a tela quer segue carregando até a resposta dela.
- **Preencher com IA** (24/12/2026, [`anthropic.md`](../integracoes/anthropic.md) › Nos apps do celular): a pergunta aberta sai do
  `AiFillModel` do envelope em montagem (`isAsking`), que espera a última foto, o fim de outra leitura e o que estiver por cima da
  tela. Descartar o envelope ou enviar com a IA lendo para a leitura. No iPhone, `-ODSignAi` e `-ODSignFile` (com `-ODSignMock`)
  abrem o app já na pergunta.
- **Papel de quem assina** (24/12/2026): Assina como, no destinatário, com os nomes de `me.sign_roles`; testemunha liga o Pedir CPF/CNPJ.
- **Usar modelo:** cada pessoa vai com o `id` do papel que ocupa. No modelo só com o documento, sem papéis, a tela pergunta quem
  recebe (de 1 a 50 pessoas, com o Adicionar destinatário), e essas vão sem `id`.
- **Bloqueio pela biometria:** fica acima de tudo, também do que o app apresenta por cima (Preparar, folhas, confirmações,
  menus e a prévia do documento); o que a pessoa digitou volta ao desbloquear. No iPhone é uma janela própria (`LockWindow`);
  no Android, as janelas saem de cena enquanto ele dura (`LocalAppLocked`, `FullScreenDialog`), e o que está atrás some também
  para o leitor de tela. Com o bloqueio ligado, a miniatura dos apps recentes não mostra a tela.
- **Sessão encerrada no servidor:** a entrada diz "Sua sessão terminou. Entre de novo." e o envelope em montagem fica na memória
  do app até a mesma pessoa entrar; Sair ou entrar com outra pessoa o descarta.
- **Sair da conta** vale na hora, com ou sem rede: o aparelho esquece a conta e desliga o push nele mesmo
  (`unregisterForRemoteNotifications`; `deleteToken` no Firebase). A sessão que falta encerrar no servidor fica guardada, cifrada
  (`EndedSession`), e o app repete o `DELETE /sessions/current` dela ao abrir, ao voltar para o app e ao entrar de novo, até o
  servidor confirmar.
- **O que fica no aparelho:** os documentos da prévia e do compartilhar saem ao sair da conta e ao abrir o app, e, no iPhone, a
  cópia do arquivo aberto de outro app sai logo depois de lida; as respostas da API não vão para o cache do sistema. A chave do
  autenticador e os códigos de recuperação copiados são marcados como sensíveis no Android e, no iPhone, ficam só no aparelho e
  por 2 minutos (`SecretClipboard`).
- **Nome do arquivo gravado** para a prévia e o compartilhar (`FileNames.onDisk`): sem os sinais que o sistema não aceita e
  cortado em 200 bytes, com a extensão; a tela segue com o nome inteiro.
- **Envio sem resposta:** o pedido que não saiu (`offline`) e a resposta que não chegou (`noAnswer`: tempo esgotado ou conexão
  que caiu depois do envio) são erros diferentes. No envio de um envelope, o segundo diz que ele pode ter saído e manda
  conferir em Envelopes (`sendingMessage`). Os envios esperam 180 s em qualquer tamanho, porque o servidor converte o Word
  antes de responder; o resto, 30 s. Cada envio leva o cabeçalho `Idempotency-Key` (`SendKey`): a mesma chave nas novas
  tentativas do mesmo envelope, outra quando algo muda nele. Com ela, o servidor devolve o envelope que já saiu, em vez de criar
  outro (`SendOnce`).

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
- Falha passageira (sem conexão, 429, 5xx ou o token de acesso vencido; também no Android): `PushUnavailable`, e o aviso é
  tentado de novo até 3 vezes (10 s e 1 min depois). É um trabalho por aparelho na fila (`SendPushNotification`, 23/12/2026),
  para a repetição não chegar a quem já recebeu. A credencial recusada não se repete. No fim das tentativas fica só o log, e o
  aviso continua na central do app.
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
| `ODSign/Design` | O desenho do app web no iPhone (16/12/2026, § Design abaixo): `Theme` (os papéis de cor de `resources/css/palette.css`, claro e escuro, as formas do M3 e o respiro das páginas; o único lugar com hex), `Buttons` (pílulas preenchida, tonal, contornada, de texto e de perigo; botão de ícone de 40 com o número), `Fields` (campo contornado com o rótulo na borda, caixas do código, busca em pílula, botões segmentados, abas de página, escolha única, interruptor e linha de navegação), `Components` (título da página, cartões de conteúdo e de destaque, chip de situação, aviso, avatar, ícone em círculo, logotipo, indicador linear, estado vazio, aviso rápido, confirmação no alerta do sistema, `workspacePage()` e o gesto de voltar com a barra escondida), telas do sistema (Safari, compartilhar, scanner, PDF). |
| `ODSign/Shell` | A área da conta: `RootView` (sessão, abertura, acesso suspenso e bloqueio), `WorkspaceView` (gaveta, cabeçalho único, a página da gaveta com as telas empilhadas no `NavigationStack`, Preparar em tela cheia e o Safari do app; `DrawerContainer`, a gaveta própria no estilo do app do Claude, que avisa quando terminou de fechar) e `DrawerView` (o menu lateral do web, com os itens do site desde 16/12/2026). |
| `ODSign/Features` | Entrada (`Auth/`: boas-vindas com o painel embutido das opções `WelcomeView`, entrar, criar conta, nova senha, Apple e Google, verificação em duas etapas `TwoFactorView`; `AuthLayout` com a moldura do `AuthLayout` do web, as ações no pé e as peças das telas de código; [`app-login.md`](app-login.md) › Telas), Início (`Home/`, com a área de envio e o Assinar), Envelopes (lista da situação ou da pasta, envelope, anular, histórico), Busca, Preparar (`Prepare/`: documentos, destinatários com o editor em folha, contatos, enviado; no modo WhatsApp, um documento, cada pessoa pelo celular e "Só o CPF" ou "CPF e foto do documento"), Notificações (Todas e Não lidas; deslizar e o toque longo para lida ou não lida e para Excluir, e Excluir lidas no ⋮, com a janela de confirmação antes de excluir; excluir é definitivo, sem Arquivar), o menu do site (`Menu/`: Aceite via WhatsApp, Modelos com o Usar modelo, Contatos e Relatórios com o Swift Charts), Configurações (`Settings/`: Meu perfil editável e Segurança completa em `AccountSettingsViews`, notificações do aparelho, ajuda, Sair e Excluir minha conta). |
| `ODSign/Resources` | Catálogo (ícone do app claro/escuro/tingido, logotipos, o símbolo claro e escuro, as cores com a variante escura e, em `Icons`, só a marca do WhatsApp, gerada por `scripts/icons/build.mjs`, com a licença do Bootstrap Icons), `PrivacyInfo.xcprivacy`. |
| `ODSign/Supporting` | Entitlements (push e associated domains; Info.plist gerado pelo XcodeGen). |
| `ODSignTests`, `ODSignUITests` | Testes no simulador (estado do app; telas com os dados de exemplo e as capturas da loja). |
| `scripts/brand.php` | Gera logotipos, cores e ícone do app a partir dos arquivos do site (os ícones vêm do gerador do app web). |
| `scripts/asc.php` | Bundle ID, capacidades, certificado e perfil pela API do App Store Connect, e os secrets do GitHub. |
| `scripts/ci/` | Seleção do Xcode, simulador com barra de status limpa, assinatura no runner, nomes das capturas. |
| `metadata/` | Textos da página da App Store, notas para a revisão e respostas de privacidade. |

### Design (o layout do app web, 16/12/2026)

Desde 16/12/2026 (decisão do dono, no lugar do Liquid Glass de 05/12/2026) as telas do iPhone são refeitas **no layout do
app web**, com a especificação comum aos dois apps em [`docs/design-system.md`](../design-system.md) › Apps do celular, e
a composição do SwiftUI. Só o app do cliente: nada do Superadmin, e nada de Plano e cobrança (23/12/2026; saiu antes de a
versão 1.5.0 ir para a App Store, pela regra 3.1.3).

- **Cores**: só os papéis de `palette.css`, claro e escuro pela aparência do iPhone (`-ODSignDark` força o escuro nas
  capturas), em `Theme.swift` com `UIColor { traits in … }`: primary `#2f4be3` (no escuro só como fundo), o
  contêiner do primary, o `--accent-600` para texto e ícones no primary (o azul claro no escuro), canvas (fundo das
  telas e do cabeçalho), card (cartões, gaveta, folhas), as superfícies, on-surface e on-surface-variant, outline
  (campos), outline-control (botão contornado, chips, área de envio), outline-variant (linhas; os cartões não têm borda) e as
  situações (cor, contêiner e tinta). Nada de hex fora do `Theme.swift` e do catálogo; o tint do app é o
  `Theme.accent`.
- **Fonte**: SF Pro com Dynamic Type nos estilos do iOS (título da página no `.title2`, texto 14/20 no `.subheadline`,
  12/16 no `.caption`); números com `monospacedDigit`.
- **Ícones**: SF Symbols sempre em contorno; o único preenchido é o `paperplane.fill` do Enviar documento (gaveta,
  Envelopes e Enviar para assinatura), como o `SendFilled` do web; nas ações de deslizar, onde o sistema preenche
  sozinho, pelo `OutlineLabel`. A marca do WhatsApp segue no catálogo (`Icons`), o Google com o logotipo dele e a Apple
  com o `apple.logo`.
- **Cabeçalho único** (`AppHeader`, fora da pilha de navegação): uma barra de 56 no canvas, sem título, em todas as telas
  da conta: à esquerda o Menu (`menu-button`; nas telas empilhadas, a seta Voltar, `header-back`) e o símbolo (que leva
  ao Início); à direita Pesquisar (`header-search`), Notificações com o número de não vistas (`header-notifications`)
  e o avatar com o menu do perfil do sistema (`Menu`, `header-profile`: o nome e o e-mail, Meu perfil, Segurança,
  Notificações, Central de ajuda e Sair). Botões de ícone de 40 com 48 de toque. A barra do sistema fica escondida nas
  telas da conta (`workspacePage()`), com o gesto da borda para voltar ligado de novo (`PopGestureEnabler`).
- **Gaveta** (`DrawerContainer` e `DrawerView`): própria, porque o iOS não tem gaveta do sistema; a página desliza para
  a direita junto com a gaveta e escurece na mesma proporção, como no app do Claude no iPhone. Abre pelo Menu e pelo
  gesto da borda esquerda (só na página da gaveta; nas telas empilhadas a borda volta), fecha no fundo escurecido,
  arrastando para a esquerda e ao escolher um item. No arrasto, a gaveta e a página acompanham o dedo (de onde estiverem)
  e, ao soltar, terminam o caminho numa mola sem repique; com Reduzir movimento, uma transição curta, sem a mola. A
  escolha de um item fecha a gaveta primeiro e só troca a página quando ela termina de fechar (`AppModel.fromDrawer` e
  `drawerDidClose`, chamado pelo `DrawerContainer` no fim da animação), nunca no meio do movimento. O fundo da gaveta
  ocupa a altura toda (por baixo da barra de status e do indicador de início), com o card também por baixo da página, para
  nenhuma faixa vazia aparecer. 85% da largura até 320, no card, cantos de 16 do lado de dentro. De cima para baixo
  (16/12/2026, os itens do menu lateral do site): o logotipo, Enviar documento (`nav-send`, só para quem envia), Início
  (`nav-home`), Envelopes (`nav-envelopes`, que abre e fecha na própria lista: Todos, Rascunhos com o número, Em curso,
  Concluídos, `nav-envelopes-<filtro>`, e as pastas de `GET /folders`, `nav-folder-<id>`, que abrem a lista com
  `filter=f{id}`), Aceite via WhatsApp (`nav-whatsapp`, com `me.features.whatsapp_signing`; some com o código `off` ou
  `not_ready`), Modelos, Contatos e Relatórios (`nav-templates`, `nav-contacts`, `nav-reports`; no que a conta não tem, só o
  cadeado, e o toque diz que não está disponível para esta conta, sem falar em plano) e, no pé, Configurações (`nav-settings`) e a conta. Sem os
  Recentes.
- **Navegação**: a página da gaveta (`AppModel.destination`: Início, Envelopes com a situação, Configurações) e as
  telas empilhadas por cima no `NavigationStack` com o caminho tipado (`AppModel.path`, `AppRoute`: envelope,
  histórico, notificações, busca e as seções de Configurações). Preparar abre em `fullScreenCover` e o destinatário em
  folha; o Safari do app (`AppModel.webPage`) para a ajuda, os termos, a privacidade, o perfil e a segurança no site.
- **Páginas**: o título no conteúdo (`PageHeader`), com 16 de respiro lateral; cartões de conteúdo (`ContentCard`: card,
  contorno de 1 em outline-variant, raio 12, sem sombra) com as linhas separadas por outline-variant; cartões de
  destaque (`FeatureCard`, o `.ods-feature-card`) na Visão geral, no Acesso rápido, no Como funciona e nos números de
  Relatórios; chips de situação em pílula de 24; avisos (`Callout`) de raio 8; folhas e janelas de raio 28 no card.
  Início com "Boas-vindas, Nome", o uso do mês, a área de envio (`home-send`, que abre os arquivos e, com eles,
  Preparar), a Visão geral, o Acesso rápido (Todos os envelopes, `quick-envelopes`, Notificações e Verificar
  autenticidade) e Aguardando você (com Assinar), sem os Últimos envelopes (16/12/2026); Envelopes com a busca em pílula
  e a lista num cartão (puxar para atualizar e páginas sob demanda), o título com a situação ou o nome da pasta; o envelope como o `Show.vue` (a ação principal no topo, o ⋮ com Histórico e Anular, os
  cartões Documentos, Destinatários, Mensagem, Documentos assinados e Provas); Notificações numa lista do sistema
  (`List` simples, pelo gesto de deslizar) com as abas de página do M3; Configurações com as seções em linhas.
- **Páginas do menu do site** (16/12/2026, [`app-menu-e-configuracoes.md`](app-menu-e-configuracoes.md)): Aceite via
  WhatsApp (a apresentação, a área de envio de um documento, `whatsapp-send`, e Como funciona; o documento abre Preparar
  no modo WhatsApp, com quem aceita só pelo nome e pelo celular e a escolha "Só o CPF" ou "CPF e foto do documento";
  o envio sai com `mode=whatsapp` e `recipients[i][auth_methods][]` = `whatsapp_sign` e, com a foto, `document`, fora
  do `AuthMethod` do envio padrão); Modelos (a lista com a busca, o modelo com os documentos e os papéis e o Usar modelo,
  que pede, para cada papel, o nome, a forma de envio e o e-mail ou o celular, envia e mostra a confirmação); Contatos (a
  lista com a busca, Adicionar, editar numa folha e Excluir com a confirmação, de vez); Relatórios (as abas 7, 30, 90 e
  12 meses, os números em cartões de destaque e o gráfico de enviados e concluídos no Swift Charts).
- **Meu perfil e Segurança** (16/12/2026): Meu perfil com o nome (Salvar), o e-mail de login com Alterar e-mail (o
  e-mail novo e a senha atual numa folha; depois o código de 6 dígitos na própria página, com Cancelar a troca) e o
  celular só leitura (a confirmação segue no site); Segurança com Alterar senha (numa folha, com "Não sabe a senha
  atual?", que manda o link por e-mail), a verificação em duas etapas inteira (ativar pelo app autenticador, com a chave
  para copiar e "Abrir no app autenticador" pelo endereço `otpauth`, ou pelo WhatsApp com o Reenviar código; o primeiro
  código ativa; os códigos de recuperação aparecem uma vez, com Copiar, Compartilhar e Já guardei; ativada, a forma em
  uso, quantos códigos restam, Trocar a forma, Gerar novos códigos e Desativar, cada um pedindo o código atual numa folha,
  com "Enviar código pelo WhatsApp" para quem usa o WhatsApp) e o bloqueio pela biometria.
- **Controles**: botões em pílula de 40 (`.pill`: preenchido, tonal, contornado, de texto e de perigo), campos
  contornados de 56 com raio 4, o rótulo que sobe para a borda e o foco de 2 no primary (`OutlinedField`), caixas do
  código contornadas, a busca em pílula de surface-container-high com a lupa à direita, botões segmentados, a escolha
  única com o botão de opção do M3 e o interruptor do sistema no primary.
- **Entrada** (boas-vindas, Entrar, Criar conta, senha nova, duas etapas, a senha para ligar o Google ou a Apple, acesso
  suspenso e o bloqueio pela biometria): o `AuthLayout` do web no celular (`AuthScreen`): o cartão de raio 28 no
  canvas com o logotipo, o ícone num círculo do contêiner do primary, o título centrado, o subtítulo (com o e-mail ou o
  celular em destaque), os campos e as ações no pé (a de apoio em texto à esquerda, a principal à direita); as telas de
  código no desenho das contas do Google (caixas, Reenviar código com a contagem e Tentar de outra forma). As boas-vindas
  (16/12/2026) usam a tela inteira, sem o cartão com margens: o fundo de ponta a ponta com o logotipo, a ilustração e a
  frase e, embutido embaixo, um painel no card colado nas bordas laterais e na de baixo (por baixo do indicador de
  início, cantos de 28 só em cima), com Primeiros passos e Já tenho uma conta; o toque troca o conteúdo do painel, com
  animação (a ilustração encolhe para dar lugar), pelas opções (Google, Apple e e-mail nas linhas da entrada do web, de
  borda a borda, e os termos), e Voltar (`auth-options-close`) traz os dois caminhos de volta; nada de folha flutuante.
- **iOS 26**: sem vidro próprio; as APIs do iOS 26, quando entrarem, só dentro de `if #available(iOS 26.0, *)` com o
  equivalente do iOS 17. Os componentes do sistema que ficaram (menus, alertas, folhas, seletores, teclado) seguem o
  visual de cada versão do iOS.
- **Toque e acessibilidade**: resposta tátil ao enviar, ao abrir e fechar a gaveta, nas escolhas e no erro do
  destinatário; botões só de ícone com o nome em português para o VoiceOver; a gaveta fechada fica fora do VoiceOver e,
  aberta, a página fica fora; tudo segue o tamanho de texto do iPhone.

Modo de demonstração: com o argumento `-ODSignMock` o app usa o `MockTransport` (sem rede nem login), base dos testes
de interface e das capturas; `-ODSignWelcome` abre nas boas-vindas e `-ODSignDark` força o modo escuro (capturas de
conferência fora da loja: 80 a 89 as páginas do menu do site, Modelos, o modelo, Usar modelo, Contatos, o contato novo,
Relatórios, Aceite via WhatsApp, Segurança, a ativação pelo app autenticador e Meu perfil; 90 a 99 a gaveta com os itens,
Envelopes com as pastas, Configurações, o destinatário, o escuro e as boas-vindas com as opções no painel). O servidor
falso responde também às rotas novas (perfil, duas etapas, pastas, modelos, contatos e relatórios; o código "000000" é o
errado).

Contrato entre o servidor e o app: `tests/Feature/MobileAppFixturesTest.php` confere as respostas e, com
`MOBILE_FIXTURES_OUT=ios/ODSignCore/Tests/ODSignCoreTests/Fixtures`, grava os JSON que os testes do núcleo decodificam.
Mudou um campo da API do app: rode com a variável e os testes do núcleo.

## 7. Testes

- Servidor: `tests/Feature/MobileAppLoginTest.php` (login, PKCE, uso único, prazo, recusas),
  `MobileAppApiTest.php` (envio sem campos, listas, assinar agora, reenviar, anular, arquivos, notificações só de
  envelopes, push com JWT conferido e token morto, Universal Links, tokens que não se cruzam, conta suspensa, exclusão,
  recentes, nada de plano), `PushRetryTest.php` (nova tentativa do push, no iPhone e no Android) e
  `MobileAppFixturesTest.php`; o novo aviso da equipe em `NotificationCenterTest.php`.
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
   **Assinatura (24/12/2026):** uma chave da API (`github-actions-orvya-odsign`) e um certificado Apple Distribution para
   os apps do Orvya e do ODSign, válido até 24/12/2027 (a equipe tem poucas vagas de certificado). Os perfis "ODSign App
   Store" e "Orvya iOS App Store" levam só ele, e os secrets têm os mesmos nomes nos dois repositórios:
   `ASC_KEY_ID`, `ASC_ISSUER_ID`, `ASC_KEY_P8_BASE64`, `IOS_DIST_CERT_P12_BASE64`, `IOS_DIST_CERT_PASSWORD` e
   `IOS_APPSTORE_PROFILE_BASE64`. As chaves e os certificados anteriores foram revogados no mesmo dia. Ao trocar o
   certificado: gerar os dois perfis de novo e gravar os secrets nos dois repositórios
   (`ios/scripts/ci/secrets-from-p12.sh`, rodado pelo dono, recebe o `.p12` e o perfil).

   Na opção `testflight`, o simulador roda só os testes de unidade; os de interface e as capturas ficam na `testes` e nas
   tags. A máquina do macOS vem da variável `IOS_MACOS_RUNNER` (hoje `macos-15-intel`, por falta de máquinas arm64); o campo
   `maquina` troca só naquele disparo. A opção `capturas` refaz só as da loja, nos dois tamanhos: usar `macos-26` ou `macos-15`
   (a que tiver máquina livre), porque o iPhone 17 Pro Max trava no Intel (24/12/2026). Sem máquina livre, o GitHub cancela em 15 min: é só repetir.
   **Codemagic** (parado desde 24/12/2026: a chave da API e o certificado dele foram revogados; para voltar, precisa da
   chave e do certificado novos. Era a alternativa ao `testflight`, desde 30/11/2026, na conta pessoal do Codemagic, ao lado do app do
   Orvya, da mesma empresa): app `odsign` ligado ao repositório, workflow `ios-app-store` do `codemagic.yaml`
   (XcodeGen, perfil "ODSign App Store", número do build acima do último do App Store Connect e envio sem mandar
   para a revisão). O workflow `ios-testes` (07/12/2026) roda os testes no simulador e guarda as capturas da loja em
   `capturas-app-store.zip`; o `ios-preparar` cria a versão do `project.yml` na App Store com o último build, os textos e
   capturas novas, sem enviar, e o `ios-revisao` envia essa versão à Apple (aprovada, sai sozinha). Os dois param no primeiro erro; se a Apple falhar no meio das capturas, é só rodar o `ios-preparar` de novo (08/12/2026). Credenciais só no Codemagic: integração Developer Portal "ODSign App Store Connect" (chave da
   API) e, em Code signing identities, o certificado Apple Distribution `odsign_distribution_cm` (gerado pelo
   Codemagic, que guarda a chave) e o perfil `odsign_app_store` (buscado da Apple). Ao gerar o perfil
   de novo, atualizar o secret `IOS_APPSTORE_PROFILE_BASE64`.
7. **Página do app** com os textos de `ios/metadata/pt-BR`, as capturas, as respostas de privacidade
   (`ios/metadata/privacidade.md`), a classificação etária, a conta de demonstração e as notas de
   `ios/metadata/revisao.md`; **Enviar para revisão**. A conta de demonstração sai de
   `php artisan ios:review-account` (rodar de novo antes de cada envio: deixa um documento aguardando a assinatura do
   revisor; a saída com a senha vai para `ios/signing/revisao-apple.txt`, fora do git).
   **Atualizações pelo GitHub Actions** (07/12/2026, iOS › Run workflow, no Linux): `situacao` mostra versões, builds e
   envios (só leitura); `preparar` (versão, build e o id da execução com as capturas) cria a versão com a descrição, as
   novidades "Versão X.Y.Z" de `textos.md`, as notas de `revisao.md` e as capturas, sem enviar; `revisao` (versão e
   build) envia para a Apple; `retirar` (versão) tira da fila a que ainda espera a revisão, e o `preparar` seguinte dá a
   ficha dela à versão nova, porque a Apple só deixa uma aberta por vez. Aprovada, a versão sai sozinha para os clientes (lançamento automático, 24/12/2026). Renovando só a conta (sem `--senha`), não grave a saída por
   cima do `revisao-apple.txt`, que guarda a senha.
8. Depois de publicado: `IOS_APP_STORE_ID` no `.env` (link "Baixar o app") e a página da central de ajuda.

## Resumo das regras

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

App do iPhone (`ios/`, desde 14/11/2026; estratégia e regras da App Store em `docs/estrategia-app-ios.md`, técnica em `docs/modulos/app-ios.md`, comandos em `ios/README.md`): SwiftUI, iOS 17+, só iPhone, claro e escuro pelo sistema; núcleo `ios/ODSignCore` só com Foundation (modelos, cliente, PKCE, telefone igual ao `App\Support\Phone`, dados de exemplo; testes no Linux com `docker run swift:6.2-noble`), projeto pelo XcodeGen (`ios/project.yml`, `.xcodeproj` fora do git) e marca por `php ios/scripts/brand.php` (logotipos, cores e ícone do app de `06-icone-app`); telas no layout do app web desde 16/12/2026 (gaveta lateral no estilo do app do Claude, cabeçalho único, as páginas do web; SF Pro com Dynamic Type e SF Symbols em contorno; só os papéis de cor de `palette.css`, em `Theme.swift`; só a marca do WhatsApp pelo gerador do app web, `node scripts/icons/build.mjs`, "ios" no `scripts/icons/map.json`). É complemento gratuito de serviço B2B (regra 3.1.3(c); a 3.1.3(f) não cobre mais assinatura eletrônica): nenhuma tela de plano, preço, teste grátis ou compra no app nem nas respostas da API do app (`MobileApp::neutral`/`neutralReason`), sem exceção no iPhone desde 23/12/2026 (no Android, Plano e cobrança abre a página do site para o administrador, `links.plan`, `app-menu-e-configuracoes.md`). Login, cadastro e senha nas telas do app desde 30/11/2026 (`app-login.md`). O login antigo pelo navegador do sistema com PKCE (`/app/entrar` → login de sempre, sem Google e sem cadastro → `odsign://entrar?code=`) segue só para as versões antigas: `AppLogins`, chamado pelo `LoginHandoffs::complete`, troca o código de 120 s em `POST /api/app/sessions` por token do aparelho (`api_tokens.kind = device`, `auth.token:device`; o token pessoal não abre o app e vice-versa; conta parada = 403 `inactive`, sem desconectar). API do app em `/api/app/*` (nomes `mobile.*`, fora do contrato da API v1), conferida e gravada como fixtures do núcleo pelo `MobileAppFixturesTest` (`MOBILE_FIXTURES_OUT`). Push = o aviso de envelope do sino (`MobileApp::NOTIFICATION_TYPES`, não informativo, preferência "no app") por `PushNotifications`/`ApnsClient` (credenciais lidas na hora: integração `apns` ou `IOS_TEAM_ID`/`APNS_*`), com o texto do sino desde 14/12/2026, quando a Apple passou a valer como suboperadora (`LegalInfo::appleSubprocessor`); Universal Links pelo `/.well-known/apple-app-site-association` (com `IOS_TEAM_ID`); Excluir minha conta é pedido à equipe (`platform.account_deletion`). Conta da revisão da Apple: `php artisan ios:review-account` (`ReviewAccount`; marca `accounts.settings.app_review`, cortesia, exemplos com destinatários em example.com e os e-mails retidos; rodar de novo antes de cada envio; saída com a senha só em `ios/signing/`). CI em `.github/workflows/ios.yml` (núcleo no Linux a cada push; simulador, capturas e TestFlight no `macos-26` só por disparo manual ou tag `ios-v*`); ou o build de envio pelo Codemagic, `codemagic.yaml`, na conta pessoal por exceção do dono); certificado e perfil sem Mac por `php ios/scripts/asc.php` (arquivos em `ios/signing/`, fora do git). Mudou a API do app = fixtures + testes do núcleo; tela nova = APIs do iOS 17, e as do iOS 26 só dentro de `if #available(iOS 26.0, *)` com o equivalente de antes (o app só compila no CI).
