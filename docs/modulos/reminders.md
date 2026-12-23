# Lembretes automáticos — `reminders`

Funcionalidade da área app (clientes). Quem está na vez da ordem de assinatura e ainda não assinou (nem recusou)
recebe o convite de novo, com o texto de lembrete ("Lembrete: …", "Assinar agora"), pela forma de envio dele (e-mail,
WhatsApp ou SMS). O primeiro lembrete sai `reminder_delay_days` depois do último convite da vez e os seguintes a cada
`reminder_frequency_days`, até o teto de `reminder_max` (3) por vez na ordem. Os padrões ficam em Configurações ›
Dados da empresa e cada envelope pode mudar em Preparar › Lembretes e expiração. Está em todos os planos do catálogo
de 23/11/2026 (`docs/estrategia-comercial.md`); fora do plano, o cadeado (`PlanLock`) com o plano mais barato que tem.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `GET/PUT /configuracoes/conta` → `SettingsController::account` / `updateAccount` (`can:account-admin`) | Padrões da conta em `accounts.settings.reminders` (`enabled`, `delay`, `frequency`; padrão ligado, 1 e 2 dias). Validação: `boolean`, inteiros de 1 a 60. |
| `Pages/Settings/Account.vue` | Cartão **Padrões dos envelopes**: **Lembretes automáticos**, **Primeiro após (dias)** e **Repetir a cada (dias)**; sem a funcionalidade, `PlanLock`. |
| `EnvelopeService::createDraft` | Rascunho novo (e modelo) nasce com os padrões da conta (`reminder_enabled`, `reminder_delay_days`, `reminder_frequency_days`). |
| `EnvelopeService::duplicateInTransaction` | Cópia, salvar como modelo e usar modelo copiam as três opções. |
| `GET /envelopes/{envelope}/preparar` → `EnvelopeController::prepare` | `remindersEnabled` (`feature('reminders')`) e `reminderMax` (teto do envelope). |
| `PUT /envelopes/{envelope}` → `EnvelopeController::update` | Valida `reminder_enabled` (`boolean`) e os dias (inteiros de 1 a 60). Na correção, `logEnvelopeCorrection` registra "lembretes automáticos alterados/desligados" na trilha. |
| `Pages/Envelopes/Prepare.vue` | Linha **Lembretes e expiração** com o resumo ("Lembretes a cada N dias" ou "Sem lembretes") e a janela com o interruptor, os dois prazos e os erros do servidor (a janela abre sozinha quando o erro está nela). Sem a funcionalidade, `PlanLock inline`. |
| `envelopes:process-schedules` (de hora em hora, `ProcessEnvelopeSchedules`) | Envia os lembretes: `reminder_enabled`, `feature('reminders', remetente)` e `reminders_sent < reminder_max`; registra `reminder_sent` na trilha por destinatário e grava `reminders_sent`/`last_reminder_at`. |
| `EnvelopeService::activateRoutingOrder` | Vez de outra ordem ou correções enviadas: `reminders_sent` volta a 0. |
| `EnvelopeService::remind` (Lembrar, na página do envelope) | Lembrete manual a uma pessoa; não conta no teto e não depende da funcionalidade. Como no Reenviar, um aviso por pessoa a cada 5 minutos (`RESEND_MINUTES`, 22/12/2026). |
| `Notifier::invitation(reminder: true)` | E-mail e, para WhatsApp/SMS, a ação `signing_reminder` (conta na cota do canal). |
| `Presenter::envelope`, `OpenApiSpec` | As três opções na saída da API v1 (somente leitura); `AccountApiController::FEATURES` informa se a conta tem a funcionalidade. |
| Catálogo | `FeatureManager::CATALOG`, `PlanLocks` ("Os lembretes automáticos fazem…"), `config/plans.php` ("Lembretes automáticos e validade"). |

## Regras importantes

- A funcionalidade vale pelo remetente do envelope na hora do envio (usuário > conta > plano > global). Sem ela, a
  opção do envelope fica guardada e nada sai; com ela de volta (troca de plano), os envelopes em curso passam a lembrar.
- O lembrete conta a partir do **último convite da vez** (`recipients.sent_at`: envio, vez na ordem, correção ou
  reenvio): convite mais novo que o último lembrete espera `reminder_delay_days`; senão vale `reminder_frequency_days`
  desde o último lembrete. Nunca sai um lembrete logo depois de um convite. O lembrete não troca o link do convite
  (22/12/2026, `Recipient::repeatToken`).
- Teto: `reminder_max` (3, sem tela para mudar) **por vez na ordem**. A contagem recomeça quando chega a vez da próxima
  ordem e quando as correções são enviadas; o reenvio só reinicia o relógio, não a contagem.
- **Das 8h às 20h de Brasília** (23/12/2026, `Dates::daytime`): os lembretes automáticos e o aviso "Expira em breve" que cairiam
  fora desse horário saem na primeira execução da manhã, uma vez só, também os que esperavam a vez na fila do WhatsApp por QR Code.
  Conclusão e fim do prazo seguem a qualquer hora, e o Lembrar e o Reenviar, na hora. No dia em que o aviso de prazo sai, às 9h, o
  lembrete das 8h dá lugar a ele.
