# Avisos por e-mail, WhatsApp e SMS

## Para que serve

O ODSign avisa automaticamente as pessoas envolvidas em cada envelope e os usuários da conta:

- **Destinatários** (quem assina, quem só visualiza e quem recebe cópia): convites, lembretes, correções, prazo acabando, conclusão, recusa e anulação.
- **Remetente**: quando alguém visualiza, recusa ou quando o documento é concluído.
- **Códigos de segurança**: para assinar, entrar, confirmar o celular, recuperar a senha e confirmar a identidade no atendimento.
- **Mensagens da conta**: boas-vindas, pagamento e plano.

O **e-mail** leva todos os avisos. O **WhatsApp** e o **SMS** levam só o essencial, porque cada mensagem tem custo e ocupa o celular da pessoa.

## Regra geral: o que vai por qual canal

| Aviso | E-mail | WhatsApp / SMS |
|---|---|---|
| Convite, reenvio e correção | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Lembrete e aviso de prazo acabando | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Documento concluído (destinatário e cópia) | Sim | Só para quem **não tem e-mail** |
| Recusa, anulação e expiração | Sim | Não |
| Avisos ao remetente | Sim | Não |
| Código para assinar | Se a autenticação for **Token por e-mail** | Se for **Token pelo WhatsApp** ou **Token por SMS** |

Pontos importantes:

- O destinatário só recebe convite e lembrete no celular se a **forma de envio** dele for WhatsApp ou SMS e se o celular estiver preenchido.
- Quem recebe por e-mail e informou o celular só para o código **não** recebe convite nem lembrete no celular.
- Se o envio de um aviso falhar, o envelope continua normalmente. A falha não trava a assinatura.

## E-mails para os destinatários

Todo e-mail de documento traz um quadro com:
- **Documento**: o assunto do envelope.
- **Status**.
- A data correspondente ao aviso.
- **ID do documento**.

Os e-mails com link pessoal trazem o aviso: "Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas."

### Convite
- **Assunto**: o assunto do documento.
- **Título**: "[remetente] enviou um documento para você assinar" (ou "visualizar", para quem só visualiza).
- **Botão**: **Revisar e assinar**. Para quem só visualiza, o botão é **Revisar documento**.
- A pessoa não precisa criar conta.
- O e-mail mostra a **Mensagem do remetente** (comum a todos) e a **Mensagem para você** (mensagem individual), quando o remetente as preencheu.
- Quando o envelope tem prazo, o e-mail mostra **Disponível até**.
- O reenvio do convite chega igual ao convite original.

### Documento corrigido
- **Assunto**: "Corrigido: [assunto]".
- **Título**: "[remetente] corrigiu um documento para você assinar".
- **Texto**: "O remetente corrigiu o documento. Revise a versão atualizada pelo botão abaixo."

### Lembrete
- **Assunto**: "Lembrete: [assunto]".
- **Título**: "Um documento aguarda sua assinatura" (ou "sua visualização").
- **Botão**: **Assinar agora**. Para quem só visualiza, **Revisar documento**.

### Prazo acabando
- **Assunto**: "Expira em breve: [assunto]".
- **Título**: "O documento expira em breve".
- **Texto**: "O prazo termina em [data]. Depois disso, o link deixa de funcionar."
- O quadro mostra **Expira em**.
- Esse aviso **troca o link pessoal**. No celular, ele chega como lembrete, já com o novo link.

### Documento concluído
- **Assunto**: "Concluído: [assunto]".
- **Título**: "O documento foi concluído".
- **Botão**: **Ver documento concluído**. Por ele, a pessoa baixa o documento assinado e o certificado de conclusão.
- O quadro mostra **Concluído em**.

### Cópia
É enviada a quem foi incluído como destinatário de cópia.
- **Assunto**: "Cópia: [assunto]".
- **Título**: "Você recebeu uma cópia".
- **Botão**: **Ver documento concluído**.

### Recusa
É enviada aos demais destinatários quando alguém recusa.
- **Assunto**: "[nome] recusou: [assunto]".
- **Texto**: "Com a recusa, o documento foi encerrado e não pode mais ser assinado."
- Mostra o **Motivo da recusa**, ou "Não informado".
- O e-mail não tem botão e não mostra o e-mail de quem recusou.

