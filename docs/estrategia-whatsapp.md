# Estratégia de WhatsApp para os clientes do ODSign

**Aprovada em 11/11/2026, com as recomendações da seção 11.** **Mudança de 16/11/2026:** o marketing pelo WhatsApp deixou de exigir o aceite e vai para todos, menos quem pediu para parar (seção 2.2); o e-mail segue só com o aceite. A fase 1 entrou no app no mesmo dia (Superadmin › WhatsApp › Jornadas; detalhes técnicos em `docs/integracoes/whatsapp.md` › "Relacionamento com clientes") e os 10 modelos da fase 1 foram enviados para a análise da Meta. As jornadas estão **desligadas** até os pré-requisitos da seção 3 ficarem prontos.

Objetivo: estar presente no WhatsApp de quem se cadastrou no ODSign ("quem não é visto não é lembrado"), vender mais (ativação, upgrade, anual) e cuidar da satisfação, sem virar spam e sem pôr em risco o número que entrega convites e códigos de assinatura.

## Resumo

- **Público:** quem se cadastrou no app (usuários das contas) e, desde 13/11/2026, quem conversou pelo chat do site ou da central de ajuda (até 01/12/2026, quando ele saiu) e deixou o WhatsApp, enquanto não se cadastra (seção 12; desde 16/11/2026, sem precisar aceitar as ofertas ali, só não pode ter respondido "Agora não"). Signatários e destinatários de envelopes continuam recebendo só o essencial (convite, lembrete, código, concluído), como hoje.
- **Boas-vindas para todo novo cadastro** (modelo de **Utilidade**, sem promoção): sai na hora, com plano, primeiros passos e canal de ajuda. Os demais avisos da conta (pedido pendente, plano ativado) também são Utilidade.
- **Marketing para todos, menos quem pediu para parar** (decisão de 16/11/2026; antes, só com aceite): saída em um toque (botão "Parar promoções" ou responder SAIR), em Meu perfil e no "Agora não" das perguntas de ofertas. O e-mail continua só com aceite (caixa desmarcada no cadastro e Meu perfil).
- **18 modelos e 2 variantes:** 9 na fase 1 (boas-vindas, ativação, uso do limite, pedido e plano), 5 recorrentes na fase 2 (resumo do mês, NPS, reativação, anual, aniversário) e 4 de campanha (novidade, fim do preço de lançamento, retrospectiva, começo de ano), mais cartão recusado e preço garantido.
- **Teto:** até 4 mensagens de marketing por pessoa a cada 30 dias, com 72 h entre elas, só em dias úteis das 9h às 19h e sábado das 9h às 13h.
- **Custo:** cerca de R$ 0,32 por mensagem de marketing e R$ 0,035 por mensagem de utilidade. Exemplo: 100 cadastros/mês e 500 pessoas com aceite dão cerca de R$ 370/mês, que se pagam com 2 contratações do Firma anual.
- **Antes da primeira mensagem de marketing:** verificação da empresa na Meta (hoje pendente, com limite de 250 pessoas/dia), número brasileiro com nome "ODSign" aprovado, termos da Marketing Messages API, aceite no cadastro e política de privacidade atualizados.

## 1. Objetivos e metas

| Pilar | O que queremos | Como medimos | Meta inicial |
|---|---|---|---|
| Visibilidade da marca | Ser lembrado todo mês por quem tem conta | % da base com aceite que recebeu e leu ao menos 1 mensagem no mês; taxa de leitura | ≥ 80% das contas ativas por mês; leitura ≥ 70% |
| Vendas | Ativar contas grátis, converter para pago, levar para o anual | conversão grátis → pago em 60 dias contra um grupo de controle; % de contratações no anual; custo por contratação | +25% sobre o grupo de controle; ≥ 30% no anual; ≤ R$ 30 por contratação |
| Satisfação | Primeiro envio rápido, ajuda na hora certa, ouvir o cliente | 1º envio em até 7 dias; CSAT na 1ª conclusão; NPS; tempo da 1ª resposta | CSAT ("Gostei muito") ≥ 70%; NPS ≥ 50; 1ª resposta ≤ 4 h úteis |
| Saúde do canal | Não ser bloqueado nem denunciado | saídas por envio; qualidade do número e dos modelos; erros 131049 | saída ≤ 1% por envio; qualidade sempre verde; 131049 ≤ 5% |

## 2. Regras do canal

### 2.1 Quem recebe

- **Administradores** da conta recebem tudo o que tiverem aceitado (são eles que contratam).
- **Remetentes e visualizadores** recebem as boas-vindas da equipe e, com aceite, dicas, novidades e pesquisas. Nunca recebem oferta, preço ou upgrade, porque não podem contratar.
- Ficam de fora: superadmins, contas do plano Interno, contas suspensas ou inadimplentes (para elas só existe a cobrança, que já vai por SMS), contas canceladas e celulares que não sejam brasileiros (+55).
- Marketing e relacionamento **não contam na cota de WhatsApp do plano** (`max_whatsapp_month`): o custo é da plataforma, como a confirmação do celular.

### 2.2 Aceite e saída

**Decisão de 16/11/2026 (vale sobre o resto desta seção):** o marketing pelo WhatsApp vai para todos os usuários, os contatos do chat do site e quem escreveu para o nosso WhatsApp, **menos quem pediu para parar**: SAIR (também PARAR, CANCELAR, STOP) ou "Parar promoções", o "Ofertas e anúncios" do próprio WhatsApp e o erro 131050, o WhatsApp desligado em Meu perfil › Comunicações e **"Agora não"** no aviso do app e na pergunta das ofertas do chat do site. Quem nunca respondeu ou deixou a caixa do cadastro desmarcada recebe. O pedido vale para o número (outro cadastro, o contato do site e a conversa do WhatsApp do mesmo número também ficam de fora) e só deixa de valer quando a pessoa liga de novo (Meu perfil, o aviso do app, "Quero receber" no chat do site) ou retoma as promoções no próprio WhatsApp (`user_preferences` com `resume`). Quem o ODSign só conhece de envelopes (signatário sem cadastro nem contato) nunca recebe ofertas (Política de privacidade, item 12.1). Base na LGPD: legítimo interesse (art. 7º, IX, e art. 10, I), com o direito de se opor a qualquer momento, na Política de privacidade 2.10. O e-mail continua só com o aceite, e a caixa do cadastro passou a falar só dele (*Quero receber dicas, novidades e ofertas do ODSign por e-mail. Posso cancelar quando quiser.*). A política do WhatsApp Business pede o aceite (opt-in) para mensagens iniciadas pela empresa: o risco de denúncias e bloqueios, que derrubam a qualidade do número, é conhecido e aceito; o teto, o horário e a saída em um toque continuam. Código: `App\Services\Consent\MarketingConsent` (`active`, `stopped`, `revokeWhatsapp`, `resumeWhatsapp`), marcas `users.marketing_whatsapp_stopped_at`, `support_contacts.marketing_whatsapp_stopped_at` e `support_conversations.marketing_stopped_at`.

