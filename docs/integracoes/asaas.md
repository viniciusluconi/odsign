# Integração Asaas (cobranças)

Espelha no Asaas (API v3) as cobranças do Superadmin: clientes, assinaturas dos planos e cobranças avulsas (Pix, boleto, cartão ou "cliente escolhe"). Recebe a situação das cobranças por webhook e suspende/reativa contas por inadimplência. Sem a integração, as cobranças funcionam só localmente (registradas e baixadas à mão).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Billing\AsaasClient` | cliente HTTP mínimo. `fromConfig()` (config `services.asaas.*`), `configured()`, `baseUrl()` (`production` → `https://api.asaas.com/v3`; qualquer outro valor → `https://api-sandbox.asaas.com/v3`), `testConnection()` (`GET /myAccount/commercialInfo/`, "Recuperar dados comerciais": `name`/`email` da conta dona da API key), `createCustomer`, `updateCustomer` (`PUT /customers/{id}`), `createSubscription`, `updateSubscription`, `subscriptionsByReference` e `paymentByReference` (o que tem a nossa referência no cliente), `removeSubscription` e `removePayment` (só voltam com o registro fora do Asaas: 404 ou já removido conta como feito), `createPayment`, `updatePayment` (`PUT /payments/{id}`, a anuidade com o mês grátis da indicação), `receiveInCash`, `subscriptionPayments`. Cabeçalho `access_token`, `connectTimeout` 10 s e `timeout` 20 s. Registrado no container (`AppServiceProvider`) como `AsaasClient::fromConfig()` |
| `App\Services\Billing\BillingService` | `ensureCustomer`, `subscribe`, `oneOff`, `cancelPayment`, `markPaid`, `handleWebhook`, `suspendOverdue` |
| `POST /webhooks/asaas` (`AsaasWebhookController`, rota `webhooks.asaas`) | webhook do Asaas, sem CSRF, cabeçalho `asaas-access-token` |
| `billing:suspend-overdue` (`routes/console.php`) | diário às 03:00 (`bootstrap/app.php`, `withSchedule`): marca as cobranças só locais em atraso como vencidas (`BillingService::markLocalOverdue`), confere no Asaas as vencidas e só então suspende ou traz de volta (`suspendOverdue`, lê `services.asaas.overdue_days`) |
| `billing:pending-orders` (`routes/console.php`) | de hora em hora (`BillingService::sweepOrders`): confere de novo os pedidos e as avulsas que ficaram sem resposta do Asaas, o pedido vencido e o da conta suspensa (já pago, com o aviso perdido, o plano entra em vigor) e cancela, aqui e lá, os pedidos não pagos 7 dias depois do vencimento (`ORDER_DAYS`) |
| Superadmin › Cobranças (`/superadmin/cobrancas`, `Superadmin\BillingController`, `Pages/Superadmin/Billing/Index.vue`) | assinaturas (desconto, cortesia, forma de pagamento, 1º vencimento), cobranças avulsas, cancelar, marcar como paga (`receiveInCash`), reenviar link, aba Inadimplência (dias para suspender) |
| Superadmin › Integrações › Asaas (`Superadmin\IntegrationController`, `Pages/Superadmin/Integrations.vue`) | API key, ambiente, token do webhook, dias para suspensão; teste de conexão; URL do webhook para copiar |
| `App\Services\IntegrationConfigurator` | integração ativa no painel sobrescreve o `.env` (`ASAAS_API_KEY`, `ASAAS_ENVIRONMENT`, `ASAAS_WEBHOOK_TOKEN`, `ASAAS_SUSPEND_AFTER_DAYS`) |
| Contratação online (página de pagamento própria) | `CheckoutController::payment/pay/status/coupon`, rotas `settings.plan.payment` (GET `/configuracoes/plano/pagamento?plano=&cupom=`), `settings.plan.checkout` (POST JSON, `throttle:10,1`, campo `coupon`), `settings.plan.coupon` (POST JSON, `throttle:20,1`: confere o cupom para o plano) e `settings.plan.payment.status` (GET JSON `?pedido=`); tela `Pages/Settings/Checkout.vue`, utilitários `lib/card.ts` e `lib/document.ts`, logotipos das bandeiras em `public/img/card-brands/` (CC0) |
| Modelos | `Account` (`asaas_customer_id`, `status`, `suspended_at`, `settings.billing_suspended_at`; `subscription` = assinatura em vigor, `pendingSubscription` = pedido da contratação online), `Subscription` (`asaas_subscription_id`, status `active/overdue/canceled/courtesy/pending`, `next_due_date` = próximo vencimento; `value` = preço de tabela, `discount` = desconto total por ciclo, `coupon_id`/`coupon_discount` = o cupom e a parte dele), `Payment` (`asaas_payment_id`, `asaas_reference` = a referência da avulsa mandada ao Asaas, status `pending/received/overdue/canceled/refunded`), `Coupon` e `CouponRedemption` (cupons de desconto, `App\Services\Billing\Coupons`) |

## Regras importantes

