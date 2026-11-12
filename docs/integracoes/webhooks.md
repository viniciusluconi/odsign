# Integração Webhooks de saída

Avisa os sistemas dos clientes sobre o ciclo de vida dos envelopes (envio, visualização, assinatura, recusa, anulação e conclusão). Cada conta cadastra seus webhooks em Configurações › API, aba Webhooks (funcionalidade `webhooks` do plano, só administradores da conta; sem ela a aba não aparece); o Superadmin define apenas o tempo limite global em Superadmin › Integrações › Webhooks.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\WebhookDispatcher::envelope($envelope, $evento, $destinatario?)` | monta o payload (`event`, `sent_at`, `envelope{id, subject, status, sent_at, completed_at, final_sha256}`, `recipient{id, name, email, status, routing_order}` ou `null`) e cria uma `WebhookDelivery` por webhook **ativo da conta do envelope** inscrito no evento; enfileira `DeliverWebhook` |
| `App\Jobs\DeliverWebhook` | `POST` JSON na URL, cabeçalhos `X-Signature` (HMAC-SHA256 do corpo exato com o segredo do webhook) e `X-Event`; 3 tentativas com backoff 10 s / 60 s; tempo limite `services.webhooks.timeout` (1–60 s) |
| `App\Support\OutboundUrl` | proteção contra SSRF: esquema, credenciais na URL, resolução do host e IPs públicos; fixa a conexão no IP conferido (`CURLOPT_RESOLVE`) |
| Quem dispara | `EnvelopeService::send` (`envelope.sent`), `EnvelopeService::activateRoutingOrder` (`recipient.sent`), `EnvelopeService::void` (`envelope.voided`), `SigningService::open` (`recipient.delivered` e, na primeira abertura, `envelope.delivered`), `SigningService::finish` (`recipient.signed`), `SigningService::decline` (`recipient.declined` + `envelope.declined`), `CompletionService::complete` (`envelope.completed`) |
| Configurações › API, aba Webhooks (`/configuracoes/api?tab=webhooks`; escrita em `/configuracoes/api/webhooks`; `SettingsController::api/storeWebhook/updateWebhook/destroyWebhook/restoreWebhook/testWebhook`, `Pages/Settings/Api.vue` + `Components/Settings/ApiWebhooks.vue`; o antigo `/configuracoes/webhooks` redireciona) | listar (últimas 10 entregas com situação, HTTP, tentativas e erro), criar, editar (URL, eventos agrupados com a descrição de `OpenApiSpec::EVENT_DESCRIPTIONS`, ativo), excluir com Desfazer, restaurar, testar (`test.ping` síncrono, limite de 10 por minuto); segredo exibido uma vez com Copiar; ações voltam para a aba Webhooks |
| Superadmin › Integrações › Webhooks (`Superadmin\IntegrationController`) | tempo limite global (validado 1–60 s) e teste com o receptor interno `POST /webhooks/teste` (`WebhookTestController`) |
| `App\Services\IntegrationConfigurator` | integração ativa aplica `services.webhooks.timeout` (fallback `WEBHOOK_TIMEOUT` do `.env`, padrão 10 s) |
| Modelos | `Webhook` (`BelongsToAccount`, soft delete, `secret` cifrado e oculto, `events` = lista de `Webhook::EVENTS`), `WebhookDelivery` (`event`, `payload`, `status_code`, `attempts`, `response` até 2000 bytes, `error`, `delivered_at`) |

## Regras importantes

- **Isolamento**: o dispatcher roda sem escopo de tenant (link público, jobs) e filtra explicitamente `account_id` = conta do envelope; webhook sem conta não recebe nada. As telas usam sempre a conta do usuário (usuário sem conta, como o Superadmin da plataforma, recebe 403) e webhook de outra conta dá 404 em editar, testar, excluir e restaurar.
- **Eventos**: só os marcados no webhook (`envelope.sent|delivered|completed|declined|voided`, `recipient.sent|delivered|signed|declined`); lista validada (sem repetidos, ao menos um).
- **Assinatura**: `X-Signature` = `hash_hmac('sha256', corpo, segredo)` sobre exatamente o corpo enviado (JSON sem escapar Unicode nem barras). O segredo (`whsec_` + 32 caracteres) é gerado no cadastro, guardado cifrado, nunca volta nas telas nem nos logs e aparece **uma única vez**, num aviso fixo da página logo após criar (não em toast).
- **SSRF**: URL `http`/`https` de até 255 caracteres, sem usuário/senha; `localhost`/`*.localhost` e hosts que resolvem para IP privado, loopback, link-local/metadados (169.254.169.254), CGNAT (100.64/10), faixas reservadas/documentação, IPv6 local ou IPv4 mapeado são recusados no cadastro, na edição **e de novo em cada entrega** (DNS trocado depois do cadastro). A entrega não segue redirecionamentos e fixa a conexão no IP conferido.
- **Entrega e retentativas**: sucesso = HTTP 2xx (grava `status_code`, `response`, `delivered_at`). Falha HTTP ou de conexão registra o erro e reenfileira com backoff até a 3ª tentativa (a última falha fica registrada, sem ir para `failed_jobs`). Endereço bloqueado não é tentado de novo; host que não resolve é. Entrega já concluída, webhook excluído ou desligado não é (re)enviado; o teste manual (`test.ping`) funciona também com o webhook desligado.
- **Mensagens**: falha de conexão vira "Sem resposta do servidor (tempo limite de N s ou falha de conexão)." (sem a URL nem detalhes do cURL).

## Testes

- `tests/Feature/OutboundWebhookTest.php`: filtro por conta/evento/ativo no dispatcher (inclusive com outro tenant definido), eventos do ciclo de vida (`envelope.sent`, `recipient.sent`, `recipient.delivered`, `envelope.delivered` uma vez), assinatura HMAC sobre o corpo enviado e `X-Event`, sem reentrega após sucesso, falha registrada e backoff até a última tentativa, falha de conexão, redirecionamento não seguido, endereço interno bloqueado na entrega, webhook excluído/desligado, validação do tempo limite global, SSRF no cadastro/edição, segredo exibido uma vez e cifrado, isolamento entre contas, usuário sem conta, permissão e funcionalidade do plano, exclusão com Desfazer, teste manual, classificação de IPs.
- `tests/Feature/WebhookIntegrationTest.php`: receptor de teste interno e teste pelo painel do Superadmin.
- Todos com `Http::fake`/`Http::preventStrayRequests()` e `Queue::fake`; DNS simulado por `OutboundUrl::$resolver`. Nenhuma chamada de rede real.

## Integridade

### Revisão de 10/11/2026 13:24 — status: ÍNTEGRO

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | alta | Dispatcher incluía webhooks com `account_id` nulo (`orWhereNull`): um webhook sem conta recebia eventos (com nome e e-mail de destinatários) de **todas** as contas | filtro só pela conta do envelope; envelope sem conta não dispara |
| 2 | alta | Usuário sem conta (Superadmin da plataforma passa em `account-admin`) via Configurações › Webhooks sem escopo de tenant: listava, editava, testava e excluía webhooks de todas as contas e criava webhook sem conta (que caía no achado 1) | controller usa sempre a conta do usuário (403 sem conta; 404 para webhook de outra conta) e grava `account_id` explicitamente |
| 3 | alta | Sem proteção contra SSRF: URL podia ser `localhost`, IP privado, metadados de nuvem; o teste manual executava a chamada na hora e o cliente HTTP seguia redirecionamentos | `OutboundUrl` no cadastro, na edição e em cada entrega; sem redirecionamentos; conexão fixada no IP conferido; URL só `http/https` sem credenciais |
| 4 | média | Entrega já bem-sucedida podia ser reenviada (job repetido) e webhook excluído/desligado continuava recebendo entregas pendentes e retentativas | job ignora entrega com `delivered_at`, webhook na lixeira ou inativo (exceto `test.ping`) |
| 5 | média | Resposta não-2xx na 3ª tentativa ainda chamava `release()` → o job ia para `failed_jobs` com `MaxAttemptsExceeded` | retentativa só enquanto houver tentativas, igual ao caminho de exceção |
| 6 | média | Evento `envelope.delivered` oferecido na tela, mas nunca disparado | `SigningService::open` dispara na transição enviado → entregue (primeira abertura) |
| 7 | média | Segredo exibido só num toast de sucesso (some antes de copiar) e com os 4 últimos caracteres na listagem (`secret_hint`) | aviso fixo na página uma única vez (`newSecret`); dica removida da listagem |
| 8 | média | Edição sem limite de tamanho e cadastro com `max:500` numa coluna `string(255)`; eventos sem checagem de tipo/repetição | mesmas regras no cadastro e na edição: `max:255`, `url:http,https`, eventos distintos da lista |
| 9 | baixa | Excluir sem Desfazer (padrão do sistema) e texto "eliminado" | soft delete + flash `undo` e rota `settings.webhooks.restore` |
| 10 | baixa | Tempo limite global sem validação (0 ou valores enormes prendiam o worker e a requisição do teste manual) | validação 1–60 s no painel (erro no campo) e limite aplicado na entrega |
| 11 | baixa | Falha de conexão gravava a mensagem crua do cURL (com URL completa) | mensagem clara com o tempo limite |
| 12 | baixa | `DemoSeeder` criava o webhook de demonstração com `array_keys(Webhook::EVENTS)` (índices 0–8 em vez dos nomes) | usa `Webhook::EVENTS` |
| 13 | baixa | Rota de teste manual sem limite de uso | `throttle:10,1` |

**Verificações executadas**: `php artisan test` (161 testes, 18 novos em `OutboundWebhookTest`), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram.

**Observações**
- Não há rotação de segredo: quem perdeu o segredo precisa excluir e recriar o webhook (ver `docs/pendencias.md`).
- Webhooks gravados antes desta revisão com endereço interno passam a falhar na entrega com "A URL aponta para um endereço interno ou reservado."
- O teste do Superadmin (Integrações › Webhooks) continua aceitando qualquer URL, de propósito (receptor interno no próprio host); é área restrita à equipe.
