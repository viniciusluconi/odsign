# Integração Asaas (cobranças)

Espelha no Asaas (API v3) as cobranças do Superadmin: clientes, assinaturas dos planos e cobranças avulsas (Pix, boleto, cartão ou "cliente escolhe"). Recebe a situação das cobranças por webhook e suspende/reativa contas por inadimplência. Sem a integração, as cobranças funcionam só localmente (registradas e baixadas à mão).

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Billing\AsaasClient` | cliente HTTP mínimo. `fromConfig()` (config `services.asaas.*`), `configured()`, `baseUrl()` (`production` → `https://api.asaas.com/v3`; qualquer outro valor → `https://api-sandbox.asaas.com/v3`), `testConnection()` (`GET /myAccount`), `createCustomer`, `createSubscription`, `updateSubscription`, `cancelSubscription`, `createPayment`, `cancelPayment`, `receiveInCash`, `subscriptionPayments`. Cabeçalho `access_token`, `connectTimeout` 10 s e `timeout` 20 s. Registrado no container (`AppServiceProvider`) como `AsaasClient::fromConfig()` |
| `App\Services\Billing\BillingService` | `ensureCustomer`, `subscribe`, `oneOff`, `cancelPayment`, `markPaid`, `handleWebhook`, `suspendOverdue` |
| `POST /webhooks/asaas` (`AsaasWebhookController`, rota `webhooks.asaas`) | webhook do Asaas, sem CSRF, cabeçalho `asaas-access-token` |
| `billing:suspend-overdue` (`routes/console.php`) | suspensão diária às 03:00 (`bootstrap/app.php`, `withSchedule`), lê `services.asaas.overdue_days` |
| Superadmin › Cobranças (`/superadmin/cobrancas`, `Superadmin\BillingController`, `Pages/Superadmin/Billing/Index.vue`) | assinaturas (desconto, cortesia, forma de pagamento, 1º vencimento), cobranças avulsas, cancelar, marcar como paga (`receiveInCash`), reenviar link, aba Inadimplência (dias para suspender) |
| Superadmin › Integrações › Asaas (`Superadmin\IntegrationController`, `Pages/Superadmin/Integrations.vue`) | API key, ambiente, token do webhook, dias para suspensão; teste de conexão; URL do webhook para copiar |
| `App\Services\IntegrationConfigurator` | integração ativa no painel sobrescreve o `.env` (`ASAAS_API_KEY`, `ASAAS_ENVIRONMENT`, `ASAAS_WEBHOOK_TOKEN`, `ASAAS_SUSPEND_AFTER_DAYS`) |
| Modelos | `Account` (`asaas_customer_id`, `status`, `suspended_at`, `settings.billing_suspended_at`), `Subscription` (`asaas_subscription_id`, status `active/overdue/canceled/courtesy`), `Payment` (`asaas_payment_id`, status `pending/received/overdue/canceled/refunded`) |

## Regras importantes

