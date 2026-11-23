# Cadastro público

O cadastro permite criar uma conta sem convite. A pessoa informa o e-mail, preenche os dados e confirma um celular brasileiro por SMS. Quando chega por `/contratar/{plano}`, o `CheckoutController::start` preserva a escolha para a contratação posterior. A conta nasce no plano definido em Superadmin › Planos ou, sem escolha válida, no primeiro plano ativo de preço zero por ordem de ID.

## Pontos de entrada e regras

- `routes/secure.php` reúne o GET `/cadastro` e os POSTs de início, dados, confirmação, reenvio, alteração e reinício. `SignupController` atende essas rotas e apresenta `resources/js/Pages/Auth/Signup.vue`. Todos os POSTs usam `throttle:10,1`.
- Superadmin › Configurações gerais › Cadastro público controla a abertura e os links dos Termos de Uso e da Política de Privacidade. Links em branco usam os endereços do site. `SettingsController::signupPreview` apresenta as etapas com dados de exemplo.
- `SignupService::available` exige cadastro ligado, plano disponível e ação de SMS pronta. O início valida o campo oculto contra robôs. Para um e-mail existente, a tela oferece login e recuperação usando o endereço informado.
- A sessão identifica o registro em `signups`. O fluxo expira após 24 horas. A senha segue `Password::defaults()` (mínimo de seis caracteres) e fica em hash. No cadastro pelo Google, a sessão do provedor vale por 30 minutos e o celular também exige confirmação.
- `SmsCodes` envia pela ação `signup_verification` de `SmsService::sendNow`. `VerificationCodes` guarda o HMAC do código de seis dígitos, válido por dez minutos e de uso único. São cinco tentativas por código, com intervalo de 60 segundos entre envios e até cinco códigos por cadastro por hora. O cadastro limita ainda a seis pedidos por IP por hora e seis mensagens por celular em 24 horas.
- Após o código correto, `SignupService::complete` confere novamente o cadastro ligado, o e-mail e o celular confirmado. A transação cria a conta e seu administrador e marca o cadastro como concluído. `LoginHandoffs::complete` encaminha a pessoa ao app.
- `signup:prune` remove registros com `completed_at` vazio e mais de sete dias desde a criação. Registros concluídos são preservados.

## Integridade

### 21/11/2026 às 00:54 — íntegro

- As consultas de duplicidade podiam ocorrer simultaneamente. A conclusão agora bloqueia a linha `signup.enabled` dentro da transação antes de conferir e-mail e celular. O desligamento pelo Superadmin também passa por essa linha.
- O reenvio podia disparar SMS depois do desligamento. Agora ele confere a disponibilidade antes do envio. O limite por IP usa o resultado do incremento, e um bloqueio por celular protege a contagem diária e o envio simultâneo ao mesmo destino.
- As rotas de alteração e reinício passaram a usar o mesmo limite dos demais POSTs.
- `SmsIntegrationTest` cobre o reenvio após desligamento, o limite por IP entre números diferentes e a limpeza no limite exato de sete dias. Os testes simulam o provedor com `Http::fake` e bloqueiam requisições externas inesperadas. A colisão de celular é coberta com um usuário já confirmado antes da conclusão do segundo cadastro.
- O filtro `signup` passou com 23 testes e 506 asserções. A suíte PHP completa teve 835 testes aprovados, um ignorado e 13.979 asserções. Pint, vue-tsc, ESLint e build de produção passaram.
