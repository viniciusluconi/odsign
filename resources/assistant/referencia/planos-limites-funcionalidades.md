# Planos, limites e funcionalidades

## Para que serve
Os planos definem quanto a conta pode usar por mês (envelopes, usuários, WhatsApp e SMS) e quais funcionalidades ficam liberadas. Eles aparecem no site da ODSign e na tela **Plano e cobrança** do app, com as mesmas informações nos dois lugares.

## Como os planos são mostrados
- **Cartão do plano:**
  - Cada plano aparece num cartão com nome, descrição, um selo opcional (por exemplo, de destaque) e uma lista de benefícios.
  - Quando o plano existe nas versões mensal e anual, as duas aparecem no **mesmo cartão**.
- **Preços:**
  - Os preços exibidos já incluem o desconto do plano, quando ele existe. O preço de tabela também pode aparecer.
  - No ciclo anual, o cartão mostra o valor equivalente por mês e quanto você economiza em relação a pagar 12 meses no mensal.
  - A economia é sempre arredondada para baixo.
- **Selo de economia:** o selo **Economize até X%** indica a maior economia do anual entre todos os planos.
- **Botões do cartão:**
  - **Começar grátis**: plano gratuito.
  - **Testar grátis por X dias**: plano pago que oferece teste grátis.
  - **Assinar agora**: demais planos pagos.
  - Alguns planos podem ter um texto de botão próprio.
- **O que o plano tem a mais:** o cartão de cada plano mostra o que ele oferece além do plano anterior. O que vale para todos os planos não se repete nos cartões.

## Limites de cada plano
Cada plano tem quatro limites. Um limite pode ser **ilimitado**, ter **um número definido** ou **não estar incluído** no plano.

| Limite | Como aparece no cartão |
|---|---|
| Envelopes | **Envelopes ilimitados**, **1 envelope por mês** ou **N envelopes por mês** |
| Usuários | **Usuários ilimitados**, **1 usuário** ou **N usuários** |
| WhatsApp | **WhatsApp ilimitado** ou **N mensagens de WhatsApp por mês** |
| SMS | **SMS ilimitado** ou **N SMS por mês** |

- **WhatsApp e SMS não incluídos:** quando o plano não inclui WhatsApp ou SMS, a linha correspondente não aparece no cartão.
- **Armazenamento:** todos os planos mostram **Armazenamento ilimitado**.
- **O que conta como um envelope:** cada envio para assinatura conta um envelope, com quantos documentos e destinatários você precisar.
- **O que conta como mensagem de WhatsApp ou SMS:** convites, lembretes, avisos e códigos (como o token de assinatura) enviados pelo WhatsApp da plataforma ou por SMS.
- **Limite personalizado:** a ODSign pode combinar um limite especial para a sua conta. Nesse caso, ele vale no lugar do limite do plano.

## Comparativo entre planos
O comparativo mostra **apenas o que muda** de um plano para outro.
- Limites que nenhum plano inclui não aparecem.
- Funcionalidades iguais em todos os planos também não aparecem.

As linhas possíveis, por grupo:
- **Uso:** **Envelopes por mês**, **Usuários**, **Mensagens de WhatsApp por mês**, **SMS por mês**, **Armazenamento** (sempre **Ilimitado**).
- **Envio e assinatura:** **Modelos reutilizáveis**, **Envio em massa por planilha**, **Documentos pedidos a quem assina**, **Lembretes automáticos e validade**, **Conversão de Word (DOCX) em PDF**.
- **Segurança:** **Código de acesso para o signatário**.
- **Organização e gestão:** **Pastas**, **Relatórios**, **Ações em lote**.
- **Integrações:** **Webhooks de saída**.

## Incluído em todos os planos
Esta seção reúne o que vale para qualquer plano.

**Destaques do topo:** aparecem só quando valem para todos os planos.
- **Usuários ilimitados**
- **WhatsApp ilimitado**
- **Envelopes ilimitados**
- **SMS ilimitado**
- **Armazenamento ilimitado** (aparece sempre)

**Itens sempre incluídos:**
- **Envio e gestão:**
  - **Envio de documentos para assinatura**
  - **Assinatura pelo computador ou celular** (quem assina não precisa de conta nem de aplicativo)
  - **Papel na assinatura e testemunhas**
  - **Rubrica em todas as páginas**
  - **Contatos**
  - **API REST**
- **Autenticação de quem assina:**
  - **Link pessoal e token por e-mail**
  - **Assinatura manuscrita desenhada na tela**
  - **Documento pessoal pela câmera**
  - **Selfie com documento**
