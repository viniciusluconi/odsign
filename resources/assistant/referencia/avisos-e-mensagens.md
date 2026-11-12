# Avisos por e-mail, WhatsApp e SMS

## Para que serve

O ODSign avisa automaticamente as pessoas envolvidas em cada etapa do documento: quem assina, quem só visualiza, quem recebe cópia e o remetente. Também envia códigos de verificação e algumas mensagens sobre a conta e o plano.

- Não há uma tela para disparar esses avisos. Eles saem sozinhos conforme o documento avança.
- O que muda o canal é a **forma de envio** escolhida para cada destinatário: e-mail, WhatsApp ou SMS.
- Por WhatsApp e SMS vai **só o essencial**, porque cada mensagem tem custo e ocupa o celular da pessoa. Os demais avisos vão só por e-mail.

## Quem recebe o quê

| Aviso | E-mail | WhatsApp / SMS |
|---|---|---|
| Convite para assinar ou visualizar | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Convite reenviado ou corrigido | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Lembrete automático (até 3) | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Documento expira em breve | Sim | Vai como lembrete, com o novo link |
| Documento concluído (participantes e cópias) | Sim | Só para quem **não tem e-mail** |
| Recusa | Sim | Não |
| Anulação | Sim | Não |
| Avisos ao remetente (visualização, conclusão, recusa) | Sim | Não |
| Código para assinar | Conforme a autenticação escolhida | Conforme a autenticação escolhida |

**Importante:** quem informou o celular apenas para receber o código, mas tem o e-mail como forma de envio, **não** recebe convite nem lembrete no celular.

## E-mails para quem assina ou visualiza

### Convite
- **Assunto:** o assunto do documento.
- **Título:** "[Remetente] enviou um documento para você assinar" ou "… para você visualizar".
- **Botão:** **Revisar e assinar**. Para quem só visualiza, o botão é **Revisar documento**.
- **Texto:** informa que a pessoa revisa e assina sem precisar criar uma conta.
- **Mensagens, quando houver:**
  - **Mensagem do remetente**: mensagem geral do envelope.
  - **Mensagem para você**: mensagem particular para aquele destinatário.
- **Detalhes:**
  - **Documento**
  - **Status** (**Aguardando sua assinatura** ou **Aguardando sua visualização**)
  - **Disponível até**, se o envelope tiver prazo
  - **ID do documento**

### Correção
- **Assunto:** começa com "Corrigido: ".
- **Título:** "[Remetente] corrigiu um documento para você…".
- **Texto:** "O remetente corrigiu o documento. Revise a versão atualizada pelo botão abaixo."

### Lembrete
- **Assunto:** começa com "Lembrete: ".
- **Título:** "Um documento aguarda sua assinatura" (ou "sua visualização").
- **Botão:** **Assinar agora**. Para quem só visualiza, **Revisar documento**.

### Expira em breve
- **Assunto:** começa com "Expira em breve: ".
- **Texto:** "O prazo termina em [data]. Depois disso, o link deixa de funcionar."
- **Detalhes:** traz a linha **Expira em**.
- **Atenção:** esse aviso **troca o link pessoal**. Vale sempre o link da mensagem mais recente.

### Concluído
- **Assunto:** começa com "Concluído: ".
- **Título:** "O documento foi concluído".
- **Botão:** **Ver documento concluído**, para baixar o documento assinado e o certificado de conclusão.
- **Detalhes:** traz a linha **Concluído em**.

### Cópia
- **Assunto:** começa com "Cópia: ".
- **Título:** "Você recebeu uma cópia".
- **Quando chega:** só depois que todos assinaram.
- **Botão:** **Ver documento concluído**.

### Recusa (para os demais destinatários)
- **Assunto:** "[Nome] recusou: [assunto]".
- **Texto:** "Com a recusa, o documento foi encerrado e não pode mais ser assinado."
- **Motivo da recusa:** aparece no e-mail. Se a pessoa não informou, aparece "Não informado".
- **Sem botão.** O e-mail de quem recusou não é mostrado aos demais destinatários.

