# Alinhamento para a divulgação (18/11/2026)

Relatório do trabalho pedido no "Prompt de alinhamento — ODSign" de 18/11/2026: segurança, fonte da verdade, separação
do Orvya, medição, conversões (desligadas), funcionalidades da estratégia, SEO com as páginas novas em rascunho e a
limpeza do código.

O trabalho foi feito no ramo **`alinhamento-divulgacao`**, em 31 commits por tema sobre o `main` (`a56aec6`); o primeiro
(`413d2a7`) registra as 185 mudanças que estavam no checkout da produção sem commit, para o ramo partir do que está no
ar. **Publicado em 18/11/2026** a pedido do dono (seção [Publicação](#publicação-18112026)), com uma correção a mais
(`63bd09b`). As páginas novas também foram publicadas, a pedido do dono; a Política 2.11 segue em rascunho, à espera da
revisão dele.

## Resumo

- **Segurança:** troca de e-mail e de celular protegidas (senha, link no e-mail novo, nada no "acessar como"), agentes
  do host isolados do que o app altera, permissões locais do Claude Code fora do git, CI dos portões do app web e
  dependências de desenvolvimento com as correções de segurança disponíveis.
- **Fonte da verdade:** catálogo de planos do seeder igual ao que está à venda, `CLAUDE.md` de 61 KB para 8 KB com o
  índice dos documentos, `AGENTS.md`, README e `docs/pendencias.md` (estado da produção separado das pendências).
- **Orvya:** a única ligação que sobra é a conexão OAuth 2.0 + API v1 + webhooks; o `/orvya` do Caddy espera o dono.
- **Medição:** origem do cadastro pela URL, sem cookie, do clique ao pagamento (UTM completa, identificadores de clique,
  página de entrada, referência e momento), somas do site sem dado pessoal, marcos do funil e o relatório **Origem dos
  clientes**. Envio de conversões ao Google, à Meta e à Microsoft pronto e **desligado**, com a Política 2.11 em rascunho.
- **Funcionalidades:** cupom que não se perde no cadastro novo, "Conte sobre você", programa de parceiros com comissão
  e página em rascunho, links para quem assina conhecer o ODSign (sem oferta) e jornadas preparadas (desligadas).
- **SEO:** app e secure. fora dos buscadores, robots do secure., barra final, sitemap com `lastmod`, dados estruturados
  completos, imagem de compartilhamento por página e as páginas novas em rascunho: contabilidade, cinco soluções
  reescritas, cinco modelos com `.docx`, três guias e cinco comparativos datados.
- **Limpeza:** portão das evidências aposentado, produção real documentada, Mailpit e S3 de teste fora da produção,
  `.env.example` completo, arquivos pesados e a operação do Instagram fora do git, código morto removido e testes novos
  (varredura de contas em todas as rotas).

## O que foi feito, item por item

### Preparar

| Item | Commit |
|---|---|
| Dependências instaladas, portões rodados e o estado da produção registrado no ramo | `413d2a7` |

Portões antes de qualquer mudança: na tabela [Portões](#portões-antes-e-depois).

### Segurança (7.1 a 7.5)

| Item | O que mudou | Commit |
|---|---|---|
| 7.1 | No "acessar como", e-mail e celular não podem ser trocados; trocar o e-mail pede a senha e só vale pelo link enviado ao endereço novo (24 h, uso único), com aviso ao e-mail atual e registro no log; trocar o celular confirmado pede a senha (vale 15 min para o reenvio). `ProfileSecurityTest` | `cc26f78` |
| 7.2 | Instaladores copiam os agentes para `/usr/local/lib/odsign` (root, 0700) e as unidades rodam a cópia; nos containers, `scripts/`, `docker/` e os arquivos do compose ficam só para leitura; os agentes recusam links simbólicos e criam respostas como arquivos novos | `93410a8` |
| 7.3 | `.claude/settings.local.json` fora do git e no `.gitignore` | `a789e18` |
| 7.4 | Fluxo **Web** no GitHub Actions: testes (PHP 8.3 com qpdf, Ghostscript e Tesseract) e Pint num job, vue-tsc e ESLint em outro; o `GoogleLoginTest` fixa https e o `phpunit.xml` perde a suíte `tests/Unit`, que não existia | `e1a382e`, `440a32d` |
| 7.5 | `npm audit fix` sem mudança incompatível (8 moderados e 1 alto); ficam 14 altos do picomatch, sem versão corrigida, só em ferramentas de build e lint; as dependências de produção não têm aviso | `5d2e2c8` |

### Fonte da verdade (7.6 a 7.9)

| Item | O que mudou | Commit |
|---|---|---|
| 7.6 | `PlanCatalogSeeder` descreve o catálogo conferido na produção (Starter, Team, Business e Corporate, só mensais, 16% de desconto) e só cria o que falta; a migration de lançamento deixou de depender do seeder e uma migration nova leva o catálogo de lançamento ao atual nas instalações novas, sem tocar a produção; `TestPlans` para os testes | `9fa21f1` |
| 7.7 | `CLAUDE.md` com as regras de uma linha, as decisões com data e o índice; o detalhe de cada tópico foi para o documento do assunto (`docs/modulos/*`, `docs/design-system.md` etc.) | `3dde836` |
| 7.8 | `AGENTS.md` aponta para o `CLAUDE.md`; README atualizado (Inertia 3, domínios, serviços, portões) | `b04df79` |
| 7.9 | `docs/pendencias.md` em duas partes, com data; o que estava pronto foi para o `CHANGELOG.md` | `d0e2afa` |

### Separação do Orvya (seção 3, menos o 3.1)

| Item | O que mudou | Commit |
|---|---|---|
| 3.3 | Rodapé dos e-mails lê a razão social de `LegalInfo` (antes, uma constante com o texto do rodapé de outro produto); o endereço só com `LEGAL_ADDRESS` | `80236a8` |
| 3.2, 3.4 a 3.6 | Palavra-chave, exemplos, testes, amostra da trilha, roteiros, modelos de e-mail, documentos do iPhone, do login e do WhatsApp sem o Orvya; a regra de independência no `CLAUDE.md` e em `docs/identidade-visual/README.md` | `c12e751` |
| 3.1 | **Pendente**: o bloco `/orvya` do Caddyfile espera o dono confirmar que a página de links está no domínio do Orvya | — |

`git grep -i orvya` mostra só a regra de independência (`CLAUDE.md`, `docs/identidade-visual/README.md`), a conexão
(`docs/integracoes/oauth.md`, `OAuthFixturesTest`, a migration das tabelas OAuth), o `CHANGELOG.md` e o `/orvya` do
Caddyfile (3.1).

### Medição interna (seção 4, itens 1, 5 e 6)

Commit `7ec9db4`. Captura pela URL (`SignupOrigin`, `campaign.ts`) da UTM completa, dos identificadores de clique
(guardados só com o ajuste `marketing.click_ids`, desligado), de parceiro, indicação e cupom, e da página de entrada,
referência e momento; somas diárias do site e da central (`site_metrics`, sem IP, navegador nem pessoa); marcos do funil
por conta (`marketing_events`, `ConversionTracker::safely`); relatório **Origem dos clientes** em Superadmin › Cobranças,
com o funil por campanha, ramo e parceiro e o CSV. Detalhes em `docs/modulos/medicao-e-atribuicao.md`. O teste de ponta a
ponta (`odsign.com.br/?gclid=TESTE&utm_source=google` → Experimente grátis → conta com `gclid`, `utm_source`, `lp`, `src`
e `ts`) está em `MarketingMeasurementTest`.

### Política 2.11 em rascunho e envio de conversões (seção 4, itens 2 a 4)

Commit `07a501a`. Saída por marco e destino (`marketing_conversions`), com a oposição pessoal em Meu perfil ›
Comunicações; Google Ads por arquivo de importação programada (HTTPS com usuário e senha), Meta pela Conversions API na
fila (dados em SHA-256), Microsoft Ads por arquivo. **Tudo desligado** até cada destino ser ligado em Superadmin ›
Integrações e a Política 2.11 (`docs/legal/privacidade-2.11.md`, rascunho para o dono e o jurídico) ser publicada.

### Funcionalidades (seção 6, itens 1 a 5)

| Item | O que mudou | Commit |
|---|---|---|
| 6.1 | O cupom do `/contratar/{plano}?cupom=` segue na origem até a conta nova e a página de pagamento o oferece até ser usado (`CouponSignupTest`, de ponta a ponta) | `269f3eb` |
| 6.2 | "Conte sobre você" opcional no Primeiros passos (ramo e como conheceu), usado no relatório Origem e nas jornadas | `8f44ae2` |
| 6.3 | Parceiros em Superadmin › Planos › Parceiros, link `?parceiro=`, conta ligada com o cupom, comissão do mês com CSV (pagamento manual) e `/parceiros` em rascunho | `8f44ae2` |
| 6.4 | Logotipo e nome no rodapé dos e-mails, "Tecnologia ODSign" na assinatura e "Verificado pelo ODSign" na verificação, com UTM; nada de oferta a quem só assina | `390c8d0` |
| 6.5 | Jornadas com o segmento por ramo e a etapa de boas-vindas de parceiro, **desligadas** | `8f44ae2` |
| 6.6 | Indique e ganhe (02/12/2026): código e link `?indicacao=` por conta, tela em Configurações, 1 mês grátis para os dois no primeiro pagamento do indicado (pelo Asaas, na fila) e antifraude mínima; funcionalidade `referral` **desligada** até o dono ligar (`docs/modulos/contratacao-online.md`) | branch `claude/indicacao-80b40b` |

### SEO e páginas novas (seção 5)

| Item | O que mudou | Commit |
|---|---|---|
| 5.1, 5.2 | `X-Robots-Tag: noindex, nofollow` em todo o app e o secure., menos `/cadastro`, `/login`, `/entrar` e `/verificar` sem código; `/verificar/{hash}` nunca indexado; robots.txt próprio do secure. | `d338605` |
| 5.3 | Sitemap com `lastmod` e `/tratamento-de-dados`; rascunho nunca entra | `d338605` |
| 5.4 | `SiteSchema`: Organization com o PNG de 512 px e os perfis oficiais (sem razão social nem endereço), BreadcrumbList e FAQPage nas soluções, datas e imagem no TechArticle e no Article | `d338605` |
| 5.5 | 19 imagens de compartilhamento por página (`scripts/site-og`), a central com uma só, e `og:image:alt` | `d338605` |
| 5.6 | Barra final volta com 301 ao endereço sem ela (`RedirectTrailingSlash`) | `d338605` |
| 5.7 | Verificação por DNS é ação do dono (abaixo); IndexNow fica como opção | — |
| Conteúdo | Contabilidade e as cinco soluções reescritas (732 a 884 palavras), cinco modelos de referência com `.docx` e "Enviar para assinatura" para o cadastro com a página no `ref` da origem, três guias (1.118 a 1.240 palavras) com Article e datas, cinco comparativos só com dados datados e com fonte (15/11/2026, `docs/estrategia-concorrencia.md`), ligações da central para as soluções e os modelos publicados | `d338605`, `96b710a` |

Todas as páginas novas estão **em rascunho** (`SiteDrafts`): 404 e fora do sitemap e do menu, com o aviso e o `noindex`
na prévia (`?previa=`, link em Superadmin › Configurações gerais › Páginas novas do site). O que depende dos planos
("usuários e WhatsApp ilimitados") nunca é texto fixo: só aparece enquanto valer para todos os planos à venda.

### Limpeza restante (7.10 a 7.14 e código morto)

| Item | O que mudou | Commit |
|---|---|---|
| 7.10 | `docs/engenharia-reversa` e `docs/screenshots` fora do repositório (cópia em `/root/odsign-arquivo`); portão `sanitize-evidence` aposentado com as referências (`CLAUDE.md`, agente de verificações, `CheckRunner`, `GitAssistant`, notas de versão) | `19b1daa` |
| 7.11 | Produção real documentada (`php -S` atrás do Caddy) com o plano para o PHP-FPM; Mailpit e S3 de teste fora do compose da produção, no `docker-compose.dev.yml` | `6f16453` |
| 7.12 | `.env.example` com `SEAL_*`, `FREETSA_*`, `PROOFS_OPENSSL_BIN`, `APNS_TIMEOUT`, `SITE_NAME`, `SITE_PROFILES`, `WEBHOOK_TIMEOUT`, `APP_VERSION` e `VITE_PUBLIC_ORIGIN`; sem `VITE_APP_NAME` | `ee64329` |
| 7.13 | Pacote e vídeos da identidade visual e `.claude/hillclimb` fora do índice e no `.gitignore`, sem reescrever o histórico (cópia em `/root/odsign-arquivo`) | `2bc2381` |
| 7.14 | Estratégia e registro do Instagram em `/root/odsign-marketing` | `935dd83` |
| Código morto | 7 métodos e 9 relações sem uso, código só dos testes e a rota `envelopes.fields` (testes pelo `syncFields` do `TestCase`) | `990b35a` |
| Restos | 13 ícones, o `CopyField.vue`, `MESSAGE_TONE`, `ziggy-js`, licença MIT, Pest e DocuSign no `composer.json`, Postmark, Resend, Slack e SSR nas configs, "eliminados" na API | `a0d094d` |
| Capturas | Roteiro sem a janela "Antes de começar", captura do termo refeita, mídias sem uso apagadas e o seeder da demonstração com SMS próprio | `b101fb0` |
| Testes que faltavam | Varredura de contas em todas as rotas com registro na URL (`TenantIsolationTest`), `superadmin.users.sessions` e `batches.cancel`; `settings.password.update` e `settings.phone.update` já estavam no 7.1 | `e6930bb` |

Já estavam resolvidos no estado da produção: o `--sidebar-w` (16rem, igual ao `lg:w-64`) e o "Eliminar" do Preparar
(só em comentários). As migrations que importam código do app ficaram anotadas em `docs/pendencias.md` (copiar os valores
ao mudar aquelas classes).

## O que ficou pendente e por quê

| Pendência | Por quê |
|---|---|
| 3.1 `/orvya` no Caddy | Depende de o dono confirmar que a página de links está no domínio do Orvya |
| Ligar identificadores de clique e conversões | Só depois da Política 2.11 publicada (texto legal: o dono revisa) |
| Publicar as páginas novas | Textos de modelos, soluções, guias e comparativos precisam da revisão do dono (e, nos modelos, de um profissional) |
| Troca para o PHP-FPM | Plano escrito; a troca pede janela de manutenção e teste de carga |
| Dívida técnica de depois da divulgação | Pedido explícito para só registrar: está em `docs/pendencias.md` |
| Textos do site atual | Dizem que o ODSign confere a foto do documento (não confere desde 16/11) e citam o SMS (cota zero nos planos à venda); a tela do documento é decisão de produto, então ficou para o dono |

## Decisões do dono

1. **Catálogo de planos:** o seeder agora repete o que está à venda; confirmar que Starter, Team, Business e Corporate
   (só mensais, 16% de desconto, SMS zerado) é o catálogo da divulgação.
2. **Comissão de parceiros:** o percentual padrão (a estratégia sugere 20% recorrente) e a forma de pagamento (manual).
3. **Recompensa da indicação:** decidida em 02/12/2026 (1 mês grátis para os dois, no primeiro pagamento do indicado) e
   implementada (6.6); falta só ligar a funcionalidade `referral` em Superadmin › Recursos.
4. **Endereço no e-mail:** se a razão social e o endereço (`LEGAL_ADDRESS`) vão no rodapé dos e-mails transacionais.
5. **CNPJ próprio:** hoje a razão social vem do certificado do selo; definir `LEGAL_COMPANY` e `LEGAL_CNPJ` próprios.
6. **Arquivo das evidências:** guardar ou descartar `/root/odsign-arquivo/2026-11-18-engenharia-reversa-e-capturas.tar.gz`.
7. **Frase da engenharia reversa no README** ("engenharia reversa observacional do DocuSign"): manter, mudar ou tirar.
8. **Textos legais:** revisar a Política 2.11 (`docs/legal/privacidade-2.11.md`) com o jurídico e publicar.
9. **Textos dos modelos e das páginas novas:** revisar em prévia e publicar cada grupo.
10. **Textos do site atual:** a afirmação sobre conferir a foto do documento e as menções ao SMS.
11. **Lacuna de produto:** o contador parceiro não alterna entre as contas dos clientes (um usuário, uma conta).

## Ações fora do código

- Contas de anúncio (Google Ads, Meta, Microsoft Ads) e o **conjunto de dados da Meta** (pixel/dataset para a
  Conversions API); cadastrar as credenciais em Superadmin › Integrações quando a Política 2.11 estiver no ar.
- **Projeto do Google Cloud** em produção (público "Em produção" e verificação da marca do login com o Google).
- **WABA**: verificação da empresa na Meta e os modelos do WhatsApp; depois, ligar as jornadas.
- Chaves da **SMS Mais** (produção) e da **Anthropic** (API key do atendimento).
- **Organização no GitHub** para o repositório e o CI (o fluxo Web roda a cada push).
- Verificação por **DNS** no Search Console e no Bing Webmaster Tools (`odsign.com.br` e `docs.odsign.com.br`).
- **Nome da conta da operação** no app (Superadmin › Clientes): conferir e ajustar.
- **`/orvya` no Caddy** (3.1).
- **Agentes na VPS**: reinstalar com `scripts/install-deploy-agent.sh`, `install-host-agent.sh`,
  `install-check-agent.sh` e `install-backup-agent.sh` depois de juntar o ramo (as cópias passam para `/usr/local/lib/odsign`).
- Levar `/root/odsign-arquivo` (engenharia reversa, vídeos, pacote da identidade visual, rodadas do hillclimb) ao Drive.

## Publicação (18/11/2026)

1. Backup do banco em `/root/odsign-backups/odsign-20261118T103441Z-antes-do-alinhamento.sql.gz` e cópia do
   `.claude/settings.local.json`.
2. Checkout da produção conferido (só as mudanças do `413d2a7` e as do `3dc7f70`), guardado num stash, `main` levado ao
   ramo por fast-forward e o stash descartado depois de conferido. O `settings.local.json`, os vídeos, o pacote da
   identidade visual e as rodadas do hillclimb voltaram ao checkout como arquivos locais, agora fora do git.
3. `migrate --force` (as 5 migrations novas; a do catálogo não mudou nada, como previsto), `optimize:clear`,
   `optimize` e `queue:restart`; assets do `public/build` iguais, byte a byte, ao build feito no próprio checkout depois
   do `npm ci`.
4. `docker compose up -d --remove-orphans`: app, filas e agendador recriados com as montagens só de leitura; Mailpit e
   S3 de teste removidos. Os quatro agentes do host reinstalados (cópias em `/usr/local/lib/odsign`).
5. `main` enviado ao GitHub (`a56aec6..9ef4649` e `9ef4649..63bd09b`); o fluxo **Web** do CI passou.
6. Conferido no ar: `X-Robots-Tag` no app (corrigido em `63bd09b`: faltava nos redirecionamentos de quem não entrou),
   `/verificar` e o login sem ele, robots do secure., 301 da barra final, sitemap com `lastmod` e sem rascunhos,
   rascunhos com 404, imagem de compartilhamento e Organization no site, **Para o seu ramo** na central, filas e
   agendador rodando e nenhum erro no log.

7. Páginas novas publicadas a pedido do dono (as seis de `SiteDrafts`, com o registro no log de atividades, como pelo
   Superadmin): no ar com `index,follow`, sem o aviso de rascunho, no sitemap e no menu (contabilidade em primeiro), o
   `.docx` dos modelos válido e as ligações da central para os modelos. Imagens de compartilhamento das 17 páginas novas
   e das cinco soluções reescritas geradas pelo `scripts/site-og`.

## Como levar à produção (o roteiro seguido)

1. Guardar uma cópia de `.claude/settings.local.json` do checkout da produção: o merge apaga a versão rastreada (7.3).
2. Conferir que `/root/odsign-arquivo` tem as cópias: o merge apaga do checkout os arquivos que saíram do git (7.10,
   7.13). A operação do Instagram já está em `/root/odsign-marketing` (a cópia em `docs/` do checkout está parada).
3. O checkout da produção tem, sem commit, as mesmas mudanças do `413d2a7` e as duas que outra sessão fez depois
   (`PdfService` e `SystemInfo`, levadas ao ramo no último commit). Antes de juntar, confira que não apareceu outra
   (`git diff alinhamento-divulgacao --stat` no checkout deve listar só o que o ramo mudou de propósito) e então:
   `git stash push --include-untracked -m antes-do-alinhamento`, `git merge --ff-only alinhamento-divulgacao` e, depois
   de conferir que nada do stash falta (`git diff stash@{0} HEAD --stat`), `git stash drop`. Sem pull request, que não
   foi pedido.
4. `composer install`, `npm ci && npm run build`, `php artisan migrate --force` (tabelas de medição, conversões,
   parceiros e o e-mail pendente; nenhuma apaga coluna ou dado), `php artisan optimize` e `php artisan queue:restart`.
5. Trocar a versão pelo painel (o agente roda `up -d --remove-orphans`, que tira o Mailpit e o S3 de teste) e
   reinstalar os agentes do host.

## Portões antes e depois

| Portão | Antes (`413d2a7`) | Depois (`HEAD`) |
|---|---|---|
| `php artisan test` | 784 testes: 782 passaram, 1 falhou (`GoogleLoginTest`, http do `.env.example`), 1 pulado | 834 testes: 833 passaram, 1 pulado (a demonstração ao vivo da FreeTSA) |
| `vendor/bin/pint --test` | passou | passou |
| `npx vue-tsc --noEmit` | passou | passou |
| `npx eslint resources/js` | passou | passou |
| `vite build` | não rodado no início (passou em `5d2e2c8`) | passou |
| `node scripts/sanitize-evidence.mjs --check` | passou | aposentado (7.10) |
| `npm audit` | 8 moderados, 15 altos | 14 altos do picomatch, só nas ferramentas de build e lint, sem versão corrigida; `--omit=dev`: nenhum |
| `php artisan api:spec` | em dia | em dia (`ApiReferenceTest`) |
| Fixtures do app do iPhone | em dia | em dia (`MobileAppFixturesTest`; a API do app não mudou) |

## Critérios de aceite

- [x] Portões passam (o CI novo roda os mesmos a cada push; confirmar no GitHub depois de juntar o ramo).
- [x] Teste de ponta a ponta da origem (`MarketingMeasurementTest`).
- [x] `git grep -i orvya` só com a conexão, a regra de independência, o histórico e o `/orvya` do Caddy (3.1).
- [x] Relatório Origem com o funil nos dados de teste (`MarketingMeasurementTest`, `PartnerProgramTest`).
- [x] Páginas novas em rascunho, fora do site e do sitemap até a aprovação (`SiteDraftPagesTest`).
- [x] `CLAUDE.md` com cerca de 8 KB, apontando para os documentos detalhados.
