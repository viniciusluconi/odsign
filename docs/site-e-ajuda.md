# Site público e central de ajuda (11/11/2026)

- **Site:** https://odsign.com.br (www redireciona) · **Central de ajuda:** https://docs.odsign.com.br · **App:** https://app.odsign.com.br (inalterado)
- Mesmo app Laravel, sem duplicar lógica comercial: preços, limites e funcionalidades vêm de **Superadmin › Planos**.

## Arquitetura

| Parte | Onde |
|---|---|
| Rotas por domínio (registradas antes das do app, com "pega-tudo" no fim de cada grupo) | `bootstrap/app.php` (`withRouting(using:)`), `routes/site.php`, `routes/docs.php` |
| Grupo de middleware `site` (sem sessão, cookies, CSRF ou tenant; cabeçalhos de segurança/cache) | `App\Http\Middleware\SiteHeaders` |
| Páginas do site | `App\Http\Controllers\Site\PageController`, views em `resources/views/site`, componentes em `resources/views/components/site` |
| Conteúdo de recursos, soluções e perguntas frequentes | `resources/site/content.php` (só funcionalidades reais; sem preços) |
| Catálogo de planos (site, app e API) | `App\Services\Site\PlanCatalog` → `/planos`, Configurações › Plano e cobrança, `GET /api/public/plans` |
| Central de ajuda | `App\Http\Controllers\Docs\DocsController` + `App\Services\Docs\DocsRepository`; artigos em `resources/docs` (formato em `resources/docs/README.md`) |
| Referência interativa da API (`docs.odsign.com.br/api`) e contrato OpenAPI (`/api/openapi.json`, `/api/openapi.yaml`, liberados para qualquer origem) | `App\Services\Docs\OpenApiSpec` (contrato, montado das constantes do código; `php artisan api:spec` grava `docs/openapi.yaml`), `App\Services\Docs\ApiReference` (seções, tabelas e exemplos em cURL/PHP/Node.js/Python), view `resources/views/docs/api.blade.php` e o console `resources/js/site/apiConsole.ts` (módulo à parte, chama a API pelo navegador com o token digitado; CORS em `config/cors.php`). Nos artigos, `[texto](api:)` ou `api:#operationId` |
| Documentos legais (`/termos-de-uso`, `/privacidade`, `/tratamento-de-dados`; `/termos` e `/suboperadores` redirecionam) | views em `resources/views/site/legal`, layout `components/site/legal.blade.php` (navegação, "Nesta página", versão); prestador, CNPJ e encarregado de `App\Support\LegalInfo` (`config('site.legal')`, `.env` `LEGAL_*`; sem razão social e CNPJ, os do certificado do selo ativo), também no rodapé do site. Versão e vigência em `LegalInfo::VERSION`/`EFFECTIVE` |
| Sitemaps e robots por domínio | `App\Http\Controllers\Site\SeoController` (o `public/robots.txt` estático foi removido para não sobrepor) |
| CSS/JS próprios, mesmos tokens do app | `resources/css/site.css` (+ `theme.css` compartilhado com `app.css`), `resources/js/site.ts` (sem Vue; a exceção é a ilha do chat, `resources/js/site/chat.ts`, baixada no primeiro clique no botão, com os componentes do app e a lista `@source` dela no `site.css`) |
| Ícones (Material Symbols Rounded, peso 500, em SVG para Blade) | `resources/site/icons.php`, gerado por `node scripts/icons/build.mjs` a partir de `scripts/icons/map.json` (o mesmo mapa do app) |
| Marca | `App\Support\SiteKit`: nome (`config('app.name')`, vindo de Superadmin › Configurações gerais), logotipo e favicon enviados no Superadmin |
| Capturas reais do app (dados de demonstração) | `public/media/docs/*.webp`, `public/media/site/*.webp`, geradas por `scripts/docs-screenshots` |
| Imagens de compartilhamento | geral em `public/media/site/og.png` e uma por página em `public/media/site/og/<caminho com ->.png` (a central usa `central-de-ajuda.png`), escolhidas pelo `<x-site.head>`, com `og:image:alt`; geradas por `scripts/site-og` (lista em `pages.php`) |
| Dados estruturados (JSON-LD) | `App\Support\SiteSchema` (Organization com o PNG de 512 px e os perfis de `config('site.profiles')`, sem razão social nem endereço; BreadcrumbList; FAQPage; Article dos guias e TechArticle dos artigos, com datas e imagem) e os componentes `x-site.breadcrumbs` e `x-site.faq`, que já trazem o deles |
| Páginas novas em rascunho (soluções reescritas e de contabilidade, modelos, guias, comparativos, parceiros) | `App\Support\SiteDrafts` (publicar em Superadmin › Configurações gerais › Páginas novas do site; antes, 404 e fora do sitemap, e com o link de prévia `?previa=` o aviso de rascunho e o `noindex`) e `App\Services\Site\SiteContent` (textos em `resources/site/drafts/*.php` e `resources/guias/*.md`) |
| Domínios e HTTPS | `docker/caddy/Caddyfile` (certificados automáticos do Caddy) |

