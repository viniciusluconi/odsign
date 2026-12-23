# Entrada pelo Firebase Authentication (16/12/2026)

Decisão do dono em 16/12/2026: toda forma de entrar (site, app do iPhone e app do Android) passa para o Firebase
Authentication do projeto que já existe (`odsign-76992`, Blaze). O Firebase vira a fonte única de identidade:
- senha;
- provedores (e-mail e senha, Google, Apple);
- verificação de e-mail;
- redefinição de senha;
- bloqueio por tentativas;
- e, na Fase 6, a verificação em duas etapas.

A migração é em fases. Cada fase é desligada pela sua funcionalidade, e ninguém perde o acesso no caminho.

## Decisões

| Assunto | Decisão |
|---|---|
| Sessão | A do próprio Firebase: cookie de sessão no site (`createSessionCookie`, até 14 dias, renovado em silêncio) e o ID token (1 h) nas chamadas dos apps. A sessão do Laravel continua só para o CSRF, as mensagens, o "acessar como" e o andamento do OAuth. |
| E-mails | Saem do ODSign pelo `Notifier`. O Firebase só gera o link de ação (`accounts:sendOobCode` com `returnOobLink`). Os códigos de 6 dígitos do cadastro e da troca de e-mail continuam do ODSign e, depois de conferidos, marcam o e-mail como verificado no Firebase. |
| Duas etapas | Revista em 16/12/2026, depois do teste (o SMS da segunda etapa exige prova do aparelho, que os apps sem o SDK não dão): o app autenticador vira o fator TOTP do Firebase, e o código pelo WhatsApp continua, conferido pelo ODSign. Sem o SMS na segunda etapa. Os códigos de recuperação continuam do ODSign. |
| Apps antigos | Versão mínima por plataforma e atualização forçada (Fase 4), depois de os apps novos serem publicados. |
| Console | Configurado pelo Claude in Chrome, na sessão da Orvya Digital, com a autorização do dono (16/12/2026). Chaves e segredos são colados pelo dono. |

## O que o Firebase não faz e como fica

- **Segredo TOTP não pode ser importado.** Quem usa o app autenticador cadastra de novo, já no Firebase (Fase 6).
- **Não há bloqueio de conta configurável.** O Firebase aplica o bloqueio automático dele (`TOO_MANY_ATTEMPTS_TRY_LATER`) e a proteção contra descoberta de e-mails, que está ligada. O alerta de 5 senhas erradas (`PlatformAlerts::security('login')`) deixa de existir no site quando a senha passar a ser conferida pelo navegador direto no Firebase.
- **O Google com e-mail verificado é ligado sozinho** a uma conta de e-mail e senha que já existe (Vinculação de contas: "vincular contas que usam o mesmo e-mail"). Essa ligação substitui a confirmação com a senha de `GoogleController::confirm*`. A Apple continua pedindo a senha (`account-exists-with-different-credential`).
- **O MFA exige o Identity Platform**, e ativá-lo não tem volta. É gratuito até 50 mil usuários ativos por mês; o SMS é cobrado. Fica para a Fase 6, com nova confirmação do dono.
- **O celular nunca vai para o Firebase como número do usuário.** Se fosse, o SMS do Firebase (`FirebasePhoneAuth`, que cria e apaga usuários aleatórios) entraria na conta. A segunda etapa por SMS usa os fatores do MFA, que são outra coisa.
- **Uid dos usuários do ODSign:** `ods-{id}`. O hífen nunca aparece nos uids que o Firebase gera, então o `DeleteFirebaseUser` (que só apaga uids alfanuméricos) não alcança esses.

## Fases

