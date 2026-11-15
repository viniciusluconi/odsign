# Avisos por e-mail, WhatsApp e SMS

## Para que serve

O ODSign avisa automaticamente cada pessoa envolvida em um envelope: destinatários (quem assina, aprova, homologa, confirma o recebimento, visualiza ou recebe cópia) e remetente. O **e-mail** leva todos os avisos do ciclo do documento. O **WhatsApp** e o **SMS** levam só o essencial, porque cada mensagem tem custo e ocupa o celular da pessoa.

## Onde configurar

- O remetente pode desligar alguns e-mails que ele mesmo recebe em **Configurações › Notificações**. O aviso no sino continua aparecendo na plataforma.
- Os e-mails que podem ser desligados são estes três:
  - documento concluído;
  - documento recusado;
  - documento visualizado.
- A forma de envio de cada destinatário (e-mail, WhatsApp ou SMS) é escolhida no envelope, ao incluir a pessoa.

## Quem recebe o quê

| Aviso | E-mail | WhatsApp / SMS |
|---|---|---|
| Convite (também no reenvio e na correção) | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Lembrete | Sim | Sim, se a forma de envio for WhatsApp ou SMS |
| Documento expira em breve | Sim | Sai como lembrete, com novo link |
| Documento concluído (destinatário e cópia) | Sim | Só para quem não tem e-mail |
| Recusa | Sim | Não |
| Anulação | Sim | Não |
| Avisos ao remetente (visualizou, recusou, concluiu) | Sim | Não |

- Quem recebe por e-mail e informou o celular só para o código **não** recebe convite nem lembrete no celular.
- Quem tem WhatsApp ou SMS como forma de envio e também tem e-mail cadastrado recebe o convite e o lembrete pelos dois canais.
- Se o mesmo endereço de e-mail aparece duas vezes, o sistema ignora maiúsculas e espaços para não mandar o mesmo aviso em dobro.
- Uma falha no envio de um aviso não interrompe o envelope: ele continua seguindo normalmente.

## E-mails para destinatários

Todos os e-mails para destinatários mostram um cartão com os seguintes campos:

- **Documento**
- **Status**
- **ID do documento**

Também trazem este aviso: "Este e-mail contém um link seguro e pessoal para o seu documento. Não encaminhe este e-mail nem o link para outras pessoas."

### Convite

- **Assunto:** o assunto do envelope. Na correção, o assunto ganha o prefixo **Corrigido:**.
- **Título:** "[Remetente] enviou um documento para você [assinar / aprovar / homologar / confirmar o recebimento / visualizar]". Na correção, o título é "[Remetente] corrigiu um documento para você …".
- **Botão**, conforme o papel da pessoa:
  - **Revisar e assinar** para quem assina;
  - **Revisar e aprovar** para quem aprova;
  - **Revisar e homologar** para quem homologa;
  - **Revisar e confirmar** para quem confirma o recebimento;
  - **Revisar documento** para quem só visualiza.
- Informa que a pessoa não precisa criar conta.
- Pode trazer os campos:
  - **Mensagem do remetente** (mensagem geral do envelope);
  - **Mensagem para você** (mensagem individual);
  - **Você assina como** (qualificação de quem assina);
  - **Rubrica**: "Todas as páginas, junto com a assinatura";
  - **Documentos pedidos** (anexos que a pessoa deve enviar);
  - **Disponível até** (quando o envelope tem prazo).
- Na correção, o e-mail avisa: "O remetente corrigiu o envelope. Revise a versão atualizada pelo botão abaixo; o link anterior deixou de valer."

### Lembrete

- **Assunto:** "Lembrete: [assunto]".
- **Título:** "Um documento aguarda sua assinatura" ou "Um documento aguarda sua visualização".
- **Botão:** **Assinar agora** para quem assina, **Revisar documento** para quem visualiza. Nos demais papéis, aparece o botão "Revisar e …" correspondente.

### Expira em breve

- **Assunto:** "Expira em breve: [assunto]".
- **Texto:** "O prazo termina em [data]. Depois disso, o link deixa de funcionar."
- **Campo:** **Expira em**.
- **Botão:** **Assinar agora** ou **Revisar documento**.