## Planos e preços (regras)

- **Anual é sempre a seleção inicial**: o HTML sai com `data-cycle="yearly"` e o botão Anual pressionado em todo bloco de
  preços (página inicial, `/planos`, comparativo). `site.ts` só troca quando o visitante clica e sincroniza todos os blocos
  da página; ao voltar pelo histórico, volta para Anual. Sem JavaScript, o cartão mostra o anual e o valor mensal em texto.
- Na tela **Plano e cobrança** do app também começa em Anual; só abre no Mensal quando a pessoa escolheu um plano mensal no site.
- **Economia calculada dos preços reais**: `1 − anual ÷ (mensal × 12)`, arredondada para baixo (`PlanCatalog::offer`), mais
  o valor economizado por ano e "N meses grátis" quando o anual equivale a um número inteiro de mensalidades.
- Um cartão por plano: o anual é ligado ao mensal pelo campo **Mesmo plano no ciclo mensal** (`plans.monthly_plan_id`).
- Campos comerciais (Superadmin › Planos › Site e contratação): exibir no site, contratação online, ordem, selo, para quem é,
  destaques extras, texto do botão. As linhas de limites e de funcionalidades ("Tudo do plano anterior, e mais") são automáticas.
- **Só o que muda de um plano para outro (14/11/2026)**: o cartão mostra os limites (`quotas`: o número em destaque e, numa
  caixa de destaque `.s-unlimited`, o que é ilimitado no plano, hoje usuários e WhatsApp em todos) e "Tudo do plano anterior,
  e mais" sem as funcionalidades de base (`FeatureManager::BASE`: envio, contatos, documento pessoal, selfie e as formas de
  entrar, que não mudam por plano) nem as que valem em todos os planos à venda; o primeiro cartão abre a lista com "Tudo o que
  vem em todos os planos" (link para `/planos#incluido`).
- **Incluído em todos os planos** (`/planos#incluido`, `x-site.included`; no app, `Components/Plans/PlanIncluded.vue`): itens
  de `config/site.php` (`included`) montados por `PlanCatalog::included`. Item com `limit` só aparece quando nenhum plano tem
  aquele limite; com `feature`, quando a funcionalidade vale em todos os planos à venda (rótulo e ajuda do comparativo quando
  não informados); funcionalidade do comparativo que passou a valer em todos e não está na lista entra no primeiro grupo.
- **Destaque dos ilimitados** (`PlanCatalog::unlimited`/`unlimitedPhrase`): o texto do topo de `/planos` e da página inicial,
  as pílulas abaixo dele, o subtítulo de Plano e cobrança e a pergunta "Pago por usuário ou por mensagem de WhatsApp?" saem
  só quando todos os planos à venda são ilimitados naquilo (conferido a cada carregamento, nunca texto fixo).
