# App do Android — módulo técnico

O app Android do ODSign (`android/`, desde 30/11/2026) é o app do iPhone em Kotlin e Jetpack Compose: as mesmas telas,
funções e regras, mudando o que é próprio da plataforma. Desde 16/12/2026 (versão 1.4.0) os dois seguem o **layout do
app web**, com a gaveta lateral no estilo do app do Claude (`docs/design-system.md` › Apps do celular), cada um na
composição nativa: o Android em Compose com o Material 3. Usa a mesma API do app
(`/api/app/*`), entra, cria a conta e recupera a senha nas próprias telas, sem navegador ([`app-login.md`](app-login.md),
§ 5), e segue as mesmas regras das lojas (nenhuma tela de plano, preço, teste grátis ou compra: Plano e cobrança abre a página do site, só para o administrador; exclusão da conta pelo app).
Base: [`docs/modulos/app-ios.md`](app-ios.md) e [`docs/estrategia-app-ios.md`](../estrategia-app-ios.md).
Comandos: [`android/README.md`](../../android/README.md).

## 1. O que é igual ao iPhone

- Telas (16/12/2026): a entrada (boas-vindas na tela inteira com as opções num painel embutido embaixo, Entrar, Criar
  conta em três etapas, senha nova, duas etapas e a senha que liga o Google), Início (boas-vindas, o uso do mês do
  administrador, a área de envio, Visão geral, Acesso rápido com Todos os envelopes e Aguardando você com **Assinar**),
  Aceite via WhatsApp, Modelos (Usar modelo), Contatos, Relatórios e Plano e cobrança no site
  (`app-menu-e-configuracoes.md`), Envelopes (a situação escolhida na gaveta, busca,
  páginas sob demanda), Envelope (situação, a ação principal no topo, Assinar na página segura, documentos com prévia,
  destinatários com forma de envio, autenticação e cada etapa, mensagem, documentos assinados, provas, e no menu ⋮
  Histórico, Reenviar e Anular com motivo), Enviar documento (Preparar: arquivos, digitalização, fotos, destinatários,
  ordem, assunto e mensagem e as conferências antes de enviar), Destinatário (contatos e recentes, papel, forma de envio,
  autenticação, CPF ou CNPJ), Notificações (Todas e Não lidas; lida, não lida e Excluir pelo gesto e pelo toque longo, e
  Excluir lidas no menu, sempre com a confirmação antes; excluir é definitivo, sem Arquivar), Pesquisar (envelopes em
  qualquer situação), Configurações (Meu perfil com o nome e a troca do e-mail, Segurança com Alterar senha, a verificação
  em duas etapas e o bloqueio, Notificações do aparelho, Ajuda e informações, Sair e Excluir minha conta), Acesso
  suspenso e bloqueio.
- Núcleo `android/core` (Kotlin puro), espelho do `ios/ODSignCore`: os mesmos modelos, mensagens de erro, regras do
  envelope e do destinatário, telefone igual ao `App\Support\Phone`, datas em pt-BR, dados de exemplo e servidor falso.
  Os testes portam os do iPhone e decodificam as mesmas fixtures do `MobileAppFixturesTest`. O que vale igual nos dois apps
  (celular, envio, o que chega de fora, conta e sessão) está em [`app-ios.md`](app-ios.md) › Regras comuns aos dois apps.
- Cores: os papéis do M3 de `resources/css/palette.css`, os mesmos do app web, claro e escuro (16/12/2026).

### 1.1 Design (layout do app web, desde 16/12/2026)

Camada de telas nova em `app/src/main/kotlin/.../app/ui` (a do Material 3 próprio de 04/12/2026 saiu inteira), sobre o
mesmo `AppModel`, o mesmo núcleo e a mesma sessão do Firebase:

- **Tema** (`ui/theme/Theme.kt`): `OdsColors` com os papéis de `palette.css` (claro e escuro, pelo tema do aparelho),
  lidos nas telas por `Ods.colors`; o `ColorScheme` do material3 é montado com os mesmos papéis (o `primary` do esquema é
  o de texto e traço, o `--accent-600`; os fundos cheios no ultramar vêm dos componentes do ODSign). Google Sans Flex na
  escala do M3 em `sp` e as formas de 4, 8, 12, 16 e 28. `Brand` guarda só as cores do topo do site para as boas-vindas.
