# Site e central de ajuda (fora deste repositório, desde 18/11/2026)

O site público (`odsign.com.br`, com a referência interativa da API em `odsign.com.br/ajuda/api`) fica na hospedagem da
Hostinger, com código próprio. A central de ajuda é, desde 11/12/2026, a central "odsign" do Libredesk deste servidor, em
`ajuda.odsign.com.br`, **desligada por decisão do dono de 22/12/2026** (`docs/integracoes/atendimento.md` › Desligar e religar; o passo no servidor ainda está em `docs/pendencias.md`). Este app não tem páginas, views, CSS, JavaScript, artigos nem rotas deles: só entrega o que o site
precisa pela API pública e aponta para os dois nos links.

## Central de ajuda

- **Artigos**: editados no painel do Libredesk (`atende.orvya.net`, Central de ajuda › ODSign; 11 coleções e 93 artigos na
  importação, vindos dos arquivos Markdown da antiga central do site). Desde 11/12/2026, com a IA ligada (`ai_enabled`): são a
  base do assistente do chat (`docs/integracoes/atendimento.md`), que só busca nos artigos desta central. Artigo novo nasce
  com a IA desligada no Libredesk: ligue para o assistente usá-lo. As capturas de tela continuam no site, em `odsign.com.br/media/docs/`: não apague essa pasta.
- **Endereços**: `/pt-BR/articles/{slug}` e `/pt-BR/collections/{slug}`, com os slugs da central antiga. No app, só por
  `App\Services\Help\HelpCenter`. O Libredesk gera o slug pelo título ao criar um artigo pela API ou pelo painel: artigo novo
  citado pelo app precisa ter o slug conferido (ou acertado no banco do Libredesk, `help_articles.slug`).
- **Endereços antigos**: `odsign.com.br/ajuda/{categoria}/{slug}` redireciona no site para `/hc/odsign/articles/{slug}`, e o
  nginx da central leva esse e os demais endereços `/hc/odsign/...` aos novos (301).
- **Domínio**: o nginx do host termina o TLS e encaminha ao Libredesk (`127.0.0.1:9010`) só as páginas, a busca, os arquivos
  públicos e a API pública da central (`docker/nginx/odsign-ajuda.conf`, instalado em `/etc/nginx/sites-available/20-odsign-ajuda`;
  certificado `odsign-ajuda`, webroot `/var/www/html`). O painel e a API do Libredesk não abrem por esse domínio. O registro
  `ajuda` da zona na Hostinger aponta para a VPS.
- **Buscadores**: `robots.txt` e `sitemap.xml` do próprio Libredesk.
- Chat do atendimento na central (caixa Site e app ODSign do Libredesk, `livechat_inbox_id` da central) e no site; sem
  medição de audiência na central.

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

- `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (os domínios do site e da central, para os links; `DOCS_DOMAIN` vazio com a central
  desligada) e `SITE_API_KEY` (a mesma chave configurada no site). Depois de mudar, `php artisan config:clear` e `optimize`, e reinicie `queue`, `queue-fast` e `scheduler`.
- Planos: `config/plans.php` (comparativo e "Incluído em todos os planos"), com preços e limites de Superadmin › Planos
  (`App\Services\Billing\PlanCatalog`). Prestador: `config/legal.php` (`LEGAL_*`).
- Hospedagem e DNS (zona na Hostinger): o site fica no plano Unlimited da Hostinger (`odsign.com.br`, SSL da Hostinger);
  `www` redireciona (301). `app.`, `verificar.` e `ajuda.` apontam para a VPS (o `secure.` não é mais usado pelo app desde 26/11/2026), e o curinga `*` também aponta para ela. O e-mail do domínio (caixa `noreply@`, usada pelo SMTP do
  app, com os apelidos `contato@` e `suporte@`) é o Business Email incluído nesse plano ("Gerenciar e-mail" no painel do
  site); MX, SPF, DKIM e DMARC ficam como estão.
- Testes: `tests/Feature/PublicSiteApiTest.php` e `MarketingMeasurementTest.php`.