O texto abaixo é o desenho de 11/11/2026 (marketing só com o aceite), mantido como histórico.

A regra segue o **conteúdo**, não a categoria que a Meta escolher para o modelo:

| Tipo | Exemplos | Base na LGPD | Precisa de aceite? |
|---|---|---|---|
| Mensagens da conta | boas-vindas, pedido pendente, plano ativado, preço garantido | execução do contrato (art. 7º, V) | não; aviso claro no cadastro |
| Relacionamento e marketing | dicas, ativação, resumo do mês, NPS, ofertas, novidades, datas | consentimento (art. 7º, I e art. 8º); desde 16/11/2026, legítimo interesse (art. 7º, IX) | não desde 16/11/2026 (antes, caixa desmarcada); "Agora não" e os pedidos de saída tiram a pessoa |

A Meta aceita um aceite geral, que não precisa citar o WhatsApp, desde que diga claramente que a pessoa vai receber comunicações da empresa e o nome dela. Pela LGPD o consentimento precisa ser informado, então o texto cita o canal:

- **Cadastro 1/3** (troca a caixa atual, que fala só de e-mail): ☐ *Quero receber dicas, novidades e ofertas do ODSign por e-mail e WhatsApp. Posso cancelar quando quiser.*
- **Cadastro 2/3**: sem o campo Celular desde 07/12/2026; o número só entra por Meu perfil, e sem ele nada sai pelo WhatsApp.
- **Configurações › Meu perfil › Comunicações:** "Dicas, novidades e ofertas" por WhatsApp e por e-mail, ligados ou desligados separadamente, com a data e a origem do aceite.
- **Usuários antigos e convidados por um administrador:** nada de marketing até aceitarem por conta própria (Meu perfil ou um aviso no app com um clique).
- **Prova do aceite** (o ônus da prova é do ODSign, art. 8º, § 2º): por usuário, data e hora, IP, navegador, versão do texto aceito e origem (cadastro, perfil, aviso, WhatsApp). A revogação também fica registrada.

Saída em qualquer momento, sempre respeitada na hora:

- botão **"Parar promoções"** em todos os modelos de marketing, menos as duas pesquisas (primeira conclusão e NPS), que usam os 3 botões para a resposta;
- a palavra **SAIR** (também PARAR, CANCELAR ou STOP) em qualquer mensagem;
- o controle "Ofertas e anúncios" do próprio WhatsApp, que chega pelo webhook `user_preferences`, e o erro 131050 (pessoa que pediu para parar);
- o interruptor em Meu perfil.

Ao sair, a pessoa recebe a confirmação: `Pronto, você não vai mais receber dicas e ofertas do *ODSign* por aqui. Para voltar, acesse Meu perfil › Comunicações.`

### 2.3 Frequência, horários e prioridade

- **Teto de marketing por pessoa:** até 4 a cada 30 dias corridos, no máximo 1 por dia e 72 h entre duas. A primeira conclusão e o limite atingido perdem valor se atrasarem, por isso esperam só 24 h (mas contam no teto).
- **Mensagens da conta** (utilidade) não entram no teto: saem uma vez por evento.
- **Horário de Brasília:** marketing só em dias úteis das 9h às 19h e sábado das 9h às 13h; nunca em domingos e feriados nacionais. Boas-vindas e mensagens da conta saem na hora, porque a pessoa acabou de agir no app. O que cair fora do horário vai para as 10h do próximo horário permitido.
- **Prioridade**, da maior para a menor:
  1. conta e pedido (utilidade, fora do teto);
  2. gatilhos de uso: primeira conclusão, 80% e limite atingido;
  3. jornada: primeiro envio, ajuda, NPS, reativação, anual e aniversário;
  4. campanhas (promoções e datas);
  5. resumo do mês e novidades.
- **Vaga reservada:** campanhas, resumo e novidades usam no máximo 3 das 4 vagas; a última fica para os gatilhos e a jornada. Com o teto cheio, a mensagem de menor prioridade espera ou é descartada, nunca sai junto com outra.
- **Supressão:**
  - nada de oferta para quem pagou nos últimos 7 dias, nem de upgrade para quem já está no plano mais alto;
  - nada de marketing por 7 dias para quem respondeu "Tive dificuldade" ou deu nota de 0 a 6 (primeiro resolver);
  - depois de 3 falhas seguidas de entrega, o número sai da lista.
- **Mesma campanha em dois canais:** não sai por e-mail e WhatsApp no mesmo dia.

### 2.4 Proteção do número e do limite diário

O limite de pessoas por 24 h é do **portfólio da empresa na Meta e é compartilhado por todos os números**: hoje são 250 pessoas por dia, porque a verificação da empresa está pendente. Uma campanha para 200 pessoas deixaria só 50 convites e códigos de assinatura naquele dia. Por isso:

- **Número próprio para relacionamento e marketing** (recomendado): um número brasileiro (+55), também com o nome "ODSign", para boas-vindas, jornadas, campanhas e respostas dos clientes. O número atual (+1) fica só com códigos, convites, lembretes e concluído. Quem bloquear o número de marketing continua recebendo convites e códigos; a qualidade de um número não contamina o outro.
- **Reserva de capacidade:** o marketing usa no máximo 50% do limite diário, contando quem já recebeu algo nas últimas 24 h. Nenhuma campanha sai enquanto o limite for o inicial (250).
- **Envio em lotes** ao longo da janela de horário, começando pequeno (50 por dia na primeira semana de campanhas) para formar a qualidade do número.
- **Pausa automática** das campanhas se: a qualidade de um modelo cair para amarelo ou vermelho; o número for sinalizado; as saídas passarem de 3% nos primeiros 200 envios de uma campanha; ou o orçamento do mês acabar.
- **131049** (a Meta segurou a mensagem pelo limite de marketing por pessoa): sem nova tentativa antes de 24 h.

### 2.5 Tom de voz e formato

