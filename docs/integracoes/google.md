# Google: Continuar com o Google (13/11/2026)

Login e cadastro com a conta Google no endereço do login (`secure.odsign.com.br`, `AUTH_DOMAIN`). Plano, regras e
decisões: `docs/estrategia-login.md` (fase 2).

## Como funciona

1. **Ida ao Google.** O botão **Continuar com o Google** (login e cadastro) leva a `GET /google` (`GoogleController::redirect`),
   que guarda na sessão do secure. o `state` do OAuth, o verificador do PKCE e de onde a pessoa veio, e redireciona
   para `accounts.google.com` com `response_type=code`, `scope=openid email profile`, `code_challenge_method=S256` e
   `prompt=select_account`. O e-mail digitado no login não vai junto (`login_hint` fora, minimização).
2. **Volta.** O Google devolve para `GET /google/retorno` (`GoogleController::callback`). O `state` precisa ser o da
   sessão (até 10 minutos); `error=access_denied` mostra "Entrada com o Google cancelada.".
3. **Troca do código.** `GoogleOAuth::profile` troca o código pelo `id_token` no endpoint de token
   (`oauth2.googleapis.com/token`, com o `client_secret` e o verificador do PKCE). Como o `id_token` chega direto do
   Google pela conexão TLS, bastam emissor, destinatário (`aud` = client ID) e validade (OpenID Connect Core 3.1.3.7).
   O `access_token` é descartado: o ODSign não chama nenhuma API do Google.
4. **Quem entra.** `GoogleLogin::resolve` decide (tabela abaixo) e a entrada segue pelo repasse de uso único para o app
   (`LoginHandoffs`), como no login com senha.

| Situação | Resultado |
|---|---|
| `sub` já vinculado (`user_identities`) | entra; e-mail trocado no Google não muda o do ODSign |
| sem vínculo, e-mail de um usuário que **nunca entrou e sem celular confirmado** (convite, `GoogleLogin::invited`) | vincula e troca a senha por uma aleatória |
| sem vínculo, e-mail de um usuário que **já entrou** ou **com celular confirmado** (cadastro público sem o repasse ao app seguido) | `GET /google/vincular`: confirma uma vez com a senha atual ou o código por SMS (`login_code`, só quando ele vale para entrar: `LoginController::smsAllowed`, com `login.sms`) |
| sem usuário com o e-mail | cadastro público com nome e e-mail do Google (e-mail travado, sem senha; celular e código por SMS mantidos); sem cadastro público ou com `login.google` desligada no padrão global (`GoogleLogin::forNewAccounts`), recusa |
| e-mail não confirmado pelo Google, Superadmin, bloqueado, excluído, conta suspensa (na conta aguardando plano, só o administrador entra), `login.google` desligada, outro Google já vinculado | recusa, com a mensagem na tela de entrada (as mesmas do login com senha) e nenhuma sessão |
| login aberto pelo app do iPhone (`AppLogins`) | o botão não aparece e o endereço direto `/google` volta ao login, sem ir ao Google |

A confirmação de conta já usada barra o "pré-sequestro" (alguém cria a conta antes com o e-mail de outra pessoa: o
cadastro público não confirma o e-mail) e o domínio de empresa comprado por outra pessoa (mesmo e-mail, outro `sub`).
Depois da senha ou do código, `GoogleLogin::confirm` confere tudo de novo antes de vincular: recusas (`refusal`), outro
Google ligado à conta no meio tempo (`GoogleLogin::OTHER_GOOGLE`) e este Google ligado a outro usuário
(`GoogleLogin::TAKEN`). Nos três casos, a pessoa volta ao login com a mensagem e não entra.

**Índices únicos** (`provider` + `subject` e `user_id` + `provider`): `GoogleLogin::link` devolve `null`, sem mudar nada
(nem a senha do convite), quando o banco recusa o vínculo. No convite, o retorno que perde a corrida decide de novo pelo
vínculo gravado (`resolve` tenta uma vez). No cadastro, a conta nasce sem o vínculo. Nunca vira erro 500.

