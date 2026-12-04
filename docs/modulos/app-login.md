# Login, cadastro e senha nos apps do celular

Decisão de 30/11/2026: os apps do iPhone e do Android entram, criam a conta e recuperam a senha **nas próprias telas**,
sem abrir a página do ODSign no navegador. No iPhone, também **Continuar com o Google** e **Iniciar sessão com a Apple**
(a regra 4.8 da App Store pede a Apple junto do Google); no Android, Continuar com o Google (Credential Manager).

O login antigo pelo navegador com PKCE (`/app/entrar` + `POST /api/app/sessions`, [`app-ios.md`](app-ios.md) § 1)
continua no servidor para as versões já publicadas dos apps.

Regras das lojas que continuam valendo: nenhum plano, preço, teste grátis ou compra no app. O cadastro cria a conta no
plano do cadastro (o mesmo do site), e o app não diz qual é o plano.

## Telas (30/11/2026, aprovadas pelo dono)

As mesmas nos dois apps (`ios/ODSign/Features/Login`, `android/…/features/auth`):

1. **Boas-vindas**: o fundo do topo do site (`.s-hero-dark`: nanquim com o brilho ultramar no canto de cima e o luz
   embaixo), o logotipo negativo, "Do combinado / ao assinado." (a segunda linha em luz), a ilustração do documento
   assinado com os avisos "Paolla · Assinou agora" e "Contrato · 2 de 3 assinaram" (`WelcomeArt` no iPhone,
   `welcome_art` no Android; a origem fica em `docs/identidade-visual/10-app-boas-vindas`) e os botões
   **Primeiros passos** (branco) e **Já tenho uma conta** (contorno).
2. **Painel de baixo**: "Primeiros passos" ou "Entrar", com Continuar com Google, Continuar com a Apple (só no
   iPhone), Continuar com um e-mail (ou "Usar e-mail e senha" no Entrar), a caixa das novidades (o `marketing` do cadastro,
   com o texto de `MarketingConsent::emailText`), os Termos de uso e a Política de privacidade e Cancelar.
