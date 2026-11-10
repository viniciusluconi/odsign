# Fluxos ponta a ponta

Cada passo traz: tela, ação, chamadas de rede (resumidas, IDs mascarados) e evidência. `{E}` = `/api/esign/na4/restapi/v2.1/accounts/{accountId}` (proxy same-origin do REST v2.1).

## F1. Criar e enviar envelope (2 destinatários, ordem sequencial) — executado
| # | Tela / ação | Rede [observado] | Evidência |
|---|---|---|---|
| 1 | Acordos → **Iniciar agora** (cria rascunho imediatamente) | `POST {E}/envelopes/` → 201 `{envelopeId, status:"created"}`; `GET/PUT …/notification` (grava lembretes off, expira 120 d); `GET …/documents?include_tabs…`, `…/recipients`, `contacts`, `users`, `recommendations/envelopes` | rede/04 |
| 2 | Upload PDF (menu Carregar → Computador) | `PUT {E}/envelopes/{id}/documents/1` body `{name, order, documentId, fileExtension, documentBase64}` (base64 em JSON, sem multipart); `GET …/documents/1/templates?include=matching&automatic=true` (sugestão de modelo); `PUT …/documents` (ordem/tipo de acordo) | rede/05 |
| 3 | Destinatário 1 (Nome, E-mail, "É necessário assinar") | `PUT {E}/envelopes/{id}` (assunto/mensagem — autosave ao sair do campo); `GET recommendations/envelopes?email=…` | rede/05 |
| 4 | Seguinte: Adicionar campos | `POST …/recipients` (cria signers); recarrega envelope, documentos, destinatários, bibliotecas de campos | rede/06 |
| 5 | Arrastar **Assinatura**, **Data da assinatura**, **Texto** | Nada é salvo durante o arraste [observado]; propriedades editadas no painel lateral | telas/11, 12 |
| 6 | Voltar, + destinatário 2, ordem 1↔2 (lista reordena) | `POST …/recipients` + `PUT …/recipients` (routingOrder) | rede/07 |
| 7 | Campos do destinatário 2 (seletor de destinatário muda a cor) | ao sair do editor: `POST …/recipients/{recipientId}/tabs` (por destinatário) | rede/07 |
| 8 | **Enviar** | `POST …/recipients/{rid}/tabs` (pendentes) → `PUT {E}/envelopes/{id}` ([doc] body `{status:"sent"}`) → redireciona para Acordos filtrado "Enviado por mim"; nova linha com barra de progresso | rede/08, telas/15 |

## F2. Assinar como destinatário (em sessão autenticada) — executado
| # | Ação | Rede | Evidência |
|---|---|---|---|
| 1 | Linha → **Assinar** | navega para `/sign/app?site=na4…&ti=<token de sessão>&insession=1` (token opaco na URL) | telas/17 |
| 2 | **Iniciar** → guia salta ao 1º campo obrigatório | — | telas/18 |
| 3 | Clicar no campo Assinar → assinatura padrão já adotada é aplicada | `POST /api/esign/na4/Signing/tabs?ti=…` body `{tabs:[{id,status:"Signed",scale:1}],tabsToAdd:[],tabsToRemove:[]}` → devolve tab com `x,y,type:"SignHere",value:"Signed"` (autosave por campo) | rede/09, telas/19 |
| 4 | Alterar → ADICIONAR → modal Adotar (estilo / desenhar / carregar) | `GET Signing/envelope/adoptsignature` (capacidades: canStyleSignature, canDrawSignature, canUploadSignature, mustDrawSignature…) | telas/20–23 |
| 5 | **Concluir** | conclusão do destinatário; redireciona a Acordos; estado "A aguardar por {próximo}" (barra 50 %) | telas/24 |

Fluxo do destinatário externo por e-mail (consentimento ERSD, link do e-mail, código de acesso): **não executado** (sem acesso ao e-mail de teste). O certificado indica "Electronic Record and Signature Disclosure: Not Offered" [observado] — a conta não exige o aviso. Ver `COBERTURA.md`.

## F3. Reenviar — executado
Detalhes (em curso) → **Reenviar** → sem diálogo → toast "Sucesso: … foi reenviado para os destinatários." · `PUT {E}/envelopes/{id}?resend_envelope=true` → `{envelopeId}`. (rede/10)

## F4. Anular — executado
⋮ → **Anular** → diálogo "Anular envelope" (texto de impacto; motivo obrigatório: 2 opções prontas ou "Introduzir outro motivo" até 200 car.) → **Anular** → toast "… foi anulado." e volta para a lista · `PUT {E}/envelopes/{id}` ([doc] `{status:"voided", voidedReason}`); o envelope mostra `voidedReason` e `voidedDateTime`. (telas/26, rede/10)

