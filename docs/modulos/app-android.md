# App do Android — módulo técnico

O app Android do ODSign (`android/`, desde 30/11/2026) é o app do iPhone em Kotlin e Jetpack Compose: as mesmas telas,
funções, textos e regras, com o mesmo design system, mudando só o que é próprio da plataforma. Usa a mesma API do app
(`/api/app/*`), entra, cria a conta e recupera a senha nas próprias telas, sem navegador ([`app-login.md`](app-login.md),
§ 5), e segue as mesmas regras das lojas (nada de plano, preço, teste grátis ou compra; exclusão da conta pelo app).
Base: [`docs/modulos/app-ios.md`](app-ios.md) e [`docs/estrategia-app-ios.md`](../estrategia-app-ios.md).
Comandos: [`android/README.md`](../../android/README.md).

## 1. O que é igual ao iPhone

- Telas: Login (e-mail e senha, Continuar com o Google, Esqueci minha senha), Criar conta (as três etapas do site),
  Início (o uso do mês do administrador, sem plano, os quatro números, o que aguarda a assinatura e os Últimos envelopes, desde 02/12/2026), Envelopes (filtros, busca,
  páginas sob demanda), Envelope (situação, Assinar agora, documentos com prévia, destinatários com forma de envio,
  autenticação e cada etapa, mensagem, arquivos da conclusão, reenviar, histórico, anular com motivo, SHA-256 e
  carimbo do tempo), Enviar documento (arquivos, digitalização, fotos, assunto e mensagem, destinatários, ordem e as
  conferências antes de enviar), Destinatário (contatos e recentes, papel, forma de envio, autenticação, CPF ou CNPJ),
  Notificações (todas e não lidas; lida, não lida e Excluir pelo gesto e pelo toque longo, e Excluir lidas no menu, sempre com o diálogo de confirmação antes; excluir é definitivo, sem Arquivar nem a aba Arquivadas, 03/12/2026), Conta (bloqueio, notificações, ajuda, termos,
  privacidade, sair e Excluir minha conta), Acesso suspenso e bloqueio.
- Núcleo `android/core` (Kotlin puro), espelho do `ios/ODSignCore`: os mesmos modelos, mensagens de erro, regras do
  envelope e do destinatário, telefone igual ao `App\Support\Phone`, datas em pt-BR, dados de exemplo e servidor falso.
  Os testes portam os do iPhone e decodificam as mesmas fixtures do `MobileAppFixturesTest`.
- Design system do `Theme.swift`: só a paleta oficial e as cores de feedback, raio 8 nos botões e campos e 10 nos
  cartões, pílulas de situação, cartões brancos com a borda Linha, alertas de canto reto, formulários agrupados com
  cabeçalho em caixa-alta e rodapé, barra de abas com o "+" do Enviar no meio e o número de não vistas, ícones Bootstrap
  Icons em contorno com os nomes do app web (`scripts/icons/build.mjs` grava os vetores do Android e o catálogo
  `IconCatalog.kt` a partir de `scripts/icons/map.json`).

## 2. O que muda por ser Android

