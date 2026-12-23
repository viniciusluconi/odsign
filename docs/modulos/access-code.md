# Código de acesso (assinatura avançada) — `access_code`

Funcionalidade da área app (clientes). O remetente define, por destinatário, uma senha combinada por fora do ODSign
(telefone, pessoalmente). Quem abre o link de assinatura precisa informá-la antes de ver o documento, os campos e os
downloads. Reforça o vínculo do signatário (assinatura avançada, Lei 14.063/2020 art. 4º, II) e entra no "Método" do
comprovante ("... com código de acesso").

## Pontos de entrada

| Onde | O quê |
|---|---|
| `Envelopes/Prepare.vue` (tela Preparar, envelopes e modelos) | Coluna **Código de acesso** por destinatário: digitar define/troca, vazio mantém ("•••••• (manter atual)"), **Remover código** envia `null`. Com a funcionalidade desligada só aparece para quem já tem código, bloqueada e com **Remover código**. |
| `PUT /envelopes/{envelope}` → `EnvelopeController::update` | Valida `recipients.*.access_code` (`nullable|string|max:50`). Sem `feature('access_code')` descarta definir/trocar e aceita só remover (`null`). |
| `EnvelopeService::syncRecipients` | Grava `Hash::make(trim(código))`; chave ausente = mantém; vazio/nulo = remove; o mesmo código digitado de novo (ou remover de quem não tem) não muda nada (`sameAccessCode`). Destinatário que já concluiu não é alterado. |
| `EnvelopeService::logCorrection` | Na correção, "código de acesso definido", "trocado" ou "removido" na trilha (só quando muda de fato). |
| `EnvelopeService::duplicateInTransaction` | Cópia, salvar como modelo e usar modelo copiam o **hash** (sem refazer). |
| `GET /assinar/{token}` → `SigningController::show` | `needsCode`: com código pendente não manda documentos, campos nem as imagens da assinatura/rubrica; não marca como visualizado. |
| `POST /assinar/{token}/codigo` → `SigningController::accessCode` | Valida (`required|string|max:50`), bloqueio por destinatário, `SigningService::checkAccessCode` e `unlockAccessCode`. |
| `SigningService::needsAccessCode` / `locked` / `assertCanAct` / `assertUnlocked` | Barreira única usada por tela, `signing.document`, `signing.download`, aceite do termo (`signing.consent` e o aceite da adoção), campos, adoção, conclusão, recusa e envio de código por WhatsApp/SMS. |
| `Signing/Show.vue` | Tela **Código de acesso** (campo **Código**, botão **Validar**). O campo não muda o que a pessoa digita, aqui e em Preparar: sem maiúscula automática, correção nem dicionário do teclado do celular (22/12/2026). |
| `Recipient::methodLabel`, `resources/views/pdf/certificate.blade.php` | "com código de acesso" no método e data/hora de "Código de acesso confirmado" na trilha de aceite. |
| `AuditEvent::ACTION_LABELS` | `access_code_failed` (Falha no código de acesso), `access_code_verified` (Código de acesso confirmado). |
| `Presenter::recipient` | Só `has_access_code` (o hash é `$hidden` no modelo e nunca vai para a tela/API). |
| Catálogo | `FeatureManager::CATALOG`, `PlanCatalogSeeder` (desligado no Starter), `config/plans.php` (comparativo do site). |

## Regras importantes

- O código só existe como hash bcrypt; nunca aparece em tela, JSON, log ou auditoria. Um valor digitado que pareça um
  hash (`$2y$...`) também é transformado em hash (não há atalho para gravar hash pronto pela tela).
- Liberação por sessão do navegador: `session("signing.code.{id}")` guarda uma impressão (SHA-256) do hash vigente.
  Se o remetente trocar o código (correção), a liberação antiga deixa de valer e o novo código é exigido.
- Tentativas: 5 erros por destinatário (independente do IP e do token) bloqueiam por 15 minutos
  (`SigningService::ACCESS_CODE_MAX_ATTEMPTS`/`ACCESS_CODE_DECAY`, `RateLimiter` com chave `signing-access-code:{id}`),
  mensagem "Muitas tentativas incorretas. Tente de novo em N min.". Cada erro vai para a trilha; o acerto limpa o
  contador e registra `access_code_verified`. Soma-se ao limite geral `throttle:signing` (60/min por IP).
- Ordem com os códigos pelo celular: primeiro o código de acesso, depois WhatsApp ou SMS (`SigningController::show`).
- O aceite do termo de uso (que vai para a trilha e o comprovante) só é registrado com o documento liberado: quem tem
  apenas o link não deixa "aceitou o termo" na trilha.
- Redigitar o mesmo código na correção mantém o hash: a liberação de quem já informou o código continua valendo e a
  trilha não registra troca.
