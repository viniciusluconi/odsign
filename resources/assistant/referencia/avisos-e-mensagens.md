# Avisos por e-mail, WhatsApp e SMS

## Para que serve

O ODSign avisa automaticamente as pessoas envolvidas em cada etapa de um envelope: quem precisa assinar, quem recebe cópia e quem enviou. Também envia códigos de segurança, mensagens sobre a conta e cobranças.

- **E-mail:** é o canal principal e cobre todos os avisos.
- **WhatsApp e SMS:** enviam só o essencial, porque cada mensagem tem custo e ocupa o celular da pessoa.
- Se um aviso falhar, o envelope continua normalmente. A falha não trava a assinatura.

## Quem recebe aviso pelo celular

O destinatário só recebe convite e lembrete pelo celular quando a **forma de envio** escolhida para ele é WhatsApp ou SMS e há um celular cadastrado.

- Se a forma de envio é e-mail e o celular foi informado só para o código de verificação, a pessoa **não** recebe convite nem lembrete no celular.
- Se a forma de envio é WhatsApp ou SMS e a pessoa também tem e-mail, ela recebe os avisos pelos dois canais.

Avisos que vão pelo celular (WhatsApp ou SMS) para quem tem essa forma de envio:

- **Convite**, inclusive no reenvio e na correção. O novo link substitui o anterior.
- **Lembrete**: os lembretes automáticos do envelope (até 3) e o aviso de que o prazo está acabando, que traz um novo link pessoal.
- **Documento concluído**: só para quem **não tem e-mail**, inclusive quem é apenas cópia. Com ele, a pessoa baixa a via assinada e o certificado.

Avisos que vão **só por e-mail**, nunca pelo celular:

- Recusa
- Anulação
- Expiração
- Cópia para quem tem e-mail
- Todos os avisos para o remetente

## E-mails para quem assina ou visualiza

### Convite

- **Assunto:** o nome do documento. No reenvio após correção, o assunto começa com **Corrigido:**.
- **Título:** "[remetente] enviou um documento para você [ação]". O verbo da ação muda conforme o papel da pessoa:
  - assinar
  - aprovar
  - homologar
  - confirmar o recebimento
  - visualizar
- **Botão:** depende do papel da pessoa.

  | Papel | Botão |
  |---|---|
  | Assinar | **Revisar e assinar** |
  | Aprovar | **Revisar e aprovar** |
  | Homologar | **Revisar e homologar** |
  | Confirmar o recebimento | **Revisar e confirmar** |
  | Visualizar | **Revisar documento** |

- **Texto de abertura:**
  - Para quem assina: "Revise o documento e assine em poucos minutos, sem precisar criar uma conta."
  - Para quem visualiza: "Abra o documento pelo botão abaixo, sem precisar criar uma conta."
- **Mensagens** (aparecem quando o remetente as escreveu):
  - **Mensagem do remetente**: vale para todos os destinatários.
  - **Mensagem para você**: mensagem particular para aquela pessoa.
- **Detalhes do documento:**
  - **Documento**
  - **Status**, por exemplo "Aguardando sua assinatura"
  - **Você assina como**, quando há uma qualificação definida
  - **Rubrica**: "Todas as páginas, junto com a assinatura", quando pedida
  - **Documentos pedidos**, quando o remetente pediu anexos
  - **Disponível até**, quando o envelope tem prazo
  - **ID do documento**
- **Aviso no rodapé:** "Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas."
- O e-mail mostra o nome e o e-mail de quem enviou o documento.

### Convite corrigido

- O assunto começa com **Corrigido:** e o título fica "[remetente] corrigiu um documento para você [ação]".
- O texto avisa: "O remetente corrigiu o envelope. Revise a versão atualizada pelo botão abaixo; o link anterior deixou de valer."

### Lembrete

- **Assunto:** começa com **Lembrete:**.
- **Título:** "Um documento aguarda sua assinatura" ou "Um documento aguarda sua visualização".
- **Texto:** "[remetente] ainda aguarda você [ação] “[documento]”."
- **Botão:** **Assinar agora** para quem assina, ou **Revisar documento** para quem visualiza.

### Expira em breve

- **Assunto:** "Expira em breve: [documento]".
- **Título:** "O documento expira em breve".
- **Texto:** "O prazo termina em [data]. Depois disso, o link deixa de funcionar."
- **Detalhes:** mostram **Expira em**.
- **Botão:** **Assinar agora** ou **Revisar documento**.
- Esse aviso traz um **novo link**. Para quem recebe pelo celular, ele chega como lembrete, também com o link novo.

### Documento concluído

