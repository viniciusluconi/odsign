# Cadastro público

O cadastro permite criar uma conta sem convite. A pessoa informa o e-mail, preenche os dados (nome, sobrenome, empresa e senha) e digita o código de seis dígitos enviado ao e-mail. Desde 07/12/2026 não há celular, WhatsApp nem SMS no cadastro; pelo Google ou pela Apple, não há senha nem código. Quando chega por `/contratar/{plano}`, o `CheckoutController::start` preserva a escolha para a contratação posterior. A conta nasce no plano definido em Superadmin › Planos ou, sem escolha válida, no primeiro plano ativo de preço zero por ordem de ID.

## Pontos de entrada e regras

- `routes/auth.php` reúne o GET `/cadastro` e os POSTs de início, dados, confirmação, reenvio e reinício (Usar outro e-mail). `SignupController` atende essas rotas e apresenta `resources/js/Pages/Auth/Signup.vue`. Todos os POSTs usam `throttle:10,1`.
- Superadmin › Configurações gerais › Cadastro público controla a abertura e os links dos Termos de Uso e da Política de Privacidade. Links em branco usam os endereços do site. `SettingsController::signupPreview` apresenta as etapas com dados de exemplo.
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

## Integridade

### 21/11/2026 às 00:54 — íntegro

- As consultas de duplicidade podiam ocorrer simultaneamente. A conclusão agora bloqueia a linha `signup.enabled` dentro da transação antes de conferir e-mail e celular. O desligamento pelo Superadmin também passa por essa linha.
- O reenvio podia disparar SMS depois do desligamento. Agora ele confere a disponibilidade antes do envio. O limite por IP usa o resultado do incremento, e um bloqueio por celular protege a contagem diária e o envio simultâneo ao mesmo destino.
- As rotas de alteração e reinício passaram a usar o mesmo limite dos demais POSTs.
- `SmsIntegrationTest` cobre o reenvio após desligamento, o limite por IP entre números diferentes e a limpeza no limite exato de sete dias. Os testes simulam o provedor com `Http::fake` e bloqueiam requisições externas inesperadas. A colisão de celular é coberta com um usuário já confirmado antes da conclusão do segundo cadastro.
- O filtro `signup` passou com 23 testes e 506 asserções. A suíte PHP completa teve 835 testes aprovados, um ignorado e 13.979 asserções. Pint, vue-tsc, ESLint e build de produção passaram.
