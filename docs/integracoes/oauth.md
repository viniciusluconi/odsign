# Aplicativos conectados (OAuth 2.0)

Servidor de autorização próprio para que sistemas de outras empresas se conectem a uma conta do ODSign com um botão
"Conectar com ODSign", sem token colado à mão. Todo cliente é um aplicativo conectado como os outros, sem regra, escopo
ou credencial especial. Implementação sem pacote de OAuth, no
desenho do login do app do iPhone (`AppLogins`) e sobre o mesmo login (`LoginHandoffs`), com clientes, escopos e
consentimento genéricos, para servir também ao MCP remoto e a Zapier, Make, n8n e Pluga
(`docs/estrategia-concorrencia.md` §2.6). A API v1 com token pessoal e os webhooks da conta continuam como estão.

## Fluxo

1. O aplicativo abre `GET /oauth/authorize` (no `APP_URL`, numa janela ou na mesma aba) com `response_type=code`,
   `client_id`, `redirect_uri`, `scope`, `state`, `code_challenge` e `code_challenge_method=S256`. Opcionais:
   `screen_hint=signup` (direto ao cadastro), `login_hint` (e-mail sugerido no login) e `prompt=login` (entrar de
   novo; "Trocar de conta" no aplicativo). `prompt=none` sempre volta com `consent_required` ou `login_required`.
2. Sem sessão, o pedido fica na sessão do app (`OAuthServer::PENDING`, 15 min) e a pessoa vai ao login ou ao cadastro do
   app. Ao concluir (senha, Google, código por SMS ou cadastro), o `LoginHandoffs::complete` leva de volta ao pedido, à frente do
   destino do cadastro (início ou Plano e cobrança); a mensagem de boas-vindas segue. A confirmação do celular
   (`EnsurePhoneVerified`) vem antes e volta ao pedido pelo `url.intended`.
3. Tela de consentimento (`Pages/OAuth/Authorize.vue`, sempre exibida): o aplicativo e o endereço de retorno, a conta e
   o usuário ("Não é você? Entrar com outra conta"), o plano com a situação e o uso do mês (`AccountUsage`) e as
   permissões em linguagem simples. **Permitir** grava o código; **Cancelar** devolve `access_denied`.
4. Volta ao aplicativo por `Inertia::location` (409 no XHR) com `code`, `state` e `iss` (RFC 9207). Erros também levam
   `state` e `iss`.
5. O aplicativo troca o código no `POST /oauth/token` (servidor a servidor) e recebe o access token, o refresh token e
   a conexão. Depois usa a API v1 com `Authorization: Bearer odat_...`.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `GET /oauth/authorize` (`OAuth\AuthorizeController::show`, `phone.verified`, 30/min) | valida cliente e `redirect_uri` antes de tudo (inválidos: página `OAuth/Error`, 400, nunca redireciona, RFC 6749 §4.1.2.1); depois PKCE S256, `state` (até 255), escopos e `prompt`, com os erros voltando ao aplicativo |
