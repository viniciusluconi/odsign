# Avisos por e-mail, WhatsApp e SMS

## Para que serve

O ODSign avisa as pessoas automaticamente em cada etapa do envelope: envio, lembretes, conclusão, recusa e anulação. Também envia os códigos de verificação e algumas mensagens sobre a conta e o plano.

- **E-mail**: recebe todos os avisos do envelope.
- **WhatsApp e SMS**: recebem só o essencial, porque cada mensagem tem custo e ocupa o celular da pessoa.
- Se um aviso falhar, o envelope continua normalmente. A falha não trava a assinatura.

## Forma de envio do destinatário

Cada destinatário recebe os avisos pela forma de envio escolhida no envelope: e-mail, WhatsApp ou SMS.

- **WhatsApp ou SMS**: a pessoa recebe no celular o convite, os lembretes e, se não tiver e-mail, o aviso de documento concluído.
- **E-mail com celular informado só para o código**: a pessoa **não** recebe convite nem lembrete no celular. Tudo chega por e-mail, e o celular serve apenas para o código.
- Convite, reenvio do convite e lembrete enviados pelo celular ficam registrados na trilha de auditoria do envelope.

## O que vai por cada canal

| Aviso | E-mail | WhatsApp / SMS |
|---|---|---|
| Convite (também no reenvio e na correção) | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Lembretes automáticos (até 3) | Sim | Sim, com o novo link pessoal |
| Documento expira em breve | Sim | Vai como lembrete, com o novo link |
| Documento concluído | Sim | Só para quem não tem e-mail, inclusive quem é apenas cópia |
| Recusa, anulação, expiração | Sim | Não |
| Avisos ao remetente (visualizou, recusou, concluiu) | Sim | Não |

No histórico de mensagens antigas podem aparecer nomes como **Documento recusado**, **Documento anulado**, **Documento expirado**, **Cópia do documento concluído** ou **Envelope concluído (remetente)**. Esses avisos pelo celular foram retirados e hoje só são enviados por e-mail.

## E-mails para quem assina ou recebe o documento

Todo e-mail traz um quadro com **Documento**, **Status** e **ID do documento**, além de linhas extras conforme o caso. Os e-mails com link pessoal terminam com este aviso:

> Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas.

### Convite

- **Assunto**: o assunto do documento. Na correção, vem com o prefixo **Corrigido:**.
- **Título**: "[remetente] enviou um documento para você [ação]". Na correção, "[remetente] corrigiu um documento para você [ação]".
- **Botão**, conforme o papel da pessoa:

| Papel | Botão |
|---|---|
| Assinar | **Revisar e assinar** |
| Aprovar | **Revisar e aprovar** |
| Homologar | **Revisar e homologar** |
| Confirmar o recebimento | **Revisar e confirmar** |
| Visualizar | **Revisar documento** |

- **Detalhes que podem aparecer**:
  - **Você assina como**: a qualificação da pessoa.
  - **Rubrica**: "Todas as páginas, junto com a assinatura".
  - **Documentos pedidos**: os anexos solicitados.
  - **Disponível até**: o prazo do envelope.
- **Mensagens**: **Mensagem do remetente** (a mensagem geral do envelope) e **Mensagem para você** (a mensagem privada para aquele destinatário).
- Quem assina não precisa criar conta.
- **Na correção**, o e-mail avisa: "O remetente corrigiu o envelope. Revise a versão atualizada pelo botão abaixo; o link anterior deixou de valer."

### Lembrete

- **Assunto**: **Lembrete:** + o assunto do documento.
- **Título**: "Um documento aguarda sua assinatura" ou "Um documento aguarda sua visualização".
- **Botão**: **Assinar agora** para quem assina. Para os outros papéis, o mesmo botão do convite.

### Expira em breve

- **Assunto**: **Expira em breve:** + o assunto do documento.
- Informa a data de término e avisa: "Depois disso, o link deixa de funcionar."
- **Botão**: **Assinar agora**, ou **Revisar documento** para quem só visualiza.
- Esse aviso gera um novo link pessoal. Quem recebe pelo celular ganha o novo link na forma de lembrete.

