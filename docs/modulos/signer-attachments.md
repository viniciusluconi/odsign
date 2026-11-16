# Documentos pedidos a quem assina — `signer_attachments`

Funcionalidade da área app (clientes), ligada por padrão (Superadmin › Planos liga e desliga por plano). Em Preparar, o
remetente pede a cada signatário documentos para enviar antes de assinar (RG ou CNH, comprovante de residência,
contrato social...). Quem assina envia PDF, JPG ou PNG pela página de assinatura; os arquivos ficam cifrados no disco de
documentos, só o remetente e os administradores da conta os abrem (nunca no "acessar como"), cada abertura vai para o
histórico do envelope e a trilha de assinaturas lista o nome e o SHA-256 de cada um em "Documentos enviados pelos
participantes", sem o conteúdo.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `Envelopes/Prepare.vue` (Preparar, envelopes e modelos) | Em **Mais opções** de quem assina: **Pedir documentos** / **Alterar documentos pedidos** abre a janela com as **Sugestões** (`SignerAttachments::SUGGESTIONS`), **Outro documento**, **Obrigatório** e **Adicionar instrução** (até 10). Sem a funcionalidade, só aparece para quem já tem pedidos (vindos de modelo ou cópia), com nome, instrução e obrigatório bloqueados e a lixeira. `payload` sempre manda `attachment_requests` (também vazio) de cada destinatário. |
| `PUT /envelopes/{envelope}` → `EnvelopeController::update` | Valida `recipients.*.attachment_requests` (até 10; `name` 80, `help` 200, `required`, `id` 20). Sem `feature('signer_attachments')`, aceita só manter (como estavam gravados) ou tirar os pedidos existentes de cada destinatário: pedido novo, sem id ou mudado não entra. |
| `POST /api/v1/envelopes` → `Api\EnvelopeApiController::store` | `recipients[i][attachment_requests][j][name|help|required]`, só com a funcionalidade; contrato em `OpenApiSpec` (`AttachmentRequest`, `AttachmentRequestInput`). |
| `EnvelopeService::syncRecipients` | `SignerAttachments::normalize` (nome obrigatório, ids estáveis de 8 caracteres); quem não assina fica sem pedidos. Destinatário reiniciado na correção perde todos os arquivos; pedidos tirados ou **renomeados** perdem os arquivos deles (mesmo id e mesmo nome, sem diferenciar maiúsculas, mantêm); quem sai do envelope leva os arquivos. Arquivo no disco só sai depois do commit (`forget`). |
| `EnvelopeService::logCorrection` | Na correção, "documentos pedidos: A, B (opcional)" no histórico quando a lista, um nome ou o obrigatório muda. |
| `EnvelopeService::duplicateInTransaction` | Cópia, salvar como modelo, usar modelo e envio em massa copiam os pedidos; os arquivos enviados, nunca. |
| `GET /assinar/{token}` → `SigningController::show` | `attachments`: pedidos com os arquivos já enviados (nome, tamanho, tipo, SHA-256, nunca o conteúdo), só com `state = sign` e o documento liberado. |
| `POST /assinar/{token}/documentos-pedidos` → `SigningController::attachmentStore` | `throttle:30,1`; arquivo até 10 MB (`RecipientAttachment::MAX_KB`), tipo pelo conteúdo (`MIMES`); `assertCanAct` e o aceite do termo antes de guardar; `SignerAttachments::store`. |
| `DELETE /assinar/{token}/documentos-pedidos/{attachment}` → `attachmentDestroy` | Só os arquivos do próprio destinatário (404 para os de outro), só antes de assinar (`assertCanAct`). |
| `SignerAttachments` (`app/Services`) | `normalize`, `requests`, `state`, `missing`, `store` (limite de 5 por pedido sob trava da linha do destinatário; EXIF retirado de JPEG/PNG por `ImageMetadata::strip`; PDF precisa começar com `%PDF-`; cifrado com `Crypt`; `attachment_uploaded` no histórico), `delete` (`attachment_removed`), `read`, `forget`, `fileName`. |
| `SigningService::finish` | Recusa assinar com obrigatório sem arquivo (`attachments`: "Envie o documento pedido: …"), antes da rubrica e da forma de autenticação. |
| `Signing/Show.vue` + `Components/Signing/SignerRequests.vue` | Aviso no topo (**Enviar agora** / **Ver ou trocar**), frase da barra, termo de uso com os documentos; ao assinar, a janela abre com os obrigatórios faltando e **Continuar** segue para a assinatura; erro `attachments` do servidor recarrega a lista e reabre a janela. |
| `GET /envelopes/{envelope}/documentos-enviados/{attachment}` → `EnvelopeController::attachment` | `authorizeManage` (remetente ou administrador), 403 no "acessar como", 404 para arquivo de outro envelope (e o envelope de outra conta nem resolve, pelo tenant); lê antes de registrar `attachment_viewed`; `?baixar=1` baixa; nome em UTF-8 no `filename*` com reserva em ASCII (`HeaderUtils::makeDisposition`), `no-store`, `nosniff`. |
| `EnvelopeController::show` / `Envelopes/Show.vue` | Linha **Documentos pedidos** do destinatário (para quem vê o envelope) e **Ver os arquivos enviados** (só quem gerencia, fora do "acessar como"), janela com **Abrir** e **Baixar**. |
| `Notifier` (convite) | "Documentos pedidos" nos detalhes do convite por e-mail. |
| `Support\Trail::attachmentsLine`, `resources/views/pdf/certificate.blade.php` | Linha "Documentos" de cada pessoa e a seção "Documentos enviados pelos participantes" (nome, data, SHA-256). |
| Dados | `recipients.attachment_requests` (JSON `[{id, name, help, required}]`), tabela `recipient_attachments` (migração `2026_11_15_120000_add_sign_as_initials_attachments_and_batches`). |
| Catálogo | `FeatureManager::CATALOG`, `config/site.php` (Incluído em todos os planos e comparativo), central de ajuda `envelopes/documentos-pedidos`, `assinar/enviar-documentos-pedidos`, `envelopes/adicionar-destinatarios`, `envelopes/reenviar-corrigir-anular`. |