- **Estrutura** (`ui/shell/Workspace.kt`): a gaveta própria `PushDrawer` (card, até 320 dp ou 85% da tela, de ponta a
  ponta; a página desliza junto e escurece, o arrasto na página abre e o na gaveta ou no fundo fecha, e a escolha só
  acontece depois que ela fecha, `DrawerController.closeAndWait`), com os itens do menu do site: **Enviar documento**,
  Início, Envelopes (Todos, Rascunhos, Em curso, Concluídos e as pastas), Aceite via WhatsApp, Plano e cobrança,
  Modelos, Contatos e Relatórios (com o cadeado fora do plano) e, no pé, Configurações e a conta; itens de 48 em pílula,
  o atual no primary-container; o cabeçalho único de 56 no canvas (Menu ou Voltar e o símbolo; Pesquisar,
  o sino com o `Badge` das não vistas e o avatar com o menu do perfil); a página da gaveta (`Destination`: Início,
  Envelopes, Aceite via WhatsApp, Modelos, Contatos, Relatórios, Configurações) com as telas empilhadas por cima (`Route`: envelope, histórico, notificações, busca, uma seção
  de Configurações, excluir a conta), que o voltar do Android desfaz uma a uma. Preparar, o destinatário, anular e a
  prévia do PDF abrem por cima de tudo com a barra de foco de 64 (`FocusBar`).
- **Componentes** (`ui/components`): `OdsButton` (preenchido no ultramar, tonal, contornado em outline-control e de
  texto; pílula de 40), `OdsIconButton`, `ContentCard` (o `UiCard`: card sem borda, raio 12, título
  e ações), `cardSegment` (o cartão contínuo das listas preguiçosas), `ListRow`, `Chip`/`StatusChip`, `Callout` e
  `ProblemList` (o `UiAlert`), `Avatar` nas quatro cores do web, `IconCircle`, `PageHeader` (título 24/32, descrição e
  ações), `SectionHeading`, `FeatureCard` (o `.ods-feature-card`), `Dropzone` (a área de envio tracejada), `PageTabs` (as
  abas da página do M3), `SearchPill`, campos contornados, `SelectField`, `SegmentedControl`, `RadioRow`, `SwitchRow`,
  as caixas do código e o Reenviar, `ConfirmDialog`, `OdsMenu` (raio 16), `SwipeRow` e `Refreshable`.
- **Ícones**: Material Symbols Outlined do gerador (`node scripts/icons/build.mjs`, peso 300 desde 16/12/2026), com o
  `SendFilled` e o `UploadFilled` preenchidos dos botões de enviar e das áreas de envio, como no web.
- **Entrada**: as telas de 30/11/2026 no desenho do `AuthLayout` (logotipo, o ícone num círculo do primary-container nas
  de código, título 24/32 centrado, campos e o botão), com as caixas do código, **Reenviar código** e **Tentar de outra
  forma**; as boas-vindas seguem com o fundo do topo do site. A verificação em duas etapas abre depois da senha, do Google
  e da senha nova, com o app autenticador ou o WhatsApp e o código de recuperação; regras em `app-login.md`.

## 2. O que muda por ser Android

