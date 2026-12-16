# Migração da entrada do ODSign para o Firebase Authentication

## Contexto

Hoje cada parte guarda a identidade por conta própria:
- **Web:** senha em bcrypt na tabela `users` e vínculos com o Google e a Apple em `user_identities`. A sessão é do Laravel, aberta só por `LoginHandoffs::complete`. A verificação em duas etapas é própria: TOTP ou código pelo WhatsApp, mais os códigos de recuperação.
- **Apps:** token próprio `ods_…`, sem prazo, emitido por `DeviceSessions::open`.
- **Firebase (projeto `odsign-76992`, Blaze):** usado só para o SMS e para o push do Android. A conferência é feita à mão (`IdTokens`, `firebase/php-jwt`) e a administração por REST, com a conta de serviço do FCM (`FcmClient::assertion`). Não há Admin SDK nem gRPC.

**Objetivo:** o Firebase passa a ser a fonte única de identidade em todos os pontos de entrada, em fases que dá para desfazer e sem que ninguém perca o acesso.

**Decisões do dono (16/12/2026):**
- A sessão passa a ser a do próprio Firebase: cookie de sessão no web e ID token nos apps.
- Os e-mails saem do ODSign pelo `Notifier`, com o link de ação gerado pelo Firebase. Os códigos de 6 dígitos continuam do ODSign.
- A verificação em duas etapas vai para o MFA do Firebase, com TOTP e SMS. O código pelo WhatsApp acaba.
- Os apps antigos passam a exigir atualização.

**Regras do CLAUDE.md que mudam** (atualizar no mesmo commit de cada fase):
- "toda entrada por `LoginHandoffs::complete` (nunca `Auth::login`)": o `LoginHandoffs` continua como a porta única, mas passa a abrir a sessão do Firebase.
- As linhas da verificação em duas etapas: entra o MFA do Firebase, volta o SMS, sai o WhatsApp.
- A linha de decisões de 16/12/2026.

**O que não muda:**
- "Acessar como", o servidor OAuth do Orvya (`/oauth/*`), as chaves da API v1, os registros do Marco Civil (`RecordAccess`), o `Notifier`, os códigos do `SmsCodes` e o `EmailChanges`.
- O ODSign continua dono da conta, do plano e das permissões. O Firebase só responde quem é a pessoa.

**Fatos que limitam o desenho:**
- O Firebase importa bcrypt (`accounts:batchCreate`, `hashAlgorithm: BCRYPT`), então ninguém precisa redefinir a senha.
- Segredos TOTP não podem ser importados: quem usa o app autenticador cadastra de novo, já no Firebase.
- O cookie de sessão do Firebase dura no máximo 14 dias. Uma renovação silenciosa resolve isso.
- O Firebase não tem bloqueio por tentativas configurável. Ele aplica um bloqueio automático (`TOO_MANY_ATTEMPTS_TRY_LATER`) e a proteção contra descoberta de e-mails. O alerta de 5 senhas erradas (`PlatformAlerts::security('login')`) deixa de existir no web, a não ser que seja refeito como alerta do Cloud Logging no console.
- O Google com e-mail verificado é ligado sozinho a uma conta de e-mail e senha que já existe. Isso substitui a confirmação com a senha de `GoogleController::confirm*`. Já a Apple continua pedindo a senha (`account-exists-with-different-credential`).
- O MFA exige ativar o Identity Platform, uma mudança **sem volta** no projeto. Ela é gratuita até 50 mil usuários ativos por mês; o SMS é cobrado. Por isso fica só para a Fase 6.
- Na hospedagem compartilhada tudo é REST com curl e openssl, como já se faz hoje.

**Garantia de reversão:** toda mudança de senha passa pelos endpoints do ODSign, que têm a senha em texto e gravam nos dois lados. O bcrypt local continua valendo até a Fase 7. Com isso, desligar a funcionalidade da fase devolve a entrada antiga sem perder senhas.