- Frases curtas e objetivas, com o primeiro nome e "você": o essencial primeiro, sem letra maiúscula gritando nem "!!!". No máximo 2 emojis (as listas do resumo e da retrospectiva usam um por linha).
- Um objetivo e um botão principal por mensagem.
- **Marca sempre em negrito:** `*ODSign*` no texto, que o WhatsApp mostra em negrito. É o único negrito dos modelos; nomes de botões do app vão entre aspas. Botões e cabeçalhos não aceitam formatação.
- **Sem rodapé.** A saída do marketing fica no botão "Parar promoções", e responder SAIR funciona em qualquer mensagem.
- **Sem pedir para salvar o número.**
- No máximo 3 botões por modelo: com mais, o WhatsApp esconde parte deles atrás de "Ver todas as opções".
- Imagem de cabeçalho com a identidade visual oficial (paleta e símbolo do ODSign, 1200×628 px) só nas boas-vindas, novidades e campanhas; os demais modelos não têm cabeçalho.
- Links só do domínio do ODSign, pelo rastreio próprio `app.odsign.com.br/w/{código}` (registra o clique e redireciona). Nada de encurtador de terceiros nem de URL solta no texto.

### 2.6 Promoções verdadeiras

- Preço, limite e economia sempre vêm de Superadmin › Planos na hora do envio (variáveis), nunca digitados no texto de um modelo fixo. Nos modelos de campanha o preço é conferido no dia da criação.
- Prazo de oferta é real e a oferta é cumprida (o CDC vincula o que foi anunciado: arts. 30, 31 e 37).
- Só funcionalidades que existem no plano de quem recebe.
- Descontos dependem de um **cupom no checkout**, que ainda não existe: hoje o desconto só vale em assinatura criada pelo Superadmin.

## 3. Pré-requisitos

| Item | Situação hoje | O que fazer | Bloqueia |
|---|---|---|---|
| Verificação da empresa na Meta | pendente (erro 141010): 250 pessoas/dia, saúde "Limitada" | concluir em Gerenciador de Negócios › Central de segurança | todo o marketing (o limite sobe para 2.000 e depois cresce sozinho) |
| Número de relacionamento | só o número +1, sem nome de exibição aprovado | linha brasileira na mesma conta WhatsApp Business, nome "ODSign" aprovado | marketing, se a decisão for usar número próprio |
| Perfil comercial | incompleto | logo, descrição, site, e-mail e endereço nos dois números | visibilidade (o perfil aparece em toda conversa) |
| Marketing Messages API | não aceita | aceitar os termos no WhatsApp Manager. A Cloud API para de enviar marketing em 13/10/2027 e contas criadas a partir de 13/04/2027 já nem podem; a nova API otimiza a entrega e tem validade da mensagem (bom para ofertas com prazo) | envio de marketing |
| Webhook `user_preferences` | não inscrito | incluir na configuração automática do webhook | saída pelo próprio WhatsApp |
| Respostas recebidas | o webhook só lê status, não lê mensagens | ler botões e textos (SAIR, ajuda, notas) | botões de resposta e saída por SAIR |
| Aceite e política | caixa só de e-mail, guardada na conta; a política fala de "novidades" sem citar o WhatsApp | caixa nova, aceite por usuário com prova, Meu perfil › Comunicações, política com o canal e a forma de sair; revisão jurídica, que já está pendente | marketing |
| Cadastro público | desligado (depende do SMS) | ligar depois do SMS | boas-vindas (sem cadastro não há a quem dar boas-vindas) |
| Cupom no checkout | não existe | desenvolver (fase 2) | campanhas com desconto |

## 4. A jornada

### 4.1 Por ocorrência (gatilhos do app)

| # | Modelo | Quando | Para quem | Categoria | Objetivo |
|---|---|---|---|---|---|
| 1 | `odsign_boas_vindas` | na hora, quando o cadastro público termina | administrador que criou a conta, **todos** | Utilidade | primeira impressão, ativação |
| 2 | `odsign_boas_vindas_equipe` | primeiro acesso de um usuário convidado | o convidado, todos | Utilidade | ativação da equipe |
| 5 | `odsign_primeira_conclusao` | 1 h depois do 1º envelope concluído da conta | administrador, com aceite | Marketing | satisfação (CSAT), hábito |
| 6 | `odsign_limite_80` | conta chegou a 80% dos envelopes do mês (1 vez por mês) | administradores, com aceite, se houver plano acima | Marketing | upgrade |
| 7 | `odsign_limite_atingido` | conta chegou a 100% dos envelopes do mês | administradores, com aceite | Marketing | upgrade (alta intenção) |
| 8 | `odsign_pedido_pendente` | pedido de plano sem pagamento depois de 2 h e de 24 h (no máximo 2 por pedido) | quem fez o pedido | Utilidade | recuperar a venda |
| 8b | `odsign_cartao_recusado` | 15 min depois de um cartão recusado no checkout (opcional) | quem fez o pedido | Utilidade | recuperar a venda |
| 9 | `odsign_plano_ativo` | pagamento confirmado que ativa ou troca o plano | administradores | Utilidade | satisfação pós-compra, uso dos recursos novos |
| 13 | `odsign_anual` | depois da 3ª mensalidade paga de um plano mensal; repete 6 meses depois se não mudou | administradores, com aceite | Marketing | anual (caixa e menos cancelamento) |
| 14 | `odsign_aniversario` | aniversário da conta, se ela já enviou algum envelope | administradores, com aceite | Marketing | marca, gratidão |

### 4.2 Por tempo (cadência)

| # | Modelo | Quando | Para quem | Categoria | Objetivo |
|---|---|---|---|---|---|
| 3 | `odsign_primeiro_envio` | 2 dias depois do cadastro, às 10h, se ainda não enviou nada | administrador, com aceite | Marketing | ativação |
| 4 | `odsign_ajuda` | 7 dias depois do cadastro sem envio; ou 60 dias sem envio em conta que já usou | administrador, com aceite | Marketing | ativação, satisfação |
| 10 | `odsign_resumo_mes` | 1º dia útil do mês, 10h, para contas que enviaram algo no mês anterior | administradores, com aceite | Marketing | visibilidade mensal, valor percebido |
| 11 | `odsign_nps` | 30 dias depois do cadastro (com 3 ou mais envios) e depois a cada 6 meses | administradores e remetentes, com aceite | Marketing | satisfação, avaliações |
| 12 | `odsign_reativacao` | 30 dias sem envio em conta que já enviou (1 vez por período sem uso); aos 60 dias entra o modelo 4; depois disso, só campanhas trimestrais | administradores, com aceite | Marketing | reativação |

