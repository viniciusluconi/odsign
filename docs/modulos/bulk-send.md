# Envio em massa por planilha — `bulk_send`

Funcionalidade da área app (clientes), que depende de **Modelos** (`FeatureManager::REQUIRES`, `bulk_send` →
`templates`). Um modelo vai para muitas pessoas de uma vez: cada linha de uma planilha CSV vira um envelope, com os
documentos, as funções, os campos e as formas de envio e de autenticação do modelo. A pessoa baixa a planilha de
exemplo do modelo, envia a planilha preenchida, confere linha por linha (nada sai antes de confirmar) e acompanha o
lote, que a fila envia em blocos. Fora do plano: cadeado em Modelos (`PlanLock feature="bulk_send"`), nunca escondido.
As regras gerais do envio ficam em `docs/modulos/envelopes-send.md`.

## Pontos de entrada

| Onde | O quê |
|---|---|
| `routes/web.php` (dentro de `auth` + `phone.verified`) | Acompanhar e parar, sem pedir o plano (22/12/2026): `batches.index` `GET /envios-em-massa`, `batches.show` `GET /envios-em-massa/{batch}`, `batches.cancel` `POST …/{batch}/cancelar`, `batches.void` `POST …/{batch}/anular` e `batches.report` `GET …/{batch}/relatorio`. Começar, com `feature:templates`, `feature:bulk_send` e `can:send`: `batches.templates` `GET /envios-em-massa/modelos` (JSON, os modelos da janela), `batches.create` `GET /modelos/{template}/envio-em-massa`, `batches.sample` `GET …/planilha`, `batches.preview` `POST …/conferir` (20 por minuto) e `batches.store` `POST /modelos/{template}/envio-em-massa` (10 por minuto). |
| `App\Http\Controllers\BatchController` | Barreira de conta (403 para usuário sem conta), lista (os lotes da pessoa; o administrador vê os da conta), os modelos com documento para o **Novo envio em massa** (`templates`: 25 por vez, com a pesquisa de Modelos; 23/12/2026), tela do novo envio, planilha de exemplo, conferência (JSON), confirmação, detalhe com os números do envio inteiro e as linhas em páginas de 25 (`?linhas=nao-enviadas` mostra só as que não saíram; 23/12/2026), cancelar o que falta, anular os em curso (pela fila) e o relatório em CSV. |
| `App\Services\BulkSend` | Funções do modelo (`roles`, rótulos repetidos ganham número), cabeçalho e planilha de exemplo (`;`, UTF-8 com BOM), leitura da planilha (`parse`: UTF-8, Windows-1252, UTF-16 e o CSV do Mac antigo, com ou sem a linha `sep=`; separador `;`, `,` ou tabulação; colunas reconhecidas sem acento e com "Nome/E-mail/Celular"; com uma só função a preencher, só "Nome", "E-mail" e "Celular"), conferência de cada linha (`row`, `sendProblems`, `withinQuota`), prévia guardada no cache por 30 minutos (`remember`), confirmação (`create`), envio de cada bloco (`process`/`sendRow`), retomada do que parou no meio (`settle`), desistência (`giveUp`), `cancel` e fim do lote com o aviso no sino. |
| `App\Jobs\SendEnvelopeBatch` (fila `slow`) | Um bloco de `BulkSend::CHUNK` (15) linhas por vez, ou o que couber em `BLOCK_SECONDS` (60 s, metade do tempo do job), com a trava `envelope-batch:{id}`; se ainda faltar, agenda o próximo. Interrompido nas 5 tentativas, `failed()` encerra o lote com o motivo. |
| `App\Jobs\VoidEnvelopeBatch` (fila `slow`) | Anula, em blocos de 100, os envelopes em curso do lote, em nome de quem pediu, com o motivo. Usa a mesma trava do envio. |
| `App\Models\EnvelopeBatch` (`BelongsToAccount`) e `EnvelopeBatchRow` | Lote (situação `pending`, `processing`, `done`, `canceled`, contagens e a opção `save_contacts`) e linhas (pessoas, assunto e mensagem da linha, situação `pending`, `sent`, `failed`, `canceled`, motivo e o envelope criado). `envelopes.batch_id` liga cada envelope ao lote. |
| `App\Services\Notifications\EnvelopeAlerts::batchDone` | Aviso `envelope.batch_done` no sino de quem iniciou, uma vez por lote ("Ver envio"). |
| `resources/js/Pages/Batches/Index.vue`, `Create.vue`, `Show.vue` e `Components/Batches/*` | Lista e escolha do modelo (a janela pede os modelos ao abrir), os três passos do novo envio (planilha do modelo, planilha preenchida, conferência), acompanhamento (enquanto envia, a cada 3 s, só os números e a página à vista), **Cancelar o que falta**, **Anular os em curso** no menu ⋮ (com o motivo) e **Relatório (.csv)**. |
| `resources/js/Pages/Templates/Index.vue` | **Envios em massa** no cabeçalho e **Enviar em massa** no menu do modelo com documento; cadeado sem o plano. |
| `resources/js/Pages/Envelopes/Index.vue` | Filtro `lote` (chip "Envio em massa: …"). |
| Catálogo | `FeatureManager::CATALOG`, `PlanLocks::KEYS`, `config/plans.php`, `PlanCatalogSeeder`. |