**Cadastro pelo Google vencido:** a sessão `signup.google` vale 30 minutos. Se ela vence depois dos dados, com a senha
aleatória já gravada (marca `signup.google_password` na sessão), o código não cria a conta: o cadastro volta aos dados
com "A confirmação do Google expirou. Crie uma senha para concluir o cadastro." e não vincula.

## Configuração no Google Cloud

1. **Projeto e cliente OAuth:** no Google Cloud da operadora, em Google Auth Platform › Clients, crie um cliente do tipo
   **Aplicativo da Web** com o URI de redirecionamento autorizado que Superadmin › Integrações › Google mostra
   (`https://secure.odsign.com.br/google/retorno`). Não é preciso origem JavaScript (não há script do Google na página).
2. **Branding:** nome **ODSign**, logotipo, e-mail de suporte, página inicial `https://odsign.com.br`, política de
   privacidade `https://odsign.com.br/privacidade`, termos `https://odsign.com.br/termos-de-uso` e domínio autorizado
   `odsign.com.br`, confirmado no Search Console.
3. **Público:** Externo, em produção. Os escopos `openid`, `email` e `profile` não são sensíveis: não há verificação
   completa do app. Com logotipo, o nome e a marca só aparecem na tela do Google depois da **verificação da marca**
   (de minutos, quando automática, a 2 ou 3 dias úteis).
4. **ODSign:** cole o Client ID e o Client secret em Superadmin › Integrações › Google, **Testar conexão** (troca um
   código inválido: `invalid_grant` = credenciais aceitas) e ligue a integração. O botão aparece no login e no cadastro.

