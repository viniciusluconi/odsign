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
| sem vínculo, e-mail de um usuário que **nunca entrou** (convite) | vincula e troca a senha por uma aleatória |
| sem vínculo, e-mail de um usuário que **já entrou** | `GET /google/vincular`: confirma uma vez com a senha atual ou o código por SMS (`login_code`) |
| sem usuário com o e-mail | cadastro público com nome e e-mail do Google (e-mail travado, sem senha; celular e código por SMS mantidos); sem cadastro público, recusa |
| e-mail não confirmado pelo Google, Superadmin, bloqueado, conta suspensa, `login.google` desligada, outro Google já vinculado | recusa, com a mensagem na tela de entrada |

A confirmação de conta já usada barra o "pré-sequestro" (alguém cria a conta antes com o e-mail de outra pessoa: o
cadastro público não confirma o e-mail) e o domínio de empresa comprado por outra pessoa (mesmo e-mail, outro `sub`).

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

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Auth\GoogleOAuth` | credenciais da integração `google` (lidas na hora), `redirectUri` (`AuthDomain::root()` + `/google/retorno`), `authorizationUrl` (PKCE S256), `profile` (troca do código e conferência do `id_token`), `test` |
| `App\Services\Auth\GoogleProfile` | claims usados (`sub`, e-mail, `email_verified`, nome, `hd`); vai para a sessão do fluxo sem tokens |
| `App\Services\Auth\GoogleLogin` | regras da tabela acima, `refusal`, `link` (cria o vínculo, marca o e-mail como confirmado; no convite, senha aleatória e sessões encerradas) |
| `App\Http\Controllers\Auth\GoogleController` | ida, volta, confirmação (`/google/vincular`, senha ou SMS) e cancelamento |
| `SignupController` | cadastro pelo Google (sessão `signup.google`, 30 minutos): e-mail do Google, sem senha, vínculo ao criar a conta |
| `SettingsController::unlinkGoogle` | Configurações › Perfil › **Formas de entrar** › **Desvincular** (vale na hora; não no "acessar como") |
| Tabela `user_identities` | `user_id`, `provider`, `subject` (único com o provedor), e-mail e `hosted_domain` do vínculo, `linked_at`, `last_used_at` |
| Tela | `Components/Auth/LoginAlternatives.vue` (botão no padrão do Google), `Components/icons/GoogleIcon.vue` (o "G" oficial em cores: exceção registrada no CLAUDE.md), `Pages/Auth/GoogleConfirm.vue` |
| Funcionalidade | `login.google` (padrão ligada; usuário > conta > plano > global) |

## Testes

`tests/Feature/GoogleLoginTest.php` (Google simulado com `Http::fake`, `id_token` montado no teste): PKCE e retorno no
endereço do login, vínculo pelo `sub`, convite que nunca entrou, confirmação por senha e por SMS, cadastro com os dados
do Google, recusas (e-mail não confirmado, Superadmin, bloqueado, funcionalidade desligada, sem cadastro público,
`state` trocado, cancelado), desvincular no perfil e o teste do Superadmin. Sem o endereço do login:
`tests/Feature/LoginMethodsTest.php`.

## Pendências

- Credenciais cadastradas e integração ligada em produção em 13/11/2026 (teste aceito e endereço de retorno aceito pelo
  Google na autorização). Falta a verificação da marca e conferir que o público está **Em produção** no Google Cloud (em
  Teste, só os usuários de teste conseguem entrar).
- Depois (fora do plano): proteção entre contas do Google (RISC), para desvincular e encerrar as sessões quando o Google
  avisar que uma conta foi invadida.
