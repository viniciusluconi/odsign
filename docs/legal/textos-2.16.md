# Política de privacidade e Acordo de tratamento de dados 2.16

**Situação:** **publicados em 08/12/2026**, com a aprovação do dono, vigentes desde o mesmo dia e sem a revisão do jurídico.
Substituíram a 2.15. O texto dos Termos de uso não mudou: só a versão e a data no topo. Cópia da 2.15 na Hostinger:
`~/backups-site/odsign-legal-antes-2.16-20261208.tgz`.

**Por que muda:** em 08/12/2026 o dono ligou o assistente virtual (Captain, do Chatwoot, com o Claude, da Anthropic) no chat e no
WhatsApp. A 2.15 diz que o assistente "foi encerrado" e não cita a Anthropic; o Acordo diz que a inclusão dela "foi cancelada".

## Em aberto, com o dono e o jurídico

1. **Dados de envelopes que a pessoa escreve na conversa.** O assistente não consulta envelopes, mas a pessoa pode escrever o nome
   de um destinatário ou mandar a foto de um documento, e isso vai à Anthropic. Pelo Acordo (1.3), dados de envelopes tratados no
   atendimento são Dados do Cliente, e um suboperador novo pede 30 dias de aviso (7.2). Só pausar o assistente até o fim do aviso
   elimina esse risco. Mantê-lo ligado é uma decisão do dono, de preferência com o jurídico.
2. **Transferência internacional.** O contrato de dados da Anthropic (DPA) faz parte dos termos comerciais dela e traz as
   cláusulas-padrão da União Europeia, do Reino Unido e da Suíça. Não encontramos nele as cláusulas da ANPD (Resolução CD/ANPD
   nº 19/2024). O jurídico precisa confirmar a base do art. 33 da LGPD, em especial para quem não é cliente, como quem só recebeu
   um documento para assinar.
3. **Aviso aos administradores.** A seção 16 promete avisar mudanças relevantes por e-mail e no app antes da vigência. O texto do
   aviso está no fim deste arquivo. Saiu por e-mail em 08/12/2026, às 11h41, depois da publicação, aos 8 administradores ativos
   (sem a conta de demonstração da Apple, `revisao-apple@odsign.com.br`). No mesmo dia, o aviso
   entrou no sino das mesmas 8 pessoas (`account.legal_changed`, `AccountAlerts::legalChanged`).

## Política de privacidade

### Em resumo (item novo, depois do item sobre o e-mail, o WhatsApp e o SMS)

> No chat e no WhatsApp, quem responde primeiro é um assistente virtual com inteligência artificial, fornecida pela Anthropic, dos
> Estados Unidos. Você pode pedir para falar com uma pessoa da equipe a qualquer momento.

### 3.4. Atendimento e respostas às nossas mensagens

**"Chat com a equipe" (substitui o item):**

> **Chat:** quando você abre o chat no site, na central de ajuda ou no aplicativo, recebemos o nome, o e-mail e as mensagens que
> você enviar, a página em que você está e dados técnicos da conexão (endereço IP e navegador). Usamos isso só para atender você. O
> chat só é carregado quando você o abre ou já tem uma conversa neste navegador.

**"WhatsApp" (substitui o item; sai a frase de que o assistente foi encerrado):**

> **WhatsApp:** o que você escreve ao nosso número do WhatsApp, inclusive em resposta a um convite ou aviso, chega ao nosso
> atendimento e fica guardado no sistema de atendimento. Recebemos o seu número ou o seu nome de usuário, o nome do seu perfil e as
> mensagens, as fotos, os áudios e os documentos que você enviar, e os usamos só para atender você.

**Itens novos, depois do WhatsApp:**

> **Assistente virtual:** no chat e no WhatsApp, quem responde primeiro é um assistente virtual que usa inteligência artificial (o
> Claude, da Anthropic). Para ele responder, enviamos à Anthropic as mensagens da conversa, inclusive as imagens que você mandar, e,
> quando os temos, o seu nome, e-mail, celular, endereço IP, navegador e a página em que você está. Os áudios e os outros arquivos
> não são enviados a ela. A Anthropic não usa essas conversas para treinar os modelos dela. O assistente pode errar e não toma
> decisões sobre a sua conta. Para falar com uma pessoa da equipe, é só pedir na conversa ou usar o Fale conosco.