| iPhone | Android | Por quê |
|---|---|---|
| SwiftUI, a gaveta própria que empurra a página, SF Symbols | Compose com a `PushDrawer` própria, que também empurra a página, Material Symbols | O mesmo layout do web, cada um no padrão da plataforma (16/12/2026) |
| SF Pro com o Dynamic Type | Google Sans Flex (a TTF oficial; a mesma família da web desde 23/12/2026), em `sp`, na escala do M3 | `sp` segue o tamanho de fonte escolhido no Android |
| Login, cadastro e senha nas telas do app; Google pelo OAuth com PKCE no ASWebAuthenticationSession e a Apple (regra 4.8 da App Store) | As mesmas telas, com e-mail e senha ou **Continuar com o Google** pelo Credential Manager, sem a Apple nem o código por SMS (decisões de 30/11/2026) | O Credential Manager mostra a conta Google do aparelho, sem navegador; a Play Store não pede um login equivalente ao do Google |
| Keychain | Token cifrado com AES-GCM por uma chave do Android Keystore, sem backup (`allowBackup=false`) | O token é deste aparelho |
| Face ID / Touch ID / código | BiometricPrompt: biometria ou o bloqueio de tela | "Bloquear com a biometria" |
| APNs | Firebase Cloud Messaging (§ 3) | |
| Universal Links | App Links (`/.well-known/assetlinks.json`, § 4) | |
| VisionKit | Digitalização do Google (ML Kit), entregue como PDF, sem pedir a câmera | Roda no Google Play Services |
| PhotosPicker / fileImporter | Seletor de fotos e seletor de documentos do sistema | Sem permissão de armazenamento |
| CNContactPicker | Seletor de contatos do sistema, que entrega o e-mail (envio por e-mail) ou o celular (WhatsApp e SMS) escolhido | Sem a permissão de contatos |
| Quick Look | Prévia do PDF no app (PdfRenderer), com zoom e compartilhar | Todas as páginas, desenhadas conforme a pessoa rola, com o número da página (22/12/2026) |
| SFSafariViewController (Assinar agora, ajuda, termos) | Guia do navegador; ao voltar, o envelope e os contadores atualizam | |
| Folha de compartilhar | Seletor de compartilhamento do Android (FileProvider) | |
| Avaliação da App Store | Avaliação da Play Store (In-App Review), nas mesmas condições | |
| Arrastar para reordenar, deslizar para apagar | Setas para subir e descer e a lixeira em cada linha; nas notificações, deslizar e o toque longo | Acessível e sem gesto escondido |
| Folhas ("sheets"), confirmações e menus | Telas cheias por cima com a barra de foco (X), `AlertDialog` e menus suspensos | |
| Número no ícone do app | O Android mostra o ponto/número pelas notificações | Não há API de número do ícone |

Claro e escuro pelo tema do aparelho (16/12/2026; antes, só o claro) e só retrato, como o iPhone. Android 9 (API 28) ou mais novo; alvo API 36 (o exigido pela Play Store),
compilado contra a 37.1 (a Compose 1.13 pede).

## 3. Push (Firebase Cloud Messaging)

Integração externa nova: nasce desligada dos dois lados.

- App: o Firebase só é iniciado com a configuração no build (`android/firebase.properties`: `projectId`, `appId`,
  `apiKey`, `senderId`); sem ela, nada é iniciado nem enviado ao Google. A permissão das notificações (Android 13+) é
  pedida depois do login, nunca é obrigatória, e o token vai ao servidor em `PUT /api/app/device` com `platform:
  android`. Canal "Envelopes". O toque abre o envelope (`envelope_id`) ou Notificações.
- Projeto do Firebase: **ODSign** (`odsign-76992`, conta Google do dono, sem Google Analytics nem Gemini), com o app
  Android `br.com.odsign.app` e a API FCM v1 ativada (30/11/2026). A conta de serviço `firebase-adminsdk-fbsvc` fica em
  `storage/app/private/fcm-service-account.json` (fora do git), apontada por `FCM_SERVICE_ACCOUNT_PATH` no `.env`; depois
  de trocar o arquivo, `php artisan queue:restart`. `php artisan android:firebase-config` lê a configuração do app pela
  API de gerenciamento do Firebase com essa conta e grava `android/firebase.properties` (fora do git) para o build.