| `POST /oauth/authorize` (`decide`, `auth`, CSRF) | Permitir (código de 48 caracteres, só o SHA-256, 60 s) ou Cancelar; o pedido é da própria pessoa, sem código e dentro de 15 min |
| `POST /oauth/authorize/outra-conta` (`switchAccount`) | sai do app (também da sessão do Firebase) guardando o pedido e volta ao login; depois de entrar, a pessoa volta ao consentimento do mesmo pedido |
| `POST /oauth/token` (`OAuth\TokenController`, sem sessão nem CSRF, `throttle:oauth-token` 60/min por aplicativo e IP, `no-store`) | `authorization_code` e `refresh_token`; autenticação do cliente por HTTP Basic (`client_secret_basic`, form-urlencoded, RFC 6749 §2.3.1) ou no corpo (`client_secret_post`), nunca os dois |
| `POST /oauth/provision` (`OAuth\TokenController::provision`, `App\Services\OAuth\OAuthProvisioning`, sem sessão nem CSRF, `throttle:oauth-token`, `no-store`) | só o aplicativo com `can_provision`: cria a conta com os dados do cadastro dele e devolve os tokens da conexão, sem consentimento (ver "Provisão pelo aplicativo") |
| `POST /oauth/revoke` (RFC 7009) | access ou refresh token da conexão desfaz a conexão inteira; token desconhecido responde 200; token de outro aplicativo, 400 |
| `GET /.well-known/oauth-authorization-server` (RFC 8414) | `issuer` (= `APP_URL`), endpoints, `code_challenge_methods_supported: [S256]`, `authorization_response_iss_parameter_supported: true` |
| `App\Services\OAuth\OAuthServer` | regras do pedido, do código, da troca, da rotação, da revogação e os escopos (`SCOPES`) |
| `App\Services\OAuth\OAuthConnections` | conectar e desconectar: log (`oauth_connected`, `oauth_disconnected`), sino dos administradores e `connection.revoked` |
| `App\Http\Middleware\AuthenticateToken` (`auth.token:personal,oauth` na API v1) e `EnsureTokenScope` (`scope:<escopo>` por rota) | token OAuth vencido, revogado ou de aplicativo desativado: 401 com `WWW-Authenticate: Bearer error="invalid_token"`; conta suspensa pela equipe ou usuário bloqueado: 403 com `code: inactive`, sem desconectar (só com os envios parados, por falta de pagamento ou de plano, a leitura segue e o envio responde 422 com o motivo, 23/12/2026); sem o escopo: 403 `insufficient_scope` |
| `GET /api/v1/account` (`Api\AccountApiController`, escopo `account:read`, também com o token pessoal) | conta, usuário, plano e situação, limites e uso do mês (`AccountUsage`), formas de envio e de autenticação com o motivo (`SendingCapabilities`, sem o texto neutro do app do iPhone), funcionalidades que mudam o envio e os links |
| `php artisan oauth:client` (`routes/console.php`) | cadastra (nome, `--redirect` repetível, `--scopes`, `--events-url`, `--logo`, `--homepage`, `--privacy`, `--terms`), mostra o `client_secret` e o segredo dos eventos uma única vez; `--list`; `--rotate=<client_id>` troca o segredo |
| Configurações › API e automações, aba Aplicativos conectados (`?tab=aplicativos`, `Components/Settings/ApiConnectedApps.vue`, `DELETE /configuracoes/api/aplicativos/{conexão}`) | só administradores, em qualquer plano: aplicativo, quem conectou, quando, permissões, último uso e Desconectar |
| Superadmin › Integrações (`Superadmin\OAuthClientController`, `Components/Superadmin/OAuthClients.vue`, permissão de Integrações) | lista, contas conectadas, endereços, último evento do aplicativo e falhas em 24 h, liga e desliga |

## Escopos

| Escopo | Rotas da API v1 |
|---|---|
| `account:read` | `GET /account` |
| `envelopes:read` | `GET /envelopes`, `GET /envelopes/{id}`, `GET /envelopes/{id}/audit-events`, `GET /templates` e `GET /templates/{id}` |
| `envelopes:write` | `POST /envelopes`, `POST /envelopes/{id}/send`, `/resend` e `/void`, e `POST /templates/{id}/envelopes` |
| `documents:read` | `GET /envelopes/{id}/documents/{kind}` |

O token pessoal vale por todos. Sem `scope` no pedido, valem os permitidos ao aplicativo (RFC 6749 §3.3).

## Tokens e conexões

- **Access token:** `odat_` + 48 caracteres, em `api_tokens` com `kind = oauth`, `oauth_connection_id`, `scopes` e
  `expires_at` (1 h). Age em nome de quem autorizou, com o perfil dele (administrador: todos os envelopes da conta).
  Gravado sem eventos (não entra no log a cada hora); vencido há mais de um dia sai no `model:prune` das 04:10.
- **Refresh token:** `odrt_` + 48, em `oauth_refresh_tokens`, rotativo: cada renovação gasta o atual (`rotated_at`,
  `replaced_by`) e emite outro com mais 180 dias. O mesmo token de novo em até 60 s (pedidos simultâneos ou a resposta
  perdida) é aceito; depois disso, revoga a conexão inteira (RFC 9700 §4.14.2).
