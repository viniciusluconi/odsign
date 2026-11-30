# App do Android — módulo técnico

O app Android do ODSign (`android/`, desde 30/11/2026) é o app do iPhone em Kotlin e Jetpack Compose: as mesmas telas,
funções, textos e regras, com o mesmo design system, mudando só o que é próprio da plataforma. Usa a mesma API do app
(`/api/app/*`), o mesmo login com PKCE e as mesmas regras das lojas (nada de plano, preço, cadastro ou compra; exclusão
da conta pelo app). Base: [`docs/modulos/app-ios.md`](app-ios.md) e [`docs/estrategia-app-ios.md`](../estrategia-app-ios.md).
Comandos: [`android/README.md`](../../android/README.md).

## 1. O que é igual ao iPhone

- Telas: Login, Início (os quatro números, o que aguarda a assinatura e a atividade recente), Envelopes (filtros, busca,
  páginas sob demanda), Envelope (situação, Assinar agora, documentos com prévia, destinatários com forma de envio,
  autenticação e cada etapa, mensagem, arquivos da conclusão, reenviar, histórico, anular com motivo, SHA-256 e
  carimbo do tempo), Enviar documento (arquivos, digitalização, fotos, assunto e mensagem, destinatários, ordem e as
  conferências antes de enviar), Destinatário (contatos e recentes, papel, forma de envio, autenticação, CPF ou CNPJ),
  Notificações (todas, não lidas e arquivadas, lida e arquivar), Conta (bloqueio, notificações, ajuda, termos,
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
| ASWebAuthenticationSession efêmera | Guia do navegador (Custom Tab) e o esquema `odsign://entrar` no manifesto | O PKCE protege: quem interceptar o código sem o verificador não o troca. O verificador fica guardado até a volta, porque o Android pode fechar o app enquanto o navegador está aberto |
| Login com e-mail e senha ou código por SMS, sem o Google (regra 4.8 da App Store) | Login com e-mail e senha ou **Continuar com o Google**, sem o código por SMS (decisão de 30/11/2026) | A Play Store não pede um login equivalente ao do Google; o Google funciona na guia do navegador (não funciona em WebView) |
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

## 5. Login e aparelho no servidor

- O app abre `/app/entrar?…&plataforma=android`; `AppLogins::start` guarda a plataforma na sessão
  (`login.app_platform`) e `AppLogins::pendingPlatform` a devolve. Com o Android, a tela de login mostra o Continuar com
  o Google e não mostra o código por SMS (`LoginController::show`); `POST /login/sms` recusa; `/google` vai ao Google (no
  iPhone continua voltando ao login); o vínculo do Google a uma conta existente se confirma só com a senha; e-mail do
  Google sem usuário do ODSign volta ao login com a mensagem neutra, sem levar ao cadastro. A volta ao app é a mesma
  (`LoginHandoffs::complete` → `AppLogins::complete` → `odsign://entrar?code=`), com o método `google`.

- `POST /api/app/sessions` aceita `device.platform` (`ios` ou `android`; sem ele, `ios`) e grava o aparelho com a
  plataforma (nome padrão "Android").
- `PUT /api/app/device` aceita `platform`; o token do push é hexadecimal no iPhone e, no Android, letras, números, `:`,
  `-` e `_` (sem mudar maiúsculas e minúsculas).
- User-Agent do app: `ODSign-Android/<versão> (<build>; Android <versão>)`.

## 6. Código em `android/`

| Pasta | Conteúdo |
|---|---|
| `core/` | Núcleo Kotlin (kotlinx.serialization e coroutines): `models`, `api` (cliente, erros em português, multipart, HttpURLConnection), `auth` (PKCE, login, links), `domain`, `mock`. |
| `app/src/main/kotlin/.../app` | `AppModel` (sessão, abas e pilhas de telas, links, push, bloqueio), `MainActivity` (intents: login, App Links, Compartilhar/Abrir com, toque no push, biometria), `ODSignApplication`, `AndroidServices` (Keystore, preferências, plataforma), `push/PushService`. |
| `.../app/design` | `Theme` (paleta, Inter e estilos), `Icon` e `IconCatalog` (gerado), `Components` (botões, pílulas, cartões, alertas, formulários), `Chrome` (abas, barras, puxar para atualizar, deslizar, campos, chaves, diálogos, menus), `System` (guia do navegador, arquivos, compartilhar, PDF, avaliação). |
| `.../app/features` | `root` (abertura, login, acesso suspenso, bloqueio, abas, prévia do PDF), `home`, `envelopes`, `send`, `notifications`, `account`. |
| `app/src/main/res` | Vetores dos ícones e da marca (gerados), ícone adaptativo com o monocromático, Inter (OFL) e o tema. |
| `app/src/test` | `AppModelTest` (sessão, login com PKCE, links, arquivo recebido, bloqueio) e `ScreensTest` (Robolectric + Roborazzi: percorre o app com os dados de exemplo e grava a imagem de cada tela). |
| `metadata/` | Página da Play Store, segurança dos dados, classificação e notas para a revisão. |

## 7. Testes

- Núcleo: `android/scripts/docker-gradle.sh :core:test` (os testes do `ODSignCoreTests` portados, com as fixtures).
- App: `android/scripts/docker-gradle.sh :app:recordRoborazziDebug` (estado do app e telas na JVM, sem emulador; as
  imagens servem de conferência visual e de capturas da loja).
- Servidor: `tests/Feature/MobileAppApiTest.php` (push pelo Firebase só com o tipo do aviso, token morto, nada sai sem
  credenciais, login que registra o aparelho Android, assetlinks).

## 8. Publicação (passo a passo)

1. Conta de desenvolvedor do Google Play: a da organização Orvya Digital (exceção do dono à independência do Orvya,
   30/11/2026; o ODSign aparece na loja como app da Orvya Digital).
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
A versão 1 (1.0.0) foi enviada direto para Produção (Brasil), sem os testes internos, e está em análise no Google. A
conta de revisão é a da Apple (`ios:review-account`), com a senha digitada pelo dono no Play Console.

## Resumo das regras

App do Android (`android/`, desde 30/11/2026; técnica aqui, comandos em `android/README.md`): Kotlin + Compose, Android
9+, só celular, retrato e modo claro, mesmas telas e regras do iPhone com o design system dele (Inter no lugar da fonte do
sistema, ícones Bootstrap do gerador do app web); núcleo `android/core` espelho do `ODSignCore`, com as mesmas fixtures;
tudo compila, testa e assina no Linux (`android/scripts/docker-gradle.sh`), sem GitHub Actions; chave de upload só em
`android/signing/` (fora do git). Push pelo Firebase desligado até a configuração (app e servidor), sempre só com o tipo
do aviso; App Links pelo `/.well-known/assetlinks.json` com `ANDROID_CERT_SHA256`.
