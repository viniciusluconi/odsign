# Estratégia comercial (lançamento em 10/11/2026; catálogo revisto em 23/11/2026; conferido na produção em 22/12/2026)

O catálogo vale a partir do **Superadmin › Planos** (fonte da verdade: o site, o app e a contratação leem os planos de lá,
`App\Services\Billing\PlanCatalog`). O `database/seeders/PlanCatalogSeeder.php` só serve às instalações novas, com os
preços e os limites que estavam à venda em 23/12/2026: cria o que falta e nunca muda um valor. O plano
**Interno** nunca é alterado.

## Catálogo na produção (conferido em 22/12/2026)

O Superadmin › Planos mudou depois da revisão de 23/11/2026 (a seção seguinte fica como histórico). Valores lidos da API
pública (`/api/public/plans`) e conferidos em 22/12/2026 (o Corporate saiu de venda em 23/12/2026, sem nenhuma conta nele, e foi
excluído em 25/12/2026; entrou o [Pague pelo uso](modulos/pague-pelo-uso.md)):

| | Starter | Team | Business | Corporate | Enterprise |
|---|---|---|---|---|---|
| Preço de tabela | grátis (365 dias, só no cadastro) | R$ 23,80/mês | R$ 59,51/mês | R$ 141,67/mês | R$ 226,19/mês |
| Com o desconto do plano (16%) | — | **R$ 19,99/mês** | **R$ 49,99/mês** | **R$ 119,00/mês** | **R$ 190,00/mês** |
| Envelopes/mês | 5 | 20 | 60 | 120 | 300 |
| WhatsApp/mês | ilimitado | ilimitado | ilimitado | ilimitado | ilimitado |
| SMS/mês | ilimitado | ilimitado | ilimitado | ilimitado | ilimitado |
| Links curtos/mês (26/12/2026) | 5 | 10 | 20 | — | 30 |
| Finais personalizados, por vez (26/12/2026) | nenhum | 1 | 2 | — | 3 |
| Formas de autenticação | todas, menos o código de acesso | todas | todas | todas | todas |

- **Links curtos** ([`modulos/links-curtos.md`](modulos/links-curtos.md)), por decisão do dono de 25/12/2026: a página está ligada para todos, com
  estes limites, desde 26/12/2026, e por isso eles aparecem nos planos do app e no site. No Pague pelo uso, sem limite: R$ 0,10 por
  link e R$ 1,50 por mês por final personalizado (R$ 5,00 até 31/12/2026; preço novo decidido em 26/12/2026). No limite do plano, a página para de criar até o dia 1º, sem excedente.
- **Links grátis no site** (26/12/2026): 3 por pessoa, sem conta e só com final sorteado, para quem chega pelo encurtador conhecer o ODSign. No
  limite, a janela oferece os planos, com o Pague pelo uso em destaque: é o único sem teto de links.

- WhatsApp e SMS são ilimitados nos cinco planos, e o site volta sozinho a mostrar "WhatsApp ilimitado" e "SMS ilimitado"
  em todos os cartões.
- **WhatsApp no gratuito, histórico (decisão do dono de 02/12/2026, já substituída):** o Starter estava com o WhatsApp ilimitado na produção (a
  migração de 30/11/2026 tinha posto 0; alguém o mudou no Superadmin). Passou a **30 mensagens por mês**, para quem
  experimenta sentir o diferencial (convite, lembrete e concluído pelo WhatsApp em uns 5 a 7 envelopes) com o custo
  limitado a cerca de R$ 1 por conta por mês. Consequência: como o WhatsApp deixou de ser ilimitado em **todos** os
  planos, o site e Plano e cobrança param sozinhos de mostrar o destaque "Usuários e WhatsApp ilimitados em todos os
  planos" (item 5 das táticas) e passam a mostrar só "Usuários ilimitados" nesse lugar; os pagos seguem com
  "WhatsApp ilimitado" nos cartões. Em 22/12/2026, o Superadmin › Planos estava com WhatsApp e SMS sem limite em todos os
  planos, o Starter inclusive. Em 23/12/2026, o dono chegou a decidir por um teto de 30 WhatsApp e 30 SMS por mês no gratuito, que
  não foi posto na produção. **O que vale, na última decisão do dia: o Starter segue sem limite de WhatsApp e SMS**, como os pagos. O
  limite posto num plano ou numa conta continua valendo em todo envio e nos códigos (`docs/integracoes/sms.md`).
