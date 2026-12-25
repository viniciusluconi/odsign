# Cadastro público

O cadastro permite criar uma conta sem convite. A pessoa informa o e-mail, preenche os dados (nome, sobrenome, empresa e senha) e digita o código de seis dígitos enviado ao e-mail. Desde 07/12/2026 não há celular, WhatsApp nem SMS no cadastro; pelo Google ou pela Apple, não há senha nem código. Quando chega por `/contratar/{plano}`, o `CheckoutController::start` preserva a escolha para a contratação posterior. A conta nasce no plano definido em Superadmin › Planos ou, sem escolha válida, no primeiro plano ativo de preço zero por ordem de ID.

## Pontos de entrada e regras

- `routes/auth.php` reúne o GET `/cadastro` e os POSTs de início (também o de Corrigir e-mail), dados, confirmação, reenvio e reinício (Usar outro e-mail). `SignupController` atende essas rotas e apresenta `resources/js/Pages/Auth/Signup.vue`. Todos os POSTs usam `throttle:10,1`.
- Superadmin › Configurações gerais › Cadastro público controla a abertura e os links dos Termos de Uso e da Política de Privacidade. Links em branco usam os endereços do site. **Pré-visualizar o cadastro** (`SettingsController::signupPreview`) abre as telas com dados de exemplo, do e-mail ao Início e à confirmação do celular; os botões levam de uma tela à outra, e nada é enviado nem gravado.
- `SignupService::available` exige cadastro ligado e plano disponível. O início valida o campo oculto contra robôs. Para um e-mail existente, a tela oferece login e recuperação usando o endereço informado.
- A sessão identifica o registro em `signups`. O fluxo expira após 24 horas. A senha segue `Password::defaults()` (mínimo de seis caracteres) e fica em hash. No cadastro pelo Google, a sessão do provedor vale por 30 minutos: dentro dela, a conta nasce ao enviar os dados, com o e-mail já confirmado pelo provedor e uma senha aleatória; vencida, a tela pede a senha e o código por e-mail, sem vincular o Google. Nos apps, o mesmo vale para o Google e a Apple (`app-login.md`).
- `SignupService::sendCode` envia por `EmailCodes` (finalidade `signup`) e `Notifier::signupCode`, sem o nome digitado no e-mail, que pode ser de outra pessoa. `VerificationCodes` guarda o HMAC do código de seis dígitos, válido por dez minutos e de uso único. São cinco tentativas por código, com intervalo de 60 segundos entre envios e até cinco códigos por cadastro por hora. O cadastro limita ainda a dez códigos por IP por hora e seis por e-mail em 24 horas, mesmo com cadastros novos para o mesmo endereço.
- Após o código correto, `SignupService::complete` confere novamente o cadastro ligado e o e-mail. A transação cria a conta e seu administrador, com `email_verified_at` e sem celular, guarda o aceite em `accounts.settings.signup` (a versão dos Termos, da Política e do Acordo, `LegalInfo::VERSION`, em `terms`, com a data e o IP; 22/12/2026) e marca o cadastro como concluído. `LoginHandoffs::complete` encaminha a pessoa ao app.
- `signup:prune` remove registros com `completed_at` vazio e mais de sete dias desde a criação. O registro concluído fica sem a senha, o IP e o navegador, que já estão no usuário e na conta, e sai quando o usuário é excluído (22/12/2026). Os códigos por e-mail saem com mais de 30 dias. A coluna `phone` de `signups` ficou só com os dados antigos.

## O que muda sem o celular (07/12/2026)

- Entrar com o código por SMS e recuperar a senha pelo celular dependem de confirmar o celular em Meu perfil. A verificação em duas etapas pelo app autenticador não (07/12/2026); a pelo WhatsApp (11/12/2026) usa o celular confirmado.
- Um mesmo celular deixou de barrar um segundo cadastro gratuito; o e-mail continua único.
- A verificação em duas etapas (`docs/estrategia-login.md`) vale em toda entrada, inclusive pelo Google e pela Apple.
- Testes: `PublicSignupTest`, `GoogleLoginTest` e `MobileAppNativeAuthTest`.

