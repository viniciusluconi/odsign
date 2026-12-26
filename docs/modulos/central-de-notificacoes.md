# Central de notificações — `module.notifications`

Módulo do app sem chave de funcionalidade (vale para todas as contas), criado em 12/11/2026. Um **sino no cabeçalho**
do app e do Superadmin reúne os avisos que a pessoa precisa saber ou fazer e que não viu acontecer na própria tela:
o andamento dos envelopes que ela enviou, os documentos da conta que aguardam a assinatura dela, os limites do plano e
as cobranças (administradores) e, para a equipe do Superadmin, novas contas, pagamentos e a saúde das
integrações.

Referências usadas no desenho (pesquisa de 12/11/2026): Jira/Atlassian (contador de novas que zera ao abrir o painel,
itens não lidos até serem abertos), Vercel, GitHub e Linear (arquivar, aba Arquivadas, página completa; o arquivar virou Excluir em 02/12/2026), PatternFly e
Carbon (painel lateral encostado à direita, abaixo do cabeçalho; "Marcar todas como lidas"), Knock/Notion (abas Todas e
Não lidas, preferências por tipo e canal) e as diretrizes da Smashing Magazine (poucos avisos, informativos sem
interromper, agrupar eventos do mesmo assunto).

## Como funciona

| Conceito | Regra |
|---|---|
| Novas (`seen_at` nulo) | Contador do sino ("9+" a partir de 10). Zera ao abrir o painel ou a página; o título da aba leva o contador, como "(3) Envelopes · ODSign". |
| Não lidas (`read_at` nulo) | O título em destaque; o ícone fica sempre no círculo cinza-claro padrão, lido ou não e de qualquer tipo, também em Preferências de notificação (12/12/2026, no lugar da cor cheia da situação de 08/12/2026). O botão do envelope no aviso alterna a leitura. Abrir também marca como lido. |
| Excluir (02/12/2026) | **Excluir** no aviso e **Excluir lidas** (todas as lidas, da categoria aberta) apagam de vez, sem Desfazer, depois da confirmação (23/12/2026, na página e na folha do sino); acabaram o Arquivar, a aba Arquivadas e o "Devolver à caixa de entrada". A migração `2026_12_02_120000_hard_delete_everything` apagou as arquivadas e a coluna `archived_at`. Os apps do celular usam **Excluir** desde a 1.2.0; para as versões mais antigas, o servidor ainda trata `archive` como `delete`, ignora `unarchive` e devolve a aba Arquivadas (`filter=archived`) vazia (pendência em `docs/pendencias.md`). |
| Informativos (`silent`) | Entram na lista já vistos e lidos ("abriu o documento", "pagamento confirmado"): não acendem o sino nem enchem as não lidas. |
| Agrupamento (`group_key`) | Eventos do mesmo assunto juntam no aviso ainda não lido (por 7 dias): "Bruno Lima e Ana Souza abriram…". O aviso sobe para o topo e volta a acender o sino. |
| Uma vez (`once`) | Um único aviso por `group_key`, lido ou não: limites do mês, cada cobrança, cada mensagem que falhou, cada prazo, cada conclusão. |
| Resolvidos | "Documento para você assinar" vira lido quando a parte da pessoa termina ou quando o envelope é concluído, recusado, anulado ou expira. Com o mesmo e-mail em outra parte já convidada (parte e testemunha), continua não lido até a última. |
| Só o que vale hoje | Lista, contadores, "vistas" e marcações só consideram os tipos que valem para a pessoa agora (`NotificationCatalog::typesFor`): quem sai da equipe do Superadmin, perde um módulo ou muda de papel não vê mais os avisos já gravados desses tipos (ficam até a limpeza). |
| Troca de conta | Movida para outra conta (Superadmin › Usuários › Mover), a pessoa perde do sino todos os avisos que não são da plataforma (`NotificationCenter::forgetAccount`, pelo evento `updated` de `User`). |
| Concorrência | Com `group`, a gravação trava a linha do usuário (`lockForUpdate`) para duas entregas simultâneas não gravarem dois avisos "uma vez" nem dois do mesmo assunto. |
| Retenção | 90 dias (`notifications:prune`, todo dia às 04:30). O histórico do envelope continua na trilha de auditoria. |
| "Acessar como" | Só leitura: o painel abre, mas não zera o contador, e marcações e preferências são recusadas (403). |