- Downloads do signatário depois da conclusão exigem o código de novo em outra sessão.
- Funcionalidade desligada: novos códigos não são aceitos; os já existentes continuam exigidos do signatário (a
  proteção não cai sozinha) e o remetente pode removê-los na tela Preparar.

## Testes

- `tests/Feature/AccessCodeTest.php` (gravação em hash, manter/remover, limite de tamanho, código com cara de hash,
  funcionalidade desligada, barreira completa antes do código, imagens da assinatura, bloqueio por tentativas, troca de
  código na correção, aceite do termo só depois do código, mesmo código redigitado na correção, cópia para modelo).
- `tests/Feature/EnvelopeFlowTest.php::test_access_code_is_required_when_configured`.
- `tests/Feature/S3StorageTest.php::test_signer_download_respects_access_code_and_missing_certificate`.

## Integridade

### Revisão de 28/11/2026 01:58 — status: íntegro

**Achados**

1. (média) `SigningService::consent` não passava pela barreira: `POST /assinar/{token}/consentimento`, e também a
   adoção da assinatura (que registra o aceite antes de conferir o código), gravavam `consent_at` e "aceitou o termo
   de uso" na trilha e no comprovante para quem só tinha o link, sem o código de acesso.
2. (média) Redigitar o mesmo código numa correção gerava um hash novo (sal novo do bcrypt): a liberação de quem já
   tinha informado o código no navegador caía, e a trilha registrava "código de acesso definido" sem mudança.
3. (baixa) "Remover código" de quem não tinha código (ou remover duas vezes) registrava "código de acesso removido"
   na trilha da correção; a troca de um código existente aparecia como "definido".

**Correções**

- `SigningService::assertUnlocked` (parte de `assertCanAct`), chamada também por `consent`.
- `EnvelopeService::syncRecipients` + `sameAccessCode`: mesmo código (ou remoção sem código) não altera o
  destinatário; `logCorrection` distingue "definido", "trocado" e "removido".
- Testes novos em `tests/Feature/AccessCodeTest.php`: `test_consent_is_not_recorded_before_the_code` e
  `test_retyping_the_same_code_in_a_correction_keeps_it`.

**Verificações executadas**: `php artisan test` (850 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`.

**Status**: íntegro.

### Revisão de 11/11/2026 00:13 — status: íntegro

**Achados**

1. (alta) Sem limite de tentativas por destinatário: só o `throttle:signing` de 60/min por IP, o que permitia
   descobrir um código curto por tentativa e erro (e trocando de IP, sem limite algum).
2. (alta) `Signing/Show` enviava `signature_image`/`initials_image` (assinatura já adotada) com o documento ainda
   fechado pelo código.
3. (média) A liberação na sessão era só `true`: trocar o código numa correção não exigia o novo de quem já tinha
   liberado no mesmo navegador.
4. (média) `syncRecipients` gravava sem hash qualquer código digitado começando com `$2y$`; a verificação então
   lançava exceção (erro 500) e o hash não era bcrypt.
5. (média) Com a funcionalidade desligada, um código vindo de modelo/cópia continuava exigido, mas a coluna sumia da
   tela Preparar: o remetente não via nem conseguia remover a exigência.
6. (baixa) Acerto do código não ia para a trilha nem para o comprovante (os códigos por WhatsApp/SMS iam).
7. (baixa) `POST /assinar/{token}/codigo` sem `max`; Preparar sem `maxlength`, sem exibir o erro do servidor no campo,
   campo editável em destinatário que já concluiu e código só de espaços removia o código existente.

**Correções**

- `SigningService`: bloqueio por destinatário (5 erros/15 min), impressão do código na sessão
  (`unlockAccessCode`/`needsAccessCode` com `hash_equals`), `access_code_verified` na trilha, hash inválido tratado
  como incorreto.
- `SigningController::accessCode`: `max:50`, sem código configurado volta para a tela, mensagem de bloqueio;
  `show` só manda as imagens da assinatura com o documento liberado.
- `EnvelopeService::syncRecipients`: sempre `Hash::make(trim(...))`, sem atalho para hash pronto.
- `EnvelopeController::update`: sem a funcionalidade, aceita só a remoção do código.
- `Prepare.vue`: `maxlength=50`, erro `recipients.N.access_code`, bloqueado para quem concluiu, coluna visível
  (bloqueada) para remover código existente sem a funcionalidade, espaços contam como "não digitado".
- `Show.vue`: `maxlength=50` e `autocomplete=off` no campo do código.
- Comprovante (`certificate.blade.php`) e `AuditEvent`: "Código de acesso confirmado".
- Central de ajuda: `codigos-de-verificacao`, `codigo-nao-chegou`, `certificado-de-conclusao`,
  `adicionar-destinatarios`, `funcionalidades-do-plano`; `docs/pendencias.md`.
- Testes novos: `tests/Feature/AccessCodeTest.php` (7 testes).

**Verificações executadas**: `php artisan test` (todos passando), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`,
`npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
