# Login do ODSign

**O que vale hoje** está nas seções 11 (duas etapas), 11a (Firebase) e **Regras do login (resumo)**, no fim. As seções 1 a 10
são o plano de 13/11/2026, mantido como histórico.

> **26/11/2026 (pedido do dono): o endereço próprio do login (`secure.odsign.com.br`, fase 1) foi removido.** Entrar,
> cadastro e recuperação de senha ficam só no app (`app.odsign.com.br`, `routes/auth.php`), como antes de 13/11/2026.
> Saíram o `AUTH_DOMAIN`, o `App\Support\AuthDomain`, o repasse de uso único (`login_handoffs`, `/entrar/retorno`,
> `LoginEntryController`), a sessão e a CSP próprias (`SecureSession`, `SecureHeaders`) e o `login.state`. O `/entrar`
> continua levando ao `/login` (links salvos e o site). Toda entrada ainda passa por `LoginHandoffs::complete`, que abre
> a sessão do app, devolve o login aberto pelo app do iPhone (`AppLogins`) e volta ao consentimento do OAuth. As fases
> 2 (Google) e 3 (código por SMS) seguem no app: o retorno do Google é `https://app.odsign.com.br/google/retorno` e os
> SMS de código vão sem o endereço do app desde 08/12/2026 (os da conta pela Comtele voltaram a levar uma linha com o domínio em
> 25/12/2026, `docs/integracoes/sms.md`). O resto deste documento é o plano de 13/11/2026, mantido como
> histórico.

Estudo e plano para tirar o login de dentro do `app.odsign.com.br` e levá-lo para `secure.odsign.com.br`, com duas
formas novas de entrar: **Continuar com o Google** e **código por SMS**, pela integração de SMS que já existe. O
retrato do código é de 13/11/2026, e as decisões estão na seção 10.

**Situação (13/11/2026): implementado nas três fases**, aprovado pelo usuário com as recomendações da seção 10 como
decisões (cadastro pelo Google, confirmação no primeiro vínculo, SMS pelo e-mail, Superadmin só com senha e sem
recuperar a senha pelo celular, exceção do logotipo do Google e SMS do login fora da cota). Diferenças em relação ao
plano:
- **Google sem o `laravel/socialite`:** o OAuth com PKCE e a troca do código pelo `id_token` ficaram em
  `App\Services\Auth\GoogleOAuth`, com o cliente HTTP do Laravel (nenhuma dependência nova, testes com `Http::fake`
  como as outras integrações).
- **Sem o e-mail digitado no pedido ao Google** (`login_hint`): ao Google vai só o pedido de login.
- **Entrada pelo app:** o `/entrar` também atende o `/login` antigo, e a entrada e o retorno ficam em
  `App\Http\Controllers\Auth\LoginEntryController`.
- **Cabeçalhos do app:** `nosniff`, `X-Frame-Options: SAMEORIGIN` e `Referrer-Policy` (`AppHeaders`); a CSP rígida ficou só
  no secure. (`SecureHeaders`), e a do app segue como próximo passo.
Onde está cada parte: CLAUDE.md, `docs/instalacao.md` (endereço do login), `docs/integracoes/google.md` e
`docs/integracoes/sms.md`.

## 1. Resumo

- **Dá para fazer em três fases, e cada uma pode ser publicada sozinha.**
  - Fase 1: o `secure.` recebe o login, o cadastro e a recuperação de senha, e devolve a pessoa ao app com um código
    de uso único.
  - Fase 2: Google.
  - Fase 3: código por SMS.

  Juntas, as fases somam algo como 5 a 9 dias de trabalho com testes. A verificação da marca no Google corre em
  paralelo.
- **O SMS reaproveita quase tudo.** A recuperação de senha pelo celular já tem os códigos de 6 dígitos
  (`VerificationCodes`/`SmsCodes`), os limites, o envio com reserva automática (`SmsService`) e a tela do código. O
  login por código é o mesmo fluxo, só que termina no app em vez de na tela de nova senha.
- **O Google é a parte nova.** Ele pede:
  - o pacote oficial (`laravel/socialite`);
  - as credenciais em Superadmin › Integrações;
  - uma tabela de vínculos;
  - regras de vínculo cuidadosas, porque hoje o cadastro público não confirma o e-mail.
- **Nenhuma das duas formas baixa a segurança dos clientes.** Quem tem o chip já consegue trocar a senha pelo SMS
  hoje, e o Google confirma quem é o dono do e-mail. Para o Superadmin, a proposta vai no sentido oposto: ele entra só
  com e-mail e senha até existir o segundo fator. Nada de Google, de código por SMS nem de recuperar a senha pelo
  celular.
- **O `secure.` não guarda login.** Ele confere quem é a pessoa e entrega o acesso ao app, que é o único lugar com
  sessão. Não há sessão para sincronizar, e sair do app basta.
- **Desfazer leva um minuto.** Tudo depende de `AUTH_DOMAIN`: se ele estiver vazio, o login continua no app como
  hoje.

## 2. Onde estamos (conferido no código)

