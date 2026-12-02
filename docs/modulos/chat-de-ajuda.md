# Chat de ajuda do app web (assistente de IA)

Decisão do dono em 02/12/2026, revendo a de 01/12/2026 ("sem IA no produto") só neste ponto: um chat de ajuda **no app
web** (`app.`), no formato dos mensageiros de atendimento (botão redondo no canto inferior direito, janela com Início,
Mensagens e Ajuda), em que um agente de IA atende primeiro e **resolve** sem passar para a equipe; a equipe vê tudo em
Superadmin › Atendimento › Chat do app e assume quando quiser ou quando o agente chama. Nada de IA no WhatsApp, no site,
na central de ajuda, nos apps do celular ou nas páginas de assinatura.

## Pontos de entrada

- Agente: **criado e editado na plataforma da Anthropic** (platform.claude.com › Managed Agents, workspace Default):
  agente "ODSign — Chat de ajuda" (`agent_01DKUeDcvteKoKN5NgwypPKj`; versão 2, de 02/12/2026: Claude Sonnet 5.5 com
  esforço baixo, escolhido pelo custo; a versão 1 era o Opus 5.5 com esforço médio) e ambiente
  `odsign-chat-de-ajuda` (`env_01BLc6cyY4wpkVGNwkHdQfrk`, nuvem, rede limitada sem hosts, sem pacotes nem MCP). Prompt,
  modelo e a declaração das ferramentas ficam lá, com as versões (as sessões abertas seguem na versão em que
  começaram). O agente não tem as ferramentas integradas (bash, arquivos, web): só as próprias (custom tools), que o app
  executa. A configuração da versão 1 fica em [chat-de-ajuda-agente-v1.json](chat-de-ajuda-agente-v1.json) só como
  registro (a 2 só troca o modelo e o esforço); a fonte é a plataforma. Antes de subir o modelo ou o esforço, veja o custo
  por sessão no Console (Managed Agents › Sessões) e as notas em Atendimento › Chat do app.
- Integração `anthropic` em Superadmin › Integrações (grupo Atendimento): `api_key` (cifrada, mascarada na tela),
  `agent_id` e `environment_id`. O **Testar** confere a chave, o agente, o ambiente e se o agente declara as ferramentas
  de `HelpTools::definitions` (o contrato; mudou lá, atualize o agente no Console). O app nunca cria nem muda o agente.
  Recurso novo nasce desligado: com a integração desligada o botão não aparece para os clientes, só para o
  Superadmin (para testar); ativar liga o chat para todos.
- Código: `App\Services\HelpChat\HelpChat` (conversas, equipe, avisos), `HelpAgent` (SDK, sessão, turno e o teste da
  integração; a interface `HelpAgentGateway` é trocada por uma falsa nos testes), `HelpTools` (ferramentas), job `AnswerHelpMessage`, modelos `HelpConversation` e `HelpMessage` (migração
  `2026_12_02_230000_create_help_chat_tables`). Controllers `HelpChatController` (rotas `help-chat.*`, `/ajuda/chat`) e
  `Superadmin\HelpInboxController` (rotas `superadmin.help-inbox.*`, módulo `superadmin:support`).
- Telas: `Components/HelpChat/*` (montado no `AppLayout`, só no app; o `FocusLayout` do preparo fica sem o botão),
  `Components/Superadmin/HelpInbox/HelpInbox.vue` dentro de `Pages/Superadmin/Support/Index.vue` (canais WhatsApp e Chat
  do app no topo da lista, `?canal=app&conversa=`).
- Central de ajuda: `HelpCenter` voltou a ler o `artigos.json` da central (1 h de cache e cópia em storage) para a busca,
  as categorias e o artigo dentro da janela, e para as ferramentas `buscar_central` e `ler_artigo` do agente.
- Testes: `tests/Feature/HelpChatTest.php`.

## Regras

- Só para quem está logado com conta, ativo e fora do "acessar como". Cada pessoa vê só as próprias conversas.
- Cada conversa tem a sessão própria do agente, com teto de gasto de US$ 3 (`HelpAgent::BUDGET_CENTS`); turno de até
  150 s e 25 ferramentas. Sessão encerrada ou no teto é trocada por outra na próxima mensagem, com o histórico recente no
  contexto. Mensagens seguidas vão juntas no próximo turno (uma conversa por vez). 60 mensagens por pessoa por hora.
- O contexto da pessoa (nome, e-mail, perfil, conta e a hora) vai por `system.message` no começo da sessão; a tela do
  app em que ela está vai junto da mensagem. O prompt é igual para todos (cache).
- **Ferramentas agem como a própria pessoa** (`Auth::setUser` e o tenant da conta): só os envelopes que ela vê no app e
  só as ações que ela pode fazer (quem enviou ou o administrador da conta). Leitura: `resumo_da_conta`,
  `buscar_envelopes`, `ver_envelope` (destinatários, entrega do WhatsApp e do SMS com o erro, e-mail bloqueado por
  devolução, o que impede o envio, provas e trilha), `buscar_central`, `ler_artigo`. Ações: `reenviar_convite`,
  `link_de_assinatura`, `reprocessar_prova`, `registrar_problema` (aviso `platform.help_problem` à equipe) e
  `chamar_equipe` (aviso `platform.help_chat`; o agente para de responder).
- **Fora de alcance, sempre**: excluir qualquer coisa, anular envelope, plano, cobrança, cupom, senha, e-mail de login,
  celular, documentos, fotos e códigos. O prompt manda pedir confirmação antes de cada ação; cada ação fica na trilha do
  envelope e nas `actions` da mensagem, que o Superadmin vê.
- A equipe responder ou assumir põe a conversa com a equipe (o agente fica quieto) até alguém **Devolver à IA**. A
  conversa encerrada reabre com a IA quando a pessoa escreve; a nota é de 1 a 5.
- Falha do agente (erro, tempo, teto) sem resposta: aviso na conversa e a equipe é chamada.

## Pendências

- **LGPD**: o chat manda à Anthropic (EUA) nome, e-mail, assuntos de envelopes e nomes e e-mails de destinatários. A
  Política de privacidade e o Acordo de tratamento de dados precisam citar a Anthropic como suboperadora (o acordo pede
  aviso prévio) antes de ligar a integração em produção; textos legais só com a revisão do dono.
- Resposta da equipe com a janela fechada: a pessoa vê o contador no botão ao trocar de página; não há aviso no sino nem
  e-mail.