**Forma de trabalho:** a produção está montada em `/opt/odsign`, então todo o trabalho é feito em worktree. Cada fase sai num commit próprio, com testes e a documentação.

---

## Fase 0: base no servidor (nenhum efeito para os clientes)

**Portão do dono antes da Fase 1:**
- Política de privacidade e Acordo de tratamento novos: o Google passa a tratar e-mail, nome, hash da senha e IP de entrada (é dado novo e amplia o suboperador).
- O aviso de 30 dias do Acordo, salvo nova decisão.

**No console do Firebase:** quem faz sou eu, pelo Claude in Chrome, na sessão da Orvya Digital, no projeto `odsign-76992`. O dono autorizou em 16/12/2026 habilitar, criar, editar e remover o que o plano pedir. Cada passo fica registrado em `docs/integracoes/firebase-auth.md`, para dar para refazer ou desfazer.
- Conferir antes como está hoje: provedores ligados, domínios autorizados, se o Identity Platform já está ativo, a proteção contra descoberta de e-mails e os usuários que sobraram do SMS.
- Ligar o provedor e-mail e senha.
- Ligar o provedor Google, pondo na lista de IDs liberados o cliente Web e o cliente iOS de hoje, que já estão na integração `google`. O Client ID não é segredo.
- Ligar o provedor Apple: eu preencho o Services ID, o Team ID e o Key ID. **A chave privada (.p8) quem cola é você**, porque eu não digito chaves nem segredos em campo nenhum.
- Domínios autorizados: `app.odsign.com.br` já está; entra o domínio de teste.
- Política de senha com mínimo de 6.
- Proteção contra descoberta de e-mails.
- URL de ação própria: `https://app.odsign.com.br/conta/acao`.
- Restringir a chave da API Web aos referenciadores de hoje e aos apps (iOS e Android).
- Credenciais no servidor: a configuração Web vem da integração `firebase_sms`, que já existe, e a conta de serviço vem do `fcm-service-account.json`, que já está no servidor, depois de conferir no IAM que ela tem o papel de administrador do Firebase Authentication. Assim não é preciso baixar uma chave nova nem colá-la em lugar nenhum. Se faltar o papel, eu o acrescento no IAM.
- O Identity Platform só é ativado na Fase 6, e eu confirmo com você na hora, por ser sem volta e cobrado no SMS.

**Código:**
- Integração `firebase_auth` no Superadmin, sem campos de segredo novos:
  - a configuração Web (`api_key`, `project_id`, `app_id`) é lida da `firebase_sms`;
  - o `auth_domain` passa a ser `app.odsign.com.br`;
  - a conta de serviço é lida da `fcm` ou de `FCM_SERVICE_ACCOUNT_PATH`;
  - credenciais lidas na hora;
  - botão "Testar conexão" seguindo o modelo de `FirebasePhoneAuth::test()`: confere os provedores ligados, o domínio autorizado e o papel da conta de serviço.
- Extrair de `app/Services/Push/FcmClient.php` a assinatura do JWT da conta de serviço para `App\Services\Google\ServiceAccount` (com cache do token por escopo). O FCM e o `DeleteFirebaseUser` passam a usar essa classe.
- `App\Services\Firebase\FirebaseAuthAdmin`, só REST, sempre chamado na fila quando não estiver no caminho da entrada. Métodos:
  - `import(users, allowOverwrite)`
  - `lookup`
  - `update` (e-mail, senha, desativado, `validSince`, `mfa`)
  - `delete`
  - `createSessionCookie`
  - `oobLink(type, email)` (`accounts:sendOobCode` com `returnOobLink`)
  - `resetPassword(oobCode, password)`
  - `customToken(uid, claims)`
- `IdTokens` (`app/Services/Auth/IdTokens.php`) passa a ter:
  - `firebase($token)`, para qualquer provedor, devolvendo uid, provedor, `auth_time` e `sign_in_second_factor`;
  - `firebaseSession($cookie)`, que confere o emissor `session.firebase.google.com` com as chaves `identitytoolkit/v3/relyingparty/publicKeys`.
  - `firebasePhone` continua para o SMS.
