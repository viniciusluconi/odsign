# Site e central de ajuda (fora deste repositório, desde 18/11/2026)

O site público (`odsign.com.br`) e a central de ajuda (`docs.odsign.com.br`, com a referência interativa da API) saíram
deste repositório e da VPS: ficam na hospedagem da Hostinger, com código próprio. Este app não tem mais páginas, views,
CSS, JavaScript, artigos nem rotas do site; ele só entrega o que o site precisa pela API pública e aponta para ele nos
links.

## O que o site consome deste app

| O quê | Onde |
|---|---|
| Dados das páginas: marca, links de contato e suporte, dados legais do prestador, plano gratuito, planos (cartões, comparativo, incluído em todos, ilimitados), eventos de webhook, dados da referência da API e se o chat está ligado | `GET /api/public/site` (aberto, cache de 60 s), `App\Http\Controllers\Api\PublicSiteController::site` |
| Contrato OpenAPI 3.1 (a referência interativa da central é montada dele) | `GET /api/openapi.json` e `/api/openapi.yaml` (abertos, liberados para qualquer origem), `App\Services\Docs\OpenApiSpec` |
| Fale conosco | `POST /api/public/site/contact` (e-mail aos Superadmin ativos e aviso no sino, com a origem da visita) |
| Chat do atendimento (canal "site", `SiteSupport`) | `POST /api/public/site/chat/start`, `GET` e `POST /api/public/site/chat`, `/chat/rate`, `/chat/offers`; o token da conversa vai no cabeçalho `X-Chat-Token` (o site guarda num cookie dele) |
| Medição (somas sem cookie, IP ou pessoa, `SiteMetrics`) | `POST /api/public/site/metrics` (`kind` view ou click), só para páginas dos domínios de `SITE_DOMAIN` e `DOCS_DOMAIN` |

Os pedidos que mudam alguma coisa levam a chave do site no cabeçalho `X-Site-Key` (`SITE_API_KEY`,
`App\Http\Middleware\SiteApiKey`: sem a chave configurada, 503; errada, 401) e repassam quem está no site em
`X-Visitor-Ip` e `X-Visitor-Agent`: os limites do chat e do contato e a prova do aceite das ofertas usam esses valores,
não o IP do servidor do site.

O comparativo de planos mostra somente as linhas cujos valores diferem entre as ofertas. Os limites de cada oferta continuam disponíveis em `plans.offers`. Nas rotas protegidas, inclusive em erros de validação, as respostas usam `Cache-Control: no-store, private`. A medição descarta entradas inválidas e responde com 204.

## O que este app lê do site

- **Artigos da central** para o assistente de IA e o painel Ajuda: `https://{DOCS_DOMAIN}/artigos.json`
  (`App\Services\Help\HelpCenter`: lista, busca com a mesma pontuação de antes e o artigo em Markdown; cache de 1 h e
  cópia em `storage/app/help-center/artigos.json` para quando a central não responde). Formato:
  `{"categories":[{slug,title,description,url,articles:[{slug,title,description,url,category}]}],"articles":[{slug,title,description,url,category,category_title,keywords,headings,text,markdown}]}`.
  Os testes usam a cópia em `tests/Fixtures/artigos.json`.
- **Links**: termos e privacidade do cadastro (`SiteLinks`), Fale conosco da privacidade (`LegalInfo`), site nos e-mails,
  na assinatura e na verificação, central nos links do app, das jornadas e do OAuth (`HelpCenter::url`).

## Configuração

- `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (os domínios do site e da central, para os links e para reconhecer as visitas) e
  `SITE_API_KEY` (a mesma chave configurada no site). Depois de mudar, `php artisan config:clear` e `optimize`, e
  reinicie `queue`, `queue-assistant` e `scheduler`.
- Planos: `config/plans.php` (comparativo e "Incluído em todos os planos"), com preços e limites de Superadmin › Planos
  (`App\Services\Billing\PlanCatalog`). Prestador: `config/legal.php` (`LEGAL_*`).
- Hospedagem e DNS (zona na Hostinger): o site e a central são dois sites do plano Unlimited da Hostinger
  (`odsign.com.br` e `docs.odsign.com.br`, SSL da Hostinger); `www` redireciona (301). `app.` tem registro A próprio
  para a VPS (o `secure.` não é mais usado pelo app desde 26/11/2026), e o curinga `*` também aponta para ela. O e-mail do domínio (caixa `noreply@`, usada pelo SMTP do
  app, com os apelidos `contato@` e `suporte@`) é o Business Email incluído nesse plano ("Gerenciar e-mail" no painel do
  site); MX, SPF, DKIM e DMARC ficam como estão.
- Testes: `tests/Feature/PublicSiteApiTest.php`, `SupportSiteChatTest.php`, `SiteChatLeadsTest.php` e
  `MarketingMeasurementTest.php`.
