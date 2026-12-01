# Entrar com o Google — `login.google`

Funcionalidade da área app (clientes), de base (`FeatureManager::BASE`: faz parte de todo plano; o plano não liga nem
desliga, mas o padrão global e os ajustes de conta e de usuário valem). No login e no cadastro do app (o endereço próprio
`secure.odsign.com.br` saiu em 26/11/2026), **Continuar com o Google** leva ao Google pelo OAuth 2.0 /
OpenID Connect com PKCE S256 e `state`, troca o código pelo `id_token` no servidor e decide quem entra pelo `sub` do
Google, vinculado em `user_identities`. Ninguém entra sem passar por `LoginHandoffs::complete` (método `google`, "Google"
no log de atividades). Nenhum script do Google na página e nenhum token guardado. Detalhes da integração, configuração
no Google Cloud e a revisão de 14/11/2026: `docs/integracoes/google.md`; plano e decisões: `docs/estrategia-login.md`
(fase 2, seção 4).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `GET /google` → `GoogleController::redirect` (`google.redirect`, grupo `guest` de `routes/auth.php`, `throttle:20,1`) | Guarda `state`, verificador do PKCE e a origem (`?para=cadastro`) na sessão (`GoogleController::OAUTH`) e vai ao Google; recusa sem a integração e no login aberto pelo app do iPhone (`AppLogins::pending`). |
| `GET /google/retorno` → `GoogleController::callback` (`google.callback`, `throttle:20,1`) | `state` de uso único (`pull`, `hash_equals`, 10 min), erro/cancelamento do Google, troca do código (`GoogleOAuth::profile`) e decisão (`GoogleLogin::resolve`): entrar, confirmar, cadastrar ou recusar. |
| `/google/vincular` (`google.confirm`, `.password`, `.sms`, `.code`, `.cancel`) | Confirmação única do vínculo numa conta já usada: senha atual (`throttle:login`) ou código por SMS (`login_code`, `throttle:10,1`), pendência de 10 min na sessão (`GoogleController::PENDING`). Tela `Pages/Auth/GoogleConfirm.vue`. |
| `App\Services\Auth\GoogleOAuth` | Credenciais da integração `google` (lidas na hora), `redirectUri`, `authorizationUrl`, `profile` (emissor, `aud`, `exp`, `sub` e e-mail), `test` do Superadmin. |
| `App\Services\Auth\GoogleProfile` | Só os claims usados (`sub`, e-mail em minúsculas, `email_verified`, nomes, `hd`), para a sessão do fluxo. |
| `App\Services\Auth\GoogleLogin` | `resolve`, `invited` (convite sem confirmação), `confirm`, `refusal`, `link` (índices únicos sem erro 500), `forNewAccounts` (padrão global, para a conta que vai nascer), `offered` (botão da tela de entrada), `touch`. |
| `LoginController::show` (prop `google`) | Botão no login só com `GoogleLogin::offered()` e fora do login do app do iPhone. |
| `SignupController` (props `google`, `googleLogin`) | Cadastro pelo Google (sessão `signup.google`, 30 min, e-mail travado, sem senha; vencida, pede senha e não vincula); o botão do cadastro só com a integração e o padrão global ligado. |
| `SettingsController::logins` / `unlinkGoogle` (`DELETE /configuracoes/perfil/google`) | Cartão Formas de entrar em Configurações › Perfil e **Desvincular** (vale na hora, log `google_unlinked`, 403 no "acessar como"). |
| Telas | `Components/Auth/LoginAlternatives.vue`, `Components/icons/GoogleIcon.vue`, `Pages/Auth/GoogleConfirm.vue`, `Pages/Settings/Profile.vue`, `Pages/Auth/Signup.vue`. |

## Regras importantes

- **Vínculo só pelo `sub`**: o e-mail trocado no Google não muda o do ODSign; outro `sub` com o mesmo e-mail é recusado
  (`GoogleLogin::OTHER_GOOGLE`), e o mesmo `sub` em dois usuários é barrado pelo índice único (`TAKEN`).