- O aviso "Expira em breve" sai às 9h de Brasília, tantos dias antes do prazo quanto diz **Avisar antes**, e nunca a quem foi
  convidado nesse dia ou depois, porque o convite já diz a data (23/12/2026).
- O aviso "Expira em breve" vale como lembrete daquele ciclo (`last_reminder_at`), sem segundo e-mail, e não conta no
  teto (`docs/integracoes/mail.md`).
- O lembrete leva o link para compartilhar (`Recipient::repeatToken`, 22/12/2026) e o link do convite continua valendo:
  qualquer mensagem que a pessoa abrir funciona. Só sai um link novo quando o do convite foi revogado (pessoa trocada).
- Um aviso por vez pelo celular (22/12/2026): com o convite ou outro lembrete ainda esperando pelo WhatsApp ou SMS, o
  lembrete não entra na fila, e o que ficou velho ou perdeu o sentido na fila não sai (`QueuedNotices`,
  `docs/integracoes/mail.md`). `reminder_sent` entra na trilha com o e-mail ou, sem e-mail, quando o canal aceita.
- A falha de um envelope vai para o log e não para a rotina: os das outras contas seguem. O lembrete e o aviso são contados
  antes de sair, então uma falha no meio não repete a mensagem a cada hora. Envelope parado entre uma ordem e outra (o
  processo caiu logo depois de uma assinatura) é retomado pela rotina e pelo Reenviar (`EnvelopeService::resumeOrder`,
  22/12/2026).
- Só quem precisa agir (assinar, assinar presencialmente ou visualizar) e está na vez; cópias (CC) nunca recebem.
- Envelopes em correção, anulados, recusados, expirados ou concluídos não recebem lembretes (o comando só olha os
  enviados e visualizados).

## Testes

- `tests/Feature/RemindersTest.php`: teto por vez, a próxima ordem com os próprios lembretes, correções enviadas
  reiniciando o teto, funcionalidade desligada para o remetente (e religada), opção desligada no envelope, cadeado e
  teto em Preparar, validação dos dias em Preparar, padrões da conta (validação, uso no rascunho novo e só
  administradores), horário das 8h às 20h.
- `tests/Feature/MailNotificationTest.php`: uma vez por execução, respeitando a ordem, link válido, prazo inicial
  depois do convite da próxima ordem e do reenvio, aviso de expiração como lembrete do ciclo.
- `tests/Feature/EnvelopeFlowTest.php::test_reminders_and_expiration_command`, `tests/Feature/EnvelopeUxTest.php`
  (Lembrar).

## Integridade

### Revisão de 28/11/2026 03:38 — status: íntegro

**Achados**

1. (média) O teto de lembretes (`reminders_sent` contra `reminder_max`) valia para o envelope inteiro e nunca
   recomeçava: com ordem de assinatura, se a primeira ordem gastasse os 3 lembretes, quem assinava na ordem seguinte
   não recebia nenhum, e depois de enviar as correções também não, embora Preparar mostrasse "Lembretes a cada N dias".
2. (baixa) Em Preparar, os erros do servidor nos prazos de lembretes e expiração não apareciam: os campos da janela
   **Lembretes e expiração** não tinham `:error` e a janela não abria (só o toast, sem o campo destacado).
3. (baixa) O texto da opção em Preparar ("…até assinar ou recusar") prometia lembretes sem fim e não citava o teto.
4. (baixa) Sem testes para a funcionalidade desligada no comando, para o teto, para a validação dos dias e para os
   padrões da conta.

**Correções**

- `EnvelopeService::activateRoutingOrder`: na vez de outra ordem ou no envio das correções, `reminders_sent` volta a 0.
- `EnvelopeController::prepare`: prop `reminderMax`. `Prepare.vue`: texto "Quem está na vez e ainda não assinou recebe
  até N lembretes pela forma de envio.", `:error` nos quatro prazos da janela, que abre sozinha em `focusFirstError`.
- `docs/integracoes/mail.md` e `docs/integracoes/whatsapp.md`
  com a regra do teto por vez.
- Testes novos: `tests/Feature/RemindersTest.php` (8 testes).

**Conferido sem problema**: isolamento (o comando limpa o tenant e só lê envelopes; Configurações exige
`account-admin`; o envelope passa pelo `SetTenant` e por `authorizeManage`), validação no servidor dos dias (1 a 60)
nos dois lugares, funcionalidade conferida pelo remetente no comando, cadeados em Preparar e em Dados da empresa,
cópia das opções em modelos e cópias, trilha (`reminder_sent`, correção), nada de dado sensível no lembrete além do
link pessoal.

**Observação fora do módulo**: os ajustes de funcionalidade criados direto no banco (fora do Superadmin, que chama
`FeatureManager::flush`) só valem quando o cache `features.data` vence (5 min); os testes novos limpam o cache.

**Verificações executadas**: `php artisan test` (881 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`.

**Status**: íntegro.