- Servidor: `App\Services\Push\FcmClient` (API HTTP v1, conta de serviço com JWT RS256 trocado por um token de acesso de
  50 minutos). Credenciais lidas na hora do envio: integração `fcm` (Superadmin, quando existir a tela) ou
  `config/mobile.php` (`FCM_SERVICE_ACCOUNT` com o JSON colado ou em base64, ou `FCM_SERVICE_ACCOUNT_PATH`, e
  `FCM_PROJECT_ID` opcional). `PushNotifications::deliver` escolhe pelo `user_devices.platform`; respostas
  `UNREGISTERED` e `SENDER_ID_MISMATCH` tiram o token do aparelho. A falha de um aparelho (credencial recusada, rede) não impede os outros, iPhone incluído; a
  passageira é tentada de novo só para ele, como no iPhone ([`docs/modulos/app-ios.md`](app-ios.md) § 3).
- O texto passa pelo Google, que não está no Acordo de tratamento de dados: o push do Android leva sempre só o tipo do
  aviso ("Destinatário assinou", "Toque para ver no ODSign."), sem assunto nem nomes
  (`PushNotifications::androidMessage`). Mandar o texto completo pede o Google como suboperador nos documentos legais.

## 4. App Links

`GET /.well-known/assetlinks.json` (`AssetLinksController`, `MobileApp::assetLinks`) libera o pacote
(`ANDROID_PACKAGE`, padrão `br.com.odsign.app`) com os certificados de `ANDROID_CERT_SHA256` (SHA-256 no formato
`AA:BB:…`, separados por vírgula: o da assinatura de apps da Play Store e o de upload); sem certificado, 404. O manifesto
declara `https://app.odsign.com.br/envelopes/…` e `/notificacoes` com `autoVerify`; os endereços de download e de
documento que chegarem ao app seguem para o navegador, dito por nome no pedido (`WebPages`), senão o sistema os devolveria ao app. Os links de assinatura (`/assinar`, `/s/`) não abrem no app.

## 5. Login, cadastro e aparelho

- Telas nativas (`ui/auth`, desde 30/11/2026), com a API de [`app-login.md`](app-login.md): ao abrir o login, o
  app lê `GET /api/app/auth/options?platform=android` (se falhar, mostra só o e-mail e a senha, sem o Google nem o
  Criar conta); Entrar (`auth/login`); Esqueci minha senha (código de 6 dígitos por e-mail e a senha nova, com a
  contagem do Reenviar código pelo `resend_in`); Criar conta em três etapas (e-mail; nome, sobrenome, empresa
  opcional e senha; código por e-mail, com Reenviar código), com a linha dos Termos de uso e da Política de privacidade (`terms_url` e `privacy_url`, na guia
  do navegador). Toda entrada bem-sucedida guarda o token no Keystore e segue como antes (Início, pedido das
  notificações e o link pendente). Cadastro vencido volta ao início (`code: expired`); o Google vencido volta à etapa 2
  pedindo uma senha (`identity_expired`). Nenhum plano, preço ou teste grátis aparece no app.
- Layout da entrada (30/11/2026, `docs/identidade-visual/10-app-boas-vindas`; no M3 desde 04/12/2026): a tela inicial
  sem sessão é a de boas-vindas, com o fundo do topo do site (nanquim com os brilhos de ultramar e luz), o logotipo
  negativo (`brand_logo_negativo`), "Do combinado / ao assinado.", a arte `welcome_art` e os botões **Primeiros passos**
  (preenchido em branco) e **Já tenho uma conta** (contornado). Cada um abre as opções num painel embutido no pé da tela, sem folha desde 16/12/2026 (Continuar com
  Google; Continuar com um e-mail ou Usar e-mail ou telefone (24/12/2026, `app-login.md`); os Termos
  de uso e a Política de privacidade; Cancelar). As telas de entrada (e-mail do cadastro, Entrar, etapas 2 e 3 e senha
  nova) seguem a entrada das contas do Google: botão de ícone no alto (X volta às boas-vindas, a seta à etapa
  anterior), o símbolo, o título 24/32 centrado, campos contornados do M3 e o botão preenchido, desligado até os campos
  estarem preenchidos; as de código seguem as telas de verificação do Google (§ 1.1). Pelo painel, o Google sem conta já começa o cadastro com o `identity` e abre na etapa 2.