Quem age não recebe aviso da própria ação (o remetente que também assina não recebe "abriu"/"assinou" de si mesmo).
O remetente que é o primeiro a assinar não recebe "para você assinar" do próprio envio (pela tela, pela API ou por
rotina); quando a vez dele chega depois de outra pessoa, recebe "Chegou a sua vez de assinar…", e o "assinou" de quem
veio antes diz "Agora é a sua vez.".

## Catálogo (`NotificationCatalog::TYPES`)

Os avisos "remetente" vão a quem enviou, enquanto está ativo na conta do envelope. Sem ele (bloqueado, excluído ou em outra conta),
vão ao administrador ativo mais antigo dela, no sino e por e-mail (`Envelope::watcher`, 23/12/2026).

| Tipo | Categoria / público | Quando | Observações |
|---|---|---|---|
| `envelope.action_required` | Para você / usuário da conta com o e-mail do destinatário | Convite enviado (inclusive correção) | Resolvido ao assinar/recusar ou encerrar o envelope |
| `envelope.viewed` | Envelopes / remetente | Primeira abertura de cada destinatário | Informativo; agrupa por envelope; também por e-mail, só pela preferência do remetente (a opção `notify.viewed` da conta saiu em 17/11/2026; a migração `2026_11_17_130100` levou o "desligado" para as preferências) |
| `envelope.signed` | Envelopes / remetente | Cada assinatura enquanto falta alguém | Agrupa por envelope; a última vira "concluído" |
| `envelope.completed` | Envelopes / remetente | Conclusão | Também por e-mail (preferência) |
| `envelope.declined` | Envelopes / remetente | Recusa, com o motivo | Também por e-mail (preferência) |
| `envelope.expiring` | Envelopes / remetente | Junto do aviso "expira em breve" aos destinatários | Um por prazo |
| `envelope.expired` | Envelopes / remetente | Expiração (antes não havia aviso ao remetente) | — |
| `envelope.correction_waiting` | Envelopes / remetente | O envelope está há 2 dias em correção (23/12/2026, `EnvelopeAlerts::forgottenCorrections`, na rotina de hora em hora) | Um por correção; no máximo 5 por pessoa em 24 horas, os das correções mais recentes antes, e só as de até 90 dias; só no sino do site |
| `envelope.voided` | Envelopes / remetente | Outra pessoa (administrador) anulou | Quem anulou o próprio envelope não recebe |
| `envelope.delivery_failed` | Envelopes / remetente | Convite, lembrete ou documento concluído que não chegou, por e-mail, WhatsApp ou SMS, ou que ainda espera na fila do celular (22/12/2026) | E-mail: no fim das tentativas da fila (`EnvelopeAlerts::mailFailed`), também na trilha (`delivery_failed`). WhatsApp e SMS: varredura a cada 5 min (`notifications:sweep`), últimas 48 h: falhou, sem cota ou sem confirmação há 30 min, um por mensagem; parado há 30 min com o número do QR Code fora do ar ou bloqueado, um por envelope ou por envio em massa. Só enquanto a pessoa ainda precisa do aviso e se outra mensagem não tomou o lugar. O texto diz o que houve e o que fazer (`NotificationCatalog::PROBLEMS`: cota, número, endereço, descadastro, não entregue, sem confirmação, serviço); o erro do provedor fica só no Superadmin |
| `plan.limit_warning` / `plan.limit_reached` | Conta e plano / administradores | 80% e 100% dos envelopes do mês | Mesma contagem de `EnvelopeService::assertMonthlyLimit`; um por mês |
| `plan.channel_quota` | Conta e plano / administradores | Mensagem pelo celular não saiu por falta de cota | Um por mês e canal |
| `billing.plan_activated` | Conta e plano / administradores | Pagamento da contratação confirmado | No lugar do "pagamento confirmado" dessa cobrança; se o pedido já tinha sido cancelado, diz até quando o plano vale, sem renovação |
| `billing.payment_confirmed` | Conta e plano / administradores | Cobrança paga (webhook ou marcada à mão) | Informativo |
| `billing.payment_overdue` | Conta e plano / administradores | Cobrança vencida (webhook ou `markLocalOverdue`), o envio que vai parar em 3 dias e o que parou (`overdueLimit`, estes dois também por e-mail) | Obrigatório (`locked`); pedido não pago de contratação fica de fora |
| `account.webhook_failed` | Conta e plano / administradores | Um evento não chegou ao webhook da conta em 6 horas de tentativas (23/12/2026) | Um por webhook e dia; leva o endereço do servidor (sem o caminho), o evento e o último erro |
| `account.link_blocked` | Conta e plano / administradores | Um link curto da conta foi bloqueado e parou de abrir: o Google apontou o destino como perigoso (25/12/2026) ou a equipe o bloqueou (26/12/2026) | Um por bloqueio: o que foi liberado e volta a ser bloqueado avisa de novo; leva o link e o domínio do destino; abre Links curtos |
| `account.legal_changed` | Conta e plano / administradores | Mudança relevante na Política de privacidade ou no Acordo, com o resumo | Obrigatório (`locked`); um por versão; disparo manual (`AccountAlerts::legalChanged`), junto do e-mail; abre a Política |
| `platform.signup` | Plataforma / Superadmin com Contas | Conta criada pelo cadastro público | — |
| `platform.checkout_paid` | Plataforma / Superadmin com Cobranças | Contratação online paga | — |
| `platform.payment_review` | Plataforma / Superadmin com Cobranças | Pagamento que não liberou nada na conta (pedido ou plano já cancelado, cobrança cancelada, pedido que não existe mais) | Um por cobrança, com o valor; abre as cobranças da conta |
| `platform.payment_reversed` | Plataforma / Superadmin com Cobranças | Estorno, inteiro ou em parte, e contestação da compra no cartão, com o plano que terminou, se terminou | Um por cobrança e motivo; abre as cobranças da conta |
| `platform.account_suspended` | Plataforma / Superadmin com Cobranças | Envios parados automaticamente por inadimplência | — |
| `platform.asaas` | Plataforma / Superadmin com Integrações | Cobrança pelo Asaas com problema (23/12/2026): avisos de pagamento dele recusados pelo token, contas em atraso que ele não confirma desde o dia anterior, cancelamentos que esperam a integração ser ligada ou o cancelamento de um plano que ficou sem resposta | Recusados: um por dia, só quando a cobrança é de uma conta daqui; o cancelamento sem resposta, um por conta e dia; os outros dois, um por semana enquanto durar. O texto diz o que fazer (`NotificationCatalog::asaas`); abre Integrações › Asaas |
| `platform.short_links` | Plataforma / Superadmin com Contas | O Google apontou o destino de um link curto, de um cliente ou criado no site, já bloqueado, ou o próprio domínio curto (25/12/2026); ou os links grátis do site chegaram ao teto do dia (26/12/2026) | Um por link; o do domínio e o do teto, um por dia enquanto durar, com o que fazer. O domínio que para de responder sai em `platform.security` (`short_domain`) |
| `platform.contact` | Plataforma / todos os Superadmins | Fale conosco do site | Link `mailto:` para responder; o e-mail continua |
| `platform.sms_paused` | Plataforma / Superadmin com Integrações | `SmsProviders::pause` | No máximo um por hora e provedor |
| `platform.whatsapp_template` | Plataforma / Superadmin com Integrações | Modelo REJECTED, PAUSED ou DISABLED (webhook ou sincronização); categoria trocada pela Meta ou o aviso prévio de que ela vai recusar ou reclassificar o modelo (23/12/2026) | Evento `updated` de `WhatsappTemplate`; o aviso prévio, em `WhatsAppService::categoryChange`. Um por modelo e situação |
| `platform.whatsapp_quality` | Plataforma / Superadmin com Integrações | A classificação de qualidade de um número caiu (alta → média ou baixa, média → baixa) | Na leitura dos números (`WhatsAppService::watchQuality`: Sincronizar, Testar conexão e `whatsapp:sync`, de hora em hora), porque o webhook `phone_number_quality_update` não traz a classificação; um por número, classificação e dia |
| `platform.seal_expiring` | Plataforma / Superadmin com Integrações | Certificado do selo a 30, 7 e 1 dia do vencimento | Na varredura; um por marco |
| `platform.release_finished` | Plataforma / quem pediu (Sistema) | Troca de versão publicada ou revertida | Evento `updated` de `AppRelease` |