- **Valores em reais** (decimal com 2 casas) nos dois lados, sem conversão para centavos; datas `aaaa-mm-dd`. Vencimento "a partir de hoje" e a data da baixa manual usam o fuso de exibição (`Dates::today()`). A data de pagamento do webhook (`paymentDate`/`clientPaymentDate`, dia no Brasil) vira `paid_at` no início desse dia no fuso de exibição (hoje = agora), nunca 00:00 UTC (que em Brasília seria o dia anterior). "Recebido no mês" em Cobranças conta o mês do fuso de exibição.
- **Credenciais**: cifradas no banco (`encrypted:array`) e mascaradas na tela (`••••` + 4 últimos, só acima de 8 caracteres). Mensagens de erro nunca trazem a API key (o texto é filtrado). Erros HTTP viram mensagens claras: descrição do Asaas (`errors[].description`) ou, sem ela, 401 (API key inválida ou de outro ambiente), 403, 404, 429 e 5xx. Falta de rede ou timeout vira "sem resposta do servidor".
- **Ambiente** validado ao salvar (`sandbox` ou `production`); dias para suspensão inteiro de 0 a 120.
- **Sem resposta do Asaas** (tempo esgotado, rede ou 5xx ao criar uma assinatura ou uma cobrança, `AsaasUncertainException`): nunca é recusa nem confirmação. O registro local fica, com a referência que foi mandada (`sub:ID` na assinatura, `pay:ID` na avulsa), e o Asaas é consultado por ela (`GET /subscriptions` ou `GET /payments` com `customer` e `externalReference`): na hora e, se ainda não der para saber, antes de qualquer outra tentativa. Achou → grava o id e segue; o Asaas diz que não conhece, 3 minutos depois (`CONFIRM_MINUTES`) → o pedido não chegou lá. Só a recusa (4xx) desfaz o registro local. Toda cobrança da conta (contratação online, assinatura e avulsa pelo painel) roda sob a mesma trava, uma por vez (`checkout:ID da conta`).
- **Cliente**: criado uma vez por conta (`externalReference` = id da conta). O nome, o CPF ou CNPJ e o e-mail de cobrança acompanham os da conta, de onde quer que eles mudem (Configurações, Superadmin, página de pagamento): a troca vai pela fila (`App\Jobs\SyncAsaasCustomer`, `PUT /customers/{id}`) e nunca impede de salvar. Só vai o que está preenchido; recusado pelo Asaas, fica no log.
- **Assinatura**: pelo painel, a nova assinatura nasce como pedido (`pending`), é criada no Asaas (`externalReference` `sub:ID`) e só então entra em vigor no lugar da anterior, que sai lá e aqui junto com o pedido pendente da contratação online. Se o Asaas recusar, nada muda (assinatura anterior, plano da conta e pedido pendente continuam); sem resposta, também nada muda na conta, a tentativa fica à vista em Cobranças › Assinaturas (**Sem resposta do Asaas**) e repetir confere essa antes. Pedido do cliente que acabou de ser pago ativa o plano dele e para a troca, com o aviso. Ao alterar uma assinatura na tela, o plano (pelo id) e a forma de pagamento atuais vêm preenchidos. Cortesia ou valor efetivo zero não criam assinatura no Asaas.
- **Assinatura em vigor** (`Account::subscription`): a mais recente que não é pedido pendente **nem cancelada**. Pedido cancelado (troca de forma de pagamento, desistência, tentativa no cartão descartada) nunca vale. **Uma por conta**: a troca pelo painel (`subscribe`) e a ativação do pedido pago (`activatePending`) cancelam todas as outras em vigor, aqui e, pela fila, no Asaas (`retireOthers`). A avulsa fica ligada à assinatura em vigor.
- **Tirar do Asaas** (`App\Jobs\CancelAsaasSubscription`): assinatura cancelada aqui só conta como fora de lá quando o Asaas confirma; 404 ou já removida também é confirmação. Sem isso, a fila tenta de novo por cerca de dois dias, e a tela de quem cancelou um pedido diz que a cobrança ainda pode chegar. **Com a integração desligada** (23/12/2026, `App\Jobs\Concerns\WaitsForAsaas`), a remoção espera ela voltar, quanto tempo for: o trabalho volta para a fila de hora em hora, sem gastar essas tentativas, e a equipe recebe o aviso **Cancelamentos esperando o Asaas** (`platform.asaas`, um por semana). Vale para tudo o que sai por aqui: pedido, plano trocado, fim do plano cancelado, cobrança avulsa e conta excluída. Antes de remover, o job confere se ela não voltou a valer aqui. **Rede de segurança** no webhook (`isStray`/`stopStray`): cobrança em aberto de uma assinatura com a nossa referência (`sub:ID`) e de um cliente daqui, mas cancelada, trocada, repetida ou de um pedido que não existe mais, manda essa assinatura para a remoção (10 minutos depois, uma vez por hora) e nem é espelhada aqui: dela, só contam o que foi pago e, das cobranças que já estavam aqui, a exclusão e o estorno. A criada à mão no painel do Asaas, sem a nossa referência, continua como estava.
- **Próximo vencimento** (`subscriptions.next_due_date`): nasce no 1º vencimento e acompanha as mensalidades que o Asaas diz serem da assinatura (`payment.subscription` = `asaas_subscription_id`, assinatura ativa ou inadimplente): em aberto com vencimento posterior → esse vencimento; paga → um ciclo depois do vencimento dela (mês ou ano, sem passar do fim do mês). Só avança (reentrega e evento atrasado não voltam a data); avulsas ligadas à assinatura não mexem. É o que aparece em Plano e cobrança, na visão 360 da conta, em Cobranças › Assinaturas (e no "Alterar").
- **Avulsa**: `externalReference` `pay:ID`, guardada em `payments.asaas_reference` antes da chamada (nula nas mensalidades e nas cobranças só daqui); se o Asaas recusar, a cobrança local é removida (nada fica pela metade). Sem resposta, ela fica em Cobranças › Faturas com **Sem resposta do Asaas**: criar a mesma de novo (conta, valor, vencimento, descrição e forma) confere essa em vez de gerar outra, e só depois disso dá para cancelar ou dar baixa. Enquanto o Asaas não confirma, ela não vence, não gera lembrete nem suspende a conta, e a rotina de hora em hora a procura de novo. Aqui ela também fica ligada à assinatura, mas nunca conta como mensalidade (`Payment::isFee`): nem para o mês grátis e a vez da indicação, nem como renovação no relatório Origem, nem como cobrada sozinha no cartão (recebe o lembrete).
- **Cancelamento pelo cliente e desfazer** (13/11/2026, `App\Services\Billing\PlanCancellation`, botões **Cancelar plano** e **Desfazer cancelamento** em Configurações › Plano e cobrança, só administradores e nunca no "acessar como"). Cancelar vale para assinatura paga em vigor (ativa ou inadimplente; não cortesia, teste ou pedido) e com renovação: lista as cobranças em aberto da assinatura (`GET /subscriptions/{id}/payments?status=PENDING` e `?status=OVERDUE`, o filtro documentado), deixa a assinatura **inativa** (`PUT /subscriptions/{id}` com `status: INACTIVE`: para de gerar cobranças e mantém as existentes) e exclui essas cobranças (`DELETE /payments/{id}`; o Asaas gera a mensalidade 40 dias antes do vencimento, então no mensal sempre há uma). Inativa, e não removida, para o desfazer manter a mesma assinatura e o cartão. Assinatura sem o id do Asaas é procurada antes pela referência: só não há o que parar se o Asaas não a conhece, e com a integração desligada não dá para saber: nada muda, e a tela diz isso. Sem resposta, confere com `GET` (`status`, `deleted`); se não inativou, nada muda e a pessoa tenta de novo. A que não existe mais lá (404) conta como parada. Cobrança que não saiu fica para a limpeza diária. Aqui: `canceled_at`, `ends_at` = o próximo vencimento (o período pago vai até ele, inclusive; com a mensalidade vencida, hoje), as cobranças excluídas viram canceladas e as avulsas, que aqui também ficam ligadas à assinatura, continuam valendo; um pedido aguardando pagamento é cancelado junto. A assinatura segue **ativa** até `ends_at`; mensalidade paga mesmo assim estende `ends_at` (`trackNextDue`). **Desfazer** (até `ends_at`): exclui alguma cobrança que tenha sobrado e reativa a mesma assinatura (`status: ACTIVE` com `nextDueDate` = `ends_at`, ou hoje). Recusa do Asaas (4xx, `AsaasRequestException::refused`: mudar o vencimento de assinatura no cartão exige a tokenização habilitada na conta Asaas; ou a assinatura não existe mais): entra uma assinatura nova com o mesmo valor e vencimento (`externalReference` `sub:ID`; no cartão, `UNDEFINED`, com o link para pagar, e a mensagem diz isso) e a antiga é removida; sem resposta (0, 5xx), nada muda, e tentar de novo usa a que a tentativa anterior tenha criado (a mesma referência), em vez de outra. `billing:canceled-plans` (09:00 de Brasília) limpa as assinaturas inativas e avisa 3 dias antes (`billing.plan_ending`, uma vez por cancelamento: `ending_reminded_at`); à meia-noite do dia seguinte ao último (`--end-only`), encerra, com o aviso às 9h (`billing.plan_ended`): remove a assinatura do Asaas (pela fila), plano gratuito só com os dias grátis valendo (`TrialService::freePlanFor`), senão suspensa aguardando plano (motivo `canceled`); até ele rodar, `Account::canceledPlanEnded()` zera os envios. Avisos: `billing.plan_canceled` (obrigatório no sino dos outros administradores; e-mail para todos, como comprovante), `billing.plan_resumed`, `platform.plan_canceled` e `platform.plan_resumed` (equipe de cobranças), com a chave de "uma vez" por cancelamento. Mesmo plano antes do fim: a página de pagamento recusa e manda desfazer o cancelamento; outro plano troca na hora, como sempre.
- **Conta excluída** (exclusão definitiva, 02/12/2026, Superadmin › Clientes › Contas, `App\Services\Erasure::account`): a conta sai com as assinaturas e as cobranças locais, e a própria transação confere no fim que ela saiu mesmo. Só então os arquivos são apagados e, pela fila, saem do Asaas as assinaturas que têm `asaas_subscription_id` (também as já canceladas aqui, cuja remoção lá pode ainda estar na fila) e as cobranças em aberto, avulsas inclusive (`App\Jobs\CancelAsaasSubscription` e `CancelAsaasPayment`, 7 tentativas em cerca de dois dias; a já removida lá conta como pronta, e a cobrança paga nesse meio tempo fica). Com a integração desligada, os jobs esperam ela voltar, e a equipe é avisada; uma falha lá nunca impede a exclusão. Se a conta não sair do banco, nada é apagado nem cancelado, e a tela mostra o erro.
- **Cancelar / marcar como paga**: só cobranças pendentes ou vencidas (pagas, canceladas e estornadas são recusadas no backend e as ações somem do menu). Com a integração desligada, valem aqui, e a mensagem diz o que falta lá: a cancelada sai do Asaas quando ela voltar; a marcada como paga segue em aberto, e a equipe dá baixa nela também no painel do Asaas.
- **Webhook**:
  - token comparado em tempo constante (`hash_equals`); sem token configurado, tudo é recusado (401). Aviso recusado de uma cobrança daqui (23/12/2026, `BillingService::webhookRefused`) quer dizer que os pagamentos pararam de entrar: fica uma linha no log, sem o token, e a equipe recebe **O Asaas não consegue avisar os pagamentos** (`platform.asaas`), no máximo uma vez por dia. O que não é de nenhuma conta fica só nos registros de acesso. Depois de acertar o token, reative no painel do Asaas a fila de webhooks, se ela parou: ele entrega o que ficou guardado;
  - `Tenant::clear()` antes de processar; cobranças e contas são localizadas só pelos ids do Asaas (`asaas_payment_id`, `asaas_subscription_id`, `asaas_customer_id`); a referência `pay:ID`/`sub:ID` (webhook que chega antes de gravarmos o id) só é aceita se o cliente do evento for o da conta dona da cobrança;
  - status: evento `PAYMENT_RECEIVED`/`PAYMENT_CONFIRMED` → paga; `PAYMENT_OVERDUE` → vencida; `PAYMENT_DELETED` (ou `deleted: true`, a não ser que o evento diga que ela foi paga) → cancelada; `PAYMENT_REFUNDED` → estornada; `PAYMENT_RECEIVED_IN_CASH_UNDONE` → pendente. Demais eventos `PAYMENT_*` usam `payment.status`: `PENDING`/`AWAITING_RISK_ANALYSIS` → pendente, `RECEIVED`/`CONFIRMED`/`RECEIVED_IN_CASH`/`DUNNING_RECEIVED` → paga, `OVERDUE`/`DUNNING_REQUESTED` → vencida, `REFUNDED` → estornada, `DELETED` → cancelada; outros (estorno em andamento, chargeback) não mudam o status local;
  - idempotente e resistente a ordem: paga só vira estornada (ou pendente quando a baixa em dinheiro é desfeita), estornada é final e cancelada só volta com `PAYMENT_RESTORED` ou quando foi paga. Reentregas não duplicam a cobrança (trava por id da cobrança no cache) nem alteram `paid_at`;
  - tudo o que um evento muda (cobrança, pedido, assinatura anterior, plano e situação da conta) vale junto, numa transação com a conta travada (`Account::lockForBilling`, a mesma trava do cancelamento, do fim do plano, do teste e dos dias grátis e da suspensão por atraso): interrompido no meio, nada fica pela metade, e a entrega seguinte, ou a consulta da página de pagamento, faz tudo. A cobrança já paga cujo pedido continua em aberto é terminada do mesmo jeito. Avisos, medição, cupom e indicação rodam num ponto de retorno próprio (`aside`): uma falha neles vai para o log e o pagamento segue;
  - cobrança desconhecida (ex.: mensalidade gerada pela assinatura) é espelhada como pendente e então recebe o status do evento; eventos que não são `PAYMENT_*`, sem `payment.id`, sem valor/vencimento ou de cliente desconhecido são ignorados com 200 (o Asaas pausa a fila quando recebe erros).