- Comparativo: linhas e textos de ajuda em `config/site.php` (`comparison`), valores sempre dos planos. Só entra o que muda:
  limite que nenhum plano inclui some (ex.: SMS zerado em todos) e funcionalidade igual em todos fica de fora (vai para
  Incluído em todos os planos); grupo vazio some. Coluna do plano com selo em destaque; no computador o cabeçalho com os
  planos fica preso abaixo do cabeçalho do site, e no celular a tabela rola de lado com a coluna dos recursos fixa. O seletor
  Anual/Mensal do comparativo só aparece quando algum plano tem anual. No app, o mesmo comparativo abre em **Compare os
  planos** (`Components/Plans/PlanCompare.vue`), com o plano atual marcado.

## Contratação

1. Botão do plano no site → `app.odsign.com.br/contratar/{plano}` (`CheckoutController::start`).
2. Sem conta: cadastro (`/cadastro?plano=`), que mostra o plano escolhido; ao terminar, vai para Plano e cobrança com ele
   selecionado. Com conta (login guarda o destino): direto para Plano e cobrança. Só administradores contratam.
3. Configurações › Plano e cobrança (`/configuracoes/plano`): plano atual, uso do mês, cobranças, planos (anual por padrão).
   "Contratar" leva à página de pagamento própria (`/configuracoes/plano/pagamento?plano=`, `Settings/Checkout.vue`):
   resumo do pedido fixo ao lado, CPF/CNPJ se a conta não tiver e cartão, Pix ou boleto, sem sair do app. Detalhes em
   `docs/integracoes/asaas.md` (Contratação online).
4. `BillingService::checkout` cria a assinatura no Asaas como pedido **pendente**; a conta só muda de plano quando a 1ª
   cobrança é paga (webhook ou "marcar como paga"). Pedido em aberto pode ser cancelado; cobrança vencida de pedido não suspende a conta.
5. Sem Asaas configurado, a contratação online fica indisponível (a tela orienta falar com o suporte).

## Origem do cadastro (14/11/2026)

Para medir anúncios e links, o cadastro guarda de onde a pessoa veio, sem cookie:

1. **Campanha (UTM):** quem abre o site ou a central com `utm_source`, `utm_medium`, `utm_campaign`, `utm_content` ou
   `utm_term` no endereço leva esses parâmetros nos links do próprio site e da central e nos de cadastro e contratação do
   app (`resources/js/site/campaign.ts`). Nada fica no navegador: a campanha acaba quando a pessoa abre um endereço sem ela.
2. **Caminho até o cadastro:** o `/cadastro` do site, o `/contratar/{plano}`, o `/cadastro` do app e o desvio do secure.
   sem o estado (`RequireLoginState`) repassam a UTM e o `ref`: o endereço de onde a pessoa chegou, só domínio e caminho
   (de outro site, o navegador manda só o domínio; o próprio app e o login não contam).
3. **Onde fica:** a tela do cadastro guarda a origem na sessão (`App\Support\SignupOrigin`; vale a última campanha, e uma
   entrada só com o `ref` não apaga a campanha anterior), depois em `signups.origin` (desde a etapa do e-mail, também nos
   cadastros não concluídos, que somem em 7 dias) e, com a conta criada, em `accounts.settings.signup.origin`.
4. **Onde ver:** Superadmin › Clientes, quadro Plano e assinatura da conta, linha **Origem do cadastro**
   (ex.: "youtube · video · teste-30s · de www.youtube.com").

Links de anúncios e de redes sociais devem levar UTM, por exemplo
`https://odsign.com.br/?utm_source=youtube&utm_medium=video&utm_campaign=teste-30s`. Valores aceitos: letras, números,
espaço e `. _ - +`, até 100 caracteres (o resto é descartado).