Ficaram de fora de propósito: lembretes automáticos enviados (ruído), cada convite reenviado, avisos que o
destinatário externo já recebe por e-mail (ele não usa o app), novidades de versão para clientes e qualquer aviso novo
pelo celular (regra do WhatsApp/SMS: só o essencial, decisão de produto).

Saiu em 01/12/2026, com as Revisões de IA, o `platform.review_finished`; a migração `2026_12_01_120000_remove_ai_modules` apaga os que estavam no sino.

## Modelo de dados

| Onde | O quê |
|---|---|
| `user_notifications` | `user_id` (cascata), `type`, `category`, `subject_type`/`subject_id` (envelope, account, payment...), `group_key`, `data` (JSON com os valores do texto: assunto, quem agiu, `actors`, `count`, quem falta, motivo...), `seen_at`, `read_at`, `created_at` = momento do último evento (a coluna `archived_at` saiu em 02/12/2026). Índices por usuário + data, usuário + vista, usuário + `group_key` e assunto. Migração `2026_11_12_140000_create_user_notifications_table`. |
| `users.notification_preferences` | JSON `{"app": {"envelope:signed": false}, "email": {"envelope:completed": false}}`: só o que a pessoa desligou (o padrão é ligado; o ponto do tipo vira dois-pontos). |

