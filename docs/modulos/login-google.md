# Entrar com o Google — `login.google`

Funcionalidade da área app (clientes), de base (`FeatureManager::BASE`: faz parte de todo plano; o plano não liga nem
desliga, mas o padrão global e os ajustes de conta e de usuário valem). No login e no cadastro do endereço próprio
(`secure.odsign.com.br`, `AUTH_DOMAIN`; sem ele, no app), **Continuar com o Google** leva ao Google pelo OAuth 2.0 /
OpenID Connect com PKCE S256 e `state`, troca o código pelo `id_token` no servidor e decide quem entra pelo `sub` do
Google, vinculado em `user_identities`. Ninguém entra sem passar por `LoginHandoffs::complete` (método `google`, "Google"
no log de atividades). Nenhum script do Google na página e nenhum token guardado. Detalhes da integração, configuração
no Google Cloud e a revisão de 14/11/2026: `docs/integracoes/google.md`; plano e decisões: `docs/estrategia-login.md`
(fase 2, seção 4).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `GET /google` → `GoogleController::redirect` (`google.redirect`, `login.state:login`, `throttle:20,1`) | Guarda `state`, verificador do PKCE e a origem (`?para=cadastro`) na sessão (`GoogleController::OAUTH`) e vai ao Google; recusa sem a integração e no login aberto pelo app do iPhone (`AppLogins::pending`). |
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
- **Convite** (`GoogleLogin::invited`): usuário que nunca entrou **e** sem celular confirmado. Vincula sem confirmação,
  troca a senha por uma aleatória e encerra as sessões. Celular confirmado sem nunca ter entrado é o cadastro público
  em que o repasse ao app não foi seguido: vai para a confirmação, como a conta já usada (pré-sequestro).
- **Confirmação** (conta já usada ou com celular confirmado): senha atual ou código por SMS, este só quando ele mesmo
  vale para entrar (`LoginController::smsAllowed`: `login.sms`, celular confirmado, conta que pode entrar, ação pronta),
  no envio e na conferência do código. Depois dela, `GoogleLogin::confirm` confere tudo de novo antes de vincular.
- **Recusas** (mensagem fixa na tela de entrada, nenhuma sessão): e-mail não confirmado pelo Google, Superadmin,
  bloqueado, excluído, conta suspensa (na conta aguardando plano, só o administrador entra), `login.google` desligada
  para o usuário (usuário > conta > global), outro Google já vinculado, e-mail sem conta sem cadastro público ou com a
  funcionalidade desligada no padrão global (`GoogleLogin::SIGNUP_OFF`).
- **Botões**: no login, com a integração pronta e a funcionalidade ligada no padrão global ou em alguma conta ou usuário
  (ninguém está identificado ainda); no cadastro, só com o padrão global (a conta nova não tem ajustes); nunca no login
  aberto pelo app do iPhone.

## Testes

- `tests/Feature/GoogleLoginTest.php` (Google sempre por `Http::fake`, `id_token` montado no teste): PKCE e retorno no
  endereço do login, vínculo pelo `sub`, convite, confirmação por senha e por SMS, cadastro, recusas, `id_token`
  inválido, falhas do Google, `state` de uso único e vencido, conta suspensa, aguardando plano, excluído, outro Google,
  corridas nos índices únicos, cadastro vencido, desvincular (também no "acessar como") e o teste do Superadmin; desde
  16/11/2026, o cadastro nunca usado com celular confirmado, o padrão global desligado (botões, cadastro e ajuste de
  conta) e a confirmação por SMS presa a `login.sms`.
- `tests/Feature/LoginMethodsTest.php` (sem `AUTH_DOMAIN`) e `tests/Feature/MobileAppLoginTest.php` (app do iPhone, sem
  Google, também pelo endereço direto).

## Integridade

### Revisão de 16/11/2026 20:31 — status: íntegro

Conferidos: rotas de `routes/secure.php` e `routes/web.php` (perfil), `GoogleController`, `GoogleOAuth`,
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

- O limite de 5 estados de login por navegador (`LoginHandoffs::MAX_STATES`, ordenados pelo segundo) segue como
  registrado em `docs/integracoes/google.md`: o teste novo avança um segundo antes da última entrada. É do módulo do
  login no endereço próprio e não foi mudado.
- `App\Services\Review\IntegrationReviewCatalog` (somente leitura nesta revisão) descreve o convite como "usuário que
  nunca entrou"; vale atualizar a descrição para "nunca entrou e sem celular confirmado".
- Continuam as pendências de `docs/integracoes/google.md` (verificação da marca e público Em produção no Google Cloud;
  RISC).

**Status**: íntegro.