- O `PlanCatalogSeeder` e a migração `2026_12_24_100006` (só em instalação ainda sem contas) trazem estes preços e limites, com as **ações em lote em todos os planos** e sem os destaques "Suporte com Agente IA" e "Volume sob medida" (23/12/2026).

## Catálogo de 23/11/2026 (histórico)

Revisto com a pesquisa de mercado da seção 1: os mesmos preços com mais envelopes, recursos básicos descendo para os
planos de baixo e o **Enterprise**, novo, no topo. Usuários, WhatsApp e armazenamento seguem ilimitados em todos os
planos; muda o volume de envelopes e os recursos. Só mensal (os anuais saíram de venda em 13/11/2026). Os nomes de
lançamento (seções 3 a 5, guardadas como histórico) foram trocados no Superadmin em 13 e 14/11/2026.

| | Starter | Team | Business | Corporate | Enterprise (novo) |
|---|---|---|---|---|---|
| Para quem (texto do cartão) | experimentar o ODSign antes de contratar | autônomos, profissionais liberais e MEI | escritórios e pequenas empresas com equipe | empresas com volume alto e integrações | operações com grande volume de documentos |
| Preço de tabela | grátis | R$ 34,52/mês | R$ 82,14/mês | R$ 177,38/mês | R$ 415,48/mês |
| Com o desconto do plano (16%) | — | **R$ 29,00/mês** | **R$ 69,00/mês** | **R$ 149,00/mês** | **R$ 349,00/mês** |
| Ciclo | 1 ano grátis (365 dias desde 30/11/2026; eram 30), só no cadastro (`trial_days`) | mensal | mensal | mensal | mensal |
| Envelopes/mês | 10 (eram 5) | 50 (eram 40) | 150 (eram 140) | 400 (eram 300) | 1.000 |
| Preço por envelope | — | R$ 0,58 | R$ 0,46 | R$ 0,37 | R$ 0,35 |
| WhatsApp/mês | 0 (só envio por e-mail, 30/11/2026) | ilimitado | ilimitado | ilimitado | ilimitado |
| SMS/mês | 0 | 0 | 0 | 0 | 0 |
| Selo e destaques | — | — | **Recomendado** | — | "Volume sob medida acima de 300 envelopes" (07/12/2026; antes, 1.000) |
| O que acrescenta ao plano anterior | link pessoal, assinatura na tela e código por e-mail, contatos, lembretes automáticos, Word → PDF, pastas e documentos pedidos (valem em todos) | WhatsApp, modelos, código de acesso, documento pessoal e selfie | envio em massa por planilha, relatórios e ações em lote | webhooks de saída | volume |
| Recursos fora do plano | WhatsApp e SMS, modelos, envio em massa, código de acesso, documento pessoal, selfie, relatórios, ações em lote, webhooks | envio em massa, relatórios, ações em lote, webhooks | webhooks | — (todos) | — (todos) |

As funcionalidades de base (`FeatureManager::BASE`: envio, contatos e as formas de entrar; documento pessoal e selfie
saíram da base em 30/11/2026 para ficar fora do gratuito) valem em todos os planos; lembretes, Word → PDF, pastas e documentos pedidos também, sem ajuste por plano (o site e
Plano e cobrança os mostram em "Incluído em todos os planos"). O envio em massa depende dos modelos
(`FeatureManager::REQUIRES`) e fica desligado à parte no Starter e no Team para valer só a partir do Business. Na
instalação nova, a migration `2026_11_10_211000_apply_launch_plan_catalog` semeia o catálogo de lançamento, a
`2026_11_18_110000_align_plan_catalog` o leva ao de 18/11 e a `2026_11_23_120000_expand_plan_catalog` a este; a última
só age com o catálogo de 18/11 intacto (valores, textos e recursos dos quatro planos) e sem um plano chamado Enterprise,
e foi ela que aplicou o catálogo na produção em 23/11/2026 (os ids, as contas e o Interno ficam como estavam). Mudou um
preço, limite ou recurso no Superadmin? Atualize esta tabela e o seeder.

Catálogo de 18/11/2026 (histórico): os mesmos preços com 5, 40, 140 e 300 envelopes; Starter e Team sem lembretes,
Word → PDF, pastas, modelos, código de acesso, relatórios, ações em lote e webhooks; Business sem código de acesso,
lembretes, modelos e webhooks; só o Corporate com tudo.

