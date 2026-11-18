# Medição e atribuição: de onde vem cada cliente

Objetivo (estratégia de divulgação de 18/11/2026): saber a origem de cada visita, cadastro e pagamento, para que cada
real de mídia seja atribuído a um cliente pagante, sem pixel, sem cookie e sem identificar quem só visita.

## O que é registrado

| Dado | Onde nasce | Onde fica |
|---|---|---|
| UTM (`utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `utm_id`) | na URL de chegada | origem do cadastro, da conta e do pedido |
| Identificador de clique (`gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`) | na URL do anúncio | idem, **só com `marketing.click_ids` ligado** (desligado até a Política de privacidade 2.11) |
| `lp`: página de entrada (domínio e caminho, sem a consulta) | `resources/js/site/campaign.ts`, na primeira página; ou o servidor, na entrada direta no app | idem |
| `src`: domínio de referência (google.com, chatgpt.com) | idem | idem |
| `ts`: momento da chegada (UTC) | idem | idem |
| `parceiro`, `indicacao`, `cupom` (regra dos códigos de cupom, em maiúsculas) | na URL | idem |
| Visitas, entradas e cliques nos botões de chamada, somados por dia | `CountSiteVisit` e `POST /medicao/clique` | `site_metrics` |
| Marcos do funil por conta (com valor) | `ConversionTracker` | `marketing_events` |

Nada de IP ou navegador junto da origem, da URL de referência com a consulta, de histórico de navegação, de impressão
digital do navegador nem de dado de signatário para marketing. Nenhum cookie nem armazenamento novo no navegador.

## Como a origem viaja

`App\Support\SignupOrigin` é a regra única (limpeza de cada parâmetro, `query`, `fromRequest`, `normalize`, `label`).
O site repassa os parâmetros nos próprios links (`campaign.ts`); o `/cadastro` do site, o `/contratar/{plano}`, o
`/cadastro` do app e o desvio do `RequireLoginState` levam tudo adiante; a tela do cadastro guarda na sessão
(`SignupOrigin::remember`, vale a última campanha) até o `signups.origin`, e a conta nasce com
`accounts.settings.signup.origin`. O `/contratar/{plano}` de quem já tem conta guarda a origem na sessão
(`CheckoutController::ORIGIN`) e o pedido a grava em `subscriptions.origin`. O Fale conosco leva a origem no e-mail à
equipe.

## Somas do site (`site_metrics`)

`App\Services\Marketing\SiteMetrics`: uma linha por dia, tipo (`view`, `entry`, `click`, `signup`) e combinação de host,
caminho, botão, `utm_source`, `utm_medium`, `utm_campaign`, tipo de clique (google, meta, microsoft) e domínio de
referência, com o contador. Robôs, pré-carregamentos, respostas que não são HTML 200 e pedidos que não são GET não
contam. "Entrada" é a página aberta vinda de outro site ou direto (a navegação interna é só "vista"). Os cliques
(`resources/js/site/metrics.ts`, `navigator.sendBeacon`) contam o `data-cta` do elemento ou, sem ele, o destino do link
(`cadastro`, `contratar-<plano>`, `planos`, `contato`); o servidor só aceita do próprio site (cabeçalho `Origin`).

## Marcos do funil (`marketing_events`)

`App\Services\Marketing\ConversionTracker::record` grava uma vez por conta, evento e referência, sempre por `safely`
(nunca interrompe quem chamou). Ficam de fora as contas da operação (com Superadmin), o plano Interno, as cortesias, a
conta da revisão da Apple e o "acessar como".

| Evento | Onde | Referência |
|---|---|---|
| `cadastro` | `SignupService::complete` | `conta` |
| `ativacao` (1º envelope enviado a outra pessoa; correção e envio só para si não contam) | `EnvelopeService::send` | `primeiro` |
| `conclusao_1` | `CompletionService::complete` | `primeiro` |
| `teste_iniciado` | `TrialService::start` | `teste` |
| `checkout_iniciado` (com o valor) | `BillingService::checkout` | `sub:<id>` |
| `pagamento_1` (com o valor) | `BillingService::trackPayment` (webhook e baixa manual) | `primeiro` |
| `renovacao` (cobrança de assinatura depois da primeira; a avulsa não conta) | idem | `pay:<id>` |
| `estorno` | idem | `pay:<id>` |
| `cancelamento` | `PlanCancellation` (cancelar e fim do período pago), `TrialService::end` (teste sem assinatura), `FreePlanService` (fim dos dias grátis) | `sub:<id>`, `teste:<id>`, `gratis` |

## Relatório Origem (Superadmin › Cobranças › Origem dos clientes)

`/superadmin/origem`, módulo Cobranças (`OriginController`, `OriginReport`): o funil por fonte, meio, campanha, página
de entrada, domínio de referência, clique de anúncio ou parceiro, no período (7, 30, 90 ou 365 dias, este mês ou o
passado). Visitas e cadastros iniciados são do período; as contas são as criadas no período (a coorte), com os marcos
até hoje: ativação, 1º concluído, pagamento, receita (pagamentos e renovações menos estornos) e receita mensal de hoje.
O gasto com anúncios é digitado por mês e fonte (Setting `marketing.spend`, o mesmo texto do `utm_source`) e, com o
agrupamento por fonte, dá o custo por conta e por cliente pagante. Exporta CSV (ponto e vírgula, UTF-8 com BOM) e lista
os cadastros não concluídos dos últimos 7 dias, com o e-mail mascarado. A origem também aparece no aviso de nova conta
do sino (`platform.signup`) e no detalhe da conta.

## "Conte sobre você" e divulgação a quem assina

O Início tem, no Primeiros passos do administrador, o passo opcional "Conte sobre você" (`HomeController::about`): o
ramo (contabilidade, advocacia, imobiliária ou corretagem, RH ou outro) e como conheceu (Google, Instagram, indicação de
colega, contador ou parceiro, evento ou outro), em `accounts.settings.about` (`App\Support\AccountProfile`). O relatório
Origem agrupa por eles, e as jornadas do WhatsApp usam o ramo (`segments` em `JourneySteps`, variável `documentos_ramo`),
além da etapa `partner_welcome` para as contas de parceiro (as jornadas seguem desligadas).

Quem recebe um documento conhece o produto sem receber oferta: o logotipo e o nome no rodapé dos e-mails levam ao site
com `utm_source=email-assinatura` e `utm_campaign` convite, lembrete, concluido ou aviso (`EnvelopeNotification::siteUrl`);
o "Tecnologia ODSign" da página de assinatura e o "Verificado pelo ODSign · conheça a plataforma" da verificação pública
também. Nunca oferta por WhatsApp ou SMS a quem só assina, nem lista de anúncios com signatários.

## Envio às plataformas de anúncio (desligado por padrão)

Cada marco novo vira uma linha de saída por destino ligado que o aceita (`marketing_conversions`, uma por marco e
destino: `pending`, `sent`, `exported`, `failed` ou `skipped`), criada pelo `ConversionTracker` (`queue`), sem nunca
interromper o fluxo. As integrações ficam em Superadmin › Integrações › Anúncios e conversões (credenciais cifradas,
lidas na hora, `ConversionDestinations`):

| Destino | Integração | Como sai | Quem vai |
|---|---|---|---|
| Google Ads | `google_ads` | arquivo CSV em `GET /conversoes/google.csv` (Basic, usuário `odsign` e a senha gerada na integração), lido pela importação programada do Google Ads; colunas `Google Click ID, Conversion Name, Conversion Time, Conversion Value, Conversion Currency`, fuso `America/Sao_Paulo` | marcos de quem tem `gclid`, até 90 dias depois do clique, com o nome da conversão configurado |
| Meta | `meta_ads` | Conversions API pela fila (`SendMetaConversion`, 5 tentativas): `event_id` = id da linha, e-mail, celular e conta em SHA-256, `fbc` (`fb.1.<ms da chegada>.<fbclid>`), IP e navegador do cadastro, valor | por padrão, só as contas vindas da Meta (`fbclid` ou `utm_source` facebook, instagram, meta) |
| Microsoft Ads | `microsoft_ads` | arquivo CSV em `GET /conversoes/microsoft.csv` (o mesmo Basic), baixado em Cobranças › Origem dos clientes e enviado em Conversões offline; colunas `Microsoft Click Id, Conversion Name, Conversion Time, Conversion Value, Conversion Currency Code`, fuso `-0300` | marcos de quem tem `msclkid`, até 90 dias depois do clique |

Eventos da Meta: Cadastro → `CompleteRegistration`, 1º envio → `ActivateAccount`, Teste → `StartTrial`, Pedido →
`InitiateCheckout`, 1º pagamento → `Purchase`, Renovação → `Subscribe`. A oposição de qualquer pessoa da conta
(Meu perfil › Comunicações › Medição de anúncios, `users.ad_tracking_opt_out_at`, no log como `ad_tracking_changed`) faz
as linhas nascerem `skipped`.

O Google chama a importação por arquivo de legado: o `gbraid` e o `wbraid` (cliques no iPhone) e o envio direto pedem a
API (`UploadClickConversions`), que exige o token de desenvolvedor do Google Ads. Confira o modelo de arquivo atual de
cada plataforma antes da primeira importação.

## Pendente (decisão ou credencial)

- Política de privacidade 2.11 (rascunho em `docs/legal/privacidade-2.11.md`) antes de ligar `marketing.click_ids` e o
  envio de conversões às plataformas de anúncio.
- Contas próprias do ODSign no Google Ads, na Meta (conta de anúncios e conjunto de dados) e na Microsoft Advertising,
  com as conversões criadas com os mesmos nomes da integração.
- Google Ads pela API (gbraid e wbraid), depois do token de desenvolvedor.