## F5. Recusar — observado em envelope existente
Envelope com estado `declined`, `declinedDateTime`, histórico "Destinatario Teste recusou". Na assinatura, recusa fica em *Outras ações* [observado]. [doc] destinatário passa a `declined` com `declinedReason`; envelope `declined`; demais destinatários notificados.

## F6. Eliminar e lixeira — executado
⋮ → **Eliminar** → diálogo "Eliminar envelope — Após o período da política de retenção, iremos removê-lo permanentemente." → **Eliminar** → toast · `PUT {E}/folders/recyclebin` body `{envelopeIds:[id]}`. Pasta **Eliminado** (`?view=deleted`, `folder_types=recyclebin`) lista o item; restauração = "Add to folder" (mover). Não há "Desfazer" no toast [observado] — **nossa app adiciona Desfazer** (requisito).

## F7. Pesquisar / filtrar / ordenar / paginar — executado
- Pesquisa: digitar → sugestão → Enter → `?search=contrato` → `GET {E}/envelopes?…&search_text=contrato&search_mode=elasticsearch|sql`.
- Filtros → parâmetros: `from_date/to_date` (Data), `user_filter=sender` (Remetente), `folder_types=` (pasta), `status=` [doc], `order_by=last_modified&order=desc`, `start_position`, `count` (5/10/25/50).
- Lote: seleção mostra *Add to folder N*, *Mais ações para N envelopes* (Transferir propriedade, Exportar CSV, Eliminar).

## F8. Modelos — executado
1. Modelos → **Criar modelo** → `POST {E}/templates/` (rascunho) + `POST …/templates/{id}/lock` `{lockDurationInSeconds:900, lockType:"edit", useScratchPad:true}` (bloqueio de edição de 15 min com `lockToken`).
2. Nome, upload (`PUT …/templates/{id}/documents/1`), Função "Cliente" (`POST …/templates/{id}/recipients`).
3. Guardar e fechar → diálogo Guardar/Rejeitar → `PUT …/templates/{id}` + `DELETE …/templates/{id}/lock?save_changes=true`.
4. **Utilizar** → `POST {E}/envelopes` a partir do modelo → `/send/prepare/{novo}` com "1 modelo aplicado".
5. Fechar rascunho sem enviar → "Pretende guardar o envelope?" (Rejeitar elimina o rascunho / Guardar e fechar).
(rede/12, rede/13)

## F9. Histórico, certificado e documento final — executado
- ⋮ → **Histórico** → `GET {E}/envelopes/{id}/audit_events?locale=pt` (eventos com `eventFields` name/value: logTime, Source api/web, UserName, UserId, Action, Message, EnvelopeStatus, ClientIPAddress…).
- **Transferir** → modal "Transferir ficheiros" (Tudo: 2 ficheiros / Documento / Certificado de conclusão / ☐ Combinar todos os PDF num único ficheiro).
- Pré-visualização autenticada por cookie: `GET /api/send/api/accounts/{a}/envelopes/{e}/documents/{1|certificate}/preview/{nome}.pdf`.
- O PDF final traz o carimbo "Docusign Envelope ID: …" no topo de cada página e a assinatura aplicada como imagem com moldura "Assinado por:" + hash curto.

## F10. Duplicar (Copiar) e Guardar como modelo — observado nos menus
Disponíveis em ⋮ para qualquer estado. [doc] Copiar = novo rascunho com mesmos documentos/destinatários/campos.

## F11. Correção, encaminhar, expiração — parcialmente observado
- **Corrigir**: não exibido neste plano/estado. [doc] `PUT envelopes/{id}` com status `correct` → editar → reenviar.
- **Reencaminhar**: presente no menu de envelope concluído (envia cópia por e-mail).
- **Expiração**: padrão 120 dias, aviso configurável; exibido como "Expira em 09/03/2027" nos detalhes; `notification.expirations {expireEnabled, expireAfter, expireWarn}`.
- **Lembretes**: `notification.reminders {reminderEnabled, reminderDelay, reminderFrequency, maximumReminderCount=3}`.

## Ordem e dependências (resumo)
`criar rascunho` → `upload documento` → `salvar destinatários` → (editor) → `salvar tabs por destinatário` → `status=sent`. Tudo é autosave incremental sobre o rascunho; não há "salvar" explícito exceto *Guardar e fechar*.