- Migração em `users`: `firebase_uid` (único, pode ser nulo), `firebase_synced_at` e `tokens_valid_after`, para revogar sem consultar o Firebase a cada requisição.
- Funcionalidades de base, todas desligadas: `auth.firebase.web`, `auth.firebase.apps` e `auth.firebase.mfa`. Elas valem por usuário, o que permite começar pelo Superadmin e pela equipe.

**Reverter:** nada a fazer, porque nenhum caminho usa o novo código ainda.

## Fase 1: espelho (a entrada continua a de hoje)

- Comando `php artisan firebase:import-users`:
  - idempotente, em lotes de 1.000;
  - `localId = "ods-{id}"`;
  - leva o hash bcrypt (conferir com um usuário de teste se o prefixo `$2y$` é aceito; se não for, trocar por `$2b$`, que é equivalente), `emailVerified`, `disabled` para quem está bloqueado e `providerUserInfo` do Google e da Apple vindo de `user_identities`;
  - grava `firebase_uid`.
- Job `SyncFirebaseUser`, disparado por observadores de `User` e `UserIdentity`:
  - cobre criação, e-mail, senha (reimporta o hash com `allowOverwrite` enquanto o Firebase ainda não é a fonte), situação e vínculos;
  - nunca interrompe cadastro nem envio.
- A exclusão (`App\Services\Erasure`) apaga o usuário no Firebase pelo `DeleteFirebaseUser`.
- `firebase:audit` compara o ODSign com o Firebase (contagem, e-mail, provedores, desativado) e alerta quando divergem.

**Reverter:** desligar a sincronização e rodar `firebase:purge --confirm`, que apaga os usuários `ods-*` do Firebase.

## Fase 2: web pelo Firebase (`auth.firebase.web`, primeiro para o Superadmin e a equipe, depois para todos)

**Entrada:**
- `resources/js/lib/firebaseAuth.ts` usa o `firebase/auth`, que já está no `package.json`, carregado só quando precisa, como em `firebaseSms.ts`.
  - Formas: `signInWithEmailAndPassword`, Google e Apple por popup. A Apple no web é nova e fica atrás de `login.apple`.
  - Persistência local, para a renovação silenciosa.
- O `authDomain` passa a ser o próprio `app.odsign.com.br`, com `/__/auth/*` repassado ao `firebaseapp.com` por um controller do Laravel, que também funciona na Hostinger. Isso evita o bloqueio de armazenamento de terceiros do Safari.
- `POST /entrar/firebase {idToken, remember}` chama `LoginHandoffs::complete`, que agora:
  1. confere o token e acha o usuário pelo `firebase_uid`;
  2. aplica `canSignIn`;
  3. cria o cookie de sessão (14 dias com "lembrar", 1 dia sem);
  4. regenera a sessão do Laravel;
  5. dispara o evento `Login`, que grava `last_login_at` e o ActivityLog;
  6. segue com o OAuth pendente e o `AppLogins`, como hoje.
- Um uid sem usuário no ODSign (Google ou Apple novos) vai para o cadastro.

**Guard:**
- O novo guard `firebase` (`Auth::extend`) é o padrão do `web`:
  - lê o cookie `__session`, confere a assinatura localmente e confere `auth_time >= tokens_valid_after`;
  - **durante a transição, também aceita a sessão antiga do Laravel**, para que ninguém seja desconectado.
- A sessão do Laravel continua guardando o CSRF, as mensagens, o "acessar como" e o andamento do OAuth.
- Quem ainda está na sessão antiga e tem a funcionalidade ligada migra em silêncio:
  1. a página pede `POST /entrar/firebase/migrar`;
  2. o servidor cria um custom token;
  3. o navegador faz `signInWithCustomToken`;
  4. o cookie é criado.
- A renovação silenciosa pede um ID token novo ao SDK e troca o cookie antes de ele vencer.