3. **Telas de e-mail** em tela cheia, brancas, com o botão redondo no canto (X fecha, a seta volta), o símbolo, o título
   centrado, campos em pílula cinza e o botão principal apagado até dar para seguir: "Olá! Boas-vindas ao ODSign"
   (cadastro, com "Entrar em uma conta existente" no pé), "Entre na sua conta do ODSign" (login, com "Esqueceu a
   senha?" e "Crie uma conta nova"), as etapas 2 e 3 do cadastro e a nova senha.

Sem "Continuar com número de telefone" nem "link de acesso por e-mail": o servidor não tem essas entradas.

## Contrato (`/api/app/auth/*` e `/api/app/signup*`, sem token)

Todas as rotas recebem e devolvem JSON (`Accept: application/json`). Os erros seguem a API do app: `422` com
`{message, errors: {campo: [texto]}}` (e às vezes `code`), `403` com `{message, code}` e `429` quando passa do limite.
O `device` é o mesmo de `POST /api/app/sessions`: `{platform: "ios"|"android", name, model, os_version, app_version}`.

Toda entrada bem-sucedida responde **200** com:

```json
{"status": "signed_in", "token": "ods_…", "data": { "…": "o mesmo Me de GET /api/app/me" }}
```

As recusas de conta usam **403** `{message, code}`, com `code` entre `conta`, `bloqueado`, `suspensa`, `plano` e
`celular` (as mesmas do login antigo) ou `refused` (outras recusas do Google e da Apple, com o texto pronto em `message`).

### `GET /api/app/auth/options?platform=ios|android`

O que a tela de login mostra:

```json
{"data": {
  "signup": true,
  "password_reset": true,
  "google": {"client_id": "000-abc.apps.googleusercontent.com"},
  "apple": true,
  "terms_url": "https://odsign.com.br/termos",
  "privacy_url": "https://odsign.com.br/privacidade",
  "password_min": 6
}}
```

- `signup`: o cadastro público está disponível (sem ele, o app esconde "Criar conta").
- `google`: `null` quando o Continuar com o Google não está pronto. No iPhone, `client_id` é o do cliente OAuth do tipo
  iOS (o app faz o OAuth com PKCE no `ASWebAuthenticationSession` e troca o código pelo `id_token` direto no Google). No
  Android, é o do cliente do tipo Aplicativo da Web, usado como `serverClientId` no Credential Manager.
- `apple`: só no iPhone e só com a integração Apple ligada no Superadmin.

### `POST /api/app/auth/login`

`{email, password, device}` → `signed_in`. Senha errada: `422` com `errors.email = ["E-mail ou senha incorretos."]`.

### Verificação em duas etapas (03/12/2026)

Quem ativou a verificação em duas etapas (`docs/estrategia-login.md`, seção 11) não recebe o token no login (senha,
Google, Apple ou nova senha): a resposta é `403` com `{message, code: "two_factor", challenge, expires_in}` (fixture
`auth-two-factor.json`). O app pede o código de 6 dígitos do app autenticador (ou um código de recuperação, texto
livre) e manda `POST /api/app/auth/two-factor {challenge, code, device}` → `signed_in`. Código errado: `422` com
`errors.code`; 5 erros travam por 5 minutos; desafio vencido ou já usado: `403` com `code: refused` (volte ao login).
Os builds publicados antes disso não conhecem o `two_factor` e mostram a `message`, que pede para atualizar o app.

Desde 04/12/2026 o desafio também traz `method` (`totp` ou `sms`) e `phone` (o celular mascarado, só no `sms`). No
`sms`, o app mostra "enviamos um código por SMS para {phone}" e pede o envio com
`POST /api/app/auth/two-factor/sms {challenge}` → `{status: "sent", phone, resend_in}` (também no Reenviar, depois de
`resend_in` segundos; recusa: `422` com `message` e `errors.code`); o código volta pelo mesmo
`POST /api/app/auth/two-factor`. No `totp`, `sms_fallback` traz o celular mascarado da alternativa por SMS (ou null):
o app mostra "Receber código por SMS" e usa o mesmo envio; daí valem o código do app e o do SMS. Os apps do iPhone e do
Android ainda não têm a tela do código (pendência).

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
- `POST /api/app/auth/password/reset` com `{email, code, password, device}` → `signed_in` (a senha nova já vale e a
  pessoa entra). Erros: `422` com `errors.code` (código errado ou expirado) ou `errors.password`.

### Cadastro (as mesmas três etapas do site)

1. `POST /api/app/signup` com `{email, marketing?: bool, identity?: string}` →
   `200 {"signup": "<opaco>", "email": "…", "identity": true|false}`. Quando `identity` é `true`, a etapa 2 não pede
   senha. O e-mail já cadastrado responde `422` com `code: "exists"` e `errors.email` (o app oferece "Entrar"). Com o
   cadastro indisponível, `422` com `code: "unavailable"`.
2. `POST /api/app/signup/details` com `{signup, first_name, last_name, company?, phone, password?}` →
   `200 {"message": "Código enviado por SMS para (11) 9••••-1234.", "masked": "(11) 9••••-1234", "ttl": 10, "resend_in": 60}`.
   Os erros de campo vêm em `errors.<campo>`.
3. `POST /api/app/signup/resend` com `{signup}` → a mesma resposta da etapa 2.
4. `POST /api/app/signup/verify` com `{signup, code, device}` → `signed_in`. Código errado: `422` com
   `errors.code`. (Os apps também tratam `code: "identity_expired"`, que volta à etapa 2 pedindo uma senha; o
   servidor de hoje não o manda.)

Cadastro vencido ou `signup` inválido: `422` com `code: "expired"`, e o app volta ao início do cadastro.

## No servidor

| Peça | O que faz |
|---|---|
| `Mobile\AuthController` | Opções da tela, e-mail e senha, Google, Apple e a nova senha com o código por e-mail (`EmailCodes`, finalidade `password`, e-mail `Notifier::passwordCode`). |
| `Mobile\SignupController` | As três etapas do cadastro do site (`SignupService`, `SmsCodes`), com o andamento num `signup` cifrado em vez da sessão. |
| `Mobile\DeviceSessions` | Fim de toda entrada dos apps: token do aparelho, `user_devices` e log (também o do login antigo, `SessionController`). |
| `Auth\IdTokens` | Confere o `id_token` do Google e o `identityToken` da Apple pelas chaves públicas (JWKS em cache por uma hora), o emissor, o destinatário e a validade. |
| `Auth\GoogleLogin` / `Auth\AppleLogin` | As regras de vínculo do site (pelo `sub`; conta já usada confirma com a senha; o Superadmin também entra, desde 01/12/2026), com o provedor `google` ou `apple` em `user_identities`. |
| `Auth\AppleSignIn` | Integração `apple` (Superadmin › Integrações › Apple: Team ID, Key ID e a chave .p8 do serviço Sign in with Apple). Troca o `authorizationCode` pelo refresh token (cifrado em `user_identities.secret`) e o revoga quando o usuário é excluído (`RevokeAppleSignIn`, na fila; App Store 5.1.1(v)); como a exclusão é definitiva desde 02/12/2026 e o vínculo sai com o usuário, o job leva o refresh token, cifrado na fila (`ShouldBeEncrypted`). Nasce desligada. |

- A funcionalidade `login.apple` é de base, como a `login.google`, e o botão só aparece com a integração ligada.
- O Continuar com o Google dos apps usa a mesma integração `google`. O Android usa o Client ID de Aplicativo da Web, e
  o iPhone, o **Client ID do iOS** (campo novo da integração). O token do aparelho é aceito com qualquer um dos dois.
- Limites: `throttle:login` (5 por minuto por e-mail e IP) no login e no pedido do código; 20 por minuto no Google e na
  Apple; 10 por minuto nas etapas do cadastro e na nova senha. Senha errada ao ligar o Google ou a Apple: 5 tentativas
  em 10 minutos por usuário.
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
"ODSign App Store" foi gerado de novo (válido até 27/11/2027) e está no secret `IOS_PROFILE_BASE64`. A chave do Sign in
with Apple está na integração Apple, aceita pela Apple e **ligada** desde 30/11/2026, a pedido do dono (só as versões
com as telas novas, 1.1.0 em diante, mostram o botão). No Google Cloud (projeto do cliente Web), foram criados os clientes "ODSign iOS" (Client
ID na integração Google), "ODSign Android (Play)" (SHA-1 da assinatura de apps da Play) e "ODSign Android (upload)"
(SHA-1 da chave de `android/signing/`). Falta só o cliente da chave de depuração (`br.com.odsign.app.debug`), se
for preciso testar o Google num build de depuração.
