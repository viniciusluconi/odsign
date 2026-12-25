# Login, cadastro e senha nos apps do celular

Decisão de 30/11/2026: os apps do iPhone e do Android entram, criam a conta e recuperam a senha **nas próprias telas**,
sem abrir a página do ODSign no navegador. No iPhone, também **Continuar com o Google** e **Iniciar sessão com a Apple**
(a regra 4.8 da App Store pede a Apple junto do Google); no Android, Continuar com o Google (Credential Manager).

O login antigo pelo navegador com PKCE (`/app/entrar` + `POST /api/app/sessions`, [`app-ios.md`](app-ios.md) § 1)
continua no servidor para as versões já publicadas dos apps.

Regras das lojas: nenhuma tela de plano, preço, teste grátis ou compra no app; desde 16/12/2026, o administrador abre Plano e
cobrança pela página do site (`app-menu-e-configuracoes.md`). O cadastro cria a conta no
plano do cadastro (o mesmo do site), e o app não diz qual é o plano.

## Telas (30/11/2026, aprovadas pelo dono)

As mesmas nos dois apps (`ios/ODSign/Features/Auth`, `android/…/ui/auth`), com os mesmos textos e a mesma ordem. Desde
16/12/2026, o desenho é o da entrada do app web no celular (`docs/design-system.md` › Apps do celular), com as opções de entrar
num painel embutido no pé das boas-vindas, sem folha; a lista abaixo é a de 30/11/2026 e vale para a ordem e os textos:

1. **Boas-vindas**: o fundo do topo do site (`.s-hero-dark`: nanquim com o brilho ultramar no canto de cima e o luz
   embaixo), o logotipo negativo, "Do combinado / ao assinado." (a segunda linha em luz), a ilustração do documento
   assinado com os avisos "Paolla · Assinou agora" e "Contrato · 2 de 3 assinaram" (`WelcomeArt` no iPhone,
   `welcome_art` no Android; a origem fica em `docs/identidade-visual/10-app-boas-vindas`) e os botões
   **Primeiros passos** (branco; no iPhone, o vidro branco) e **Já tenho uma conta** (contorno; no iPhone, o vidro).
   No iPhone, a tela fica sempre no escuro e o que abre por cima dela segue a aparência do iPhone.
2. **Painel de baixo**: "Primeiros passos" ou "Entrar", com Continuar com Google, Continuar com a Apple (só no
   iPhone), Continuar com um e-mail (no Entrar, "Usar e-mail ou telefone"; sem o telefone nas opções, "Usar e-mail e senha"), os Termos de uso e a Política de privacidade e Cancelar (no iPhone,
   o X no canto do painel).