- Continuar com o Google: o Credential Manager (`androidx.credentials` com o `GetSignInWithGoogleOption`, em
  `CredentialManagerGoogleSignIn`) usa como `serverClientId` o `google.client_id` das opções e devolve o ID token, que
  vai para `POST /api/app/auth/google`. `confirm` abre por cima (com o X) a tela da senha da conta e repete a chamada com `password`;
  `signup` abre o cadastro com o e-mail travado e o `identity`, sem pedir senha. Fechar a janela do Google não é erro.
- Configuração do Google: no Superadmin › Integrações › Google, o ID do cliente **Aplicativo da Web** (o que as opções
  devolvem ao Android); no Google Cloud (mesmo projeto), um cliente OAuth do tipo **Android** com o pacote
  `br.com.odsign.app` e o SHA-1 de cada certificado que assina o app (a assinatura de apps da Play, em Play Console ›
  Integridade do app, e a chave de upload) e outro com `br.com.odsign.app.debug` e o SHA-1 da chave de depuração
  (`android/README.md`). Sem o cliente Android certo, o Google recusa e o app mostra a mensagem para entrar com o
  e-mail e a senha.
- O login antigo pelo navegador (`/app/entrar?…&plataforma=android`, `POST /api/app/sessions` e a volta por
  `odsign://entrar`) saiu do app; o servidor o mantém para a versão 1.0.0 já publicada (`AppLogins`,
  `LoginController::show` com o Google e sem o código por SMS para o Android).
- `POST /api/app/sessions` aceita `device.platform` (`ios` ou `android`; sem ele, `ios`) e grava o aparelho com a
  plataforma (nome padrão "Android").
- `PUT /api/app/device` aceita `platform`; o token do push é hexadecimal no iPhone e, no Android, letras, números, `:`,
  `-` e `_` (sem mudar maiúsculas e minúsculas).
- User-Agent do app: `ODSign-Android/<versão> (<build>; Android <versão>)`.

## 6. Código em `android/`

| Pasta | Conteúdo |
|---|---|
| `core/` | Núcleo Kotlin (kotlinx.serialization e coroutines): `models` (com `Auth.kt`: opções, `AuthResult` de `signed_in`, `confirm` e `signup`, código enviado, cadastro), `api` (cliente com o login, o cadastro e a senha nova, erros em português com o `code`, multipart, HttpURLConnection), `auth` (textos das recusas, links), `domain`, `mock` (o servidor falso responde também à entrada). |
| `app/src/main/kotlin/.../app` | `AppModel` (sessão, a página da gaveta e a pilha de telas, links, push, bloqueio; o `GoogleSignIn` em interface), `MainActivity` (intents: App Links, Compartilhar/Abrir com, toque no push, biometria), `ODSignApplication`, `AndroidServices` (Keystore, preferências, plataforma, Credential Manager do Google), `push/PushService`, `auth/AuthModel` (estado da entrada, sem nada do Android), `PrepareModel` (o envelope em montagem). |
| `.../app/design` | `Icon` e `IconCatalog` (gerado) e `System` (guia do navegador, arquivos, compartilhar, PDF, avaliação). |
| `.../app/ui` | A camada de telas de 16/12/2026: `theme`, `components`, `shell` (gaveta, cabeçalho e a barra de foco), `root` (abertura, acesso suspenso, bloqueio, prévia do PDF), `auth`, `home`, `envelopes`, `send`, `notifications`, `search` e `settings`. |
| `app/src/main/res` | Vetores dos ícones (Material Symbols) e da marca (gerados), ícone adaptativo com o monocromático, Google Sans Flex (OFL) e o tema. |
| `app/src/test` | `AppModelTest` (sessão, login com senha e com o Google falso, confirmação da senha, cadastro, senha nova, links, gaveta e pilha de telas, arquivo recebido, bloqueio) e `ScreensTest` (Robolectric + Roborazzi: percorre o app com os dados de exemplo pela gaveta e pelo cabeçalho, no claro e no escuro, e grava a imagem de cada tela). |
| `metadata/` | Página da Play Store, segurança dos dados, classificação e notas para a revisão. |

## 7. Testes