| iPhone | Android | Por quê |
|---|---|---|
| Fonte do sistema (SF) com Dynamic Type | Inter (Display nos títulos grandes), em `sp`, com a mesma escala de estilos | A fonte do sistema do Android é a Roboto, que a marca não usa; `sp` segue o tamanho de fonte escolhido no Android |
| Login, cadastro e senha nas telas do app; Google pelo OAuth com PKCE no ASWebAuthenticationSession e a Apple (regra 4.8 da App Store) | As mesmas telas, com e-mail e senha ou **Continuar com o Google** pelo Credential Manager, sem a Apple nem o código por SMS (decisões de 30/11/2026) | O Credential Manager mostra a conta Google do aparelho, sem navegador; a Play Store não pede um login equivalente ao do Google |
| Keychain | Token cifrado com AES-GCM por uma chave do Android Keystore, sem backup (`allowBackup=false`) | O token é deste aparelho |
| Face ID / Touch ID / código | BiometricPrompt: biometria ou o bloqueio de tela | "Bloquear com a biometria" |
| APNs | Firebase Cloud Messaging (§ 3) | |
| Universal Links | App Links (`/.well-known/assetlinks.json`, § 4) | |
| VisionKit | Digitalização do Google (ML Kit), entregue como PDF, sem pedir a câmera | Roda no Google Play Services |
| PhotosPicker / fileImporter | Seletor de fotos e seletor de documentos do sistema | Sem permissão de armazenamento |
| CNContactPicker | Seletor de contatos do sistema, que entrega o e-mail (envio por e-mail) ou o celular (WhatsApp e SMS) escolhido | Sem a permissão de contatos |
| Quick Look | Prévia do PDF no app (PdfRenderer), com zoom e compartilhar | |
| SFSafariViewController (Assinar agora, ajuda, termos) | Guia do navegador; ao voltar, o envelope e os contadores atualizam | |
| Folha de compartilhar | Seletor de compartilhamento do Android (FileProvider) | |
| Avaliação da App Store | Avaliação da Play Store (In-App Review), nas mesmas condições | |
| Arrastar para reordenar, deslizar para apagar | Setas para subir e descer e a lixeira em cada linha; nas notificações, deslizar e o toque longo | Acessível e sem gesto escondido |
| Folhas ("sheets"), confirmações e menus | Telas por cima com fechar (X), diálogos e menus suspensos do Android | |
| Número no ícone do app | O Android mostra o ponto/número pelas notificações | Não há API de número do ícone |

Só modo claro e só retrato, como o iPhone. Android 9 (API 28) ou mais novo; alvo API 36 (o exigido pela Play Store),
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
  `UNREGISTERED` e `SENDER_ID_MISMATCH` tiram o token do aparelho. A falha de um aparelho (credencial recusada, rede) não impede os outros, iPhone incluído.
- O texto passa pelo Google, que não está no Acordo de tratamento de dados: o push do Android leva sempre só o tipo do
  aviso ("Destinatário assinou", "Toque para ver no ODSign."), sem assunto nem nomes
  (`PushNotifications::androidMessage`). Mandar o texto completo pede o Google como suboperador nos documentos legais.

## 4. App Links

`GET /.well-known/assetlinks.json` (`AssetLinksController`, `MobileApp::assetLinks`) libera o pacote
(`ANDROID_PACKAGE`, padrão `br.com.odsign.app`) com os certificados de `ANDROID_CERT_SHA256` (SHA-256 no formato
`AA:BB:…`, separados por vírgula: o da assinatura de apps da Play Store e o de upload); sem certificado, 404. O manifesto
declara `https://app.odsign.com.br/envelopes/…` e `/notificacoes` com `autoVerify`; os endereços de download e de
documento que chegarem ao app seguem para o navegador. Os links de assinatura (`/assinar`, `ods.li`) não abrem no app.

## 5. Login, cadastro e aparelho

- Telas nativas (`features/auth`, desde 30/11/2026), com a API de [`app-login.md`](app-login.md): ao abrir o login, o
  app lê `GET /api/app/auth/options?platform=android` (se falhar, mostra só o e-mail e a senha, sem o Google nem o
  Criar conta); Entrar (`auth/login`); Esqueci minha senha (código de 6 dígitos por e-mail e a senha nova, com a
  contagem do Reenviar código pelo `resend_in`); Criar conta em três etapas (e-mail e o aceite das novidades, igual ao
  `MarketingConsent::emailText`; nome, sobrenome, celular, empresa opcional e senha; código por SMS, com Reenviar código
  e Alterar celular), com a linha dos Termos de uso e da Política de privacidade (`terms_url` e `privacy_url`, na guia
  do navegador). Toda entrada bem-sucedida guarda o token no Keystore e segue como antes (Início, pedido das
  notificações e o link pendente). Cadastro vencido volta ao início (`code: expired`); o Google vencido volta à etapa 2
  pedindo uma senha (`identity_expired`). Nenhum plano, preço ou teste grátis aparece no app.