- **Conexão** (`oauth_connections`, "Aplicativos conectados"): uma por autorização. A mesma conta pode conectar o mesmo
  aplicativo mais de uma vez (dois escritórios no mesmo aplicativo). Desfeita com `revoked_at`, `revoked_by` e `revoke_reason`
  (`admin`, `client`, `reuse`, `code_reuse`, `user`).
- **Quem autorizou deixa de ser administrador** (ou sai da conta): os tokens param na hora (401) e a próxima renovação
  desfaz a conexão (`user`).
- **Limitador da API:** o balde é da conexão (`ApiToken::limitKey`, achado pelo próprio access token, porque o `throttle`
  roda antes do `auth.token`), para o aplicativo não disputar com o uso da pessoa. Nos outros tokens, é do usuário (API v1)
  ou do aparelho (apps); só sem um token que exista vale o endereço de rede (22/12/2026).

## Recusas na tela de consentimento

`OAuthServer::refusal()`, com as regras do login do app (`AppLogins::refusal()`), o "acessar como" e o perfil (D4, decisão
de 16/11/2026: só o Administrador autoriza, porque alcança todos os envelopes e gerencia as integrações). Diferente do
app do iPhone, o Superadmin que é administrador de uma conta conecta por ela, como no token pessoal: a API fica no
escopo da conta de quem autorizou (`AuthenticateToken`). A recusa ao Superadmin com conta, herdada do app, impediu a
primeira conexão de um aplicativo em produção (16/11/2026).

| Situação | O que a pessoa vê |
|---|---|
| Usuário sem conta (o Superadmin só da plataforma) | "Este usuário não pertence a uma conta" |
| "Acessar como" | "Indisponível no acessar como" (Permitir vira `access_denied`; `prompt=login` não derruba a sessão) |
| Remetente e Visualizador | "Só um administrador pode conectar", com o perfil e a orientação de pedir a um administrador |
| Conta com os envios parados (falta de pagamento ou de plano) | conecta como sempre; só o envio é recusado (23/12/2026) |
| Conta suspensa ou usuário bloqueado | saem antes, pelo `SetTenant`; na troca do código, a mesma regra recusa com `invalid_grant` |

## Provisão pelo aplicativo (`POST /oauth/provision`)

Decisão de 09/12/2026, para o Orvya: quem se cadastra no Orvya já começa com a conta do ODSign pronta e a área de
Assinaturas eletrônicas liberada, sem uma segunda tela de cadastro e sem a janela de consentimento — é o próprio
cadastro da pessoa, feito lá, com os mesmos dados e com o e-mail já confirmado pelo aplicativo. **O caminho é só este:**
quem se cadastra direto no ODSign continua só no ODSign; o ODSign nunca cria conta em aplicativo nenhum.

- **Quem pode:** o aplicativo com `oauth_clients.can_provision` (nasce desligado; liga e desliga por
  `php artisan oauth:client --provision`, `--allow-provision=<client_id>` e `--deny-provision=<client_id>`). Hoje só o
  Orvya. Sem a permissão, `403 unauthorized_client`.
- **Autenticação:** a mesma do `/oauth/token` (`client_secret_basic` ou `client_secret_post`).
- **Corpo:** `email`, `name`, `company` (nome da conta; sem ela, o nome da pessoa), `external_id` (a conta no
  aplicativo — no Orvya, o escritório), `scope` (opcional; sem ele, os escopos do aplicativo) e `terms_version`
  (opcional, 22/12/2026: o número da versão dos Termos do ODSign que a pessoa aceitou no cadastro do aplicativo, como
  `2.18`; fica em `accounts.settings.signup.terms`, com a data. Sem ele, a conta nasce sem o registro do aceite).