### Documento concluído e cópia

- **Concluído**:
  - **Assunto**: **Concluído:** + o assunto do documento.
  - **Botão**: **Ver documento concluído**, para baixar o documento assinado e o certificado de conclusão.
  - **Detalhe**: **Concluído em**.
- **Cópia**:
  - **Assunto**: **Cópia:** + o assunto do documento.
  - Enviado a quem foi incluído como destinatário de cópia, quando todas as partes já assinaram.
  - Tem o mesmo botão **Ver documento concluído**.

### Recusa (aviso aos demais destinatários)

- **Assunto**: "[nome] recusou: [documento]".
- Informa: "Com a recusa, o documento foi encerrado e não pode mais ser assinado."
- Mostra o **Motivo da recusa**, ou "Não informado" se a pessoa não escreveu nada.
- Não tem botão e não mostra o e-mail de quem recusou.

### Anulação

- **Assunto**: **Anulado:** + o assunto do documento.
- Informa: "Não é mais preciso assinar." e "O link de assinatura não está mais disponível."
- Mostra o **Motivo da anulação**, ou "Não informado".

## E-mails para o remetente

- **Visualização**:
  - **Assunto**: "[nome] visualizou: [documento]".
  - É enviado só na **primeira** vez que a pessoa abre o documento.
  - **Botão**: **Ver detalhes**.
  - Não é enviado quando o próprio remetente abre um envelope em que também assina.
- **Recusa**: tem o mesmo conteúdo do aviso aos destinatários, mais o e-mail de quem recusou e o botão **Ver detalhes**.
- **Concluído**: tem o título "Seu documento foi concluído" e o botão **Ver documento concluído**.

### Como desligar esses e-mails

O remetente pode desligar os e-mails de **visualização**, **recusa** e **conclusão** em **Configurações › Preferências de notificação**. O aviso no sino da plataforma continua aparecendo.

## Mensagens no WhatsApp e no SMS

### WhatsApp

- As mensagens chegam com um botão que abre o documento, por exemplo **Revisar e assinar** ou **Baixar documento**.
- O rodapé costuma trazer "Link pessoal: não encaminhe esta mensagem."

### SMS

- O link pessoal vem escrito por extenso, em formato curto (endereço ods.li/…).
- Os textos padrão são estes:

| Aviso | Texto padrão |
|---|---|
| Convite | "ODSign: Olá, [nome]. [remetente] enviou o documento "[documento]" para você assinar: [link]" |
| Lembrete | "ODSign: lembrete, [nome]: o documento "[documento]", de [remetente], aguarda sua assinatura: [link]" |
| Concluído | "ODSign: o documento "[documento]" foi assinado por todos. Baixe a via assinada e o certificado: [link]" |

### Sempre vale o link mais recente

Na correção, no reenvio e no aviso de prazo acabando, o novo link substitui o anterior.

## Códigos de verificação

### Código para assinar

O código para assinar é pedido na hora da assinatura e chega de acordo com a forma de autenticação escolhida no envelope:

- **Token por e-mail**:
  - **Assunto**: "Seu código de assinatura: [código]".
  - O e-mail informa por quantos minutos o código vale.
  - Avisa: "Não o informe a ninguém, nem a quem disser falar em nome do ODSign."
- **Código pelo WhatsApp** e **Código por SMS**: chegam no celular informado.
- O código do signatário sai **mesmo com a cota do plano esgotada**, para não travar a assinatura de um envelope já enviado.

**Erro**: "Não foi possível enviar o código por e-mail agora. Tente de novo em instantes."

- **Como resolver**: aguardar alguns instantes e pedir o código de novo. O código não fica valendo se o e-mail não saiu.

### Códigos da conta

- **Confirmação do celular**: no primeiro acesso e na troca de número, por WhatsApp ou SMS.
- **Recuperação de senha**: em "Esqueci minha senha", como alternativa ao link por e-mail.
- **Código para entrar**: opção **Receber código por SMS** no login. Também é usado para confirmar a primeira entrada com o Google numa conta já usada.
- **Código do cadastro**: no **Experimente grátis**, por SMS. A conta só é criada depois da confirmação.
- Esses códigos **não contam na cota** do plano e nunca são barrados.

