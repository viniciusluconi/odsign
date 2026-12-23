# Medição e atribuição: de onde vem cada cliente

Objetivo (estratégia de divulgação de 18/11/2026): saber a origem de cada visita, cadastro e pagamento, para que cada
real de mídia seja atribuído a um cliente pagante, sem pixel, sem cookie e sem identificar quem só visita.

## O que é registrado

| Dado | Onde nasce | Onde fica |
|---|---|---|
| UTM (`utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, `utm_content`, `utm_id`) | na URL de chegada | origem do cadastro, da conta e do pedido |
| Clique de anúncio (`gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`) | na URL do anúncio | idem, **só com `marketing.click_ids` ligado** (ligado em 05/12/2026, com a Política de privacidade 2.12): do Google Ads, o `gclid`; dos outros, só o nome da plataforma (`google`, `meta` ou `microsoft`), nunca o código (22/12/2026, `SignupOrigin::click`) |
| `lp`: página de entrada (domínio e caminho, sem a consulta) | `resources/js/site/campaign.ts`, na primeira página; ou o servidor, na entrada direta no app | idem |
| `src`: domínio de referência (google.com, chatgpt.com) | idem | idem |
| `ts`: momento da chegada (UTC) | idem | idem |
| `parceiro`, `indicacao`, `cupom` (regra dos códigos de cupom, em maiúsculas; `indicacao` também liga a conta a quem indicou, `docs/modulos/contratacao-online.md`, Indique e ganhe) | na URL | idem |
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
Origem agrupa por eles.

Quem recebe um documento conhece o produto sem receber oferta: o logotipo e o nome no rodapé dos e-mails levam ao site
com `utm_source=email-assinatura` e `utm_campaign` convite, lembrete, concluido ou aviso (`EnvelopeNotification::siteUrl`);
o "Tecnologia ODSign" da página de assinatura e o "Verificado pelo ODSign · conheça a plataforma" da verificação pública
também. Nunca lista de anúncios com signatários.

Convite a quem assinou sem conta (02/12/2026, `App\Support\SignerInvite`): um bloco "Também precisa colher
assinaturas?" com **Criar conta grátis** na tela depois de assinar, só com o site e o cadastro público ligados e
quando o e-mail não é de um usuário. O cadastro chega com `utm_source=assinatura`, `utm_campaign=convite` e
`utm_medium=pagina-de-assinatura` (relatório Origem). Só na tela, nunca por mensagem.

## Envio ao Google Ads (volta em 05/12/2026, só o Google)

As integrações Google Ads, Meta e Microsoft Ads saíram em 01/12/2026; em 05/12/2026 o dono pediu a volta **só do Google
Ads**, pela importação de cliques no servidor, sem tag, pixel nem cookie no site (a Meta e a Microsoft seguem fora).
Ligada desde 05/12/2026, com a Política de privacidade 2.12 no ar (`docs/legal/privacidade-2.12.md`), só para os marcos
`cadastro` e `pagamento_1`. A campanha do ODSign mede os dois pela meta personalizada **ODSign - Cadastro e pagamento**
(07/12/2026).

- `ConversionTracker::record` põe uma linha em `marketing_conversions` (destino `google`) quando a integração
  `google_ads` está ligada, o marco tem um nome configurado e a conta tem o `gclid` na origem, até 90 dias depois do
  clique (`ConversionDestinations`). Marcos: `cadastro`, `ativacao`, `teste_iniciado`, `checkout_iniciado`,
  `pagamento_1` e `renovacao`.
- `GET /conversoes/google.csv` (`ConversionFeedController`, `ConversionFeeds`): o arquivo da importação programada do
  Google Ads, com Basic (usuário `odsign` e a senha gerada ao salvar a integração, que aparece inteira para ser copiada
  no Google); sem a integração ligada ou sem a senha certa, 401. Só o gclid, o nome da conversão, a hora (Brasília), o
  valor e a moeda; cada linha que sai fica `exported`. Para conferir sem marcar: Cobranças › Origem dos clientes ›
  Arquivo (`superadmin.origin.feed`). `GET /conversoes/google-{marco}.csv` (ex.: `google-cadastro.csv`,
  `google-pagamento_1.csv`) traz só aquele marco: a Central de dados liga cada conexão a uma única ação e ignora a
  coluna do nome, então é uma conexão por ação. A Central recusa arquivo sem linha de dados (ao criar a conexão e ao importar): sem conversões, o arquivo leva
  a linha de marcação `ODSIGN_SEM_DADOS` (`ConversionFeeds::PLACEHOLDER`), que o Google recusa como gclid inválido
  (uma linha com erro no histórico da conexão nos dias sem conversão; nada é contado). A origem HTTPS não tem filtro.
- Oposição: Meu perfil › **Medição de anúncios** (só aparece com o Google Ads ligado ou para quem já se
  opôs; `users.ad_tracking_opt_out_at`, registro `ad_tracking_changed`). Com a oposição de qualquer pessoa da conta, a
  linha nasce `skipped`, e as que já existiam, esperando ou já lidas pelo Google, também deixam de entrar no arquivo
  (22/12/2026). Quem volta atrás não reenvia o que ficou para trás. Se quem se opôs é excluído, a conta perde o clique
  guardado, e a oposição continua valendo.
- Passo a passo para ligar (publicar a 2.12, criar as ações no Google Ads, ligar os identificadores de clique e a
  integração, programar a importação e as metas da campanha): fim de `docs/legal/privacidade-2.12.md`.

## Pendente (decisão ou credencial)

- Trocar o lance da campanha para Maximizar conversões, com 15 a 30 cadastros medidos em 30 dias
  (`docs/relatorios/2026-11-google-ads.md`).