- Núcleo: `android/scripts/docker-gradle.sh :core:test` (os testes do `ODSignCoreTests` portados, com as fixtures).
- App: `android/scripts/docker-gradle.sh :app:recordRoborazziDebug` (estado do app e telas na JVM, sem emulador; as
  imagens servem de conferência visual e de capturas da loja; as telas da entrada saem como `00-…`).
- Servidor: `tests/Feature/MobileAppApiTest.php` (push pelo Firebase só com o tipo do aviso, token morto, nada sai sem
  credenciais, login que registra o aparelho Android, assetlinks).

## 8. Publicação (passo a passo)

1. Conta de desenvolvedor do Google Play: a da organização Orvya Digital (30/11/2026; a empresa
   dos dois produtos; o ODSign aparece na loja como app da Orvya Digital).
2. Play Console › Criar app: nome "ODSign", português (Brasil), app, gratuito; declarações (sem anúncios, público adulto,
   app de empresa).
3. Ficha da loja com `android/metadata/pt-BR/textos.md`, ícone 512 px e imagem de destaque (`android/metadata/imagens`)
   e as capturas de `android/app/build/outputs/roborazzi` (01 a 05).
4. Segurança dos dados com `android/metadata/seguranca-dos-dados.md`; classificação do conteúdo (questionário IARC);
   Política de privacidade `https://odsign.com.br/privacidade` (precisa da seção do app Android antes do envio).
5. Acesso ao app para a revisão: a conta de demonstração do iPhone (`php artisan ios:review-account`) com as notas de
   `android/metadata/revisao.md`.
6. Versão: Testes internos › enviar o `app-release.aab`, ativar a assinatura de apps da Play e instalar pelo link dos
   testadores. Depois, Produção (Brasil).
7. Depois da primeira versão: `ANDROID_CERT_SHA256` no `.env` (Play Console › Integridade do app › Assinatura de apps,
   mais o SHA-256 da chave de upload) e, quando o push for aprovado, o projeto do Firebase (`android/firebase.properties`
   no build e `FCM_SERVICE_ACCOUNT` no servidor).

Situação (30/11/2026): app **ODSign** (`br.com.odsign.app`) criado no Play Console da Orvya Digital, gratuito, categoria
Empresa, contato `contato@odsign.com.br`, classificação Livre (IARC), público de 18 anos ou mais, sem anúncios nem ID de
publicidade, termos `https://odsign.com.br/termos-de-uso`, privacidade e exclusão `https://odsign.com.br/privacidade`.
A versão 1 (1.0.0) foi enviada direto para Produção (Brasil), sem os testes internos; ainda em análise, foi trocada
pela versão 2 (1.1.0, login nas telas do app), que reiniciou a análise no Google (30/11/2026) e foi publicada. A
versão 3 (1.2.0: Material 3, Últimos envelopes e uso do mês, duas etapas por SMS, Excluir nas notificações) foi
enviada para a análise em 04/12/2026, lançamento completo em Produção, sem publicação gerenciada (sai sozinha quando
aprovada), e está publicada (conferido em 07/12/2026). A versão 4 (1.2.1: cadastro sem celular e duas etapas só pelo app
autenticador), com a descrição nova da loja, foi enviada do mesmo jeito e publicada em 07/12/2026. A
conta de revisão é a da Apple (`ios:review-account`), com a senha digitada pelo dono no Play Console. O `ANDROID_CERT_SHA256` já tem o SHA-256 da
assinatura de apps da Play e o da chave de upload, e o Google Cloud tem um cliente Android para cada SHA-1
(`docs/modulos/app-login.md`).

### Publicação pelo GitHub Actions (16/12/2026, decisão do dono)

`.github/workflows/android.yml`:
- **Testes** do núcleo e do app a cada push em `android/` (e nas fixtures).
- **Envio ao Play**, no disparo manual (Actions › Android › Run workflow) ou por uma tag `android-v*`:
  - `interno`: AAB assinado enviado aos testes internos, que saem na hora para os testadores;
  - `producao`: enviado à Produção como rascunho, para conferir e mandar à análise no Play Console;
  - `promover`: leva a versão mais nova dos testes internos à Produção, sem gerar AAB, e a envia à análise do Google. Sem a publicação gerenciada, ela sai sozinha quando aprovada;
  - `situacao`: só mostra as faixas.