- **Resposta 200:** a mesma do `/oauth/token` mais `provisioned`:
  - `created`: o e-mail estava livre. Conta e usuário administrador nascem pelo `SignupService::provision`, no plano do
    cadastro (`signup.plan_id`, hoje o Starter grátis), com `settings.signup.origin` apontando o aplicativo e o
    `external_id`. Não passa pelo `signup.enabled` (o cadastro público do site é outra porta), mas exige um plano para
    as contas novas. A senha nasce aleatória e **nenhum e-mail sai**: a pessoa usa o ODSign pelo aplicativo e, para
    entrar direto aqui, pede uma senha pelo "Esqueci minha senha".
  - `linked`: o e-mail já era de uma conta que ninguém usou — um único usuário, administrador, e nenhum envelope.
    Vincula sem consentimento, porque não há envelope de terceiro para o aplicativo alcançar.
  - `existing`: a mesma chamada de novo (a fila do aplicativo tentou outra vez). A conexão é achada pelo `external_id`,
    único por aplicativo, e sai um par de tokens novo — nunca uma segunda conta.
- **Resposta 409 `account_exists`:** o e-mail já é de uma conta em uso, ou de alguém que não pode autorizar. Nada é
  criado nem vinculado, e o `reason` diz ao aplicativo o que mostrar: `consent` (conta em uso: a pessoa conecta pelo
  consentimento, com um clique), `role`, `suspensa`, `bloqueado`, `celular` ou `conta` — os mesmos motivos do
  `OAuthServer::refusal()`. Não existe segunda conta com o mesmo e-mail: `users.email` é único e cada usuário pertence a
  uma conta só.
- **Concorrência:** trava por aplicativo e `external_id` (60 s) e a conferência do e-mail de novo dentro da transação,
  para dois cadastros ao mesmo tempo não criarem duas contas.
- **Registro:** `oauth_connected` no log de atividades da conta, o sino dos administradores e a conta na aba
  Aplicativos conectados, como em qualquer conexão; a conta criada entra no funil (`ConversionTracker`) e no sino do
  Superadmin, como no cadastro público.

## Eventos do aplicativo

Substituem o webhook cadastrado à mão por conta, como as "app callbacks" do Dropbox Sign: o aplicativo tem uma URL de
eventos e um segredo próprios (`oauth_clients.events_url` e `events_secret`, cifrado), cadastrados com ele.

- **Quem recebe:** cada conexão ativa da conta do envelope, de aplicativo ativo com URL de eventos, **em qualquer
  plano** (D3). Os webhooks da conta continuam exigindo a funcionalidade `webhooks`.
- **Disparo:** `WebhookDispatcher::envelope` (os mesmos pontos de sempre), `accountChanged` (`account.plan_changed`,
  pelo `updated` do `Account` quando mudam `plan_id`, `status` ou `custom_limits`, e por `UsagePlan::overage`, ao ligar ou
  desligar o excedente) e `connectionRevoked`.
- **Entrega:** a mesma `webhook_deliveries` (com `oauth_connection_id` no lugar de `webhook_id`) e o mesmo
  `DeliverWebhook`: tentativas por 6 horas, com intervalos crescentes, a mesma pausa do servidor que não responde
  (`webhooks.md`), `OutboundUrl::check` a cada entrega, sem seguir redirecionamento, só 2xx conta. Aplicativo desativado ou conexão desfeita não recebem mais nada, menos o próprio `connection.revoked`.
- **Corpo:** o mesmo dos webhooks (`event`, `sent_at`, `envelope`, `recipient`) mais `connection: {id, account_id}`;
  `account.plan_changed` leva `account: {id, plan, status}` e `connection.revoked` leva `reason`.
- **Cabeçalhos:** `X-Signature` (HMAC-SHA256 do corpo exato, hexadecimal minúsculo, com o segredo dos eventos do
  aplicativo), `X-Event`, `X-Delivery` (id da entrega, para deduplicar) e `X-Timestamp` (Unix, informativo: a data
  assinada é o `sent_at` do corpo).
- **`connection.revoked`:** sai quando a conexão é desfeita na conta, por segurança ou porque quem autorizou deixou de
  ser administrador; não sai quando o próprio aplicativo revogou.

## Segurança (conferida nos testes)