Em cada jornada automática, **10% das pessoas elegíveis ficam num grupo de controle** e não recebem. É assim que medimos o ganho real, e não só quem já ia converter.

### 4.3 Promoções e datas (campanhas)

No máximo 1 campanha por mês, dentro do teto de 4 a cada 30 dias. Cada campanha é um modelo próprio, criado e aprovado na Meta perto da data (a aprovação leva de minutos a 24 h).

| Quando | Campanha | Público | Observação |
|---|---|---|---|
| 27/11/2026 · Black Friday | — | — | **fora do WhatsApp este ano:** ainda não há verificação, número nem base com aceite (o cadastro está desligado); se houver ação, só site e e-mail |
| assim que os pré-requisitos estiverem prontos | 15 · Novidade: documentos mais protegidos | todos com aceite | primeira campanha; mostra a trilha, o carimbo do tempo e o certificado da plataforma |
| 15/12/2026 | 17 · Retrospectiva 2026 e boas festas | contas que enviaram algo | marca e gratidão, sem oferta |
| 12/01/2027 | 18 · Comece 2027 com o anual | contas grátis | 2 meses grátis no anual |
| data a definir | 16 · Fim do preço de lançamento + 16b · Seu preço está garantido | grátis (16) e pagantes (16b) | maior gatilho de venda do ano: o preço da contratação vale enquanto a assinatura estiver ativa |
| 15/03/2027 · Dia do Consumidor | oferta | contas grátis | só com cupom |
| 11/08 · 27/08 · 22/09 | Dia do Advogado, do Corretor de Imóveis e do Contador | por ramo | depende de saber o ramo (fase 3) |
| 15/09/2027 · Dia do Cliente | agradecimento | pagantes | sem desconto; brinde opcional (ex.: 1 mês de cortesia no upgrade) |
| 05/10/2027 · Dia da Micro e Pequena Empresa | oferta do Firma | contas grátis | |
| 10/11/2027 · 1 ano de ODSign | aniversário da marca | todos com aceite | oferta de aniversário |
| 26/11/2027 · Black Friday | oferta com prazo (modelo com contagem regressiva) | todos com aceite | com cupom |

### 4.4 Exemplo: uma conta nova no plano grátis

| Dia | O que a pessoa recebe | Custo |
|---|---|---|
| 0 | 1 · Boas-vindas (na hora) | utilidade |
| 2 | 3 · Primeiro envio (se ainda não enviou) | marketing (1 de 4) |
| 3 | envia o primeiro envelope | — |
| 4 | 5 · Primeira conclusão + "Como foi?" | marketing (2 de 4) |
| 12 | 6 · 80% do limite (4 de 5 envelopes) | marketing (3 de 4) |
| 16 (1º dia útil do mês) | 10 · Resumo do mês: **não sai**, porque a última vaga dos 30 dias fica reservada para os gatilhos e a jornada | — |
| 18 | 7 · Limite atingido → contrata o Firma | marketing (4 de 4) |
| 18 | 9 · Plano ativo | utilidade |
| 33 | 11 · NPS (marcado para o dia 30, sai quando a mensagem do dia 2 deixa a janela de 30 dias) | marketing |

## 5. Modelos para aprovação

Regras seguidas em todos os textos (o editor do Superadmin confere as da Meta):

- o texto não começa nem termina com variável, nunca há duas variáveis seguidas e há pelo menos 10 caracteres de texto por variável;
- nenhuma variável se repete no mesmo modelo; botões de até 25 caracteres, no máximo 3 por modelo e 2 de link;
- **sem rodapé** e sem pedir para salvar o número;
- a marca vai sempre em negrito: no WhatsApp o negrito se escreve `*ODSign*` e aparece como **ODSign**. É o único negrito dos modelos; nomes de botões do app vão entre aspas.

Variáveis de frase evitam texto quebrado em planos ilimitados (`{{limite}}` = "5 envelopes por mês" ou "envelopes ilimitados"). O nome do documento **nunca** vai numa mensagem (pode ter dado pessoal de terceiros).

### 1 · `odsign_boas_vindas` — boas-vindas (o pedido principal)

- **Categoria:** Utilidade, sem promoção, para sair para todos os cadastros. Se a Meta reclassificar como Marketing, muda só o preço; a regra de aceite não muda, porque o conteúdo é da conta.
- **Quando:** na hora, quando o cadastro público termina, em qualquer horário. Desde 07/12/2026 o cadastro não pede o celular, então as boas-vindas não saem para as contas novas.
- **Cabeçalho:** imagem com a marca ODSign.

```text
Olá, {{nome}}! Boas-vindas ao *ODSign*. Sua conta está pronta: plano {{plano}}, com {{limite}}.

Para enviar seu primeiro documento:
1. Toque em "Enviar para assinatura" e escolha o PDF
2. Informe quem vai assinar
3. Confira e envie

Dúvidas? Responda esta mensagem.
```

- **Botões:** [Abrir o ODSign] (link para o app) · [Central de ajuda] (link para o artigo do primeiro envio)
- **Exemplo das variáveis:** Maria · Starter · 5 envelopes por mês
- Quem escolheu um plano pago no site também recebe: o plano atual continua o grátis até o pagamento, e o modelo 8 cuida do pedido.

### 2 · `odsign_boas_vindas_equipe` — usuário convidado

- **Categoria:** Utilidade · **Quando:** primeiro acesso de um usuário criado por um administrador.

```text
Olá, {{nome}}! Boas-vindas ao *ODSign*. Agora você faz parte da conta {{empresa}}, com o perfil {{perfil}}.

Dúvidas? Responda esta mensagem.
```

- **Botões:** [Abrir o ODSign] · [Central de ajuda]
- **Perfil:** Administrador, Remetente ou Visualizador.

### 3 · `odsign_primeiro_envio` — dica do primeiro envio

- **Categoria:** Marketing

```text
Oi, {{nome}}! Que tal enviar seu primeiro documento pelo *ODSign*?

Contratos, propostas, termos e recibos: envie o PDF, indique quem assina e acompanhe cada assinatura.

Dica: faça um teste enviando para você mesmo.
```

- **Botões:** [Enviar documento] (link) · [Quero ajuda] (resposta rápida) · [Parar promoções]

### 4 · `odsign_ajuda` — oferta de ajuda

- **Categoria:** Marketing

```text
Oi, {{nome}}! Precisa de ajuda com o *ODSign*?

Responda esta mensagem com a sua dúvida. Nossa equipe atende em dias úteis, das 9h às 18h.
```

