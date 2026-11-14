# Planos, limites e funcionalidades

## Para que serve
Cada conta do ODSign está em um plano. O plano define:
- **quantas pessoas** podem usar a conta;
- **quanto se pode enviar por mês**: envelopes, mensagens de WhatsApp e SMS;
- **quais funcionalidades** ficam liberadas.

Os planos aparecem no site da ODSign e, dentro do app, na tela **Plano e cobrança**. As duas telas mostram as mesmas informações, com os mesmos preços, limites e textos.

## Onde ver os planos
- **No site:** cartões com os planos públicos e uma tabela comparativa.
- **No app:** tela **Plano e cobrança**, com os mesmos cartões e o mesmo comparativo.

## O que cada cartão de plano mostra
- Nome, descrição e, às vezes, um selo de destaque.
- Lista de benefícios cadastrada para o plano.
- Linhas automáticas com os limites:
  - **Usuários:** "1 usuário", "X usuários" ou **Usuários ilimitados**.
  - **Envelopes:** "X envelopes por mês" ou **Envelopes ilimitados**.
  - **WhatsApp:** "X mensagens de WhatsApp por mês" ou **WhatsApp ilimitado**. A linha não aparece se o plano não inclui WhatsApp.
  - **SMS:** "X SMS por mês" ou **SMS ilimitado**. A linha não aparece se o plano não inclui SMS.
  - **Armazenamento ilimitado**, em todos os planos.
- As funcionalidades que o plano tem a mais que o plano anterior da lista.
- O botão de contratação, que pode ser:
  - **Começar grátis**, no plano gratuito;
  - **Assinar agora**;
  - **Testar grátis por X dias**, quando o plano oferece teste;
  - um texto personalizado definido pela ODSign.

## Ciclos mensal e anual
- O mesmo plano pode existir no ciclo mensal e no anual. Os dois aparecem juntos, no mesmo cartão.
- O preço exibido já inclui o desconto do plano, quando houver. É esse valor que a contratação online cobra a cada ciclo.
- No anual, o cartão mostra:
  - o valor equivalente por mês;
  - a economia em relação a pagar 12 meses no mensal, em porcentagem e em reais;
  - em alguns casos, quantos meses saem de graça.
- A porcentagem de economia é sempre arredondada para baixo. Ela nunca promete mais do que o desconto real.
- O selo **Economize até X%** mostra a maior economia do anual entre todos os planos exibidos.
- Cada ciclo pode ter um teste grátis diferente, ou nenhum.

## Tabela comparativa
- Compara os planos lado a lado, por grupos de itens.
- Nos limites, aparece um número, **Ilimitado** ou a indicação de que o item não está incluído.
- Nas funcionalidades, indica se o plano inclui ou não cada uma.

## Limites da conta
- Os limites são de **usuários**, **envelopes por mês**, **WhatsApp por mês** e **SMS por mês**.
- **Sem limite** significa ilimitado. **Limite zero** significa que o item não está incluído no plano.
- A ODSign pode definir **limites personalizados** para uma conta. Eles valem no lugar dos limites do plano.
- **WhatsApp e SMS** contam apenas os envios feitos pela própria plataforma.

## Funcionalidades que dependem do plano
- **Enviar envelopes**
- **Modelos**
- **Contatos**
- **Relatórios**
- **Webhooks de saída**
- **Ações em lote**
- **Código de acesso (assinatura avançada)**
- **Autenticação por documento pessoal**
- **Autenticação por selfie com documento**
- **Lembretes automáticos**
- **Conversão DOCX → PDF**
- **Pastas**
- **Entrar com o Google**
- **Entrar com código por SMS**

## Como uma funcionalidade é liberada
- A regra básica é o que o plano inclui.
- A ODSign pode liberar ou bloquear uma funcionalidade para uma **conta inteira** ou para um **usuário específico**, diferente do plano. A ordem de prioridade é:
  1. ajuste do usuário;
  2. ajuste da conta;
  3. plano.