| Regra | Referência | Teste |
|---|---|---|
| PKCE S256 obrigatório, também para o cliente com segredo; sem o método, recusa (o padrão seria `plain`) | RFC 7636 §4.3, RFC 9700 §2.1.1 | `OAuthServerTest::test_pkce_s256_state_and_scopes_...` |
| `redirect_uri` exato, só os cadastrados; inválido não redireciona | RFC 6749 §4.1.2.1, RFC 9700 §2.1 e §4.1.3 | `test_unknown_client_or_redirect_uri_...` |
| `state` devolvido e `iss` em toda volta, inclusive nos erros | RFC 6749 §4.1.2, RFC 9207 §2 | idem, `test_allow_returns_a_single_use_code_...` |
| Código de 60 s, de uso único, atômico; verificador ou `redirect_uri` errados não gastam; repetido revoga o emitido | RFC 6749 §4.1.2 e §4.1.3, RFC 7636 §4.6 | `test_the_code_is_exchanged_once_...`, `test_wrong_verifier_...` |
| Segredo do cliente, códigos e tokens só em SHA-256; segredo dos eventos cifrado; nada disso no log | RFC 9700 §4.14 | `test_the_code_is_exchanged_once_...`, `test_metadata_and_the_client_command` |
| `no-store` e `Pragma: no-cache` nas respostas com token | RFC 6749 §5.1 | idem |
| `invalid_client` com 401 e `WWW-Authenticate: Basic` | RFC 6749 §5.2 | `test_client_authentication_basic_post_and_errors` |
| Rotação do refresh token com detecção de reuso e tolerância de 60 s | RFC 9700 §2.2.2 e §4.14.2 | `test_refresh_rotates_the_token_...` |
| Revogação nos dois lados | RFC 7009 §2 | `test_revoke_drops_the_connection_...`, `OAuthEventsTest` |
| Consentimento sempre exibido; sem moldura (`X-Frame-Options: DENY`, `frame-ancestors 'none'`) e sem cache | RFC 9700 §4.16 | `test_consent_shows_the_app_account_user_plan_and_permissions` |
| Recusa no "acessar como" e para quem não é administrador | D4 | `test_refusals_for_superadmin_impersonation_...` |
| Superadmin administrador de uma conta conecta por ela, com a API no escopo da conta | token pessoal | `test_superadmin_who_is_admin_of_an_account_...` |
| Nenhuma volta aberta: o pedido guardado só leva ao `/oauth/authorize` do próprio app (`LoginHandoffs::appPath`) | RFC 9700 §4.11 | `test_guest_is_sent_to_login_or_signup_...` |
| Login pela janela, cadastro (também pelo Google) e celular voltando ao consentimento | — | `OAuthLoginFlowTest`, `OAuthServerTest` |
| Limitadores nas rotas novas e balde por conexão na API | — | `test_each_connection_has_its_own_rate_limit_bucket` |

O cliente faz a parte dele: o aplicativo conectado prende o `state` à sessão, confere o `iss`, usa `postMessage` com a origem exata
(RFC 9700 §4.17.2) e nunca leva token ao navegador.

## Cabeçalhos

O app (`AppHeaders`) não define `Cross-Origin-Opener-Policy`, e as telas do fluxo
continuam assim: com COOP, a janela aberta pelo aplicativo perderia o vínculo com quem a abriu (MDN). A tela de
consentimento define `Cache-Control: no-store`, `X-Frame-Options: DENY`, `Content-Security-Policy: frame-ancestors
'none'` e `Referrer-Policy: no-referrer`.

## Cadastro do Orvya (na publicação)

```bash
php artisan oauth:client "Orvya" --provision --redirect=https://app.orvya.net/api/v1/odsign/oauth/callback --events-url=https://app.orvya.net/api/v1/webhooks/odsign --homepage=https://orvya.net --privacy=https://orvya.net/privacidade --terms=https://orvya.net/termos
```

O aplicativo já cadastrado passa a criar contas com `php artisan oauth:client --allow-provision=<client_id>`.