- **Botões:** [Central de ajuda] (link) · [Falar com alguém] (resposta rápida) · [Parar promoções]
- O horário de atendimento é uma decisão sua (seção 11).

### 5 · `odsign_primeira_conclusao` — primeira conclusão + satisfação

- **Categoria:** Marketing · **Quando:** 1 h depois da conclusão, dentro do horário permitido.

```text
Oi, {{nome}}! Seu primeiro documento no *ODSign* foi assinado por todos em {{tempo}} ✅

Como foi a experiência?
```

- **Botões (resposta rápida):** [Gostei muito] · [Foi ok] · [Tive dificuldade]
- Sem "Parar promoções": os 3 botões são a resposta (responder SAIR continua valendo).
- **Tempo:** "15 minutos", "3 horas", "2 dias".

### 6 · `odsign_limite_80` — 80% do limite

- **Categoria:** Marketing

```text
Oi, {{nome}}! Sua conta no *ODSign* já usou {{usados}} de {{total}} envelopes do mês no plano {{plano}}.

Por {{preco}}, o plano {{proximo}} tem {{proximo_limite}} e você continua enviando.
```

- **Botões:** [Ver planos] (link para Plano e cobrança com o plano já escolhido) · [Parar promoções]
- **Exemplo:** Maria · 4 · 5 · Starter · R$ 29,90/mês · Firma · 40 envelopes por mês

### 7 · `odsign_limite_atingido` — limite atingido

- **Categoria:** Marketing

```text
Oi, {{nome}}! Sua conta no *ODSign* usou os {{total}} envelopes do mês no plano {{plano}}. Novos envios a partir de {{data}}.

Para enviar agora, o plano {{proximo}} libera {{proximo_limite}}, por {{preco}}, assim que o pagamento é confirmado.
```

- **Botões:** [Mudar de plano] (link) · [Falar com alguém] (resposta rápida) · [Parar promoções]

### 8 · `odsign_pedido_pendente` — pedido aguardando pagamento

- **Categoria:** Utilidade · **Quando:** 2 h e 24 h depois do pedido (Pix ou boleto) sem pagamento. Não sai se um lembrete de cobrança por SMS já tiver saído no mesmo dia.

```text
Olá, {{nome}}! Seu pedido do plano {{plano}} no *ODSign*, de {{valor}}, aguarda pagamento.

O plano é ativado assim que o pagamento for confirmado. No Pix, a confirmação costuma ser imediata.
```

- **Botão:** [Concluir pagamento] (link para Plano e cobrança)

### 8b · `odsign_cartao_recusado` — cartão recusado (opcional)

- **Categoria:** Utilidade

```text
Olá, {{nome}}! O pagamento no cartão para o plano {{plano}} do *ODSign* não foi aprovado.

Tente outro cartão ou pague por Pix ou boleto.
```

- **Botão:** [Tentar de novo] (link)

### 9 · `odsign_plano_ativo` — plano ativado

- **Categoria:** Utilidade

```text
Olá, {{nome}}! Pagamento confirmado: o plano {{plano}} já está ativo no *ODSign*.

Agora você tem {{recursos}}. Obrigado pela confiança!
```

- **Botão:** [Abrir o ODSign]
- **Recursos:** "40 envelopes por mês, até 3 usuários e 20 envios por WhatsApp por mês".

### 10 · `odsign_resumo_mes` — seu mês no ODSign

- **Categoria:** Marketing

```text
Oi, {{nome}}! Este foi o seu {{mes}} no *ODSign*:

📄 {{enviados}} documentos enviados
✅ {{concluidos}} concluídos
⏱️ {{tempo}} em média até a assinatura

Até o próximo mês!
```

- **Botões:** [Abrir o ODSign] · [Parar promoções]

### 11 · `odsign_nps` — recomendação

- **Categoria:** Marketing

```text
Oi, {{nome}}! De 0 a 10, quanto você recomendaria o *ODSign* a um colega?
```

- **Botões (resposta rápida):** [9 ou 10] · [7 ou 8] · [De 0 a 6]
- Sem "Parar promoções", como no modelo 5.

### 12 · `odsign_reativacao` — conta parada

- **Categoria:** Marketing

```text
Oi, {{nome}}! Sua conta no *ODSign* está há {{dias}} dias sem envios e segue ativa, com {{disponiveis}} neste mês.

Tem algum contrato esperando assinatura?
```

- **Botões:** [Enviar documento] · [Parar promoções]
- **Disponíveis:** "5 envelopes disponíveis" ou "envelopes ilimitados".

### 13 · `odsign_anual` — mude para o anual

- **Categoria:** Marketing

```text
Oi, {{nome}}! No pagamento anual, o plano {{plano}} do *ODSign* sai por {{preco_anual}} por ano: você economiza {{economia}} em relação ao mensal.
```

- **Botões:** [Ver o plano anual] · [Parar promoções]
- **Exemplo:** Firma · R$ 299,00 · R$ 59,80. Antes de ligar, conferir que a troca do mensal para o anual com a assinatura ativa não cobra em dobro.

### 14 · `odsign_aniversario` — aniversário da conta

- **Categoria:** Marketing

```text
Oi, {{nome}}! Hoje sua conta completa {{tempo}} de *ODSign*, com {{enviados}} documentos enviados e {{assinaturas}} assinaturas coletadas.

Obrigado pela confiança!
```

- **Botões:** [Abrir o ODSign] · [Parar promoções]

### 15 · `odsign_novidade_seguranca` — campanha de novidade

- **Categoria:** Marketing · **Cabeçalho:** imagem (sem a marca ICP-Brasil, que exige autorização do ITI).

```text
Oi, {{nome}}! Novidade no *ODSign*: os documentos concluídos agora saem com:

✍️ trilha de assinaturas no fim do PDF
🕒 carimbo do tempo da conclusão
🔏 assinatura digital da plataforma com certificado ICP-Brasil

Sem custo extra, em todos os planos.
```

- **Botões:** [Ver como funciona] (artigo da ajuda) · [Parar promoções]
- Antes de enviar, confirmar que carimbo e certificado estão ativos para todos os planos. Novidades futuras seguem o mesmo formato, uma por modelo.

### 16 · `odsign_preco_fundador` — fim do preço de lançamento

- **Categoria:** Marketing (modelo de oferta com prazo e contagem regressiva) · **Para:** contas grátis e quem nunca pagou.

```text
Oi, {{nome}}! O preço de lançamento do *ODSign* vai até {{data}}.

Contratando até lá, você mantém o valor enquanto a assinatura estiver ativa: Firma R$ 29,90, Selo R$ 69,90 e Chancela R$ 149,90 por mês.
```