## Regras importantes

- **Quem usa**: começa um envio quem envia (portão `send`) com `templates` e `bulk_send`. O lote é de quem o criou; os
  administradores da conta veem, cancelam e anulam os de todos. Quem muda de plano no meio continua acompanhando,
  cancelando e anulando o que começou, e a fila termina o que falta (22/12/2026). Usuário sem conta (Superadmin da plataforma, sem tenant) recebe 403 em
  todas as rotas, senão alcançaria os lotes de todas as contas.
- **Isolamento**: lote e modelo pelo escopo da conta (route model binding com o tenant); a fila põe o tenant e o usuário
  do lote e devolve os anteriores no fim (com a fila síncrona, o job roda dentro da requisição).
- **Conferência**: planilha até 2 MB e 500 linhas preenchidas (linhas em branco, também as só com separadores, não
  contam); modelo sem documento é recusado; faltar as colunas de uma função a preencher é erro da planilha. Por linha:
  nome (até 150 letras), e-mail (até 190) ou celular válidos, a forma de envio que a autenticação do modelo exige ou, sem
  exigência, a do modelo quando a linha tem o contato dela (senão a outra disponível no plano); código por e-mail exige o
  e-mail e código por SMS ou WhatsApp exige o celular. Linha igual a outra é avisada, e o topo conta quantas. Só as linhas
  sem erro entram no lote.
- **A conferência usa as regras do envio** (22/12/2026): depois das regras da linha, `sendProblems` monta em memória o
  envelope com as pessoas dela e chama `EnvelopeService::sendErrorsOf`, o mesmo de `sendErrors`. O que falharia em qualquer
  linha (código por SMS desligado, por exemplo) é recusado uma vez só, como erro da planilha, com o que mudar no modelo. As
  linhas que passam da cota de WhatsApp ou de SMS do mês, somando os convites da planilha, ficam com o erro.
- **Cada pessoa na função conferida** (22/12/2026): a linha guarda o nome da função de cada um, e é por ele, nunca pela
  posição, que a pessoa entra no envelope. Modelo com outras funções depois da conferência: a confirmação ou a linha é
  recusada com "O modelo mudou depois da conferência. Envie a planilha de novo.".
- **Função fixa** (já tem nome e e-mail ou celular no modelo): célula vazia mantém a pessoa do modelo; com outro contato
  na linha, valem só os dados da linha (o celular do modelo não vai para a outra pessoa).
- **WhatsApp por QR Code** (23/12/2026): quem tem e-mail na linha recebe por ele, também na função que no modelo recebe pelo
  WhatsApp. O que sobra para o número vai na fila do envio em massa, com metade dos limites por hora e por dia dele
  (`docs/integracoes/whatsapp.md`). A conferência diz quantos convites são e em quanto tempo devem sair (`whatsappPace`), e a tela
  do lote, quantos ainda faltam (`whatsappWaiting`). Pela Cloud API nada muda.