Se a revisão informar que a página inicial não está registrada para você, use a propriedade de domínio `odsign.com.br` no Search Console com uma conta proprietária ou editora do projeto. Publique o TXT que o Google emitir para essa conta e confirme a verificação no Search Console. Em **Google Auth Platform › Branding**, use a página pública `https://odsign.com.br/` e a política indicada acima. O endereço `app.odsign.com.br` redireciona ao login. Reenvie o pedido no projeto após confirmar a propriedade.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Auth\GoogleOAuth` | credenciais da integração `google` (lidas na hora), `redirectUri` (`AuthDomain::root()` + `/google/retorno`), `authorizationUrl` (PKCE S256), `profile` (troca do código e conferência do `id_token`), `test` |
| `App\Services\Auth\GoogleProfile` | claims usados (`sub`, e-mail, `email_verified`, nome, `hd`); vai para a sessão do fluxo sem tokens |
| `App\Services\Auth\GoogleLogin` | regras da tabela acima, `refusal`, `confirm` (confere de novo e vincula depois da senha ou do código), `link` (cria o vínculo, marca o e-mail como confirmado; no convite, senha aleatória e sessões encerradas; `null` quando o índice único recusa) |
| `App\Http\Controllers\Auth\GoogleController` | ida (recusada no login do app do iPhone), volta, confirmação (`/google/vincular`, senha ou SMS) e cancelamento |
| `SignupController` | cadastro pelo Google (sessão `signup.google`, 30 minutos): e-mail do Google, sem senha, vínculo ao criar a conta; vencida, pede senha e não vincula |
| `SettingsController::unlinkGoogle` | Configurações › Perfil › **Formas de entrar** › **Desvincular** (vale na hora; não no "acessar como"; a janela lembra o código por SMS e o Esqueci minha senha para quem nunca criou senha) |
| Tabela `user_identities` | `user_id`, `provider`, `subject` (único com o provedor), e-mail e `hosted_domain` do vínculo, `linked_at`, `last_used_at` |
| Tela | `Components/Auth/LoginAlternatives.vue` (botão no padrão do Google), `Components/icons/GoogleIcon.vue` (o "G" oficial em cores: exceção registrada no CLAUDE.md), `Pages/Auth/GoogleConfirm.vue` |
| Funcionalidade | `login.google` (de base: usuário > conta > global, o plano não muda; o botão do login aparece com o padrão global ligado ou alguma conta ou usuário com ela ligada, `GoogleLogin::offered`; o do cadastro, só com o padrão global) |

## Testes

`tests/Feature/GoogleLoginTest.php` (Google simulado com `Http::fake`, `id_token` montado no teste): PKCE e retorno no
endereço do login, vínculo pelo `sub`, convite que nunca entrou, confirmação por senha e por SMS, cadastro com os dados
do Google, recusas (e-mail não confirmado, Superadmin, bloqueado, funcionalidade desligada, sem cadastro público,
`state` trocado, cancelado), desvincular no perfil e o teste do Superadmin. Desde 14/11/2026, também: `id_token` com
outro emissor, outro Client ID, vencido, sem `sub` ou sem e-mail; erro do Google e falha de rede; `state` de uso único e
vencido em 10 minutos; conta suspensa, aguardando plano (só o administrador entra), usuário excluído e outro Google;
corridas nos índices únicos (convite, confirmação e cadastro); cadastro com a sessão do Google vencida; desvincular no
"acessar como"; Client secret mascarado e fora das mensagens. Sem o endereço do login:
`tests/Feature/LoginMethodsTest.php`. App do iPhone (sem Google, também pelo endereço direto):
`tests/Feature/MobileAppLoginTest.php`.

## Pendências

- Credenciais cadastradas e integração ligada em produção em 13/11/2026 (teste aceito e endereço de retorno aceito pelo
  Google na autorização). Falta a verificação da marca e conferir que o público está **Em produção** no Google Cloud (em
  Teste, só os usuários de teste conseguem entrar).
- Depois (fora do plano): proteção entre contas do Google (RISC), para desvincular e encerrar as sessões quando o Google
  avisar que uma conta foi invadida.

## Integridade

A revisão do módulo `login.google` de 16/11/2026 20:31 (convite só sem celular confirmado, padrão global no cadastro e
nos botões, confirmação por SMS presa a `login.sms`) está em `docs/modulos/login-google.md`.

### Revisão de 14/11/2026 16:36 — status: ÍNTEGRO

Conferidos: `GoogleOAuth` (credenciais da integração `google` lidas na hora; `redirectUri` igual na ida, na troca e no
teste; `state` aleatório de 32 caracteres, de uso único (`pull`), comparado com `hash_equals` e válido por 10 minutos;
PKCE S256 com o verificador só na sessão; só `openid email profile`; `prompt=select_account` sem `login_hint`; `id_token`
com emissor do Google, `aud` = Client ID, `exp`, `sub` e e-mail obrigatórios; `access_token` descartado), `GoogleProfile`
(só os claims, na sessão do fluxo), `GoogleLogin` (vínculo só pelo `sub`, convite, confirmação, cadastro e recusas),
`GoogleController`, `SignupController`, `SettingsController` (Formas de entrar e Desvincular, com o log
`google_unlinked` e 403 no "acessar como"), `LoginController` e `AppLogins` (sem o botão no login do app),
`LoginHandoffs::complete` (toda entrada pelo Google passa por ele; o app confere `canSignIn` de novo no retorno),
`IntegrationController` (aba Google: validação do Client ID, `client_secret` em `SECRETS` com a máscara, teste com
`invalid_grant`/`invalid_client`, rotas com `superadmin:integrations`), `SecureHeaders` (CSP sem script do Google;
`form-action 'self'`, a ida ao Google é um redirecionamento do servidor), migração de `user_identities` (os dois
índices únicos) e as telas `LoginAlternatives` (botão `UiButton external`, página inteira), `GoogleIcon`, `GoogleConfirm`,
`Profile` e a aba Google de `Superadmin/Integrations`.

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | Depois da senha ou do código na confirmação de uma conta já usada, `confirmLink` só vinculava se a conta não tivesse Google e **entrava mesmo assim** quando, no meio tempo, a conta tinha ganhado outro Google: a pessoa entrava por um Google que não estava vinculado, contra a regra "outro Google já vinculado = recusa" | `GoogleLogin::confirm` confere as recusas, vincula e só deixa entrar se o vínculo gravado for o deste `sub`; outro Google na conta (`OTHER_GOOGLE`) ou este Google em outro usuário (`TAKEN`) voltam ao login com a mensagem, sem sessão |
| 2 | média | `GoogleLogin::link` não tratava os índices únicos de `user_identities`: dois retornos do convite ao mesmo tempo, o mesmo Google ligado a outro usuário durante a confirmação ou antes do código do cadastro davam erro 500 (no cadastro, depois de a conta já ter sido criada) | `link` devolve `null` sem mudar nada (a transação desfaz a senha aleatória e o fim das sessões) quando o banco recusa; `resolve` decide de novo uma vez pelo vínculo gravado; no cadastro, a conta nasce sem o vínculo |
| 3 | média | Cadastro pelo Google com a sessão `signup.google` vencida (30 minutos) entre os dados e o código: a conta nascia com a senha aleatória que ninguém conhece e sem o vínculo, sem pedir senha | marca `signup.google_password` (id do cadastro) na sessão quando a senha é a aleatória; no código, sem a sessão do Google válida, o cadastro apaga a senha aleatória e volta aos dados com "A confirmação do Google expirou. Crie uma senha para concluir o cadastro." (o código seguinte cria a conta com a senha nova e sem vínculo) |
| 4 | baixa | O login aberto pelo app do iPhone escondia o botão, mas o endereço direto `/google` ainda levava ao Google e devolvia ao app um código com o método `google` (e, com e-mail desconhecido, ao cadastro, que o app não oferece) | `GoogleController::redirect` volta ao login com "Entrar com o Google não está disponível no app. Entre com o e-mail e a senha." quando há login do app pendente (`AppLogins::pending`); `docs/modulos/app-ios.md` atualizado |
| 5 | baixa | Desvincular dizia só "use o e-mail e a senha", e quem criou a conta ou entrou só pelo Google não tem uma senha conhecida | a janela e a mensagem lembram o código por SMS (quando vale) e o Esqueci minha senha; referência do assistente (`resources/assistant/referencia/perfil-e-assinatura.md`) atualizada |
| 6 | baixa | Testes sem cobertura de `id_token` inválido (emissor, `aud`, validade, `sub`, e-mail), erro e falha de rede do Google, `state` repetido ou vencido, conta suspensa, aguardando plano, usuário excluído, outro Google, corridas, cadastro vencido, "acessar como" e o segredo mascarado | 6 testes novos em `GoogleLoginTest` (o de Superadmin ampliado) e 1 em `MobileAppLoginTest`, sempre com `Http::fake` e `id_token` montado no teste |

**Verificações executadas**: `php artisan test` (618 testes: 617 passando e 1 ignorado; 7 novos e 1 ampliado),
`vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`,
`node scripts/sanitize-evidence.mjs --check`. Nenhuma chamada ao Google real: `oauth2.googleapis.com` sempre por
`Http::fake` (inclusive a falha de conexão).

**Observações**
- `LoginHandoffs::newState` guarda os 5 estados mais recentes ordenados pelo segundo em que foram criados: com mais de 5
  inícios de login no mesmo segundo e no mesmo navegador, o mais novo pode ser o descartado (o retorno cai em "Sua
  tentativa de entrar expirou"). Não acontece no uso normal (só em testes que abrem muitos logins seguidos) e é do
  módulo do login no endereço próprio, não desta integração; ficou registrado aqui e não foi mudado.
- A senha da confirmação (`throttle:login`, 5 por minuto pela conexão, sem e-mail no pedido) e o código por SMS (5
  tentativas por código e `throttle:10,1`) seguem os mesmos limites do login.
- Continuam as pendências acima (verificação da marca e público Em produção no Google Cloud; RISC).