- **Botões:** [Garantir meu preço] · [Parar promoções]
- Preços conferidos em Superadmin › Planos no dia em que o modelo for criado.

### 16b · `odsign_preco_garantido` — para quem já paga

- **Categoria:** Utilidade (aviso sobre a assinatura, sem oferta) · **Para:** pagantes, com ou sem aceite.

```text
Olá, {{nome}}! Os preços do *ODSign* mudam em {{data}}, mas o valor da sua assinatura continua o mesmo enquanto ela estiver ativa.
```

- **Botões:** nenhum.

### 17 · `odsign_retrospectiva_2026` — retrospectiva e boas festas

- **Categoria:** Marketing · **Cabeçalho:** imagem · **Quando:** 15/12/2026, para contas que enviaram algo.

```text
Oi, {{nome}}! Sua retrospectiva 2026 no *ODSign*:

📄 {{enviados}} documentos enviados
✍️ {{assinaturas}} assinaturas coletadas
🌱 cerca de {{paginas}} páginas sem impressão

Boas festas!
```

- **Botões:** [Abrir o ODSign] · [Parar promoções]
- **Páginas:** soma das páginas dos documentos × número de participantes (estimativa, por isso o "cerca de").

### 18 · `odsign_comece_2027` — começo de ano

- **Categoria:** Marketing · **Quando:** 12/01/2027 · **Para:** contas grátis.

```text
Oi, {{nome}}! Comece 2027 com o plano anual do *ODSign*: pague 10 meses e use 12.

Firma anual: R$ 299,00 (R$ 24,92/mês), com 40 envelopes por mês e 3 usuários.
```

- **Botões:** [Ver o plano anual] · [Parar promoções]

## 6. Respostas e atendimento

Responder a qualquer modelo abre uma janela de atendimento de 24 h: nela vão mensagens livres (as mil primeiras do mês por número são grátis desde 01/10/2026), e o marketing enviado ali não conta no limite por pessoa da Meta. Desde 07/12/2026, a resposta automática sai só no SAIR e nos botões das mensagens das jornadas; fora delas, a mesma mensagem só avisa a equipe:

| A pessoa responde | O que acontece |
|---|---|
| SAIR, PARAR, CANCELAR, STOP ou "Parar promoções" | retira o aceite na hora e manda a confirmação |
| "Quero ajuda", "Falar com alguém", "Tive dificuldade" ou "De 0 a 6" | resposta automática ("nossa equipe responde em …"), e-mail ao suporte com a conta e o histórico, marketing suspenso por 7 dias |
| "Gostei muito" ou "9 ou 10" | agradecimento e pedido de avaliação pública (perfil a definir: Google ou outro) ou indicação |
| "Foi ok" ou "7 ou 8" | "O que faltou para ser ótimo? Responda com uma frase." |
| texto livre | só o aviso à equipe (sino e e-mail), sem confirmação automática (07/12/2026) |

Fase 1: as respostas chegam ao suporte por e-mail, como o Fale conosco. Desde 11/11/2026 elas também ficam no Chat (hoje Superadmin › Atendimento), onde a equipe responde dentro da janela de 24 h. Desde 01/12/2026 não há mais assistente de IA: pedido de ajuda, reclamação e texto livre avisam a equipe no sino e por e-mail e põem a conversa em Aguardando equipe até alguém assumir (`docs/modulos/superadmin-support.md`). Até lá, com o assistente de IA ligado, ele respondia aos pedidos de ajuda e ao texto livre (as avaliações e o SAIR seguem a tabela acima) e, desde 12/11/2026, resolvia o atendimento sem transferir a conversa. A quem pedia para falar com alguém, a IA mostrava o formulário Fale conosco (odsign.com.br/contato) e o prazo da equipe (resposta por e-mail, no horário de Jornadas › Ajustes), o caminho claro para uma pessoa que a política do WhatsApp Business de 23/09/2026 exige. Quando a pessoa tocava em "Falar com alguém" ou "Quero ajuda" (ou digitava exatamente esse texto, sem diferença de maiúsculas e acentos), a equipe também recebia o aviso no sino e por e-mail e podia assumir a conversa pelo Chat; o pedido em outras palavras ("quero falar com um atendente") recebia o mesmo caminho, sem aviso à equipe (hoje, como texto livre, ele também avisa a equipe) (`docs/integracoes/whatsapp.md`, "Chat", e `docs/estrategia-suporte-ia.md`, seção 7, este como histórico).

## 7. Custos e orçamento

Preço por mensagem entregue para o Brasil: **marketing ≈ US$ 0,0625 (≈ R$ 0,32)** e **utilidade ≈ US$ 0,0068 (≈ R$ 0,035)**. A tabela em reais e as datas vêm de fontes de terceiros; confirme no WhatsApp Manager › Faturamento antes de fechar o orçamento. Marketing não tem desconto por volume (só utilidade e autenticação têm faixas).

Exemplo com 100 cadastros/mês, metade aceitando marketing, e 500 pessoas com aceite na base:

| Item | Mensagens/mês | Custo/mês |
|---|---|---|
| 1 e 2 · Boas-vindas (utilidade) | 100 | ≈ R$ 3,50 |
| 3, 4 e 5 · Ativação e 1ª conclusão | 100 | ≈ R$ 32 |
| 6 e 7 · Limite do plano | 40 | ≈ R$ 13 |
| 8 e 9 · Pedido e plano ativo (utilidade) | 30 | ≈ R$ 1 |
| 10 a 18 · Recorrentes e campanhas | 1.000 | ≈ R$ 320 |
| **Total** | | **≈ R$ 370** |

- **Teto por pessoa:** 4 mensagens de marketing a cada 30 dias, ≈ R$ 1,28.
- **Ponto de equilíbrio:** um Firma anual (R$ 299) paga cerca de 930 mensagens de marketing; o mês do exemplo se paga com 2 contratações.
- **Orçamento mensal** com pausa automática ao atingir (sugestão: R$ 300/mês nos 3 primeiros meses), com a estimativa de custo mostrada antes de cada campanha.
- Custo extra só da linha brasileira do número de relacionamento.

## 8. Medição