- **Script do envio:** `android/scripts/play.php` (Google Play Developer API, só PHP com curl). As notas da versão vêm do primeiro bloco de "Notas da versão" de `android/metadata/pt-BR/textos.md`.
- **Sem chave de conta de serviço guardada:** o envio usa a federação de identidade do Google Cloud, no projeto `odsign-76992`.
  - O pool `github` tem o provedor OIDC `github`, que só aceita o repositório `viniciusluconi/odsign`.
  - A conta de serviço é a `github-play@odsign-76992.iam.gserviceaccount.com`, sem chave e com o papel Workload Identity User só para esse repositório.
  - Ela foi convidada no Play Console só para o ODSign, com "Enviar para produção" e "Liberar apps para as faixas de teste".
  - As APIs `androidpublisher`, `iamcredentials` e `sts` estão ligadas.
  - Ambiente `google-play` do GitHub, variáveis `PLAY_WIF_PROVIDER` e `PLAY_SERVICE_ACCOUNT`.
- **Secrets da assinatura**, no mesmo ambiente: `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PROPERTIES` e `ANDROID_FIREBASE_PROPERTIES`. Quem grava é o dono, com `android/scripts/github-secrets.sh`, que lê os arquivos de `android/signing/` e o `android/firebase.properties` sem mostrar os valores.
- **Versão:** o `versionCode` é o do `android/app/build.gradle.kts`, e cada envio precisa de um número novo.
- **Situação (16/12/2026):** a versão 5 (1.3.0, sessão do Firebase) foi enviada aos testes internos pela primeira execução
  do `android.yml` (`interno`) e, no mesmo dia, levada à Produção pelo `promover`: lançamento completo enviado à
  análise do Google, sem publicação gerenciada (sai sozinha quando aprovada). A versão 6 (1.4.0, layout do app web,
  menu do site e Configurações editáveis) seguiu o mesmo caminho em 17/12/2026: `interno` e, depois, `promover`.
  A versão 7 (1.4.1, correções da revisão de 23/12/2026) não foi enviada: as correções dela vão na versão 8 (1.5.0, com o Preencher com IA e
  o papel de quem assina), enviada aos testes internos e, no mesmo dia (24/12/2026), à Produção, em análise. A versão 9 (1.6.0)
  soma a entrada pelo celular e ficou nos testes internos; a versão 10 (1.6.0), com os
  blocos sem borda, foi à Produção em 24/12/2026, no lugar da 8, e está no Google Play desde 25/12/2026. Rode `interno` antes de `promover`, que leva a mais nova dos testes internos.

## Resumo das regras

App do Android (`android/`, desde 30/11/2026; técnica aqui, comandos em `android/README.md`): Kotlin + Compose, Android
9+, só celular, retrato, claro e escuro, mesmas telas e regras do iPhone, no layout do app web com a gaveta lateral no
estilo do app do Claude desde 16/12/2026 (1.4.0; os papéis de `palette.css`, Google Sans Flex, Material Symbols do gerador do app web); login, cadastro e senha nova nas telas do app, com o Google pelo
Credential Manager (cliente Web no Superadmin e cliente Android com o SHA-1 no Google Cloud), com Plano e cobrança só como a página do site; núcleo `android/core` espelho do `ODSignCore`, com as mesmas fixtures;
tudo compila, testa e assina no Linux (`android/scripts/docker-gradle.sh`) e, desde 16/12/2026, também no GitHub
Actions (`android.yml`: testes a cada push e, no disparo manual, AAB assinado enviado ao Play); chave de upload em
`android/signing/` (fora do git) e no secret do ambiente `google-play` do GitHub. Push pelo Firebase desligado até a configuração (app e servidor), sempre só com o tipo
do aviso; App Links pelo `/.well-known/assetlinks.json` com `ANDROID_CERT_SHA256`.