| Ponto | Onde |
|---|---|
| Login por e-mail e senha, "Manter conectado" marcado por padrão, conta ativa conferida | `Auth\LoginController`, `Pages/Auth/Login.vue` |
| 5 tentativas por minuto por e-mail e IP; ao ligar o Google com a senha, passo sem e-mail, por navegador e IP | `AppServiceProvider` (`throttle:login`) |
| Senhas erradas, no site e nos apps (22/12/2026): até 60 em 10 min a partir da mesma rede e até 30 por hora na mesma conta. Só o erro conta, e quem já entrou por aquela rede nos últimos 180 dias tem a contagem própria nela: os erros dos colegas ou de quem tenta de outro lugar não a impedem. Criar uma nova senha libera na hora | `LoginAttempts`, chamado por `PasswordCheck` |
| Limite por minuto de cada rota (`throttle:N,1`) contado por rota (23/12/2026); na página de assinatura, por link (`throttle:signing` e `signing-proof`): um escritório ou uma assembleia sai todo pelo mesmo IP | `ThrottleEachRoute`, `AppServiceProvider` |
| Rajada barrada antes de chegar ao app: 60 pedidos por minuto e até 120 de uma vez, por IP, para entrar e criar nova senha, no site e nos apps | `docker/waf/site.conf.template` |
| Todo login grava `last_login_at` e a linha `login` no log de atividades | `AppServiceProvider.php:81` (evento `Login`) |
| O Superadmin entra pela mesma tela e fica na mesma sessão | `EnsureSuperadmin` (só confere `is_superadmin`) |
| Recuperação de senha pelo celular: e-mail, depois código no celular confirmado, depois nova senha. A resposta é sempre a mesma e não revela quem tem conta. Vale também para o Superadmin | `Auth\PasswordController::sendCode`/`verifyCode` |
| Códigos de 6 dígitos guardados como HMAC: valem 10 min, aceitam 5 tentativas, podem ser reenviados a cada 60 s e no máximo 5 por hora por pessoa e finalidade. A tentativa é reservada no banco e o código é de uso único | `Verification\VerificationCodes` |
| Finalidades do SMS: `signup`, `phone`, `password` e `signing`. Os textos são editáveis em Superadmin › SMS, e os códigos de acesso ficam fora da cota do plano | `SmsCodes::PURPOSES`, `SmsActions::ACTIONS` (`quota: false`) |
| Canais prontos por ação (WhatsApp e SMS) | `PhoneVerification::channels` |
| Limite de códigos por IP e por e-mail no cadastro (por SMS e por número até 07/12/2026) | `SignupService::sendCode` |
| `email` é único e `password` é obrigatório. `phone` não tem índice único: o cadastro não pede o celular desde 07/12/2026 | migrações de `users` |
| `email_verified_at` é preenchido para quem é criado por administrador, Superadmin ou instalação, mas **não** no cadastro público | `SignupService::complete` |
| Sessão no banco, com cookie só do host, `Secure`, `HttpOnly` e `SameSite=Lax`. "Encerrar sessões" apaga as sessões e troca o `remember_token`, e a conta suspensa cai na próxima requisição | `config/session.php`, `Superadmin\UserController::killSessions`, `SetTenant` |
| Credenciais de integração cifradas, lidas na hora | `Integration` (`credentials` `encrypted:array`) |
| Funcionalidades com prioridade usuário > conta > plano > global | `FeatureManager::CATALOG` |
| Links de e-mail sempre a partir do `APP_URL`, inclusive o de nova senha | `Notifier::url`, `User.php:115` |
| O site e a central apontam para `/cadastro`, `/contratar/{plano}` e o login do app | `components/site/cta.blade.php`, `docs-layout.blade.php`, `PlanCatalog` |
| `/contratar/{plano}` guarda o plano na sessão e manda ao cadastro com `?plano=` (planos pagos) | `CheckoutController::start` |
| Nenhum pacote de OAuth instalado, nenhuma CSP no app e o bloco `app.odsign.com.br` do Caddy sem HSTS | `composer.json`, `docker/caddy/Caddyfile` |
| Os documentos legais 2.4 listam os endereços do serviço | `LegalInfo::VERSION`; os textos ficam no site (fora deste repositório) |

## 3. Fase 1: secure.odsign.com.br

### 3.1 Como funciona

1. **Ida ao `secure.`:** quem não está logado no app, ou clica em **Entrar** no site ou na central, passa por
   `app.odsign.com.br/entrar`. O app guarda na própria sessão um `state` aleatório e a página que a pessoa queria, e
   manda para `secure.odsign.com.br/login?state=…`. O cadastro faz o mesmo por `app.odsign.com.br/cadastro`. Quem abre
   o `secure.` direto, sem `state`, é mandado antes ao mesmo caminho no app, que cria o `state` e devolve a pessoa, num
   redirecionamento que ela não percebe.
2. **Conferência:** o `secure.` confere a pessoa (senha, Google ou SMS) **sem abrir sessão logada** e grava um
   repasse com estas características:
   - código aleatório de 32 bytes, guardado só como SHA-256;
   - válido por 60 s e de uso único;
   - preso ao `state`;
   - com o usuário, a forma de entrar e o "Manter conectado".
3. **Volta ao app:** o `secure.` devolve para `app.odsign.com.br/entrar/retorno?code=…&state=…`. Usa o
   `Inertia::location`, porque o formulário é um XHR e um redirecionamento para outro host falharia.