- **Assunto:** "Concluído: [documento]".
- **Título:** "O documento foi concluído".
- **Texto:** "Todas as partes assinaram. A versão final do documento já está disponível."
- **Botão:** **Ver documento concluído**, para baixar o documento assinado e o certificado de conclusão.
- **Detalhes:** mostram **Concluído em**, no formato dd/mm/aaaa às HH:mm.

### Cópia

- Vai para quem foi incluído como destinatário de cópia, depois que todos assinaram.
- **Assunto:** "Cópia: [documento]".
- **Título:** "Você recebeu uma cópia".
- **Botão:** **Ver documento concluído**.

### Recusa (para os demais destinatários)

- **Assunto:** "[nome] recusou: [documento]".
- **Texto:** "Com a recusa, o documento foi encerrado e não pode mais ser assinado."
- Mostra o **Motivo da recusa**, ou "Não informado" quando a pessoa não escreveu um motivo.
- Não tem botão e não mostra o e-mail de quem recusou.

### Anulação

- **Assunto:** "Anulado: [documento]".
- **Título:** "O documento foi anulado".
- **Texto:** "[remetente] anulou “[documento]”. Não é mais preciso assinar." e "O link de assinatura não está mais disponível."
- Mostra o **Motivo da anulação** (ou "Não informado") e a data em **Anulado em**.

## E-mails para quem enviou (remetente)

Os avisos ao remetente vão só por e-mail:

- **Visualizou**
  - Enviado quando um destinatário abre o documento **pela primeira vez**.
  - Botão **Ver detalhes**.
  - Não é enviado quando o próprio remetente também é destinatário e abre o envelope. O sistema compara os e-mails sem diferenciar maiúsculas e espaços.
- **Recusou**
  - Assunto: "[nome] recusou: [documento]".
  - Mostra o e-mail de quem recusou, o **Motivo da recusa** e **Recusado em**.
  - Botão **Ver detalhes**.
- **Concluído**
  - Título: "Seu documento foi concluído".
  - Botão **Ver documento concluído**.

O remetente pode desligar os e-mails de **visualizou**, **recusou** e **concluído** em **Configurações › Preferências de notificação**. O aviso no sino da plataforma continua aparecendo.

## Mensagens pelo WhatsApp e SMS para destinatários

- **WhatsApp:**
  - A mensagem chega com o nome da pessoa, o documento e quem enviou.
  - O link vem em um botão: **Revisar e assinar** no convite e no lembrete, ou **Baixar documento** no aviso de conclusão.
  - O rodapé diz: "Link pessoal: não encaminhe esta mensagem."
- **SMS:**
  - O texto é curto e começa com o nome do sistema.
  - Traz o link pessoal por extenso, em formato de link curto.
- No envelope, a trilha de auditoria registra o envio pelo celular como **Convite**, **Convite reenviado** ou **Lembrete**.

## Códigos de verificação

### Código para assinar

O código usado para assinar depende da forma de autenticação escolhida pelo remetente:

- **Token por e-mail**
  - Assunto: "Seu código de assinatura: [código]".
  - O e-mail informa por quantos minutos o código vale.
- **Código pelo WhatsApp** ou **Código por SMS**
  - Pedido na hora de assinar.
  - Em envelopes antigos, esse código também era usado para abrir o documento.
- O código é pessoal e vale só para aquela assinatura. Se a pessoa não pediu o código, pode ignorar a mensagem: ninguém assina sem ele.

### Códigos da conta

- **Confirmação do celular**: pedida no primeiro acesso e na troca de número. Chega por WhatsApp ou SMS.
- **Recuperação de senha**: em **Esqueci minha senha**, o código por WhatsApp ou SMS é uma alternativa ao link por e-mail.
- **Código para entrar** (SMS):
  - Usado em **Receber código por SMS**, na tela de login.
  - Também confirma a primeira entrada com o Google numa conta já usada.
- **Código do cadastro** (SMS): confirma o celular no cadastro **Experimente grátis**. A conta só é criada depois desse código.

### Código para confirmar identidade no atendimento

- Quando alguém pede atendimento pelo WhatsApp ou pelo chat do site, pode receber por e-mail o assunto "Código para confirmar sua identidade: [código]".
- No pedido feito pelo WhatsApp, o e-mail mostra parte do número da conversa.
- A pessoa deve digitar o código **somente na mesma conversa** em que pediu atendimento.
- A equipe nunca pede esse código por telefone, e-mail ou outro número.

## Cota do plano

Os envios por WhatsApp e SMS para destinatários contam na cota mensal do plano. Isso vale para:

- convite
- lembrete
- documento concluído
- código do signatário

O **código do signatário** sai mesmo com a cota esgotada, para não travar a assinatura de um envelope já enviado.

Não contam na cota:

- códigos de acesso da conta (confirmação do celular, recuperação de senha, código para entrar e código do cadastro)
- mensagens sobre a conta e o relacionamento
- respostas do atendimento
- SMS de cobrança