A Política de privacidade descreve isso desde a versão 2.9 (14/11/2026): item **Origem do cadastro** em 3.1, a finalidade
com legítimo interesse na tabela da seção 4 e, em Cookies (8.1), que a campanha passa só pelo endereço dos links. Guardar
outro dado de origem exige atualizar a Política antes.

## Referência de mercado para a página de planos (14/11/2026)

Lidas as páginas de preço de Clicksign, ZapSign, Autentique, DocuSign, Dropbox Sign, PandaDoc, Yousign (hoje Youtrust) e Zoho
Sign (a da D4Sign respondeu 404 e a da signNow só carrega com JavaScript). O que entrou: "Tudo do plano anterior, e mais"
(Clicksign, ZapSign, DocuSign, PandaDoc, Zoho), números de documentos em destaque no cartão (ZapSign), "Each plan includes"
(Yousign), selo de destaque e economia do anual no seletor (DocuSign), ajuda em cada linha do comparativo (ZapSign, PandaDoc e
Dropbox Sign usam dica; aqui o texto fica visível, como na Yousign, porque funciona no toque e no leitor de tela) e perguntas que
respondem objeções de compra (o que é um envelope, o que acontece no limite, quem assina paga?). O que ficou de fora: comparativo
de 70 linhas com tudo "Inclui" (DocuSign), tabela sem grupos (Dropbox Sign), faixas promocionais disputando com os preços e
unidades misturadas (documentos, créditos e assentos).

## Referência usada (DocuSign, mapeada pelo Chrome em 10–11/11/2026)

Verificado nas páginas públicas (sem copiar marca, textos ou imagens):

- **Preços** (`ecom.docusign.com/pt-BR/plans-and-pricing/esignature`): seletor Anual/Mensal com Anual selecionado, faixa
  "Economize até X% com o plano anual", cartão destacado com "MAIS POPULAR" (borda 2,4 px), preço grande com "/mês" e "R$ X
  cobrado anualmente", quarto cartão de contato com vendas, comparativo com cabeçalho fixo (`position: sticky`) e grupos em
  `<details>`, perguntas frequentes em `<details>`. A escolha do visitante ficava salva entre visitas; aqui não (regra do Anual).
- **Site**: barra utilitária superior, menu principal com megamenus de 3 colunas (título + descrição curta; abrem ao passar o mouse, com 120 ms para abrir e 200 ms para fechar, e no clique pelo teclado e no toque), CTAs à direita
  (falar com vendas, comprar, teste grátis), rodapé em colunas, link "Pular para o conteúdo", `canonical`, `hreflang`, Open
  Graph e JSON-LD (Organization, WebSite, WebPage). Tipografia: H1 80 px peso 300, H2 40 px, botões 14–16 px peso 600, raio 8 px.
- **Página de produto**: subnavegação da página, hero em duas colunas, blocos alternados texto/imagem, recursos relacionados e
  perguntas frequentes no fim.
- **Central de ajuda** (`support.docusign.com`): busca central com pesquisas frequentes, cartões de categoria, artigos mais
  acessados em 3 colunas; artigo em 3 colunas (conteúdo hierárquico com recolher/expandir, texto com notas e capturas recortadas,
  "Nesta página"), data de atualização, tempo de leitura, marcadores e "Esta página foi útil?".

Inferências (não verificáveis só pelo navegador): uso de design tokens internos e CDN de imagens; o comportamento mobile não
pôde ser medido (a janela do navegador não redimensionou).

Diferenças propositais: paleta e tipografia do ODSign (a mesma fonte do app, DM Sans, servida pelo próprio build desde
18/11/2026; antes, Museo Sans, Mona Sans, Inter e Outfit e, até 13/11/2026, Museo Sans; só as cores oficiais), botões de periodicidade com `aria-pressed` (o de referência não informava o
estado), comparativo em `<table>` semântica. Cookies: só os necessários, com aviso e Preferências de cookies (`App\Support\SiteCookies`).