**Sair:**
- "Sair" apaga o cookie e chama `signOut`.
- "Sair de todos os lugares" e `Superadmin\UserController::killSessions` chamam `update(validSince)` e gravam `tokens_valid_after`, o que também derruba os apps.

**Senha e e-mails:**
- Esqueci a senha: `oobLink('PASSWORD_RESET')` gera o link, que sai pelo `Notifier`.
  - A página `/conta/acao` (a `ResetPassword.vue` adaptada) manda a senha nova ao servidor.
  - O servidor chama `resetPassword(oobCode)` no Firebase e grava o bcrypt local.
- A recuperação por código no WhatsApp ou no SMS continua: o ODSign confere o código e o servidor chama `update(password)`.
- Criar senha pelo convite, Alterar senha, a senha definida pelo Superadmin e a troca de e-mail pelo `EmailChanges` (`update(email, emailVerified)`) também mantêm o fluxo de hoje. Todos gravam nos dois lados.
- Cadastro: o código de 6 dígitos continua.
  - No `SignupService::complete`, o usuário é criado no Firebase importando o hash bcrypt de `signups`, sem guardar a senha em texto.
  - Depois sai um custom token, e o navegador entra com ele.
- Código para entrar por SMS (`login.sms`): o ODSign confere o código e emite um custom token. Fica recusado para quem tem o MFA do Firebase, porque o custom token não pede a segunda etapa.

**Acessar como:** o cookie continua sendo o do Superadmin. A troca fica só na sessão do Laravel (`impersonator_id`), e nenhum token é emitido para a pessoa acessada. A regra "nunca vale no acessar como" continua igual.

**Provisão OAuth:** cria também o usuário no Firebase.

**Reverter:** desligar `auth.firebase.web`.
- O formulário volta para o `LoginController@store`, e as senhas locais continuam valendo.
- Os cookies do Firebase continuam aceitos até vencer, ou são ignorados, conforme a configuração do guard.

## Fase 3: apps pelo Firebase (iOS 1.4.0, Android 1.3.0, `auth.firebase.apps`)

**Servidor:**
- O middleware `auth.token:device` (`app/Http/Middleware/AuthenticateToken.php`) passa a aceitar também `Bearer <ID token do Firebase>`. O JWT é reconhecido pelo formato; o `ods_` continua aceito.
- Novo `POST /api/app/auth/firebase {device}`, que responde:
  - `signed_in` com o `Me`, sem token próprio;
  - `signup`, quando o uid ainda não tem conta;
  - ou as recusas de hoje.
- `POST /api/app/auth/firebase/migrar`: troca o `ods_` guardado por um custom token e apaga o `ods_`. A troca é silenciosa e ninguém digita a senha de novo.
- `user_devices` passa a ser identificado por um `installation_id`, com `api_token_id` podendo ser nulo, porque o push e a saída deixam de depender do `ApiToken`.
- `auth/options` ganha `firebase: true|false`. O próprio servidor escolhe o caminho dos apps novos, e é isso que torna a fase reversível.

**iOS** (`ios/ODSign/Features/Login/*`, `ODSignCore/Auth/*`, `App/AppModel.swift`, `APIClient.swift`):
- FirebaseAuth pelo SPM, só esse produto, sem Analytics.
- Configuração por `FirebaseOptions`, gerada por um comando (no molde de `android:firebase-config`), sem o plist no git.
- Google: mantém o PKCE de `GoogleAuth.swift` e passa o `id_token` a `GoogleAuthProvider.credential`.
- Apple: passa a mandar o **nonce** (SHA-256) e usa `OAuthProvider.appleCredential`. O `authorization_code` continua indo ao ODSign para a revogação (`RevokeAppleSignIn`).
- O `APIClient` pega `getIDToken()` a cada chamada e, num 401, força a renovação uma vez antes de sair.

