# Atendimento: Chat do WhatsApp (`superadmin.support`)

> Desde 02/12/2026 a página tem dois canais no topo da lista: **WhatsApp** (este documento) e **Chat do app**, o chat de
> ajuda do app web atendido por um agente de IA ([chat-de-ajuda.md](chat-de-ajuda.md)). O WhatsApp continua sem IA.

Superadmin › Atendimento reúne as conversas do WhatsApp da plataforma, atendidas pela equipe e pelas respostas
automáticas, sem IA. Saíram em 01/12/2026, por decisão do dono: o chat do app (painel Ajuda), o chat do site e da central
de ajuda e o assistente de IA que respondia nos três canais (as conversas do app e do site foram apagadas pela migração
`2026_12_01_120000_remove_ai_modules`). WhatsApp: [../integracoes/whatsapp.md](../integracoes/whatsapp.md); a estratégia
antiga do assistente fica como histórico em [../estrategia-suporte-ia.md](../estrategia-suporte-ia.md).

## Pontos de entrada

- Rotas (`routes/web.php`, grupo `superadmin:support`): `superadmin.support.index` (`GET /superadmin/atendimento`, com
  `?conversa=` e `?fila=aguardando|comigo|nao-lidas`) e as chamadas da tela em `superadmin.whatsapp.chat.*` (lista,
  agenda, iniciar, conversa com `?before=`, mensagem, arquivo, modelos, contato, digitando, assumir, devolver e respostas
  rápidas).
- Controller `Superadmin\WhatsAppChatController`; serviços `App\Services\WhatsApp\WhatsAppChat` (lista, filas, conversa,
  envio da equipe, resumo da conta) e `WhatsAppInbound` (respostas automáticas e aviso à equipe, pelo job
  `AnswerWhatsAppReply`); modelo `SupportConversation`.
- Telas: `Pages/Superadmin/Support/Index.vue` → `Components/Superadmin/WhatsApp/WaChat.vue` (`WaChatThread`,
  `WaChatComposer`, `WaChatContacts`, `WaChatTemplateDrawer`, `WaQuickRepliesDrawer`, `WaAccountSummary`); número do menu
  por `support_waiting` (`HandleInertiaRequests`) e o item do painel Hoje (`TodayBoard`), os dois por
  `WhatsAppChat::waitingCount()`.
- Testes: `SupportModuleTest`, `WhatsAppChatTest`, `WhatsAppBsuidTest`.

## Regras importantes

- O módulo `superadmin.support` não dá as Integrações (credenciais): a tela não leva a páginas de outros módulos sem o
  módulo de quem vê (link de Integrações, Usuários, Contas e Cobranças só com o módulo; o resumo da conta vem do servidor
  já cortado pelos módulos).
- Conversa sem mensagens (`last_message_at` vazio) é só um contato da agenda: não entra na lista nem nos contadores das
  filas, no número do menu ou no painel Hoje.
- Quem atende: `mode` ai|human (`ai` quer dizer **Automático**: só as respostas dos botões das jornadas e a do SAIR), `assigned_to` vazio
  com `mode` human = **Aguardando equipe**. Pedido de ajuda, reclamação ou texto livre (`WhatsAppChat::WAITING_INTENTS`)
  põem a conversa em Aguardando equipe e avisam a equipe no sino e por e-mail (só quem tem o módulo), sem
  confirmação automática à pessoa (07/12/2026): fora dos botões das jornadas e do SAIR, só a equipe responde. O cabeçalho oferece **Assumir conversa** quando ninguém assumiu e
  **Devolver para o automático** fora do automático; responder também assume. A equipe que ficou 24 h sem responder
  (`WhatsAppChat::HUMAN_IDLE_HOURS`) devolve sozinha quando a pessoa escreve de novo (e a conversa volta a aguardar).
- Triagem em pílulas **Todas · Aguardando equipe · Comigo · Não lidas**, sem filtro nem selo de canal.
- Mensagens anteriores (`?before=`, a data ISO 8601 do item mais antigo na tela): validada como data (inválida = 422),
  convertida ao fuso do banco e inclusiva (`<=`), porque a data vai ao segundo; a tela descarta os repetidos pela `key`.
- Os contatos do antigo chat do site (`support_contacts`, `support_conversations.contact_id`) ficam: guardam o
  consentimento (LGPD) e alimentam as jornadas `lead_*` do WhatsApp; continuam na agenda da Nova conversa com a origem
  "Chat do site".

## Chat do WhatsApp (Superadmin › Atendimento)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice; sem o assistente de IA e os outros canais desde 01/12/2026.