- **Confirmação**: uma por conferência (token de 32 caracteres, de quem conferiu e do mesmo modelo); um segundo pedido
  ao mesmo tempo é recusado ("Este envio em massa já está sendo iniciado.") e, depois, o token já não vale. O limite de
  envelopes do mês é conferido antes (a planilha inteira precisa caber) e de novo antes de cada linha.
- **Envio**: cada linha copia o modelo (`EnvelopeService::duplicate`, `fromTemplate`), troca as pessoas, o assunto e a
  mensagem da linha e envia em nome de quem iniciou. Linha que falha fica com o motivo e o rascunho é apagado de vez
  (`discardDraft`); falha depois do envio conta como enviada. Se quem iniciou deixar de estar ativo, de poder enviar ou
  for movido para outra conta, o que falta fica como não enviado com o motivo (nenhum envelope nasce em outra conta).
- **Um envelope por linha, também quando a fila para no meio** (22/12/2026): a linha guarda o envelope na mesma transação que
  o cria, antes do envio. Quando o job volta, `settle` olha as linhas com envelope e sem situação: o que já saiu conta como
  enviado, com os convites que faltavam, e o rascunho do que não saiu é apagado para a linha sair de novo. As contagens do
  lote saem das linhas. Se a fila desiste, o que falta fica "Não enviado" com o motivo, e o aviso chega no sino.
- **Adicionar as pessoas aos contatos** decide por todo o lote (`docs/modulos/contacts.md`).
- **Cancelar** para o que ainda não saiu; os enviados seguem. **Anular os em curso** cancela o que falta e anula, pela
  fila, os envelopes em curso; espera o bloco que estiver saindo terminar (mesma trava), para que nenhum fique em curso.
  Os concluídos não mudam. Não há Desfazer.

## Testes

- `tests/Feature/BulkSendTest.php`: modelos oferecidos no novo envio, com a pesquisa; linhas em páginas; planilha de exemplo; conferência com Windows-1252,
  erros por linha e função fixa; envio pela fila, aviso no sino, detalhe, filtro por lote, relatório e anulação; opção
  dos contatos; limite do mês; colunas que faltam e funcionalidade desligada; usuário sem conta; uma confirmação por
  conferência; quem iniciou movido de conta; função fixa com outro e-mail; linhas em branco e limite de linhas; modelo
  sem documento; anulação que espera o bloco em envio.
- `tests/Feature/BulkSendIntegrityTest.php`: bloco interrompido, convite que faltou, fila que desiste, bloco demorado, modelo
  que muda depois da conferência, conferência e envio com as mesmas regras, cotas do mês, formatos do Excel, linhas
  repetidas e quem perdeu o plano.
- `tests/Feature/BulkSendWhatsAppTest.php`: e-mail no lugar do WhatsApp por QR Code, o lote que não atrasa os outros avisos, o
  excedente do dia seguinte, a espera de dias com o número fora e os lembretes contados da saída do convite.
- `tests/Feature/SessionsAndBatchCancelTest.php` (cancelar e quem pode), `tests/Feature/TenantIsolationTest.php`
  (rotas com o lote de outra conta), `tests/Feature/NotificationCenterTest.php` (aviso do fim do lote),
  `tests/Feature/FeatureExplainTest.php` e `tests/Feature/PlanCatalogTest.php` (dependência e planos).

## Integridade

### Revisão de 28/11/2026 03:24 — status: íntegro

Revisados: rotas, `BatchController`, `BulkSend`, os jobs `SendEnvelopeBatch` e `VoidEnvelopeBatch`, os modelos
`EnvelopeBatch` e `EnvelopeBatchRow`, o aviso do sino, as telas `Batches/Index.vue`, `Create.vue` e `Show.vue`, os
componentes de `Components/Batches`, a entrada em Modelos e o filtro em Envelopes, com os trechos usados de
`EnvelopeService` (cópia, destinatários, envio, anulação e limite do mês).

**Achados**