- **Valores em reais** (decimal com 2 casas) nos dois lados, sem conversão para centavos; datas `aaaa-mm-dd`. Vencimento "a partir de hoje" e a data da baixa manual usam o fuso de exibição (`Dates::today()`).
- **Credenciais**: cifradas no banco (`encrypted:array`) e mascaradas na tela (`••••` + 4 últimos). Mensagens de erro nunca trazem a API key (o texto é filtrado). Erros HTTP viram mensagens claras: descrição do Asaas (`errors[].description`) ou, sem ela, 401 (API key inválida ou de outro ambiente), 403, 404, 429 e 5xx. Falta de rede ou timeout vira "sem resposta do servidor".
- **Ambiente** validado ao salvar (`sandbox` ou `production`); dias para suspensão inteiro de 0 a 120.
- **Assinatura**: o cliente Asaas é criado uma vez por conta (`externalReference` = id da conta). A nova assinatura é criada no Asaas (`externalReference` `sub:ID`) **antes** de cancelar a anterior lá; se o Asaas recusar, a troca é desfeita (assinatura anterior e plano da conta continuam). Cortesia ou valor efetivo zero não criam assinatura no Asaas.
- **Avulsa**: `externalReference` `pay:ID`; se o Asaas recusar, a cobrança local é removida (nada fica pela metade).
- **Cancelar / marcar como paga**: só cobranças pendentes ou vencidas (pagas, canceladas e estornadas são recusadas no backend e as ações somem do menu).
- **Webhook**:
  - token comparado em tempo constante (`hash_equals`); sem token configurado, tudo é recusado (401);
  - `Tenant::clear()` antes de processar; cobranças e contas são localizadas só pelos ids do Asaas (`asaas_payment_id`, `asaas_subscription_id`, `asaas_customer_id`); a referência `pay:ID`/`sub:ID` (webhook que chega antes de gravarmos o id) só é aceita se o cliente do evento for o da conta dona da cobrança;
  - status: evento `PAYMENT_RECEIVED`/`PAYMENT_CONFIRMED` → paga; `PAYMENT_OVERDUE` → vencida; `PAYMENT_DELETED` (ou `deleted: true`) → cancelada; `PAYMENT_REFUNDED` → estornada; `PAYMENT_RECEIVED_IN_CASH_UNDONE` → pendente. Demais eventos `PAYMENT_*` usam `payment.status`: `PENDING`/`AWAITING_RISK_ANALYSIS` → pendente, `RECEIVED`/`CONFIRMED`/`RECEIVED_IN_CASH`/`DUNNING_RECEIVED` → paga, `OVERDUE`/`DUNNING_REQUESTED` → vencida, `REFUNDED` → estornada, `DELETED` → cancelada; outros (estorno em andamento, chargeback) não mudam o status local;
  - idempotente e resistente a ordem: paga só vira estornada (ou pendente quando a baixa em dinheiro é desfeita), estornada é final e cancelada só volta com `PAYMENT_RESTORED`. Reentregas não duplicam a cobrança (trava por id da cobrança no cache) nem alteram `paid_at`;
  - cobrança desconhecida (ex.: mensalidade gerada pela assinatura) é espelhada como pendente e então recebe o status do evento; eventos que não são `PAYMENT_*`, sem `payment.id`, sem valor/vencimento ou de cliente desconhecido são ignorados com 200 (o Asaas pausa a fila quando recebe erros).
- **Inadimplência**:
  - `overdue_days = 0` desliga. A suspensão atinge contas **ativas** com cobrança vencida há **mais de** N dias (vencimento anterior a hoje − N);
  - nunca suspende a conta da equipe do Superadmin (conta com usuário `is_superadmin`);
  - marca a suspensão automática em `settings.billing_suspended_at` e registra `suspended_overdue` no log.
  - Os dias salvos em Cobranças › Inadimplência valem também com o Asaas desligado (cobranças só locais).
- **Reativação**: quando uma cobrança vencida deixa de estar em aberto (paga pelo webhook ou à mão, cancelada ou com novo vencimento):
  - a assinatura volta a ativa se não restar outra vencida;
  - a conta é reativada (log `reactivated_paid`) se não restar nenhuma vencida e se a suspensão atual foi a automática. Conta suspensa manualmente pelo Superadmin continua suspensa.
- A tela de Cobranças mostra a situação **efetiva** (painel ou `.env`): aviso "Asaas desligado" e dias de suspensão.

## Testes

- `tests/Feature/AsaasIntegrationTest.php`: cliente (sandbox/produção, container, mensagens de erro sem a chave, timeout), teste de conexão pelo painel, validação ao salvar, assinatura/avulsa pelo painel com valores em reais, recusa do Asaas sem efeito parcial, troca de plano, baixa manual/cancelamento só de cobranças em aberto, webhook (token, eventos desconhecidos/malformados, espelhamento único, idempotência, fora de ordem, mapeamento de status, vínculo por referência sem cruzar contas, sem tenant), suspensão (dias, conta paga, conta do Superadmin, limite "mais de N dias") e reativação (só automática, só depois de quitar tudo), agendamento diário.
- `tests/Feature/SuperadminTest.php`: fluxo local de cobranças + webhook + suspensão; cliente no sandbox.
- Todos com `Http::fake` e `Http::preventStrayRequests()`; a API real nunca é chamada.

## Integridade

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