### Documento concluído e Cópia

- **Concluído:**
  - assunto "Concluído: [assunto]";
  - título "O documento foi concluído".
- **Cópia:**
  - assunto "Cópia: [assunto]";
  - título "Você recebeu uma cópia".
  - Quem é cópia só recebe o documento quando ele já foi assinado por todas as partes.
- **Botão:** **Ver documento concluído**, para baixar o documento assinado e o certificado de conclusão.
- **Campo:** **Concluído em**, no formato dd/mm/aaaa às HH:mm.

### Recusa (para os demais destinatários)

- **Assunto:** "[Nome] recusou: [assunto]".
- **Texto:** "Com a recusa, o documento foi encerrado e não pode mais ser assinado."
- **Campos:** **Motivo da recusa** (aparece "Não informado" se a pessoa não escreveu um motivo) e **Recusado em**.
- Não tem botão e não mostra o e-mail de quem recusou.

### Anulação

- **Assunto:** "Anulado: [assunto]".
- **Texto:** "[Remetente] anulou "[assunto]". Não é mais preciso assinar." e "O link de assinatura não está mais disponível."
- **Campos:** **Motivo da anulação** (ou "Não informado") e **Anulado em**.

## E-mails para o remetente

- **Visualizou:** "[Nome] visualizou: [assunto]". Sai quando a pessoa abre o documento pela primeira vez e traz o botão **Ver detalhes**. Se o próprio remetente também é destinatário e abre o envelope, ele não recebe aviso de si mesmo.
- **Recusou:** "[Nome] recusou: [assunto]". Traz o e-mail de quem recusou, o **Motivo da recusa** e o botão **Ver detalhes**.
- **Concluído:** "Concluído: [assunto]", com o título "Seu documento foi concluído" e o botão **Ver documento concluído**.

Esses três avisos podem ser desligados em **Configurações › Notificações**.

## WhatsApp e SMS para destinatários

- **Convite com link pessoal:** sai no envio, no reenvio e na correção. O novo link substitui o anterior.
- **Lembrete de assinatura:** cobre os lembretes automáticos do envelope (até 3) e o aviso de que o prazo está acabando. Sempre vem com o novo link pessoal.
- **Documento concluído:** só para quem recebe pelo celular e não tem e-mail, inclusive quem é apenas cópia. O link baixa a via assinada e o certificado.
- No WhatsApp, o link vem em um botão. No modelo padrão, os botões são **Revisar e assinar** e **Baixar documento**, com o rodapé "Link pessoal: não encaminhe esta mensagem."
- No SMS, o link vem por extenso no texto.
- O convite, o reenvio e o lembrete ficam registrados na trilha de auditoria do envelope como "Convite", "Convite reenviado" e "Lembrete".

## Códigos de verificação

### Código para assinar

O código para assinar é pedido na hora da assinatura, conforme a forma de autenticação escolhida: **Token por e-mail**, **Token pelo WhatsApp** ou **Token por SMS**.

**Por e-mail:**
- Assunto "Seu código de assinatura: [código]".
- A mensagem informa por quantos minutos o código vale.
- Traz o aviso **Não compartilhe este código**: "Este código é pessoal e vale só para esta assinatura. Não o informe a ninguém, nem a quem disser falar em nome do ODSign."
- Se não foi a pessoa que pediu o código, ela pode ignorar o e-mail: ninguém assina sem ele.

**Pelo WhatsApp e por SMS:**
- O código do signatário sai mesmo com a cota do plano esgotada, para não travar a assinatura.

### Códigos da conta

Estes códigos podem chegar pelo WhatsApp ou por SMS e **não contam na cota** do plano:

- **Confirmação do celular:** no primeiro acesso e na troca de número.
- **Recuperação de senha:** em "Esqueci minha senha", como alternativa ao link por e-mail.
- **Só por SMS:**
  - código do cadastro em **Experimente grátis** (a conta só é criada depois dessa confirmação);
  - código para entrar sem senha, em **Receber código por SMS** no login;
  - confirmação da primeira entrada com o Google em uma conta já usada.

