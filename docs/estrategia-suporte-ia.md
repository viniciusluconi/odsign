# Suporte por IA em todos os canais (proposta de 12/11/2026)

> **Histórico.** Em 01/12/2026, por decisão do dono, saíram o assistente de IA (WhatsApp, app e site), o chat do app (painel Ajuda) e o chat do site e da central de ajuda. O Atendimento ficou só com o WhatsApp, com a equipe e as respostas automáticas, sem IA (`docs/modulos/superadmin-support.md`). Este documento fica como registro da proposta e do que foi feito até lá; nada do que ele descreve vale para o código atual.

Proposta para melhorar o assistente de IA do WhatsApp e levar a mesma IA para o site, a central de ajuda e o app,
com todas as conversas no mesmo Chat do Superadmin. Só a fase 0 foi implementada (13/11/2026, seção 9); o resto é o
estudo, com o que o código permitia em 12/11/2026, o que os outros SaaS fazem e as decisões que ficam com você
(seção 10).

## 1. Resumo

- **Dá para fazer reaproveitando quase tudo.** O núcleo da IA (`SupportAssistant`), as ferramentas (`SupportTools`),
  o ciclo de atendimento (abre, lembrete, encerra, nota), o Chat do Superadmin e a central de notificações servem aos
  novos canais. O que muda: tirar do núcleo três pontos presos ao WhatsApp (histórico, envio e formatação), guardar as
  mensagens do site e do app numa tabela própria, criar contatos de verdade (pessoa com e-mail, celular e usuário) e
  abrir rotas do chat sem sessão para o site.
- **O maior ganho está em a IA resolver, não só explicar.** Hoje ela lê (conta, envelopes, convites) e manda o link de
  nova senha. Os problemas mais comuns da central de ajuda (convite que não chegou, código que não chegou, link
  inválido, limite atingido, conta suspensa) pedem primeiro um diagnóstico que o app já tem como montar (entrega do
  WhatsApp e do SMS, bloqueios, `sendErrors`, cotas) e depois ações que ele já executa: reenviar, restaurar da lixeira,
  copiar um envelope expirado, reprocessar a prova, mandar a segunda via. Proposta: a IA prepara a ação, a pessoa
  confirma num botão e o servidor executa (o modelo nunca executa sozinho).
- **Parte do atendimento nasce no próprio produto.** Cada lembrete troca o link e o anterior deixa de valer, não há
  reenvio para uma pessoa só nem "alterar prazo", e o e-mail não tem registro de entrega (seção 4.4). Corrigir isso
  reduz chamados e abre ações novas para a IA.
- **Ver o que a pessoa manda.** Capturas de tela e PDFs o Claude já lê; áudio, que no Brasil é o jeito comum de
  falar no WhatsApp, precisa de transcrição local (como o OCR do Tesseract).
- **Antes de ligar em produção:** incluir a Anthropic na Política de Privacidade e no Acordo de tratamento de dados
  (o assistente manda dados de envelopes e destinatários para a API; o acordo pede 30 dias de aviso para suboperador
  novo), garantir que a IA mostre o caminho para a equipe quando pedirem (exigência da política do WhatsApp Business
  de 23/09/2026), aceitar mensagens do WhatsApp sem o número (nome de usuário, desde abril de 2026) e dar à IA uma
  fila própria (hoje ela divide o único worker com e-mails e envios).

## 2. Onde estamos (conferido no código)

Retrato de 12/11/2026, antes da fase 0; o que ela resolveu está na seção 9.

### O que já está bom e fica

| Ponto | Onde |
|---|---|
| Conversa natural com roteiro de tom e exemplos; estado do atendimento numa mensagem de sistema fora do cache | `SupportAssistant::systemPrompt`, `context` |
| Conhecimento gerado do código (16 áreas) + central de ajuda (85 artigos) + planos ao vivo | `ProductReference`, `HelpCenter` (o `artigos.json` da central, no site), `PlanCatalog` |
| Identidade só pelo código no e-mail da conta, respostas neutras (não revelam quem tem conta), Superadmin nunca atendido | `SupportTools::sendCode/confirm/user` |
| Mensagens em sequência juntadas (4 s), trava por conversa, 20 respostas/h, 6 rodadas, 60 s | `SupportAssistant` |
| Quem assume tem a palavra (a resposta da IA é descartada) | `SupportAssistant::respond` |
| Ciclo de atendimento com lembrete único, encerramento e nota; números no Chat | `WhatsAppChat::stats`, `followUps` |
| Cache do prompt, refusal com fallback do servidor, ferramentas em ordem fixa | `callModel` |

### Lacunas

1. **Só lê.** Para tudo que exige ação a resposta é "faça pelo app" ou "fale com quem enviou", mesmo quando a
   pessoa já confirmou a identidade e tem permissão para fazer aquilo no app.
2. **Não vê arquivos.** O prompt diz "você não vê imagens, áudios, vídeos nem arquivos", mas o Chat já baixa e cifra
   tudo o que chega (`FetchWhatsAppMedia`). Captura de tela de erro é o anexo mais comum em suporte de SaaS.
3. **Sem diagnóstico.** `ver_envelopes` mostra a situação de cada destinatário, mas não se o convite ou o código foi
   entregue, lido ou falhou (o app guarda a situação de cada WhatsApp e SMS; do e-mail, só "na fila" e "aberto"), nem
   por que um envelope não envia (`EnvelopeService::sendErrors`) ou por que uma opção não aparece
   (`EnvelopeService::authOptions`, plano, cota). Também ignora o perfil Visualizador e os envelopes recebidos.
4. **Signatário atendido pela metade.** `ver_convites` lista o que este número recebeu; para o resto a resposta é
   "cabe a quem enviou", e nem bloqueio do código de acesso nem espera para pedir outro código são consultados.
5. **Preso ao WhatsApp.** O núcleo lê `WhatsappConversation`/`WhatsappReply`, envia por `WhatsAppService::sendText`,
   formata para o WhatsApp (`clean`) e o prompt fala só do WhatsApp.
6. **Referência fora do prompt.** A referência gerada tem 135.876 caracteres, acima do limite de 60 mil
   (`REFERENCE_INLINE_CHARS`): só o mapa vai no prompt e a IA gasta rodadas de `buscar`/`ler` (cada rodada é mais uma
   chamada ao modelo, segundos a mais por resposta). Medida com `count_tokens` em 13/11/2026, a referência inteira
   soma 58.808 tokens e o prompt inteiro fica perto de 70 mil (12.526 só com o mapa), bem abaixo dos 200 mil que a
   Anthropic indica como limite para pôr a base inteira no prompt com cache, em vez de busca.
7. **Sem medição de custo.** O uso de tokens de cada resposta não é gravado; não há teto de gasto (necessário antes de
   abrir um chat público no site) nem um conjunto de conversas de teste para conferir mudanças de prompt ou de modelo.
8. **Sem "digitando…" enquanto a IA pensa.** A equipe já mostra (`MetaClient::markRead` com `typing`); a IA, que leva
   de 5 a 60 s, não.
9. **Nota e confirmações por texto.** A nota depende de `parseRating`; o WhatsApp tem botões e listas interativas na
   janela de 24 h, e o app só lê o título do botão (`WhatsAppInbound::store`), não o `id`.
10. **Infraestrutura.** Um único worker de fila (`queue:work`) atende e-mails, envios e a IA (uma resposta pode ocupar
    o worker por até 60 s), e o servidor web é o `php -S` com 4 workers: não dá para segurar conexões abertas (SSE,
    long polling) para o chat do site.
11. **LGPD.** A Política de Privacidade lista AWS, Hostinger, Asaas, Meta, SMS Mais, Google (Firebase, códigos por SMS desde 04/12/2026; a Comtele saiu) e FreeTSA, e o Acordo de
    tratamento de dados lista os suboperadores dos Dados do Cliente, mas nenhum dos dois cita a Anthropic. Com o
    assistente ligado, nomes, e-mails, assuntos de envelopes e nomes de destinatários vão para a API nos EUA. O item
    7.2 do acordo pede aviso de 30 dias antes de incluir suboperador que trate Dados do Cliente.
12. **Documentação divergente.** `docs/estrategia-whatsapp.md` (seção 6) ainda diz que a IA "passa para a equipe
    quando precisa"; desde 12/11/2026 ela não passa (`docs/integracoes/whatsapp.md`, "Resolve sempre").
13. **Caminho para a equipe.** A política do WhatsApp Business exige um caminho claro para falar com uma pessoa
    (seção 3). O "resolve sempre" atende se a IA mostrar o Fale conosco ou um e-mail sempre que alguém pedir, mas o
    prompt só cita o contato para o que ela não executa e manda nunca dizer que alguém da equipe vai entrar em contato.
    E o botão **Falar com alguém** das jornadas cai na IA.