- **E-mail sem caixa** (28/11/2026): sem vínculo, o usuário é achado pelo e-mail do Google (em minúsculas) sem diferenciar
  maiúsculas e minúsculas, com preferência pelo igual exato. Meu perfil troca só a caixa do e-mail na hora, e a conta
  existente não pode passar por "e-mail sem conta" (cadastro duplicado).
- **Convite** (`GoogleLogin::invited`): usuário que nunca entrou **e** sem celular confirmado. Vincula sem confirmação,
  troca a senha por uma aleatória e encerra as sessões. Celular confirmado sem nunca ter entrado é o cadastro público
  em que a pessoa ainda não entrou no app: vai para a confirmação, como a conta já usada (pré-sequestro).
- **Confirmação** (conta já usada ou com celular confirmado): senha atual ou código por SMS, este só quando ele mesmo
  vale para entrar (`LoginController::smsAllowed`: `login.sms`, celular confirmado, conta que pode entrar, ação pronta),
  no envio e na conferência do código; o código só confirma no celular que o recebeu (como `LoginController::verifyCode`).
  Depois dela, `GoogleLogin::confirm` confere tudo de novo antes de vincular.
- **Recusas** (mensagem fixa na tela de entrada, nenhuma sessão): e-mail não confirmado pelo Google,
  bloqueado, excluído, conta suspensa (na conta aguardando plano, só o administrador entra), `login.google` desligada
  para o usuário (usuário > conta > global), outro Google já vinculado, e-mail sem conta sem cadastro público ou com a
  funcionalidade desligada no padrão global (`GoogleLogin::SIGNUP_OFF`).
- **Botões**: no login, com a integração pronta e a funcionalidade ligada no padrão global ou em alguma conta ou usuário
  (ninguém está identificado ainda); no cadastro, só com o padrão global (a conta nova não tem ajustes); nunca no login
  aberto pelo app do iPhone.

## Testes

- `tests/Feature/GoogleLoginTest.php` (Google sempre por `Http::fake`, `id_token` montado no teste): PKCE e retorno no
  app, vínculo pelo `sub`, convite, confirmação por senha e por SMS, cadastro, recusas, `id_token`
  inválido, falhas do Google, `state` de uso único e vencido, conta suspensa, aguardando plano, excluído, outro Google,
  corridas nos índices únicos, cadastro vencido, desvincular (também no "acessar como") e o teste do Superadmin; desde
  16/11/2026, o cadastro nunca usado com celular confirmado, o padrão global desligado (botões, cadastro e ajuste de
  conta) e a confirmação por SMS presa a `login.sms`; desde 28/11/2026, o e-mail com maiúsculas
  (`test_a_login_email_with_capitals_is_found_by_the_google_email`) e o código enviado ao celular anterior
  (`test_a_code_sent_to_the_previous_phone_does_not_confirm_the_link`).
- `tests/Feature/LoginMethodsTest.php` e `tests/Feature/MobileAppLoginTest.php` (app do iPhone, sem
  Google, também pelo endereço direto).

## Integridade

### Revisão de 28/11/2026 02:57 — status: íntegro