## SEO (18/11/2026)

- **Fora dos buscadores:** o app e o secure. respondem com `X-Robots-Tag: noindex, nofollow` (`AppHeaders`), menos
  `/cadastro`, `/login`, `/entrar` e `/verificar` sem código; `/verificar/{hash}` mostra o assunto e quem assinou e nunca é
  indexado (o robots do app deixa o robô abrir para ver o `noindex`). O secure. tem robots próprio
  (`SeoController::secureRobots`: só o login e o cadastro), antes do pega-tudo.
- **Um endereço por página:** no site e na central, a barra final volta com 301 ao endereço sem ela, com a consulta
  (`RedirectTrailingSlash`, no grupo `site`).
- **Sitemap do site:** com `lastmod` (a última mudança da view e, nas páginas de conteúdo, do `content.php`) e o
  `/tratamento-de-dados`; páginas novas só depois de publicadas (`SiteContent::publishedUrls`).
- **Páginas novas (rascunho):** `/solucoes/contabilidade` e as cinco soluções reescritas (600 a 900 palavras: desafios,
  documentos, como funciona, forma de autenticação recomendada, perguntas frequentes e a chamada para o Starter), `/modelos` e
  `/modelos/{slug}` (prévia do texto, `.docx` de `App\Support\DocxWriter` em `/modelos/{slug}/baixar`, "Enviar para
  assinatura" para o cadastro com a página do modelo no `ref` da origem e o aviso de modelo de referência), `/guias` e
  `/guias/{slug}` (Markdown pelas regras da central, `DocsRepository::render`, com Article e datas) e `/comparar/{slug}`
  (só dados públicos com data e fonte; a página mostra a data da conferência e as fontes). Na prévia, os links entre
  rascunhos levam o `?previa=` (`SiteDrafts::keep`). Publicadas em 18/11/2026 a pedido do dono; página nova segue
  nascendo em rascunho.
- **Ligações internas:** o artigo da central mostra **Para o seu ramo** com as soluções publicadas que o citam (`help`) e,
  com os modelos publicados, os do mesmo ramo (`DocsController::siteLinks`); a solução reescrita aponta os modelos e guias
  dela; o guia, a solução e os modelos do assunto.
- **Verificação nos buscadores:** por DNS (Search Console e Bing Webmaster Tools), ação do dono; sem meta tag no site.
- Testes: `tests/Feature/SiteSeoTest.php`.

## Manutenção

- **Artigo novo ou alterado:** só o `.md` em `resources/docs/<categoria>/` (veja o README de lá). O teste
  `tests/Feature/SiteTest.php::test_every_help_article_renders_with_resolved_links` acusa link interno quebrado.
- **Capturas novas:** `scripts/docs-screenshots/run.sh [nomes...]` (instância de demonstração isolada; nunca a produção).
- **Textos do site:** `resources/site/content.php` e as views em `resources/views/site`; os rascunhos em
  `resources/site/drafts` e `resources/guias` (guia novo = um `.md` com `title`, `description`, `published`, `updated`,
  `solution` e `models` no topo). Mudou título ou resumo de recurso ou solução: regere as imagens de compartilhamento
  (`scripts/site-og/README.md`).
- **API mudou (rota, campo, estado, evento):** atualize `App\Services\Docs\OpenApiSpec` e rode `php artisan api:spec`;
  `tests/Feature/ApiReferenceTest.php` acusa rota sem contrato, enumeração diferente das constantes e `docs/openapi.yaml`
  desatualizado. Os guias ficam em `resources/docs/integracoes`.
- **Documento legal alterado:** mude o texto em `resources/views/site/legal` e a versão/vigência em
  `App\Support\LegalInfo` (mudança relevante: aviso de 30 dias aos administradores, como dizem os Termos). Nunca
  publique view que use rota nova antes do `route:cache` (a página quebra em produção até o cache ser refeito).
- **Depois de publicar:** `php artisan optimize` (e conferir as rotas do site no cache), `npm run build`.
- Verificações: `php -d memory_limit=1G vendor/bin/phpunit tests/Feature/SiteTest.php tests/Feature/CheckoutTest.php`.

## Site e central de ajuda (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Site público (`odsign.com.br`) e central de ajuda (`docs.odsign.com.br`): mesmo app, rotas por domínio (`routes/site.php`, `routes/docs.php`, registradas antes das do app), Blade + `site.css`/`site.ts` (sem Vue, menos a ilha do chat carregada no clique; sem sessão; megamenus do cabeçalho abrem ao passar o mouse e, no teclado e no toque, no clique). Preços só de Superadmin › Planos via `App\Services\Site\PlanCatalog` (nunca tabela no site); **anual sempre é a seleção inicial** e a economia é calculada dos preços. Cartões e comparativo (site e Plano e cobrança) mostram só o que muda de um plano para outro: o que vale em todos vai para **Incluído em todos os planos** (`config/site.php` `included`, `PlanCatalog::included`), e o destaque "Usuários e WhatsApp ilimitados" (caixa em cada cartão, topo da página, pergunta frequente) sai sozinho enquanto valer para todos os planos à venda (`PlanCatalog::unlimited`), nunca texto fixo. Artigos em `resources/docs/<categoria>/<slug>.md` (formato no README de lá; só funcionalidades reais). Contratação: `/contratar/{plano}` → Configurações › Plano e cobrança → `BillingService::checkout` (pedido pendente, plano muda ao pagar). Origem do cadastro (14/11/2026): a UTM da página de entrada segue nos links do site, da central e de cadastro e contratação (`resources/js/site/campaign.ts`, só pela URL, nunca cookie nem armazenamento) e, pelo `/cadastro` do site, o `/contratar/{plano}`, o `/cadastro` do app e o desvio do `RequireLoginState`, chega à tela do cadastro com o `ref` (endereço de chegada); `App\Support\SignupOrigin` limpa e guarda em `signups.origin` e `accounts.settings.signup.origin` (Superadmin › Clientes, detalhe da conta); a Política de privacidade cita a origem desde a versão 2.9 (item 3.1 `#origem-do-cadastro`, finalidade com legítimo interesse e, em 8.1, a UTM só pela URL), então dado de origem novo = atualizar a Política. Detalhes: `docs/site-e-ajuda.md`.

## Cookies do site e da central de ajuda

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Cookies do site e da central de ajuda: lista única em `config('site.cookies')` (`App\Support\SiteCookies`; o teste confere que todo cookie criado pelo código está nela), de onde saem o aviso (primeira visita: janela modal branca centralizada, com sombra e o logotipo em cor, sobre a página levemente escurecida; Esc vale como **Entendi** enquanto só houver necessários), as **Preferências de cookies** (`<dialog>`, também no rodapé dos dois layouts) e a tabela da seção 8 da Política de privacidade. Hoje só necessários (`odsign_atendimento` e `odsign_cookies`, a escolha, 6 meses, no domínio principal, mais o armazenamento do chat no navegador, `odsign_chat` e `odsign_chat_aberto`, com `scope` `local` e `session`; versão 2): o aviso informa (**Entendi**), sem pedir consentimento (LGPD, art. 7º, V e IX; guia de cookies da ANPD). Categoria opcional nova (medição, marketing) entra na lista e o aviso passa a ter **Aceitar todos** e **Rejeitar opcionais** lado a lado, nada marcado; o script dela só roda com `window.odsignCookies.allowed('categoria')` ou o evento `odsign:cookies`; antes, guardar a prova do consentimento no servidor e subir `version` (o aviso volta). Componente `components/site/cookies.blade.php`, script `resources/js/site/cookies.ts`.
