# Site e central de ajuda (fora deste repositório, desde 18/11/2026)

O site público (`odsign.com.br`, com a referência interativa da API em `odsign.com.br/ajuda/api`) e a central de ajuda
(`ajuda.odsign.com.br`) ficam na mesma hospedagem da Hostinger, cada um com o próprio código. Este app não tem páginas, views, CSS,
JavaScript, artigos nem rotas deles: só entrega o que o site precisa pela API pública e monta os links. O site publica a página de planos
com o Pague pelo uso e a faixa dele na inicial (`docs/modulos/pague-pelo-uso.md`, Site e textos).

## Central de ajuda

**A que vale é a da Hostinger, e ela acompanha o app:** mudou uma regra, uma tela ou um texto que ela explica, o artigo muda na mesma
entrega (decisão do dono de 23/12/2026). A central "odsign" do Libredesk não existe mais; do Libredesk fica só o chat
(`docs/integracoes/atendimento.md`).

- **Páginas prontas, sem painel nem banco:** cada artigo é `_p/articles/{slug}.html` e a versão em texto `{slug}.md`; as coleções ficam em
  `_p/collections/`, a inicial em `_p/home.html` e a busca em `_app/` (PHP, sobre `_app/index.json`). São 11 coleções e 99 artigos (26/12/2026).
- **Artigo que muda:** o corpo (`#hc-prose`), o `.md`, o texto dele em `_app/index.json` (o título e o corpo, em minúsculas, sem acento nem
  pontuação) e a data, no HTML (três lugares) e em `_p/sitemap.xml`.
- **Artigo novo:** tudo isso, a lista da coleção e o menu lateral, que se repete em **todas** as páginas.
- **Endereços:** `/pt-BR/articles/{slug}` e `/pt-BR/collections/{slug}`; os antigos (`/hc/odsign/...` e `odsign.com.br/ajuda/...`)
  redirecionam. O slug não muda: o site e o app apontam para ele (`App\Services\Help\HelpCenter`). As capturas de tela ficam no site, em
  `odsign.com.br/media/docs/`: não apague essa pasta. Tela que mudou: captura nova com outro nome (o
  hash no fim do nome), feita com dados fictícios e com os planos e recursos da produção, para não mostrar o que não se vende.
- **Publicar:** gerar numa cópia, conferir os links, a busca e 390 px, guardar a versão atual fora da pasta pública, enviar e limpar o
  cache do domínio.
- **Links no app:** seguem desligados desde 22/12/2026 (`DOCS_DOMAIN` vazio), e a ajuda dentro do app é o Fale conosco. Ligar é decisão do
  dono.

### Links curtos ligados para todos (26/12/2026)

A página Links curtos ([`modulos/links-curtos.md`](modulos/links-curtos.md)) está ligada para todos desde 26/12/2026:

- **Site:** os limites entraram sozinhos nos cartões, no comparativo e no Incluído em todos os planos. Os dois preços vêm em `plans.usage`
  (`link_price` e `custom_link_price`) e aparecem sozinhos na página de planos, no destaque e na coluna do Pague pelo uso (26/12/2026).
- **Central:** o artigo **Links curtos** está publicado desde 26/12/2026, com os ajustes em outros 14 (planos, limites, fatura, menu e segurança).
  O encurtador grátis do site entra nele quando for ligado. Os dois artigos com o preço do final personalizado dizem o de dezembro de 2026 e o de
  janeiro de 2027: depois da virada, tirar o de dezembro (`links-curtos` e `pague-pelo-uso`).

Os artigos que mostram o link de assinatura falam dos dois endereços, `ods.li/s/…` e o do app, e dizem que o `ods.li` é do ODSign (26/12/2026):
valem com o interruptor dos links do app ligado ou desligado.

### Encurtador grátis do site (26/12/2026)

Quem visita o site cria até 3 links curtos sem conta ([regras](modulos/links-curtos.md), Links grátis no site). O campo fica na capa da página inicial
e em `/encurtador-de-links`, com os itens no menu, no rodapé e no sitemap. Tudo depende de `free_links` na resposta de `GET /api/public/site`: nulo,
some o campo, os itens, a linha do cookie `odsign_links` nas Preferências e na Política de privacidade, e a página responde 404. A janela do limite
e os preços leem `plans.usage` e `plans.offers`, sem nenhum valor escrito no site. Sem JavaScript, o formulário abre a página com a resposta.