### Anulação
- **Assunto**: "Anulado: [assunto]".
- **Título**: "O documento foi anulado".
- **Texto**: "O link de assinatura não está mais disponível."
- Mostra o **Motivo da anulação**, ou "Não informado".

## E-mails para o remetente

- **Visualizou**: "[nome] visualizou: [assunto]". É enviado quando a pessoa abre o documento **pela primeira vez**. Tem o botão **Ver detalhes**. Se o próprio remetente também for destinatário, ele não recebe esse aviso sobre si mesmo.
- **Recusou**: "[nome] recusou: [assunto]". Traz o e-mail de quem recusou, o **Motivo da recusa** e o botão **Ver detalhes**.
- **Concluído**: "Concluído: [assunto]", com o título "Seu documento foi concluído" e o botão **Ver documento concluído**.

### Desligar esses e-mails
O remetente pode desligar os e-mails de visualização, recusa e conclusão em **Configurações › Notificações**.
- Desligar o e-mail de conclusão não desliga o aviso no sino da plataforma.
- Esse ajuste não muda os avisos enviados aos destinatários.

## Avisos pelo WhatsApp (destinatários)

Só para quem tem **WhatsApp** como forma de envio:

- **Convite com link pessoal**: traz um botão para abrir o documento. No modelo padrão, o botão é **Revisar e assinar**. Também é enviado no reenvio e na correção, e o novo link substitui o anterior.
- **Lembrete de assinatura**: são os lembretes automáticos do envelope (até 3) e o aviso de prazo acabando, sempre com o novo link pessoal.
- **Documento concluído**: só para quem não tem e-mail, inclusive quem é apenas cópia. No modelo padrão, o botão é **Baixar documento** e baixa a via assinada e o certificado.
- **Código do signatário**: é o token pedido na hora de assinar, quando a autenticação é **Token pelo WhatsApp**.

As mensagens padrão têm o rodapé "Link pessoal: não encaminhe esta mensagem."

## Avisos por SMS (destinatários)

São os mesmos avisos do WhatsApp, para quem tem **SMS** como forma de envio:

- **Convite com link pessoal**: o link vai escrito por extenso, em endereço curto. Também é enviado no reenvio e na correção.
- **Lembrete de assinatura**: até 3 lembretes automáticos, mais o aviso de prazo acabando, com o novo link.
- **Documento concluído**: só para quem não tem e-mail, com o link para baixar a via assinada e o certificado.
- **Código do signatário** (**Token por SMS**): o SMS informa o código e a validade, mas não o nome do documento. Assim o texto sempre cabe em uma mensagem.

## Cota mensal do plano (WhatsApp e SMS)

Cada plano tem uma cota mensal de envios por WhatsApp e por SMS.

- **Contam na cota**: convite, lembrete, documento concluído e o código do signatário.
- **O código do signatário sai mesmo com a cota esgotada**, para não travar a assinatura de um envelope já enviado.
- **Não contam na cota e nunca são barrados**: códigos de acesso à conta (cadastro, confirmação do celular, recuperação de senha e código para entrar), mensagens de relacionamento, respostas do atendimento e SMS de cobrança.

## Códigos de segurança

### Código para assinar por e-mail (Token por e-mail)
- **Assunto**: "Seu código de assinatura: [código]".
- Deve ser digitado na tela de assinatura. Vale pelo número de minutos informado no e-mail e só para aquela assinatura.
- O e-mail traz o aviso **Não compartilhe este código**. Ninguém deve repassá-lo, nem a quem disser falar em nome do ODSign.

### Códigos da conta
Estes códigos chegam por SMS ou WhatsApp:
- **Código do cadastro**: confirma o celular no cadastro **Experimente grátis**. A conta só é criada depois da confirmação. Vai por SMS.
- **Confirmação do celular**: no primeiro acesso e na troca de número. Vai por WhatsApp ou SMS.
- **Recuperação de senha**: em **Esqueci minha senha**, como alternativa ao link por e-mail. Vai por WhatsApp ou SMS.
- **Código para entrar**: pela opção **Receber código por SMS**, no login. Também é usado para confirmar a primeira entrada com o Google numa conta já usada. Vai por SMS.