- **Inadimplência**:
  - `overdue_days = 0` desliga. A suspensão atinge contas **ativas** com cobrança vencida há **mais de** N dias (vencimento anterior a hoje − N);
  - só conta o que a conta deve (`Payment::owed`, o mesmo critério da suspensão, da reativação, do aviso de cobrança vencida, dos lembretes por SMS e do filtro Inadimplentes): fora a cobrança de pedido ainda não pago (contratação online abandonada) e a mensalidade de assinatura já cancelada; a avulsa conta sempre, também depois de trocar de plano;
  - nunca suspende a conta da equipe do Superadmin (conta com usuário `is_superadmin`);
  - **antes de suspender, a cobrança é conferida no Asaas** (23/12/2026, `GET /payments/{id}`), porque o aviso do pagamento pode não ter chegado. A resposta é gravada como o webhook gravaria: a paga fica paga, com tudo o que isso muda, e a conta não é suspensa; a excluída, a que mudou de vencimento ou a que está em contestação também não suspendem; a que segue em aberto suspende. A cobrança que só existe aqui vale como está;
  - sem resposta do Asaas, com a chave recusada, com a cobrança desconhecida lá ou com a integração desligada, nada muda nessa conta, e a rotina tenta de novo na noite seguinte. Depois de 3 faltas de resposta seguidas (`UNANSWERED`), ou com a chave recusada, ela para de perguntar no dia. Se no segundo dia ainda não deu para saber, a equipe recebe o aviso (`platform.asaas`) com quantas contas esperam, desde quando e o que fazer, e de novo a cada semana enquanto durar (`PlatformAlerts::overdueUnconfirmed`);
  - as outras rotinas que suspendem por falta de plano (fim dos dias grátis, do teste e do plano cancelado) conferem antes o pedido em aberto da conta (`BillingService::confirmOrder`): já pago, o plano entra em vigor; sem resposta, a conta fica para a rotina seguinte;
  - confere de novo cada conta, com ela travada, antes de suspender: a cobrança paga enquanto a rotina roda não suspende;
  - marca a suspensão automática em `settings.billing_suspended_at` e registra `suspended_overdue` no log, no histórico da própria conta (visão 360), como o `reactivated_paid`.
  - Os dias salvos em Cobranças › Inadimplência valem também com o Asaas desligado, para as cobranças só locais (as que estão no Asaas esperam a conferência). Como nenhum webhook avisa o vencimento delas, o comando diário primeiro marca como **vencidas** as cobranças sem `asaas_payment_id` pendentes com vencimento anterior a hoje (fuso de exibição), e a assinatura ativa delas como inadimplente, mesmo com `overdue_days = 0`. As cobranças do Asaas só passam a vencidas pelo webhook.