### Anulação
- **Assunto:** começa com "Anulado: ".
- **Texto:** "Não é mais preciso assinar." e "O link de assinatura não está mais disponível."
- **Motivo da anulação:** aparece no e-mail, ou "Não informado".

### Aviso de segurança
Os e-mails com link pessoal trazem o aviso: "Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas."

## E-mails para o remetente

- **Visualização**
  - Assunto "[Nome] visualizou: [assunto]", enviado quando o destinatário abre o documento **pela primeira vez**.
  - Botão **Ver detalhes**.
  - Se o próprio remetente também for destinatário e abrir o documento, ele não recebe esse aviso sobre si mesmo.
- **Conclusão**
  - Título "Seu documento foi concluído".
  - Botão **Ver documento concluído**.
- **Recusa**
  - Mostra o nome e o e-mail de quem recusou, o **Motivo da recusa** e **Recusado em**.
  - Botão **Ver detalhes**.

Se a mesma pessoa aparecer com o mesmo e-mail (mesmo com diferença de maiúsculas ou espaços), o sistema evita enviar o mesmo aviso duas vezes.

## WhatsApp e SMS para destinatários

### O que é enviado
- **Convite com link pessoal**
  - Também é enviado no reenvio e na correção.
  - O novo link **substitui o anterior**.
- **Lembrete de assinatura**
  - Inclui os lembretes automáticos do envelope (até 3) e o aviso de que o prazo está acabando.
  - Sempre traz o novo link pessoal.
- **Documento concluído**
  - Só para quem não tem e-mail, inclusive quem é apenas cópia.
  - Traz o link para baixar a via assinada e o certificado.

### Como a mensagem chega
- **No WhatsApp:**
  - A mensagem traz um botão: **Revisar e assinar** no convite e no lembrete, **Baixar documento** na conclusão.
  - O rodapé diz "Link pessoal: não encaminhe esta mensagem."
- **No SMS:**
  - O link pessoal vai por extenso, em formato curto.
  - Exemplo de texto padrão do convite: "ODSign: Olá, [nome]. [remetente] enviou o documento "[documento]" para você assinar: [link]".

### Trilha de auditoria
Os envios pelo celular ficam registrados na trilha de auditoria como **Convite**, **Convite reenviado** ou **Lembrete**.

## Códigos de verificação

### Código para assinar (token de assinatura)
O código é pedido na hora de assinar, conforme a forma de autenticação escolhida para o destinatário:
- **Token por e-mail**
- **Token pelo WhatsApp**
- **Token por SMS**

Como funciona:
- O código vale por alguns minutos. A quantidade de minutos aparece na própria mensagem.
- O código é pessoal e vale só para aquela assinatura.
- No WhatsApp, a mensagem traz o botão **Copiar código**.
- Em envelopes antigos, um código também podia ser pedido para abrir o documento.

Se o envio por e-mail falhar, aparece: **"Não foi possível enviar o código por e-mail agora. Tente de novo em instantes."**
- **Como resolver:** aguarde um pouco e peça o código de novo. O código só passa a valer se a mensagem realmente sair.

### Códigos da conta (WhatsApp ou SMS)
- **Confirmação do celular**: enviada no primeiro acesso e na troca de número, antes de liberar o app.
- **Recuperação de senha**: em "Esqueci minha senha", como alternativa ao link por e-mail.
- **Código do cadastro** (SMS): enviado no cadastro **Experimente grátis**. A conta só é criada depois da confirmação.

### Código de atendimento pelo WhatsApp
Quando a pessoa pede atendimento no WhatsApp do ODSign, um código é enviado para o e-mail da conta.
- **Assunto:** "Código para confirmar sua identidade: [código]".
- **O que fazer:** digitar o código **na mesma conversa do WhatsApp** em que pediu atendimento.
- **Segurança:** a equipe do ODSign nunca pede esse código por telefone, e-mail ou outro número.
- **Se a pessoa não pediu atendimento:** basta ignorar o e-mail. Sem o código, ninguém acessa os dados da conta.
- **Se falhar:** aparece a mesma mensagem **"Não foi possível enviar o código por e-mail agora. Tente de novo em instantes."**