**Android** (`features/auth/*`, `AndroidServices.kt`, `ApiClient.kt`):
- `firebase-auth` pelo BoM, iniciado com o `FirebaseOptions` que já existe.
- O Credential Manager passa o `idToken` a `GoogleAuthProvider.getCredential`.
- Mesma regra do 401.
- A Apple no Android fica para uma decisão à parte; hoje ela não existe.

**Fixtures:** novas respostas em `tests/Feature/MobileAppFixturesTest.php`, gravadas em `ios/ODSignCore/Tests/ODSignCoreTests/Fixtures/` (`auth-firebase-signed-in`, `auth-firebase-signup`, `update-required`). O Android lê as mesmas.

**Reverter:** desligar `auth.firebase.apps`. Os apps novos recebem `firebase:false` e usam o caminho antigo, que continua dentro deles até a Fase 7.

## Fase 4: versão mínima e atualização forçada

- Em Superadmin › Configurações, a versão mínima de cada plataforma (vazia quer dizer sem exigência) e a distribuição de versões vinda de `user_devices.app_version`.
- O middleware `EnsureAppVersion` em `api/app` lê o User-Agent (`ODSign-iOS/x.y.z`, `ODSign-Android/x.y.z`) e responde `403 {code:"update", message:"Atualize o app ODSign para continuar.", store_url}`.
  - Responde 403 com `message` porque as versões publicadas já mostram a `message` dos 403, como no aviso de duas etapas.
  - Antes, conferir isso em `APIClient.error` e `ApiClient.error` para cada versão publicada.
  - As versões novas mostram uma tela própria com o botão "Atualizar".
- O prazo é decisão do dono, depois de ver a adoção da 1.4.0 e da 1.3.0.

**Reverter:** apagar a versão mínima.

## Fase 5: o Firebase como fonte única

- Web: `auth.firebase.web` ligada para todos.
  - O `LoginController@store` passa a mandar para a entrada pelo Firebase.
  - O guard deixa de aceitar a sessão antiga 14 dias depois, quando quem estava ativo já migrou em silêncio.
- Apps: com a versão mínima valendo, os tokens `api_tokens.kind=device` que sobrarem são revogados. Quem atualizou já migrou pelo `migrar`.
- O bcrypt local e os endpoints antigos continuam no código, desligados, como reserva.

**Reverter:** religar a aceitação antiga no guard e as rotas antigas. As senhas locais continuam válidas.

## Fase 6: duas etapas no MFA do Firebase (TOTP e SMS)

- Ativar o Identity Platform (sem volta) e ligar o MFA com TOTP e SMS, só para o Brasil.
- Fazer o cadastro no SDK (`multiFactor(user).enroll` com o TOTP ou o telefone) em Configurações › Segurança (web) e nas telas de duas etapas dos apps (`TwoFactorView.swift`, `TwoFactor.kt`).
- Na entrada, o erro `multi-factor-auth-required` do SDK abre o resolvedor nas telas de hoje, adaptadas.
- Superadmin: o `EnsureSuperadmin` passa a exigir `sign_in_second_factor` no cookie.
- Transição, porque o TOTP não pode ser importado:
  - quem tem a verificação do ODSign continua com ela até cadastrar no Firebase, com um aviso em destaque;
  - para o Superadmin, o cadastro é obrigatório na entrada seguinte;
  - quem usa o WhatsApp é levado a escolher o SMS do Firebase (com o celular confirmado) ou o TOTP;
  - o `LoginHandoffs` pula a etapa do ODSign quando a pessoa já tem MFA no Firebase.
- Códigos de recuperação: continuam do ODSign.
  - Usar um deles faz o servidor tirar os fatores no Firebase (`update(mfa: {})`) e registrar o uso.
  - A pessoa entra só com a senha e cadastra de novo; para o Superadmin, isso é obrigatório.
- Depois do prazo do dono, saem a verificação do ODSign (`TwoFactor`, `Totp`), a finalidade `two_factor` do `WhatsAppCodes` e a funcionalidade `two_factor.whatsapp`.