- **Validade e segurança:**
  - **Trilha de assinaturas e comprovante de conclusão**
  - **Selo ICP-Brasil no documento concluído**
  - **Verificação pública por código**

**Formas de entrar no app:** **Entrar com o Google** e **Entrar com código por SMS** também fazem parte de todos os planos.

**Outras funcionalidades:** modelos, pastas, relatórios, webhooks e as demais entram nesta seção quando estão liberadas em todos os planos. Quando não estão, aparecem no comparativo.

## Regras das funcionalidades
- **Envio em massa depende de Modelos:** o **Envio em massa por planilha** só funciona com **Modelos** liberado, porque o envio em massa parte de um modelo. Sem Modelos, o envio em massa fica indisponível, mesmo que apareça no plano.
- **Ajustes especiais:** em casos especiais, a ODSign pode liberar ou bloquear uma funcionalidade para a conta inteira ou para um usuário específico, de forma diferente do plano.
  - O ajuste para um usuário vale acima do ajuste da conta.
  - O ajuste da conta vale acima do plano.

## Plano gratuito
- **Duração:** o plano gratuito de entrada vale por um número de dias definido no plano. Quando esse número não está definido, ele vale **30 dias**. A contagem começa no dia em que a conta entra no plano, e esse dia já conta.
- **Uso único:** o gratuito é concedido **uma única vez por conta**, no cadastro.
  - Ele não renova.
  - Voltar para ele depois não reinicia os dias.
- **Fim do período sem plano pago:**
  1. Novos envios de envelopes, WhatsApp e SMS ficam bloqueados.
  2. Em seguida, a conta é **suspensa até a contratação de um plano pago**.
- **Durante a suspensão:** só o administrador consegue entrar, e apenas para contratar.
- **Reativação:** a conta volta a funcionar sozinha assim que o pagamento é confirmado.

## Teste grátis de plano pago
- **Botão:** alguns planos pagos oferecem teste grátis sem cartão, com o botão **Testar grátis por X dias**. Cada ciclo (mensal ou anual) pode ter um prazo de teste diferente.
- **Limite por conta:** cada conta pode usar **um teste grátis** só.
- **Fim do teste sem assinatura:**
  - A conta continua no plano do teste.
  - Ainda é possível entrar, ver e baixar tudo.
  - Quem já recebeu um envelope consegue terminar de assinar.
  - Não é possível enviar envelopes, WhatsApp ou SMS novos.
  - A conta também pode ser suspensa até a contratação, como no plano gratuito.
- **Volta ao normal:** os envios são liberados assim que uma assinatura entra em vigor.

## Contratar ou trocar de plano
- **Planos disponíveis online:** só aparecem para contratação online os planos pagos que estão à venda.
- **Quando o plano muda:** depois de contratar, o pedido fica aguardando o **primeiro pagamento**. O plano da conta só muda quando esse pagamento é confirmado.

## Cancelamento do plano
- **Até o último dia:** o plano cancelado continua valendo até o último dia do período.
- **Depois do último dia:**
  1. Novos envios de envelopes, WhatsApp e SMS ficam bloqueados.
  2. Em seguida, a conta é suspensa até a contratação de um plano pago.
- **Reativação:** ao pagar um novo plano, a conta reativa sozinha.

## Dúvidas comuns
- **"Não consigo enviar envelopes nem mensagens."** Verifique estas situações, nesta ordem:
  1. O limite do mês foi atingido.
  2. O período gratuito acabou.
  3. O teste grátis terminou sem assinatura.
  4. O plano cancelado chegou ao fim.
  - Nos três últimos casos, a solução é contratar um plano pago.
- **"Contratei, mas o plano não mudou."** O plano só muda depois da confirmação do primeiro pagamento.
- **"Posso usar o plano gratuito de novo?"** Não. Ele vale uma única vez por conta e não renova.
- **"Posso fazer outro teste grátis?"** Não. Cada conta tem direito a um teste.
- **"O envio em massa não aparece para mim."** Ele depende de **Modelos** estar liberado.
- **"Meu plano inclui uma funcionalidade, mas ela não aparece para mim (ou o contrário)."** Pode haver um ajuste especial na sua conta ou no seu usuário. Fale com o atendimento para conferir.
- **"Onde vejo o que o meu plano inclui?"** Na tela **Plano e cobrança**, no cartão do plano, no comparativo e na seção **Incluído em todos os planos**.