| Fase | O que muda | Como desfazer |
|---|---|---|
| 0. Base (feita, 16/12/2026) | Console configurado; `FirebaseAuth` (REST); `IdTokens::firebase` e `firebaseSession`; colunas `firebase_uid`, `firebase_synced_at` e `tokens_valid_after`; funcionalidades `auth.firebase.web`, `auth.firebase.apps` e `auth.firebase.mfa`, de base e desligadas; `php artisan firebase:check`. Nenhum efeito para os clientes. | Nada a fazer. |
| 1. Espelho (feita, 16/12/2026) | `FirebaseMirror`: `firebase:import-users` copia todos os usuários (bcrypt, sem redefinir senha) e liga o ajuste `firebase.mirror`; o `SyncFirebaseUser` regrava a cópia pela fila quando mudam e-mail, senha, nome, situação, e-mail confirmado ou os vínculos (`UserIdentity`); o `ForgetFirebaseAccount` apaga a cópia de quem é excluído; o `firebase:audit` confere tudo. A entrada continua a de hoje. Liberada pela Política 2.18 (publicada em 16/12/2026, com o aviso aos administradores). | `php artisan firebase:purge --confirm`: desliga o espelho, exclui as cópias `ods-*` e apaga os vínculos. |
| 2. Site (feita e ligada para todos, 16/12/2026) | Para quem tem `auth.firebase.web` (ligada no padrão global em 16/12/2026, depois do teste do dono): a senha é conferida no Firebase (`FirebaseAuth::checkPassword`, pelo servidor); a entrada (`LoginHandoffs::finish`) cria o cookie de sessão do Firebase (`FirebaseSessions::open`: custom token do usuário já conferido, trocado por um ID token e pelo `createSessionCookie`, 14 dias com o "Manter conectado" ou 1 dia e só até fechar o navegador) no cookie `ods_firebase_session`, que substitui o "Manter conectado" do Laravel; o middleware `FirebaseSession` confere o cookie a cada pedido (assinatura, dono, `users.tokens_valid_after`, pessoa podendo entrar; no "acessar como", o do Superadmin) e reabre a sessão do Laravel expirada (`LoginHandoffs::resume`); Sair apaga o cookie; toda troca de senha, Superadmin › Encerrar sessões, bloqueio, exclusão, revogação de Superadmin e o vínculo do Google pelo convite cortam as sessões (`FirebaseSessions::revoke`, na hora no ODSign e, pela fila, no Firebase). Na troca de senha (`UserSessions`), quem trocou recebe uma sessão nova antes do corte (`FirebaseSessions::renew`, `FirebaseDeviceSessions::renew`), e o corte é a hora em que ela nasceu, no relógio do Firebase. | Desligar `auth.firebase.web`: a sessão aberta pelo Firebase termina no pedido seguinte, e a entrada volta à de antes. |
| 3. Apps (feita e ligada para todos, 16/12/2026; vale para quem tem o iOS 1.4.0 ou o Android 1.3.0) | O servidor liga o token do aparelho ao Firebase quando o app manda `X-ODSign-Session: firebase` e a pessoa tem `auth.firebase.apps` (`FirebaseDeviceSessions`, `api_tokens.firebase_uid`). O token passa a valer só com o ID token no `X-Firebase-Token` (`AuthenticateToken`). O app renova pelo `POST /api/app/auth/firebase/refresh`, sem o SDK do Firebase, e o aparelho já conectado liga a sessão pelo `POST /api/app/auth/firebase/session` sem a senha (o `GET /me` diz `firebase_session`). A senha nos apps é conferida no Firebase (`PasswordCheck`). Apps: iOS 1.4.0 (`ODSignCore`, `FirebaseKeychainStore`) e Android 1.3.0 (`core`, `KeystoreTokenStore`); contrato em `docs/modulos/app-login.md`. | Desligar `auth.firebase.apps`: a renovação responde `legacy`, o vínculo é desfeito e o token volta a valer sozinho. |
| 4. Versão mínima (feita no código, 16/12/2026; nenhuma exigida) | Superadmin › Configurações › Apps do celular (`AppVersionController`, `Settings/Apps.vue`): a versão mínima de cada plataforma (ajustes `apps.min_version.ios` e `apps.min_version.android`) e as versões em uso (`user_devices`, em uso = visto nos últimos 30 dias), com quantos aparelhos cada valor barraria; uma versão que nenhum aparelho em uso tem é recusada. O middleware `EnsureAppVersion` (antes do token) lê o User-Agent (`ODSign-iOS/x.y.z`, `ODSign-Android/x.y.z`) e, abaixo da mínima, responde `403 {code: "inactive", update: true, minimum, message: "Esta versão do app ODSign não funciona mais. Atualize o app na App Store/no Google Play para continuar."}` em toda rota do app, inclusive na entrada. O `code: inactive` é a tela cheia que todas as versões publicadas já mostram (Tentar de novo e Sair). O modo de demonstração e os pedidos sem a versão passam. | Apagar a versão mínima em Superadmin › Configurações › Apps do celular. |
| 5. Fonte única (site: migração silenciosa feita, 16/12/2026) | **Site:** a sessão aberta antes da Fase 2 (ou com a funcionalidade desligada) passa ao cookie do Firebase na primeira página aberta (pedido GET) com `auth.firebase.web`, sem pedir a senha (`FirebaseSessions::adopt`, pelo middleware `FirebaseSession`); quem tinha o "Manter conectado" recebe o cookie de 14 dias e o cookie de lembrar do Laravel sai; fora do "acessar como"; falha do Firebase deixa a sessão como estava e só tenta de novo 10 minutos depois. As conferências de antes valem porque todo corte de sessões (`revoke`) também apaga as sessões do Laravel e troca o `remember_token`. **Apps (a fazer, depois da versão mínima):** os tokens `ods_` que não estão ligados ao Firebase deixam de valer. O bcrypt local continua como reserva. | Site: desligar `auth.firebase.web` (a sessão migrada termina e a pessoa entra de novo pelo caminho antigo). Apps: religar a aceitação antiga. |
| 6. Duas etapas (feita no código, 16/12/2026; `auth.firebase.mfa` desligada para os clientes) | Identity Platform e MFA ligados no projeto (TOTP). Com `auth.firebase.mfa`, a ativação do app autenticador em Configurações › Segurança pede a senha e cadastra o fator TOTP no Firebase (`FirebaseAuth::startTotpEnrollment` e `finishTotpEnrollment`; o QR Code mostra o segredo do Firebase, guardado também no ODSign; `users.two_factor_firebase_id`); sem a senha (quem entra só com o Google ou a Apple) ou sem resposta do Firebase, o app autenticador fica só no ODSign, como antes. Na entrada com a senha, o Firebase pede a segunda etapa (`mfaPendingCredential`, guardada com o desafio do site ou dos apps), confere o código (`finishTotpSignIn`) e a sessão do site ou do aparelho nasce do token dele (`sign_in_second_factor: totp`). O ODSign confere o código quando o Firebase não pode (entrada pelo Google ou pela Apple, trocar a forma, desativar, códigos novos) ou não responde. WhatsApp e códigos de recuperação seguem no ODSign, e a sessão aberta depois deles leva a declaração `ods_2fa` (`totp`, `whatsapp` ou `recovery`). Desativar ou trocar para o WhatsApp tira o fator do Firebase. O espelho nunca reimporta quem tem o fator no Firebase (a importação apagaria o fator): usa o `accounts:update` (`FirebaseAuth::updateRecord`), e a senha trocada só no ODSign chega ao Firebase na próxima entrada com ela (`PasswordCheck`). Os apps publicados não mudam. Sem a exigência da declaração para o Superadmin: a segunda etapa continua garantida pelo `LoginHandoffs` e pelo login dos apps. | Desligar `auth.firebase.mfa`: a ativação volta a ser só no ODSign, e quem já tem o fator no Firebase continua entrando (o ODSign confere o código com o segredo guardado). |
| 7. Limpeza | Só com nova decisão. | — |