## Mensagens sobre a conta (WhatsApp)

### Mensagens da conta

Estas mensagens sempre podem ser enviadas, porque tratam da própria conta:

- **Boas-vindas**: na hora do cadastro público, com o plano e os primeiros passos.
- **Boas-vindas da equipe**: no primeiro acesso de um usuário criado por um administrador. Mostra a conta e o perfil do usuário.
- **Pedido aguardando pagamento**: 2 horas e 24 horas depois de um pedido de plano por Pix ou boleto ainda sem pagamento.
- **Cartão recusado**: 15 minutos depois de uma recusa do cartão na contratação, se o plano ainda não foi contratado. Sugere tentar outro cartão, Pix ou boleto.
- **Plano ativado**: quando o pagamento que ativa ou troca o plano é confirmado.

### Mensagens promocionais

Estas mensagens não vão para quem pediu para parar:

- **Dica do primeiro envio**: 2 dias depois do cadastro, às 10h, se a conta ainda não enviou nada.
- **Oferta de ajuda**: 7 dias depois do cadastro sem nenhum envio, ou após 60 dias sem envios numa conta que já usou.
- **Primeira conclusão**: 1 hora depois do primeiro envelope concluído, com a pergunta "Como foi a experiência?".
- **80% do limite do plano**: quando a conta chega a 80% dos envelopes do mês e existe um plano acima. Vai para administradores.
- **Limite do plano atingido**: quando a conta usa todos os envelopes do mês e existe um plano acima. Vai para administradores.

Para deixar de receber as mensagens promocionais, toque em **Parar promoções** na própria mensagem. As mensagens da conta continuam chegando.

### Contatos do chat do site

Quem conversou no chat do site e não tem cadastro pode receber até três mensagens pelo WhatsApp:

- **Retorno**: 1 dia depois da conversa.
- **Como funciona**: 4 dias depois.
- **Planos**: 9 dias depois.

Essas mensagens não vão para quem pediu para parar ou respondeu "Agora não" às ofertas no chat.

### Resposta do atendimento

- Se a equipe responde no chat do site e a pessoa já saiu dele, a resposta vai para o WhatsApp informado no chat.
- O envio é limitado a no máximo um aviso a cada 30 minutos por conversa.
- Se a pessoa responder pelo WhatsApp, a conversa continua por lá.

## Cobranças por SMS

- **Lembrete de vencimento**: alguns dias antes do vencimento da mensalidade, com o link de pagamento. Não é enviado para assinaturas no cartão de crédito, que são cobradas automaticamente.
- **Cobrança em atraso**: enviada em alguns dias de atraso enquanto a fatura não é paga. O texto pede para regularizar e evitar a suspensão.

## Mensagens de erro

- **"Não foi possível enviar o código por e-mail agora. Tente de novo em instantes."**
  - Quando aparece: o código de assinatura (ou de atendimento) não saiu por e-mail. Nesse caso, ele não fica valendo.
  - Como resolver: aguarde um pouco e peça o código de novo na mesma tela ou conversa.

## Dúvidas comuns

- **Não recebi o convite por e-mail.**
  - Confira a caixa de spam e lixo eletrônico.
  - Confirme com o remetente se o e-mail cadastrado está correto.
  - O remetente pode reenviar o convite.
- **O link do e-mail ou da mensagem não funciona.** Um link deixa de valer quando:
  - o envelope foi corrigido ou o convite foi reenviado (vale o link mais recente);
  - chegou o aviso de que o prazo está acabando (vale o link novo);
  - o prazo terminou;
  - o documento foi recusado ou anulado.
- **Recebo pelo WhatsApp, mas não chegou aviso de recusa ou anulação.** É o esperado: esses avisos vão só por e-mail.
- **Recebo por WhatsApp ou SMS e não recebi o documento concluído no celular.** Se você tem e-mail cadastrado, o aviso de conclusão vai só por e-mail, com o link para baixar.
- **Sou remetente e não recebo avisos no WhatsApp.** É o esperado: os avisos ao remetente vão só por e-mail. Se também não chegam por e-mail, veja se não estão desligados em **Configurações › Preferências de notificação**.
- **Assinei meu próprio envelope e não recebi "visualizou".** É o esperado: o remetente não recebe aviso quando ele mesmo abre o envelope.
- **Posso encaminhar o e-mail para outra pessoa assinar?** Não. O link é pessoal. Peça ao remetente para incluir ou corrigir o destinatário.
- **Alguém pediu meu código.** Não informe o código a ninguém, nem a quem disser falar em nome do ODSign. Ele só deve ser digitado na tela de assinatura ou na conversa em que você pediu atendimento.