- **Reativação**: quando uma cobrança vencida deixa de estar em aberto (paga pelo webhook ou à mão, cancelada ou com novo vencimento):
  - a assinatura volta a ativa se não restar outra vencida;
  - a conta é reativada (log `reactivated_paid`) se não restar nenhuma vencida que conte e se a suspensão atual foi a automática. Conta suspensa manualmente pelo Superadmin continua suspensa: suspender ou reativar à mão (menu da conta, lote ou edição, `Account::setStatusByTeam`) apaga as marcas das suspensões automáticas, a por atraso e a de quem aguarda um plano, e aí só a equipe desfaz.
  - quem já está suspenso por atraso também é conferido no Asaas todo dia, mesmo com `overdue_days = 0`: se pagou, volta, ainda que o aviso não tenha chegado.
  - Reativar à mão uma conta que ainda tem cobrança vencida há mais de N dias não a livra: o agendador a suspende de novo na madrugada seguinte. Cancele a cobrança ou dê baixa nela.
- A tela de Cobranças mostra a situação **efetiva** (painel ou `.env`): aviso "Asaas desligado" e dias de suspensão.

## Contratação online (página de pagamento própria, 11/11/2026)

Referência de desenho: checkout de página única com resumo do pedido fixo (padrão do Stripe Checkout e do checkout inline
do Paddle), em página e não em modal (cartão + titular + Pix/boleto não cabem bem numa janela e a página pode ser
retomada). Campos do cartão na ordem número → validade → CVV → nome (Baymard), máscara com espaços e bandeira detectada.

- **Fluxo**: Plano e cobrança › Contratar → `/configuracoes/plano/pagamento?plano=ID`. Sem `plano`, retoma o pedido
  pendente (Pix/boleto já gerado). "Pagar agora" (alerta e tabela de cobranças) leva à mesma página. O pedido já feito
  abre e pode ser pago mesmo que o plano saia de venda depois (`onSale` falso: só pagar ou cancelar, sem outra forma).
- **O valor confirmado é o cobrado**: a página manda o total que mostrou (`total`); se o preço ou o desconto mudou com ela
  aberta, nada é criado (`PriceChangedException`, 422 em `errors.total`), e a página recarrega os valores para a pessoa
  confirmar de novo. No chat do atendimento, o preço entra na prévia: mudou, a prévia não vale mais.
- **Data da renovação**: vem pronta do servidor, por plano e forma (`renewals`), pela mesma conta da cobrança
  (`BillingService::firstDue` e `nextDue`): um mês ou um ano depois do 1º vencimento, sem passar do fim do mês.