Chat do WhatsApp (Superadmin › **Atendimento**, item próprio do menu lateral com o ícone `Headset`, logo abaixo de Clientes, com o módulo próprio `superadmin.support` (sem as credenciais das Integrações): página `Superadmin/Support/Index` em `superadmin.support.index`, `/superadmin/atendimento`, que monta o `WaChat`; as chamadas da tela seguem em `superadmin.whatsapp.chat.*`; WhatsApp não tem mais a aba Chat e o `?tab=chat`/`?tab=messages` antigo de lá redireciona com a `conversa`): uma conversa por número ou, sem ele, por BSUID (`support_conversations` com `channel` `whatsapp`, modelo `SupportConversation`, `App\Services\WhatsApp\WhatsAppChat`; cada `WhatsappMessage` entra ao ser criada, com o texto em `body` e código/link mascarados por `TemplateSchema::render`), `mode` ai|human (Automático ou equipe) com assumir/devolver no log de atividades, resposta da equipe (texto, emoji e arquivo: imagem, vídeo, áudio e documento, cópia cifrada no disco de documentos) só na janela de 24 h (ação `chat_reply`, `WhatsAppService::sendText`/`sendMedia`), modelo aprovado pela equipe para começar conversa com número ou contato e depois das 24 h (`chat_template`, `sendTemplateNow`; marketing menos para quem pediu para parar e quem só aparece em envelopes, `WhatsAppChat::marketingBlocked`), arquivos recebidos baixados da Meta pela fila (`FetchWhatsAppMedia`, a Meta guarda só 7 dias), ✓✓ azuis ao abrir e "digitando" (`MetaClient::markRead`), respostas rápidas (`/atalho`, Setting `whatsapp.quick_replies`). Contato = a própria conversa: `contact_name`/`contact_source` (manual da equipe > usuário do mesmo celular > cadastro público > chat do site > signatário > perfil do WhatsApp em `name`); a agenda da Nova conversa (`WhatsAppChat::contacts`) lê users, signups, `support_contacts` (do antigo chat do site, com "aceitou ofertas") e recipients na hora, sem cópia; modelo de marketing pelo Chat para todos, menos quem pediu para parar (também por outro cadastro, contato ou conversa do mesmo número) e quem o ODSign só conhece como signatário (Política de privacidade, item 12.1); conversa sem mensagens é só contato (fora da lista). Mensagem recebida: `WhatsAppInbound` responde pela fila (`AnswerWhatsAppReply`) com a resposta automática de sempre (confirmação, "Recebemos o seu pedido de ajuda…", agradecimentos; no máximo 3 por hora para a mesma pessoa) e avisa a equipe no pedido de ajuda, na reclamação e no texto livre; com alguém atendendo, nada automático sai (só a confirmação do SAIR); a equipe que assume tem a palavra. Detalhes: `docs/integracoes/whatsapp.md`.

## Chat do app e chat do site

Saíram em 01/12/2026: o painel Ajuda do app (`HelpFab`, `HelpPanel`, rotas `/ajuda/*`, `AppSupport`, `support_messages`), com a aba de artigos da central, e o chat do site e da central de ajuda (`SiteSupport`, rotas `/api/public/site/chat*`). O `/api/public/site` continua devolvendo `chat: {enabled: false}` para o site esconder o botão (`docs/site-e-ajuda.md`). No mesmo dia saíram as colunas que só a IA e os chats usavam (`channel`, o ciclo do atendimento com `opened_at`, `nudged_at`, `rating_requested_at`, `closed_at` e `rating`, `answered_reply_id`, `handoff_reason`, a identidade confirmada `verified_user_id`/`verified_at` e o `contact_id` do site; migração `2026_12_01_150000`): o resumo da conta mostra sempre o cadastro com o mesmo celular como pista, sem identidade confirmada. A leitura dos artigos da central (`HelpCenter`, cache e cópia do `artigos.json`) também saiu; fica só `HelpCenter::url`.

## Integridade

### Revisão de 23/11/2026 14:19

Achados e correções:

1. **Média — mensagens anteriores perdidas no mesmo segundo** (`WhatsAppChat::items`): a página anterior pedia só o que
   era estritamente mais antigo que o primeiro item da tela (`<`), com a data ao segundo; um item do mesmo segundo que
   ficou fora da página (por exemplo, a mensagem da pessoa e o registro de quem assumiu) nunca aparecia. Corrigido:
   comparação inclusiva (`<=`), com a tela descartando os repetidos pela `key` (já fazia).
2. **Média — `?before=` sem validação** (`WhatsAppChatController::show`): data inválida ia direto ao `Carbon::parse` e
   virava erro 500; data com outro deslocamento era comparada no fuso errado. Corrigido: regra `date` (422) e conversão
   ao fuso do app.
3. **Média — "Abrir Integrações" para quem só tem o Atendimento** (`WaAssistantDrawer.vue`): o aviso "Ainda não
   responde" levava a uma página proibida (403). Corrigido: o link só com `superadmin.integrations`; sem ele, o texto
   pede a quem cuida das Integrações.
4. **Média — conversa aguardando a equipe sem "Assumir"** (`WaChatThread.vue`): com `mode` human e ninguém atribuído, o
   cabeçalho só mostrava "Devolver"; para assumir era preciso responder. Corrigido: "Assumir conversa" também nesse caso,
   ao lado do "Devolver".
5. **Baixa — contadores com conversas que a lista esconde** (`WhatsAppChat::counts`/`waitingCount`, `TodayBoard`): o
   contato aberto pela Nova conversa e assumido antes do modelo contava em "Comigo" sem aparecer na lista; o painel Hoje
   tinha uma cópia própria da contagem. Corrigido: só conversas com mensagens, e o painel Hoje usa `waitingCount()`.
6. **Baixa — erro ao carregar mensagens anteriores sem aviso** (`WaChat.vue`): a promessa rejeitava sem tratamento.
   Corrigido: aviso de erro (toast).

Testes novos em `SupportModuleTest`: `test_older_messages_keep_the_items_of_the_same_second_and_reject_an_invalid_date` e
`test_queue_counters_only_count_the_conversations_of_the_list`.

Verificações: `php artisan test` (suíte inteira), `vendor/bin/pint --test`, `npx vue-tsc --noEmit`,
`npx eslint resources/js` e `vite build`, todas passando.

Status: **íntegro**.