14. **Mensagem sem número.** Quem ativou nome de usuário no WhatsApp pode chegar sem o número no webhook (vem só o
    `user_id`, o BSUID). `WhatsAppInbound::store` descarta mensagem sem `from`: hoje quase todos respondem a um convite
    ou código (a Meta manda o número quando a empresa falou com ele nos últimos 30 dias), mas quem chegar pelo site
    com nome de usuário ativo some sem aviso.

## 3. O que os outros SaaS fazem

Pesquisa de 12/11/2026 na documentação oficial de cada um (números de fornecedor são do próprio fornecedor).

| Tema | Como o mercado faz | Exemplos | O que trazemos |
|---|---|---|---|
| Ações | Roteiros em linguagem natural com passos fixos (condições, quando chamar cada ação, o que fazer se falhar), em vez de deixar tudo para o modelo | Intercom Fin Procedures, Zendesk generative procedures, Decagon AOPs, Sierra Agent SDK | roteiros de resolução (seção 7) |
| Confirmação | O cliente confirma antes de toda ação difícil de desfazer, vendo o que foi encontrado; ligada por padrão nas irreversíveis | Intercom, Gorgias ("Customer confirmation"), Freshdesk Freddy | preparar, confirmar, executar (seção 5) |
| Identidade por ferramenta | Ferramentas que mexem na conta só existem depois da autenticação, conferida fora do modelo; e-mail digitado serve para achar o contato, não prova quem é | Sierra, Chatwoot ("Require email verification"), Intercom (código por e-mail antes da ação) | níveis de identidade (seção 5) |
| Identificadores | Nada de id digitado nem e-mail como chave; o cliente escolhe entre opções que vêm da identidade segura, e o backend confere a autorização | Intercom data connectors, OWASP LLM06 | alvo escolhido de lista devolvida pela ferramenta |
| Usuário logado | Token assinado pelo backend (JWT ou HMAC), porque o widget é de terceiros e roda no site do cliente | Intercom (trocou o HMAC por JWT), Zendesk, Chatwoot, Crisp | aqui o chat do app fala com o próprio backend pela sessão: não precisa de token extra |
| Contatos | Uma pessoa com várias identidades e uma conversa por canal; o visitante vira usuário, nunca o contrário; fusão só com identidade confirmada | Chatwoot (Contact, ContactInbox, Conversation), Intercom (lead e user) | contatos (seção 6.3) |
| Continuidade | Resposta por e-mail quando o visitante saiu, com a resposta dele voltando à conversa; "continuar no WhatsApp", com QR Code no computador | Chatwoot, Intercom, Zendesk | seção 6.8 |
| Humano sem transferir | A IA segura a resposta incerta e pergunta a alguém da equipe, que aprova, completa ou assume; a pessoa vê "vou confirmar com a equipe"; prazo de 24 h | Intercom "Ask for input" | "Consultar a equipe" (decisão 1) |
| Quando escalar | Só com pedido claro de falar com alguém, frustração forte ou conversa em círculo: escalar cedo derruba a resolução | Intercom | caminho para a equipe (seção 7, item 1) |
| Copiloto | Rascunho de resposta, resumo, ajuste de tom, perguntas sobre a conversa | Intercom Copilot, Chatwoot Copilot, Octadesk WOZ | seção 7 |
| Métricas | Resolução confirmada separada da presumida, reabertura, verificação por modelo, nota por conversa; contenção não é resolução | Intercom (US$ 0,99 por resolução), Zendesk, HubSpot | seção 7 |
| Lacunas | Assuntos agrupados pela IA, relatório semanal e sugestões de conteúdo; cada pergunta sem solução vira lacuna de conteúdo, de dado ou de ação | Intercom Insights e Suggestions | seção 7 |
| Testes | Clientes simulados por IA, um juiz e ferramentas simuladas, antes de cada mudança | Intercom Simulations e Evals, Sierra, Decagon, Ada ("Mock in simulations") | `assistant:eval` (seção 7) |
| Arquivos e voz | Capturas de tela lidas sempre; áudios do WhatsApp transcritos automaticamente | Intercom (Fin Vision e transcrição), Digisac, Octadesk | seção 7 |
| Segurança | Poucas ferramentas e permissões, rodar no contexto do usuário, aprovação do usuário, conteúdo externo tratado como dado, filtro de saída para dados pessoais, limites contra conta de API estourada | OWASP LLM Top 10 2025, Sierra (auditor de saída), Chatwoot (só campos estruturados) | seções 5 e 6.6 |
| Antirrobô e tempo real | Prova de trabalho automática contra enxurradas; WebSocket com reserva | Crisp, Cloudflare Turnstile; Intercom, Chatwoot (ActionCable), Laravel Reverb | seções 6.5 e 6.6 |

**Concorrentes de assinatura.** A Clicksign tem WhatsApp 24 h com assistente virtual, equipe em dias úteis das 9h às
18h e um balão de ajuda dentro do produto. A ZapSign atende pelo WhatsApp com consultores e tem servidor MCP para
agentes. A Docusign tem robô, chat ao vivo e o Iris, que explica o documento ao signatário (EUA, Reino Unido e
Austrália). D4Sign e Autentique ficam no e-mail e na central de ajuda. A pesquisa não achou nenhum com IA que atenda o
signatário sobre o próprio convite (código que não chegou, bloqueio, link): é onde o ODSign pode se diferenciar.

**Brasil e Meta.**

- A proibição de assistentes de IA de uso geral no WhatsApp (15/01/2026) não atinge empresas que usam IA para atender
  os próprios clientes, e os números +55 ficaram fora dela por decisão do CADE.
- A política do WhatsApp Business (23/09/2026) permite automação na janela de 24 h, mas exige caminhos de
  escalonamento "imediatos, claros e diretos": transferência no chat, telefone, e-mail, suporte no site ou formulário.
- Os termos da plataforma proíbem usar os dados do WhatsApp para treinar modelos de IA; a API da Anthropic não treina
  com os dados enviados, por padrão.
- Desde abril de 2026 os webhooks trazem o `user_id` (BSUID) e podem vir sem o número de quem ativou nome de usuário,
  salvo se a empresa falou com esse número nos últimos 30 dias ou ele está na agenda dela.

