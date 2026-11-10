# Estados e regras de negócio

## Máquina de estados do envelope
```mermaid
stateDiagram-v2
  [*] --> created: Iniciar agora / Utilizar modelo
  created --> sent: Enviar (≥1 documento, ≥1 destinatário, signatários com ≥1 campo de assinatura*)
  created --> [*]: Rejeitar rascunho (exclui)
  sent --> delivered: 1º destinatário abre
  sent --> voided: Anular (motivo obrigatório)
  delivered --> voided: Anular
  sent --> correct: Corrigir [doc]
  correct --> sent: Reenviar correção
  delivered --> declined: destinatário recusa
  sent --> declined
  delivered --> completed: último destinatário da última ordem conclui
  sent --> expired: passou expire_at (120 dias padrão)
  completed --> [*]
```
\* Regra [inferido]: a referência permite enviar signatário sem campo (ela adiciona campo livre). **Nossa app exige ≥1 campo de assinatura por signatário** (mais simples e evita envelope inválido).

Rótulos de UI [observado]: `completed`→"Concluído" (ícone verde), `voided`→"Anulado", `declined`→"Recusado" (ícone vermelho), `sent/delivered`→barra de progresso + "A aguardar por {nome}" ou "É necessário assinar" (quando o usuário é o próximo), `created`→"Rascunho", `correct`→"A corrigir".

Datas registradas em cada transição: `createdDateTime, sentDateTime/initialSentDateTime, deliveredDateTime, completedDateTime, voidedDateTime, declinedDateTime, statusChangedDateTime, lastModifiedDateTime` [observado].

## Máquina de estados do destinatário
```mermaid
stateDiagram-v2
  [*] --> created
  created --> sent: chega a vez dele (routing order)
  sent --> delivered: abriu o link
  delivered --> signed: concluiu (signer)
  delivered --> declined: recusou
  signed --> completed: envelope concluído
  sent --> autoresponded: e-mail rejeitado [doc]
```
CC ("Recebe uma cópia") passa a `completed` ao receber a cópia final; viewer ("É necessário ver") conclui ao visualizar.

## Roteamento
- **Ordem de assinatura** ativa: destinatários com mesmo `routing_order` recebem em paralelo; ordem seguinte só é liberada quando todos da atual concluem. `currentRoutingOrder` avança [observado: 1 → 2 após o 1º assinar].
- Sem ordem: todos com ordem 1 (paralelo).
- A lista de destinatários se reordena automaticamente ao mudar a ordem [observado].
- Destinatário que é o próprio usuário logado pode assinar "em sessão" sem e-mail [observado].

## Papéis de destinatário [observado]
| UI | Tipo | Pode |
|---|---|---|
| É necessário assinar | signer | preencher campos, adotar assinatura, concluir, recusar, atribuir a outra pessoa (se permitido), terminar mais tarde |
| Signatário presente | in_person_signer | assinatura presencial conduzida pelo anfitrião |
| Recebe uma cópia | cc | recebe e-mail com cópia final; sem ação |
| É necessário ver | certified_delivery | precisa abrir/visualizar para concluir |

## Campos (tabs)
- Padrão **Obrigatório = ligado** (toggle "Necessário" na barra flutuante) [observado].
- Propriedades (texto) [observado]: Só de leitura, Obrigatório, Texto predefinido, Limite de caracteres (4000), Etiqueta de dados, Descrição (tooltip), Lógica condicional ("Criar regra"), Formatação (fonte 10 opções, tamanho 7–72, cor 10, negrito/itálico/sublinhado, largura fixa, ocultar com asteriscos), Validação (Nenhum, SSN, E-mail, Números, Letras, Data, ZIP+4, ZIP, Personalizar), Posição (pixels esquerda/topo), Colaboração.
- Assinatura: escala, opcional; Data da assinatura: preenchida automaticamente na conclusão; Nome completo: preenchido com o nome do destinatário (somente leitura) [observado: "Remetente Teste" já preenchido].
- Navegação na assinatura: "Iniciar" → próximo obrigatório em branco; "Concluir" só habilita quando todos os obrigatórios estão preenchidos ("Pronto para terminar?") [observado].

## Lembretes e expiração
- Padrão da conta: lembretes **desligados**, `maximumReminderCount=3`; expiração **ligada, 120 dias**, aviso 0 dias [observado].
- Admin define padrões (dias antes do 1º lembrete, intervalo, limite, dias para expirar, dias de aviso) e se o remetente pode sobrescrever [observado].
- Expirado: destinatários não podem mais ver/assinar ("Os destinatários não poderão ver ou assinar um envelope após este expirar") [observado].

## Reenviar, corrigir, anular, eliminar
- **Reenviar**: só para em curso; reenvia ao(s) destinatário(s) atual(is); sem confirmação [observado].
- **Anular**: só em curso; motivo obrigatório ≤200 car.; quem já assinou é notificado com o motivo; quem não assinou perde acesso [observado].
- **Eliminar**: qualquer estado; vai para "Eliminado"; remoção definitiva após a política de retenção [observado]. Em curso, a referência [doc] anula antes de eliminar — **nossa app**: eliminar envelope em curso exige anular antes (botão Eliminar oculto em `sent/delivered`).
- **Copiar**: cria novo rascunho com o mesmo conteúdo.

## Documento final e certificado [observado]
- Cada página recebe carimbo "Envelope ID: {UUID}" no topo (envelopeIdStamping).
- Assinatura renderizada como imagem com moldura "Assinado por:" + identificador curto (hash) abaixo.
- **Certificado de conclusão** (PDF separado, combinável): Envelope Id, Status, Assunto, nº páginas/assinaturas/iniciais, originador (nome, e-mail, IP), fuso horário; *Record Tracking* (status, titular, local); *Signer Events* (nome, e-mail, nível de segurança, imagem da assinatura, tipo de adoção, IP, Sent/Viewed/Signed); seções vazias para presencial, editor, agente, intermediário, entrega certificada, cópia, testemunha, notário; *Envelope Summary Events* (Envelope Sent — Hashed/Encrypted; Certified Delivered, Signing Complete, Completed — Security Checked).
- Trilha de auditoria por evento com origem (`api`/`web`), IP e timestamp.

## Regras próprias (Brasil — Lei 14.063/2020 e MP 2.200-2/2001)
- Assinatura eletrônica **simples**: identificação por e-mail + link com token aleatório (≥ 32 bytes) com expiração; registro de IP, user-agent, data/hora (UTC + fuso), e-mail.
- **Avançada** (art. 4º, II): vínculo inequívoco ao signatário e detecção de alteração → código de acesso opcional por destinatário, hash **SHA-256** do PDF original e do final no certificado e na auditoria, termo de consentimento aceito antes de assinar.
- O certificado lista o hash SHA-256 e um link/QR de verificação (`/verificar/{hash}`).

## Permissões de usuários da conta [observado]
Perfis padrão: **DS Admin** (tudo), **DS Sender** (enviar/gerir os próprios), **DS Viewer** (ver). Nossa app: `admin`, `sender`, `viewer`.

## Política de senha (decisão de produto)
Mínimo 6 caracteres, qualquer caractere, sem outras regras — decisão de produto registrada; mitigada por limite de tentativas e hash bcrypt.
