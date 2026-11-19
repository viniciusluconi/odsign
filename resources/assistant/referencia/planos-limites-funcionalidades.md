# Planos, limites e funcionalidades

## Para que serve
Mostra os planos disponíveis, o que cada um inclui (limites mensais e funcionalidades) e as regras do plano gratuito, do teste grátis e do fim de um plano. Preços, limites, textos e funcionalidades vêm do cadastro de planos do ODSign. Consulte sempre a tela ou o site para ver valores e números atuais.

## Onde fica
- No app: **Configurações › Plano e cobrança**.
- No site do ODSign, na página de planos, com os mesmos cartões e o mesmo comparativo.

## Cartões dos planos
Cada cartão junta o plano mensal e o anual correspondente. Ele pode mostrar:
- **Nome**, descrição, selo de destaque e lista de benefícios.
- **Preço por ciclo (mensal ou anual):**
  - O preço exibido já tem o desconto do plano. O preço de tabela pode aparecer ao lado.
  - No anual, aparece também o valor equivalente por mês.
- **Economia do anual:** percentual e valor economizados em relação a 12 meses do mensal.
  - O percentual é arredondado para baixo e nunca promete mais do que o cliente realmente economiza.
  - Quando a conta fecha certinho, aparece também quantos meses saem "de graça".
  - No topo pode aparecer o selo **Economize até X%**, com a maior economia entre os planos.
- **Limites do plano**, gerados automaticamente a partir do cadastro:
  - **Usuários ilimitados**, **1 usuário** ou **N usuários**.
  - **Envelopes ilimitados** ou **N envelopes por mês**.
  - **WhatsApp ilimitado** ou **N mensagens de WhatsApp por mês**. A linha não aparece se o plano não inclui WhatsApp.
  - **SMS ilimitado** ou **N SMS por mês**. A linha não aparece se o plano não inclui SMS.
  - **Armazenamento ilimitado**.
- **Tudo do plano anterior, e mais:** lista só as funcionalidades que este plano tem e o anterior não tem.
- **Botão de contratação**, com um destes textos:
  - **Começar grátis**, no plano gratuito.
  - **Testar grátis por X dias**, quando o plano pago oferece teste.
  - **Assinar agora**, nos demais casos.
  - Um texto próprio definido para aquele plano.

## Comparativo de planos
Mostra apenas o que muda de um plano para outro. Está organizado nestes grupos:
- **Uso:**
  - **Envelopes por mês**, **Usuários**, **Mensagens de WhatsApp por mês**, **SMS por mês** e **Armazenamento** (**Ilimitado**).
  - Um limite que nenhum plano inclui não aparece, por exemplo SMS quando nenhum plano tem SMS.
- **Envio e assinatura:** **Modelos reutilizáveis**, **Envio em massa por planilha**, **Documentos pedidos a quem assina**, **Lembretes automáticos e validade** e **Conversão de Word (DOCX) em PDF**.
- **Segurança:** **Código de acesso para o signatário**.
- **Organização e gestão:** **Pastas**, **Relatórios** e **Ações em lote**.
- **Integrações:** **Webhooks de saída**.

Uma funcionalidade igual em todos os planos sai do comparativo e vai para **Incluído em todos os planos**.

## Incluído em todos os planos
**Destaques do topo.** Cada destaque só aparece quando vale para todos os planos:
- **Usuários ilimitados**
- **WhatsApp ilimitado**
- **Envelopes ilimitados**
- **SMS ilimitado**
- **Armazenamento ilimitado**

**Envio e gestão:**
- **Envio de documentos para assinatura**
- **Assinatura pelo computador ou celular**: quem assina não precisa de conta nem de aplicativo.
- **Papel na assinatura e testemunhas**
- **Rubrica em todas as páginas**
- **Contatos**
- **API REST**
- As funcionalidades que estiverem ligadas em todos os planos, como modelos, lembretes, pastas, relatórios e webhooks.

**Autenticação de quem assina:**
- **Link pessoal e token por e-mail**: código de 6 dígitos enviado ao e-mail.
- **Assinatura manuscrita desenhada na tela**
- **Documento pessoal pela câmera**
- **Selfie com documento**
- **Código de acesso**, quando estiver em todos os planos.

**Validade e segurança:**
- **Trilha de assinaturas e comprovante de conclusão**: IP, data e hora, e-mail e hash de cada etapa.
- **Selo ICP-Brasil no documento concluído**
- **Verificação pública por código**