O plano completo, com os arquivos de cada fase: `docs/relatorios/2026-12-firebase-auth-plano.md`.

### Ajustes depois de ligar (16/12/2026)

- **Bloqueio por tentativas:** o `TOO_MANY_ATTEMPTS_TRY_LATER` do Firebase cai na reserva (a senha do ODSign, com o
  limite de tentativas dele), como o Firebase fora do ar. Como todas as conferências saem do IP do servidor, um
  bloqueio por IP barraria todos de uma vez.
- **Sair:** o Sair, e o fim da sessão pelo Firebase, recarregam a página inteira do login (`Inertia::location`).
  - O Superadmin com o ajuste ao vivo (HMR) recebe as telas do Vite, que deixam de valer junto com a sessão.
  - Por isso o login montado por elas dava 404 e o Sair parecia não fazer nada. O problema já existia antes do Firebase.


### Google fora do ar (22/12/2026)
O Google fora por instantes não encerra a sessão de ninguém. As chaves públicas que conferem o cookie e o ID token valem por
1 hora e a última resposta boa fica guardada por 7 dias (`IdTokens::keys`), com uma nova busca por minuto enquanto ele não
responde. Sem nenhuma guardada, vale a sessão do site ou o token do aparelho até dar para conferir. Na renovação do aparelho,
só `INVALID_REFRESH_TOKEN`, `TOKEN_EXPIRED`, `USER_DISABLED` e `USER_NOT_FOUND` encerram a sessão; limite de pedidos e chave da
API recusada respondem 503, e o app tenta de novo depois.