## Pontos de entrada

| Onde | O quê |
|---|---|
| `App\Services\Notifications\NotificationCenter` | `send` (pessoa ativa, tipo relevante, preferência ligada; `group`/`once`), `merge`, `summary`, `feed` (cursor "segundos-id"), `markSeen`, `apply` (read, unread, delete; `all` em read e delete, este só nas lidas; `archive` vale como delete e `unarchive` não faz nada, pelos apps do celular), todos só nos tipos que valem hoje (`visible`), `resolve`, `forgetAccount`, `prune`, `safely` (falha vai para o log e nunca interrompe quem chamou; nos testes, sobe). |
| `App\Services\Notifications\NotificationCatalog` | Tipos, categorias (na ordem da tela: Para você, Envelopes, Conta e plano, Plataforma), `relevant`/`typesFor`/`categoriesFor`, `wants`/`emailEnabled`/`normalizePreferences`, `present`/`text` (texto sem HTML; o nome de quem agiu em negrito é feito no front quando o título começa com `actor`). |
| `EnvelopeAlerts`, `AccountAlerts`, `PlatformAlerts` | Disparos de cada área (lista no catálogo acima). |
| `App\Http\Controllers\NotificationController` | `GET /notificacoes` (página), `GET /notificacoes/lista` (JSON: `filter` all/unread; `archived` só pelos apps do celular, sempre vazio; `category`, `cursor`, `limit`), `GET /notificacoes/resumo`, `POST /notificacoes/vistas`, `POST /notificacoes/marcar` (`action` + `ids` ou `all` + `category`), todos com `throttle:120,1`; `GET/PUT /configuracoes/notificacoes`. |
| `HandleInertiaRequests` | Prop compartilhada `notifications` (`unseen`, `unread`), protegida por try/catch. |
| `Notifier` | `completed` (remetente), `declined` (remetente) e `viewedBySender` respeitam `NotificationCatalog::emailEnabled`. |
| Agendador | `notifications:sweep` a cada 5 min (avisos pelo celular que não chegaram ou esperam na fila, certificado do selo e jobs com falha; cada mensagem e o selo isolados por `safely`, para um problema não parar o resto) e `notifications:prune` às 04:30. |
| Frontend | `resources/js/lib/notifications.ts` (contadores compartilhados, listas, marcações otimistas com "Desfazer" no marcar como lida (o excluir não tem volta; uma caixa grande volta em partes de 500 avisos, o limite de cada pedido, 23/12/2026), grupos por dia no fuso de exibição), `Components/Notifications/NotificationBell.vue` (sino e folha à direita, abaixo da barra superior, como a dos alertas do Firebase (08/12/2026): a partir de 1696 px empurra o conteúdo e fica aberta enquanto a pessoa usa a página; abaixo disso, vai por cima e fecha ao clicar fora; no celular, ocupa a largura toda; abrir o chat com a equipe fecha a folha, e vice-versa; consulta a cada 60 s com a aba visível e 5 min em segundo plano, título da aba), `NotificationList.vue`, `NotificationItem.vue`, `Pages/Notifications/Index.vue` (a aba e a categoria ficam no endereço, e o Voltar do navegador as mantém, 23/12/2026), `Pages/Settings/Notifications.vue` (página "Preferências de notificação" de Configurações, único controle do e-mail de abertura; cada mudança é salva na hora, e a que não foi salva, sem internet, volta como estava, 23/12/2026). |