### Por que assim (23/11/2026)

- **Preços mantidos.** A entrada das líderes não mudou desde 10/11: R$ 39 a R$ 39,90 por 20 documentos (ZapSign,
  Clicksign e D4Sign). O Team segue 25% mais barato, agora com 2,5 vezes os envelopes; Business e Corporate ficam bem
  abaixo da ZapSign Equipe (R$ 119,90 por 80 e R$ 259,90 por 200 documentos) e da Automação da Clicksign (R$ 85 por 20).
- **Mais envelopes, com o preço por envelope caindo a cada degrau.** As desafiantes aumentaram o volume (Assinafy: 250
  por R$ 39,90 e 500 por R$ 79,90, cobrando à parte WhatsApp, biometria e certificado). No catálogo de 18/11, o
  Corporate custava por envelope o mesmo que o Business (R$ 0,50 e R$ 0,49), e o topo perdia para os ilimitados
  (Autentique por R$ 99, ZapSign por R$ 149,90, D4Sign Básico Ilimitado por R$ 199,90).
- **O básico em todos os planos e modelos desde o Team** (sugestões 1 e 2 de `docs/estrategia-concorrencia.md`, seção
  6): os brasileiros têm lembretes na entrada, e o plano grátis da ZapSign já os inclui; modelos estão no primeiro plano
  pago da Autentique, da Assinafy e da Docusign (Personal), enquanto a ZapSign os deixa para o Equipe (R$ 69,90) e a
  Clicksign para a Automação (R$ 85). Pastas e Word → PDF não custam quase nada e destravam o primeiro envio (contratos
  chegam em Word). No Starter ficam com cadeado só os recursos que levam a contratar: modelos e
  código de acesso (Team), envio em massa, relatórios e ações em lote (Business) e webhooks (Corporate).
- **Enterprise no topo.** Toda grade concorrente tem um degrau para grandes volumes: ZapSign Enterprise (a partir de
  R$ 500), Clicksign Avançado e D4Sign Personalizado (sob medida), Assinafy Enterprise (sob consulta) e Autentique
  Corporativo (a partir de R$ 2.000). O do ODSign é contratável online, com preço publicado e 1.000 envelopes; acima
  disso, a equipe combina o volume (limite personalizado em Superadmin › Contas e assinatura definida em Cobranças).
- **Starter grátis por 1 ano** (decisão de 30/11/2026; antes, porta de entrada de 30 dias, de 13/11/2026): 5 envelopes (10 até 11/12/2026)
  por mês, só envio por e-mail (WhatsApp e SMS 0 na decisão; os limites de hoje estão na tabela do início) e autenticação só
  por link pessoal, assinatura na tela e código por e-mail (documento pessoal, selfie e código de acesso ficam nos pagos, com
  cadeado). A migration
  `2026_11_30_120000_free_plan_one_year` ajusta o Starter e estende as contas ainda nos dias grátis; no fim do ano, sem
  plano pago, o envio para até contratar (só ele, desde 23/12/2026). O texto abaixo é o de 13/11/2026: 10 envelopes,
  como os planos grátis da Autentique e da Assinafy, e os recursos básicos ligados para enviar documentos de verdade.
  Um plano grátis permanente, como o da ZapSign (3 por mês), o da Autentique e o da Assinafy (10 por mês), mudaria o
  cadastro, os avisos, o site e a central de ajuda (fora deste repositório): fica como decisão do dono.
- **Custo do WhatsApp coberto.** Utilidade e autenticação custam cerca de R$ 0,035 por mensagem
  (`docs/integracoes/whatsapp.md`); um envelope com dois signatários avisados pelo WhatsApp (convite, lembrete, código e
  concluído) costuma usar de 4 a 8 mensagens (R$ 0,14 a R$ 0,28), abaixo do preço por envelope de todos os planos,
  inclusive no Enterprise. Revise com o extrato da Meta quando houver contas pagas.

## 1. O que o mercado cobra (pesquisa de 23/11/2026)

Páginas oficiais de preços lidas em 23/11/2026; **[T]** marca o que veio de comparativos de terceiros, não confirmado na
página oficial. Preços e franquias mudam rápido (a Clicksign estava em Black Friday): confira antes de usar em material
público.

