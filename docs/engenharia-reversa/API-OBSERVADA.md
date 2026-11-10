# API observada (mascarada)

Base usada pelo cliente web: `https://apps.docusign.com/api/esign/na4/restapi/v2.1/accounts/{accountId}` (proxy same-origin para `https://na4-app.docusign.net/restapi/v2.1`). Exemplos completos e mascarados em `evidencias/rede/*.json`.

## Autenticação [observado]
- Cabeçalho `Authorization: Bearer <JWT RS256>` (escopos `signature`, `user_read`, etc.; expira em ~8 h) + `x-csrf-token` (duplicado em cookie) + cookies de sessão `__Host-@1ds/auth`, `__Secure-@1ds_auth_token`, `ds_a`.
- Correlação: `x-docusign-correlationtoken`, `x-docusign-clienttransactionid`, `traceparent` (W3C).
- Limites devolvidos: `x-ratelimit-limit: 5000/h`, `x-burstlimit-limit: 40`.
- Experiência de assinatura usa token opaco `ti` na query (sessão de destinatário), não o Bearer.
- Pré-visualização de PDF usa só cookie: `/api/send/api/accounts/{a}/envelopes/{e}/documents/{d}/preview/{arquivo}.pdf`.

## Convenções [observado]
- JSON com **todos os escalares como string** (`"recipientId":"65298292"`, `"optional":"false"`).
- Datas ISO-8601 UTC com 7 casas (`2026-11-07T02:26:41.9070000Z`).
- Paginação por `start_position` + `count`; resposta com `resultSetSize`, `startPosition`, `endPosition`, `totalSetSize`, `nextUri`, `previousUri`.
- Upload de documento em **base64 dentro do JSON** (`documentBase64`), sem multipart.
- Erros [doc]: `{ "errorCode": "ENVELOPE_DOES_NOT_EXIST", "message": "…" }` com HTTP 400/401/404.
- Tempo real: **nenhum WebSocket/SSE** observado; atualização por refetch após ações e ao navegar. Autosave por campo/ao sair do campo; tabs salvas em lote ao sair do editor.

## Endpoints

### Envelopes
| Método | Caminho | Parâmetros / body | Resposta (resumo) |
|---|---|---|---|
| GET | `/envelopes` | `from_date, to_date, folder_types (inbox,sentitems,draft,recyclebin), user_filter (sender\|owned_by_me), user_id, search_text, search_mode (sql\|elasticsearch), status`[doc]`, order_by=last_modified, order=desc, start_position, count, include=recipients,folders,delegations, include_purge_information` | `{resultSetSize,totalSetSize,…, envelopes:[{status, envelopeId, emailSubject, createdDateTime, lastModifiedDateTime, sentDateTime, completedDateTime?, voidedDateTime?, voidedReason?, declinedDateTime?, statusChangedDateTime, sender{userName,userId,email}, folders[], recipients{signers[],carbonCopies[],…, recipientCount, currentRoutingOrder}, purgeState, …}]}` |
| POST | `/envelopes/` | rascunho vazio (ou `templateId`) | 201 `{envelopeId, uri, statusDateTime, status:"created"}` |
| GET | `/envelopes/{id}` | `include=recipients,documents,delegations,extensions,powerform,custom_fields,folders,payment_tabs,workflow,tabs` | envelope completo: `emailSubject, emailBlurb, expireEnabled, expireDateTime, expireAfter, allowReassign, enableWetSign, envelopeIdStamping, autoNavigation, envelopeDocuments[{documentId, name, type(content\|summary), order, pages[{sequence,height:792,width:612,dpi:72}]}]` |
| PUT | `/envelopes/{id}` | assunto/mensagem; `{status:"sent"}` envia; `{status:"voided", voidedReason}` anula [doc]; `?resend_envelope=true` reenvia | `{envelopeId}` |
| GET/PUT | `/envelopes/{id}/notification` | `{reminders{reminderEnabled, reminderDelay, reminderFrequency, maximumReminderCount}, expirations{expireEnabled, expireAfter:"120", expireWarn}}` | idem |
| GET | `/envelopes/{id}/documents` | `include_tabs, include_metadata, include_is_edited, include_agreement_type` | lista de documentos |
| PUT | `/envelopes/{id}/documents/{docId}` | `{name, order, documentId, isEdited, fileExtension:"pdf", documentBase64}` | 200 |
| PUT | `/envelopes/{id}/documents` | `{documents:[{documentId, name, order, display:"inline", agreementType}]}` | 200 |
| GET | `/envelopes/{id}/documents/{docId}/pages/{n}/page_image?max_width=380` | — | PNG da página |
| GET | `/envelopes/{id}/documents/certificate` [doc] / `documents/combined` | — | PDF |
| GET | `/envelopes/{id}/recipients` | `include_tabs, include_extended, include_metadata` | `{signers[], carbonCopies[], certifiedDeliveries[], inPersonSigners[], agents[], editors[], intermediaries[], witnesses[], seals[], notaries[], recipientCount}` |
| POST | `/envelopes/{id}/recipients` | `{signers:[{name, email, recipientId, routingOrder, …}]}` | 201 com signers (`status:"created"`, `recipientIdGuid`, `deliveryMethod:"email"`) |
| PUT | `/envelopes/{id}/recipients` | atualização (ordem, nome, e-mail) | `{recipientUpdateResults:[{recipientId}]}` |
| POST | `/envelopes/{id}/recipients/{rid}/tabs` | `{signHereTabs[], dateSignedTabs[], textTabs[], fullNameTabs[]…}` | 201 tabs com `tabId` |
| GET | `/envelopes/{id}/audit_events?locale=pt` | — | `{auditEvents:[{eventFields:[{name:"logTime"\|"Source"\|"UserName"\|"UserId"\|"Action"\|"Message"\|"EnvelopeStatus"\|"ClientIPAddress"\|"Information"…, value}]}]}` |
| GET | `/envelopes/{id}/custom_fields`, `/templates` | — | — |