### Código do atendimento

Quando a pessoa pede atendimento pelo WhatsApp do ODSign ou pelo chat do site, ela pode receber por e-mail um "Código para confirmar sua identidade".

- O código deve ser digitado **somente na mesma conversa** em que o atendimento foi pedido.
- A equipe do ODSign nunca pede esse código por telefone, e-mail ou outro número.
- Se a pessoa não pediu atendimento, basta ignorar o e-mail.

## Cota do plano

- Contam na cota mensal de WhatsApp ou de SMS do plano:
  - convite;
  - lembrete;
  - documento concluído;
  - código do signatário.
- Só o código do signatário sai com a cota esgotada. Os demais avisos dessa lista não têm essa exceção.
- **Não contam na cota**:
  - códigos da conta;
  - mensagens de relacionamento e da conta;
  - cobranças da plataforma.

## Mensagens sobre a conta e o plano (WhatsApp)

### Mensagens da conta

Estas mensagens são sempre enviadas:

- **Boas-vindas**: logo após o cadastro.
- **Boas-vindas da equipe**: no primeiro acesso de um usuário criado por um administrador.
- **Pedido aguardando pagamento**: 2 e 24 horas depois de um pedido por Pix ou boleto ainda sem pagamento.
- **Cartão recusado**: 15 minutos depois da recusa do cartão, se o plano ainda não foi contratado.
- **Plano ativado**: quando o pagamento é confirmado.

### Mensagens de dicas e ofertas

- **Dica do primeiro envio**: 2 dias após o cadastro, às 10h, se a conta ainda não enviou nada.
- **Oferta de ajuda**: 7 dias sem nenhum envio desde o cadastro, ou 60 dias sem envios numa conta que já usou.
- **Boas-vindas de parceiro**: para contas indicadas por um parceiro.
- **Primeira conclusão**: 1 hora depois do primeiro envelope concluído, com a pergunta "Como foi a experiência?".
- **80% do limite do plano** e **Limite do plano atingido**: para administradores, quando existe um plano acima do atual.

**Como parar**: o botão **Parar promoções** tira a pessoa das mensagens de dicas e ofertas. As mensagens da conta continuam chegando.

### Resposta do atendimento

Se a equipe responder no chat do site e a pessoa já tiver saído, a resposta vai para o WhatsApp informado no chat.

- O limite é de um aviso a cada 30 minutos por conversa.
- A conversa pode continuar pelo WhatsApp.

## Cobranças da plataforma (SMS)

- **Lembrete de vencimento**: alguns dias antes do vencimento da mensalidade, com o link de pagamento. Não é enviado para planos pagos no cartão de crédito, que são cobrados automaticamente.
- **Cobrança em atraso**: em alguns dias de atraso, enquanto a fatura estiver em aberto, com o link para regularizar.

## Dúvidas comuns

**"O signatário não recebeu o convite no WhatsApp/SMS."**
- Confira se a forma de envio dele é WhatsApp ou SMS. Com forma de envio e-mail, o celular serve só para o código.
- Confira se o número está correto.
- Confira se ainda há cota de mensagens no plano.

**"O link antigo não abre."**
- Depois de correção, reenvio ou aviso de prazo acabando, o link anterior deixa de valer.
- Use a mensagem mais recente.
- Se o envelope foi anulado ou recusado, o link não fica mais disponível.

**"A recusa ou a anulação não chegou no WhatsApp."**
- Esses avisos vão só por e-mail.

**"Não estou recebendo o e-mail de conclusão, visualização ou recusa."**
- Verifique **Configurações › Preferências de notificação**. O aviso no sino continua aparecendo.

**"O destinatário não tem e-mail. Como ele recebe o documento final?"**
- Ele recebe pelo WhatsApp ou SMS, com o link para baixar a via assinada e o certificado de conclusão. Isso vale também para quem é apenas cópia.

**"Recebi um código que não pedi."**
- Ignore a mensagem e não compartilhe o código. Sem ele, ninguém assina nem acessa a conta.