3. **Telas de e-mail** em tela cheia, com o botão no canto (X fecha, a seta volta), o símbolo, o título, os campos e o
   botão principal apagado até dar para seguir (no Android, brancas, com o título centrado e os campos em pílula cinza;
   no iPhone, no fundo do sistema, claro ou escuro, com o X ou a seta na barra do sistema, o título à esquerda, o rótulo
   acima de cada campo e o botão principal no vidro): "Olá! Boas-vindas ao ODSign"
   (cadastro, com "Entrar em uma conta existente" no pé), "Entre na sua conta do ODSign" (login, com "Esqueceu a
   senha?" e "Crie uma conta nova"), as etapas 2 e 3 do cadastro e a nova senha.

Sem "link de acesso por e-mail": o servidor não tem essa entrada.

**Entrar com o número de telefone** (24/12/2026; iPhone 1.7.0 e Android 1.6.0; regras em [`login-telefone.md`](login-telefone.md)),
na tela "Entre na sua conta do ODSign", como no site:

- O Google (e a Apple, no iPhone) fica acima do campo, à vista desde a abertura, e não muda de lugar.
- Um campo só, "E-mail ou número de telefone" (`LoginIdentifier` nos dois núcleos, com as regras de `resources/js/lib/loginId.ts`).
  Com o e-mail reconhecido, a senha desliza por baixo e o botão passa de Continuar a Entrar; com o telefone, ele ganha a máscara e
  Continuar leva ao código, sem senha.
- "Digite o código" (`PhoneCodeView` no iPhone, `PhoneCodePage` no Android): a frase com o número mascarado, as seis caixas,
  Reenviar código com a contagem, o outro canal (com a contagem própria) e **Entrar com o e-mail**. A tela é a mesma com e sem conta.
- Sem `phone` nas opções, o campo é só do e-mail e a senha já aparece, como antes.
- No iPhone, a senha fechada continua na tela, sem altura, para o preenchimento automático pôr o e-mail e a senha de uma vez.

## Contrato (`/api/app/auth/*` e `/api/app/signup*`, sem token)

Todas as rotas recebem e devolvem JSON (`Accept: application/json`). Os erros seguem a API do app: `422` com
`{message, errors: {campo: [texto]}}` (e às vezes `code`), `403` com `{message, code}` e `429` quando passa do limite.
O `device` é o mesmo de `POST /api/app/sessions`: `{platform: "ios"|"android", name, model, os_version, app_version}`.

Toda entrada bem-sucedida responde **200** com:

```json
{"status": "signed_in", "token": "ods_…", "data": { "…": "o mesmo Me de GET /api/app/me" }}
```

As recusas de conta usam **403** `{message, code}`, com `code` entre `conta`, `bloqueado`, `suspensa` e
`celular` (as mesmas do login antigo; a `plano` deixou de existir em 23/12/2026) ou `refused` (outras recusas do Google e da Apple, com o texto pronto em `message`).

### `GET /api/app/auth/options?platform=ios|android`

O que a tela de login mostra:

```json
{"data": {
  "signup": true,
  "password_reset": true,
  "google": {"client_id": "000-abc.apps.googleusercontent.com"},
  "apple": true,
  "phone": {"channels": ["whatsapp", "sms"]},
  "terms_url": "https://odsign.com.br/termos-de-uso",
  "privacy_url": "https://odsign.com.br/privacidade",
  "password_min": 6
}}
```

- `signup`: o cadastro público está disponível (sem ele, o app esconde "Criar conta").
- `google`: `null` quando o Continuar com o Google não está pronto. No iPhone, `client_id` é o do cliente OAuth do tipo
  iOS (o app faz o OAuth com PKCE no `ASWebAuthenticationSession` e troca o código pelo `id_token` direto no Google). No
  Android, é o do cliente do tipo Aplicativo da Web, usado como `serverClientId` no Credential Manager.
- `apple`: só no iPhone e só com a integração Apple ligada no Superadmin.
- `phone`: os canais prontos para o código de entrar com o telefone, o padrão primeiro; `null` quando não há (o campo é só do
  e-mail). O app ignora um canal que não conhece, e as versões antigas ignoram o campo.

### `POST /api/app/auth/login`

`{email, password, device}` → `signed_in`. Senha errada: `422` com `errors.email = ["E-mail ou senha incorretos."]`.

### `POST /api/app/auth/phone/code` e `POST /api/app/auth/phone/verify` (24/12/2026)

- `code`: `{phone, channel?}` (`whatsapp` ou `sms`; sem ele, o padrão) → `200` com `{phone, channel, channels, sms_reserve, ttl,
  resend_in}` (`phone` mascarado; `ttl` em minutos, 10 ou, no SMS pela Comtele, 5; fixture `auth-phone-code.json`), **igual com e sem conta**: o envio sai depois da resposta. Número
  inválido ou limite: `422` com `errors.phone`. Entrada pelo celular desligada: `403` com `code: refused`.
- `verify`: `{phone, code, device}` → `signed_in`. Código errado, vencido ou de um número sem conta: `422` com `errors.code`, a mesma
  frase. Com o app autenticador, o Superadmin recebe o desafio das duas etapas; quem usa o WhatsApp nelas entra direto.

### Verificação em duas etapas (03/12/2026; app autenticador desde 07/12/2026; também pelo WhatsApp desde 11/12/2026)

Quem ativou a verificação em duas etapas (`docs/estrategia-login.md`, seção 11) não recebe o token no login (senha,
Google, Apple ou nova senha): a resposta é `403` com `{message, code: "two_factor", challenge, expires_in, method}`.
`method` é `totp` (app autenticador, fixture `auth-two-factor.json`) ou `whatsapp` (fixture
`auth-two-factor-whatsapp.json`), que traz também `phone` (mascarado), `resend_in` e `send_error`: o servidor já mandou o
código pelo WhatsApp junto com o desafio (`send_error` diz por que não saiu, e a `message` diz para onde foi). O código
de 6 dígitos (ou um código de recuperação, texto livre) volta por `POST /api/app/auth/two-factor {challenge, code,
device}` → `signed_in`. No WhatsApp, **Reenviar código** é `POST /api/app/auth/two-factor/whatsapp {challenge}` →
`{status: "sent", phone, resend_in}` (fixture `two-factor-whatsapp-sent.json`; antes do intervalo ou acima do limite por
hora, `422` com `errors.code`). Código errado: `422` com `errors.code`; 5 erros travam por 5 minutos; desafio vencido ou
já usado: `403` com `code: refused` (volte ao login).

Versões publicadas: a 1.2.0 (iPhone e Android) e a 1.3.x (iPhone) conhecem o app autenticador e o SMS e tratam uma forma
desconhecida como o app autenticador. Com `whatsapp`, abrem a tela do app autenticador, e o código que chegou pelo
WhatsApp entra nela, porque o servidor já o enviou (sem Reenviar: para outro código, entrar de novo depois de 60 s). As
mais antigas mostram a `message`. As versões novas (código atual dos dois apps) abrem a tela do WhatsApp.

**iPhone:** o núcleo traz o `403` como `AuthResult.twoFactor(TwoFactorChallenge)` nas quatro entradas (`login`, `google`,
`apple`, `resetPassword`), com `method` (`.totp`, `.whatsapp`; sem o campo ou desconhecido, `.totp`), `phone`, `resendIn`
e `sendError`; `APIClient.verifyTwoFactor` manda o código e `resendTwoFactorWhatsApp` reenvia (`TwoFactorCodeSent`; testes
em `NativeAuthTests` com as fixtures). A tela `TwoFactorView` (`ios/ODSign/Features/Auth`) abre depois da senha e da
nova senha (por cima do login; a seta volta ao login) e depois do Google, da Apple ou da senha que liga a conta (em tela
cheia; o X volta às boas-vindas). Três modos, no desenho das telas de código ([`app-ios.md`](app-ios.md) › Design): app
autenticador (seis caixas), WhatsApp (seis caixas, a frase com o celular, **Reenviar código** com a contagem do
`resend_in` e o `send_error` no aviso) e código de recuperação (campo de texto livre); a forma do desafio e o código de
recuperação ficam um na "Tentar de outra forma" do outro. Desafio vencido ou já usado (`403`) volta ao login com o texto
do servidor. No modo de demonstração (`-ODSignMock`), a senha `duas-etapas` abre a tela do app autenticador e
`duas-etapas-whatsapp` a do WhatsApp, e qualquer código entra.

**Android:** o `ApiClient.error` lê o `403` com `code: two_factor` como `ApiError.TwoFactorRequired`, e as quatro entradas
(`login`, `google`, com ou sem a senha que liga a conta, e `passwordReset`) o devolvem como
`AuthResult.TwoFactor(TwoFactorChallenge)` (com `method`, `phone`, `resendIn` e `sendError`); `ApiClient.twoFactor` manda
o código e `twoFactorWhatsApp` reenvia. As regras da tela ficam no núcleo, em `TwoFactorFlow` (`core/.../auth/TwoFactor.kt`,
testes em `TwoFactorTest` com as fixtures): a forma do desafio (`primary`: app autenticador ou WhatsApp) e o código de
recuperação, as frases e a conferência do código antes do servidor (6 dígitos; o de recuperação em texto livre, até 20
caracteres). O `AuthModel` abre a etapa `TWO_FACTOR` na forma do desafio depois de qualquer entrada (no WhatsApp, com a
contagem do Reenviar no `resend_in` e o `send_error` no aviso; `resendTwoFactor` pede outro) e, com o desafio vencido ou
outra recusa (`403`), volta ao login com o texto do servidor; a seta também volta ao login. A tela segue o desenho de
verificação das contas do Google ([`app-android.md`](app-android.md) › Design): ícone num círculo `primaryContainer`
(`ShieldLock`, `brand-whatsapp`, `Password`), título "Verificação em duas etapas", a frase, seis caixas de 48 × 56 (ou o
campo contornado do código de recuperação), Confirmar preenchido, **Reenviar código** no WhatsApp e "Tentar de outra
forma" como lista do M3. No servidor falso (`MockTransport`), a senha `duas-etapas` pede o código do app e
`duas-etapas-whatsapp` o do WhatsApp; vale `123456` ou o código de recuperação `abcd-efgh`.

### `POST /api/app/auth/google` e `POST /api/app/auth/apple`

- Google: `{id_token, password?, device}`.
- Apple: `{identity_token, authorization_code?, first_name?, last_name?, password?, device}`. A Apple manda o nome só
  na primeira vez, e o app repassa o que recebeu.

Respostas (sempre 200, com `status`):

- `signed_in`: vínculo já existente (ou convite que nunca entrou), entra.
- `{"status": "confirm", "email": "ana@empresa.com", "message": "…"}`: o e-mail já tem conta no ODSign e ainda não
  está ligado a este Google ou Apple. O app pede a senha da conta e repete **a mesma chamada** com `password`. Senha
  errada: `422` com `errors.password`.
- `{"status": "signup", "identity": "<opaco>", "email": "…", "first_name": "…", "last_name": "…"}`: não há conta com o
  e-mail. O app abre o cadastro com o e-mail travado e manda `identity` em `POST /api/app/signup`. A conta nasce ligada
  ao Google ou à Apple, sem pedir senha. O `identity` vale por 60 minutos.

### Recuperar a senha

- `POST /api/app/auth/password/code` com `{email}` responde sempre `200`
  `{message, ttl: 10, resend_in: 60}`, sem revelar se o e-mail existe. Se existir, um código de 6 dígitos vai para o
  e-mail.
- `POST /api/app/auth/password/reset` com `{email, code, password, device}` → `signed_in` (a senha nova já vale, os
  outros aparelhos e navegadores saem e a pessoa entra). Erros: `422` com `errors.code` (código errado ou expirado) ou `errors.password`.

### Cadastro (as mesmas três etapas do site)

1. `POST /api/app/signup` com `{email, identity?: string}` →
   `200 {"signup": "<opaco>", "email": "…", "identity": true|false}`. Quando `identity` é `true`, a etapa 2 não pede
   senha. O e-mail já cadastrado responde `422` com `code: "exists"` e `errors.email` (o app oferece "Entrar"). Com o
   cadastro indisponível, `422` com `code: "unavailable"`.
2. `POST /api/app/signup/details` com `{signup, first_name, last_name, company?, password?, device}` →
   `200 {"message": "Código enviado para ana@empresa.com.", "masked": "ana@empresa.com", "ttl": 10, "resend_in": 60}`:
   o código vai só por e-mail (07/12/2026, sem celular; `masked` é o e-mail inteiro). Com `identity` (Google ou Apple) e
   `device`, a conta nasce aqui, sem código, e a resposta é `signed_in`. Sem `device` (apps publicados antes de
   07/12/2026), a etapa do código continua também com `identity`, e o `phone` que eles mandam é ignorado. Os erros de
   campo vêm em `errors.<campo>`; os gerais (limites, espera), em `message` com `errors: {}`.
3. `POST /api/app/signup/resend` com `{signup}` → a mesma resposta da etapa 2.
4. `POST /api/app/signup/verify` com `{signup, code, device}` → `signed_in`. Código errado: `422` com
   `errors.code`. (Os apps também tratam `code: "identity_expired"`, que volta à etapa 2 pedindo uma senha; o
   servidor de hoje não o manda.)

Cadastro vencido ou `signup` inválido: `422` com `code: "expired"`, e o app volta ao início do cadastro.

### Sessão do Firebase (16/12/2026, Fase 3 de `docs/integracoes/firebase-auth.md`)

Vale para os apps que mandam `X-ODSign-Session: firebase` (iOS 1.4.0 e Android 1.3.0) e para quem tem a funcionalidade
`auth.firebase.apps`. As versões publicadas não mandam o cabeçalho e seguem com o token sozinho.

- **Entrada:** o `signed_in` (senha, Google, Apple, nova senha, duas etapas, cadastro) traz, além do `token`, o objeto
  `firebase: {id_token, refresh_token, expires_in}`.
  - O token do aparelho fica ligado ao Firebase (`api_tokens.firebase_uid`, `FirebaseDeviceSessions`).
  - A partir daí, toda chamada precisa também de `X-Firebase-Token: <id_token>`.
  - Sem ele, vencido, de outra pessoa ou de antes de um corte das sessões, a resposta é
    `401 {code: "firebase_session"}`.
- **Senha:** conferida no Firebase (`PasswordCheck`), com a do ODSign de reserva.
- **Renovação:** `POST /api/app/auth/firebase/refresh {refresh_token}`, com o token do aparelho no Bearer.
  - `{status: "refreshed", firebase}`: o app guarda a sessão nova.
  - `{status: "legacy"}`: a funcionalidade foi desligada, o vínculo é desfeito e o app esquece a sessão e segue com o token.
  - `401`: a sessão acabou, e o app volta ao login. Só ele a termina: com o limite de pedidos (429), o servidor fora ou uma
    resposta que não se entende, o app mostra o erro, guarda a sessão e tenta de novo no pedido seguinte.
  - Os apps renovam um minuto antes de vencer e quando recebem o `firebase_session`, uma vez, repetindo o pedido.
- **Troca da senha** (`PUT /api/app/profile/password`, 22/12/2026): os outros aparelhos e os navegadores saem, e a resposta
  traz `firebase` com a sessão nova deste aparelho, que o app guarda como em qualquer resposta. Sem resposta do Firebase, o
  objeto não vem, o token volta a valer sozinho e a renovação seguinte responde `legacy`.
- **Aparelho já conectado:** o `GET /me` traz `firebase_session`, que pode ser:
  - `active`;
  - `available`: o app chama `POST /api/app/auth/firebase/session`, sem a senha, e recebe `{status: "active", firebase}`;
  - `off`: o app esquece a sessão guardada.
- **Onde fica:** no `ODSignCore` (`APIClient`, `FirebaseSession.swift`) e no `core` do Android (`ApiClient`,
  `FirebaseSession.kt`), sem o SDK do Firebase. A sessão fica cifrada ao lado do token: no Keychain
  (`FirebaseKeychainStore`) e no Android Keystore (`KeystoreTokenStore`). Sair ou perder a sessão apaga as duas;
  ao sair, uma cópia cifrada espera só até o servidor confirmar o encerramento (`EndedSession`, `docs/modulos/app-ios.md`).
- **Fixtures:** `auth-signed-in-firebase`, `firebase-session-required`, `me-firebase`, `firebase-refreshed`,
  `firebase-session-active` e `firebase-legacy`.

### Versão mínima (16/12/2026, Fase 4 de `docs/integracoes/firebase-auth.md`)

Definida em Superadmin › Configurações › Apps do celular. Abaixo dela, toda rota `/api/app/*` responde
`403 {code: "inactive", update: true, minimum, message}`, com a mensagem para atualizar na loja (`EnsureAppVersion`,
pela versão do User-Agent). Todas as versões publicadas mostram esse `inactive` na tela cheia de acesso suspenso, com a
mensagem do servidor. As que leem o `update` (22/12/2026) mostram **Atualize o ODSign**, com o Atualizar, que abre a loja, e o
Tentar de novo, sem o Sair: a sessão continua guardada. Vale também antes de entrar, nas opções da entrada.

## No servidor

| Peça | O que faz |
|---|---|
| `Mobile\AuthController` | Opções da tela, e-mail e senha, Google, Apple e a nova senha com o código por e-mail (`EmailCodes`, finalidade `password`, e-mail `Notifier::passwordCode`). |
| `Mobile\SignupController` | As três etapas do cadastro do site (`SignupService`, `EmailCodes`), com o andamento num `signup` cifrado em vez da sessão. |
| `Mobile\DeviceSessions` | Fim de toda entrada dos apps: token do aparelho, `user_devices` e log (também o do login antigo, `SessionController`). |
| `Auth\IdTokens` | Confere o `id_token` do Google e o `identityToken` da Apple pelas chaves públicas (JWKS em cache por uma hora), o emissor, o destinatário e a validade. |
| `Auth\GoogleLogin` / `Auth\AppleLogin` | As regras de vínculo do site (pelo `sub`; conta já usada confirma com a senha; o Superadmin também entra, desde 01/12/2026), com o provedor `google` ou `apple` em `user_identities`. |
| `Auth\AppleSignIn` | Integração `apple` (Superadmin › Integrações › Apple: Team ID, Key ID e a chave .p8 do serviço Sign in with Apple). Troca o `authorizationCode` pelo refresh token (cifrado em `user_identities.secret`) e o revoga quando o usuário é excluído (`RevokeAppleSignIn`, na fila; App Store 5.1.1(v)); como a exclusão é definitiva desde 02/12/2026 e o vínculo sai com o usuário, o job leva o refresh token, cifrado na fila (`ShouldBeEncrypted`). Nasce desligada. |

- A funcionalidade `login.apple` é de base, como a `login.google`, e o botão só aparece com a integração ligada.
- O Continuar com o Google dos apps usa a mesma integração `google`. O Android usa o Client ID de Aplicativo da Web, e
  o iPhone, o **Client ID do iOS** (campo novo da integração). O token do aparelho é aceito com qualquer um dos dois.
- Limites: `throttle:login` (5 por minuto por e-mail e IP) no login e no pedido do código, e os tetos de senha errada por
  rede e por conta, os mesmos do site (`LoginAttempts`, `docs/estrategia-login.md`). Por rede e por rota, 60 por minuto no
  Google, na Apple, no código das duas etapas e na nova senha, e 10 em cada etapa do cadastro: a rede pode ser a de um
  escritório inteiro, e cada código tem o próprio limite por pessoa. Senha errada ao ligar o Google ou a Apple: 5
  tentativas em 10 minutos por usuário. No telefone, os limites do site, somados (`PhoneLogin`).
- Testes: `tests/Feature/MobileAppNativeAuthTest.php` e as respostas em `MobileAppFixturesTest::test_auth_shapes_for_the_apps`.

## Configuração (uma vez)

1. **Apple Developer**: ligar **Sign in with Apple** no identificador `br.com.odsign.app` (o `php ios/scripts/asc.php
   bundle` liga a capacidade `APPLE_ID_AUTH` pela API) e gerar o perfil de novo (`asc.php profile`). Sem isso, o
   build de Release falha, porque os entitlements do app já pedem `com.apple.developer.applesignin`.
2. **Apple Developer › Keys**: criar uma chave com o serviço Sign in with Apple para o app e colar o Key ID e o
   arquivo `.p8` em Superadmin › Integrações › Apple, testar e ligar.
3. **Google Cloud** (mesmo projeto do Continuar com o Google): criar um cliente OAuth do tipo **iOS** com o Bundle ID
   `br.com.odsign.app` e colar o Client ID em Superadmin › Integrações › Google. Para o Android, um cliente do tipo
   **Android** com o pacote e o SHA-1 dos certificados (o da Play Store e o de upload); o app usa o Client ID de
   Aplicativo da Web que já está na integração.

Situação (30/11/2026): os três passos estão feitos. `APPLE_ID_AUTH` foi ligado no `br.com.odsign.app`, o perfil
"ODSign App Store" foi gerado de novo (o atual está no secret `IOS_APPSTORE_PROFILE_BASE64`). A chave do Sign in
with Apple está na integração Apple, aceita pela Apple e **ligada** desde 30/11/2026, a pedido do dono (só as versões
com as telas novas, 1.1.0 em diante, mostram o botão). No Google Cloud (projeto do cliente Web), foram criados os clientes "ODSign iOS" (Client
ID na integração Google), "ODSign Android (Play)" (SHA-1 da assinatura de apps da Play) e "ODSign Android (upload)"
(SHA-1 da chave de `android/signing/`). Falta só o cliente da chave de depuração (`br.com.odsign.app.debug`), se
for preciso testar o Google num build de depuração.
