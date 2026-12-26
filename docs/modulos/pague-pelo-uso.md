# Pague pelo uso e excedente

Decisão de 23/12/2026. **Pague pelo uso** é o plano sem mensalidade: todos os recursos, a conta usa no mês e paga depois, só pelos
envelopes enviados. **Excedente** é a opção, desligada por padrão, de um plano com mensalidade continuar enviando depois do limite,
pagando por envelope. Os planos com mensalidade e quem já assina não mudam.

**Situação: ligado para todos na produção em 23/12/2026**, por decisão do dono, com o plano à venda. Ainda não feitos: o pagamento real de
ponta a ponta, a publicação dos textos legais 2.20, a página nova do site, a nota fiscal e o Corporate fora de venda. Num ambiente sem a
migration `2026_12_24_700001`, nada disto age nem consulta as tabelas novas (`UsageBilling::installed` e, nos caminhos de todos,
`UsageBilling::involved`).

## Regras

- **Preços** (`UsagePrice`, Superadmin › Planos › Pague pelo uso): cada envelope paga o preço da faixa em que cai. 1 a 10, R$ 1,99;
  11 a 30, R$ 1,69; 31 a 50, R$ 1,49; do 51 em diante, R$ 1,19. Excedente, R$ 1,99 cada. As contas são em centavos.
- **Grátis:** 5 por mês no primeiro ano, contado do cadastro da conta; trocar de plano não reinicia (`UsageBilling::freeIn`). Eles saem
  antes e não ocupam lugar nas faixas: com 14 enviados, são 9 × R$ 1,99 = R$ 17,91. O mês em que o ano termina ainda é grátis por
  inteiro.
- **Mudar preço:** sempre num dia 1º. Com clientes usando, a tabela em vigor não muda, e a que encarece qualquer envelope precisa de
  30 dias de aviso (Termos, 5.3): ao salvar, os administradores das contas a que ele pesa recebem o e-mail (`AnnounceUsagePrices`), uma
  vez por tabela e valores. Sem ninguém usando, a tabela em vigor ainda pode ser corrigida.
- **Mês:** o de Brasília (`UsageBilling::monthOf`): o envio das 23h59 do dia 31 entra na fatura do mês que termina.
- **Fatura:** abaixo de R$ 5,00 (o mínimo do Asaas no cartão) o valor acumula para a seguinte. Fechada, os números dela não mudam: o
  modelo recusa (`UsageInvoice::FROZEN`), e mudar preços depois não a alcança.
- **Um envelope, uma cobrança:** `usage_records.envelope_id` é único e não depende do envelope existir. Excluir o envelope não o tira da
  fatura, e trocar de plano não muda o regime em que ele saiu.
- **Liberação só por `UsageBilling::offered`:** `FeatureManager::enabled` dá como ligada a chave que o banco ainda não tem, o que cobraria
  de todos antes da migration.
- **Links curtos** (25/12/2026, ligados para todos em 26/12/2026; [`links-curtos.md`](links-curtos.md)): R$ 0,10 por link criado e R$ 1,50 por mês por final personalizado (R$ 5,00 até 31/12/2026), na
  mesma fatura e na mesma tabela de preços, com as mesmas regras de mudança. Eles não ocupam lugar nas faixas nem nos grátis, e um mês só com
  links também tem fatura.
- O plano tem preço zero, mas **não é o gratuito** (`Plan::freeLimited`): não dá nem gasta os dias grátis do Starter e nunca é o plano do
  cadastro.

## Tabelas

| Tabela | O que guarda |
|---|---|
| `usage_prices` | uma tabela de preços por data de início (sempre um dia 1º) |
| `usage_records` | um registro por envelope a cobrar: conta, envelope, tipo (`usage` ou `overage`), mês e hora do envio |
| `short_url_records` | um registro por link curto criado e um por mês de cada final personalizado; só os de quem está no Pague pelo uso (`charged`) vão para a fatura |
| `usage_invoices` | uma fatura por conta, mês e tipo, com a cópia da quantidade, das faixas e dos preços e, em `extras`, dos links curtos |
| `saved_cards` | um cartão por conta: o código do Asaas (cifrado), a bandeira e os 4 últimos dígitos; nunca o número, a validade nem o CVV |

Tudo sai com a exclusão da conta.

## Do envio à cobrança

- **Envio** (`EnvelopeService::send`): o registro nasce na mesma transação do envio, pelas mesmas contas da cota de hoje, também pela API,
  pelos apps e pelo envio em massa. No excedente, só os envelopes depois do limite do plano.
- **Teto das contas novas:** 50 por mês até a primeira fatura paga, no uso e no excedente (`UsageBilling::NEW_ACCOUNT_CAP`). A equipe muda
  o de todas em Superadmin › Planos › Pague pelo uso e, no uso, o de uma conta pelos limites próprios dela. Aparece na contratação. O dos links
  curtos, à parte, é de 100 por mês, somando os finais personalizados.