### Fase 6: o que o teste de 16/12/2026 mostrou

Com um usuário de teste (`mfa-teste-claude`, já excluído) e um número de teste do Firebase (já retirado):
- **Cadastro do fator** (`accounts/mfaEnrollment:start` e `finalize`) só aceita o ID token de uma entrada de primeiro fator (senha ou provedor). Com o ID token do custom token, o Firebase responde `UNSUPPORTED_FIRST_FACTOR`. O `displayName` do fator é obrigatório.
- **TOTP pelo servidor funciona:** o `start` devolve o segredo em base32 (SHA1, 6 dígitos, 30 s), e o servidor monta o QR Code. O mesmo código não vale duas vezes na mesma janela.
- **Entrada com senha** (`accounts:signInWithPassword`) de quem tem fator devolve `mfaPendingCredential` e `mfaInfo`, sem o ID token; o `mfaSignIn:finalize` com o código devolve o ID token com `sign_in_second_factor` (`totp` ou `phone`), que se mantém no cookie de sessão e na renovação pelo refresh token.
- **O custom token pula a segunda etapa** (`sign_in_provider: custom`, sem `sign_in_second_factor`). A segunda etapa do Firebase só vale nas entradas por senha ou provedor, e a sessão tem de nascer do ID token do `finalize`, não do custom token.
- **SMS pelo servidor, sem reCAPTCHA**, funcionou no cadastro e na entrada com o número de teste, que dispensa a verificação do aplicativo. Com um número real (o celular do dono, com a autorização dele), o Firebase recusa antes de enviar: `MISSING_CLIENT_IDENTIFIER`. O SMS da segunda etapa precisa de uma prova do aparelho: reCAPTCHA no navegador (o mesmo do `firebaseSms.ts`), recibo do APNs no iPhone ou Play Integrity no Android, que hoje só o SDK do Firebase dá.
- **O Admin tira os fatores** (`accounts:update` com `mfa.enrollments` vazio), para os códigos de recuperação.

### Fase 2: por que pelo servidor e não pelo SDK no navegador

O plano previa o SDK do Firebase no navegador. Na implementação, a conferência foi feita pelo servidor, pela mesma API
pública que o SDK usa (`accounts:signInWithPassword` e `accounts:signInWithCustomToken`, com a chave Web e o Referer do
app), e o cookie de sessão sai do `createSessionCookie`. A sessão é a do Firebase do mesmo jeito: vale enquanto o cookie
dele valer. Ganhos:
- a tela de login não muda;
- continuam valendo a verificação em duas etapas do ODSign (até a Fase 6), o limite de tentativas, o alerta de 5 senhas erradas e o "acessar como";
- não há pop-up, proxy `/__/auth` nem o problema de armazenamento de terceiros do Safari;
- a ligação vale por usuário, porque a pessoa só é reconhecida depois do e-mail.

Reservas, para ninguém ficar sem entrar:
- **Firebase fora do ar:** a senha do ODSign vale e a sessão é a de antes.
- **Cópia do Firebase sem a senha nova** (troca ainda na fila): a senha do ODSign vale e a cópia é regravada na hora. A
  anterior não entra mais, mesmo que a cópia ainda a aceite: a senha precisa conferir também no ODSign, de onde ela sai
  até a Fase 5 (quando o Firebase for a única fonte da senha, essa conferência sai do `PasswordCheck`).

Limite conhecido: todas as conferências saem do IP do servidor, e o bloqueio automático do Firebase por IP poderia
atingir todos de uma vez num ataque de força bruta. Os limites do ODSign (por pessoa, por rede e por conta, `LoginAttempts`) vêm antes, e o
volume atual é pequeno; conferir de novo antes de ligar para todos.