1. (alta) Usuário sem conta (Superadmin da plataforma) passava por `feature:*` e `can:send` e, sem tenant, a lista, o
   detalhe e o relatório (com nomes, e-mails e celulares) mostravam os lotes de todas as contas. Cancelar e anular
   também valiam para eles.
2. (alta) Se quem iniciou o lote fosse movido para outra conta (Superadmin › Usuários) antes de a fila terminar, os
   envelopes nasciam na conta nova (`createDraft` usa a conta da pessoa), com os documentos e as pessoas da conta do
   lote. A fila também seguia enviando em nome de quem tinha perdido a permissão de enviar.
3. (média) A confirmação lia e apagava a prévia sem trava. Dois pedidos ao mesmo tempo com o mesmo token (clique duplo,
   outra aba) criavam dois lotes, e cada envelope saía duas vezes. A tela também não ignorava o segundo clique antes de
   o botão travar.
4. (média) **Anular os em curso** com o lote ainda enviando podia rodar junto com um bloco já em andamento. O envelope
   que saía nesse meio-tempo ficava em curso, sem ser anulado.
5. (baixa) Numa função fixa com outro e-mail na linha, a pessoa nova levava o celular da pessoa do modelo, que a
   conferência não mostrava.
6. (baixa) O corte de leitura da planilha contava as linhas só com separadores (como o Excel salva as linhas apagadas).
   Com muitas delas, as linhas preenchidas que vinham depois eram ignoradas sem aviso.
7. (baixa) Um modelo sem documento, aberto pelo endereço, passava pela conferência, e todas as linhas falhavam no envio.

**Correções**

- `BatchController`: middleware do controller com 403 "Os envios em massa pertencem a uma conta." para usuário sem
  conta (como em Contatos e nas ações em lote).
- `BulkSend::process`: quem iniciou precisa estar ativo, na conta do lote e podendo enviar. Senão, o que falta fica
  como não enviado, com o motivo "Quem iniciou o envio não está mais ativo na conta ou não pode mais enviar envelopes.".
- `BulkSend::create`: trava `bulk-send-claim:{token}` em volta da confirmação. Um segundo pedido recebe "Este envio em
  massa já está sendo iniciado. Confira em Envios em massa.". `Create.vue` ignora o segundo clique.
- `VoidEnvelopeBatch`: usa a trava `envelope-batch:{id}` do envio. Ocupada, volta para a fila em 15 s.
- `BulkSend::sendRow`: o celular é sempre o da linha. O do modelo só vale quando a função não está na linha.
- `BulkSend::csv`/`parse`: o corte conta só as linhas preenchidas. Acima de 500, a mensagem passa a ser "A planilha
  tem mais de 500 linhas preenchidas; …".
- `BulkSend::parse`: recusa o modelo sem documento ("Este modelo não tem documento. Edite o modelo e adicione o
  documento antes de enviar em massa.").
- Testes novos em `tests/Feature/BulkSendTest.php`: `test_a_user_without_an_account_reaches_no_batch`,
  `test_one_check_starts_one_batch_only`, `test_sender_moved_to_another_account_does_not_take_the_batch_along`,
  `test_fixed_role_with_another_email_does_not_keep_the_template_phone`,
  `test_blank_lines_do_not_cut_the_sheet_and_the_row_limit_is_kept`,
  `test_template_without_document_is_refused_in_the_check` e `test_void_waits_for_the_block_being_sent`.

**Verificações executadas**: `php artisan test` (873 passando, 1 ignorado), `vendor/bin/pint --test`,
`npx vue-tsc --noEmit`, `npx eslint resources/js` e `vite build`.

**Pendências fora do módulo** (registradas, sem mudança agora):

- As células dos relatórios em CSV que começam com sinal de fórmula: resolvido em 22/12/2026 para todas as exportações
  (`App\Support\Csv`).
- As opções antigas "Exigir código pelo WhatsApp/SMS para abrir" (`whatsapp_auth`/`sms_auth`) de um modelo não passam
  para os envelopes do envio em massa. É o mesmo destino que já têm ao abrir em Preparar (`docs/pendencias.md`); a
  forma de autenticação atual (`auth_method`) segue.

**Status**: íntegro.