- **Fechamento** (`UsageClosing`, `billing:usage-close`, todo dia às 0h05 de Brasília): fecha os meses que já viraram; repetir não muda
  nada, e o dia perdido é fechado no seguinte. O envelope registrado depois de o mês dele fechar entra na fatura seguinte. Sem envios nem
  links curtos, não há fatura.
- **Cobrança** (`UsageCharging`, `billing:usage-charge`, a cada 10 minutos, pela fila `ChargeUsageInvoice`): às 9h do dia 1º. Recusada, a
  fatura segue em aberto, o Pix é liberado na hora e o cartão é tentado de novo nos dias 3 e 7, ao trocar de cartão ou quando a pessoa pede.
  Uma fatura é uma cobrança no Asaas, para sempre, achada pela referência antes de criar outra.
- **Sem resposta do Asaas:** ninguém é avisado de recusa. A fatura espera 10 minutos (o dobro a cada falta seguida, até 6 horas) e a tentativa
  seguinte começa pela consulta. Depois de 3 seguidas, a equipe recebe o aviso (`platform.usage`).
- **Atraso:** a mesma regra das mensalidades: aviso por e-mail e, com mais de 15 dias, só o envio para.

## Entrar, sair e excluir (`UsagePlan`, `Erasure`)

| De | Para | O que acontece |
|---|---|---|
| Starter, teste ou envios parados | uso | vale na hora; os enviados no Starter no mês contam nos 5 grátis |
| plano com mensalidade | uso | a renovação para e o uso começa no dia seguinte ao último já pago; até lá se desfaz |
| uso | plano com mensalidade | ao pagar; o que já está na fatura não gasta a cota do plano novo |
| uso | cancelado | a fatura sai no dia 1º; volta ao Starter se ainda tiver dias grátis, senão só os envios param |

Os finais personalizados que passam do que o plano novo inclui ficam pausados, e a pessoa lê isso antes de confirmar. Quem entra no uso já com
finais só os paga a partir do dia 1º seguinte.

Excluir a conta com R$ 5,00 ou mais não cobrados é recusado até a equipe cobrar ou dispensar o valor; abaixo disso, ele é perdoado. A
dispensa fica em Atividades (`usage_forgiven`).

## O que o cliente vê (`UsageScreens`, `UsageController`)

- **Plano e cobrança:** ativar, cancelar, ligar o excedente, cartão e faturas (`Components/Plans/Usage*.vue`). Ativar pede a autorização da
  cobrança e o preço que a pessoa viu: se mudou, nada é ativado. O CPF ou CNPJ que falta na conta vem do titular do cartão.
- **Fatura recusada:** Pix, nova tentativa ou outro cartão, na mesma janela. Antes das 9h do dia 1º, ela ainda não pode ser paga.
- **Menu:** quantos envelopes já estão na fatura do mês, só para quem usa.
- **Início, ao lado do envio:** os envelopes do mês e quanto custam até agora, já sem os grátis; nos planos com limite, "1 de 20 neste mês"
  e, à parte, os excedentes com o valor (`HomeController::usage`). Quem não é
  administrador vê o bloco com um cadeado, sem os números.
- **Início:** uma faixa por vez, nesta ordem: cartão recusado; fatura pronta (até 3 dias depois de fechar); 3, 2 e 1 dias antes de fechar;
  plano mensal mais barato, que nunca é o da própria conta.
- **Avisos do limite:** no 4º envelope do Starter, quem foi liberado lê também sobre o Pague pelo uso. O plano mais barato aparece só nas
  telas: é promocional, e aviso assim não sai por mensagem nem vai ao iPhone.
- **Cartão:** o servidor manda os dados ao Asaas numa única chamada e não os grava. 5 recusas em 1 hora pausam o cadastro.

## Superadmin (`UsageOverview`, `UsageBillingController`)

- **Liberar para uma conta:** Contas e usuários › a conta › Funcionalidades. O plano não aparece nas listas de escolha da equipe
  (`Plan::assignable`): só o próprio cliente ativa, com o cartão dele.
- **Cobranças › Pague pelo uso:** as contas, com o mês em curso, o limite e o cartão; e as faturas em aberto, em atraso e todas, com o
  que houve no cartão e a próxima tentativa.
- **Cobrar no cartão agora:** fora da hora marcada, sem cobrar duas vezes. Recusado, o cliente é avisado.
- **Dispensar fatura:** a cobrança sai do Asaas. A que acabou de ser paga lá, ou que pode ter sido, não é dispensada.
- **Cobrar já o uso** (na conta, aba Cobranças): fecha o mês sem esperar o dia 1º e cobra tudo, para quem vai sair. O que for enviado
  depois entra na fatura seguinte, e os grátis do mês não se repetem.
- **Excluir conta:** com R$ 5,00 ou mais não cobrados, a janela mostra o valor e só exclui dispensando. No lote, essa conta é recusada, com
  o motivo.

## Site e textos

- **O app manda os preços** em `plans.usage` de `/api/public/site` (`PlanCatalog::usage`): só com o plano à venda e as duas funcionalidades
  ligadas para todos. No piloto, com poucas contas, vai null e o site não anuncia nada.
