# Modelo de dados

Derivado dos payloads observados [observado] e da documentação pública [doc]; adaptado para a nossa implementação (multi-tenant por `account_id`). Campos marcados (próprio) não existem na referência.

```mermaid
erDiagram
  accounts ||--o{ users : tem
  accounts ||--o{ envelopes : tem
  accounts ||--o{ templates : tem
  accounts ||--o{ contacts : tem
  accounts ||--o{ folders : tem
  plans ||--o{ accounts : plano
  accounts ||--o{ subscriptions : assina
  subscriptions ||--o{ payments : gera
  users ||--o{ envelopes : envia
  users ||--o{ user_signatures : adota
  envelopes ||--o{ documents : contem
  envelopes ||--o{ recipients : contem
  envelopes ||--o{ audit_events : registra
  envelopes }o--o| folders : em
  recipients ||--o{ fields : recebe
  documents ||--o{ fields : posiciona
  templates ||--o{ template_documents : contem
  templates ||--o{ template_roles : define
  template_roles ||--o{ template_fields : recebe
  accounts ||--o{ webhooks : configura
  webhooks ||--o{ webhook_deliveries : entrega
```

## Entidades do app

### envelopes
| Campo | Tipo | Origem |
|---|---|---|
| id (uuid) | uuid | `envelopeId` [observado] |
| account_id, sender_id | fk | `sender.userId` |
| subject (≤100) | string | `emailSubject` (padrão "Conclua com …: {arquivo}") |
| message (≤10 000) | text | `emailBlurb` |
| status | enum | `created, sent, delivered, completed, declined, voided` (+ `correct`) [observado/doc] |
| signing_order_enabled | bool | checkbox "Definir a ordem de assinatura" |
| current_routing_order | int | `recipients.currentRoutingOrder` |
| reminder_enabled, reminder_delay_days, reminder_frequency_days, reminder_max | | `notification.reminders` (máx. 3) |
| expire_enabled, expire_after_days (120), expire_warn_days, expires_at | | `notification.expirations`, `expireDateTime` |
| allow_reassign, allow_comments | bool | opções avançadas |
| envelope_id_stamping | bool | "EnvelopeId Stamping: Enabled" |
| category | string? | "Categoria" (tipo de acordo) |
| sent_at, delivered_at, completed_at, voided_at, declined_at, status_changed_at | ts | `*DateTime` |
| void_reason (≤200) | string? | `voidedReason` |
| template_id | fk? | modelo aplicado |
| folder_id | fk? | pasta do usuário |
| final_document_path, certificate_path, final_sha256 | string (próprio) | documento selado |
| deleted_at | ts | lixeira (`recyclebin`) |

### documents
`id, envelope_id, order, name, original_path, pdf_path, mime, size, pages (int), page_sizes (json [{w:612,h:792}]), sha256_original`.

### recipients
| Campo | Observação |
|---|---|
| id, envelope_id | |
| type | `signer, in_person_signer, cc, viewer (certified delivery)` — papéis "É necessário assinar", "Signatário presente", "Recebe uma cópia", "É necessário ver" [observado] |
| name, email | obrigatórios |
| routing_order | 1..n |
| status | `created, sent, delivered, signed, completed, declined` [doc]; UI: "É necessário assinar", "Assinado", "Recusado" |
| access_code (hash) | "Adicionar código de acesso" |
| private_message | "Adicionar mensagem privada" |
| color_index | cor do destinatário no editor (próprio, observado visualmente) |
| token (hash), token_expires_at | link seguro (próprio) |
| sent_at, delivered_at, signed_at, declined_at, decline_reason | |
| signed_ip, signed_user_agent, signature_type (`style\|draw\|upload`), signature_image_path | certificado: "Signature Adoption: Pre-selected Style", "Using IP Address" |
| consent_at | aceite do termo (próprio; Lei 14.063) |

### fields (tabs)
`id, envelope_id, document_id, recipient_id, type, page, x, y, width, height (pontos PDF, origem sup. esq.), required (bool), read_only, label (data label), default_value, value, options (json: lista/radio), validation (none|email|number|letters|date|custom regex), max_length (4000), font, font_size, font_color, bold, italic, underline, conditional (json), filled_at`.

Tipos [observado na paleta]: `signature, initials, date_signed, name, email, company, title, text, number, checkbox, dropdown, radio, approve, decline, stamp, note, formula, attachment, drawing`.

### audit_events
`id, envelope_id, recipient_id?, user_id?, action (created|sent|opened|viewed|signed|completed|declined|voided|resent|deleted|restored|downloaded|corrected|reminder_sent|expired), description (frase), source (web|api|email), ip, user_agent, created_at (UTC, ms), document_sha256?, meta (json)`.
Equivalente às colunas do Histórico: Hora · Utilizador (+ origem e IP) · Ação · Atividade · Estado.

### templates / template_documents / template_roles / template_fields
Espelham envelope/documento/destinatário/campo; destinatário vira **papel** (`role_name` obrigatório, nome/e-mail opcionais). `favorite` por usuário, `last_used_at`, `use_count`.

### folders
`id, account_id, user_id, name, parent_id` (pastas personalizadas). As pastas de sistema (Rascunhos, Em curso, Concluído, Eliminado, Caixa de entrada, Enviados) são **filtros**, não registros.

### contacts
`id, account_id, user_id, name, email, company, type (pessoal|partilhado)`.

### user_signatures
`id, user_id, full_name, initials, type (style|draw|upload), font, signature_path, initials_path, is_default, adopted_at`.

### webhooks / webhook_deliveries
`url, events (json), secret (cifrado), active` / `event, payload, status_code, attempts, delivered_at, error`.

## Entidades do Superadmin
Ver `docs/superadmin.md`: `accounts, users (is_superadmin, role, status), plans, subscriptions, payments, features, feature_overrides, integrations, activity_log, settings`.

## Regras de integridade
- Toda tabela de negócio tem `account_id` + global scope; superadmin ignora o escopo explicitamente.
- `envelopes`, `templates`, `contacts`, `folders`, `accounts`, `users`, `plans` usam soft delete.
- Envelope enviado é imutável (documentos/campos) — alterações só via "corrigir" (volta a `correct`).
