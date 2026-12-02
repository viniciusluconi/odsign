# Site e central de ajuda (fora deste repositório, desde 18/11/2026)

O site público (`odsign.com.br`) e a central de ajuda (`odsign.com.br/ajuda` desde a mudança do site; o `docs.odsign.com.br` não tem mais DNS, com a referência interativa da API) saíram
deste repositório e da VPS: ficam na hospedagem da Hostinger, com código próprio. Este app não tem mais páginas, views,
CSS, JavaScript, artigos nem rotas do site; ele só entrega o que o site precisa pela API pública e aponta para ele nos
links.

## O que o site consome deste app

| O quê | Onde |
|---|---|
| Dados das páginas: marca, links de contato e suporte, dados legais do prestador, plano gratuito, planos (cartões, comparativo, incluído em todos, ilimitados), eventos de webhook, dados da referência da API e `chat: {enabled: false}` (o chat do site saiu em 01/12/2026; o campo fica para o site esconder o botão) | `GET /api/public/site` (aberto, cache de 60 s), `App\Http\Controllers\Api\PublicSiteController::site` |
| Contrato OpenAPI 3.1 (a referência interativa da central é montada dele) | `GET /api/openapi.json` e `/api/openapi.yaml` (abertos, liberados para qualquer origem), `App\Services\Docs\OpenApiSpec` |
| Fale conosco | `POST /api/public/site/contact` (e-mail aos Superadmin ativos e aviso no sino, com a origem da visita) |
| Medição (somas sem cookie, IP ou pessoa, `SiteMetrics`) | `POST /api/public/site/metrics` (`kind` view ou click), só para páginas dos domínios de `SITE_DOMAIN` e `DOCS_DOMAIN` |

Os pedidos que mudam alguma coisa levam a chave do site no cabeçalho `X-Site-Key` (`SITE_API_KEY`,
`App\Http\Middleware\SiteApiKey`: sem a chave configurada, 503; errada, 401) e repassam quem está no site em
`X-Visitor-Ip` e `X-Visitor-Agent`: os limites do contato usam esses valores,
não o IP do servidor do site.

O comparativo de planos mostra somente as linhas cujos valores diferem entre as ofertas. Os limites de cada oferta continuam disponíveis em `plans.offers`. Nas rotas protegidas, inclusive em erros de validação, as respostas usam `Cache-Control: no-store, private`. A medição descarta entradas inválidas e responde com 204.

## O que este app lê do site

- **Artigos da central**: desde 02/12/2026 o app volta a ler o `artigos.json` da central (`HelpCenter`, 1 h de cache e
  cópia em storage) para o chat de ajuda do app web: busca, categorias e artigo dentro da janela e as ferramentas do
  assistente (`docs/modulos/chat-de-ajuda.md`). Sem o arquivo, o chat mostra só o link da central.
- **Links**: termos e privacidade do cadastro (`SiteLinks`), Fale conosco da privacidade (`LegalInfo`), site nos e-mails,
  na assinatura e na verificação, central nos links do app, das jornadas e do OAuth (`HelpCenter::url`).

## Botão do WhatsApp (02/12/2026)

O site e a central de ajuda têm um botão flutuante do WhatsApp no canto inferior direito (pedido do dono): o logotipo
oficial em branco sobre o verde do WhatsApp (#25D366), 60 px (56 no celular), com "Fale com a gente" ao passar o mouse.
Abre `wa.me/554531890029` — **(45) 3189-0029** — com a mensagem "Olá! Vim pelo site do ODSign e quero saber mais.".
Fica no componente `resources/views/components/site/whatsapp.blade.php` do site (fora deste repositório), incluído nos
layouts `layout` e `docs-layout`; para trocar o número, edite `$number` lá e limpe `storage/framework/views`.

## Configuração

- `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (os domínios do site e da central, para os links e para reconhecer as visitas; na
  produção, desde 02/12/2026, `DOCS_DOMAIN=odsign.com.br/ajuda`, com o caminho, porque a central passou para o site e o
  `docs.` ficou sem DNS: os links do app iam para um endereço que não abria) e
  `SITE_API_KEY` (a mesma chave configurada no site). Depois de mudar, `php artisan config:clear` e `optimize`, e
  reinicie `queue` e `scheduler`.
- Planos: `config/plans.php` (comparativo e "Incluído em todos os planos"), com preços e limites de Superadmin › Planos
  (`App\Services\Billing\PlanCatalog`). Prestador: `config/legal.php` (`LEGAL_*`).
- Hospedagem e DNS (zona na Hostinger): o site e a central são dois sites do plano Unlimited da Hostinger
  (`odsign.com.br` e `docs.odsign.com.br`, SSL da Hostinger); `www` redireciona (301). `app.` tem registro A próprio
  para a VPS (o `secure.` não é mais usado pelo app desde 26/11/2026), e o curinga `*` também aponta para ela. O e-mail do domínio (caixa `noreply@`, usada pelo SMTP do
  app, com os apelidos `contato@` e `suporte@`) é o Business Email incluído nesse plano ("Gerenciar e-mail" no painel do
  site); MX, SPF, DKIM e DMARC ficam como estão.
- Testes: `tests/Feature/PublicSiteApiTest.php` e `MarketingMeasurementTest.php`.