A redefinição de senha continua a do ODSign: o link e o código saem pelo `Notifier`, e a senha nova vai à cópia pelo
espelho. O link de ação do Firebase (`FirebaseAuth::actionLink`) fica para a Fase 5, quando o Firebase passa a ser a
única fonte da senha.


## Credenciais (lidas na hora, nenhum segredo novo)

- **Configuração Web** (chave da API, projeto, app): integração `firebase_sms` (Superadmin › SMS › Conexão).
- **Conta de serviço:** a do push, integração `fcm` ou `FCM_SERVICE_ACCOUNT_PATH` (`storage/app/private/fcm-service-account.json`). Ela precisa ser do mesmo projeto; com outro projeto, nada roda.
  - `firebase-adminsdk-fbsvc@odsign-76992.iam.gserviceaccount.com` já tem, no IAM do projeto, os papéis: Administrador do Firebase Authentication, Agente de serviço administrador do SDK Admin do Firebase e Criador do token da conta de serviço.
  - O token de acesso usa o escopo `identitytoolkit` (`FirebasePhoneAuth::ADMIN_SCOPE`). Os custom tokens são assinados no próprio servidor com a chave da conta.
- **Conferir:** `docker compose exec app php artisan firebase:check`.

## Console do Firebase: como está (16/12/2026)

Conferido e alterado pelo Claude in Chrome, a pedido do dono.

| Item | Situação |
|---|---|
| Provedores | Telefone (já estava, é o SMS); **E-mail/senha ligado** (sem o link de e-mail); **Apple ligado** só para os apps da Apple (sem Services ID e sem o fluxo de código OAuth); **Google ligado** em 16/12/2026, com o nome público ODSign e o e-mail de suporte `vluconi@gmail.com` (decisão do dono: o mesmo da tela de consentimento verificada do projeto ODSign OAuth, `orvya-agenda`), e os dois clientes OAuth de hoje na lista de IDs liberados de projetos externos: o Web (`110818253310-p1jn7dh4…`) e o iOS (`110818253310-e37j41bm…`). Ligar o Google criou os clientes OAuth automáticos do projeto; o app Android só vai precisar do SHA-1 se passar a usar o cliente do Firebase (Fase 3). |
| Ações do usuário | Criação ligada (o SMS do Firebase cria usuários; o Google e a Apple também vão criar). **Exclusão pelo próprio cliente desligada** em 16/12/2026: só o servidor apaga (`Erasure`, `DeleteFirebaseUser`). Proteção contra descoberta de e-mails ligada. |
| Política de senha | Mínimo de 6 e máximo de 4096, modo Notificar (não barra a entrada), sem exigência de tipo de caractere: igual à regra do ODSign. |
| Vinculação de contas | Vincular contas que usam o mesmo e-mail (padrão). |
| Domínios autorizados | `localhost`, `odsign-76992.firebaseapp.com`, `odsign-76992.web.app` e `app.odsign.com.br`. |
| Identity Platform | Ativado em 16/12/2026 com a confirmação do dono (sem volta), pela API (`identityPlatform:initializeAuth`, conta de serviço com o escopo `cloud-platform`). MFA do projeto ligado (`mfa.state ENABLED`, SMS `PHONE_SMS` e TOTP com `adjacentIntervals` 5); só vale para quem cadastra um fator, e ninguém cadastrou: nada mudou para os clientes. |
| Usuários | 0, porque os do SMS são apagados em seguida. |

**Teste real da importação (16/12/2026):**
1. Importei um usuário fictício (`teste-bcrypt@odsign.invalid`) com o hash `$2y$` do Laravel, como ele é gravado.
2. A entrada com a senha certa funcionou e a errada recebeu `INVALID_LOGIN_CREDENTIALS`.
3. Apaguei o usuário em seguida.

Ninguém precisa redefinir a senha na migração.

**Falta no console:**
- Na Fase 2, a URL de ação própria (`https://app.odsign.com.br/conta/acao`), em Modelos, quando a página existir.
- Para o Apple no site, o Services ID, o Team ID e o Key ID (preenchidos no console) e a chave .p8 (colada pelo dono).
- Os apps iOS (`br.com.odsign.app`) registrados no projeto para a Fase 3; o Android já está, por causa do push.