- Por isso, duas pessoas da mesma conta podem ter acessos diferentes.
- **Webhooks de saída** pertencem à conta inteira. Valem o ajuste da conta ou o plano, nunca o usuário.
- **Entrar com o Google** e **Entrar com código por SMS**:
  - o sistema confere se a opção está liberada só depois de identificar a pessoa;
  - se não estiver liberada para aquele usuário ou conta, a pessoa precisa entrar de outra forma.
- Depois de uma mudança de plano ou de liberação, o app pode levar alguns minutos (até cerca de 5) para mostrar a novidade.

## Plano gratuito de entrada
- É o plano "Experimente grátis". Ele não tem custo e vale por um número fixo de dias, informado no cartão. O padrão é 30 dias.
- Só pode ser usado **no cadastro** e **uma única vez por conta**. Ele não renova, mesmo que a conta volte para ele depois.
- O período conta a partir do dia da entrada, incluindo esse dia.
- A contagem de dias restantes inclui o dia de hoje. No último dia, falta 1 dia.
- Ao fim do período, sem um plano pago:
  - a conta para de enviar coisas novas: envelopes, WhatsApp e SMS;
  - em seguida, a conta é **suspensa até contratar** um plano pago.
- Contas com assinatura paga ou cortesia em vigor não têm esse limite de dias.

## Teste grátis de planos pagos
- Alguns planos pagos oferecem um teste grátis de X dias, sem cartão. O botão mostra **Testar grátis por X dias**.
- Cada conta tem direito a **um único teste grátis**, mesmo que já tenha terminado.
- Quando o teste acaba sem assinatura:
  - a conta continua acessível;
  - é possível entrar, ver e baixar tudo;
  - quem já recebeu um envelope consegue terminar de assinar;
  - **não é possível enviar** envelopes, WhatsApp ou SMS novos até assinar um plano pago.
- Essa trava sai sozinha quando uma assinatura entra em vigor ou o plano da conta muda.

## Conta suspensa aguardando plano
- Acontece quando o período grátis ou o teste termina sem um plano pago.
- Durante a suspensão, **somente o administrador** consegue entrar, e apenas para contratar um plano.
- Depois que o pagamento é confirmado, a conta é **reativada automaticamente**.

## Contratação e troca de plano
- Ao clicar no botão de um plano no site:
  - quem ainda não tem conta vai para o **cadastro**;
  - quem já tem conta vai para **Plano e cobrança**.
- Só é possível contratar online um plano que esteja à venda, seja pago e esteja liberado para contratação online.
- Alguns planos aparecem no site, mas não podem ser contratados online.
- Na contratação online, o plano **só muda depois da confirmação do primeiro pagamento**. Até lá, o pedido fica aguardando pagamento e o plano atual continua valendo.
- Ao trocar de plano, a assinatura anterior é encerrada para não haver cobrança duplicada.

## Dúvidas comuns
- **"Meu colega tem uma função que eu não tenho."** A ODSign pode liberar ou bloquear funcionalidades por usuário. Confira com o administrador da conta.
- **"Mudei de plano e não apareceu a novidade."**
  - Aguarde alguns minutos e atualize a página.
  - Na contratação online, confirme se o primeiro pagamento já foi confirmado.
- **"Não consigo mais enviar envelopes."** O teste ou o período grátis pode ter terminado. Também pode ter sido atingido o limite mensal do plano. Contrate ou troque de plano em **Plano e cobrança**.
- **"Posso usar o plano grátis de novo?"** Não. Ele vale uma vez por conta, no cadastro.
- **"Posso fazer outro teste grátis?"** Não. É um teste por conta.
- **"Minha conta está suspensa e meus colegas não entram."** Só o administrador entra, para contratar. A conta volta ao normal quando o pagamento é confirmado.
- **"O WhatsApp ou o SMS não aparece no meu plano."** O plano não inclui esse tipo de envio. Veja o comparativo para escolher um plano que inclua.