**Reverter:** antes do prazo, desligar `auth.firebase.mfa`, e a verificação do ODSign volta a valer, porque os dados são guardados até 30 dias depois do prazo. O Identity Platform continua ativo, sem efeito.

## Fase 7: limpeza (só com nova decisão)

Remover:
- os endpoints e as telas antigas (`LoginController@store`, `/api/app/auth/login|google|apple`, `/app/entrar` e `/api/app/sessions`);
- os tokens `ods_` de aparelho;
- o caminho antigo nos apps;
- o bcrypt local (a coluna passa a guardar um valor aleatório);
- o `GoogleController` de vinculação.

---

## Arquivos principais

- **Servidor:**
  - `app/Services/Auth/LoginHandoffs.php`, `IdTokens.php`, `TwoFactor.php`, `AppLogins.php`
  - `app/Services/Mobile/DeviceSessions.php`
  - `app/Http/Middleware/AuthenticateToken.php`, `EnsureSuperadmin.php`
  - `app/Http/Controllers/Auth/*` (Login, Password, Google, TwoFactor, Signup), `Mobile/AuthController.php`, `Mobile/SignupController.php`, `SettingsController.php`, `Superadmin/UserController.php`
  - `app/Services/SignupService.php`, `app/Services/OAuth/OAuthProvisioning.php`, `app/Services/Erasure`
  - `config/auth.php`
- **Novos:** `app/Services/Firebase/FirebaseAuthAdmin.php`, `app/Services/Google/ServiceAccount.php`, `app/Auth/FirebaseGuard.php`, `app/Jobs/SyncFirebaseUser.php`, os comandos `firebase:*` e `app/Http/Middleware/EnsureAppVersion.php`.
- **Web:** `resources/js/lib/firebaseAuth.ts`, além de `Pages/Auth/Login.vue`, `ResetPassword.vue` e das telas de Segurança.
- **Apps:** os caminhos listados nas Fases 3 e 6.
- **Documentação:**
  - `CLAUDE.md` (regras de login e duas etapas, e a decisão de 16/12/2026)
  - `docs/estrategia-login.md`, `docs/modulos/app-login.md`, `docs/modulos/cadastro-publico.md`
  - novo `docs/integracoes/firebase-auth.md`
  - `docs/pendencias.md`

## Verificação (em cada fase)

- Os portões do CLAUDE.md: `php artisan test`, `npx vue-tsc --noEmit`, `npx eslint resources/js` e `vendor/bin/pint --test`.
- Mudou a API do app: regenerar as fixtures com `MOBILE_FIXTURES_OUT` e rodar `android/scripts/docker-gradle.sh :core:test :app:testDebugUnitTest`.
- Testes de feature novos, no padrão de `tests/Feature/FirebaseSmsTest.php` (chave RSA de teste e `Http::fake` para o `identitytoolkit`):
  - `FirebaseImportTest`, `FirebaseWebLoginTest` (guard, migração silenciosa, revogação, "acessar como", OAuth pendente), `FirebaseMobileAuthTest` (os dois tokens convivendo, `migrar`, versão mínima) e `FirebaseMfaTest`;
  - os testes atuais de login (`LoginMethodsTest`, `GoogleLoginTest`, `TwoFactorTest`, `MobileAppNativeAuthTest`) continuam passando com a funcionalidade desligada, o que prova a reversão.
- Ponta a ponta com o teste visual isolado (memória `teste-visual-isolado`):
  - entrar com senha, Google e Apple; esquecer a senha; trocar de e-mail; sair de todos os lugares; desligar a funcionalidade e entrar de novo pelo caminho antigo;
  - depois, com uma conta da equipe na produção, antes de liberar para todos.
- Apps:
  - TestFlight e teste interno do Play;
  - uma versão antiga instalada recebe o aviso de atualização;
  - a versão nova com o `ods_` guardado migra sem pedir a senha.
- `firebase:audit` sem divergências antes de cada avanço de fase.