## Um código só: o celular é opcional (25/12/2026)

Decisão do dono: a pessoa confirma o e-mail e já usa o app. Antes, quem se cadastrava digitava dois códigos, o do e-mail e o do celular, e o segundo travava o primeiro acesso. São três telas e um código, no lugar de cinco telas e dois códigos.

- **O e-mail continua confirmado:** é o login, recebe o documento assinado e identifica quem envia. Pelo Google e pela Apple ele já chega confirmado, sem código.
- **Convite no Início** (`HomeController::phoneInvite`, `PhoneInvite.vue`): diz o que a pessoa ganha, entrar sem senha e recuperar a conta. Aparece só para quem passa a entrar com o celular (`PhoneLogin::promises`): sem celular confirmado, com um canal pronto e `login.phone` ligada; não aparece para quem usa o app autenticador nas duas etapas nem no "acessar como". Some ao confirmar ou no **Agora não**, guardado por pessoa (`users.phone_invite_dismissed_at`), e não volta. Nenhuma mensagem lembra a pessoa dele.
- **Confirmar o celular** (`PhoneVerificationController`, `VerifyPhone.vue`): um botão para cada canal, sem escolher antes, com o WhatsApp na frente, também na troca de número. Pelo convite, termina no Início e tem **Agora não**; por Meu perfil (`?voltar=perfil`), volta para lá.
- **Número de fora do Brasil:** só pelo WhatsApp, porque nenhum provedor de SMS envia para lá. **Receber por SMS** some da tela, e o servidor usa o WhatsApp mesmo que o pedido diga SMS; sem o WhatsApp, a tela diz por quê. Vale também para entrar com o celular, no site e nos apps, e para a reserva por SMS do QR Code (`SmsService::reaches`).
- **Exigir de novo:** Superadmin › WhatsApp › Mensagens (**Confirmação obrigatória para usar o app**) ou SMS › Mensagens (**Exigir antes de liberar o app**). As duas nascem desligadas, e a migração de 25/12/2026 as desligou na produção. Ligada uma delas, o `EnsurePhoneVerified` volta a pedir o celular antes do app, no site, nos apps e no OAuth.
- **Etapa do código do e-mail:** no computador, um botão abre a caixa de entrada dos serviços conhecidos (`OpenInbox.vue`), e no Gmail já procura pelo nosso e-mail, também no spam. **Corrigir e-mail**, ao lado do endereço (`/cadastro?corrigir=1`), pede só o endereço: os dados já preenchidos seguem, e o código sai na hora (`SignupService::correctEmail`). Os limites por e-mail e por conexão continuam valendo.
- **Limites:** os de códigos por e-mail e por conexão e os do plano continuam valendo. Se um dia for preciso, a alternativa é pedir o celular só antes do primeiro envio, e não no primeiro acesso.
- Testes: `PhoneInviteTest`, `PublicSignupTest`, `PhoneLoginTest`, `tests/Browser/inicio.spec.ts` e `entrada.spec.ts`.

## Integridade

### 21/11/2026 às 00:54 — íntegro

- As consultas de duplicidade podiam ocorrer simultaneamente. A conclusão agora bloqueia a linha `signup.enabled` dentro da transação antes de conferir e-mail e celular. O desligamento pelo Superadmin também passa por essa linha.
- O reenvio podia disparar SMS depois do desligamento. Agora ele confere a disponibilidade antes do envio. O limite por IP usa o resultado do incremento, e um bloqueio por celular protege a contagem diária e o envio simultâneo ao mesmo destino.
- As rotas de alteração e reinício passaram a usar o mesmo limite dos demais POSTs.
- `SmsIntegrationTest` cobre o reenvio após desligamento, o limite por IP entre números diferentes e a limpeza no limite exato de sete dias. Os testes simulam o provedor com `Http::fake` e bloqueiam requisições externas inesperadas. A colisão de celular é coberta com um usuário já confirmado antes da conclusão do segundo cadastro.
- O filtro `signup` passou com 23 testes e 506 asserções. A suíte PHP completa teve 835 testes aprovados, um ignorado e 13.979 asserções. Pint, vue-tsc, ESLint e build de produção passaram.