4. **Entrada no app:** o app confere o `state` na própria sessão (aceita os últimos, por causa das várias abas),
   consome o código num `UPDATE` atômico e confere se a conta está ativa. Depois faz `Auth::loginUsingId` com o
   "Manter conectado", regenera a sessão e leva à página pedida, desde que seja um caminho do próprio app.

O `state` impede um golpe de login CSRF: alguém mandar à vítima um link de retorno com o código **dele**, para que ela
entre na conta errada. Como o `secure.` não tem sessão logada, ninguém precisa sair nos dois lados: **Sair** no app
basta, e "Encerrar sessões" e o bloqueio continuam como estão.

### 3.2 O que muda no código

- **Configuração:** `AUTH_DOMAIN` (`config('site.auth_domain')`). Vazio, tudo fica
  no app como hoje, o que serve para os testes, para o desenvolvimento e para desfazer a mudança.
- **Rotas:**
  - `routes/secure.php` traz o login, o cadastro, o "esqueci a senha" (e-mail, WhatsApp, SMS) e a nova senha. Ele é
    registrado em `bootstrap/app.php` com `->domain()` antes do `web.php` e mantém os nomes de rota: `route('login')`
    passa a dar a URL do `secure.`.
  - Desde 17/11/2026, também o link para criar a senha (`/criar-senha/{user}/{marca}`, `App\Services\Auth\PasswordLinks`):
    convite de usuário, "Enviar link para criar nova senha" do administrador e "Não sabe a senha atual?" de Meu perfil.
    Rota assinada com assinatura relativa (`Notifier::signedUrl`), 7 dias, uso único pela marca da senha atual, fora
    do `guest`; depois de criar a senha, a pessoa entra pelo login (o `secure.` não tem o estado do app nesse caminho).
  - Um curinga no fim do arquivo, como o `/{any}` do site, manda qualquer outro caminho para o app. O `fallback` do
    Laravel não serve, porque roda depois das rotas sem domínio do `web.php`.
  - No app, `/login`, `/cadastro`, `/esqueci-senha` e `/redefinir-senha/{token}` passam a redirecionar para o
    `secure.`, com nomes de rota próprios. O `/login` e o `/cadastro` criam o `state` antes. Os links já enviados
    continuam valendo.
- **Repasse:** tabela `login_handoffs`, a rota de retorno no app e a limpeza diária pelo agendador.
- **Cabeçalhos:**
  - No `secure.`, um middleware no grupo com CSP rígida, a calibrar com o build do Vite: `default-src 'self'`,
    `frame-ancestors 'none'`, `form-action 'self'` e `base-uri 'none'`. Também `nosniff` e `Referrer-Policy`, e o
    cookie da sessão do `secure.` com prefixo `__Host-`.
  - No app, junto, os cabeçalhos básicos e o HSTS no bloco `app.odsign.com.br` do Caddy.
- **Links:**
  - `Notifier::url` passa a usar o host da rota, e o link de nova senha (`User.php:115`) sai pelo `secure.`.
  - O site e a central apontam para o `secure.`.
  - `/contratar` continua mandando ao cadastro com `?plano=` e, no fim do cadastro, o repasse leva a Plano e cobrança
    com o plano escolhido.
- **Continua no app:** confirmação do celular, "acessar como", Configurações e sair.
- **Infraestrutura:** DNS do `secure.odsign.com.br` (registro A, como o do `app`) e um bloco no Caddy, que emite o
  certificado sozinho.

### 3.3 Implantação e como desfazer

1. **DNS e Caddy** com `AUTH_DOMAIN` vazio: nada muda para ninguém.
2. **Código publicado** com `AUTH_DOMAIN` vazio e a suíte passando: o comportamento é o mesmo de hoje.
3. **Ligação:** primeiro, conferência na demonstração isolada com o `AUTH_DOMAIN` preenchido. Depois, em produção,
   `AUTH_DOMAIN=secure.odsign.com.br` e o cache de configuração refeito.
4. **Para desfazer:** esvaziar o `AUTH_DOMAIN` e refazer o cache. Os redirecionamentos somem e o login volta para o
   app.

## 4. Fase 2: Continuar com o Google

### 4.1 No Google (fora do código, em paralelo)

- **Cliente OAuth:** projeto no Google Cloud da operação (o ODSign deve ter um projeto próprio: `docs/relatorios/2026-11-alinhamento.md`), com um cliente OAuth do tipo **Aplicativo da Web** e o
  endereço de retorno `https://secure.odsign.com.br/google/retorno`.
- **Google Auth Platform › Branding:**
  - nome ODSign, logotipo e e-mail de suporte;
  - página inicial `https://odsign.com.br`, privacidade em `https://odsign.com.br/privacidade` e termos em
    `https://odsign.com.br/termos-de-uso`;
  - domínio autorizado `odsign.com.br`, confirmado no Search Console;
  - público **Externo**, em produção.