### Código de atendimento

Para confirmar a identidade no atendimento pelo WhatsApp ou pelo chat do site, a pessoa recebe por e-mail "Código para confirmar sua identidade: [código]".

- O código deve ser digitado **somente na mesma conversa** em que o atendimento foi pedido.
- A equipe do ODSign nunca pede esse código por telefone, e-mail ou outro número.

## Cotas do plano

- Convite, lembrete, documento concluído e código do signatário enviados por WhatsApp ou SMS contam na cota mensal do plano da conta. A cota de WhatsApp e a de SMS são separadas.
- Os códigos da conta, as mensagens de relacionamento e as cobranças não contam na cota.

## Mensagens de relacionamento pelo WhatsApp

Nenhuma destas mensagens conta na cota.

**Mensagens da conta:**
- **Boas-vindas:** logo após o cadastro.
- **Boas-vindas da equipe:** no primeiro acesso de um usuário criado por um administrador. Informa a conta e o perfil da pessoa.
- **Pedido aguardando pagamento:** 2 horas e 24 horas depois de um pedido por Pix ou boleto ainda não pago.
- **Cartão recusado:** 15 minutos após a recusa, se o plano ainda não foi contratado.
- **Plano ativado:** na confirmação do pagamento.

**Mensagens que só saem com o aceite da pessoa:**
- **Dica do primeiro envio:** 2 dias após o cadastro, às 10h, se a conta ainda não enviou nada.
- **Oferta de ajuda:** 7 dias após o cadastro sem nenhum envio, ou 60 dias sem envios em uma conta que já usou. Informa que a equipe atende em dias úteis, das 9h às 18h.
- **Primeira conclusão:** 1 hora depois do primeiro envelope concluído. Pergunta "Como foi a experiência?".
- **80% do limite do plano** e **Limite do plano atingido:** só para administradores, e só quando existe um plano acima.

O botão **Parar promoções** tira a pessoa dessas ofertas.

**Atendimento:** se a equipe responde no chat do site e a pessoa não está com ele aberto, a resposta vai para o WhatsApp informado no chat. Vai no máximo um aviso a cada 30 minutos por conversa. Se a pessoa responder, o atendimento continua pelo WhatsApp.

**Visitantes do site:** quem conversou no chat do site, aceitou as ofertas e ainda não tem cadastro pode receber mensagens de retorno, de como o ODSign funciona e de planos.

## Cobranças por SMS

- **Lembrete de vencimento:** sai alguns dias antes do vencimento da mensalidade. Não é enviado para quem paga no cartão de crédito, porque a cobrança é automática.
- **Cobrança em atraso:** sai em dias de atraso, enquanto a fatura não é paga. Traz o link de pagamento e o aviso "Regularize para evitar a suspensão".

## Mensagens de erro

- **"Não foi possível enviar o código por e-mail agora. Tente de novo em instantes."**
  - Aparece quando o código de assinatura ou o código de atendimento não pôde ser enviado.
  - O código só passa a valer se for enviado. Basta aguardar um pouco e pedir de novo.

## Dúvidas comuns

- **O signatário diz que o link não funciona.** Depois de uma correção ou reenvio, o link anterior deixa de valer. Peça para ele usar a mensagem mais recente. Lembretes e o aviso de prazo também trazem um novo link.
- **Quem recebe pelo WhatsApp não soube da recusa ou da anulação.** Esses avisos vão só por e-mail.
- **O destinatário recebeu o convite por e-mail e também pelo WhatsApp.** Isso é normal quando a forma de envio é WhatsApp ou SMS e a pessoa também tem e-mail cadastrado.
- **O remetente não quer receber o e-mail de cada visualização.** Basta desligar em **Configurações › Notificações**. O aviso no sino continua.
- **Quem é cópia não recebeu nada no envio.** É esperado: a cópia só chega quando todos concluírem.
- **O e-mail não chegou.** Confira o endereço digitado e a caixa de spam. A falha de um aviso não trava o envelope, e o convite pode ser reenviado.