Conferidos: `routes/auth.php` (grupo `guest`, limites) e `routes/web.php` (Desvincular), `GoogleController` (ida, volta,
confirmação por senha e por SMS, cancelamento), `GoogleOAuth` (credenciais lidas na hora, PKCE S256, `state`, conferência
do `id_token`, teste do Superadmin), `GoogleProfile`, `GoogleLogin` (vínculo, convite, confirmação, recusas, índices
únicos, botões), `LoginController` (`smsAllowed`, `verifyCode`, `show`), `LoginHandoffs::complete`, `AppLogins`,
`SignupController` (cadastro pelo Google e o vencido), `SettingsController` (Formas de entrar, Desvincular e o "acessar
como"), `VerificationCodes`/`SmsCodes`, a migração de `user_identities`, as telas `LoginAlternatives`, `GoogleConfirm`,
`Login`, `Signup` e `Profile`, os testes e `docs/integracoes/google.md` e `docs/estrategia-login.md` (4.3).

**Achados**

1. (média) **E-mail com maiúsculas não era achado**: `GoogleLogin::resolve` procurava o usuário pelo e-mail com
   comparação exata, e o Google manda o e-mail em minúsculas. Meu perfil troca só a caixa do e-mail na hora (e o
   administrador grava o e-mail como digitado), então "Ana@Empresa.test" passava por e-mail sem conta. Com o cadastro
   público ligado, virava **cadastro pelo Google**, e `SignupService::complete` criava um segundo usuário com o mesmo
   e-mail (o índice único também diferencia caixa). Sem o cadastro, a pessoa era recusada com "Não encontramos uma
   conta". O convite também não entrava direto.
2. (baixa) **Código do celular anterior confirmava o vínculo**: `GoogleController::confirmCode` não conferia se o código
   tinha ido para o celular atual da conta, ao contrário do login por código (`LoginController::verifyCode`). Trocado o
   celular confirmado depois do envio (chip perdido), o código que chegou ao número antigo ainda ligava o Google à conta.
3. (baixa, documentação) A tabela de pontos de entrada citava o middleware `login.state:login` em `GET /google`, que saiu
   com o endereço próprio do login (26/11/2026); a rota fica só no grupo `guest` com `throttle:20,1`.

**Correções**

1. `GoogleLogin::resolve`: sem vínculo, procura primeiro o e-mail exato e, sem ele, `lower(email)` igual ao e-mail do
   Google. A conta existente segue para a confirmação ou o convite; nada de cadastro duplicado.
2. `GoogleController::confirmCode`: o código conferido precisa ter ido ao celular atual da conta; se não, "O celular da
   conta mudou depois do envio. Peça um novo código." no campo do código, sem vínculo.
3. Documentação: tabela de pontos de entrada e regras deste arquivo; linhas novas nas tabelas de
   `docs/integracoes/google.md` e `docs/estrategia-login.md` (4.3).
4. Testes novos em `GoogleLoginTest`: `test_a_login_email_with_capitals_is_found_by_the_google_email` (conta já usada
   com maiúsculas vai à confirmação mesmo vinda do cadastro, e o convite com maiúsculas entra direto, sem usuário
   duplicado) e `test_a_code_sent_to_the_previous_phone_does_not_confirm_the_link`.

**Verificações executadas**: `php artisan test` (862 passando, 1 ignorado; `GoogleLoginTest` com 19 testes),
`vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js` e `vite build`, todos passando. Nenhuma
chamada ao Google real.

**Observações (fora do módulo)**

- O cadastro com e-mail e senha (`SignupController::start` e `SignupService::complete`) e o login com senha também comparam
  o e-mail com diferença de caixa. Pelo cadastro comum, alguém pode criar "ana@empresa.test" ao lado de um
  "Ana@Empresa.test" já existente. Vale uma revisão do módulo de cadastro/login (comparar por `lower(email)` ou gravar
  sempre em minúsculas, inclusive em `updateProfile` e `updateUser`).
- Continua a observação de 16/11/2026: `App\Services\Review\IntegrationReviewCatalog` (mecanismo de revisão, somente
  leitura) ainda descreve o convite como "usuário que nunca entrou"; o certo é "nunca entrou e sem celular confirmado".
- Continuam as pendências de `docs/integracoes/google.md` (verificação da marca e público Em produção no Google Cloud;
  RISC).

**Status**: íntegro.

### Revisão de 16/11/2026 20:31 — status: íntegro

Conferidos: rotas de `routes/secure.php` (hoje `routes/auth.php`) e `routes/web.php` (perfil), `GoogleController`, `GoogleOAuth`,
`GoogleProfile`, `GoogleLogin`, `LoginController`, `SignupController` (fluxo do Google), `SettingsController` (Formas de
entrar e Desvincular), `LoginHandoffs`, `FeatureManager` (funcionalidade de base), `User::canSignIn`, `SignupService::complete`
(quando o celular é confirmado e quando `last_login_at` é gravado), as telas `LoginAlternatives`, `GoogleConfirm`,
`Login`, `Signup` e `Profile`, os testes e `docs/integracoes/google.md`.

**Achados**

1. (alta) **Pré-sequestro pelo atalho do convite**: `resolve` tratava como convite (vínculo sem confirmação) qualquer
   usuário com `last_login_at` nulo. No endereço do login, o cadastro público cria a conta com o celular de quem
   cadastrou já confirmado e só grava `last_login_at` quando o repasse ao app é seguido; quem cadastrasse o e-mail de
   outra pessoa e parasse ali deixava a conta "nunca usada": a dona do e-mail entrava direto pelo Google e quem
   cadastrou continuava entrando pelo código por SMS no próprio celular.
2. (média) Com `login.google` desligada no padrão global, o e-mail sem conta ainda virava **cadastro pelo Google**
   (`resolve` não olhava a funcionalidade antes do cadastro): a conta nascia vinculada, com a senha aleatória, num Google
   que depois não deixava entrar. Os botões do login e do cadastro também apareciam sempre, mesmo sem nenhuma conta ou
   usuário com a funcionalidade ligada.
3. (baixa) A confirmação por SMS (`GoogleController::smsAvailable`) não olhava `login.sms` nem se a pessoa pode entrar,
   ao contrário do cartão Formas de entrar e do login por código (observação deixada em `docs/modulos/login-sms.md`); e o
   `confirmCode` aceitava um código pedido antes de o SMS deixar de valer.
4. (baixa) Em `GoogleConfirm.vue`, o erro ao pedir o código (intervalo de reenvio, limite, falha no envio) voltava em
   `errors.code` da página, que a tela não mostrava: o botão parecia não fazer nada.

**Correções**

1. `GoogleLogin::invited`: convite = nunca entrou **e** sem celular confirmado; o resto vai para a confirmação única
   (senha ou código). O convite de administrador continua como antes.
2. `GoogleLogin::forNewAccounts` (padrão global) barra o cadastro pelo Google com `SIGNUP_OFF` e esconde o botão do
   cadastro; `GoogleLogin::offered` mostra o botão do login só com o padrão global ligado ou algum ajuste de conta ou
   usuário ligado (o de plano não vale nas de base).
3. `GoogleController::smsAvailable` usa `LoginController::smsAllowed`, e `confirmCode` confere a mesma regra antes do
   código.
4. `GoogleConfirm.vue`: o erro do envio aparece abaixo do botão (antes do primeiro código) ou no campo do código.
5. Testes novos em `GoogleLoginTest`: `test_a_signup_that_never_entered_with_a_confirmed_phone_is_not_taken_as_an_invite`,
   `test_with_the_global_default_off_google_creates_no_account_and_the_button_follows_the_overrides` e
   `test_the_sms_confirmation_follows_the_login_sms_feature`.
6. Documentação: tabelas de regras em `docs/integracoes/google.md` e `docs/estrategia-login.md` (4.3).

**Verificações executadas**: `php artisan test` (721 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`. Nenhuma
chamada ao Google real.

**Observações**

- `App\Services\Review\IntegrationReviewCatalog` (somente leitura nesta revisão) descreve o convite como "usuário que
  nunca entrou"; vale atualizar a descrição para "nunca entrou e sem celular confirmado".
- Continuam as pendências de `docs/integracoes/google.md` (verificação da marca e público Em produção no Google Cloud;
  RISC).

**Status**: íntegro.

## App do Android

No login aberto pelo app do Android (`/app/entrar?plataforma=android`), o Continuar com o Google aparece e o código por
SMS não (decisão de 30/11/2026); no app do iPhone o Google continua fora (regra 4.8 da App Store). Detalhes em
`docs/modulos/app-android.md` § 5.

Superadmin (01/12/2026): entra com o Google pelas mesmas regras de todo usuário (antes era recusado); na confirmação
da conta já usada, só com a senha, porque o código por SMS não vale para ele.