## Funcionalidades presentes em qualquer plano
Estas fazem parte do produto e não mudam de um plano para outro:
- Enviar envelopes
- Contatos
- Autenticação por documento pessoal
- Autenticação por selfie com documento
- Entrar com o Google
- Entrar com código por SMS

## Funcionalidades que variam por plano
- Modelos
- Envio em massa por planilha
- Relatórios
- Webhooks de saída
- Ações em lote
- Código de acesso (assinatura avançada)
- Lembretes automáticos
- Conversão DOCX → PDF
- Pastas
- Documentos pedidos a quem assina

**Dependência:** o **Envio em massa por planilha** só funciona com **Modelos** ligado, porque o envio em massa parte de um modelo. Sem Modelos, o envio em massa fica indisponível mesmo que o plano o inclua.

**Casos especiais:** a equipe do ODSign pode ligar ou desligar uma funcionalidade para uma conta inteira ou para um usuário específico. Por isso o que aparece no app pode ser diferente do cartão do plano.

## Limites mensais
- **Envelopes:** cada envio para assinatura conta um envelope, com quantos documentos e destinatários forem necessários.
- **Usuários:** pessoas da equipe com acesso à conta.
- **WhatsApp e SMS:** contam os convites, lembretes, avisos e códigos (como o token de assinatura) enviados pela plataforma.
  - Se a linha não aparece no plano, o canal não está incluído.
- **Limite personalizado:** a equipe do ODSign pode definir limites próprios para uma conta. Eles valem no lugar dos limites do plano.

## Plano gratuito de entrada ("Experimente grátis")
- Vale por um número de dias, que aparece no cartão do plano.
  - A contagem começa no dia da entrada no plano, e esse primeiro dia conta.
  - Os dias restantes contam o dia de hoje: no último dia, falta 1.
- Só pode ser usado no cadastro e uma vez por conta. Ele não renova, nem se a conta voltar para ele depois.
- Quando o período acaba sem um plano pago:
  - Nenhum envelope, WhatsApp ou SMS novo é enviado.
  - Em seguida, a conta é suspensa até a contratação de um plano pago.

## Teste grátis de plano pago
- Alguns planos pagos oferecem teste grátis sem cartão. O botão mostra **Testar grátis por X dias**.
- É permitido um teste grátis por conta, mesmo que ele já tenha terminado.
- Quando o teste acaba sem assinatura:
  - A conta continua com acesso para entrar, ver e baixar tudo.
  - Quem já recebeu um envelope consegue terminar de assinar.
  - Não é possível enviar envelopes, WhatsApp ou SMS novos até assinar um plano pago.
  - A conta pode ser suspensa aguardando a contratação.

## Contratação e troca de plano
- O botão do cartão leva à contratação. Quem ainda não tem conta passa pelo cadastro. Quem já tem vai para **Plano e cobrança**.
- Na contratação online, o plano só muda depois que o primeiro pagamento é confirmado.
- Alguns planos podem não estar disponíveis para contratação online.
- Aplicativos conectados à conta são avisados quando o plano, os limites ou a situação da conta mudam.

## Cancelamento do plano
- O plano cancelado continua valendo até o último dia do período.
- Depois do último dia, nada novo é enviado e a conta é suspensa até a contratação de um plano pago.

## Conta suspensa aguardando plano
- Acontece no fim do período grátis, no fim do teste sem assinatura ou no fim de um plano cancelado.
- Durante a suspensão, apenas o **administrador** consegue entrar, e somente para contratar um plano.
- A conta é reativada sozinha quando o pagamento é confirmado.

## Dúvidas comuns
- **"Não acho tal recurso no cartão do plano."** Ele provavelmente está em **Incluído em todos os planos**. Os cartões não repetem o que todos os planos têm.
- **"Meu plano inclui envio em massa, mas não funciona."** Confira se **Modelos** está disponível para a conta. O envio em massa depende dele.
- **"Não aparece WhatsApp ou SMS no meu plano."** Esse canal não está incluído no plano.
- **"Posso usar o plano grátis ou o teste de novo?"** Não. Cada um vale uma vez por conta.
- **"Contratei, mas o plano não mudou."** O plano só muda depois que o primeiro pagamento é confirmado.
- **"Meu teste acabou. Quem recebeu meu documento ainda pode assinar?"** Sim. Só os envios novos ficam bloqueados até contratar.
- **"Envelope com vários documentos conta mais de um?"** Não. Cada envio conta um envelope.
- **"Vejo um recurso que outra conta do mesmo plano não tem, ou o contrário."** Pode ser um ajuste especial feito pela equipe do ODSign para aquela conta ou usuário.
