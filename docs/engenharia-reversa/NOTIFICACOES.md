# Notificações

Lista de gatilhos extraída de *Preferências de notificação* [observado] (todos ligados por padrão, canal "Email") + histórico/auditoria do envelope. Os e-mails em si não foram abertos (sem acesso à caixa de teste) — conteúdo resumido abaixo é [inferido] a partir do histórico ("Convites enviados", "Cópia para imprimir anexada a mensagem de correio eletrónico") e da [doc].

## Para o remetente
| Gatilho | Implementado na nossa app |
|---|---|
| Envelope concluído (com PDF final + certificado anexos ou link) | ✅ |
| Signatário atribui/delega a outra pessoa | ⏳ (fase 2) |
| Signatário recusa | ✅ |
| Signatário retira consentimento eletrônico | ⏳ |
| Primeira visualização pelo destinatário | ✅ (opcional, padrão ligado) |
| Falha de entrega ao destinatário | ✅ (bounce via log do mailer) |
| Documentos serão removidos (retenção) | ⏳ |
| Comentário publicado | ⏳ |

## Para o destinatário
| Gatilho | Implementado |
|---|---|
| Tenho um envelope para assinar (convite com assunto/mensagem do remetente + botão "Rever documento") | ✅ |
| Envelope concluído (cópia final) | ✅ |
| Sou destinatário apenas com conhecimento (CC) | ✅ |
| Outro signatário recusou | ✅ |
| Remetente anulou (com motivo) | ✅ |
| Remetente corrigiu | ✅ |
| Lembrete (agenda do envelope) | ✅ |
| Aviso de expiração (N dias antes) | ✅ |

## Conteúdo (resumo, nosso texto próprio)
- **Convite**: assunto = assunto do envelope; corpo: "{remetente} enviou um documento para você assinar", mensagem do remetente, mensagem privada (se houver), botão **Revisar documento** → `/assinar/{token}`, aviso para não encaminhar o e-mail.
- **Lembrete**: "Lembrete: {assunto}" + mesmo botão.
- **Concluído**: "Concluído: {assunto}", link para baixar PDF final e certificado.
- **Recusado**: "{nome} recusou {assunto}" + motivo.
- **Anulado**: "{assunto} foi anulado" + motivo.
- **Expira em breve**: "{assunto} expira em {data}".

## Eventos de webhook (saída)
`envelope.sent, envelope.delivered, envelope.completed, envelope.declined, envelope.voided, recipient.sent, recipient.delivered, recipient.signed, recipient.declined` — payload JSON assinado com HMAC-SHA256 no cabeçalho `X-Signature` (equivalente ao Connect da referência [observado: Admin › Connect]).
