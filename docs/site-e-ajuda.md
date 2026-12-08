# Site e central de ajuda (fora deste repositório, desde 18/11/2026)

O site público (`odsign.com.br`) fica na hospedagem da Hostinger, com código próprio. A central de ajuda é, desde 08/12/2026, o
portal do Chatwoot em `ajuda.odsign.com.br`; no site ficou só a referência interativa da API (`odsign.com.br/ajuda/api`), que o
Chatwoot não reproduz. Este app não tem páginas, views, CSS, JavaScript, artigos nem rotas deles: só entrega o que o site
precisa pela API pública e aponta para os dois nos links.

## Central de ajuda

- **Artigos**: editados no painel do Chatwoot (portal `odsign`, 11 categorias e 93 artigos na mudança). As capturas de tela
  continuam no site, em `odsign.com.br/media/docs/`: não apague essa pasta.
- **Endereços**: `/hc/odsign/articles/{slug}` e `/hc/odsign/pt_BR/categories/{slug}`, com os slugs da central antiga. No app, só
  por `App\Services\Help\HelpCenter`.
- **Endereços antigos**: `odsign.com.br/ajuda/{categoria}/{slug}` redireciona com 301 (`routes/docs.php` e
  `resources/docs/artigos.php` do site). Artigo novo só entra em `artigos.php` para ser citado pelo site; artigo que mudar de
  slug no Chatwoot precisa ser acertado lá e nos links do app.
- **Domínio**: o nginx deste servidor termina o TLS e encaminha só as páginas públicas do portal
  (`docker/nginx/odsign-ajuda.conf`, instalado em `/etc/nginx/sites-available/20-odsign-ajuda`; certificado `odsign-ajuda`). A
  cópia das páginas abre na hora e é renovada em segundo plano: com o Chatwoot fora do ar, as páginas já vistas seguem abrindo;
  a busca e o chat, não.
- **Buscadores**: `robots.txt` e `sitemap.xml` no próprio domínio, o sitemap enviado ao Search Console. O nginx completa o que o
  Chatwoot não oferece (descrição da página inicial e imagem das prévias).
- **Google Analytics**: pronto e **desligado** até a Política de privacidade 2.15, porque a 2.14 (8.2) promete atualizar o texto
  antes de qualquer cookie de medição (`docs/legal/privacidade-2.15.md`). Só na central (propriedade ODSign do GA4, ligada ao
  Search Console e à conta do Google Ads, sem publicidade personalizada) e só depois do aceite no aviso de cookies. O aviso fica
  em `docker/nginx/odsign-ajuda/central.js`, servido de `/var/www/odsign-ajuda/`. Para ligar, ponha o script de volta no último
  `sub_filter` do conf, como diz o comentário de lá; ao mudar o arquivo, suba o `?v=`. O site e o app seguem sem tag do Google.
- **Limite conhecido**: aberto por `helpdesk.orvyadigital.com.br/hc/odsign`, o mesmo portal não passa pelo nginx daqui, e o
  Analytics configurado no Chatwoot carrega sem o aviso. Corrigir pede um redirecionamento no servidor do Chatwoot.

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

## Botão do WhatsApp (02/12/2026)

O site tem um botão flutuante do WhatsApp no canto inferior direito (pedido do dono): o logotipo
oficial em branco sobre o verde do WhatsApp (#25D366), 60 px (56 no celular), com "Fale com a gente" ao passar o mouse.
Abre `wa.me/554531890029` — **(45) 3189-0029** — com a mensagem "Olá! Vim pelo site do ODSign e quero saber mais.".
Fica no componente `resources/views/components/site/whatsapp.blade.php` do site (fora deste repositório), incluído nos
layouts `layout` e `docs-layout`; para trocar o número, edite `$number` lá e limpe `storage/framework/views`.

## Configuração

- `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (os domínios do site e da central, para os links; na produção,
  `DOCS_DOMAIN=ajuda.odsign.com.br`), `DOCS_PORTAL` (o portal no Chatwoot, `odsign`) e `SITE_API_KEY` (a mesma chave
  configurada no site). Depois de mudar, `php artisan config:clear` e `optimize`, e reinicie `queue` e `scheduler`.
- Planos: `config/plans.php` (comparativo e "Incluído em todos os planos"), com preços e limites de Superadmin › Planos
  (`App\Services\Billing\PlanCatalog`). Prestador: `config/legal.php` (`LEGAL_*`).
- Hospedagem e DNS (zona na Hostinger): o site fica no plano Unlimited da Hostinger (`odsign.com.br`, SSL da Hostinger);
  `www` redireciona (301). `app.`, `verificar.` e `ajuda.` apontam para a VPS (o `secure.` não é mais usado pelo app desde 26/11/2026), e o curinga `*` também aponta para ela. O e-mail do domínio (caixa `noreply@`, usada pelo SMTP do
  app, com os apelidos `contato@` e `suporte@`) é o Business Email incluído nesse plano ("Gerenciar e-mail" no painel do
  site); MX, SPF, DKIM e DMARC ficam como estão.
- Testes: `tests/Feature/PublicSiteApiTest.php` e `MarketingMeasurementTest.php`.
