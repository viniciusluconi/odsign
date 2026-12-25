# Entrar com o celular — `login.phone`

Decisão do dono de 24/12/2026: quem tem o celular **confirmado** entra com ele no lugar do e-mail, **sem senha**, com o código
pelo WhatsApp (padrão) ou por SMS. Funcionalidade de base (`FeatureManager::BASE`), que nasce **desligada**. No site
desde 24/12/2026 e nos apps a partir do iPhone 1.7.0 e do Android 1.6.0 (`app-login.md`), com as mesmas regras e os mesmos limites.

## Tela de entrada

- **Continuar com o Google** fica acima do campo, à vista desde a abertura, e não sai do lugar (`AuthLayout` com `still`). A
  Apple continua só no app do iPhone.
- Um campo só, **E-mail ou número de telefone**. O que tem só números e a pontuação deles é telefone e ganha a máscara; na
  primeira letra, a máscara sai e o texto fica como foi digitado (`resources/js/lib/loginId.ts`). Outro país começa com "+".
- **E-mail reconhecido:** a senha desliza por baixo (`UiCollapse` com `eager`: o campo já existe fechado, para o gerenciador de
  senhas), sem tirar o foco. O login por e-mail e senha é o mesmo de antes.
- **Telefone:** a senha não aparece, e **Continuar** leva ao código.
- Com a funcionalidade desligada, sem canal pronto ou no login antigo aberto pelo app do Android, o campo aceita só o e-mail.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `POST /login/telefone` → `LoginController::sendPhone` (`login.phone`, `throttle:login`) | Valida o número (`Phone`), conta os limites, guarda na sessão o número, o canal e o "Manter conectado" e leva ao código. O envio (`PhoneLogin::send`) sai **depois da resposta**. Sem `phone`, vale o do pedido em andamento (reenviar e trocar o canal). |
| `GET /login/codigo` → `codeForm` | A mesma tela do código por SMS (`LoginCode.vue`), com o número mascarado, a contagem do reenvio e o outro canal (**Receber por SMS** ou **Receber pelo WhatsApp**). |
| `POST /login/codigo` → `verifyCode` | `PhoneLogin::verify` e `LoginHandoffs::complete` (com `secondFactor` para quem usa o WhatsApp nas duas etapas): a mesma sessão, o mesmo destino e o mesmo OAuth da senha. Atividades: "código pelo WhatsApp" ou "código por SMS". |
| `App\Services\Auth\PhoneLogin` | Quem pode entrar, o envio e a conferência. Códigos de `WhatsAppCodes` e `SmsCodes` (finalidade `login`, ação `login_code` nos dois canais), sem tabela nova. |
| `POST /api/app/auth/phone/code` e `/verify` → `Mobile\AuthController` | O mesmo nos apps, sem sessão: o app manda o número nos dois pedidos, e a entrada termina em `DeviceSessions::open`. Por SMS, pela SMS Mais, com a Comtele de reserva (`docs/integracoes/sms.md`). |
| Configurações › Segurança | O celular na lista **Como você entra**, quando vale para a pessoa. |

## Regras

- **Nunca revela quem tem conta.** Número sem conta, não confirmado, de pessoa bloqueada, de conta suspensa ou sem a
  funcionalidade: a mesma tela, o mesmo erro ("Código incorreto ou expirado...") e nada enviado. Por isso a tela não avisa que o
  WhatsApp falhou: o outro canal fica sempre à vista. A espera também não diz: a resposta leva o `Content-Length` (com o `php -S`
  da produção, sem ele o navegador esperaria o envio terminar), e o código recusado leva pelo menos 0,7 s (`Timebox`).
- **O mesmo número confirmado em mais de uma conta** não entra em nenhuma, também quando uma delas está bloqueada.
- **Duas etapas pelo WhatsApp:** o código de entrar já vale pelas duas (decisão do dono, 24/12/2026), pelo WhatsApp ou por SMS: a
  segunda seria outro código no mesmo celular. Vale para todos, o Superadmin inclusive (`PhoneLogin::coversSecondStep`, e a
  sessão leva a declaração `ods_2fa`). Com a senha, o Google ou a Apple, a segunda etapa continua. Quem entra assim tem só o
  celular como prova: o app autenticador é a forma mais segura para o Superadmin.
- **Duas etapas pelo app autenticador:** o Superadmin digita o código do app depois do código do celular; as demais pessoas não
  entram pelo celular, como no código por SMS.
- **Superadmin sem as duas etapas ativas** entra antes com a senha, para ativar.
- **Número de fora do Brasil:** só pelo WhatsApp, com ou sem conta: a tela não oferece o SMS, e o pedido por SMS sai pelo WhatsApp
  (`PhoneLogin::channel`, 25/12/2026).
- **Convite no Início:** quem ainda não confirmou o celular e passaria a entrar com ele é convidado a confirmar, até tocar em **Agora
  não** (`PhoneLogin::promises`, `cadastro-publico.md`, 25/12/2026).
- **Só o último código vale**, de qualquer canal, e só no celular que o recebeu. Se o segundo envio falha, o anterior continua
  valendo.
- **Limites:** 10 min (5 no SMS), 5 tentativas, 60 s para reenviar e 5 por hora por canal (`VerificationCodes`; no
  SMS, também os do `PhoneOtpService`, `docs/integracoes/sms.md`); 8 por hora por número, somando os canais (`PER_PHONE_HOUR`); 10 por hora por conexão, somados aos do código por SMS (`PER_CONNECTION_HOUR`). Os dois
  últimos contam igual com e sem conta e somam o site e os apps.
- Celular antigo gravado sem o nono dígito é encontrado; um telefone fixo nunca vira celular.
- Fora da cota do plano. `login.sms` (**Receber código por SMS**, pelo e-mail) é outra funcionalidade e segue como estava.

## Ligar na produção

1. Associar o modelo `odsign_codigo` à ação **Código para entrar** em Superadmin › WhatsApp e ligá-la; com o QR Code, conferir o
   texto comum dela. Conferir a mesma ação em Superadmin › SMS.
2. Ligar **Entrar com o celular** em Superadmin › Planos › Funcionalidades. Ligada só para uma pessoa, o campo já muda para
   todos, mas só ela recebe o código: use só para um teste curto.
3. Atualizar o artigo de login da central de ajuda (`docs/site-e-ajuda.md`).

## Testes

`tests/Feature/PhoneLoginTest.php` e, com o SMS, `PhoneOtpTest.php` (site e apps), `tests/Browser/entrada.spec.ts` e os pedidos "entrar com o celular" de
`docker/waf/teste.py`.
