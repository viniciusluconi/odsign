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
| Imagem de compartilhamento | `public/media/site/og.png` (`scripts/site-og`) |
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
- Comparativo: linhas e textos de ajuda em `config/site.php` (`comparison`), valores sempre dos planos.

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

Diferenças propositais: paleta e tipografia do ODSign (as mesmas fontes do app, Inter e Outfit, servidas pelo próprio build desde
13/11/2026; antes, Museo Sans; só as cores oficiais), botões de periodicidade com `aria-pressed` (o de referência não informava o
estado), comparativo em `<table>` semântica. Cookies: só os necessários, com aviso e Preferências de cookies (`App\Support\SiteCookies`).

## Manutenção

- **Artigo novo ou alterado:** só o `.md` em `resources/docs/<categoria>/` (veja o README de lá). O teste
  `tests/Feature/SiteTest.php::test_every_help_article_renders_with_resolved_links` acusa link interno quebrado.
- **Capturas novas:** `scripts/docs-screenshots/run.sh [nomes...]` (instância de demonstração isolada; nunca a produção).
- **Textos do site:** `resources/site/content.php` e as views em `resources/views/site`.
- **API mudou (rota, campo, estado, evento):** atualize `App\Services\Docs\OpenApiSpec` e rode `php artisan api:spec`;
  `tests/Feature/ApiReferenceTest.php` acusa rota sem contrato, enumeração diferente das constantes e `docs/openapi.yaml`
  desatualizado. Os guias ficam em `resources/docs/integracoes`.
- **Documento legal alterado:** mude o texto em `resources/views/site/legal` e a versão/vigência em
  `App\Support\LegalInfo` (mudança relevante: aviso de 30 dias aos administradores, como dizem os Termos). Nunca
  publique view que use rota nova antes do `route:cache` (a página quebra em produção até o cache ser refeito).
- **Depois de publicar:** `php artisan optimize` (e conferir as rotas do site no cache), `npm run build`.
- Verificações: `php -d memory_limit=1G vendor/bin/phpunit tests/Feature/SiteTest.php tests/Feature/CheckoutTest.php`.