### Código de identidade no atendimento
Quando a pessoa pede atendimento pelo WhatsApp ou pelo chat do site, o ODSign envia um código para o e-mail da conta.
- **Assunto**: "Código para confirmar sua identidade: [código]".
- **Título**: "Confirme que é você no WhatsApp" ou "Confirme que é você no chat do site".
- O código deve ser digitado **somente na mesma conversa** em que o atendimento foi pedido.
- A equipe nunca pede esse código por telefone, e-mail ou outro número.

### Erro ao enviar o código por e-mail
Mensagem: **"Não foi possível enviar o código por e-mail agora. Tente de novo em instantes."**

Como resolver:
- Aguardar um pouco e pedir o código de novo.
- O código que não saiu não fica valendo.

## Mensagens da conta e relacionamento (WhatsApp)

Estas mensagens não contam na cota do plano.

- **Boas-vindas**: sai na hora, para todo novo cadastro público.
- **Boas-vindas da equipe**: no primeiro acesso de um usuário criado por um administrador.
- **Pedido aguardando pagamento**: 2 horas e 24 horas depois de um pedido por Pix ou boleto ainda não pago.
- **Cartão recusado**: 15 minutos depois da recusa, se o plano ainda não foi contratado.
- **Plano ativado**: na confirmação do pagamento que ativa ou troca o plano.

As mensagens promocionais abaixo só são enviadas **com o aceite da pessoa**. O botão **Parar promoções** tira a pessoa dessas ofertas.

- **Dica do primeiro envio**: 2 dias após o cadastro, às 10h, se a conta ainda não enviou nada.
- **Oferta de ajuda**: 7 dias após o cadastro sem envios, ou 60 dias sem envios numa conta que já usou.
- **Primeira conclusão**: 1 hora depois do primeiro envelope concluído, perguntando "Como foi a experiência?".
- **80% do limite do plano** e **Limite do plano atingido**: só para **administradores**, e só quando existe um plano acima.
- **Contato do site**: para quem conversou no chat do site, aceitou as ofertas e não criou conta. São três mensagens: retorno (1 dia depois), como funciona (4 dias depois) e planos (9 dias depois).

## SMS de cobrança

- **Lembrete de vencimento**: alguns dias antes do vencimento da mensalidade. Não é enviado para assinaturas pagas no cartão de crédito, que são cobradas automaticamente.
- **Cobrança em atraso**: enviado enquanto a fatura não é paga, com o link de pagamento e o aviso para regularizar e evitar a suspensão.

## Resposta do atendimento pelo WhatsApp

Quando a equipe responde no chat do site e a pessoa já saiu do chat, a resposta vai para o WhatsApp informado no chat.
- É enviado no máximo um aviso a cada 30 minutos por conversa.
- Se a pessoa responder, a conversa continua pelo WhatsApp.

## Trilha de auditoria

Os envios pelo celular ficam registrados na trilha do envelope como **Convite**, **Convite reenviado** ou **Lembrete**.

Registros antigos podem mostrar nomes de avisos que não são mais enviados pelo celular, como "Documento recusado" ou "Reenvio do convite".

## Dúvidas comuns

- **O signatário não recebeu o WhatsApp ou o SMS.**
  - Confira se a forma de envio dele é WhatsApp ou SMS e se o celular está correto. Quem tem forma de envio por e-mail não recebe convite no celular.
  - Confira a cota mensal do plano. Só o código do signatário tem envio garantido com a cota esgotada.
- **O link antigo parou de funcionar.**
  - Correção, reenvio, lembrete e aviso de prazo enviam um link novo, que substitui o anterior. Use sempre a mensagem mais recente.
  - Depois do prazo, o link deixa de funcionar.
- **Quem só tem celular foi avisado da recusa ou da anulação?**
  - Não. Esses avisos saem só por e-mail.
- **O destinatário de cópia sem e-mail recebe o documento?**
  - Sim, recebe o aviso de conclusão pelo WhatsApp ou SMS, com o link para baixar a via assinada.
- **Posso encaminhar o e-mail ou a mensagem para outra pessoa?**
  - Não. O link é pessoal.
- **Recebo e-mail demais como remetente.**
  - Desligue os avisos de visualização, recusa e conclusão em **Configurações › Notificações**.