### Tab (campo) — schema [observado]
```json
{ "tabId":"<id>", "tabType":"signhere", "tabLabel":"Assinatura <id>", "documentId":"1",
  "recipientId":"65298292", "pageNumber":"1", "xPosition":"306", "yPosition":"261",
  "width":"0", "height":"0", "optional":"false", "scaleValue":"1", "source":"Manual",
  "font":"arial", "fontSize":"size9", "fontColor":"black", "bold":"false", "status":"signed" }
```
Coordenadas em **pontos PDF (72 dpi), origem no canto superior esquerdo** da página (612×792 = Letter). Coleções: `signHereTabs, initialHereTabs, dateSignedTabs, fullNameTabs, emailAddressTabs, companyTabs, titleTabs, textTabs, numberTabs, checkboxTabs, listTabs, radioGroupTabs, approveTabs, declineTabs, noteTabs, formulaTabs, signerAttachmentTabs, drawTabs` [doc].

### Pastas e lixeira
| Método | Caminho | Detalhe |
|---|---|---|
| GET | `/folders?user_filter=owned_by_me&include=envelope_folders,template_folders&sub_folder_depth=-1` | `folders:[{name:"Draft"\|"Inbox"\|"Deleted Items"\|"Sent Items", type:"draft"\|"inbox"\|"recyclebin"\|"sentitems"\|"templates", folderId, itemCount, hasSubFolders}]` |
| PUT | `/folders/recyclebin` | `{envelopeIds:[…]}` → move para Eliminado |
| PUT | `/folders/{folderId}` [doc] | mover (restaurar) |

### Modelos
| Método | Caminho | Detalhe |
|---|---|---|
| GET | `/templates` | `user_filter (owned_by_me\|favorited_by_me), order_by (modified\|used), include=recipients,documents,favorite_template_status, count, start_position` |
| POST | `/templates/` | cria rascunho |
| POST / DELETE | `/templates/{id}/lock` | `{lockDurationInSeconds:900, lockType:"edit", useScratchPad:true}` → `{lockToken, lockedUntilDateTime}`; `DELETE …?save_changes=true` |
| PUT | `/templates/{id}`, `/documents/1`, `/notification` | iguais aos de envelope |
| POST | `/templates/{id}/recipients` | papéis (`roleName`) |

### Usuário, conta e auxiliares
`GET /users/{id}/signatures` (`userSignatures[{signatureId, signatureFont:"7_DocuSign", signatureImageUri, initialsImageUri, isDefault, status}]`), `GET /users/{id}/settings`, `/profile`, `/reports/dashboard?from_date&to_date`, `GET /users?status=Active,…`, `GET /contacts?startPosition&count`, `GET /groups`, `GET /settings`, `GET /tab_definitions` (campos personalizados), `GET /billing_charges?include_charges=seats`, `GET /reports`, `/reports/S6`.

### Experiência de assinatura (`/api/esign/na4/Signing/*`, autenticada por `ti`)
| Método | Caminho | Detalhe |
|---|---|---|
| POST | `/Signing/tabs?ti=…` | `{tabs:[{id, status:"Signed", scale}], tabsToAdd:[], tabsToRemove:[]}` → tabs com `x, y, type, signatureType, required, locked, value` |
| GET | `/Signing/envelope/adoptsignature?ti=…` | `{canStyleSignature, canDrawSignature, canUploadSignature, mustDrawSignature, allowCropUploadedSignature, signInEachLocation, resources{…}}` |

### Serviços auxiliares (não replicar)
Optimizely, telemetria, campanhas IPC, recomendações IA, `connected-data` (bibliotecas de campos), `settings-service`, `task-management`, `models-registry` (tipos de acordo), `notification-management`, `reporting-adhoc-queries`.

## Mapeamento para a nossa API
Nossa API (ver `docs/openapi.yaml`) mantém os **mesmos recursos e estados**, mas com convenções próprias: tipos nativos (boolean/number), `snake_case`, paginação `page/per_page`, upload multipart e erros `{message, errors}` padrão Laravel.
