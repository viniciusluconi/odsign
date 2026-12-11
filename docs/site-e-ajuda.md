# Site e central de ajuda (fora deste repositório, desde 18/11/2026)

O site público (`odsign.com.br`) e a central de ajuda (`odsign.com.br/ajuda`, com a referência interativa da API em
`odsign.com.br/ajuda/api`) ficam na hospedagem da Hostinger, com código próprio. Este app não tem páginas, views, CSS,
JavaScript, artigos nem rotas deles: só entrega o que o site precisa pela API pública e aponta para ele nos links.

## Central de ajuda

- **Endereços**: `odsign.com.br/ajuda/{categoria}/{slug}` (ex.: `integracoes/token-de-api`) e a referência da API em
  `/ajuda/api`. No app, só por `App\Services\Help\HelpCenter::url`; artigo que mudar de endereço no site precisa ser acertado
  nos links do app.
- **Capturas de tela**: no site, em `odsign.com.br/media/docs/`.
- Sem chat com a equipe e sem medição de audiência na central (11/12/2026).

## O que o site consome deste app

| O quê | Onde |
|---|---|
| Dados das páginas: marca, links de contato e suporte, dados legais do prestador, plano gratuito, planos (cartões, comparativo, incluído em todos, ilimitados), eventos de webhook e dados da referência da API | `GET /api/public/site` (aberto, cache de 60 s), `App\Http\Controllers\Api\PublicSiteController::site` |
| Contrato OpenAPI 3.1 (a referência interativa do site é montada dele) | `GET /api/openapi.json` e `/api/openapi.yaml` (abertos, liberados para qualquer origem), `App\Services\Docs\OpenApiSpec` |
| Fale conosco | `POST /api/public/site/contact` (e-mail aos Superadmin ativos e aviso no sino, com a origem da visita) |
| Medição (somas sem cookie, IP ou pessoa, `SiteMetrics`) | `POST /api/public/site/metrics` (`kind` view ou click), só para páginas dos domínios de `SITE_DOMAIN` e `DOCS_DOMAIN` |

Os pedidos que mudam alguma coisa levam a chave do site no cabeçalho `X-Site-Key` (`SITE_API_KEY`,
`App\Http\Middleware\SiteApiKey`: sem a chave configurada, 503; errada, 401) e repassam quem está no site em
`X-Visitor-Ip` e `X-Visitor-Agent`: os limites do contato usam esses valores,
não o IP do servidor do site.

O comparativo de planos mostra somente as linhas cujos valores diferem entre as ofertas. Os limites de cada oferta continuam disponíveis em `plans.offers`. Nas rotas protegidas, inclusive em erros de validação, as respostas usam `Cache-Control: no-store, private`. A medição descarta entradas inválidas e responde com 204.

## O que este app lê do site

- **Links**: termos e privacidade do cadastro (`SiteLinks`), Fale conosco da privacidade (`LegalInfo`), site nos e-mails,
  na assinatura e na verificação, central nos links do app e do OAuth (`HelpCenter::url`).

## Configuração

- `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (os domínios do site e da central, para os links; na produção,
  `DOCS_DOMAIN=odsign.com.br/ajuda`, com o caminho) e `SITE_API_KEY` (a mesma chave configurada no site). Depois de mudar, `php artisan config:clear` e `optimize`, e reinicie `queue` e `scheduler`.
- Planos: `config/plans.php` (comparativo e "Incluído em todos os planos"), com preços e limites de Superadmin › Planos
  (`App\Services\Billing\PlanCatalog`). Prestador: `config/legal.php` (`LEGAL_*`).
- Hospedagem e DNS (zona na Hostinger): o site fica no plano Unlimited da Hostinger (`odsign.com.br`, SSL da Hostinger);
  `www` redireciona (301). `app.` e `verificar.` apontam para a VPS (o `secure.` não é mais usado pelo app desde 26/11/2026), e o curinga `*` também aponta para ela. O e-mail do domínio (caixa `noreply@`, usada pelo SMTP do
  app, com os apelidos `contato@` e `suporte@`) é o Business Email incluído nesse plano ("Gerenciar e-mail" no painel do
  site); MX, SPF, DKIM e DMARC ficam como estão.
- Testes: `tests/Feature/PublicSiteApiTest.php` e `MarketingMeasurementTest.php`.