- **No ar desde 23/12/2026** (código do site, na Hostinger): a faixa do Pague pelo uso (`usage-band`) fica acima dos cartões na página de
  planos (`pricing-usage`) e logo abaixo da capa na inicial, num cartão branco com borda (azul só na de
  planos). Ela mostra **um preço só**, o do primeiro envelope, e quanto fica o mês em três quantidades (o fim das três primeiras faixas,
  sem os grátis); nunca a lista "do 1º ao 10º", que ninguém entendia. O preço de cada faixa fica em **Como o preço diminui**, só na página
  de planos, em linguagem comum ("os 10 primeiros", "os 20 seguintes"), assim como a calculadora, as regras de cobrança e o exemplo da
  fatura. Publicada pela chave `pague-pelo-uso` de `published_pages`. Sem `plans.usage`, a faixa
  some e o site volta sozinho à página anterior. Nenhum preço está escrito nela; os textos falam em "primeiro ano", que é o prazo atual
  dos grátis.
- **Central de ajuda:** os artigos `pague-pelo-uso` e `excedente` e os que falam de planos, limites e cobrança, desde 23/12/2026
  (`docs/site-e-ajuda.md`). Mudou uma regra daqui, eles mudam junto.
- **Textos legais para revisão:** [Termos e Política 2.20](../legal/textos-2.20.md).

## Liberação

Feito em 23/12/2026: migration, cache de rotas, telas, filas, as duas funcionalidades ligadas para todos, o plano à venda, o site, a
central de ajuda e o Corporate fora de venda (sem nenhuma conta nele). O plano de começar por poucas contas foi trocado por essa decisão
do dono. Faltam, cada um com o ok dele:

1. **Textos:** Termos e Política 2.20 publicados, com o aviso aos administradores. Até lá, os textos no ar contradizem o recurso.
2. **Pagamento real:** numa conta da casa, com um cartão de verdade, enviar o bastante para passar de R$ 5,00 e usar **Cobrar já o uso**.
   Conferir a cobrança no Asaas, a fatura paga e o aviso.
3. **O primeiro dia 1º** (01/01/2027): fechamento às 0h05 e cobrança às 9h, conferindo as faturas com os envios de cada conta.
4. **Nota fiscal:** à mão até o contador definir.

Para parar: desligar `billing.usage` impede novas ativações, e quem já está no Pague pelo uso segue até cancelar; desligar
`billing.overage` faz os envios voltarem a parar no limite do plano. O que já foi enviado é cobrado do mesmo jeito.

## Testes

`UsagePriceTest`, `UsageSendTest`, `UsageInvoiceTest` (virada do mês, repetição, Asaas fora do ar, resposta perdida, clique duplo),
`UsageScreensTest`, `UsageSuperadminTest`, `TenantIsolationTest` e, no navegador, `tests/Browser/uso.spec.ts`. As contas de teste vêm de
`Tests\Concerns\BillsByUsage`.

## Cobrança no cartão guardado: o que o sandbox do Asaas mostrou (23/12/2026)

`node scripts/asaas-sandbox-cartao.mjs` repete o teste (só sandbox, com dados fictícios; a chave fica fora do repositório). Passaram as
23 conferências. O que elas decidem no desenho:

- **Criar primeiro, cobrar depois:** `POST /payments` com `billingType` CREDIT_CARD e a nossa referência, e então
  `POST /payments/{id}/payWithCreditCard` só com o `creditCardToken`, sem dados do cartão, do titular nem IP. Funciona com valores
  diferentes e também com a cobrança vencida.
- **A recusa deixa a cobrança em aberto**, e a mesma aceita nova tentativa. Com o cartão recusado ao criar, ela nem seria gravada.
- **Pix só depois da recusa:** a cobrança CREDIT_CARD não aceita Pix; `PUT /payments/{id}` para UNDEFINED libera. Na cobrança já vencida,
  esse pedido só é aceito com um vencimento de hoje em diante (`dueDate`); por isso o Pix é liberado já na primeira recusa.
- **Decidir pela situação, nunca pelo erro:** cartão recusado e fatura já paga respondem o mesmo HTTP 400 `invalid_action`.
- **HTTP 500 passageiro:** em cerca de 1 em 20 cobranças criadas como UNDEFINED, com a cobrança em aberto e a 2ª tentativa aprovada;
  nenhuma nas 20 criadas como CREDIT_CARD.
- **Sem resposta, consultar logo não basta:** com a conexão cortada, a cobrança apareceu PENDING e, segundos depois, CONFIRMED. A
  repetição espera, nunca é imediata.
- **O token só paga cobrança do próprio cliente**, e o mínimo no cartão é R$ 5,00.

O que o sandbox não prova: a aceitação dos bancos com cartões de verdade, sem o cliente presente (o pagamento real de ponta a ponta vem
antes da liberação), e a recusa de um cartão que já estava guardado, porque ele barra o cartão de recusa já na hora de guardar.