| Concorrente | Grátis ou teste | Planos pagos (mensal) | Usuários | WhatsApp | Extras |
|---|---|---|---|---|---|
| ZapSign | Individual: 3 docs/mês, 1 usuário, com lembretes | Profissional: R$ 39,90 (20 docs), R$ 89,90 (80), R$ 149,90 (ilimitado, sem API) · Equipe (modelos, API): R$ 69,90 (20), R$ 119,90 (80), R$ 259,90 (200) · Enterprise a partir de R$ 500 | 1 · 10 · 30 · sob medida | R$ 0,50 por envio no Profissional; incluído no Equipe | doc extra R$ 2,50; certificado ICP R$ 0,50 por assinatura; reconhecimento facial R$ 1,50; anual à vista cerca de 25% menor |
| Clicksign | teste de 14 dias (5 docs) | Start R$ 39 · Plus R$ 59 · Automação R$ 85 (modelos, envio em massa, pedidos de documentos); com 50 docs, R$ 69, R$ 99 e R$ 135 [T] · Avançado sob medida (300 ou mais docs) | 5 · 10 · 10, mais R$ 15 por usuário · ilimitados | a partir do Plus | doc extra de R$ 2,40 a R$ 6,90; documentoscopia R$ 4,50 |
| D4Sign | teste de 30 dias | Básico R$ 39,90 · Avançado R$ 59,90 · Profissional R$ 79,90 (API), com 20 docs; os volumes de 50 a ilimitado ficam num seletor da página, sem o preço no texto · Básico Ilimitado R$ 199,90 [T] · Personalizado | ilimitados (10 no Básico Ilimitado) | incluído a partir do Avançado | pacotes extras pelo comercial |
| Autentique | 10 docs/mês, usuários ilimitados | Profissional R$ 99/mês ou R$ 999/ano (documentos ilimitados; o preço é um compromisso de uso e o que passa dele é cobrado) · Corporativo a partir de R$ 2.000 | ilimitados | R$ 0,12 por solicitação | documento R$ 0,06; SMS R$ 0,16 |
| Assinafy | Basic: 10 docs/mês, com API | Standard R$ 39,90 (250 docs) · Pro R$ 79,90 (500) · Enterprise sob consulta; anual R$ 399 e R$ 799 | ilimitados | token por crédito (R$ 0,40 a R$ 0,45 por signatário) | doc extra R$ 1,00 ou R$ 0,50; biometria R$ 1,00 ou R$ 0,50; certificado A1 R$ 0,45 |
| Docusign | — | Personal R$ 45 (5 envelopes/mês) · Standard R$ 105 e Business Pro R$ 170 por usuário (100 envelopes por usuário por ano), no anual | por usuário | — | SMS a partir de R$ 2 por entrega |
| Menores [T] | SignDocs 5 docs/mês · SuperSign 3 envelopes/mês | SignDocs R$ 19,90 (20) e R$ 44,90 (80) · SuperSign R$ 38,90 (20) · TOTVS Lite R$ 33,90/mês no anual (até 200 envelopes) | | | |

Conclusões:
- A entrada das líderes segue em **R$ 39 a R$ 40 por 20 documentos**; o degrau seguinte, com modelos, API e WhatsApp,
  fica entre R$ 59,90 e R$ 85, e o topo virou "ilimitado" ou sob medida.
- O volume por real cresceu nas desafiantes, que cobram à parte o que tem custo variável (WhatsApp, biometria,
  certificado). O ODSign inclui o WhatsApp e cobra só pelo volume de envelopes.
- Desafiantes têm plano grátis permanente (3 a 10 docs/mês); as líderes usam teste de 14 a 30 dias.
- Toda grade tem um plano de grande volume ou sob medida, e quase todas oferecem anual com 15% a 25% de desconto.

## 1.1 O que o mercado cobrava (pesquisa de 10/11/2026, histórico)

Os valores vêm de páginas oficiais e de comparativos de 2026 e divergem entre fontes; confira antes de usar em material público.

| Concorrente | Entrada | Faixas seguintes | Como diferencia os planos |
|---|---|---|---|
| ZapSign | grátis: 3 docs/mês, 1 usuário | Profissional R$ 39,90 (20 docs, até 10 usuários) · R$ 89,90 (80 docs) · R$ 149,90 (ilimitado); doc extra R$ 2,50 | documentos/mês, usuários, recursos |
| Clicksign | Start R$ 39/mês (20 docs, 5 usuários), trial 14 dias | Avançado sob medida (300+ docs) | documentos/mês, usuários |
| D4Sign | Basic R$ 39,90 | Advanced R$ 59,90 · Professional R$ 79,90 (usuários ilimitados), Custom sob consulta | documentos/mês, autenticações, automação |
| Autentique | grátis: até 20 docs/mês | Profissional R$ 99/mês ou R$ 999/ano (API) | documentos, API |
| DocuSign | Pessoal ~R$ 45 (5 docs) | ~R$ 105/mês; Enterprise sob consulta | usuários, recursos |

