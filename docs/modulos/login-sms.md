# Entrar com código por SMS — `login.sms`

> Este é o código pedido com o **e-mail**. Entrar com o **celular** no lugar do e-mail é outra funcionalidade:
> [`login-telefone.md`](login-telefone.md).

> **Desde 25/12/2026**, o código vale 5 minutos, e sai pela SMS Mais, com a Comtele de reserva
> (`docs/integracoes/sms.md`); as regras daqui continuam.

> **Desligada na produção** em 22/12/2026 e, depois de algumas horas ligada, de novo em 25/12/2026 (padrão global em Superadmin › Planos › Funcionalidades). O código continua no app e
> este documento vale para quando ela for ligada.

Funcionalidade da área app (clientes), de base (`FeatureManager::BASE`: faz parte de todo plano; o plano não liga nem
desliga, mas o padrão global e os ajustes de conta e de usuário valem). No login, **Receber código por SMS** usa o
e-mail digitado e manda um código de 6 dígitos ao celular **confirmado** da conta desse e-mail. Com o código certo, a
pessoa entra no app (`LoginHandoffs::complete`, método `sms`, "código por SMS" no log de
atividades), como no login com senha. Plano e decisões em `docs/estrategia-login.md` (fase 3); envio e textos em
`docs/integracoes/sms.md` (ação `login_code`).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `Pages/Auth/Login.vue` + `Components/Auth/LoginAlternatives.vue` | Botão **Receber código por SMS** (só com a prop `sms`, que é `LoginController::smsOffered`: ação `login_code` pronta e `login.sms` ligada no padrão global ou em alguma conta ou usuário, como o `GoogleLogin::offered`), leva o e-mail e o **Manter conectado** do formulário; erro de validação ou de limite aparece no campo E-mail. |
| `POST /login/sms` → `LoginController::sendSms` (`login.sms`, `throttle:login`) | Valida o e-mail, limite de 10 pedidos por conexão e hora (`SMS_PER_IP_HOUR`, chave `login-sms:{ip}`, para todos), guarda na sessão (`SMS_SESSION`) o e-mail, o "Manter conectado" e a hora, e só envia (`SmsCodes::send('login', ...)`) quando `smsAllowed`. Resposta sempre a mesma (vai à tela do código). |
| `GET /login/codigo` → `LoginController::codeForm` (`login.code`) | Tela `Pages/Auth/LoginCode.vue` só com pedido recente (até `TTL_MINUTES + 5` min); sem ele, volta ao login. O texto não revela se o e-mail existe. |
| `POST /login/codigo` → `LoginController::verifyCode` (`login.code.verify`, `throttle:10,1`) | Confere de novo `smsAllowed`, o código (`VerificationCodes::verify`) e se o celular atual da pessoa é o que recebeu o código; erro sempre "Código incorreto ou expirado. Confira o código ou peça um novo."; certo, limpa a sessão do pedido e segue para `LoginHandoffs::complete`. |
| `LoginController::smsAllowed` | Regra única: não é Superadmin, `canSignIn()`, celular preenchido e confirmado, `feature('login.sms', $user)` e ação pronta. Usada também por `SettingsController` (cartão Formas de entrar). |
| `App\Services\Sms\SmsCodes` (finalidade `login`, ação `login_code`) | Código só como HMAC, 10 min, 5 tentativas, reenvio a cada 60 s, 5 por hora por pessoa; SMS sem o endereço do app (08/12/2026), com o código mascarado no histórico; fora da cota do plano. |
| `routes/auth.php` | As rotas do login, no app. |

## Regras importantes

- **Não revela quem tem conta**: e-mail inexistente, sem celular, celular não confirmado, Superadmin, usuário
  bloqueado, conta suspensa e funcionalidade desligada recebem a mesma tela e o mesmo erro ao digitar; nada é enviado.
- **Superadmin nunca** entra por código (só e-mail e senha, Google ou Apple).
- **"Manter conectado"**: o escolhido no login vale até a entrada. O reenvio da tela do código manda só o e-mail; o
  servidor mantém a escolha do pedido em andamento para o mesmo e-mail (sem pedido anterior, o padrão é ligado).