> **Consulta da sua conta pelo assistente:** se você pedir ajuda com a sua conta, o assistente só a consulta depois que você confirma
> o seu e-mail de acesso, com um código de 6 números enviado a ele. Ele vê o seu nome, o seu perfil, a situação do seu acesso
> e se o seu celular está confirmado; o nome, o plano, a situação, o uso do mês e as funcionalidades da conta; e, se você for
> administrador, as três últimas cobranças (valor, vencimento e situação). O que ele consulta também é enviado à Anthropic, para montar a resposta. O assistente não altera a conta nem abre os
> seus envelopes e documentos, e não consulta a conta de quem usa a verificação em duas etapas.

> **O que não enviar:** não mande no atendimento senhas, códigos de assinatura, dados de cartão, fotos de documentos pessoais nem
> documentos de outras pessoas. Não precisamos deles para ajudar você.

> **Inteligência artificial no trabalho da equipe:** ao atender por qualquer canal, inclusive por e-mail, a equipe pode usar a mesma
> inteligência artificial para resumir a conversa, traduzir e preparar respostas.

"Respostas aos SMS" fica igual.

### 4. Finalidades e bases legais (substitui a linha do suporte)

| Para quê | Base legal (LGPD) |
|---|---|
| Atender pedidos de suporte, inclusive pelo chat e pelo WhatsApp, com o assistente virtual e a equipe, e do Fale conosco | Procedimentos preliminares a contrato, execução de contrato ou legítimo interesse (art. 7º, V e IX) |

### 6.1. Com quem compartilhamos (linha nova)

| Fornecedor | Para quê | Local |
|---|---|---|
| Anthropic | Inteligência artificial do atendimento (seção 3.4): responder no chat e no WhatsApp e apoiar a equipe. Recebe as mensagens e as imagens da conversa, os dados de contato e da conexão e, com o seu e-mail confirmado, os dados da conta que o assistente consultar | Estados Unidos e outros países |

### 7.1. Transferência internacional (linha nova)

| Fornecedor | Destino | Dados e finalidade | Duração |
|---|---|---|---|
| Anthropic | Estados Unidos, onde os dados ficam armazenados, e outros países da Europa, da Ásia e a Austrália, onde podem ser processados | As mensagens e as imagens da conversa, o nome, o e-mail, o celular, o endereço IP, o navegador e a página em que você está, quando os temos, e os dados da conta que o assistente consultar, para responder no atendimento | Em regra, até 30 dias. As conversas que os sistemas de segurança da Anthropic sinalizarem podem ficar guardadas por até 2 anos, e as classificações de segurança delas, por até 7 anos, ou pelo prazo que a lei exigir |

A 7.2 não muda, salvo o que o jurídico indicar no ponto 2.

### 9. Por quanto tempo guardamos (substitui a linha do suporte)

| Dados | Prazo |
|---|---|
| Mensagens do Fale conosco e do suporte, inclusive as conversas pelo chat e pelo WhatsApp e as respostas do assistente virtual | Pelo tempo necessário para atender e acompanhar o pedido. Na Anthropic, os prazos da seção 7.1 |

A linha sobre o "antigo assistente virtual" continua: trata das conversas do recurso encerrado em dezembro de 2026.

### 12.4. Para quem assina (substitui a última frase)

> O que você responder pelo WhatsApp chega ao nosso atendimento, que começa pelo assistente virtual (veja a seção 3.4).

## Acordo de tratamento de dados

As datas abaixo valem para a publicação em 08/12/2026. Em outro dia, a segunda data é o dia da publicação mais 30.

### 7.2 (substitui a última frase, sobre a Anthropic)