Fontes: [Fin Procedures](https://fin.ai/learn/fin-procedures-guide) ·
[Intercom data connectors](https://fin.ai/help/en/articles/11112969-designing-and-using-your-apis-with-data-connectors) ·
[Intercom Ask for input](https://www.intercom.com/help/en/articles/16198358-ask-a-teammate-for-help-with-fin-s-replies-human-in-the-loop) ·
[Intercom escalonamento](https://www.intercom.com/help/en/articles/12396892-manage-fin-ai-agent-s-escalation-guidance-and-rules) ·
[Intercom Insights](https://www.intercom.com/help/en/articles/10576273-measure-customer-service-with-insights-built-for-the-ai-agent-era) ·
[Intercom testes](https://www.intercom.com/help/en/articles/14077180-evals-vs-simulations-vs-batch-tests-vs-previews) ·
[Zendesk generative procedures](https://support.zendesk.com/hc/en-us/articles/10473649691418-About-generative-procedures-for-AI-agents) ·
[Gorgias ações](https://helpcenter.gorgias.com/en-US/create-an-action-for-ai-agent-567325) ·
[Sierra defesa em camadas](https://sierra.ai/blog/defense-in-depth-in-the-age-of-agents) ·
[Chatwoot custom tools](https://chatwoot.com/hc/user-guide/articles/1775045339-v2-_-how-to-set-up-custom-tools-for-captain) ·
[Chatwoot identidade](https://www.chatwoot.com/hc/user-guide/articles/1782283175-understanding-contact-identity-and-identity-validation-in-chatwoot) ·
[OWASP LLM06](https://genai.owasp.org/llmrisk/llm062025-excessive-agency/) ·
[Clicksign suporte](https://www.clicksign.com/suporte) ·
[Política do WhatsApp Business](https://whatsappbusiness.com/policy/) ·
[BSUID](https://developers.facebook.com/documentation/business-messaging/whatsapp/business-scoped-user-ids) ·
[Contextual Retrieval (base no prompt)](https://www.anthropic.com/news/contextual-retrieval).

## 4. Ações que a IA pode executar

Inventário do que o app já faz, com a permissão de cada operação e o efeito colateral (conferido no código em
12/11/2026). Perfis do cliente: administrador, remetente e visualizador (`User::ROLES`); gerenciar um envelope
(reenviar, anular, corrigir, excluir, restaurar) é do administrador da conta ou do remetente do envelope.

### 4.1 Diagnóstico (só leitura): o maior ganho

| Ferramenta proposta | O que responde | De onde vem | Quem pode |
|---|---|---|---|
| `diagnosticar_envelope` | por destinatário: situação, quando foi convidado e lembrado, validade do link, se abriu, entrega do WhatsApp e do SMS (entregue, lido ou falhou, com o motivo em português, como o erro 131026 "o número não tem WhatsApp") e o aviso de falha de entrega do sino | trilha (`AuditEvent`), `Recipient`, `WhatsappMessage`, `SmsMessage`, `MetaApiException`, aviso `envelope.delivery_failed` | quem vê o envelope (`Envelope::visibleTo`) |
| `por_que_nao_envia` | a lista exata do que impede o envio de um rascunho, a cota do mês e por que uma forma de envio ou de autenticação não aparece | `EnvelopeService::sendErrors`, `authOptions`, `senderOptions`, `Account::limit` | quem pode enviar (gate `send`) |
| `situacao_do_signatario` | código de acesso bloqueado (minutos que faltam), espera para pedir outro código, código pendente, envelope expirado, anulado ou em correção | `SigningService::accessCodeLockedFor`, `VerificationCodes::cooldown`/`pending`, estado da página de assinatura | o próprio signatário (pelo número que recebeu o convite ou pelo link pessoal) |
| `verificar_documento` | autenticidade pelo código ou hash, carimbo do tempo e selo | `VerifyController`, `Presenter::proofs` | qualquer pessoa (já é público) |
| `segunda_via` | link da fatura em aberto e Pix ou boleto do pedido pendente | `payments.invoice_url`, `BillingService::pixFor`/`boletoFor` | administrador da conta |
| `situacao_da_plataforma` | um resumo "normal" ou "instável" de WhatsApp, SMS, e-mail e fila, para a IA não culpar a pessoa quando o problema é nosso | prontidão das ações (`WhatsAppService`, `SmsService`), provedores pausados (`SmsProviders`), `SystemInfo` | todos (só o resumo) |
| `ver_webhooks` | últimas entregas de cada webhook com o status HTTP e o erro | entregas do `WebhookDispatcher` | administrador (funcionalidade `webhooks`) |
| `ver_avisos` | por que um aviso não chegou: preferência desligada, aviso de "visualizado" desligado na conta | `NotificationCatalog::wants`, `NotificationCenter::feed` | o próprio usuário |
| links | download autenticado (assinado, original, trilha .zip), verificação (`verificar.odsign.com.br/…`) e a tela certa do app | `envelopes.download`, `ShortLink::verify` | quem vê o envelope |

O e-mail é o ponto cego: o app só registra que o convite entrou na fila e, depois, se foi aberto (`delivered`). Para
"não recebi o e-mail" a IA consegue dizer "saiu às 14h02 e ainda não foi aberto", não "foi entregue" nem "voltou"
(seção 4.4, item 4).

### 4.2 Ações com confirmação (preparar, confirmar, executar)

| Ação | Serviço que já existe | Quem | Efeitos | Cuidados |
|---|---|---|---|---|
| Restaurar envelope ou modelo da lixeira | `EnvelopeService::restore`, restauração de modelos | administrador ou remetente/dono | trilha `restored` e log de atividades | a de menor risco |
| Copiar envelope expirado ou anulado como rascunho | `EnvelopeService::duplicate` | quem pode enviar | rascunho novo (trilha `created`), arquivos copiados | a pessoa revisa e envia pela tela (link direto para o rascunho) |
| Reprocessar carimbo ou selo que falhou | `ProofManager::retry` | administrador ou remetente | idempotente; trilha `timestamped`/`sealed` ao concluir | nenhum |
| Mandar a segunda via ao e-mail da conta | o mesmo envio de `Superadmin\BillingController` (hoje só da equipe) | administrador | e-mail com o link da fatura | só para o e-mail cadastrado |
| Testar um webhook | `SettingsController::testWebhook` | administrador | chamada de teste (síncrona, até 10 por minuto) | mostra o status HTTP devolvido |
| Reenviar o envelope | `EnvelopeService::resend` | administrador ou remetente | **todos** os pendentes da vez recebem um link novo e o anterior deixa de valer; e-mail e WhatsApp ou SMS (gasta cota); trilha `resent`; o relógio dos lembretes recomeça | teto próprio (por exemplo, 2 por envelope por dia) e a IA avisa que os links antigos param de funcionar |
| Registrar pedido (cancelar ou trocar plano, reembolso, excluir conta, pedido de titular) | novo | administrador ou o titular | protocolo por e-mail, aviso no sino da equipe, marca na conversa | a IA registra; quem executa é a equipe |

### 4.3 Só pela tela (a IA explica e manda o link)

Anular (irreversível); corrigir destinatários (vários passos, apaga quem ficar fora da lista enviada, refaz os links,
descarta fotos e CPF já informados e é barrado depois da primeira assinatura); mudar o prazo (só existe pela correção,
contando de novo a partir de agora); cancelar pedido de plano pendente; mudar perfil ou bloquear usuário; criar usuário
(o administrador escolhe a senha); revogar token; ver fotos de documento pessoal; suspender conta.

### 4.4 Lacunas do produto que geram atendimento

A IA não resolve o que o app não faz. Itens achados no inventário, que reduzem chamados e abrem ações novas:

1. **Cada lembrete e cada reenvio trocam o link** e o anterior para de funcionar (`ProcessEnvelopeSchedules`: "o novo
   link substitui o anterior"); **Assinar agora** também troca o link do e-mail. Quem abre um e-mail antigo vê "Link
   inválido", um dos artigos da solução de problemas. Proposta: manter o link anterior válido até a própria validade,
   como `Recipient::issueToken(keepCurrent: true)` já faz na conclusão, ou a página do link inválido oferecer "Receber
   um link novo" no mesmo contato.
2. **Não há reenvio para uma pessoa só** nem "lembrar agora": o reenvio vai para todos os pendentes da vez.
3. **Não há "alterar prazo"**: só pela correção, contando de novo a partir de agora, e impossível depois de uma
   assinatura.
4. **E-mail sem registro de entrega**: "Convite enviado" quer dizer "na fila"; devoluções não são lidas. Proposta:
   guardar o Message-ID de cada envio e as devoluções (caixa de retorno ou um provedor com webhook) e mostrar o estado
   no envelope, para o remetente e para a IA.
5. **A página do envelope não mostra ao remetente a entrega do WhatsApp e do SMS**, que o app já guarda.
6. **A recusa da foto do documento ou da selfie** só vai para o log do servidor, sem o motivo guardado: nem o remetente
   nem a IA sabem por que não passou.
7. **Webhook sem "reenviar entrega"**: o trabalho é idempotente, falta o botão.
8. **Permissões espalhadas nos controllers** (`app/Policies` está vazio): extrair para Policies, usadas pelo app, pela
   API e pelo assistente, evita que cada ferramenta copie a regra.
9. **`ver_envelopes` diverge do app**: ignora o perfil Visualizador e os envelopes recebidos (o app usa `visibleTo`).
10. **A conferir**: a correção parece barrada quando a conta está no limite de envelopes do mês, porque o próprio
    envelope entra na conta (`EnvelopeService::send`; leitura do código, não executado).
11. **Cotas do mês viram às 21h de Brasília do último dia**, porque o app roda em UTC (`config/app.php`).

### 4.5 Autoria das ações da IA

A IA roda numa fila: sem `auth()->user()`, sem conta ativa (`Tenant`), com `feature()` caindo no padrão global e com o
`AuditLogger` gravando "Sistema" (ou o signatário, quando recebe um destinatário) como autor. Para cada ação:

1. Rodar como o usuário confirmado: `Auth::setUser` e `Tenant::set` (o mesmo que `AuthenticateToken` faz na API),
   conferindo de novo se ele está ativo e a regra da operação.
2. Estender o `AuditLogger` para gravar a origem `assistente` e, em `meta`, o canal e a conversa: a trilha mostra quem
   pediu e por onde.
3. Registrar no log de atividades e incluir a ação nos eventos do Chat (`WhatsAppChat::EVENTS`), para a equipe ver na
   conversa o que a IA fez.

## 5. Como a IA executa com segurança

**Preparar, confirmar, executar.** O modelo nunca executa uma ação sozinho:

1. A IA chama `preparar_acao` com o tipo e o alvo. O servidor confere a identidade, a permissão (as mesmas regras das
   telas), a situação do envelope e os limites, e grava a ação pendente (`support_actions`: tipo, alvo, resumo, quem
   pediu, canal, conversa, vale 10 min).
2. A resposta da IA sai com os botões **Confirmar** e **Cancelar** (no WhatsApp, botões interativos; no site e no app,
   botões do chat). Sem botão, vale um "sim" que chega logo em seguida, conferido pelo servidor, nunca pelo modelo.
3. O clique chega ao servidor com o `id` da ação. O servidor executa pelo mesmo serviço que a tela do app usa, grava o
   resultado e devolve à IA só o desfecho, para ela escrever a confirmação.

Assim nenhum texto (da pessoa, do assunto de um envelope, de uma página) convence o modelo a agir: cada execução tem um
clique humano ligado àquela ação.

**Níveis de identidade**, conferidos no código de cada ferramenta (nunca pelo modelo):

| Nível | Como se chega | Ferramentas |
|---|---|---|
| Qualquer pessoa | nada | conhecimento, planos, verificar documento, situação da plataforma, link de nova senha |
| Signatário | o número que recebeu o convite (WhatsApp) ou o link pessoal (página de assinatura) | os próprios convites e a situação deles |
| Identidade confirmada | código no e-mail da conta (24 h) ou a sessão do app | conta, envelopes, diagnóstico, segunda via |
| Ação | identidade confirmada há menos de 1 h (o Chatwoot usa 1 h) ou a sessão do app, mais o clique | ações com confirmação |

Regras que acompanham:

- **Identidade e conta vêm do servidor**: a ferramenta usa o usuário confirmado da conversa (como `verified()` faz
  hoje) ou o da sessão, nunca um id informado pelo modelo, e roda como ele (seção 4.5). O alvo sai de uma lista que a
  própria ferramenta devolveu na conversa (ids opacos que só valem nela).
- **Permissão igual à do app**: só o que aquele usuário, com aquele perfil, faria na tela (administrador da conta ou
  remetente do envelope; gates `send` e `account-admin`). Hoje essas regras estão nos controllers; extraí-las para
  Policies (seção 4.4) deixa app, API e assistente com a mesma fonte.
- **Registro verdadeiro**: na trilha do envelope o evento de sempre ("Convite reenviado"), com o autor real (quem
  pediu) e a origem `assistente`; no log de atividades, o canal e a conversa. A trilha é prova jurídica: não pode
  parecer que alguém fez o que não fez, nem que foi o "Sistema". A ação também aparece como registro na conversa do Chat.
- **Limites e idempotência**: teto por ação (por exemplo, 2 reenvios por envelope por dia), a mesma ação pendente
  não executa duas vezes, e só entram ações reversíveis ou que o app já faz sem Desfazer por natureza (reenviar).
- **Filtro de saída**: antes de enviar, o texto da IA passa por uma conferência sem modelo que mascara CPF ou CNPJ
  completos, códigos e links pessoais de assinatura (como o auditor de saída da Sierra).
- **Nunca pelo chat**: excluir em definitivo, anular envelope, corrigir destinatários, trocar o e-mail de acesso, mudar
  perfil de usuário, revogar token, alterar valores ou plano, cancelar pedido, mandar documento para um contato que não
  estava no envelope (seção 4.3).

## 6. Chat no site, na central de ajuda e no app

### 6.1 Onde aparece

| Onde | Como abre | Quem fala | Identidade |
|---|---|---|---|
| Site (`odsign.com.br`) | botão flutuante no canto inferior direito; painel de 380 × 600 no computador e tela cheia no celular | visitantes, clientes, signatários que chegam pelo Google | e-mail do formulário; dados da conta só depois do código no e-mail, como no WhatsApp |
| Central de ajuda (`docs.odsign.com.br`) | o mesmo botão e "Perguntar ao assistente" quando a busca não acha | os mesmos | a mesma |
| App (`app.odsign.com.br`) | botão **Ajuda** no cabeçalho, ao lado do sino, abrindo um painel lateral como o das notificações, com as abas **Conversar** e **Central de ajuda** | usuários logados | a sessão: identidade confirmada, sem código |
| Página de assinatura (fase 4) | "Precisa de ajuda?" no rodapé | signatário | o link pessoal: só o próprio convite |

No app o botão fica no cabeçalho, e não flutuando, para não cobrir botões da tela (Preparar, tabelas no celular).
Superadmin não vê o chat (já não é atendido pela IA) e o "acessar como" esconde o botão (é só leitura).

### 6.2 Dados da pessoa

- **Site e central**: antes da primeira mensagem, um cartão no próprio chat com **Nome** e **E-mail** (obrigatórios),
  **Celular com WhatsApp** (opcional, "para continuar pelo WhatsApp"), **Empresa** (opcional) e **Como podemos
  ajudar?**, tudo num passo só. Abaixo, o aviso: "Você vai conversar com o assistente virtual do ODSign (IA). A equipe
  pode ler e continuar a conversa. Usamos seus dados só para este atendimento. Política de Privacidade". Sem caixa de
  "concordo": a base legal é o atendimento (art. 7º, V e IX da LGPD), não o consentimento.
- Formulário em vez de a IA pedir os dados na conversa: dados validados (e-mail como no app, celular por
  `App\Support\Phone`), aviso de privacidade no momento da coleta e nenhum token gasto.
- **Mudança de 13/11/2026 (a seu pedido):** o formulário saiu. O chat abre já na conversa e o próprio assistente
  pergunta como pode ajudar, o nome e o WhatsApp (só esses dois dados), num roteiro fixo do navegador: os dados
  continuam validados (celular por `App\Support\Phone`), nenhum token é gasto antes da pergunta e nada vai ao servidor
  antes do WhatsApp. O contato passa a ser um por celular, ligado ao cadastro do mesmo celular só como pista, entra na
  agenda do Chat do WhatsApp e, com o aceite pedido uma vez no chat, recebe a jornada de quem não se cadastrou
  (`docs/estrategia-whatsapp.md`, seção 12). A resposta da equipe a quem saiu do chat vai pelo WhatsApp.
- **App**: nada a pedir. O painel mostra "Você está falando como Ana · ana@empresa.com" e o contato é o usuário.
- **Página de assinatura**: nome, e-mail e celular vêm do destinatário.

### 6.3 Contatos

Hoje o contato é a conversa do número. Com vários canais, a mesma pessoa terá a conversa do WhatsApp, a do site e a do
app, então o contato vira uma pessoa (`support_contacts`: nome, e-mail, celular, empresa, usuário ligado, origem,
primeira e última vez) e cada conversa aponta para ela.

- **WhatsApp**: pelo número, como hoje (usuário com o mesmo celular, cadastro público, signatário, perfil), e pelo
  BSUID (`user_id`), que a Meta manda mesmo quando omite o número: guardar desde já.
- **App**: pelo usuário.
- **Site**: pelo e-mail digitado. Se já existe contato ou usuário com esse e-mail, a equipe vê a ligação marcada como
  "e-mail não confirmado"; ela só vira a mesma pessoa quando o código do e-mail é confirmado.
- **Salvar contato** passa a valer para a pessoa (todos os canais) e a agenda da Nova conversa inclui os contatos do site.
- A IA só usa o histórico de outro canal com a identidade confirmada na conversa atual. Sem essa regra, quem digitasse
  o e-mail de outra pessoa no site herdaria o contexto dela.

### 6.4 O mesmo Chat do Superadmin

- O Chat sai de dentro de WhatsApp e vira um item próprio do menu (**Atendimento**), com o link antigo redirecionando;
  os ajustes do assistente vão junto, com um interruptor por canal (WhatsApp, Site e central, App). Feito em 13/11/2026
  (`/superadmin/atendimento`, ícone `Headset`).
- **Lista**: o canal num selo sobre o avatar e filtros rápidos Todos · WhatsApp · Site · App (hoje a lista é sem
  filtros por decisão de 12/11; com canais eles passam a ajudar). Ícones novos entram em `scripts/icons/map.json`.
- **Conversa**: a mesma linha do tempo. Site e app não têm janela de 24 h nem modelos aprovados; a caixa de mensagem
  manda texto e arquivo, e o visitante vê "digitando…" da equipe.
- **Cabeçalho**: dados do contato e, por canal, a página onde a conversa começou, origem (referência e UTM: o chat do
  site é também captação), navegador, "online agora" (última consulta há menos de 30 s), usuário, conta e plano
  ligados, identidade confirmada; no app, a tela em que a pessoa estava ao abrir o chat, e o atalho **Acessar como**
  (só leitura, `superadmin.impersonate`) para a equipe ver o que a pessoa vê.
- **Pessoa saiu da página**: a resposta da equipe também vai por e-mail (layout único do `Notifier`) com o botão
  **Continuar a conversa**, que reabre o chat.
- **Sino**: o tipo `platform.whatsapp_support` vira um aviso de atendimento com o canal (catálogo, disparo e teste em
  `NotificationCenterTest`, como manda a central de notificações).

### 6.5 Transporte e tempo real

- **Site e central** (fora deste repositório desde 18/11/2026): o site chama a API pública do app com a chave dele
  (`/api/public/site/chat*`, `PublicSiteController`). O começo da conversa devolve um token aleatório (aqui guardado só
  como hash), que o site guarda num cookie dele e repassa em `X-Chat-Token`; limite por quem está no site (o IP
  repassado em `X-Visitor-Ip`) e por token.
- **App**: rotas com sessão; uma conversa contínua por usuário, com atendimentos como no WhatsApp.
- **Atualização**: consulta curta e adaptativa: a cada 2 s esperando a resposta da IA (até 60 s), a cada 10 a 15 s
  parado, pausada com a aba oculta; `?depois={id}` devolve só o que é novo. Nada de SSE ou long polling com os 4
  workers do `php -S`. "Digitando…" por um campo na conversa enquanto a IA ou a equipe escreve. Com volume alto,
  Laravel Reverb (websockets) num contêiner próprio.
- **Fila**: fila `assistant` com worker próprio (`queue:work --queue=assistant --timeout=160`), usada também por
  `AnswerWhatsAppReply`; e-mails e envios deixam de esperar a IA.

### 6.6 Abuso e custo no site

- O mesmo antirrobô do Fale conosco (campo isca e tempo mínimo), conversas por IP por dia, mensagens por conversa por
  hora (hoje 20), mensagem de até 2.000 caracteres e **teto de gasto diário por canal** (a partir do uso gravado em cada
  resposta): passou do teto, o chat vira "deixe sua mensagem" (a equipe responde por e-mail) e a equipe recebe o aviso.
- Se aparecer abuso: captcha por prova de trabalho hospedado no próprio app (ALTCHA, código aberto), mantendo o site
  sem scripts nem cookies de terceiros, em vez de reCAPTCHA ou Turnstile.
- Só assuntos do ODSign em todos os canais: no WhatsApp é regra da Meta; no site, segura o custo e o abuso.

### 6.7 Formato por canal

- **WhatsApp**: como hoje (`*negrito*`, endereço por extenso, até 4.096 caracteres), mais botões e listas interativas.
- **Site e app**: Markdown leve (negrito, listas, links) sanitizado e componentes do chat: botões de confirmação,
  cartão de artigo (título, link e a captura de `public/media/docs`), cartão de plano (anual primeiro, economia
  calculada), link para a tela certa do app ("Abrir Configurações › API") e **Continuar no WhatsApp**.

### 6.8 Continuidade entre canais

- **Continuar no WhatsApp**: link `wa.me` com o texto pronto e um código curto do atendimento (QR Code no computador,
  como no Zendesk); ao chegar, o `WhatsAppInbound` liga as duas conversas no mesmo contato. Hoje não há link `wa.me`
  em lugar nenhum do site.
- **E-mail**: resposta quando a pessoa saiu e, opcionalmente, a transcrição ao encerrar. Depois, responder pelo próprio
  e-mail com a resposta voltando à conversa (endereço `reply+token`, como no Chatwoot), o que exige ler a caixa de
  entrada.
- **Fale conosco**: hoje só manda e-mail e aviso no sino (`PageController::sendContact`). Proposta: abrir também uma
  conversa no Chat (canal Formulário), respondida por e-mail a partir dali. O formulário é a única entrada de suporte
  que fica fora do Chat.

### 6.9 Componente

- Um componente Vue (`SupportChat`) para o app e a página de assinatura e, como exceção à regra "site sem Vue", uma
  ilha carregada só no clique do botão no site e na central (a página continua sem JavaScript de chat até a pessoa
  abrir). A alternativa é um chat em TypeScript puro para o site e outro em Vue para o app: duas telas para manter.
  Feito assim em 13/11/2026 (`resources/js/site/chat.ts` monta `SiteChat`, que usa `HelpFab`, `ChatWindow` e
  `ChatThread`, os mesmos do app).
- Segue o design system: tokens, ícones Bootstrap Icons, raios 8 e 10, foco e cursor globais, tela cheia em 390 px,
  `aria-live` para mensagens novas e navegação pelo teclado.

### 6.10 O que muda no código

```mermaid
flowchart LR
    WA[WhatsApp] --> CA[Canais]
    SITE[Site e central] --> CA
    APP[App] --> CA
    ASS[Página de assinatura] --> CA
    CA --> NU[Núcleo da IA: prompt, ferramentas, ciclo de atendimento]
    NU --> AC[Ações com confirmação]
    NU --> CHAT[Chat do Superadmin]
    CA --> CT[Contatos]
    CHAT --> CT
```

- **Núcleo sem canal**: o que hoje é `SupportAssistant` vira o núcleo (`App\Services\Support`), e cada canal implementa
  quatro coisas: o histórico para o modelo, a entrega da resposta, o formato do texto e a seção do prompt com as regras
  do canal (o WhatsApp mantém a regra da Meta; o app diz quem está logado e em que tela). As ferramentas viram conjuntos
  (conhecimento, identidade, conta, signatário, ações, atendimento) que cada canal liga conforme a identidade.
- **Prompt e cache**: ordem fixa (ferramentas, núcleo, seção do canal, referência) e um conjunto de ferramentas estável
  por canal; o cache fica separado por canal, o que custa pouco.
- **Dados**: `whatsapp_conversations` vira `support_conversations` (com o Chat em produção há dois dias, renomear agora
  é barato), com `channel`, `contact_id`, o hash do token do visitante, origem (página, referência, UTM), "visto por
  último" e "digitando até"; `wa_id` passa a ser opcional. As mensagens do WhatsApp continuam em `whatsapp_messages` e
  `whatsapp_replies`; as do site e do app vão para `support_messages` (direção, origem IA, equipe ou sistema, texto,
  anexos cifrados, botões, uso de tokens, lida). Novas: `support_contacts` e `support_actions`.
- **Rotas**: no site e na central, criar a conversa, ler o que é novo, mandar mensagem e responder a uma ação (com o
  token); no app, as mesmas com a sessão; no Superadmin, as de hoje (`superadmin.whatsapp.chat.*`) generalizadas.
- **Fila**: um trabalho de resposta para os canais novos e o `AnswerWhatsAppReply`, os dois na fila `assistant`.
- **Testes**: `WhatsAppChatTest` continua; novos para o chat do site (token, limites, identidade, ligação de contatos),
  para o app (sessão, "acessar como") e para o aviso novo em `NotificationCenterTest`. Atualizar o `CLAUDE.md` (Chat com
  canais, exceção do Vue no site).

## 7. Melhorias que valem para todos os canais

Rápidas (dias):

1. **Caminho para a equipe quando pedirem**: regra no prompt para, diante de um pedido claro de falar com alguém (ou
   do botão **Falar com alguém**), mostrar o Fale conosco ou o e-mail do suporte sem insistir em resolver; com
   frustração forte ou conversa em círculo, oferecer o mesmo caminho uma vez. Cumpre a política do WhatsApp sem
   transferir a conversa.
2. **"Digitando…" no WhatsApp** quando a IA começa a responder (`WhatsAppChat::markRead($c, true)` no início de
   `respond`; a Meta mostra por até 25 s ou até a mensagem chegar).
3. **Referência inteira no prompt**: medir com `count_tokens` e subir `REFERENCE_INLINE_CHARS` para caber os 135.876
   caracteres; conferir `cache_read_input_tokens` nas respostas seguintes. Menos rodadas, respostas mais rápidas.
4. **Gravar o uso de cada resposta** (entrada, cache lido e gravado, saída) na mensagem `chat_ai`: custo por atendimento
   e por canal no painel do assistente e base do teto de gasto.
5. **`strict: true` nas ferramentas** (os schemas já têm `additionalProperties: false`): argumentos sempre válidos.
6. **Fila própria para a IA** (seção 6.5).
7. **Mensagem sem número**: aceitar a mensagem que chega só com o `user_id` (BSUID), guardá-lo na conversa e usar o
   número quando ele vier.

Médias (semanas):

8. **Roteiros de resolução** para os problemas da solução de problemas (convite que não chegou, código que não chegou,
   link inválido ou expirado, limite atingido, conta suspensa, problemas com arquivos) e os de cobrança: Markdown em
   `resources/assistant/roteiros/`, editável pela equipe e no prompt em cache, com os passos de diagnóstico, quando
   oferecer cada ação e o que dizer em cada desfecho (como Fin Procedures, Zendesk generative procedures e Decagon
   AOPs). Servem também de base para os testes.
9. **Diagnóstico de entrega e de "por que não consigo"** (seção 4).
10. **Imagens e PDF para o modelo**: a imagem ou o PDF recebido (já baixado e cifrado) entra como bloco `image` ou
    `document` na mensagem da pessoa, até 5 MB; o prompt deixa de dizer que ela não vê arquivos. Nunca entram as fotos
    de documento pessoal e selfie da assinatura.
11. **Áudio**: o Claude não recebe áudio. Transcrição local (whisper.cpp com ffmpeg na imagem Docker, como o Tesseract
    do documento pessoal, sem serviço externo); o texto entra no histórico e aparece no Chat como "Transcrição". O
    ffmpeg também resolve a pendência de gravar áudio no Chat (OGG/Opus).
12. **Botões e listas do WhatsApp** na janela de 24 h: confirmação de ações (até 3 botões, título de até 20
    caracteres), nota de 1 a 5 (lista) e gravar o `id` do botão em `WhatsappReply` (hoje só o título).
13. **Resumo, assunto e lacunas ao encerrar** (saída estruturada pelo `AnthropicService::json`): números por assunto, um
    resumo curto para o próximo atendimento da mesma pessoa e o relatório semanal das perguntas sem solução, cada uma
    marcada como lacuna de conteúdo (falta artigo), de dado (falta ferramenta de leitura) ou de ação (falta ação), como
    o Intercom classifica.
14. **Métricas honestas**: resolução confirmada (a pessoa disse que resolveu ou deu a nota) separada da presumida (parou
    de responder), reabertura em 72 h, nota e custo por atendimento resolvido, por canal. Referência de mercado: o
    Intercom cobra US$ 0,99 por resolução do Fin.
15. **Copiloto no Chat**: **Sugerir resposta** (rascunho editável, com as ferramentas de leitura), **Resumir** conversas
    longas e as consultas da IA como registros recolhidos na conversa ("A IA consultou os envelopes"), para a equipe
    entender e revisar cada resposta.
16. **Avaliação antes de mudar**: 40 a 60 conversas de teste (reais, anonimizadas, e casos de ataque) com critérios
    objetivos (não revelou dados antes da identidade, usou a ferramenta certa, fato correto, tom), clientes simulados
    por IA, ferramentas simuladas e `php artisan assistant:eval` com nota por um modelo juiz, como Intercom, Sierra e
    Decagon fazem; roda antes de trocar prompt, modelo ou esforço. Cada rodada custa poucos dólares de API.
17. **Pedidos registrados**: cancelar ou trocar o plano, reembolso, excluir a conta e pedidos de titular (LGPD). Com a
    identidade confirmada, a IA registra o pedido (protocolo por e-mail, aviso no sino da equipe, marca na conversa) em
    vez de mandar a pessoa ao Fale conosco reescrever tudo. Não é passar a conversa: a IA continua atendendo.
18. **Ajuda proativa no app** quando um erro real acontece (envio barrado pelo limite, pagamento recusado, opção fora
    do plano): o botão **Ajuda** sugere a conversa já com o contexto, no máximo uma vez por erro e por dia.

## 8. LGPD e políticas

- **Política de Privacidade**: a Anthropic entre os operadores e nas transferências internacionais (atendimento pelo
  assistente virtual; Estados Unidos e outros países onde a Anthropic opera; mensagens, nome, e-mail, celular e os dados de conta mostrados no atendimento) e o chat do
  site nos dados coletados, como o Fale conosco, com a finalidade de atendimento.
- **Acordo de tratamento de dados**: a Anthropic como suboperador, com o aviso de 30 dias do item 7.2 (publicado em
  13/11/2026, vale a partir de 13/12/2026), porque as ferramentas leem assuntos de envelopes e nomes de destinatários
  (Dados do Cliente). Até 13/12/2026, dá para ligar o assistente com essas ferramentas mascarando nomes e assuntos
  (feito na fase 0: `LegalInfo::anthropicSubprocessor()`).
- **Cláusulas-padrão da ANPD** (Res. CD/ANPD 19/2024) para a transferência à Anthropic, junto da pendência que já
  existe para a Meta e o provedor de e-mail.
- **Transparência**: o chat diz que é IA antes da primeira mensagem; no WhatsApp a IA já se apresenta assim.
- **Retenção**: prazo para conversas e arquivos (por exemplo, 12 meses) com limpeza agendada, e exclusão a pedido.
- **Minimização**: nunca vão ao modelo fotos de documento ou selfie, CPF ou CNPJ completos, tokens, códigos ou links
  pessoais; e-mails de terceiros mascarados.
- **Marketing**: o chat do site não pede aceite de ofertas (a estratégia de relacionamento é só para usuários da
  plataforma).
- **WhatsApp**: caminho claro para falar com uma pessoa (política de 23/09/2026; seção 7, item 1) e nada de treinar
  modelos com os dados do WhatsApp (termos da Meta). A API da Anthropic não treina com os dados por padrão, e testes
  com conversas anonimizadas não treinam modelo.
- **A conferir com o jurídico**: a pesquisa encontrou um decreto federal de SAC de outubro de 2026 (13.135/2026, não
  conferido aqui) com regras para IA no atendimento de serviços regulados: humano acessível, protocolo e guarda das
  conversas. Não deve alcançar o ODSign, mas mostra o que o consumidor passa a esperar.

## 9. Fases

**Fase 0 (13/11/2026): feita.** Detalhes em `docs/integracoes/whatsapp.md` ("Chat e assistente de IA"). Da seção 2,
resolve as lacunas 6, 8, 12, 13 e 14, a 11 (com a máscara até 13/12/2026) e parte da 7 e da 10.

- **Seção 7, itens 1 a 7.** (1) Caminho para a equipe no prompt ("Falar com uma pessoa": formulário de contato e
  resposta por e-mail no horário da equipe; diante de frustração forte ou conversa em círculo, oferecido uma vez); o
  **Quero ajuda** ou **Falar com alguém** também avisa a equipe no sino e por e-mail, dizendo que a IA continua
  atendendo só quando a resposta dela saiu. (2) "Digitando…" no início da resposta e a cada 20 s entre as rodadas. (3)
  Referência inteira no prompt em cache (ajuste `reference_inline`, ligado por padrão; `REFERENCE_INLINE_CHARS` de 200
  mil, 300 mil desde 20/11/2026: a referência regenerada chegou a 228.891 caracteres, cerca de 112 mil tokens no
  prompt inteiro pela proporção de 13/11/2026, e o limite folga até cerca de 143 mil; falta confirmar com
  `count_tokens`), com as descrições de `buscar` e `ler` conforme o modo que o prompt usou. (4) Uso e custo de cada resposta e
  lembrete numa tabela própria, `assistant_usages`, e não na mensagem `chat_ai`, porque respostas descartadas, vazias
  e com falha também gastam tokens; o painel mostra o custo estimado dos últimos 30 dias. (5) `strict: true` nas
  ferramentas. (6) Fila `assistant` com o worker `queue-assistant` (`--timeout=160`, `stop_grace_period` de 170 s, job de 150 s; o
  `queue` ficou com 190 s) e `retry_after` de 210 s. (7) Mensagens sem número pelo BSUID: conversa própria, envio pelo
  campo `recipient`, o número entrando na conversa quando vier e colunas de 140 caracteres (todo BSUID válido, até
  135, é guardado).
- **Correções da revisão.** Tempo limite de verdade em cada chamada do chat ao modelo (`AnthropicService::client` com
  `enforce`; o SDK só guardava o limite, sem aplicar): por tentativa, o que falta do prazo de 60 s, entre 5 e 30 s,
  com 1 nova tentativa. `answer()` devolve `SENT`, `COVERED`, `FAILED` ou `BUSY`: só a resposta que saiu cobre as
  mensagens (`answered_reply_id`), e o envio recusado pela Meta vira falha, com a confirmação automática e o aviso.
  Conversa travada por outra resposta ou pelo lembrete: o job volta em 15 s até 9 vezes (com 2 s de espera pela trava, sem prender o worker) e depois segue sem a IA, com a
  confirmação e o aviso uma vez só, também quando a fila desiste. O lembrete desiste quando a pessoa escreve enquanto
  ele é escrito, usa o prompt só com o mapa da referência (com o cache frio, não grava a referência inteira para uma
  mensagem curta) e o agendamento dos lembretes roda em segundo plano. O limite de 3 respostas automáticas por hora
  conta só as que saíram, então a confirmação de falha da IA sai também numa conversa movimentada; dois pedidos de
  ajuda cobertos pela mesma resposta da IA geram um aviso só; e, até 13/12/2026, a busca de envelopes por assunto
  também espera.
- **Privacidade.** Documentos legais na versão 2.1: a Anthropic na Política de Privacidade (seção 3.4, com o BSUID, e
  as de compartilhamento e de transferência internacional) e no Acordo de tratamento de dados (item 1.3: as conversas
  do atendimento não são Dados do Cliente, exceto os dados de envelope que o assistente consultar), com o aviso de 30
  dias do item 7.2 publicado em 13/11/2026 e valendo a partir de 13/12/2026. Local: "Estados Unidos e outros países
  onde a Anthropic opera" (as chamadas não fixam a região de inferência); retenção pelo prazo dos termos comerciais da
  Anthropic (hoje, até 30 dias). Até 13/12/2026, as ferramentas mostram dos envelopes só a situação e as datas
  (assunto, nomes e a empresa de quem enviou ficam ocultos) e o histórico oculta as respostas da IA anteriores a
  13/11/2026 (seção 8); os avisos de envelope entram no histórico sempre só com o tipo, também depois.
  `docs/estrategia-whatsapp.md` (seção 6) corrigido.
- **Medição** (`count_tokens`, Opus 5.5 com as ferramentas): o prompt só com o mapa tem 12.526 tokens e a referência
  inteira (135.876 caracteres) soma 58.808, perto de 70 mil o prompt inteiro. Gravar esse prompt no cache custa cerca
  de US$ 0,36 (a primeira resposta depois de 5 min sem conversa) e ler, cerca de US$ 0,01.
- **Ficou de fora (pendências).**
  - Teto de gasto (antes do chat do site, fase 2) e conversas de teste (fase 1): da lacuna 7, só a medição foi feita.
  - O `php -S` com 4 workers (lacuna 10: só a fila mudou) e um painel de saúde da fila `assistant`: Superadmin ›
    Painel › Sistema só soma os pendentes e as falhas de todas as filas, e sem o worker `queue-assistant` nenhuma
    mensagem recebida é respondida, sem alerta.
  - Limpeza agendada das conversas do WhatsApp (mensagens e arquivos do Chat): a Política de Privacidade as guarda
    "pelo tempo necessário para atender e acompanhar o pedido", e nada apaga (seção 8, Retenção).
  - E-mail aos administradores sobre a versão 2.1 dos documentos legais (a Política de Privacidade promete comunicar
    mudanças relevantes por e-mail e no app antes da vigência): decisão sua.
  - As cláusulas-padrão da ANPD para a Anthropic (seção 8).
  - Região de inferência `us` (`inference_geo`) como opção, para quem exigir o tratamento só nos Estados Unidos: custa
    1,1x o preço de tabela (o adicional falta em `AssistantUsageMeter::PRICES`) e muda o local nos textos legais.
  - O aviso à equipe quando o pedido de uma pessoa vem por texto livre (hoje só avisam os botões, ou o mesmo texto
    digitado).
  - No BSUID, seguir a troca de identificador (`user_changed_user_id`, hoje abre outra conversa) e ler o
    `user_preferences` que venha só com o `user_id`.
  - Até 13/12/2026, orientar a equipe a não citar assunto nem nome de envelope no Chat: as mensagens da equipe (e as da
    própria pessoa) vão inteiras à API, e o que citarem chega à Anthropic.
  - Dois casos raros de tempo: (1) o código de identidade sai por e-mail na hora, dentro da rodada da IA, e o SMTP não
    tem tempo limite (`config/mail.php`, vale o `default_socket_timeout` de 60 s): com o servidor de e-mail travado, a
    resposta pode passar dos 150 s do job e a pessoa recebe a resposta e a confirmação; (2) tempo esgotado da Meta no
    envio conta como falha, e sai a confirmação automática mesmo que a resposta da IA tenha chegado (dá para tratar como
    incerto, como o `uncertain` do SMS, e só avisar a equipe). Decisão sua.

**Fase 1 (13/11/2026): chat do app e Chat com canais, feita.** Suas decisões de 13/11: no celular a Ajuda fica no menu
lateral; no app, pedir uma pessoa avisa a equipe; documentos legais 2.2 no lançamento; a tabela é renomeada numa
manutenção curta (foram 13 s). Entregue como o desenho abaixo, com duas mudanças: `SupportAssistant` e `WhatsAppChat`
ficaram onde estavam (o canal vem da conversa, sem mover classes nem renomear o serviço do Chat) e o Chat continua em
Superadmin › WhatsApp. Avaliação: base de 25 de 30 casos (juiz corrigido duas vezes com a sua aprovação: conta certa
com os preços da ferramenta vale; o juiz vê o nome do perfil do WhatsApp), com o prompt do WhatsApp idêntico byte a
byte depois da separação; a `v1`, sobre o código publicado, deu 26 de 30 com o mesmo prompt de sistema nos 30 casos
(os 4 que reprovam nas duas rodadas são pontos para o hillclimb: não insinuar cadastro antes da identidade, explicar
como pedir outro código, o remetente como caminho quando o código não chega e oferecer a equipe diante de
frustração). Ficaram para depois: o item **Atendimento** no menu, arquivos no chat do app e casos de avaliação do
canal do app.

Desenho (13/11/2026):

- **Avaliação antes de mexer.** `tests/AssistantEval` (os 30 casos do WhatsApp, juiz Claude Sonnet 5.5, fora da suíte
  padrão, README na pasta). A base roda numa cópia congelada do código de 13/11, e a fase 1 é comparada com ela (`v1`).
  No WhatsApp, o sha do prompt de sistema de cada caso também precisa sair igual.
- **Dados.** `whatsapp_conversations` vira `support_conversations` (modelo `SupportConversation`), com `channel`
  (`whatsapp` | `app`). A troca acontece numa manutenção de uns 2 minutos:
  1. `php artisan down` (a fila e o agendador param, e a Meta reenvia o webhook);
  2. o código, preparado e testado numa cópia, entra no checkout;
  3. a migração roda, com o `target_type` do log de atividades e os nomes dos índices;
  4. `optimize`, `queue:restart`, reinício do agendador e `up`.

  Depois, só acréscimos:
  - `support_messages`, com as mensagens do app (direção, autor IA, equipe, pessoa ou sistema, texto e lida);
  - na conversa, `typing_until` ("digitando…" da IA ou da equipe), `last_seen_at` (online agora) e `screen` (a tela
    ao escrever).

  O WhatsApp continua em `whatsapp_messages`/`whatsapp_replies`. Os contatos (`support_contacts`) ficam para a fase 2,
  que traz pessoas sem cadastro. No app, o contato é o próprio usuário, e as conversas da mesma pessoa se ligam pelo
  usuário.
- **Núcleo.** `SupportAssistant` vai para `App\Services\Support`. Cada canal implementa `SupportChannel`: seção do
  prompt, histórico, contexto, entrega, "digitando…", formato, ciclo do atendimento, prontidão e conjuntos de ferramentas.
  - O WhatsApp sai idêntico byte a byte (prompt, ferramentas e cache). Os testes que simulam `callModel` continuam
    valendo.
  - Cada canal tem um conjunto fixo de ferramentas: o WhatsApp fica com as 11 de hoje; o app recebe as de conhecimento,
    conta e atendimento, mais `chamar_equipe`. A lista não muda no meio da conversa (o cache é por prefixo), e cada
    ferramenta confere a identidade no próprio código.
  - No app, `ver_envelopes` segue o que a pessoa vê na tela (`Envelope::visibleTo`).
  - O cache fica separado por canal (5 min), e o custo por canal sai de `assistant_usages`.
  - O limite por hora, a primeira resposta e `answered_reply_id` contam as mensagens do próprio canal.
- **App: identidade e contexto.** A identidade é a sessão: o dono da conversa. Cada ferramenta confere que ele está
  ativo, tem conta, não está no "acessar como" e não é Superadmin, e nunca usa `verified_at`. Nome, perfil, plano e a
  tela vão só na mensagem de sistema do fim, nunca no prompt em cache. A tela é o componente do Inertia mapeado para uma
  área da referência, nunca um texto do navegador. Até 13/12/2026 vale a mesma máscara do WhatsApp, e a IA aponta para
  o que está na tela.
- **App: atendimento.** Uma conversa contínua por usuário, com atendimentos como no WhatsApp, mas sem janela de 24 h e
  sem lembrete de inatividade (a pessoa só veria ao reabrir). O atendimento encerra depois de 2 h sem resposta, e a nota
  de 1 a 5 vem em botões no painel.
  - Pedir uma pessoa, pelo botão **Falar com a equipe** ou por texto livre (ferramenta `chamar_equipe`), avisa a equipe
    no sino e por e-mail, um aviso por pedido. A IA diz que a resposta aparece no painel, sem prometer prazo, e continua
    ajudando.
  - A resposta da equipe chega no painel e no sino da pessoa (tipo novo de aviso) e, se ela não estiver online, também
    por e-mail.
- **App: tela.** Botão **Ajuda** ao lado do sino no computador. No celular, ele é um item no fim do menu lateral e abre
  o painel em tela cheia. No Preparar, que não tem sino, o botão aparece só no computador. Mudou em 13/11/2026, a seu
  pedido: a Ajuda virou um botão flutuante pequeno no canto inferior direito, com a janela abrindo acima dele (tela
  cheia no celular).
  - O painel segue o do sino (à direita, abaixo do cabeçalho) e tem duas abas: **Conversar** e **Central de ajuda**. A
    segunda busca os artigos por uma rota do app, que devolve só título, resumo e link, e some quando o site está
    desligado.
  - O estado fica num módulo (`lib/support.ts`) e sobrevive à navegação. O painel não fecha ao navegar nem com um clique
    fora, para a pessoa seguir as instruções na tela, e abrir o painel fecha o do sino (e vice-versa).
  - A consulta roda a cada 2 s esperando a IA, a cada 10 a 15 s com o painel parado e não roda com ele fechado: a
    resposta da equipe chega pelo sino. Os limitadores são nomeados. No iOS, a caixa de mensagem fica acima do teclado.
  - O texto usa o formato do WhatsApp (`*negrito*`, listas e endereços por extenso), mostrado pelo mesmo formatador do
    Chat, que escapa o texto antes de formatar. Na fase 1 é só texto; arquivos ficam para depois.
  - O botão some para o Superadmin e no "acessar como", e as rotas respondem 403 nos dois casos. As rotas ficam fora do
    `phone.verified`.
  - Liga e desliga pelo interruptor do canal (não é funcionalidade de plano).
- **Superadmin.** O Chat sai de WhatsApp e vira o item **Atendimento** no menu, com o contador de conversas aguardando; o
  link antigo redireciona.
  - A lista ganha o selo do canal no avatar e os filtros Todos · WhatsApp · App.
  - O cabeçalho da conversa do app mostra usuário, conta, plano, tela, "online agora" e **Acessar como**.
  - No app, a caixa de mensagem é só de texto e não tem janela de 24 h; cada canal manda uma única marca de "pode
    responder".
  - Os ajustes do assistente têm um interruptor por canal.
- **Privacidade.** Documentos legais 2.2 no lançamento citando o chat do app: na Política, os dados coletados, os
  operadores e a transferência internacional; no Acordo, o item 1.3.
- **Ordem.**
  1. Base da avaliação.
  2. Troca do nome na manutenção.
  3. Núcleo com o WhatsApp idêntico e `v1` da avaliação.
  4. Canal do app e painel Ajuda.
  5. Atendimento no Superadmin.
  6. Textos legais, artigo da central, referência da IA e publicação.

**Fase 2 (13/11/2026): chat do site e da central de ajuda, feita e publicada desligada.** A seu pedido ("Chat completo
no site"), o mesmo botão flutuante do app no site e na central de ajuda, com a mesma IA e as conversas no mesmo Chat
(canal `site`). Fica desligado até a avaliação do canal (casos do site e a sua aprovação), como a fase 1.

- **Identidade e dados.** Formulário com nome e e-mail (celular e empresa opcionais) antes da primeira mensagem, sem
  conferência; a conversa fica presa a um token de 40 caracteres que só existe num cookie HttpOnly do domínio principal
  (só o SHA-256 no banco): o site e a central de ajuda dividem a conversa, e **Sair da conversa** apaga o cookie. Contato `support_contacts`, um por e-mail: o nome digitado fica na conversa e o contato que já confirmou o
  e-mail pelo código não tem os dados trocados. Dados da conta só com o código no e-mail da conta, como no WhatsApp.
- **IA.** Prompt próprio (`sitePrompt`, com quem está conhecendo o ODSign, os planos e volumes maiores pela equipe),
  contexto com o formulário (sem o celular) e a página, ferramentas do WhatsApp sem os convites e com `chamar_equipe`.
  Prompts e ferramentas do WhatsApp e do app conferidos byte a byte antes e depois.
- **Custo e abuso.** Teto de gasto diário da IA no canal (padrão US$ 5): atingido, a IA para até 0h de Brasília e sai a
  confirmação automática, com o aviso à equipe. Campo isca e tempo mínimo, pedidos por minuto por IP e por token e
  conversas começadas por IP (hora e dia), no total do dia e por e-mail.
- **Equipe.** Pedido para falar com alguém avisa no sino e por e-mail; a resposta aparece no chat e, fora dele, vai ao
  e-mail do formulário com o botão **Continuar no site** (no mesmo navegador a conversa continua de onde parou).
- **Privacidade.** Documentos legais 2.3: o chat do site na Política (dados coletados, o IP só contra abusos, o que vai
  à Anthropic e a retenção) e no Acordo (itens 1.3 e 8.1, a tabela de suboperadores e as medidas de segurança). A seu
  pedido (13/11/2026), a conversa passou a ser dividida entre o site e a central por um cookie, o site ganhou o aviso e
  as **Preferências de cookies** (lista única em `config('site.cookies')`; hoje só necessários, então o aviso informa
  sem pedir consentimento; categoria opcional pede consentimento com aceitar e recusar lado a lado) e a Política foi
  para a 2.4, com a tabela de cookies na seção 8.
- **Ficou para depois.** A avaliação do canal (você decidiu ligar logo, com o artigo
  Conversar pelo chat do site (artigo `solucao-de-problemas/chat-do-site` da central, no site) já publicado); **Continuar no
  WhatsApp**, o Fale conosco no Chat, o ALTCHA se aparecer abuso e, ao usar um cookie opcional, a prova do
  consentimento no servidor.

| Fase | O quê | Por quê nesta ordem |
|---|---|---|
| 0 · Preparo (1 a 3 dias) | itens 1 a 7 da seção 7, textos de privacidade e início do aviso de 30 dias, correção de `docs/estrategia-whatsapp.md` | baratos e destravam o resto (política do WhatsApp, custo medido, fila livre, base legal) |
| 1 · Núcleo e app | avaliação montada antes de mexer no prompt, núcleo sem canal, chat no app (identidade pela sessão), Chat com canal, filtros e contatos | o canal mais simples e seguro testa o desenho com clientes reais, comparado com a avaliação |
| 2 · Site e central | formulário, token, antirrobô, teto de gasto, e-mail de continuidade, Fale conosco no Chat | canal público: precisa do custo medido e do teto da fase 0 |
| 3 · Ações | roteiros, diagnóstico de entrega, ações com confirmação, botões do WhatsApp, pedidos registrados | é onde a IA passa a resolver; depende das regras da seção 5 |
| 4 · Mais canais e qualidade | imagens e PDF, áudio, página de assinatura, copiloto, lacunas, métricas, ajuda proativa | ganhos grandes, mas com mais infraestrutura (whisper, ffmpeg) |

## 10. Decisões que ficam com você

1. **Passar para a equipe**: hoje nunca. A política do WhatsApp exige um caminho claro para falar com alguém, e o Fale
   conosco ou o e-mail atendem (seção 7, item 1). Proposta: continuar sem transferir, com esse caminho, os pedidos
   registrados e o **Consultar a equipe** (a IA segura a resposta incerta, pergunta a alguém da equipe no Chat e responde
   com o que vier, como o "Ask for input" do Intercom; sem resposta em 24 h, manda a dela). Ou manter como está, só com
   o caminho humano.
2. **Celular no chat do site**: proposta opcional (obrigatórios só nome e e-mail). Decidido em 13/11/2026: só nome e
   WhatsApp, pedidos pelo assistente na conversa, sem e-mail.
3. **Quais ações liberar** (seção 4) e para quais perfis.
4. **Signatário** pode pedir o reenvio do próprio link e do documento concluído, sempre para o contato que já está no
   envelope? Exige operações novas: hoje o reenvio é do envelope inteiro e o documento concluído só sai uma vez
   (`CompletionService`).
5. **Vue no site** só para o chat (ilha carregada no clique) ou um chat em TypeScript puro. Decidido em 13/11/2026: a
   ilha Vue, com os mesmos componentes do painel Ajuda do app (`HelpFab`, `ChatWindow`, `ChatThread` e o kit de UI); o
   chat em TypeScript puro da primeira versão saiu.
6. **Ordem**: app primeiro (proposta) ou site primeiro (captação).
7. **Modelo e esforço por canal** (hoje o da integração, esforço médio): trocar só depois de medir com a avaliação.
8. **Signatário mais cedo**: a página de assinatura está na fase 4, mas é o diferencial que nenhum concorrente
   pesquisado tem. Antecipar para logo depois do app?
9. **Lacunas do produto** (seção 4.4): quais entram no plano. As que mais reduzem atendimento são manter o link
   anterior válido, reenviar para uma pessoa só, alterar prazo e registrar a entrega do e-mail.