Conclusões:
- A entrada do mercado é **R$ 39–40 por ~20 documentos/mês** (R$ 2,00 por documento).
- Planos são diferenciados por **documentos/mês, usuários e recursos**. Nenhum concorrente publica limite de armazenamento, por isso o ODSign deixou de limitar armazenamento (ilimitado em todos os planos, coluna `max_storage_mb` removida).
- Quem tem plano grátis (ZapSign, Autentique) o usa como porta de entrada.
- O anual costuma sair por ~10 meses (Autentique: R$ 99 → R$ 999).

## 2. Posicionamento

"Assinatura eletrônica com mais envelopes pelo mesmo preço, armazenamento ilimitado e avisos pelo WhatsApp inclusos." A ideia é ficar **25% abaixo da entrada do mercado com mais que o dobro de envelopes** e incluir no plano o WhatsApp, que os concorrentes cobram à parte ou não oferecem. Desde 23/11/2026, também com o básico (lembretes, Word → PDF e pastas) em todos os planos e modelos desde o primeiro pago, e com um degrau de grande volume (Enterprise) a preço publicado.

## 3. Linha de planos de lançamento (histórico: nomes próprios, trocados em 13/11/2026)

Os nomes seguem o ato de assinar, do traço mais simples à validação oficial:

| Plano | Significado | Para quem |
|---|---|---|
| **Rubrica** | o visto, a assinatura abreviada | quem quer experimentar ou assina pouco |
| **Firma** | "reconhecer firma": a assinatura de quem responde pelo que assina | autônomos, profissionais liberais, MEI |
| **Selo** | o selo que fecha e autentica o documento | escritórios e PMEs com equipe |
| **Chancela** | a aprovação oficial da instituição | empresas com volume alto |

## 4. Preços de lançamento (histórico)

| | Rubrica | Firma | Selo | Chancela |
|---|---|---|---|---|
| Mensal | **grátis** | **R$ 29,90** | **R$ 69,90** | **R$ 149,90** |
| Anual (10× o mensal, 2 meses grátis) | — | R$ 299,00 (≈ R$ 24,92/mês) | R$ 699,00 (≈ R$ 58,25/mês) | R$ 1.499,00 (≈ R$ 124,92/mês) |
| Usuários | 1 | 3 | 10 | ilimitados |
| Envelopes/mês | 5 | 40 | 200 | ilimitados (uso justo) |
| Custo por envelope | — | R$ 0,75 | R$ 0,35 | — |
| WhatsApp/mês | — | 20 | 100 | 300 |
| SMS/mês | — | 10 | 50 | 150 |
| Armazenamento | ilimitado | ilimitado | ilimitado | ilimitado |

Comparação direta:
- **Firma × entrada do mercado:** R$ 29,90 por 40 envelopes contra R$ 39,90 por 20 documentos (ZapSign, D4Sign e Clicksign). Sai R$ 10 mais barato com o dobro de envelopes.
- **Selo × ZapSign R$ 89,90 (80 docs) e D4Sign Professional R$ 79,90:** R$ 69,90 por 200 envelopes e 10 usuários.
- **Chancela × ZapSign ilimitado R$ 149,90:** mesmo preço, mas com usuários ilimitados e 300 WhatsApp.

## 5. Recursos por plano no lançamento (histórico)

Os overrides ficam na tela de Planos. "Padrão global" significa que o plano segue o estado global da funcionalidade.

| Funcionalidade | Rubrica | Firma | Selo / Chancela |
|---|---|---|---|
| Enviar envelopes, modelos, contatos, pastas, lembretes | ✓ | ✓ | ✓ |
| Relatórios | — | ✓ | ✓ |
| Código de acesso (assinatura avançada) | — | ✓ | ✓ |
| Conversão DOCX → PDF | — | ✓ | ✓ |
| Ações em lote | — | — | ✓ |
| Webhooks de saída | — | — | ✓ |

