# Entrar com código por SMS — `login.sms`

Funcionalidade da área app (clientes), de base (`FeatureManager::BASE`: faz parte de todo plano; o plano não liga nem
desliga, mas o padrão global e os ajustes de conta e de usuário valem). No login, **Receber código por SMS** usa o
e-mail digitado e manda um código de 6 dígitos ao celular **confirmado** da conta desse e-mail. Com o código certo, a
pessoa entra pelo repasse de uso único ao app (`LoginHandoffs::complete`, método `sms`, "código por SMS" no log de
atividades), como no login com senha. Plano e decisões em `docs/estrategia-login.md` (fase 3); envio e textos em
`docs/integracoes/sms.md` (ação `login_code`).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `Pages/Auth/Login.vue` + `Components/Auth/LoginAlternatives.vue` | Botão **Receber código por SMS** (só com a prop `sms`, que é `SmsService::ready('login_code')`), leva o e-mail e o **Manter conectado** do formulário; erro de validação ou de limite aparece no campo E-mail. |
| `POST /login/sms` → `LoginController::sendSms` (`login.sms`, `throttle:login`) | Valida o e-mail, limite de 10 pedidos por conexão e hora (`SMS_PER_IP_HOUR`, chave `login-sms:{ip}`, para todos), guarda na sessão (`SMS_SESSION`) o e-mail, o "Manter conectado" e a hora, e só envia (`SmsCodes::send('login', ...)`) quando `smsAllowed`. Resposta sempre a mesma (vai à tela do código). |
| `GET /login/codigo` → `LoginController::codeForm` (`login.code`) | Tela `Pages/Auth/LoginCode.vue` só com pedido recente (até `TTL_MINUTES + 5` min); sem ele, volta ao login. O texto não revela se o e-mail existe. |
| `POST /login/codigo` → `LoginController::verifyCode` (`login.code.verify`, `throttle:10,1`) | Confere de novo `smsAllowed` e o código (`VerificationCodes::verify`); erro sempre "Código incorreto ou expirado. Confira o código ou peça um novo."; certo, limpa a sessão do pedido e segue para `LoginHandoffs::complete`. |
| `LoginController::smsAllowed` | Regra única: não é Superadmin, `canSignIn()`, celular preenchido e confirmado, `feature('login.sms', $user)` e ação pronta. Usada também por `SettingsController` (cartão Formas de entrar). |
| `App\Services\Sms\SmsCodes` (finalidade `login`, ação `login_code`) | Código só como HMAC, 10 min, 5 tentativas, reenvio a cada 60 s, 5 por hora por pessoa; SMS termina com `@host #código` do endereço do login (`SmsCodes::origin`), mascarado no histórico; fora da cota do plano. |
| `LoginEntryController::back` (`/entrar/retorno`, no app) | Troca o repasse pela sessão do app, conferindo de novo `canSignIn()`. |
| `routes/secure.php` | As rotas ficam no endereço do login (`AUTH_DOMAIN`) ou, sem ele, no app (entrada direta, `LoginMethodsTest`). |

## Regras importantes

- **Não revela quem tem conta**: e-mail inexistente, sem celular, celular não confirmado, Superadmin, usuário
  bloqueado, conta suspensa e funcionalidade desligada recebem a mesma tela e o mesmo erro ao digitar; nada é enviado.
- **Superadmin nunca** entra por código (só e-mail e senha).
- **"Manter conectado"**: o escolhido no login vale até a entrada. O reenvio da tela do código manda só o e-mail; o
  servidor mantém a escolha do pedido em andamento para o mesmo e-mail (sem pedido anterior, o padrão é ligado).
- **Reenvio**: o código novo invalida o anterior só depois de aceito pelo provedor; falhas (intervalo, limite, envio)
  ficam no histórico do Superadmin e a tela segue igual. O limite por conexão aparece no campo do código.
- **Vencimento**: o pedido guardado na sessão vale 15 min (`TTL_MINUTES + 5`); depois disso, a tela volta ao login e
  o código não entra.
- O app do iPhone (`AppLogins`) também aceita a entrada por código (sem Google e sem cadastro).

## Testes

- `tests/Feature/SmsLoginTest.php`: envio ao celular confirmado e entrada pelo repasse (com a linha do domínio e o
  código mascarado no histórico); resposta igual para e-mail desconhecido, sem celular, não confirmado e Superadmin;
  funcionalidade desligada (usuário e conta), bloqueado e conta suspensa; reenvio que mantém o "Manter conectado" e
  invalida o código anterior; tela do código sem pedido e com o pedido vencido; limite por conexão; Superadmin sem
  recuperação pelo SMS; linha do domínio só quando cabe.
- `tests/Feature/LoginMethodsTest.php`: sem `AUTH_DOMAIN`, o código entra direto no app.

## Integridade

### Revisão de 16/11/2026 19:39 — status: íntegro

**Achados**

1. (média) O reenvio da tela do código (`LoginCode.vue`) mandava só o e-mail e o servidor tomava o "Manter conectado"
   como ligado (`boolean('remember', true)`): quem desmarcou a opção, por exemplo num computador compartilhado, e pediu
   outro código entrava com a sessão lembrada.
2. (baixa) O erro do reenvio (limite de pedidos por conexão) voltava em `errors.email`, que a tela do código não
   mostra: o botão parecia não fazer nada.
3. (baixa) Faltavam testes de funcionalidade desligada (usuário e conta), usuário bloqueado, conta suspensa, reenvio e
   vencimento do pedido, previstos em `docs/estrategia-login.md` (5.2).
4. (observação, fora do módulo) A confirmação única do Google numa conta já usada (`GoogleController::smsAvailable`)
   oferece o código `login_code` sem olhar `login.sms`; ela exige o Google antes e o Superadmin não chega a ela. Fica
   como está (módulo `login.google`), registrada aqui.

**Correções**

- `LoginController::sendSms`: sem `remember` no pedido, vale o "Manter conectado" do pedido em andamento para o mesmo
  e-mail (`smsPending`); com ele, o valor enviado.
- `LoginCode.vue`: o reenvio limpa os erros e mostra o erro do limite no campo do código.
- Testes novos em `tests/Feature/SmsLoginTest.php`: `test_nothing_is_sent_with_the_feature_off_or_to_who_cannot_sign_in`,
  `test_the_resend_keeps_the_keep_signed_in_choice_and_only_the_last_code_works` e
  `test_the_code_screen_needs_a_recent_request`.
- `docs/integracoes/sms.md`: o reenvio mantém o "Manter conectado".

**Verificações executadas**: `php artisan test` (716 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
