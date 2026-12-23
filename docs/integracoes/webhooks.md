# Integração Webhooks de saída

Avisa os sistemas dos clientes sobre o ciclo de vida dos envelopes (envio, visualização, assinatura, recusa, anulação e conclusão). Cada conta cadastra seus webhooks em Configurações › API e automações, aba Webhooks (funcionalidade `webhooks` do plano, só administradores da conta; sem ela a aba não aparece); o Superadmin define apenas o tempo limite global em Superadmin › Integrações › Webhooks.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\WebhookDispatcher::envelope($envelope, $evento, $destinatario?)` | monta o payload (`event`, `sent_at`, `envelope{id, subject, status, sent_at, completed_at, final_sha256}`, `recipient{id, name, email, status, routing_order}` ou `null`) e cria uma `WebhookDelivery` por webhook **ativo da conta do envelope** inscrito no evento, só com a funcionalidade `webhooks` valendo para a conta (`FeatureManager::enabledForAccount`); enfileira `DeliverWebhook`; falha ao enfileirar nunca interrompe quem disparou |
| `App\Jobs\DeliverWebhook` | `POST` JSON na URL, cabeçalhos `X-Signature` (HMAC-SHA256 do corpo exato com o segredo do webhook), `X-Event` e `X-Delivery` (id da entrega); tentativas por 6 horas, com intervalos crescentes (`DeliverWebhook::INTERVALS`); tempo limite `services.webhooks.timeout` (1–60 s); job com `timeout` 75 s (acima do HTTP, abaixo do `retry_after` da fila); guarda só os 2000 primeiros bytes da resposta, em UTF-8 válido. Sai pela fila `webhooks` (`App\Support\Queues`, 23/12/2026), a última do processo que atende também a `default` e a `slow` |
| `App\Support\OutboundUrl` | proteção contra SSRF: esquema, credenciais na URL, resolução do host e IPs públicos; fixa a conexão no IP conferido (`CURLOPT_RESOLVE`). O endereço é escrito de um jeito só (`normalize`: host em minúsculas e sem o ponto final) para ser guardado, conferido, fixado e chamado (22/12/2026) |
| Quem dispara | `EnvelopeService::send` (`envelope.sent`), `EnvelopeService::activateRoutingOrder` (`recipient.sent`), `EnvelopeService::void` (`envelope.voided`), `SigningService::open` (`recipient.delivered` e, na primeira abertura, `envelope.delivered`), `SigningService::finish` (`recipient.signed`), `SigningService::decline` (`recipient.declined` + `envelope.declined`), `CompletionService::complete` (`envelope.completed`) |
| Configurações › API e automações, aba Webhooks (`/configuracoes/api?tab=webhooks`; escrita em `/configuracoes/api/webhooks`; `SettingsController::api/storeWebhook/updateWebhook/destroyWebhook/testWebhook`, `Pages/Settings/Api.vue` + `Components/Settings/ApiWebhooks.vue`; o antigo `/configuracoes/webhooks` redireciona) | listar (últimas 10 entregas com situação, HTTP, tentativas e erro), criar, editar (URL, eventos agrupados com a descrição de `OpenApiSpec::EVENT_DESCRIPTIONS`, ativo), excluir (de vez, com confirmação antes, desde 02/12/2026; sai com as entregas), testar (`test.ping` síncrono, limite de 10 por minuto); segredo exibido uma vez com Copiar; ações voltam para a aba Webhooks |
| Superadmin › Integrações › Webhooks (`Superadmin\IntegrationController`) | tempo limite global (validado 1–60 s) e teste com o receptor interno `POST /webhooks/teste` (`WebhookTestController`) |
| `App\Services\IntegrationConfigurator` | integração ativa aplica `services.webhooks.timeout` (fallback `WEBHOOK_TIMEOUT` do `.env`, padrão 10 s) |
| Modelos | `Webhook` (`BelongsToAccount`, exclusão definitiva, `secret` cifrado e oculto, `events` = lista de `Webhook::EVENTS`), `WebhookDelivery` (`event`, `payload`, `status_code`, `attempts`, `response` até 2000 bytes, `error`, `delivered_at`) |

Os eventos do aplicativo (aplicativos conectados pelo OAuth, [oauth.md](oauth.md)) usam o mesmo dispatcher, a mesma tabela de entregas (`webhook_deliveries.oauth_connection_id`, sem `webhook_id`) e o mesmo job, com a URL e o segredo do aplicativo, em qualquer plano.

## Regras importantes

- **Isolamento**: o dispatcher roda sem escopo de tenant (link público, jobs) e filtra explicitamente `account_id` = conta do envelope; webhook sem conta não recebe nada. As telas usam sempre a conta do usuário (usuário sem conta, como o Superadmin da plataforma, recebe 403) e webhook de outra conta dá 404 em editar, testar e excluir.
- **Funcionalidade do plano**: as entregas seguem a funcionalidade `webhooks` **da conta** (override da conta > plano > padrão global; override de usuário não vale, porque o webhook é da conta inteira). Conta cujo plano deixou de incluir webhooks (ou bloqueada pelo Superadmin) não recebe mais entregas, nem dos webhooks já cadastrados, que ficam guardados e voltam a receber quando a funcionalidade volta.
- **Falhas não interrompem o fluxo**: erro ao gravar a entrega ou ao enfileirar (banco ou fila fora do ar) fica no log (envelope, evento e classe do erro, sem o corpo) e não impede o envio, a abertura, a assinatura, a recusa, a anulação nem a conclusão; um webhook com problema não impede os outros da conta.
- **Eventos**: só os marcados no webhook (`envelope.sent|delivered|completed|declined|voided`, `recipient.sent|delivered|signed|declined`); lista validada (sem repetidos, ao menos um).
- **Assinatura**: `X-Signature` = `hash_hmac('sha256', corpo, segredo)` sobre exatamente o corpo enviado (JSON sem escapar Unicode nem barras). O segredo (`whsec_` + 32 caracteres) é gerado no cadastro, guardado cifrado, nunca volta nas telas nem nos logs e aparece **uma única vez**, num aviso fixo da página logo após criar (não em toast).
- **Repetição**: uma nova tentativa leva o mesmo corpo e o mesmo `X-Delivery` (o id da `WebhookDelivery`, 23/12/2026, como já era nos eventos do aplicativo). Quem recebe guarda os já processados e responde 2xx à repetição: a primeira tentativa pode ter chegado sem que a resposta voltasse a tempo. O botão Testar manda um id novo a cada clique.
- **SSRF**: URL `http`/`https` de até 255 caracteres, sem usuário/senha; `localhost`/`*.localhost` e hosts que resolvem para IP privado, loopback, link-local/metadados (169.254.169.254), CGNAT (100.64/10), faixas reservadas/documentação, IPv6 local ou IPv4 mapeado são recusados no cadastro, na edição **e de novo em cada entrega** (DNS trocado depois do cadastro). A entrega não segue redirecionamentos e fixa a conexão no IP conferido.
  Desde 22/12/2026, também o multicast e, no IPv6, tudo o que não é endereço da internet (`2000::/3`), como as faixas que
  levam um IPv4 dentro (`::/96`, `64:ff9b::/96`).
- **Entrega e retentativas**: sucesso = HTTP 2xx (grava `status_code`, `response`, `delivered_at`). Da resposta, só os 2000 primeiros bytes são lidos e gravados, com bytes fora do UTF-8 trocados (resposta em Latin-1 ou binária não impede a gravação no MySQL nem gera reentrega). Falha HTTP ou de conexão registra o erro e tenta de novo **por 6 horas** desde o evento (23/12/2026, `GIVE_UP_HOURS`): 10 s, 1 min, 5 min, 15 min, 30 min, 1 h e 2 h depois da falha anterior, e a última no fim do prazo (9 no total). Com a fila parada por mais tempo que isso, ainda são ao menos 3. A última falha fica registrada, sem ir para `failed_jobs`, e os administradores da conta recebem o aviso `account.webhook_failed` no sino, um por webhook e por dia; nos eventos do aplicativo conectado, que o cliente não tem como corrigir, só o registro. Endereço bloqueado não é tentado de novo; host que não resolve é. Entrega já concluída, webhook excluído ou desligado não é (re)enviado; o teste manual (`test.ping`) funciona também com o webhook desligado.
- **Servidor que não responde** (23/12/2026): cada pedido espera o tempo limite inteiro, e a fila é uma só para todas as contas. Depois de um tempo esgotado, de uma conexão recusada ou de um host que não resolve, o endereço (a URL do webhook ou a de eventos do aplicativo) entra numa pausa (`DeliverWebhook::PAUSES`, no cache): 70 s nas três primeiras vezes seguidas e depois 5, 10 e 15 min, para um servidor que não volta não ocupar a fila. Só a entrega que a abriu segue com as próprias tentativas; as outras para o mesmo endereço voltam para a fila, sem gastar tentativa (a que ainda não teve nenhuma aparece como "Pendente"), e as das outras contas passam. Qualquer resposta do servidor, também a do botão Testar, acaba com a pausa, e as que esperam olham de novo ao menos a cada 5 min. Quem espera há 6 horas desiste, com "O servidor não respondeu às entregas anteriores, e esta não foi enviada." e o mesmo aviso no sino.
- **Mensagens**: falha de conexão vira "Sem resposta do servidor (tempo limite de N s ou falha de conexão)." (sem a URL nem detalhes do cURL); outro erro do cliente HTTP vira "Não foi possível enviar a requisição." (a classe do erro vai só para o log).
- **Excluir** (02/12/2026): apaga de vez o webhook e as entregas dele (`webhook_deliveries` em cascata), sem Lixeira nem Desfazer; entregas pendentes e retentativas de um webhook excluído não saem (`DeliverWebhook::target`). Excluir o **envelope** apaga as entregas dele, também as dos aplicativos conectados (22/12/2026, `PersonalTraces`): as concluídas na hora e a que ainda estava saindo uma hora depois (`ForgetWebhookDeliveries`), mesmo que ela ainda tivesse tentativas: a exclusão vale mais que a entrega.

## Testes

- `tests/Feature/OutboundWebhookTest.php`: filtro por conta/evento/ativo no dispatcher (inclusive com outro tenant definido), funcionalidade `webhooks` da conta e do plano no dispatcher, falha ao enfileirar sem interromper quem disparou nem os outros webhooks, resposta em Latin-1 e grande (UTF-8 válido, até 2000 bytes), erro inesperado do cliente HTTP com mensagem genérica, `timeout` do job entre o HTTP e o `retry_after`, eventos do ciclo de vida (`envelope.sent`, `recipient.sent`, `recipient.delivered`, `envelope.delivered` uma vez), assinatura HMAC sobre o corpo enviado e `X-Event`, `X-Delivery` igual em todas as tentativas e no contrato, sem reentrega após sucesso, tentativas por 6 horas e o aviso aos administradores, trabalho da versão anterior, falha de conexão, servidor que não responde (só as entregas dele esperam, com fim, e as da versão anterior continuam saindo), redirecionamento não seguido, endereço interno bloqueado na entrega, webhook excluído/desligado, validação do tempo limite global, SSRF no cadastro/edição, segredo exibido uma vez e cifrado, isolamento entre contas, usuário sem conta, permissão e funcionalidade do plano, exclusão definitiva, teste manual, classificação de IPs.
- `tests/Feature/WebhookIntegrationTest.php`: receptor de teste interno e teste pelo painel do Superadmin.
- Todos com `Http::fake`/`Http::preventStrayRequests()` e `Queue::fake`; DNS simulado por `OutboundUrl::$resolver`. Nenhuma chamada de rede real.

## Integridade

As revisões abaixo são anteriores à exclusão definitiva de 02/12/2026 (citam a lixeira e o Desfazer da época).

### Revisão de 12/11/2026 19:47 — status: ÍNTEGRO

Conferidos: `WebhookDispatcher::envelope` e todos os disparos (`EnvelopeService::send/activateRoutingOrder/void`, `SigningService::open/finish/decline`, `CompletionService::complete`; nenhum dentro de transação, então o job nunca chega antes da entrega gravada), `DeliverWebhook`, `OutboundUrl`, modelos `Webhook`/`WebhookDelivery` (segredo cifrado e oculto, fora do log de atividades), `SettingsController` (api, apiAccountId, store/update/destroy/restore/testWebhook), rotas (`can:account-admin`, `feature:webhooks`, `throttle:10,1` no teste), `Pages/Settings/Api.vue` e `Components/Settings/ApiWebhooks.vue`, teste do Superadmin, `IntegrationConfigurator`, contrato `OpenApiSpec` e guias `resources/docs/integracoes/webhooks.md` e `validar-webhooks.md`. Isolamento por conta, filtro por evento, HMAC sobre o corpo exato, segredo exibido uma vez e SSRF (cadastro, edição e entrega) continuam corretos.

**Achados e correções**

| # | Severidade | Achado | Correção |
|---|---|---|---|
| 1 | média | A funcionalidade `webhooks` do plano só era conferida na tela: conta cujo plano deixou de incluir webhooks (ou bloqueada pelo Superadmin) continuava recebendo as entregas dos webhooks já cadastrados, sem conseguir vê-los nem desligá-los (a aba some) | dispatcher só entrega com a funcionalidade valendo para a conta (`FeatureManager::enabledForAccount`: conta > plano > global) |
| 2 | média | Falha ao gravar a entrega ou ao enfileirar (banco/fila fora do ar) subia como exceção para quem disparou: na assinatura, por exemplo, a parte do destinatário ficava gravada e a próxima ordem/conclusão não rodava; um webhook com problema também impedia os outros | `WebhookDispatcher::envelope` captura e registra no log (sem o corpo); cada webhook isolado |
| 3 | média | Resposta 2xx com corpo fora do UTF-8 (Latin-1 de sistema legado, binário) quebrava a gravação no MySQL dentro do `try`: a entrega virava falha com o texto do SQL (incluindo a resposta) e o evento era reenviado 3 vezes ao cliente que já tinha recebido | só a chamada HTTP fica no `try`; trecho da resposta passa por `mb_scrub` |
| 4 | baixa | O corpo inteiro da resposta era carregado na memória (`body()`) antes de cortar em 2000 bytes: um receptor com resposta enorme pesava no worker | lê só os 2000 primeiros bytes do stream |
| 5 | baixa | Job sem `timeout` próprio: com o tempo limite global em 60 s (máximo permitido), o worker (padrão 60 s) podia matar a entrega no meio, sem registrar o erro | `DeliverWebhook::$timeout = 75` (acima do HTTP, abaixo do `retry_after` 90 s) |
| 6 | baixa | Erro inesperado do cliente HTTP gravava a mensagem crua da exceção (texto interno) na entrega mostrada ao cliente | mensagem "Não foi possível enviar a requisição." e a classe do erro só no log |

**Testes novos** (`OutboundWebhookTest`, 24 testes): funcionalidade da conta/plano no dispatcher, falha ao enfileirar sem interromper, resposta Latin-1 e grande, erro inesperado do cliente HTTP, `timeout` do job; classificação de IPs ganhou IPv4 mapeado em hexadecimal (`::ffff:7f00:1`, `::ffff:a9fe:a9fe`) e `::`. Todos com `Http::fake`/`Http::preventStrayRequests()`, `Queue::fake` e DNS simulado.

**Verificações executadas**: `php artisan test` (431 passaram, 1 ignorado), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js`, `vite build`, `node scripts/sanitize-evidence.mjs --check`: todos passaram.

**Observações**
- Na tabela Últimas entregas, uma entrega que falhou e ainda vai ser tentada de novo já aparece como **Falhou** (não há coluna que diga se a falha é a última); o número de tentativas ao lado mostra o progresso. Fica como melhoria.
- Override de usuário da funcionalidade `webhooks` mostra a aba para aquela pessoa, mas as entregas seguem a conta/plano (o webhook é da conta).
- Continuam valendo as observações da revisão anterior (sem rotação de segredo; teste do Superadmin aceita qualquer URL, de propósito).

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