Os degraus de upgrade são: **Rubrica → Firma** quando passa de 5 envelopes ou precisa de código de acesso; **Firma → Selo** quando a equipe cresce, precisa de lote ou integração (webhooks); **Selo → Chancela** quando passa de 200 envelopes ou 10 usuários.

## 6. Táticas de lançamento

1. **Preço fundador:** os preços acima valem como lançamento. A assinatura grava o valor do momento da contratação (`subscriptions.value` e a assinatura no Asaas), então quem assinar agora mantém o preço quando a tabela subir. Tabela sugerida após o lançamento: Firma R$ 39,90 · Selo R$ 89,90 · Chancela R$ 199,90. Para subir, basta editar o preço em Superadmin › Planos.
2. **Anual em destaque:** a mensagem é "2 meses grátis". O anual melhora o caixa e reduz cancelamento.
3. **Migração de concorrente:** ofereça o 1º mês do Selo como cortesia (Superadmin › Cobranças, opção cortesia) ou um desconto fixo na assinatura (campo desconto) para quem trouxer uma fatura da ZapSign, Clicksign ou D4Sign.
4. **Starter como porta de entrada, por 1 ano (decisão de 13/11/2026; 30 dias até 30/11/2026):** o cadastro ("Experimente grátis") cai direto no Starter, grátis por 1 ano (365 dias), uma vez por conta e sem renovação. No fim, ou a conta já contratou um plano pago ou para de enviar até contratar (só o envio, desde 23/12/2026; ao pagar, volta). Aviso 3 dias antes e no fim, pelo sino e por e-mail. Não há volta ao Starter nem teste grátis depois dele.
5. **Comunicação:** destacar "armazenamento ilimitado", "avisos e códigos pelo WhatsApp inclusos" e "o dobro de envelopes pelo menor preço". Desde 14/11/2026, com usuários e WhatsApp ilimitados em todos os planos à venda, o destaque principal é **"Usuários e WhatsApp ilimitados em todos os planos"** (o site e Plano e cobrança mostram isso sozinhos enquanto valer para todos os planos à venda): Clicksign (5 e 10 usuários, R$ 15 por usuário extra), DocuSign (preço por usuário) e ZapSign (WhatsApp ilimitado só no plano Equipe) cobram por isso.
6. **Desconto e teste grátis por plano (13/11/2026):** em Superadmin › Planos, cada plano tem **Desconto (%)** e **Teste grátis (dias)**. O desconto aparece no site e no app (selo com o percentual e o preço normal riscado) e vale para quem contratar enquanto ele estiver no plano, em todas as renovações; tirar o desconto depois não muda quem já assina (como o preço fundador). O teste grátis é sem cartão e um por conta: a conta usa o plano na hora, recebe o aviso 3 dias antes do fim e, sem assinar, volta ao Starter se os 30 dias dele ainda valerem; senão, é suspensa até contratar. Com o plano do cadastro (Configurações gerais) num plano com teste, toda conta nova já começa no teste.
7. **Cupons de desconto (14/11/2026):** em Superadmin › Planos › **Cupons** (mesma permissão de Planos), cada cupom tem código (de 3 a 30 letras, números, hífen ou sublinhado), desconto, descrição interna, validade (início e fim, com hora de Brasília), limite de usos, planos e ciclos (nenhum marcado = todos; plano gratuito e o Interno ficam de fora) e a chave **Cupom ativo**. A pessoa informa o código na página de pagamento (**Tenho um cupom de desconto**, conferido na hora) ou chega por um link `/contratar/{plano}?cupom=CODIGO`. Regras decididas:
   - **Só percentual, de 1 a 95%.** Valor fixo ficou de fora: o anual custa 10 vezes o mensal e o desconto vale em todas as renovações, então o mesmo valor daria descontos desproporcionais (R$ 20 são 67% do Firma mensal e 7% do anual) e podia zerar a mensalidade; o desconto do plano também é percentual. Código e percentual não mudam depois de criar.
   - **Soma com o desconto do plano:** o cupom incide sobre o preço já com o desconto do plano (Firma Anual R$ 299,00 com 20% = R$ 239,20; com um cupom de 10%, R$ 215,28). Para não somar, marque no cupom só planos sem desconto.
   - **Vale em todas as renovações enquanto o plano e o ciclo forem mantidos:** a assinatura guarda o cupom e o Asaas recebe o valor final. Trocar de plano ou de ciclo é uma contratação nova, sem o cupom; cancelar e desfazer (Plano e cobrança) mantêm a mesma assinatura e o desconto. Uma assinatura definida pela equipe em Cobranças usa o desconto do campo, não o cupom.
   - **Uma vez por conta, e o uso conta quando o pagamento é confirmado.** Enquanto o pedido aguarda pagamento, ele segura a vaga do limite por até 7 dias (prazo do boleto mais a compensação): outra conta não passa do limite, e cancelar ou trocar o pedido devolve a vaga. Um pedido mais antigo que for pago depois de o limite encher é honrado (a pessoa já pagou com o desconto), e o contador pode passar do limite nesse caso raro.
   - **Teste grátis:** o cupom não se aplica ao teste (não há cobrança); contratar durante o teste aceita cupom, e o teste termina ao pagar.
   - **Mínimo de R$ 5,00 por cobrança com cupom** (regra do ODSign, para a cobrança não ficar simbólica): abaixo disso o cupom é recusado naquele plano e ciclo, e a gaveta avisa quais planos marcados ficariam abaixo.
   - **Desativar, mudar a validade ou excluir não muda quem já assina** (como o desconto do plano). Excluir é definitivo (02/12/2026; antes ia para a lixeira, com Desfazer): o código fica livre, quem já assina mantém o desconto gravado na assinatura e os usos registrados saem com o cupom.
   - **Avisos:** "Plano contratado" (sino da equipe) cita o cupom, e o pagamento que fecha o limite manda **Cupom esgotado** a quem tem o módulo Planos.