## O que o site consome deste app

| O quê | Onde |
|---|---|
| Dados das páginas: marca, links de contato e suporte, dados legais do prestador, plano gratuito, planos (cartões, comparativo, incluído em todos, ilimitados e, quando à venda para todos, o Pague pelo uso em `plans.usage`; `docs/modulos/pague-pelo-uso.md`), eventos de webhook e dados da referência da API | `GET /api/public/site` (aberto, cache de 60 s), `App\Http\Controllers\Api\PublicSiteController::site` |
| Contrato OpenAPI 3.1 (a referência interativa do site é montada dele) | `GET /api/openapi.json` e `/api/openapi.yaml` (abertos, liberados para qualquer origem), `App\Services\Docs\OpenApiSpec` |
| Fale conosco | `POST /api/public/site/contact` (e-mail aos Superadmin ativos e aviso no sino, com a origem da visita) |
| Links curtos grátis, sem conta (`url` e `browser`, o código do cookie `odsign_links`): 201 com `link` e `left`; 429 com `over` no limite de 3; 422 com o motivo; 503 desligado | `POST /api/public/site/links` (`App\Services\Links\FreeLinks`) |
| Medição (somas sem cookie, IP ou pessoa, `SiteMetrics`) | `POST /api/public/site/metrics` (`kind` view ou click), só para páginas dos domínios de `SITE_DOMAIN` e `DOCS_DOMAIN` |

Os pedidos que mudam alguma coisa levam a chave do site no cabeçalho `X-Site-Key` (`SITE_API_KEY`,
`App\Http\Middleware\SiteApiKey`: sem a chave configurada, 503; errada, 401) e repassam quem está no site em
`X-Visitor-Ip` e `X-Visitor-Agent`: os limites do contato e dos links grátis usam esses valores, não o IP do servidor do site. O
`X-Visitor-Ip` é sempre o endereço da conexão com o site.

O comparativo de planos mostra somente as linhas cujos valores diferem entre as ofertas. Os limites de cada oferta continuam disponíveis em `plans.offers`. Nas rotas protegidas, inclusive em erros de validação, as respostas usam `Cache-Control: no-store, private`. A medição descarta entradas inválidas e responde com 204.

## O que este app lê do site

- **Links**: termos e privacidade do cadastro (`SiteLinks`), Fale conosco da privacidade (`LegalInfo`), site nos e-mails,
  na assinatura e na verificação, central nos links do app e do OAuth (`HelpCenter::url`).

## Configuração

- `.env`: `SITE_DOMAIN`, `DOCS_DOMAIN` (os domínios do site e da central, para os links; com `DOCS_DOMAIN` vazio, o app
  não aponta para a central) e `SITE_API_KEY` (a mesma chave configurada no site). Depois de mudar, `php artisan config:clear` e `optimize`, e reinicie `queue`, `queue-fast` e `scheduler`.
- Planos: `config/plans.php` (comparativo e "Incluído em todos os planos"), com preços e limites de Superadmin › Planos
  (`App\Services\Billing\PlanCatalog`). Prestador: `config/legal.php` (`LEGAL_*`).
- Hospedagem e DNS (zona na Hostinger): o site fica no plano Unlimited da Hostinger (`odsign.com.br`, SSL da Hostinger);
  `www` redireciona (301). `ajuda.` fica na mesma hospedagem; `app.` e `verificar.` apontam para a VPS (o `secure.` não é mais usado pelo app desde 26/11/2026), e o curinga `*` também aponta para ela. O e-mail do domínio (caixa `noreply@`, usada pelo SMTP do
  app, com os apelidos `contato@` e `suporte@`) é o Business Email incluído nesse plano ("Gerenciar e-mail" no painel do
  site); MX, SPF, DKIM e DMARC ficam como estão.
- Testes: `tests/Feature/PublicSiteApiTest.php`, `FreeSiteLinksTest.php` e `MarketingMeasurementTest.php`.