- Cada envio grava modelo, jornada ou campanha, etapa e grupo (recebeu ou controle) em `whatsapp_messages`, que já guarda entregue, lida, falha e preço.
- **Cliques** pelo rastreio próprio; **conversão** é a contratação até 7 dias depois do clique ou da leitura (último toque).
- **Painel em Superadmin › WhatsApp › Jornadas e campanhas,** por modelo:
  - enviadas, entregues, lidas, clicadas e respondidas;
  - saídas, falhas 131049 e 131050;
  - custo estimado, contratações, receita e ganho sobre o grupo de controle.
- **Revisão mensal:** modelos com leitura abaixo de 60% ou saída acima de 1% são reescritos ou desligados. Testes A/B com duas versões do texto quando houver volume.

## 9. Riscos e como evitamos

| Risco | Como evitamos |
|---|---|
| Bloqueios e denúncias derrubam a qualidade e afetam convites e códigos | número próprio para marketing, aceite, teto, horário, saída fácil, pausa automática |
| Campanha consome o limite diário compartilhado | nada de campanha antes da verificação; reserva de 50%; envio em lotes |
| A Meta reclassifica modelos de utilidade (aviso de 1 dia, 60 dias para recorrer); insistir em marketing disfarçado de utilidade leva a limite e restrição da utilidade no portfólio inteiro | categoria honesta: utilidade só para mensagens da conta, sem promoção |
| Limite de marketing por pessoa (131049) para quem não interage | relevância, frequência baixa, nada de nova tentativa antes de 24 h |
| Reclamação por LGPD ou Procon | consentimento com prova, saída imediata, oferta verdadeira, política atualizada e revisada |
| Ninguém responde e a pessoa se frustra | horário publicado, aviso no sino e por e-mail ao suporte, prazo de 4 h úteis |
| Fim do marketing pela Cloud API (13/10/2027) | envio de marketing já pela Marketing Messages API |
| Número americano (+1) gera desconfiança | número brasileiro com o nome "ODSign" e perfil completo |
| Custo cresce com a base | orçamento mensal com pausa, teto por pessoa, grupo de controle para cortar o que não converte |

## 10. Implementação

Situação em 11/11/2026: fase 1 **pronta** (código, testes, modelos na Meta, webhook `user_preferences` inscrito, política de privacidade atualizada); fase 0 **pendente** (depende da operadora e da Meta); fases 2 e 3 ainda não começaram.

- **Fase 0 · Preparação (Meta e você):** verificação da empresa, número +55 com o nome "ODSign", perfil comercial, termos da Marketing Messages API, revisão jurídica do texto do aceite e da política.
- **Fase 1 · Base e jornada essencial (pronta):**
  - aceite por usuário com prova (cadastro, Meu perfil › Comunicações, aviso no app);
  - modelos de Marketing no editor do Superadmin (imagem no cabeçalho, até 2 links e respostas rápidas), envio pela Marketing Messages API e pelo número de relacionamento;
  - motor de jornadas agendado (teto, horário, prioridade, reserva, supressão, grupo de controle, orçamento);
  - leitura das respostas e de `user_preferences` (SAIR, botões, encaminhamento ao suporte);
  - modelos 1 a 9, painel de resultados, documentação e testes.
- **Fase 2 · Recorrência e campanhas:** modelos 10 a 14; tela de campanhas (público, data, modelo, prévia do custo, teto); cupom no checkout; campanhas 15 a 18.
- **Fase 3 · Expansão:** ramo de atividade (pergunta opcional no app) e datas por setor, programa de indicação, carrossel de planos, pesquisas por WhatsApp Flows, caixa de conversas no Superadmin (feita em 11/11/2026: Chat), Canal do ODSign no WhatsApp (avisos sem custo por mensagem para quem seguir) e anúncios de clique para WhatsApp (conversa grátis na entrada).

**O que muda nas regras do projeto:** "pelo celular vai só o essencial" continua valendo para signatários e destinatários de envelopes. Passa a existir a trilha de relacionamento para usuários da plataforma, com aceite e fora da cota do plano. `CLAUDE.md`, `docs/integracoes/whatsapp.md` e a política de privacidade são atualizados na fase 1.

## 11. Decisões para aprovar

| # | Decisão | Recomendação |
|---|---|---|
| 1 | Número para relacionamento e marketing | número brasileiro próprio, separado do número dos convites e códigos |
| 2 | Aceite | uma caixa desmarcada no cadastro para e-mail e WhatsApp, com controle por canal em Meu perfil |
| 3 | Frequência | até 4 de marketing a cada 30 dias, 72 h entre elas, dias úteis 9h–19h e sábado 9h–13h |
| 4 | Orçamento | teto de R$ 300/mês nos 3 primeiros meses, com pausa automática |
| 5 | Atendimento das respostas | e-mail do suporte (os Superadmins), dias úteis das 9h às 18h, 1ª resposta em até 4 h úteis |
| 6 | Avaliação pública para quem gostou | criar ou indicar o perfil (Google ou outro) |
| 7 | Cupom no checkout | desenvolver na fase 2, para as campanhas com desconto |
| 8 | Black Friday 2026 | sem WhatsApp este ano |
| 9 | Fim do preço de lançamento | definir a data quando a tabela for subir |
| 10 | Textos | aprovar os modelos 1 a 18 (ou indicar ajustes) |

## 12. Contatos do chat do site (quem conversou e não se cadastrou)

> **01/12/2026:** o chat do site e da central de ajuda saiu, com a ação **Resposta da equipe no chat do site** (`support_reply`). Os contatos que ele já criou (`support_contacts`) ficam, com o consentimento, na agenda do Chat e nas jornadas `lead_*`; novos contatos do site não chegam mais por ele. O resto desta seção é o desenho de 13/11/2026.

**Pedido de 13/11/2026.** O chat do site e da central de ajuda passou a pedir só o nome e o WhatsApp, na própria
conversa (o assistente pergunta como pode ajudar, o nome e o número, num roteiro fixo, sem a IA). Cada pessoa vira um
contato (`support_contacts`, um por celular) que aparece na agenda do Chat do WhatsApp e, com o aceite, recebe uma
jornada curta para conhecer o ODSign e se cadastrar.

### 12.1 Quem recebe e o aceite

**Desde 16/11/2026 (seção 2.2):** a jornada vai para todo contato do site com celular brasileiro e sem cadastro, menos
quem respondeu **Agora não** à pergunta das ofertas ou pediu para parar (SAIR, "Parar promoções", a Meta); quem não
respondeu recebe. Os itens abaixo são o desenho de 13/11/2026 (só com o aceite).

- **Quem:** contato do chat do site com celular brasileiro, aceite das ofertas dado no chat e **sem cadastro** com o
  mesmo celular (o cadastro não pede o celular desde 07/12/2026, então só conta quem o pôs em Meu perfil; com cadastro, a pessoa sai desta jornada e segue as de usuário).