- Layout da entrada (30/11/2026, `docs/identidade-visual/10-app-boas-vindas`): a tela inicial sem sessão é a de
  boas-vindas, com o fundo do topo do site (nanquim com os brilhos de ultramar e luz), o logotipo negativo
  (`brand_logo_negativo`), "Do combinado / ao assinado.", a arte `welcome_art` e as pílulas **Primeiros passos** e
  **Já tenho uma conta**. Cada uma abre uma folha (Continuar com Google; Continuar com um e-mail ou Usar e-mail e senha;
  o aceite das novidades, o mesmo da tela do e-mail; os Termos de uso e a Política de privacidade; Cancelar). As telas
  brancas (e-mail do cadastro, Entrar, etapas 2 e 3 e senha nova) têm o botão redondo no alto (X volta às boas-vindas,
  a seta à etapa anterior), o símbolo, o título centrado, campos em pílula cinza e o botão principal cinza até os campos
  estarem preenchidos. Pela folha, o Google sem conta já começa o cadastro com o `identity` e abre na etapa 2.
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
| `app/src/main/kotlin/.../app` | `AppModel` (sessão, abas e pilhas de telas, links, push, bloqueio; o `GoogleSignIn` em interface), `MainActivity` (intents: App Links, Compartilhar/Abrir com, toque no push, biometria), `ODSignApplication`, `AndroidServices` (Keystore, preferências, plataforma, Credential Manager do Google), `push/PushService`. |
| `.../app/design` | `Theme` (paleta, Inter e estilos), `Icon` e `IconCatalog` (gerado), `Components` (botões, pílulas, cartões, alertas, formulários), `Chrome` (abas, barras, puxar para atualizar, deslizar, campos, chaves, diálogos, menus), `System` (guia do navegador, arquivos, compartilhar, PDF, avaliação). |
| `.../app/features` | `auth` (`AuthModel`, estado da entrada sem nada do Android, e `AuthScreens`: login, senha nova, cadastro e a senha para ligar o Google), `root` (abertura, acesso suspenso, bloqueio, abas, prévia do PDF), `home`, `envelopes`, `send`, `notifications`, `account`. |
| `app/src/main/res` | Vetores dos ícones e da marca (gerados), ícone adaptativo com o monocromático, Inter (OFL) e o tema. |
| `app/src/test` | `AppModelTest` (sessão, login com senha e com o Google falso, confirmação da senha, cadastro, senha nova, links, arquivo recebido, bloqueio) e `ScreensTest` (Robolectric + Roborazzi: percorre o app com os dados de exemplo e grava a imagem de cada tela). |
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
pela versão 2 (1.1.0, login nas telas do app), que reiniciou a análise no Google (30/11/2026). A
conta de revisão é a da Apple (`ios:review-account`), com a senha digitada pelo dono no Play Console. O `ANDROID_CERT_SHA256` já tem o SHA-256 da
assinatura de apps da Play e o da chave de upload, e o Google Cloud tem um cliente Android para cada SHA-1
(`docs/modulos/app-login.md`).

## Resumo das regras

App do Android (`android/`, desde 30/11/2026; técnica aqui, comandos em `android/README.md`): Kotlin + Compose, Android
9+, só celular, retrato e modo claro, mesmas telas e regras do iPhone com o design system dele (Inter no lugar da fonte do
sistema, ícones Bootstrap do gerador do app web); login, cadastro e senha nova nas telas do app, com o Google pelo
Credential Manager (cliente Web no Superadmin e cliente Android com o SHA-1 no Google Cloud), sem plano nem preço; núcleo `android/core` espelho do `ODSignCore`, com as mesmas fixtures;
tudo compila, testa e assina no Linux (`android/scripts/docker-gradle.sh`), sem GitHub Actions; chave de upload só em
`android/signing/` (fora do git). Push pelo Firebase desligado até a configuração (app e servidor), sempre só com o tipo
do aviso; App Links pelo `/.well-known/assetlinks.json` com `ANDROID_CERT_SHA256`.