## Regras importantes

- Só quem assina recebe pedidos (`Recipient::signs()`); cópia e visualização ficam sem.
- Até 10 pedidos por pessoa, até 5 arquivos por pedido, até 10 MB cada, PDF/JPG/PNG pelo conteúdo (não pela extensão).
- Nada é guardado antes do aceite do termo de uso, que avisa que os documentos ficam com o remetente.
- Obrigatório sem arquivo impede a assinatura no servidor, não só na tela.
- Arquivos só valem para a mesma pessoa e o mesmo pedido: destinatário reiniciado, retirado ou pedido tirado/renomeado
  na correção apagam os arquivos (registro e disco).
- Abrir ou baixar: só remetente e administradores, nunca no "acessar como"; cada abertura no histórico. Os arquivos não
  vão para as outras partes; a trilha só lista nome e SHA-256.
- Funcionalidade desligada: os pedidos já existentes continuam valendo para quem assina (a exigência não cai sozinha);
  o remetente pode mantê-los ou tirá-los em Preparar, mas não pedir novos nem mudá-los; a API ignora `attachment_requests`.

## Testes

- `tests/Feature/SignatureRolesAndAttachmentsTest.php`:
  - `test_requested_documents_are_sent_before_signing_without_photo_metadata_and_only_managers_open_them` (aceite,
    pedido inexistente, tipo recusado, EXIF retirado, retirar e reenviar, obrigatório antes de assinar, trilha, só quem
    gerencia abre);
  - `test_requested_documents_stay_with_their_envelope_signer_and_account` (limite de 5, pedido de outra pessoa, retirar
    arquivo de outro destinatário, nada muda depois de assinar, `Content-Disposition` em UTF-8, arquivo de outro envelope,
    "acessar como" na tela e no download, outra conta);
  - `test_correction_drops_files_of_renamed_or_removed_requests_and_logs_the_change`;
  - `test_without_the_feature_prepare_keeps_or_removes_requests_but_never_adds_one`;
  - `test_image_metadata_strip_keeps_only_the_orientation_and_drops_png_text`.

## Integridade

### Revisão de 16/11/2026 13:42 — status: íntegro

**Achados**

1. (média) Sem a funcionalidade, o servidor aceitava pedidos novos: `EnvelopeController::update` não conferia
   `feature('signer_attachments')` (a tela escondia o botão e a API já conferia), então um `PUT` montado à mão pedia
   documentos num plano que não os inclui.
2. (média) Com a funcionalidade desligada, tirar o último documento pedido (vindo de modelo ou cópia) não era gravado:
   Preparar só mandava `attachment_requests` com a lista não vazia, e a chave ausente mantém o que estava.
3. (média) Na correção, renomear um pedido (mesmo id) mantinha os arquivos já enviados: o arquivo do "RG" passava a
   valer pelo "Comprovante de residência", inclusive na trilha.
4. (baixa) O histórico da correção comparava só os nomes: tornar um documento obrigatório ou opcional não ficava
   registrado.
5. (baixa) O limite de 5 arquivos por pedido era conferido fora de trava: dois envios simultâneos passavam juntos.
6. (baixa) O download do remetente mandava o nome do arquivo (com acentos, vindo de quem assina) cru no
   `Content-Disposition`, sem `filename*` em UTF-8.
7. (baixa) Sem a funcionalidade, a janela de Preparar oferecia sugestões, **Outro documento** e edição que o servidor
   não pode aceitar.
8. (baixa) Testes sem cobertura de: limite de arquivos, arquivo de outro destinatário, ações depois de assinar,
   arquivo de outro envelope, outra conta, "acessar como", correção e funcionalidade desligada.

**Correções**

- `EnvelopeController::update`: sem a funcionalidade, cada destinatário fica só com os pedidos já gravados cujos ids
  vieram no pedido (como estavam); pedido novo, inventado ou mudado é descartado (mesma regra do código de acesso).
- `Prepare.vue`: `attachment_requests` sempre no `payload`; sem a funcionalidade, aviso na janela, sem sugestões nem
  **Outro documento** e com nome, instrução e obrigatório bloqueados (a lixeira continua).
- `EnvelopeService::syncRecipients`: arquivos de pedido renomeado saem junto com os de pedido tirado;
  `logCorrection` registra "(opcional)" nos nomes.
- `SignerAttachments::store`: contagem e gravação numa transação com `lockForUpdate` na linha do destinatário; se o
  registro falhar, o arquivo cifrado é apagado do disco.
- `EnvelopeController::attachment`: `HeaderUtils::makeDisposition` com nome UTF-8 e reserva ASCII (o padrão do Chat do
  Superadmin).
- Central de ajuda: `envelopes/documentos-pedidos` (funcionalidade fora do plano e pedido renomeado) e
  `envelopes/reenviar-corrigir-anular`; `docs/pendencias.md`.
- Testes novos em `tests/Feature/SignatureRolesAndAttachmentsTest.php` (3).

**Fora do módulo (só registrado)**: `ImageMetadata::strip` devolve a foto como veio quando o JPEG/PNG não segue o
formato (segmento com tamanho errado), e nesse caso o EXIF fica; é usado também por outros módulos e só afeta arquivos
malformados.

**Verificações executadas**: `php artisan test` (675 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`.

**Status**: íntegro.