- **Verificação:** os escopos são só `openid`, `email` e `profile`, que não são sensíveis, então não há verificação
  completa do app. Para mostrar o nome e o logotipo na tela do Google é preciso a **verificação da marca**. Ela leva
  de minutos, quando é automática, a 2 ou 3 dias úteis, quando é manual. Motivos comuns de recusa:
  - página inicial que não descreve o produto ou não tem link para a privacidade;
  - domínios da página inicial, da privacidade e dos termos fora da lista autorizada.

  Fontes: [verificação da marca](https://developers.google.com/identity/protocols/oauth2/production-readiness/brand-verification)
  e [ajuda do Google Cloud](https://support.google.com/cloud/answer/13463073?hl=pt-br). Confira no console na hora de
  configurar, porque o Google muda essas telas com frequência.

### 4.2 Fluxo

- **Caminho:** o botão fica no login e no cadastro do `secure.` e leva a `secure.odsign.com.br/google` e de lá ao
  Google. É o redirecionamento comum: código de autorização com PKCE e `state`, e `prompt=select_account`. A página
  não carrega o script do Google, então a CSP continua rígida e nenhum cookie de terceiro entra.
- **Credenciais:** ficam em Superadmin › Integrações › Google (`Integration` do tipo `google`, com `client_id` e
  `client_secret` cifrados, ligar e desligar e testar). O botão só aparece com a integração ativa.
- **Dados guardados:** no retorno, guarda-se só o vínculo. Os tokens do Google são descartados, porque o ODSign não
  chama nenhuma API do Google depois do login.

### 4.3 Regras de vínculo

| Situação | O que acontece |
|---|---|
| `sub` do Google já vinculado | Entra no usuário do vínculo. O `sub` não muda, e um e-mail trocado no Google não muda o do ODSign. |
| Sem vínculo (todas as linhas abaixo) | O usuário é achado pelo e-mail sem diferenciar maiúsculas e minúsculas (28/11/2026): o e-mail do ODSign pode ter maiúsculas, o do Google chega em minúsculas. |
| Sem vínculo, e-mail confirmado pelo Google e usuário com esse e-mail **que nunca entrou e sem celular confirmado** (convite de administrador) | Vincula e troca a senha por uma aleatória, para que só o dono do e-mail tenha acesso. |
| Sem vínculo, e-mail confirmado e usuário **que já entrou** ou **com celular confirmado** (desde 16/11/2026: o cadastro público em que o repasse ao app não foi seguido também nunca entrou) | Pede uma vez a senha atual ou o código por SMS no celular confirmado (só quando o código por SMS vale para entrar, `login.sms`, e só no celular que recebeu o código), e só então vincula. Quem não tem nem uma coisa nem outra fala com o suporte, porque o e-mail pode ter sido cadastrado por outra pessoa. |
| Sem usuário com esse e-mail | Vai ao cadastro com nome e e-mail preenchidos (e-mail travado e `email_verified_at` gravado), só com `login.google` ligada no padrão global (a conta nova não tem ajustes). Desde 07/12/2026, sem celular nem código: a conta nasce ao enviar os dados. A senha não é pedida: fica aleatória, e dá para criar uma em **Esqueci minha senha**. |
| E-mail não confirmado pelo Google | Recusa. |
| Superadmin | Mesmas regras de todo usuário (desde 01/12/2026, decisão do dono; antes recusava). Na confirmação da conta já usada, só a senha (o código por SMS não vale para o Superadmin). Vale também para Iniciar sessão com a Apple. |
| Conta suspensa ou bloqueada | Mesmas mensagens do login com senha. |

A confirmação da terceira linha fecha dois buracos conhecidos:
- **Pré-sequestro:** alguém cria a conta antes, com o e-mail de outra pessoa, já que o cadastro público não confirma o
  e-mail.
- **Domínio de empresa que expirou e foi comprado por outra pessoa:** o e-mail continua o mesmo, mas o `sub` muda.

### 4.4 Dados, telas e regras do projeto

- **Tabela `user_identities`:** `user_id`, `provider` (`google`), `subject` (o `sub`, único junto com o provedor), o
  e-mail e o `hd` (domínio do Google Workspace) do momento do vínculo, `linked_at` e `last_used_at`. Sem foto e sem
  tokens.
- **Configurações, no perfil:** cartão **Formas de entrar**, com o Google vinculado (o e-mail da conta Google) e
  **Desvincular**, que vale na hora, como revogar um token. Vincular de dentro do app fica para depois: na v1, o
  vínculo nasce no primeiro login pelo Google.
- **Funcionalidade `login.google`** no `FeatureManager::CATALOG`, para ligar e desligar por plano, conta ou usuário.
  Ela é conferida depois que o Google identifica a pessoa.
- **Botão no padrão do Google:** o "G" oficial em cores, o texto **Continuar com o Google** e as cores de botão
  definidas pelo Google. Isso pede duas exceções ao CLAUDE.md, como a do `WhatsAppIcon`: um `GoogleIcon.vue` com a
  mesma API e as cores do logotipo fora da paleta.
- **Log de atividades:** a linha `login` passa a dizer a forma de entrar (senha, Google, SMS), e vincular e
  desvincular também entram no log.
- **Testes com o Socialite simulado:** cada linha da tabela de vínculo, a integração desligada, a funcionalidade
  desligada e o desvincular.

## 5. Fase 3: Entrar com código por SMS

### 5.1 Fluxo

- **Pedido:** no login do `secure.`, **Receber código por SMS** usa o e-mail digitado. A resposta é sempre a mesma
  ("Se o e-mail estiver cadastrado com um celular confirmado, enviamos um código"), como na recuperação de senha.
- **Quem recebe:** o código sai só quando todas estas condições valem:
  - o usuário está ativo e tem celular confirmado;
  - não é Superadmin;
  - a funcionalidade `login.sms` está ligada;
  - a ação está pronta.
- **Tela do código:** igual à `PasswordCode.vue` (`autocomplete="one-time-code"`, reenvio depois de 60 s). Com o
  código certo, a pessoa segue pelo repasse para o app.
- **Por que o e-mail primeiro, e não o celular:** o celular não é único entre usuários (a mesma pessoa pode estar em
  duas empresas com o mesmo número), e o e-mail reaproveita a recuperação de senha. A alternativa é pedir o celular
  primeiro e escolher a conta depois do código (seção 10).

### 5.2 O que muda no código

- **Código novo:** finalidade `login` em `SmsCodes::PURPOSES` e ação `login_code` em `SmsActions::ACTIONS` (grupo
  `account`, `quota: false`, `required: ['codigo']`), com texto editável em Superadmin › SMS. Texto proposto:
  `{{app}}: seu código para entrar é {{codigo}}. Ele vale por {{minutos}} minutos. Não compartilhe este código.`
- **Código ligado ao domínio:** última linha no formato `@secure.odsign.com.br #123456`. Com ela, o iPhone (pelo
  `one-time-code`) e o Chrome no Android (pela WebOTP, com algumas linhas de JavaScript na tela) preenchem o código
  sozinhos nesse endereço, e não numa página falsa.
  - A linha é acrescentada pelo `SmsCodes`, fora do texto editável e com o host onde o código é digitado, e fica
    mascarada no histórico como o `{{codigo}}`.
  - Vale também para os outros códigos: senha e cadastro no `secure.`, celular e assinatura no `app.`. O texto
    precisa caber nas regras de tamanho do `SmsText`.
- **Limites:** os mesmos do `VerificationCodes` (10 min, 5 tentativas, 60 s, 5 por hora), mais um limite por IP como o
  `SignupService::guardSms` e o `throttle:login`.
- **Custo:** cada código é um SMS pago pela plataforma, fora da cota do plano, como os do cadastro e da senha. Como o
  código só sai para o celular já confirmado de um usuário ativo, ninguém consegue usar o login para disparar SMS para
  números quaisquer.
- **WhatsApp:** fica para depois, com o mesmo fluxo (`WhatsAppCodes`), quando houver modelo de autenticação aprovado
  para códigos.
- **Testes:**
  - resposta igual para e-mail inexistente, sem celular, Superadmin e funcionalidade desligada;
  - envio, limites e reenvio;
  - repasse;
  - ação desligada (o botão some);
  - a linha do domínio e a máscara no histórico.

## 6. Segurança: quanto vale cada forma de entrar

| Forma | Protege contra | Não protege contra |
|---|---|---|
| E-mail e senha | quem não sabe a senha | senha vazada, repetida ou fraca (mínimo 6, decisão de produto) |
| Google | senha fraca no ODSign, porque passa a valer a segurança da conta Google, que costuma ter segundo fator | conta Google invadida |
| Código por SMS | senha vazada | troca do chip (SIM swap) e celular na mão de outra pessoa, que **já hoje** permitem trocar a senha pelo SMS |

Recomendações que acompanham as fases:
- **Superadmin sem código por SMS** (desde 01/12/2026 o Superadmin também entra com o Google e com a Apple, por decisão
  do dono, antes do segundo fator; a conta Google ou Apple dele passa a ser uma porta de entrada da plataforma): sem
  código por SMS e sem recuperar a
  senha pelo celular (hoje `PasswordController::sendCode` aceita o Superadmin). É uma condição a mais no envio, e com
  ela roubar o chip do Superadmin deixa de dar acesso à plataforma.
- **Aviso de novo acesso** no sino e por e-mail (nunca pelo celular) quando alguém entra por um navegador novo,
  principalmente pelo SMS e pelo Google. Fica fora deste plano (seção 11).

## 7. Documentos legais e ajuda

- **Política de privacidade:**
  - dados recebidos do Google (nome, e-mail, identificador do Google e domínio do Workspace);
  - finalidade (autenticação) e base legal (execução do contrato);
  - o que não se guarda (tokens e foto);
  - o código por SMS para entrar.
- **Termos e privacidade:** incluir o `secure.odsign.com.br` na lista de endereços e subir para a versão 2.5
  (`LegalInfo::VERSION`). A política precisa estar no domínio autorizado no Google e ter link na página inicial.
- **Central de ajuda:** artigo novo **Formas de entrar** (senha, Google, código por SMS e o endereço
  `secure.odsign.com.br`) e ajustes em `primeiros-passos/criar-conta.md` e `conta/meu-perfil.md`.
- **Documentação do projeto:** atualizar CLAUDE.md, `docs/instalacao.md` (DNS e Caddy) e `docs/integracoes/sms.md`
  (ação nova), e criar `docs/integracoes/google.md`.

## 8. Testes (além dos de cada fase)

- **Repasse:**
  - uso único, código expirado e `state` errado ou ausente;
  - código de outra pessoa;
  - página pedida externa ou com `//`;
  - "Manter conectado";
  - conta suspensa entre o login e o retorno.
- **Domínio:** caminhos do app abertos no `secure.` vão para o app, os caminhos antigos do app vão para o `secure.` e,
  com `AUTH_DOMAIN` vazio, tudo funciona como hoje.
- **Testes atuais:** os de login, cadastro e senha que usam caminhos fixos passam a usar `route()`.
- **Antes de concluir, como sempre:** `php artisan test`, `npx vue-tsc --noEmit`, `npx eslint resources/js` e
  `vendor/bin/pint --test`.

## 9. Estimativa e ordem

| Fase | Trabalho, com testes | Depende de |
|---|---|---|
| 1. `secure.odsign.com.br` e cabeçalhos | 2 a 4 dias | DNS |
| 2. Google | 2 a 3 dias | fase 1 e verificação da marca no Google (em paralelo) |
| 3. Código por SMS | 1 a 2 dias | fase 1 |

As fases 2 e 3 não dependem uma da outra. Começar a verificação da marca no Google junto com a fase 1 evita esperar
por ela no fim.

## 10. Decisões que ficam com você

1. **Cadastro pelo Google:** além de entrar, permitir criar conta pelo Google, com nome e e-mail preenchidos e o
   celular e o código por SMS mantidos? Recomendo que sim: sem isso, quem clica sem ter conta só recebe uma mensagem.
2. **Confirmação no primeiro vínculo** de contas já usadas, pela senha ou pelo código por SMS? Recomendo que sim
   (seção 4.3).
3. **SMS pelo e-mail ou pelo celular?** Recomendo pelo e-mail (seção 5.1).
4. **Superadmin só com senha**, sem recuperar a senha pelo celular, até existir o segundo fator? Recomendo que sim.
5. **Exceção para o logotipo do Google** nas regras de ícones e de cores. As regras do Google para o botão exigem o
   logotipo original.
6. **Custo do SMS do login fora da cota do plano**, pago pela plataforma como os códigos de cadastro e de senha?
   Recomendo que sim.

## 11. Verificação em duas etapas (03/12/2026; app autenticador desde 07/12/2026; também pelo WhatsApp desde 11/12/2026)

- **O que é:** depois da senha, do Google ou da Apple, quem ativou digita o código de 6 dígitos da forma que escolheu,
  ou um dos 8 códigos de recuperação (uso único). Duas formas, uma por pessoa (`users.two_factor_method`):
  - **App autenticador** (TOTP da RFC 6238, SHA-1, 30 s: Google Authenticator, Microsoft Authenticator, 1Password, Authy;
    `App\Services\Auth\Totp`). O código vale no intervalo atual e nos vizinhos (relógio do celular um pouco fora) e
    nunca entra duas vezes (`two_factor_last_step`).
  - **Código pelo WhatsApp** (11/12/2026): 6 dígitos no celular confirmado, pelo `WhatsAppService` com o modelo de
    autenticação da Meta (ação `two_factor_code`, recomendada `odsign_codigo`, fora da cota do plano) e as regras de
    `VerificationCodes` (`WhatsAppCodes`, finalidade `two_factor`: HMAC, 10 min, 5 tentativas, reenvio a cada 60 s e no
    máximo 5 por hora). Só vale o código enviado ao celular confirmado de agora: trocado o número, o código anterior não
    entra.

  5 erros seguidos travam a pessoa por 5 minutos (nas duas formas e nos códigos de recuperação).
- **Decisão de produto (11/12/2026):** o CLAUDE.md não deixava aviso novo pelo celular sem decisão e o código ia só pelo
  app. O dono decidiu o WhatsApp **ao lado** do app (uma forma por vez, não substitui), **também para o Superadmin**, e no
  site e nos apps. O app autenticador continua a forma mais segura (funciona sem sinal e não depende da conta do
  WhatsApp); a tela diz isso ao escolher.
- **Ligado na produção desde 12/12/2026:** o WhatsApp só é oferecido com a funcionalidade `two_factor.whatsapp` (de base, o
  plano não decide; numa instalação nova, nasce desligada) e a ação `two_factor_code` pronta em Superadmin › WhatsApp › Mensagens. Para ligar: associar
  o modelo de autenticação aprovado à ação (ou **Associar automaticamente**) e ligar a funcionalidade em Superadmin ›
  Planos › Funcionalidades. Quem já usa o WhatsApp segue recebendo enquanto a ação estiver pronta, mesmo com a
  funcionalidade desligada depois; sem a ação, entra com um código de recuperação.
- **Sem SMS (07/12/2026):** de 04 a 07/12/2026 a verificação foi só por SMS. Por decisão do dono, voltou ao app
  autenticador: saíram a ação `two_factor_code` do SMS, a finalidade `two_factor` de `SmsCodes` e as rotas de envio. Quem
  usava o SMS não tinha o segredo do app, então a migração `two_factor_authenticator_only` desativou a verificação e a
  pessoa ativou de novo com o QR Code. A coluna `two_factor_method` voltou em 11/12/2026 (`two_factor_whatsapp`), com
  `totp` para quem já usava a verificação.
- **Onde:** Configurações › Segurança (Ativar, Alterar forma, Novos códigos, Desativar). Com o WhatsApp disponível, Ativar
  pergunta a forma; sem ele, vai direto ao QR Code. O app mostra o QR Code e a chave para digitar ou copiar e pede o
  primeiro código; o segredo fica na sessão até esse código e depois cifrado pelo `APP_KEY` em `users.two_factor_secret`.
  O WhatsApp envia o primeiro código ao escolher (com Reenviar) e ativa com ele. Não depende de celular confirmado para o
  app; para o WhatsApp, sim. **Alterar forma** (trocar entre o app e o WhatsApp, ou ler um QR Code novo noutro celular)
  pede antes um código válido da forma em uso ou um de recuperação e mantém os códigos de recuperação. Desativar e gerar
  códigos novos também pedem um código (no WhatsApp, a janela tem **Enviar código**), porque quem entrou pelo Google não
  sabe a senha aleatória. Nada disso vale no "acessar como". Os códigos de recuperação aparecem uma vez só, logo depois de
  gerados; o banco guarda só o HMAC deles.
- **Login no site:** `LoginHandoffs::complete` guarda a entrada conferida na sessão (`TwoFactor::hold`, 10 min) e leva
  a `/login/verificacao`, com o código de recuperação em "Tentar de outra forma". No WhatsApp, abrir a página envia o
  código se ainda não há um valendo (recarregar não gasta outra mensagem; logo depois de outro código já usado, sai sem
  esperar os 60 s, só com o limite por hora) e **Reenviar código** (`POST /login/verificacao/whatsapp`) pede outro. O
  código certo termina por `LoginHandoffs::finish`. O cadastro nunca pede.
- **Apps do celular:** o login (`/api/app/auth/login`, `google`, `apple` e a nova senha) responde `403` com
  `code: two_factor`, o `challenge` (48 caracteres, 10 min, uso único), `expires_in` e `method` (`totp` ou `whatsapp`). No
  WhatsApp, o código já sai com o desafio, que traz `phone` (mascarado), `resend_in` e `send_error` (quando não saiu); o
  Reenviar é `POST /api/app/auth/two-factor/whatsapp {challenge}`. O app manda `POST /api/app/auth/two-factor {challenge,
  code, device}`. Os apps publicados (1.2.0 e 1.3.x) tratam a forma desconhecida como o app autenticador e aceitam o
  código do WhatsApp na mesma tela, porque ele já foi enviado; as versões novas mostram a tela do WhatsApp
  (`docs/modulos/app-login.md`).
- **Código por SMS no login:** quem usa a verificação (qualquer forma) não entra só com o código por SMS
  (`LoginController::smsAllowed`).
- **Entrar com o celular:** quem usa o WhatsApp na verificação entra só com o código do celular, sem o segundo (24/12/2026,
  `docs/modulos/login-telefone.md`).
- **Superadmin:** obrigatória (`SUPERADMIN_TWO_FACTOR=true`, padrão): sem ela, a área do Superadmin leva a Segurança para
  ativar (`TwoFactor::missing`), e ele não desativa (gera códigos novos e altera a forma). Pode usar o app ou o WhatsApp
  (11/12/2026). `false` só numa emergência.
- **Suporte:** quem perdeu o celular e os códigos fala com a equipe; depois de conferir a identidade por fora,
  `php artisan user:two-factor-off email@exemplo` desativa (fica no log de atividades como pelo suporte). Vale também
  para trocar de celular sem o app antigo: desativar e ativar de novo. Com o WhatsApp, o número trocado por um
  administrador perde a confirmação e o código deixa de sair até a pessoa confirmar o número de novo em Meu perfil (entra
  antes com um código de recuperação).
- **Log de atividades:** `two_factor_enabled` (com a forma e, na troca, `switched`), `two_factor_disabled`,
  `two_factor_codes` e `two_factor_recovery_used`.

## 11a. Firebase Authentication (16/12/2026)

Toda forma de entrar migra para o Firebase Authentication, em fases: `docs/integracoes/firebase-auth.md`.
- **Fase 1:** o Firebase guarda uma cópia de cada usuário, com o bcrypt da senha, pelo `FirebaseMirror`.
- **Fase 2:** para quem tem `auth.firebase.web`, a senha do site é conferida no Firebase, e a sessão vale enquanto o
  cookie de sessão do Firebase valer.
  - O cookie (`ods_firebase_session`) é criado pelo `LoginHandoffs::finish`, depois de todas as conferências, inclusive a
    verificação em duas etapas, e é conferido pelo middleware `FirebaseSession`.
  - As formas de entrar, a verificação em duas etapas, os códigos e o "acessar como" continuam os desta página. O que
    muda é quem guarda e corta a sessão.
- **Fase 6 (16/12/2026, `auth.firebase.mfa`):** o app autenticador vira o fator TOTP do Firebase (a ativação pede a
  senha) e o Firebase confere o código na entrada com a senha; o código pelo WhatsApp e os códigos de recuperação
  continuam no ODSign. Sem o SMS na segunda etapa.
- **Fase 5 (site):** a sessão aberta antes da Fase 2 passa ao cookie do Firebase na primeira página aberta, sem pedir a
  senha (`FirebaseSessions::adopt`); o "Manter conectado" do Laravel vira o cookie de 14 dias do Firebase. Se o
  Firebase falha, a sessão segue como estava.

## 12. Depois (fora deste plano)

- **Aviso e sessões:** aviso de novo acesso (no sino e por e-mail) e **Sessões ativas** em Configurações, com a opção
  de encerrar. A tabela `sessions` já guarda o IP e o navegador.
- **Proteção entre contas do Google (RISC):** o Google avisa quando uma conta é invadida ou desativada, e o ODSign
  desvincula e encerra as sessões.
- **Outras formas de vincular e entrar:** vincular o Google pelas Configurações. (Entrar pelo WhatsApp: feito em
  24/12/2026, `docs/modulos/login-telefone.md`.)

## Regras do login (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Login no próprio app (desde 26/11/2026, sem o `secure.`; convite de usuário e "criar senha" desde 17/11/2026: o administrador nunca define a senha de ninguém, o ODSign manda o link assinado `password.create`, 7 dias e uso único, `App\Services\Auth\PasswordLinks`): entrar, cadastro e recuperação de senha em `routes/auth.php`, incluídas por `routes/web.php`; o `/entrar` leva ao `/login`. Toda entrada passa por `App\Services\Auth\LoginHandoffs::complete`, nunca `Auth::login` direto (ele também devolve o login do app do iPhone e o pedido de autorização OAuth guardado). Ida a outro host a partir do Inertia por `Inertia::location` (409); link para outro host com `<a>` ou `UiButton external`, nunca `<Link>`; nunca `SESSION_DOMAIN` compartilhado. Formas de entrar: senha, **celular confirmado** com o código pelo WhatsApp ou SMS (24/12/2026, `login.phone`, `PhoneLogin`, `docs/modulos/login-telefone.md`), **Continuar com o Google** (`GoogleOAuth`/`GoogleLogin`, integração `google`, OAuth com PKCE sem script do Google e sem tokens guardados, vínculo pelo `sub` em `user_identities`, confirmação única em conta já usada, `docs/integracoes/google.md`) e **código por SMS** (ação `login_code`, e-mail primeiro, resposta sempre igual), com as funcionalidades `login.google` e `login.sms` (esta, desligada na produção em 22/12/2026). O Superadmin entra com a senha, o Google ou a Apple (desde 01/12/2026) e o celular confirmado (desde 24/12/2026, com as duas etapas depois), sem o código por SMS pedido pelo e-mail e sem recuperar a senha pelo celular. Verificação em duas etapas (03/12/2026, seção 11): pelo app autenticador ou, desde 11/12/2026, pelo código no WhatsApp (uma forma por vez, funcionalidade `two_factor.whatsapp`), opcional para todos em Configurações › Segurança, obrigatória para o Superadmin (`SUPERADMIN_TWO_FACTOR`), que também pode usar o WhatsApp; o passo do código fica dentro do `LoginHandoffs::complete` (site) e do login dos apps (`code: two_factor`), nunca no cadastro nem no "acessar como". Trocar o e-mail de login ou o celular confirmado (os canais da recuperação) pede a senha atual (`App\Support\RecentPassword`, vale 15 min na sessão) e nunca vale no "acessar como"; o e-mail troca pela janela **Alterar e-mail** de Meu perfil (03/12/2026): novo e-mail e senha atual (pedida sempre), e o endereço novo só vale pelo código de 6 dígitos enviado a ele (`App\Services\Auth\EmailChanges`, `users.pending_email`, 30 min, 5 tentativas e uso único), sem aviso ao e-mail atual. Em Configurações › Usuários (22/12/2026), ninguém troca o próprio e-mail nem o próprio celular (a linha da pessoa leva a Meu perfil; o Superadmin, também em Superadmin › Usuários), e o e-mail de outro usuário só vale depois que a pessoa abre o link enviado a ele e toca em **Confirmar e-mail**, na mesma tela dos links de senha (`email.confirm`, 24 h, uso único; abrir o link não troca nada); o do convite que ninguém aceitou é corrigido na hora. O endereço trocado sem o código nem o link, como pelo Superadmin, deixa de contar como confirmado (`email_verified_at`), como já era com o celular. Os SMS de código vão sem o endereço do app desde 08/12/2026.

Senha mínima 6 (decisão de produto): `Password::defaults()` e `resources/js/lib/validation.ts`.

E-mail digitado (23/12/2026): todo formulário que guarda um e-mail (cadastro, convite, troca do login, e-mail de cobrança, contatos e Superadmin) usa a regra `email:filter`, a mesma do envio: "maria@gmail", sem o fim do domínio, volta na hora com "Informe um e-mail válido.". Entrar e recuperar a senha seguem com `email`, e o endereço já guardado passa como está quando a mudança é outra (bloquear, renomear). O endereço do convite que ninguém aceitou é corrigido na hora; o link anterior leva o e-mail antigo e deixa de valer, então o convite sai de novo para o endereço certo (`PasswordLinks::reinvite`), em Configurações › Usuários e no Superadmin. Bloqueada, a pessoa não recebe, e a lista não diz mais que o convite foi enviado.

Trocar a senha encerra as outras sessões (22/12/2026, `App\Services\Auth\UserSessions`): em Configurações › Segurança, pelo link (esqueci a senha, convite, "Não sabe a senha atual?"), nos apps e no vínculo do Google pelo convite. Saem os outros navegadores, com o "Manter conectado", e os aparelhos dos apps; quem trocou continua onde está (o navegador recebe um cookie novo, com a mesma duração; o aparelho, uma sessão nova do Firebase na própria resposta). Os tokens pessoais da API e os aplicativos conectados continuam valendo. Desde a troca, só a senha nova entra, mesmo com a cópia do Firebase atrasada (`PasswordCheck`). Ninguém troca a senha de outra pessoa no "acessar como". Código novo que grava uma senha chama `end` (todas) ou `endOthers` (menos a de quem trocou).