- **Reenvio**: o código novo invalida o anterior só depois de aceito pelo provedor; falhas (intervalo, limite, envio)
  ficam no histórico do Superadmin e a tela segue igual. O limite por conexão aparece no campo do código.
- **Vencimento**: o pedido guardado na sessão vale 15 min (`TTL_MINUTES + 5`); depois disso, a tela volta ao login e
  o código não entra.
- **Celular trocado**: o código só entra no celular que o recebeu. Se outro número for confirmado depois do envio (chip
  perdido, troca em Meu perfil), o código mandado ao número antigo dá o mesmo erro de código incorreto.
- **Botão no login**: com `login.sms` desligada no padrão global e nenhuma conta ou usuário liberado, o botão não
  aparece (ninguém receberia o código); com um ajuste ligado, aparece para todos e só quem pode recebe.
- O app do iPhone (`AppLogins`) também aceita a entrada por código (sem Google e sem cadastro).

## Testes

- `tests/Feature/SmsLoginTest.php`: envio ao celular confirmado e entrada no app (sem a linha do domínio, com o
  código mascarado no histórico); resposta igual para e-mail desconhecido, sem celular, não confirmado e Superadmin;
  funcionalidade desligada (usuário e conta), bloqueado e conta suspensa; reenvio que mantém o "Manter conectado" e
  invalida o código anterior; tela do código sem pedido e com o pedido vencido; limite por conexão; Superadmin sem
  recuperação pelo SMS; nenhum SMS com a linha do domínio (08/12/2026); botão com o padrão global desligado e os ajustes
  (`test_with_the_global_default_off_the_button_follows_the_overrides`); código enviado ao celular anterior
  (`test_a_code_sent_to_the_previous_phone_does_not_sign_in`).
- `tests/Feature/LoginMethodsTest.php`: o código entra direto no app.

## Integridade

### Revisão de 28/11/2026 02:46 — status: íntegro

**Achados**

1. (média) O código de entrada ficava preso só ao usuário, não ao celular para onde foi: trocado e confirmado outro
   celular depois do envio (chip perdido ou roubado, troca em Meu perfil ou pelo administrador), o código mandado ao
   número antigo ainda entrava por até 10 minutos.
2. (baixa) O botão **Receber código por SMS** aparecia sempre que a ação `login_code` estava pronta, mesmo com
   `login.sms` desligada no padrão global e sem nenhuma conta ou usuário liberado: quem clicava ia à tela do código e
   nunca recebia nada. O Continuar com o Google já seguia os ajustes (`GoogleLogin::offered`).
3. (observação, fora do módulo) A confirmação única do Google (`GoogleController::confirmCode`, `login-google.md`) e a
   recuperação de senha pelo celular (`PasswordController::verifyCode`) usam códigos que também não conferem o celular
   que os recebeu. Ficam como estão nesta revisão (outros módulos) e registradas aqui; a correção é a mesma
   comparação de `$row->phone` com o celular atual. A conferência não pode ir para `VerificationCodes::verify`, porque
   a confirmação de um celular novo (finalidade `phone`) usa justamente um número diferente do gravado.
4. (observação) O envio do SMS é feito na hora (`SmsService::sendNow`), como na recuperação de senha, porque a pessoa
   espera o código na tela; a diferença de tempo entre um e-mail com e sem celular confirmado é a mesma da recuperação
   de senha e segue aceita.

**Correções**

- `LoginController::verifyCode`: depois do código certo, confere se o celular gravado no código é o celular atual da
  pessoa; se não for, o mesmo erro "Código incorreto ou expirado".
- `LoginController::smsOffered` (novo) e prop `sms` do login: ação pronta e `login.sms` ligada no padrão global ou em
  alguma conta ou usuário.
- Testes novos em `tests/Feature/SmsLoginTest.php`: `test_with_the_global_default_off_the_button_follows_the_overrides`
  e `test_a_code_sent_to_the_previous_phone_does_not_sign_in`.
- `docs/integracoes/sms.md`: o código vale só no celular que o recebeu e o botão segue a funcionalidade.

**Verificações executadas**: `php artisan test` (860 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`.

**Status**: íntegro.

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