8. **Página de planos: só o que muda (14/11/2026).** Inspirada nas páginas de preço de Clicksign, ZapSign, Autentique, DocuSign, Dropbox Sign, PandaDoc, Yousign e Zoho Sign: cartões com o público do plano, o preço, o número de envelopes em destaque, a caixa de destaque com o que é ilimitado (usuários e WhatsApp) e "Tudo do plano anterior, e mais" só com as funcionalidades que mudam; o que todo plano tem (envio de documentos, todas as formas de autenticação de quem assina, contatos, trilha de assinaturas, selo ICP-Brasil, verificação pública, API, armazenamento e as formas de entrar) fica em **Incluído em todos os planos**, como o "Each plan includes" da Yousign, e não aparece nos cartões nem no comparativo. Essas funcionalidades de base (`FeatureManager::BASE`) não são ligadas nem desligadas por plano. O comparativo mostra só o que muda (limites e funcionalidades), com o plano em destaque marcado, e as perguntas da página respondem as objeções de compra que as concorrentes respondem: o que conta como envelope, o que acontece quando os envelopes do mês acabam e se quem assina paga alguma coisa.

9. **Indique e ganhe (02/12/2026):** cada conta tem um link de indicação (Configurações › Indique e ganhe). Quando a empresa que se cadastrou pelo link faz o **primeiro pagamento** de um plano pago, as duas ganham **1 mês grátis**: a próxima mensalidade de quem indicou e a do indicado (a seguinte à primeira paga) saem grátis; no plano anual, um mês (1/12) sai da próxima anuidade. Quem indica no Starter ganha quando assinar um plano pago. Sem limite de indicações por conta; uma recompensa por indicado; não vale a mesma pessoa ou empresa (CPF ou CNPJ, e-mail, domínio próprio de e-mail ou celular) nem pagamento estornado. Ligado para todos desde 02/12/2026 (funcionalidade `referral`); detalhes em `docs/modulos/contratacao-online.md`.

## 7. Riscos e pendências