- **Formas** (`BillingService::checkout($account, $plan, CREDIT_CARD|PIX|BOLETO, $card, $remoteIp)`): assinatura no Asaas
  com `billingType` da forma escolhida (não mais `UNDEFINED`), 1ª cobrança hoje (boleto: hoje + 3 dias).
  - **Cartão, sem tokenização**: `createCardSubscription` envia `creditCard` (`holderName`, `number`, `expiryMonth`,
    `expiryYear`, `ccv`), `creditCardHolderInfo` (`name`, `email` do usuário, `cpfCnpj`, `postalCode`, `addressNumber`,
    `phone`/`mobilePhone` sem o 55) e `remoteIp` (IP do pagador, `trustProxies`). Timeout de 60 s (recomendação do
    Asaas). O Asaas valida e cobra na hora; a 1ª cobrança é espelhada em seguida e, `CONFIRMED`, ativa o plano.
    **Nada do cartão é gravado**: nem número/CVV (só passam na requisição JSON, fora da sessão, `dontFlash` em
    `bootstrap/app.php`), nem o `creditCardToken` que o Asaas devolve (só o id da assinatura é lido). A página limpa
    número, validade e CVV da memória depois do envio.
  - **Recusa** (HTTP 400/422): nada é criado; a mensagem do Asaas aparece sem o prefixo técnico, com orientação. 5 recusas
    por conta em 1 h pausam o cartão (`RateLimiter`, 429); Pix e boleto seguem liberados. Desde 20/11/2026, só a recusa
    dos dados conta para a pausa e dispara o aviso `card_declined`: chave inválida (401/403), registro de outro ambiente
    (404), limite de requisições (429), falta de rede e 5xx mostram "Não foi possível processar o pagamento agora. Tente
    de novo em alguns minutos.", sem orientação de cartão.
  - **CPF ou CNPJ**: informado na página de pagamento para uma conta cujo cliente do Asaas já existia (criado sem
    documento), vai também para o cliente antes da cobrança (`PUT /customers/{id}`, `BillingService::syncCustomer`); falha
    não impede nada (a cobrança devolve o erro do Asaas, se houver).
  - **Sem resposta** (em qualquer forma, `AsaasUncertainException`): a assinatura pode ter sido criada (e o cartão, cobrado).
    Ela é procurada na hora pela referência; sem achar, o pedido fica pendente sem id remoto, a página espera (no cartão,
    "Confirmando…"; no Pix e no boleto, o aviso de que o código aparece ali) e consulta a situação; `reconcile` procura
    de novo: achou → grava o id e espelha a cobrança; o Asaas não conhece depois de 3 min → descarta o pedido (nada foi
    cobrado). Enquanto não se sabe, nova tentativa e cancelar são recusados com "aguarde". O webhook que chega antes da
    consulta também grava o id (`findSubscription`), porque é por ele que a cobrança para depois.
  - **Pix**: `GET /payments/{id}/pixQrCode` (imagem base64 + copia e cola + validade), em cache por 10 min.
  - **Boleto**: `GET /payments/{id}/identificationField` + `bankSlipUrl` de `GET /payments/{id}`, em cache por 1 h.