## Testes

`tests/Feature/NotificationCenterTest.php`: ciclo do envelope com remetente e colega destinatário (abrir, assinar,
agrupar, concluir, resolver), remetente que também assina, recusa, preferências (sino, e-mail e obrigatório), lista e
marcações com isolamento entre pessoas, "acessar como", prazo e expiração pelo comando, anulação por outra pessoa,
limite do mês, convites que não chegaram (WhatsApp sem cota e SMS com falha), cobranças, avisos da plataforma por
módulo e a limpeza de 90 dias (o que não chega, por canal e motivo, em `tests/Feature/UndeliveredNoticesTest.php`); desde 20/11/2026 também a mesma pessoa em duas vezes do envelope e o sino só com o que
vale hoje (módulo retirado, saída da equipe e troca de conta pelo Superadmin).

## Integridade

### Revisão de 20/11/2026 22:43 — status: íntegro

Conferido: catálogo (tipos, público, `silent`, `email`, `locked`, módulo), `relevant`/`typesFor`/`categoriesFor`,
preferências (só o que difere do padrão; obrigatórios não desligam; e-mail do remetente desligado não sai pelo
`Notifier`, os dos destinatários sempre saem), `send`/`group`/`once`, `summary`, `feed` e cursor, `markSeen`, `apply`
(ids de outra pessoa ignorados), `resolve`, `prune`, todos os disparos (`EnvelopeAlerts`, `AccountAlerts`,
`PlatformAlerts` e os modelos) sempre por `safely`, a prop compartilhada com try/catch, o "acessar como" só leitura
(painel e página não zeram o contador, marcações e preferências recusadas com 403, interruptores desligados), textos sem
HTML, links relativos (só o Fale conosco com `mailto:`), datas puras ou no fuso de exibição e nenhum aviso novo pelo celular.

Achados e correções:

| Severidade | Achado | Correção |
|---|---|---|
| Alta | Quem saía da equipe do Superadmin (Equipe › Revogar) ou perdia um módulo continuava vendo no sino, por até 90 dias, os avisos da plataforma já gravados (nomes e e-mails de contas, Fale conosco, pagamentos), com contador e marcações. | `summary`, `feed`, `markSeen` e `apply` só consideram os tipos que valem para a pessoa hoje (`NotificationCenter::visible`, sobre `NotificationCatalog::typesFor`), também no app do celular. |
| Alta | Usuário movido de conta (Superadmin › Usuários › Mover) levava para a conta nova o sino da anterior (assuntos de envelopes, nomes, motivos, cobranças). | `NotificationCenter::forgetAccount`, chamado no `updated` de `User` quando `account_id` muda, apaga os avisos que não são da plataforma. |
| Média | Com o mesmo e-mail em duas vezes do envelope (parte e testemunha), o "assinou" da primeira marcava como lido o "Documento para você assinar" que acabava de voltar para a segunda vez. | `EnvelopeAlerts::signed` só resolve quando a pessoa não tem outra parte já convidada e pendente. |
| Média | `once` e `group` conferiam e gravavam sem trava: duas entregas simultâneas (webhook reentregue junto com outro evento) podiam gravar dois avisos "uma vez". | A gravação com `group` trava a linha do usuário (`lockForUpdate`) dentro da transação. |
| Média | Na varredura `notifications:sweep`, uma mensagem com problema (ou o certificado do selo ilegível) interrompia o comando inteiro, e os avisos de selo e de jobs com falha deixavam de sair. | Cada mensagem passa por `safely` e a leitura do certificado foi para dentro do `safely` de `sealExpiring`. |
| Baixa | No painel, "Envio em massa concluído" mostrava "Ver envelope", mas abre a página do envio. | `NotificationItem.vue` mostra "Ver envio" para `envelope.batch_done`. |

Testes novos em `NotificationCenterTest`: `test_the_same_person_in_two_turns_keeps_the_request_until_her_last_turn` e
`test_the_bell_only_shows_what_still_applies_and_nothing_from_another_account` (módulo desligado, saída da equipe pela
lista, contador, prop compartilhada e "vistas", troca de conta pela rota do Superadmin). A trava e o isolamento da
varredura não têm teste próprio (o SQLite dos testes ignora `lockForUpdate` e `safely` sobe a falha nos testes).

Verificações: `NotificationCenterTest` (26 testes, 388 asserções), suíte completa `php artisan test` (827 passaram,
1 ignorado), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`, `npx eslint resources/js` e `vite build`, todos sem
erros. `docs/superadmin.md` (Usuários › Mover e Equipe › Revogar) atualizado.

### Criação em 12/11/2026 — status: íntegro

Verificações: `NotificationCenterTest` (14 testes) e a suíte completa, vue-tsc, eslint e pint sem erros; conferência
visual na demonstração isolada (1440 px e 390 px, app e Superadmin) sem erro de console e sem rolagem lateral, com os
avisos gerados pelos próprios fluxos do `DocsDemoSeeder`.

## Resumo das regras

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Central de notificações (sino do cabeçalho, app e Superadmin; folha à direita, abaixo da barra superior, com título, ação “Marcar todas como lidas”, abas e acesso à central): tabela `user_notifications` ("vista" = contador do sino, zera ao abrir o painel; "lida"; Excluir e Excluir lidas apagam de vez desde 02/12/2026, sem arquivadas), tipos e textos em `App\Services\Notifications\NotificationCatalog` (texto montado na hora de `data`, sem HTML), gravação só por `NotificationCenter::send` (pessoa ativa e relevante, preferência ligada; `group` junta o não lido do mesmo assunto, `once` grava um só) e disparos em `EnvelopeAlerts`/`AccountAlerts`/`PlatformAlerts`, sempre por `safely` (falha nunca interrompe o fluxo). Quem age não recebe aviso da própria ação; informativos (`silent`) entram lidos; `locked` não desliga; plataforma só para Superadmin com o módulo; "acessar como" é só leitura. Preferências em Configurações › Preferências de notificação (`users.notification_preferences`: no app e o e-mail do remetente que o `Notifier` já mandava). Tipo novo = catálogo + disparo + teste em `tests/Feature/NotificationCenterTest.php`, nunca aviso novo pelo celular. `notifications:sweep` (5 min) e limpeza de 90 dias `notifications:prune`. Detalhes: `docs/modulos/central-de-notificacoes.md`.