- **Cadastro público:** existe desde 10/11/2026 (`/cadastro`, no padrão do trial do DocuSign, com um código antes de criar a conta: por SMS até 07/12/2026 e, desde então, só por e-mail, sem pedir o celular); as novas contas entram direto no plano escolhido em Configurações gerais (o Starter, com 365 dias grátis); quem escolheu um plano no site cai depois em Plano e cobrança com ele selecionado. Sem plano do cadastro e sem plano gratuito à venda, o cadastro fica indisponível.
- **Custo do SMS:** a SMS Mais (avisos e códigos; o Firebase saiu em 25/12/2026) cobra por SMS de até 160 caracteres (acima disso só com SMS longo contratado; sem ele, o texto falha; o app remove os acentos por padrão). As cotas de SMS são metade das do WhatsApp porque o SMS custa mais por envio. Código do cadastro, confirmação do celular, recuperação de senha e lembretes de cobrança não contam na cota (custo da plataforma): acompanhe em Superadmin › SMS › Histórico.
- **Sem envelope avulso/pacote extra:** quem estoura o limite precisa mudar de plano. Um pacote extra é uma evolução natural, abaixo do mercado (R$ 2,50 na ZapSign, R$ 2,40 a R$ 6,90 na Clicksign, R$ 0,50 a R$ 1,00 na Assinafy em 23/11/2026).
- **Anual:** saiu de venda em 13/11/2026, mas todas as concorrentes oferecem (15% a 25% de desconto). Para voltar, basta um plano anual ligado ao mensal em Superadmin › Planos (`monthly_plan_id`); o site e o app calculam a economia.
- **Custo do WhatsApp:** a Meta cobra por mensagem de modelo (utilidade e autenticação têm preços diferentes). As cotas acima foram dimensionadas para o custo ficar bem abaixo do preço de cada plano. Revise com o extrato real da Meta após o primeiro mês.
- **Volume alto (Corporate e Enterprise, desde 23/11/2026):** não há plano ilimitado; acima de 300 envelopes, a equipe combina o volume (limite personalizado em Superadmin › Contas e assinatura definida em Cobranças). Monitore contas com volume anormal (Superadmin › Contas › uso).
- **Assinatura ICP-Brasil:** concorrentes cobram à parte (ex.: ZapSign R$ 0,50 por assinatura). O ODSign ainda não oferece. Quando oferecer, cobre como adicional, não como plano.

## Fontes

Pesquisa de 23/11/2026 (páginas oficiais):
- [ZapSign — Preços](https://www.zapsign.com.br/precos) · [llms.txt da ZapSign, preços conferidos por ela em 07/09/2026](https://www.zapsign.com.br/hubfs/llms.txt)
- [Clicksign — Assinatura](https://www.clicksign.com/assinatura) · [Preço](https://www.clicksign.com/preco)
- [D4Sign — Planos e preços](https://d4sign.com.br/planos-e-precos) · [Compra de envios avulsos](https://ajuda.d4sign.com.br/compra-de-envios-avulsos)
- [Autentique — Planos](https://www.autentique.com.br/planos/) · [Central de ajuda: planos (03/09/2026)](https://intercom.help/autentiqueqg/pt-BR/articles/2973249-planos)
- [Assinafy — Planos](https://www.assinafy.com.br/planos)
- [Docusign — Planos e preços do eSignature](https://ecom.docusign.com/pt-BR/plans-and-pricing/esignature)
- Terceiros [T]: [Signatura (30/10/2026)](https://getsignatura.com/resources/e-signature-platforms-in-brazil/) · [Quasa (17/10/2026)](https://quasa.io/pt/media/clicksign-ou-d4sign-usuarios-extras-podem-inverter-o-plano-mais-barato) · [SignDocs (08/2026)](https://www.signdocs.com.br/assinatura-digital-mais-barata-brasil.html) · [SuperSign](https://supersign.com.br/blog/comparativo-supersign-vs-d4sign-zapsign-clicksign/) · [TOTVS Assinatura Eletrônica](https://www.totvs.com/assinatura-eletronica/precos/) (página fechada para leitura automática; valor do resumo da busca)

Pesquisa de 10/11/2026:
- [ZapSign — Planos e diferenças](https://blog.zapsign.com.br/zapsign-planos/) · [Quanto custa uma assinatura digital](https://blog.zapsign.com.br/assinatura-digital-quanto-custa/)
- [D4Sign — Planos e preços](https://d4sign.com.br/en/planos-e-precos)
- [Clicksign — Capterra](https://www.capterra.com/p/209270/Clicksign/pricing/) · [GetApp](https://www.getapp.com/collaboration-software/a/clicksign/)
- [Signatura — Clicksign, ZapSign, D4Sign e Autentique comparados](https://getsignatura.com/resources/e-signature-platforms-in-brazil/)
- [SignDocs — Comparativo de preços 2026](https://www.signdocs.com.br/assinatura-digital-mais-barata-brasil.html)
- [SuperSign — Comparativo 2026](https://supersign.com.br/blog/comparativo-supersign-vs-d4sign-zapsign-clicksign/)
- [DocuSign — Quanto custa assinatura eletrônica](https://www.docusign.com/pt-br/blog/assinatura-eletronica-quanto-custa)