- **Aceite separado do atendimento:** depois da primeira resposta da conversa, uma vez por contato, o chat pergunta
  *Quer receber dicas, novidades e ofertas do ODSign pelo WhatsApp? No máximo 4 mensagens por mês, e você sai quando
  quiser respondendo SAIR.*, com os botões **Quero receber** e **Agora não**, nada marcado. Pedir o WhatsApp para a
  equipe responder não é aceite de marketing (LGPD, art. 8º, § 4º: finalidade determinada; Meta: o aceite precisa citar
  o WhatsApp e a empresa).
- **Prova:** cada aceite fica em `consent_events` com o contato, o celular, a pergunta e o botão tocado, o IP, o
  navegador, a data e a origem **Chat do site**; as saídas também (SAIR, "Parar promoções", "Ofertas e anúncios" do
  WhatsApp e o erro 131050).
- **Número não conferido:** quem digita pode errar o número ou usar o de outra pessoa. Por isso a primeira mensagem
  cita a conversa no site e tem **Parar promoções**, e as regras de saúde do canal (seção 2.4) valem igual.

### 12.2 Cadência

| Quando | Etapa | Objetivo |
|---|---|---|
| 1 dia depois da primeira conversa, às 10h | `lead_followup` · retorno | saber se resolveu e convidar para criar a conta grátis |
| 4 dias depois | `lead_how` · como funciona | mostrar o que o ODSign resolve (envio por e-mail, WhatsApp ou SMS, quem assina sem conta, trilha com data, hora e IP) |
| 9 dias depois | `lead_plans` · planos | o plano grátis e o preço do pago mais barato, lidos de Superadmin › Planos na hora |

Mesmas regras do marketing: até 4 a cada 30 dias, 72 h entre duas, dias úteis das 9h às 19h e sábado das 9h às 13h,
grupo de controle, orçamento do mês, número de relacionamento, verificação da empresa (limite acima de 250) e qualidade
do número e do modelo. Com uma conversa do site em andamento, a mensagem espera 12 h depois dela (primeiro atender).
Cadastrou-se, respondeu SAIR ou pediu à Meta para parar: a jornada para.

### 12.3 Modelos para aprovação

Criados pelo botão da aba Jornadas (como os demais), todos de marketing, com a marca em negrito e **Parar promoções**:

- `odsign_lead_retorno`: *Oi, {{nome}}! Aqui é do \*ODSign\*. Você conversou com a gente no chat do site: conseguiu
  resolver o que precisava? Se quiser testar, criar a conta é grátis e leva um minuto.* Botões: **Criar conta grátis**
  (cadastro), **Tenho uma dúvida** (até 01/12/2026 a IA do WhatsApp atendia; hoje, só a equipe) e **Parar promoções**.
- `odsign_lead_como_funciona`: *Oi, {{nome}}! Com o \*ODSign\*, você manda contratos e documentos para assinar por
  e-mail, WhatsApp ou SMS, e quem assina não precisa de conta nem de aplicativo. Cada assinatura fica registrada na
  trilha do documento, com data, hora e IP.* Botões: **Ver como funciona** (artigo O que é o ODSign), **Criar conta
  grátis** e **Parar promoções**.
- `odsign_lead_planos`: *Oi, {{nome}}! No \*ODSign\*, você começa grátis, com {{limite_gratis}}, e muda de plano quando
  precisar. Os planos pagos começam em {{preco_inicial}} por mês.* Botões: **Ver planos**, **Criar conta grátis** e
  **Parar promoções**.

E um de utilidade (até 01/12/2026, quando a ação saiu), criado pelo **Criar modelos recomendados** da aba Modelos: `odsign_resposta_atendimento` (ação
**Resposta da equipe no chat do site**), que leva a resposta da equipe ao WhatsApp de quem saiu do chat (*Olá,
{{nome}}! A equipe do \*ODSign\* respondeu a sua mensagem no chat do site: {{resposta}} Para continuar a conversa, é só
responder por aqui.*), no máximo um a cada 30 minutos por conversa.

### 12.4 Medição e custo

- **Conversão:** cadastro com o mesmo celular até 14 dias depois do envio (aba Jornadas, coluna Conversões), contra o
  grupo de controle. Meta inicial: 15% dos contatos com aceite cadastrados em 14 dias; saída ≤ 2% por envio.
- **Custo:** até 3 mensagens de marketing por contato, cerca de R$ 0,96 (100 contatos com aceite por mês, cerca de
  R$ 96), dentro do mesmo orçamento das jornadas; a resposta da equipe é de utilidade (cerca de R$ 0,035).
- **Aceite:** a aba Jornadas mostra quantos contatos do site aceitaram; o Chat mostra em cada conversa se a pessoa
  aceitou, não quis ou ainda não respondeu.

### 12.5 Próximos passos (para decidir)

- Lembrete de 30 dias para quem não se cadastrou (hoje a jornada termina no dia 9).
- Campanhas (seção 4.3) também para os contatos do site com aceite, respeitando as mesmas vagas do teto.
- Conferir o número com um código antes do primeiro marketing, se as saídas passarem da meta.

## Fontes

Conferidas em 11/11/2026.

- Meta: [preços](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing/), [limite de marketing por pessoa](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/marketing-templates/per-user-limits/), [categorias de modelos](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization/), [aceite](https://developers.facebook.com/documentation/business-messaging/whatsapp/getting-opt-in), [modelos de marketing](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/marketing-templates/), [Marketing Messages API](https://developers.facebook.com/documentation/business-messaging/whatsapp/marketing-messages/overview), [limites de envio](https://developers.facebook.com/documentation/business-messaging/whatsapp/messaging-limits/), [qualidade dos modelos](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-quality), [política do WhatsApp Business](https://whatsappbusiness.com/pt-br/policy/).
- Tabela em reais (terceiros, confirmar na Meta): [Whautomate](https://whautomate.com/whatsapp-business-api-pricing-brazil), [Vectalk](https://vectalk.com.br/blog/en/whatsapp-api-pricing-brazil/), [Message Central](https://www.messagecentral.com/blog/whatsapp-business-api-pricing-brazil).
- Lei 13.709/2018 (LGPD), arts. 7º, 8º e 18; Lei 8.078/1990 (CDC), arts. 30, 31 e 37.
- Estado do app: `docs/integracoes/whatsapp.md`, `docs/estrategia-comercial.md` e `docs/pendencias.md`.