> A inclusão da Anthropic, para o assistente virtual do atendimento, foi publicada nesta página em 08/12/2026 e vale a partir de
> 07/01/2027; antes dessa data, o assistente não consulta os envelopes nem a agenda de contatos da Conta.

### 7.2, tabela (linha nova)

| Suboperador | Para quê | Dados | Local |
|---|---|---|---|
| Anthropic, a partir de 07/01/2027 | Inteligência artificial do atendimento: diagnosticar problemas em envelopes e, a pedido do Usuário, reenviar convites e refazer o carimbo do tempo ou o selo | Assunto, situação e datas do envelope, nome, e-mail e celular mascarado dos Destinatários, situação das entregas, motivos de recusa ou anulação e últimos eventos, só dos envelopes que o Usuário, com o e-mail confirmado, pode ver, e os dados de envelopes que ele informar na conversa. O assistente não acessa os documentos, as fotos nem as selfies guardados no Serviço | Estados Unidos e outros países onde a Anthropic processa dados |

### 8.1 (frase nova, depois da frase sobre o Google no código por SMS)

> A partir de 07/01/2027, quando um Usuário da Conta pede ajuda com um envelope ao assistente virtual do atendimento, os dados desse
> envelope indicados na seção 7 são transmitidos à Anthropic, que os armazena nos Estados Unidos e pode processá-los em outros países.

### 8.2 (frase nova, no fim)

> O que não quiser a transferência à Anthropic pode orientar os seus Usuários a não tratar de envelopes com o assistente virtual e a
> falar com a equipe pelo Fale conosco.

A frase da 8.2 só vale se a equipe não usar a inteligência artificial nas conversas que chegam pelo Fale conosco sobre envelopes.

## Aviso aos administradores

**Assunto:** Mudança na Política de privacidade do ODSign

> Olá!
>
> O atendimento do ODSign no chat e no WhatsApp passou a começar por um assistente virtual com inteligência artificial, fornecida
> pela Anthropic, dos Estados Unidos. Ele tira dúvidas com base na central de ajuda e, se você confirmar o seu e-mail por um código,
> consulta o plano, o uso e as cobranças da conta. Você pode pedir uma pessoa da equipe a qualquer momento.
>
> A Política de privacidade explica quais dados ele usa (seção 3.4): https://odsign.com.br/privacidade
>
> A partir de 07/01/2027, o assistente também poderá consultar envelopes quando um usuário da sua conta pedir. Por isso, a Anthropic
> entrou na lista de suboperadores do Acordo de tratamento de dados: https://odsign.com.br/tratamento-de-dados. Se você não concordar,
> fale conosco antes dessa data: https://odsign.com.br/contato
>
> Equipe do ODSign

## O que falta

Em 07/01/2027, no fim do aviso (`LegalInfo::ANTHROPIC_SUBPROCESSOR_FROM`, no site): `php artisan support:mcp
--envelopes-from=2027-01-07` e ligar as quatro ferramentas de envelope no Captain. Antes, trocar na Política (3.4) e no artigo
"Falar com o suporte" a frase de que o assistente não abre envelopes.

## De onde vêm os fatos

- **O que vai à Anthropic:** código do Chatwoot (`Captain::OpenAiMessageBuilderService`, `contact.liquid`, `conversation.liquid`) e
  `App\Services\Support\SupportTools`, conferidos em 08/12/2026. Se o Chatwoot ganhar uma chave da OpenAI, os áudios passam a ser
  transcritos por ela, e a Política precisa mudar antes.
- **Prazos, treinamento e local:** páginas da Anthropic lidas em 08/12/2026:
  [guarda dos dados](https://privacy.claude.com/en/articles/7996866-how-long-do-you-store-my-organization-s-data),
  [treinamento](https://privacy.claude.com/en/articles/7996868-is-my-data-used-for-model-training),
  [servidores](https://privacy.claude.com/en/articles/7996890-where-are-your-servers-located-do-you-host-your-models-on-eu-servers) e
  [contrato de dados](https://www.anthropic.com/legal/data-processing-addendum).