O `client_id`, o `client_secret` e o segredo dos eventos vão para o Orvya (`ODSIGN_OAUTH_CLIENT_ID`,
`ODSIGN_OAUTH_CLIENT_SECRET` e `ODSIGN_EVENTS_SECRET`, ou Super Admin › Integrações › ODSign).

## Testes

`tests/Feature/OAuthServerTest.php`, `OAuthLoginFlowTest.php`,
`OAuthEventsTest.php` (eventos, aba e Superadmin) e o caso `test_connected_app_notices_...` do
`NotificationCenterTest`; os passos comuns ficam em `tests/Concerns/UsesOAuth.php`. O contrato com o Orvya é gravado
em fixtures pelo `OAuthFixturesTest` (`OAUTH_FIXTURES_OUT=<pasta>`).

## Referências

- RFC 6749 (OAuth 2.0): https://www.rfc-editor.org/rfc/rfc6749
- RFC 7636 (PKCE): https://www.rfc-editor.org/rfc/rfc7636
- RFC 7009 (revogação): https://www.rfc-editor.org/rfc/rfc7009
- RFC 8414 (metadados): https://www.rfc-editor.org/rfc/rfc8414
- RFC 9207 (`iss` na resposta): https://www.rfc-editor.org/rfc/rfc9207
- RFC 9700 (boas práticas, BCP 240, janeiro de 2025): https://www.rfc-editor.org/rfc/rfc9700
- MDN, Cross-Origin-Opener-Policy: https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Cross-Origin-Opener-Policy
- Dropbox Sign, eventos da conta e do aplicativo: https://developers.hellosign.com/docs/guides/events-and-callbacks/walkthrough
- DocuSign, Authorization Code Grant (access token de 8 h, refresh de cerca de 30 dias): https://developers.docusign.com/platform/auth/authcode/

## Aplicativos conectados (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Aplicativos conectados (OAuth 2.0, 16/11/2026, `docs/integracoes/oauth.md`): servidor de autorização próprio (`App\Services\OAuth\OAuthServer`, sem pacote, no desenho do `AppLogins`), Authorization Code com PKCE S256 obrigatório, `state` e `iss` na volta, código de 60 s, access token `odat_` de 1 h em `api_tokens.kind = oauth` (`auth.token:personal,oauth` e `scope:<escopo>` em cada rota da API v1; o pessoal vale por todos) e refresh `odrt_` rotativo de 180 dias sem uso com detecção de reuso (`oauth_refresh_tokens`, tolerância de 60 s). Só o Administrador autoriza (D4) e o consentimento é sempre exibido (`Pages/OAuth/Authorize.vue`, sem moldura nem cache); sem sessão, o pedido fica em `OAuthServer::PENDING` e vence o destino do cadastro, do Google e do código por SMS. Aplicativos em `oauth_clients` (cadastro e troca do segredo só por `php artisan oauth:client`; liga e desliga em Superadmin › Integrações), conexões em `oauth_connections` (aba Aplicativos conectados de Configurações › API e automações, em qualquer plano; conectar e desconectar no log e no sino dos administradores). Eventos do aplicativo (URL e segredo do cliente) saem pelo mesmo `WebhookDispatcher`/`DeliverWebhook`, em qualquer plano (D3), com `connection`, `X-Delivery` e `X-Timestamp`, mais `connection.revoked` e `account.plan_changed`. `GET /api/v1/account` (plano, uso e formas disponíveis) usa `AccountUsage` e `SendingCapabilities`, os mesmos de Plano e cobrança e do app do iPhone. Provisão pelo aplicativo (09/12/2026, `POST /oauth/provision`, `App\Services\OAuth\OAuthProvisioning`): só com `oauth_clients.can_provision` (hoje o Orvya), cria a conta pelo `SignupService::provision` no plano do cadastro, sem consentimento e sem e-mail, vincula sozinho a conta que ninguém usou e recusa com `409 account_exists` + `reason` quando o e-mail já tem conta em uso; idempotente pelo `oauth_connections.external_id`. O ODSign nunca cria conta no aplicativo.