- **Um pedido por vez**: `checkout` roda sob a trava `checkout:ID da conta` (150 s; o envio seguinte espera até
  `services.asaas.checkout_lock_wait`, 10 s, e depois recebe "aguarde"), então dois envios simultâneos não criam dois
  pedidos nem duas assinaturas no Asaas; a ativação do pedido pago cancela qualquer outro pedido da conta que tenha
  sobrado (aqui e no Asaas). Mesmo plano e mesma forma (Pix/boleto) com cobrança em aberto reaproveita a cobrança; outra
  forma ou plano cancela o pedido anterior. **Antes de trocar ou cancelar um pedido, ele é conferido no Asaas**, em
  qualquer forma (`confirmPending`), porque o Pix ou o boleto pode já ter sido pago com o webhook atrasado: pago → o plano
  dele é ativado, nada mais é cobrado (`OrderPaidException`) e a página diz isso; sem resposta → a troca espera ("Tente de
  novo em alguns minutos"), e o cancelamento segue, porque o que for pago depois vale (abaixo); o que ainda não se sabe se
  chegou ao Asaas → "aguarde". Se o Asaas não responder à remoção, ou se a integração estiver desligada, o pedido sai aqui, a
  fila continua até ele sair de lá e a mensagem diz isso. Pedido no cartão com a 1ª cobrança ainda pendente não é substituído
  nos primeiros 10 min (para não cancelar uma cobrança que a operadora ainda vai aprovar). No boleto, a página de pagamento e
  Plano e cobrança dizem para quem já pagou aguardar a compensação.
- **Pedido não pago termina sozinho**: 7 dias depois do vencimento da 1ª cobrança (o Pix vence no dia; o boleto, em 3 dias),
  a rotina `billing:pending-orders` o cancela aqui e no Asaas (log `checkout_expired`), porque a assinatura dele geraria uma
  cobrança por mês. Antes, confere se ele foi pago; sem resposta do Asaas, fica para a hora seguinte. Um pedido vencido há
  mais tempo que isso nunca é reaproveitado: quem volta depois recebe uma cobrança nova. Pago mesmo assim, vale a regra abaixo.
- **Pagamento feito sempre vale ou vira um aviso para a equipe** (`activatePending`, `reviewPayment`):
  - pago depois de o pedido ter sido trocado ou cancelado (o boleto que compensa em até 3 dias úteis): se a conta não tem
    outro plano pago em vigor, aquele pedido é ativado pelo período pago, a contar do pagamento, **sem renovação** (a
    assinatura dele saiu do Asaas), e o aviso diz até quando; **Desfazer cancelamento** o renova. O pedido de outro plano feito
    depois dele continua em aberto e, pago, troca o plano; o do mesmo plano sai;
  - nos demais casos (a conta já tem outro plano pago, a mensalidade é de um plano já encerrado, a cobrança foi cancelada ou
    o pedido não existe mais aqui), o pagamento é registrado, fica no log `checkout_paid_after_cancel` e a equipe de cobranças
    recebe **Pagamento para conferir** (`platform.payment_review`), com o valor, para devolver ou acertar com o cliente;
  - ao ativar um pedido, as mensalidades dele que venceram antes de o plano valer saem, aqui e no Asaas: não são dívida.
- **Situação** (`status`, consultada pela página a cada 3–15 s): `refreshPending` atualiza pelo Asaas no máximo a cada
  15 s por pedido, então funciona mesmo sem webhook. Estados: `paid`, `awaiting`, `processing`, `canceled`. Só pedidos
  da própria conta (404 para outras).
- Renovações pendentes (mensalidades) continuam com o link da cobrança do Asaas na tabela de cobranças.
- **Cupom de desconto** (14/11/2026, `App\Services\Billing\Coupons`, cadastro em Superadmin › Planos › Cupons; regras
  de negócio em `docs/estrategia-comercial.md`, seção 6, item 7). Na página de pagamento, **Tenho um cupom de desconto**
  abre o campo; **Aplicar** chama `settings.plan.coupon`, que confere código (maiúsculas ou minúsculas), ativo, vigência,
  uma vez por conta, plano (o anual ligado a um mensal conta como o mensal), ciclo, limite de usos e o mínimo de
  R$ 5,00 por cobrança, e devolve os valores. O link `/contratar/{plano}?cupom=CODIGO` leva o código até a página, que
  aplica ao abrir. O pagamento manda `coupon`; `checkout` confere de novo antes de substituir um pedido em aberto
  (recusado, nada muda e o erro volta no campo, `errors.coupon`) e outra vez sob a trava do cupom (`coupon:ID`) na hora
  de criar o pedido, contando os pedidos de outras contas aguardando pagamento há até 7 dias (`Coupons::HOLD_DAYS`):
  dois pedidos simultâneos não passam do limite. O pedido grava `value` (tabela), `discount` (plano + cupom),
  `coupon_id` e `coupon_discount` (o cupom incide sobre o preço já com o desconto do plano, em centavos) e o Asaas recebe
  o **valor final** na assinatura, com a descrição "Plano X (20% de desconto, cupom CODIGO de 10%)": todas as
  renovações saem com ele, sem o campo `discount` do Asaas (desconto condicionado ao pagamento até alguns dias antes
  do vencimento, que se perde com atraso). Reaproveitar o Pix/boleto em aberto exige o mesmo cupom. O uso (`coupon_redemptions`, único por conta e
  cupom) só é gravado quando a 1ª cobrança é paga (`activatePending` → `Coupons::redeem`, que nunca impede a ativação),
  com o log `coupon_redeemed` e, se fechou o limite, o aviso `platform.coupon_exhausted`. Cancelar e desfazer mantêm
  a mesma assinatura (e o valor: a assinatura nova do desfazer recusado usa `effectiveValue()`); trocar de plano ou de
  ciclo é um pedido novo, sem o cupom.

## Testes

- `tests/Feature/AsaasNoAnswerTest.php`: o Asaas de mentira com estado (`tests/Support/FakeAsaas.php`, com os dias passando em `tests/Concerns/BillsWithAsaas.php`) perde respostas: pedido no Pix, no boleto e no cartão, pelo chat do atendimento, cancelar e desfazer o plano, assinatura e avulsa pelo painel, sempre com uma cobrança só no fim.
- `tests/Feature/PaymentAlwaysCountsTest.php`: pago com o webhook atrasado antes de trocar ou cancelar, boleto pago depois do cartão ou da troca, cobrança já excluída e paga, avisos para a equipe só quando cabem, eventos repetidos, fora de ordem e interrompidos no meio, e as mensalidades de antes do plano.
- `tests/Feature/UnpaidOrdersTest.php`: pedido não pago que termina sozinho, conferência antes de cancelar, volta meses depois, lembretes só do que é devido e a busca de hora em hora do que ficou sem resposta.
- `tests/Feature/AsaasCustomerTest.php`: nome, documento e e-mail de cobrança trocados na conta chegam ao cliente do Asaas, pela fila.
- `tests/Feature/PaymentPageTest.php`: valor confirmado igual ao cobrado (com e sem cupom, e no chat), data da renovação nas três formas e pedido de um plano que saiu de venda.
- `tests/Feature/AccountSuspensionTest.php`: suspensão feita pela equipe não desfeita por pagamento, nos três caminhos do Superadmin, e a rotina de atraso com o pagamento, ou a equipe, chegando no meio.
- `tests/Feature/OverdueConfirmationTest.php`: a conferência antes de suspender (paga, excluída, com outro vencimento, em contestação, em aberto, desconhecida, sem resposta e com a integração desligada), quem pagou depois de suspenso, o pedido já pago no fim dos dias grátis, do teste e do plano, os avisos à equipe sem repetição e o webhook recusado.
- `tests/Feature/AsaasOffTest.php`: cancelar com a integração desligada, em cada caminho (pedido, plano trocado, avulsa, conta excluída, fim do plano, mês grátis), e tudo saindo do Asaas quando ela volta.
- `tests/Feature/CheckoutTest.php`: página de pagamento (Pix com QR Code, boleto com linha digitável e PDF, cartão enviado sem token e nada gravado em banco/log/sessão, próximo vencimento um ano depois do plano anual pago, recusa sem efeito e pausa após recusas, cartão sem resposta não repetido e conferido por referência, descarte após 3 min, isolamento entre contas, só administradores; desde 20/11/2026, envios simultâneos da mesma conta sob a trava, pedido que sobrou cancelado ao ativar outro, cancelar pedido no cartão sem resposta conferindo antes, falhas que não são do cartão sem contar como recusa e com texto genérico, plano na lixeira, documento enviado ao cliente já existente e entrada pelo site só para administradores e planos à venda). Vencimentos comparados com o dia de Brasília (`Dates::today()`), não com o de UTC.
- `tests/Feature/AsaasIntegrationTest.php`: cliente (sandbox/produção, container, mensagens de erro sem a chave, timeout), teste de conexão pelo painel (`/myAccount/commercialInfo/`), validação ao salvar, assinatura/avulsa pelo painel com valores em reais, recusa do Asaas sem efeito parcial, troca de plano, baixa manual/cancelamento só de cobranças em aberto, webhook (token, eventos desconhecidos/malformados, espelhamento único, idempotência, fora de ordem, mapeamento de status, vínculo por referência sem cruzar contas, sem tenant), suspensão (dias, conta paga, conta do Superadmin, limite "mais de N dias", cobranças só locais marcadas como vencidas) e reativação (só automática, só depois de quitar tudo, sem contar a cobrança de pedido abandonado), pedido pendente preservado quando o Asaas recusa a assinatura, pedido cancelado nunca como assinatura em vigor (ativação do pedido pago, troca pelo painel e avulsa), uma assinatura em vigor por conta mesmo com duplicadas, próximo vencimento acompanhando as mensalidades, suspensão/reativação no histórico da própria conta, datas no fuso de exibição (dia do pagamento, recebido no mês), agendamento diário.
- `tests/Feature/CouponTest.php`: cadastro dos cupons no Superadmin (validações, código e desconto fixos, exclusão definitiva, permissão de Planos), conferência de cada regra na página de pagamento e pelo link `?cupom=`, valor final no Asaas e nas renovações, uso só com o pagamento, vaga segura pelo pedido (e devolvida ao cancelar, e solta depois de 7 dias), aviso de esgotado uma vez por limite, recusas sem efeito (cupom desligado antes de pagar, cartão recusado), teste grátis, cancelar e desfazer com o cupom, e troca de plano sem ele.
- `tests/Feature/SuperadminTest.php`: fluxo local de cobranças + webhook + suspensão; cliente no sandbox.
- Todos com `Http::fake` e `Http::preventStrayRequests()`; a API real nunca é chamada.

## Integridade

### Revisão de 11/11/2026 22:26 — status: ÍNTEGRO

Conferidos: `AsaasClient` (sandbox/produção, `connectTimeout` 10 s / `timeout` 20 s e 60 s no cartão, cabeçalhos `access_token` e `User-Agent`, mensagens de erro claras e sem a API key, falta de rede/5xx como incerto só no cartão), webhook (token em tempo constante, recusa sem token configurado, `Tenant::clear()`, cobranças e contas localizadas só pelos ids do Asaas e pela referência com o mesmo cliente, idempotência e ordem, eventos desconhecidos ou malformados com 200), mapeamento de status, valores em reais (o Asaas trabalha em reais: nenhuma conversão para centavos), datas de vencimento no fuso de exibição, configurador (painel > `.env`), salvar/testar a integração (segredos mascarados), suspensão/reativação e todos os pontos que usam a assinatura da conta (Cobranças, contratação online, visão 360, Plano e cobrança). A verificação começou com 2 testes falhando (item 7).

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | **Cobrança dupla.** `Account::subscription` (assinatura em vigor) aceitava qualquer status exceto `pending`; o pedido da contratação online cancelado (trocar Pix por boleto, desistir, cartão descartado) tem id maior e passava a ser a "assinatura em vigor". Ao pagar o novo pedido (`activatePending`) ou trocar o plano pelo painel (`subscribe`), a assinatura que valia de fato não era cancelada, nem aqui nem no Asaas, e o cliente seguia cobrado pelas duas. Também: visão 360 e Plano e cobrança mostravam "sem assinatura"/"Cancelada", e a avulsa ficava ligada ao pedido cancelado (paga, gerava o falso aviso `checkout_paid_after_cancel`) | relação exclui `pending` e `canceled`; `subscribe` e `activatePending` cancelam todas as outras em vigor, aqui e no Asaas (`retireOthers`/`cancelRemote`), o que também resolve duplicadas que tenham sobrado |
| 2 | média | A reativação contava a cobrança vencida de pedido ainda não pago, que a suspensão ignora: a conta suspensa que quitava a dívida real continuava suspensa | mesmo critério nos dois lados (`countingOverdue`) |
| 3 | média | O próximo vencimento da assinatura nunca avançava: ficava no 1º vencimento para sempre (depois de pagar o plano anual, Plano e cobrança mostrava "Próximo vencimento: hoje"; em Cobranças, "Alterar" vinha com data passada e era recusado) | acompanha as mensalidades que o Asaas diz serem da assinatura (`trackNextDue`), só avançando |
| 4 | média | Teste de conexão em `GET /myAccount`, que não consta da referência da API v3 (pendência das duas revisões anteriores): com chave válida podia responder 404 ("registro não encontrado") | `GET /myAccount/commercialInfo/` ("Recuperar dados comerciais"), que devolve `name` e `email` |
| 5 | baixa | `suspended_overdue` e `reactivated_paid` (alvo: a conta) iam para a conta de quem agiu (a do Superadmin, na baixa manual) ou para nenhuma (agendador, webhook) e não apareciam na visão 360 da conta | `ActivityLog::record` usa o id da própria conta quando ela é o alvo |
| 6 | baixa | "Alterar" assinatura em Cobranças achava o plano pelo nome (nomes de plano podem se repetir) e podia pré-selecionar outro plano | `plan_id` enviado pela tela e usado |
| 7 | baixa | Testes do Pix e do boleto (`CheckoutTest`) comparavam o vencimento com o dia em UTC: falhavam entre 21h e 24h de Brasília (o código usa o dia de Brasília, corretamente) | comparação com `Dates::today()` |

**Testes novos/ajustados**: `AsaasIntegrationTest` — pedido cancelado nunca é a assinatura em vigor (webhook do pedido pago cancela `sub_old` no Asaas; troca pelo painel; avulsa ligada à assinatura certa), uma assinatura em vigor por conta mesmo com duplicadas, próximo vencimento (paga, reentrega, mensalidade seguinte, vencimento adiado, avulsa sem efeito, anual pago), cobrança de pedido abandonado não impede a reativação, suspensão/reativação no histórico da própria conta, teste de conexão no novo endpoint. `CheckoutTest` — vencimentos no dia de Brasília e próximo vencimento depois do cartão aprovado. Todos com `Http::fake`/`Http::preventStrayRequests()`.

**Verificações executadas**: `php artisan test` (375 testes: 374 passaram, 1 ignorado), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram.

**Observações**
- Confirmar `GET /myAccount/commercialInfo/` com uma API key sandbox real junto com o restante da pendência (`docs/pendencias.md`).
- Conta que tenha ficado com duas assinaturas ativas antes desta revisão (Cobranças › Assinaturas com duas linhas "Ativa" da mesma conta): a próxima troca de plano ou ativação de pedido cancela a sobra aqui e no Asaas. Para resolver na hora, use "Alterar" na assinatura certa mantendo plano, valor e vencimento (a troca cancela todas as outras em vigor, aqui e no Asaas).
- Trocar o ambiente (sandbox ↔ produção) com contas já vinculadas: os ids de cliente, assinatura e cobrança gravados são do outro ambiente e o Asaas os recusa com mensagem clara. Não troque de ambiente com clientes reais vinculados.

### Revisão de 11/11/2026 18:45 — status: ÍNTEGRO

Conferidos de novo: `AsaasClient` (sandbox/produção, `connectTimeout` 10 s / `timeout` 20 s, mensagens de erro sem a API key), webhook (token em tempo constante, recusa sem token, `Tenant::clear()`, modelos `Payment`/`Subscription` sem escopo de tenant e localizados só pelos ids do Asaas, idempotência e ordem, eventos desconhecidos com 200), mapeamento de status, valores em reais, configurador (painel > `.env`), salvar/testar a integração (segredos mascarados, `credentials` fora do log de atividades) e suspensão/reativação.

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | Cobranças só locais (Asaas desligado) nunca passavam a **vencidas**: só o webhook muda o status para `overdue`, então a suspensão por inadimplência nunca atingia essas contas, embora a tela e a documentação dissessem que os dias "valem também com o Asaas desligado" | `BillingService::markLocalOverdue()` (chamado no início de `suspendOverdue`, pelo comando diário): pendentes sem `asaas_payment_id` com vencimento anterior a hoje → vencidas, assinatura ativa → inadimplente; a baixa manual reativa como antes |
| 2 | média | `subscribe` cancelava o pedido pendente da contratação online (aqui e no Asaas) **antes** de o Asaas aceitar a nova assinatura: com a recusa, a troca era desfeita mas o pedido do cliente já estava cancelado | pedido pendente cancelado só depois que a nova assinatura foi aceita |
| 3 | baixa | `paid_at` do webhook gravava a data `aaaa-mm-dd` como 00:00 UTC (21:00 do dia anterior em Brasília) | início do dia no fuso de exibição (hoje = agora) |
| 4 | baixa | "Recebido no mês" em Cobranças contava pelo mês em UTC (pagamento das 21h–24h do último dia caía no mês seguinte) | início do mês no fuso de exibição |
| 5 | baixa | Na tela de Cobranças, "Alterar" assinatura voltava a forma de pagamento para "Cliente escolhe"; erros de desconto e forma de pagamento não apareciam | forma atual enviada e preenchida; erros exibidos nos campos |

**Testes novos/ajustados** (`tests/Feature/AsaasIntegrationTest.php`): cobranças locais vencidas e suspensão sem Asaas (inclusive com 0 dias; cobrança do Asaas não é tocada; reativação pela baixa manual), recusa do Asaas mantém o pedido pendente (sem DELETE) e aceite o cancela, "recebido no mês" no fuso de exibição, dia do pagamento do webhook no fuso de Brasília. Todos com `Http::fake`/`Http::preventStrayRequests()`.

**Verificações executadas**: `php artisan test` (350 passaram, 1 ignorado), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram.

**Observações**
- Continua pendente validar com uma API key sandbox real (`docs/pendencias.md`).
- O agendador roda às 03:00 no fuso do app (UTC), ou seja, 00:00 em Brasília: a marcação de vencidas usa o "hoje" do fuso de exibição, então a cobrança que vence num dia vira vencida na madrugada seguinte.

### Revisão de 10/11/2026 11:25 — status: ÍNTEGRO

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | `BillingService` injetado pelo container (controllers de Cobranças e comando `billing:suspend-overdue`) recebia um `AsaasClient` **sem chave**: o container resolvia `?AsaasClient` com `new AsaasClient(null, null)` e as telas nunca falavam com o Asaas | binding `AsaasClient::fromConfig()` no `AppServiceProvider`; teste pelo painel |
| 2 | alta | Webhook de cobrança desconhecida com evento sem status fixo (ex.: `PAYMENT_CREATED` da mensalidade) gravava `status = NULL` → erro 500 (e o Asaas pausa a fila) | cobrança espelhada já como `pending`; status vem do evento ou de `payment.status` |
| 3 | alta | Sem idempotência de status: `PAYMENT_OVERDUE` atrasado depois de `PAYMENT_RECEIVED` voltava a cobrança para vencida e a assinatura para inadimplente; reentrega sobrescrevia `paid_at` | regras de transição (paga/estornada/cancelada protegidas) e efeitos só quando o status muda; trava por cobrança contra entregas simultâneas |
| 4 | alta | Pagamento reativava **qualquer** conta suspensa, inclusive suspensa manualmente pelo Superadmin | marca `settings.billing_suspended_at`; só a suspensão automática é desfeita |
| 5 | alta | Suspensão automática podia atingir a conta da equipe do Superadmin | contas com usuário `is_superadmin` ficam fora |
| 6 | média | Webhook antes de gravarmos o id do Asaas (corrida na criação) duplicava a cobrança avulsa | vínculo por `externalReference` `pay:ID`/`sub:ID`, exigindo o mesmo cliente da conta |
| 7 | média | Payload malformado (`payment` não-objeto, sem `id`, sem valor/vencimento) causava erro 500 | validação e ignorar com 200 |
| 8 | média | Timeout/falha de rede (`ConnectionException`) não era `RuntimeException` → erro 500 nas telas; 401 sem corpo virava só "HTTP 401" | conversão para mensagens claras, `connectTimeout` 10 s, chave filtrada das mensagens |
| 9 | média | Assinatura: assinatura anterior cancelada no Asaas e troca local feita mesmo quando a nova era recusada; avulsa recusada deixava cobrança local órfã | ordem segura (cria a nova, depois cancela a anterior) e desfazer em caso de recusa; cliente criado antes |
| 10 | média | Marcar como paga/cancelar aceitava cobranças pagas, canceladas ou estornadas (POST direto; menu mostrava as ações para estornadas) | recusado no backend; menu mostra só para pendentes/vencidas |
| 11 | média | Dias de suspensão salvos em Cobranças não valiam com o Asaas desligado (configurador só lia integração ativa), embora a tela mostrasse "após N dias" | configurador aplica `overdue_days` do registro mesmo desligado; tela mostra a configuração efetiva |
| 12 | média | Webhook `PAYMENT_OVERDUE` de cobrança de assinatura cancelada a reabria como inadimplente; assinatura voltava a ativa mesmo com outra mensalidade vencida | só ativa → inadimplente; volta a ativa só sem outras vencidas |
| 13 | baixa | "Vencida há mais de N dias" suspendia já no N-ésimo dia (`<=`) e com data em UTC | vencimento anterior a hoje − N, no fuso de exibição |
| 14 | baixa | Ambiente e dias da integração sem validação (valor inválido caía no sandbox em silêncio); erros não apareciam na tela | validação `sandbox/production` e 0–120, erro exibido nos campos |
| 15 | baixa | Aba Faturas sem pílula "Estornadas" (contadas em "Todas", mas sem filtro) | pílula adicionada |
| 16 | baixa | Teste antigo de cobrança local podia chamar a API real se o `.env` do host tivesse `ASAAS_API_KEY` | chave anulada e `Http::preventStrayRequests()` |

**Verificações executadas**: `php artisan test` (99 testes, 18 novos em `AsaasIntegrationTest`), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram.

**Observações**
- Ainda falta validar com uma API key sandbox real (ver `docs/pendencias.md`), em especial `GET /myAccount` no teste de conexão e a `externalReference` herdada pelas mensalidades.
- Contas suspensas automaticamente antes desta revisão não têm a marca `billing_suspended_at`: reative-as à mão se for o caso.
- Eventos `SUBSCRIPTION_*` são ignorados: a assinatura local é a fonte da verdade.