## Cota de WhatsApp e SMS do plano

**Contam na cota mensal do plano:**
- convite
- lembrete
- documento concluído
- código do signatário

**O código do signatário sai mesmo com a cota esgotada.** Assim, um envelope já enviado não fica travado.

**Não contam na cota e nunca são barrados:**
- códigos da conta (confirmação do celular, recuperação de senha, cadastro)
- mensagens de relacionamento
- avisos de cobrança

Os limites de cada plano aparecem no cadastro de planos.

## Mensagens sobre a conta e o plano (para usuários)

### Pelo WhatsApp, sem necessidade de aceite
- **Boas-vindas**: logo após o cadastro, com o plano e os primeiros passos.
- **Boas-vindas da equipe**: no primeiro acesso de um usuário criado por um administrador.
- **Pedido aguardando pagamento**: 2 horas e 24 horas depois de um pedido por Pix ou boleto ainda não pago.
- **Cartão recusado**: 15 minutos depois da recusa, se o plano ainda não foi contratado.
- **Plano ativado**: quando o pagamento é confirmado.

### Pelo WhatsApp, só com o aceite da pessoa
- **Dica do primeiro envio**: 2 dias após o cadastro, às 10h, se a conta ainda não enviou nada.
- **Oferta de ajuda**: 7 dias sem nenhum envio após o cadastro, ou 60 dias sem envios numa conta que já usou.
- **Primeira conclusão**: 1 hora depois do primeiro envelope concluído, com a pergunta "Como foi a experiência?".
- **80% do limite do plano** e **Limite do plano atingido**: só para **administradores**, e só quando existe um plano acima do atual.

Nas mensagens promocionais, o botão **Parar promoções** tira a pessoa dessas ofertas.

### Por SMS (cobranças)
- **Lembrete de vencimento**: alguns dias antes do vencimento da mensalidade. Não é enviado para quem paga no cartão de crédito, que é cobrado automaticamente.
- **Cobrança em atraso**: enviada em alguns dias de atraso enquanto a fatura não é paga. Traz o link de pagamento e o alerta para regularizar e evitar a suspensão.

## Dúvidas comuns

- **"O signatário não recebeu nada no WhatsApp/SMS."**
  - Confira se a **forma de envio** dele é WhatsApp ou SMS e se o celular foi informado.
  - Com forma de envio por e-mail, o celular serve só para o código.
- **"O link antigo parou de funcionar."**
  - Reenvio, correção, lembrete e aviso de prazo geram um link novo, que substitui o anterior.
  - Use sempre a mensagem mais recente.
- **"Quero ser avisado da recusa ou da conclusão pelo WhatsApp."**
  - Não é possível. Os avisos ao remetente vão só por e-mail.
- **"Meu signatário sem e-mail não soube que o documento foi recusado ou anulado."**
  - Recusa, anulação e expiração vão só por e-mail.
  - Pelo celular, quem não tem e-mail recebe apenas o convite, os lembretes e a conclusão.
- **"Abri meu próprio envelope e não recebi o aviso de visualização."**
  - Isso é esperado: o remetente não recebe aviso sobre si mesmo.
- **"Um e-mail de aviso falhou. O documento parou?"**
  - Não. Falhas no envio de avisos não interrompem o andamento do documento.
  - A exceção são os códigos: se o envio falhar, a pessoa vê o aviso de erro e pede o código de novo.
- **"Vi no histórico nomes como 'Documento recusado' ou 'Reenvio do convite' em mensagens de WhatsApp/SMS."**
  - São mensagens antigas, de um tipo que não é mais enviado pelo celular.
