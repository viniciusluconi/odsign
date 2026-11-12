# Planos, limites e funcionalidades

## Para que serve
- Mostra os planos disponíveis, o que cada um inclui e quanto o cliente pode usar por mês.
- As mesmas informações aparecem no site da ODSign (odsign.com.br) e na tela **Plano e cobrança** do app. Preços, limites, textos e funcionalidades vêm do mesmo cadastro, então os dois lugares sempre mostram os mesmos dados.
- Não cite valores: os preços estão sempre atualizados no site e em **Plano e cobrança**.

## Cartões de plano
- Cada plano aparece em **um cartão só**, que reúne a versão mensal e a anual, quando as duas existem.
- Os cartões aparecem em uma ordem definida pela ODSign. Quando não há ordem definida, aparecem do mais barato para o mais caro.
- Um cartão pode trazer:
  - nome e descrição do plano;
  - um selo de destaque, quando houver;
  - lista de benefícios;
  - linhas automáticas com os limites (veja abaixo);
  - um botão de contratação.
- Botão de contratação:
  - **Começar grátis** em planos gratuitos;
  - **Assinar agora** em planos pagos;
  - a ODSign pode trocar esse texto por outro em algum plano.
- A partir do segundo cartão, aparecem as funcionalidades que o plano tem **a mais** que o plano anterior, na ideia de "tudo do plano anterior, e mais".

## Mensal x anual
- Na versão anual, o cartão pode mostrar o valor mensal equivalente, que é o preço anual dividido por 12.
- A economia do anual é calculada a partir dos preços reais: o preço anual é comparado com 12 mensalidades.
  - O percentual é **arredondado para baixo**, então a economia real nunca é menor que a anunciada.
  - Se a diferença for muito pequena, nenhuma economia é exibida.
- O selo **Economize até X%** mostra a **maior** economia entre todos os planos. Cada plano pode ter uma economia diferente.

## Limites do plano
Linhas que aparecem automaticamente no cartão:

| Limite | Como aparece |
|---|---|
| Usuários | **Usuários ilimitados**, **1 usuário** ou **N usuários** |
| Envelopes | **Envelopes ilimitados** ou **N envelopes por mês** |
| WhatsApp | **WhatsApp ilimitado** ou **N mensagens de WhatsApp por mês** |
| SMS | **SMS ilimitado** ou **N SMS por mês** |
| Armazenamento | **Armazenamento ilimitado** (em todos os planos) |

- Envelopes, WhatsApp e SMS são contados **por mês**.
- WhatsApp e SMS referem-se a envios feitos pela plataforma.
- Se o plano **não inclui** WhatsApp ou SMS, a linha correspondente não aparece no cartão.
- No quadro comparativo, cada limite aparece como **Ilimitado**, como um número ou como não incluído.
- **Limites personalizados:** a ODSign pode definir para uma conta limites diferentes dos do plano. Nesse caso, vale o limite personalizado da conta.

## Funcionalidades que dependem do plano
Os nomes abaixo são os do catálogo. No comparativo do site, algumas podem aparecer com outro rótulo.
- Enviar envelopes
- Modelos
- Contatos
- Relatórios
- Webhooks de saída
- Ações em lote
- Código de acesso (assinatura avançada)
- Autenticação por documento pessoal
- Lembretes automáticos
- Conversão DOCX → PDF
- Pastas

Quem decide o que vale, da maior para a menor prioridade:
1. uma liberação ou bloqueio feito pela ODSign **para um usuário específico**;
2. uma liberação ou bloqueio feito **para a conta**;
3. o **plano**;
4. o padrão geral da plataforma.

## Contratação online
- Só pode ser contratado online um plano que esteja à venda, apareça publicamente, permita contratação online e seja pago.
- Ao clicar no botão de contratação:
  - quem ainda não tem conta é levado ao cadastro;
  - quem já tem conta vai para **Plano e cobrança**.
- **O plano só muda depois que o primeiro pagamento é confirmado.** Enquanto isso, o pedido fica aguardando pagamento e a conta continua no plano atual.

## Dúvidas comuns
- **"Paguei, mas meu plano não mudou."** A troca só acontece com o primeiro pagamento confirmado. Verifique o pagamento em **Plano e cobrança**.
- **"O cartão diz que meu plano não inclui uma função, mas eu uso"** (ou o contrário). O cartão mostra o que o plano inclui de forma geral. A ODSign pode ter liberado ou bloqueado essa função para a sua conta ou para o seu usuário, e isso tem prioridade sobre o plano.
- **"Meu limite é diferente do que está no site."** A conta pode ter limites personalizados, que valem no lugar dos limites do plano.
- **"Meu plano não aparece mais no site."** Planos podem sair de venda. Quem já tem o plano continua nele.
- **"A economia do anual parece menor do que eu calculei."** O percentual é arredondado para baixo de propósito.
- **"Meu plano não mostra WhatsApp/SMS."** Esses envios não estão incluídos no seu plano.

## Fora desta referência
- O código desta área não traz o texto exato das mensagens exibidas quando um limite é atingido ou uma função está bloqueada.
- Também não traz o caminho no menu nem as permissões por perfil (administrador, remetente, visualizador) para ver ou contratar planos.
- Para esses casos, encaminhe o cliente ao suporte em vez de supor uma resposta.
