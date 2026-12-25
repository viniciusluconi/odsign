# Design system do ODSign

Desde 04/12/2026 o app web (app, Superadmin, assinatura e páginas públicas) usa o
**Material Design 3** (https://m3.material.io) espelhado nos componentes do **console do Firebase**
(`console.firebase.google.com`, medido em 04/12/2026 no projeto `odsign-76992` e conferido de novo, componente por
componente, em 08/12/2026). Quando os dois diferem, vale o console do Firebase; onde ele não tem o componente ou ainda usa o
do Material 2, vale o M3 oficial (Angular Material e Material Web). O `--primary` é o ultramar do logotipo, `#2f4be3`; as
outras cores são os papéis de cor do M3 (`resources/css/palette.css`, claro e escuro; seção Cores). Desde 16/12/2026 os apps do
iPhone e do Android seguem o layout e as cores do app web, com uma gaveta lateral no estilo do app do Claude (seção Apps
do celular). Formas, tipografia, elevação, estados, componentes, layout e ícones seguem as tabelas abaixo.

Arquivos: papéis de cor do M3 em `resources/css/palette.css`, os demais tokens do M3 em
`resources/css/tokens.css`, tema do Tailwind em `resources/css/theme.css`, componentes em `resources/css/components.css`
e `resources/css/workspace.css`, fonte em `resources/css/fonts.css`; componentes Vue em `resources/js/Components/ui`
(catálogo em `/dev/ui`, só local). E-mails e PDFs ficam fora do redesenho (seguem a paleta de `tokens.json`, Arial nos
PDFs; os e-mails, desde 11/12/2026, no layout corporativo próprio, sem ícones: seção E-mails).

## Referência medida no console do Firebase (04/12/2026, refeita em 08/12/2026)

ink-1 é o texto (preto a 90%, aqui `--on-surface`) e ink-2 o secundário (preto a 60%, aqui `--on-surface-variant`).

| Elemento | Medida no Firebase | No ODSign |
|---|---|---|
| Fonte | Google Sans (títulos, navegação, botões) e Roboto (corpo); ícones Google Symbols 20/24 | **Google Sans Flex** (OFL 1.1, a versão aberta da Google Sans; 23/12/2026) em tudo; **Material Symbols Outlined** (Apache 2.0) |
| Fundo da página | canvas `#fafafa`, cartões brancos | `--canvas` (neutro claro da paleta) e `--surface` (cartão) |
| Menu lateral | 256 px, branco sem borda, `0 8px`; itens 240 × 36 em pílula (36 px desde 16/12/2026; 32 de 12 a 16/12/2026 e 38 de 09 a 12/12/2026, medidas do dono), `6px 14px`, ícone 24 + 8 de espaço (12/12/2026; antes, 20 + 16), 14/20 400 em ink-2 (500 até 12/12/2026), 1 px entre eles; mouse e página atual em neutro a 4%; grupo com o `chevron_right` (que não gira) e o submenu ao lado, num painel de 236 px, raio 16, elevação 1 (os itens dele seguem o menu, 36 px); divisórias de 1 px entre blocos; embaixo, a faixa de 48 px com o recolher (`chevron_left`). Recolhido: 68 px, itens 52 × 36 | `.ods-nav-item`, `UiNavGroup`, `.ods-nav-flyout` |
| Barra superior | 54 px (desde 09/12/2026, medida do dono; 48 no Firebase), `0 24px`; seletor do projeto 14/20 500 com o `arrow_drop_down` de 24; à direita, botões de ícone de 40 (no Firebase, numa coluna de 56 px; no ODSign, na própria barra desde 04/12/2026) e o avatar no fim | `.ods-topbar`, `.ods-topbar-actions` |
| Título da página | 32/38 500, com 24 px até a barra superior (16 no celular, 08/12/2026; no Firebase, 4) e 8 até as abas; 32 px de respiro lateral (24 até 08/12/2026; 16 no celular) | `UiPageHeader`, `.ods-page-title` |
| Abas | 40 px, `0 16px`, 14/20 500 com 0,25 px entre as letras; ativa no primary com o indicador de 3 px arredondado em cima; divisória de 1 px (`--outline-control`) embaixo de toda a faixa, a partir do texto da primeira aba; só o texto, sem ícone, e com o mouse só a cor dele (08/12/2026); conteúdo 40 px abaixo; as da página sempre na linha toda do conteúdo, acima das colunas (08/12/2026) | `UiPageTabs` e `UiTabs` (o mesmo desenho) |
| Cartão | branco, contorno de 1 px em preto a 10%, raio 12, sem sombra; seções com 24 px; tabela dentro do cartão sem a segunda moldura; barra de ações de 56 px (`0 8px 0 16px`) com a busca de 340 × 36 (raio 12, preto a 8%, lupa de 24) | `UiCard`, `.ods-panel`, `UiFilterBar`, `UiSearchInput` |
| Rótulo acima do cartão | 14/24 500 ink-2 | `.ods-section-label` |
| Tabela | cabeçalho com os mesmos 10 px em cima e embaixo das linhas (12/12/2026, no lugar dos 32 px), 12/16 500 com 0,3 px entre as letras, em ink-2; a seta só na coluna ordenada ou com o mouse; linhas de 48 px (57 com duas linhas de texto, avatar de 32), 14/20; `0 8px` nas células e 24 nas pontas; mouse a 4% | `.ods-table`, `UiDataTable`, `UiSortHeader` |
| Paginação | 56 px, 12/20 ink-2, à direita: "Itens por página", "1–25 de 120" e os botões ‹ › de 48; a página que não existe mais, porque o último item dela saiu, abre a última que existe (`App\Support\ListPage`, 23/12/2026) | `UiPagination` |
| Lista | linhas de 56 px, ícone ou círculo a 16 px do texto, título 14/20, detalhe 12/16; escolhida no primary-container | `.ods-list-item` |
| Propriedades | linhas de 40 px com 8 entre elas; rótulo 13/20 ink-2 numa coluna de 200 px e o valor 14/20 ao lado | `UiDetail property`, `.ods-properties` |
| Botão | 40 px (desde 12/12/2026, medida do dono; 38 de 09 a 12/12/2026 e 36 no Firebase), pílula, `0 16px`, 15/20 500 (12/12/2026; 14 no `sm`, no link e nos das tabelas), ícone de 18; preenchido, contornado (1 px por dentro) e de texto; Cancelar em ink-2; desativado com fundo neutro a 6% e texto a 30% | `UiButton` |
| Botão de ícone | 40 × 40, redondo, ícone 24 em ink-2; aberto (o sino), no primary-container | `UiButton variant="icon"` |
| Campo | rótulo em cima 13/20 ink-2, a 8 px; caixa de 36 px, raio 4, `0 8px`, texto 16/20, contorno de 1 px por dentro; foco com 2 px no primary; erro 12/16 com o ícone `error` de 16; seletor com `arrow_drop_down` de 24; 24 px entre campos | `UiField`, `UiInput`, `UiSelect`… |
| Caixa e opção | caixa de 18 (raio 2) e opção de 20 (ponto de 10), texto a 14 px, camada de estado de 40 | `UiCheckbox`, `UiRadio` |
| Cartão de escolha | raio 8, 1 px, `16px 20px`, ícone de 20 no primary a 16 px do texto, título 14/20 500 e descrição 12/16 em on-surface-variant, dois por linha a partir de 640 px (09/12/2026); escolhido com 1 px no primary, fundo a 8% e o título no primary; indisponível em surface-container, sem contorno e tudo em on-surface-variant | `.ods-choice-card`, `.ods-choice-grid` |
| Cartão de métricas | cabeçalho com o ícone de 20, "Seção \| Métrica" (seção 14/20 400 em on-surface-variant) e a legenda 12/16 à direita; embaixo, os números (rótulo 14/20 com o período 12/16, valor 26/32) e o gráfico com os valores do eixo, as linhas de referência e as datas das pontas (09/12/2026, Relatórios) | `.ods-metric-panel` |
| Aviso (callout) | raio 12, o contêiner da cor e tudo na tinta dele: ícone de 24, texto 14/20 500, ações em botão de texto à direita | `UiAlert` |
| Janela | raio 16, elevação 4, respiro de 24, título 20/28 500, o X de 40 no canto, véu de 40%; ações à direita (Cancelar de texto, ação preenchida) | `UiModal`, `ConfirmDialog` |
| Menu | raio 8, `8px 0`; itens de 36 px, `6px 16px`, ícone de 24 + 16 de espaço, 14/20; mouse a 4%. No ODSign, o desenho do submenu do menu lateral (08/12/2026): raio 16, `12px 4px`, itens de 32 px em pílula, `6px 14px`, 14/20 400 (500 até 16/12/2026) | `UiDropdown`, `UiRowMenu`, `.ods-menu` |
| Notificações | folha encaixada à direita, abaixo da barra, que empurra o conteúdo (544 px), no canvas; cabeçalho de 48 px; cada aviso num cartão de raio 16 com o círculo de 32 e o X | `NotificationBell`, `.ods-notice` |
| Indicador | rótulo 14/20 500 ink-2 e o valor 26/32 500 em ink-1 | `UiMetricCard`, `StatCard` |
| Dica | fundo escuro (inverso), raio 4 | `v-tooltip` |
| Foco | contorno de 2 px no primary | regra única em `app.css` |

**Diferente do Firebase de propósito:** o primary e a paleta do ODSign; o contorno dos campos no `--outline` do M3 (3:1;
o de lá fica em 1,5:1 e o campo se confunde com o cartão); a busca do topo em pílula; o interruptor do M3 (o de lá
ainda é o do Material 2); a dica 12/16 e o texto de exemplo a 62% (lá, 10/16 e 54%, difíceis de ler); selos com fundo, em
vez de contornados; as ações da linha sempre à vista, e não só com o mouse; os avisos das notificações contornados e a
folha deles por cima do conteúdo abaixo de 1696 px (lá empurra antes, e as tabelas ficam espremidas); a folha inferior do
celular com raio 28. Documento pessoal e selfie seguem com as telas de 02/12/2026.

## Tokens (resources/css/tokens.css)

**Tipografia (Google Sans Flex desde 23/12/2026, pesos 400 e 500; o negrito dos textos, `<b>`, também é 500).** Escala do M3 nas medidas do
Firebase:

| Papel | Tamanho/linha | Peso | Uso |
|---|---|---|---|
| headline-large | 32/38 | 500 | título da página (`h1`, `.ods-page-title`), com a saudação do Início |
| headline-medium | 26/32 | 500 | número dos indicadores (20/32 no celular) |
| headline-small | 24/32 | 500 | título da página no celular |
| sheet-title | 22/28 | 400 | título do painel lateral |
| title-large | 20/28 | 500 | título de janela, seção grande |
| title-medium | 16/24 | 500 | título de cartão (`.ods-section-title`) |
| title-small | 14/20 | 500 | subtítulos, nome na linha da lista |
| body-large | 16/24 | 400 | texto corrido longo |
| body-medium | 14/20 | 400 | texto padrão, células, linhas de lista |
| field | 16/20 | 400 | texto dentro dos campos |
| field-label | 13/20 | 400 | rótulo dos campos e das propriedades |
| body-small | 12/16 | 400 | legendas, ajuda dos campos |
| label-large | 14/20 | 500 | botões e abas; no peso 400, os itens do menu lateral e dos menus suspensos |
| label-medium | 12/16 | 500 | cabeçalho de tabela, selos |
| label-small | 11/16 | 500 | contadores |

No Tailwind (`theme.css`) a escala substitui a padrão: `text-xs` 12/16, `text-sm` 14/20, `text-base` 16/24, `text-lg`
18/24, `text-xl` 20/28, `text-2xl` 24/32, `text-3xl` 26/32 (headline do Firebase), `text-4xl` 36/44; `font-semibold` e
`font-medium` saem em 500 (o M3 não usa 600 em texto) e `font-bold` em 600. `font-display` é a mesma família, a Google
Sans Flex.

**Forma (shape scale do M3).** `--shape-xs` 4 px (campos, dicas, avisos rápidos), `--shape-sm` 8 px (chips,
cartões de escolha, blocos de resumo), `--shape-md` 12 px (cartões, avisos, busca das listas), `--shape-lg` 16 px (janelas,
painel lateral, submenu, menus e listas suspensas, calendário, itens do menu lateral), `--shape-xl` 28 px (folha inferior do celular e cartão das
páginas públicas), `--shape-full` (botões, selos). No Tailwind: `rounded-sm` 4, `rounded-md` 8, `rounded-lg` 12,
`rounded-xl` e `rounded-2xl` 16, `rounded-3xl` 28, `rounded-full`; `rounded-row` é 0 (linhas de lista e tabela sem raio,
como no Firebase).

**Elevação.** Só no que flutua: `--elevation-1` (submenu, painel lateral, menus e listas suspensas), `--elevation-2`
(barra de seleção), `--elevation-3` (calendário, avisos rápidos e botão flutuante) e `--elevation-4` (janelas), com a sombra
dupla do Material (chave e ambiente) em preto. Cartões, listas, barras de filtro e botões não têm sombra: o cartão é
contornado (`--card-outline`) e o mouse por cima pinta a camada de estado.

**Estados (state layers).** Nos controles, hover 8%, foco e pressionado 10% da cor do conteúdo por cima do fundo
(`--state-hover`, `--state-focus`, `--state-pressed`); nas linhas de menus, listas, tabelas e do menu lateral, hover a 4%
(`--state-row`), como no Firebase; arrastando, 16%. Desativado: fundo a 6%, texto a 30% e contorno a 12%
(`--disabled-container`, `--disabled-content`, `--disabled-outline`). Texto de exemplo a 62% (`--placeholder`).

**Papéis de cor (`palette.css`).** `--canvas` fundo da página; `--surface` cartões, menu lateral,
janelas; `--surface-container` blocos dentro de cartões; `--on-surface` texto (ink-1); `--on-surface-variant` texto
secundário e ícones (ink-2); `--outline` contorno de campos (3:1); `--outline-control` contorno de botões, chips, filtros e cartões de escolha;
`--outline-variant` divisórias e contorno dos cartões;
`--primary`/`--primary-foreground` (fundos); `--accent-600` (texto, ícone, foco e traços finos no primary);
`--primary-container` e `--on-primary-container`; `--inverse-surface`/`--inverse-on-surface` (dicas, avisos rápidos);
`--scrim` (preto a 40% atrás da janela). Os valores e os tons estão na seção Cores.

**Movimento.** `--motion-standard` 200 ms `cubic-bezier(.2,0,0,1)`, `--motion-emphasized` 400 ms
`cubic-bezier(.05,.7,.1,1)` (entrada de janelas e painéis), `--motion-exit` 150 ms `cubic-bezier(.3,0,1,1)`.

**Tamanhos.** Controles 36 px (`--control-md`), pequeno 32, grande 40; no toque (`pointer: coarse`) o mínimo de 44 px
continua (48 no Material para alvos isolados), também na linha das caixas, das opções e dos interruptores (`.ods-choice`, 23/12/2026):
a área fica em volta do texto, sem mudar o desenho, e as linhas ficam a 24 px uma da outra. Menu lateral 256 px (recolhido 68 px), barra superior 54 px (`--topbar-h`); botões 40 px e itens do menu lateral 36 px (16/12/2026, no lugar dos 32 de 12/12/2026, medidas do dono).

## Layout (WorkspaceLayout)

Como o console do Firebase: menu lateral fixo à esquerda (`--surface`, sem borda, `.ods-nav`), conteúdo no `--canvas`,
barra superior de 54 px no conteúdo (`.ods-topbar`: o nome da empresa ou "Superadmin" à esquerda com o menu da conta, como
o seletor do projeto, a busca em pílula e, à direita, as ferramentas: no computador, Atividades no Superadmin,
**Indique e ganhe** no app (botão tonal, só para o administrador da conta e com a funcionalidade ligada; no celular, no menu do perfil; 12/12/2026), Configurações, **Verificar autenticidade** no app (só o ícone, em outra aba; no celular, no menu do perfil; 24/12/2026), notificações e, no fim, o avatar com o
menu do perfil, só com os itens, sem nome nem e-mail no topo (08/12/2026); a Central de ajuda e o Falar com o atendimento ficam
no menu do perfil, no computador e no celular (sem o botão Ajuda na barra superior desde 12/12/2026); botões de ícone de
40 com as dicas abaixo; sem a coluna da direita desde 04/12/2026). Sem espaço para tudo (23/12/2026), o nome da empresa encolhe
antes da busca, que nunca fica com menos de 216 px, e o Indique e ganhe fica só com o ícone. As notificações abrem numa folha encaixada à direita,
abaixo da barra (`NotificationBell`, 08/12/2026): a partir de 1696 px ela empurra o conteúdo (416 a 544 px, conforme a
janela; a barra de ações em lote, `UiBulkBar`, flutua no pé e acompanha), que continua com a largura de computador das tabelas; entre 640
e 1695 px fica por cima, com a elevação 3; no celular, ocupa a tela. Os avisos são cartões contornados no canvas, e o sino
aberto fica no primary-container. O menu
lateral tem, de cima para baixo: logotipo (32 px de altura no app, 12/12/2026), **Enviar documento** (botão preenchido do app, com o ícone Send preenchido, `SendFilled`, antes do texto, como nos outros botões Enviar documento e no Enviar para assinatura e Enviar correções de Preparar, 12/12/2026; o mesmo ícone sozinho no recolhido; cria o envelope e abre Preparar, sem janela), os itens
(Início, Envelopes com as situações e as pastas, Aceite via WhatsApp, Plano e cobrança para o administrador, Modelos, Contatos, Links curtos (25/12/2026, só com a funcionalidade ligada), Relatórios; 36 px em pílula (32 e raio 16 de 12 a 16/12/2026), `6px 14px`, ícone de 24 (12/12/2026; 20 antes) a 8 px do texto, o de Envelopes com 1 px de folga de cada lado na mesma caixa (uns 17 px de largura), porque o envelope dos Material Symbols é mais largo,
14/20 400 em on-surface-variant; o da página atual com on-surface a 4%), divisórias de 1 px entre blocos, o rodapé da área
(no app, **Configurações** no pé do menu, acima de uma linha e do plano, 12/12/2026, no lugar do fim da lista; abaixo dela, só para o administrador, o plano da conta com os envelopes por mês e **Alterar**, que leva a Plano e cobrança, 08/12/2026, escondido no recolhido; no Superadmin, a versão) e a faixa de 48 px com o botão de recolher. Envelopes, com as situações e as pastas, abre a lista no próprio menu (12/12/2026; recolhido, o painel ao lado), e
Configurações abre o submenu ao lado do menu (`UiNavGroup`, `.ods-nav-flyout`) ao passar o mouse e o
fecha ao sair, sem ação no clique (08/12/2026); o clique em Envelopes só abre e fecha a lista dele no menu, sem levar a uma página (`inline`, sem o fundo no botão enquanto aberta; 12/12/2026); no toque, o botão abre e fecha, e pelo teclado também (→ abre e entra nele, ↑ ↓ Home e End andam, ← e Esc fecham e devolvem o foco ao botão); na gaveta do celular, abrem na própria
lista. As pastas ficam numa lista que rola sozinha quando são muitas (`.ods-nav-folders`, ao menos cinco à vista, com a aberta já no
lugar): o resto do menu continua perto (23/12/2026). Recolhido: 68 px, só os ícones, com as dicas à direita. Abaixo de 1024 px: barra superior de 56 px com o botão
Menu, o símbolo, o menu da conta, a busca (abre pelo ícone), o sino e o avatar; o menu lateral abre como gaveta modal (até
360 px, cantos de 16 do lado de dentro, fundo escurecido; itens de 56 px em pílula) com a aparência no pé (o tamanho do texto e o tema saíram da barra superior do computador em 09/12/2026 e ficam só aqui; no computador, quem os mudou neste
navegador tem **Voltar à aparência padrão** no menu do perfil, 23/12/2026). A gaveta inteira rola, com o logotipo e o fechar no topo:
nenhum item fica fora do alcance do dedo, nem com Configurações aberta (23/12/2026). Toda página usa
o `UiPageHeader` (título, a descrição embaixo, as ações na altura do título e, 8 px abaixo, as abas) e o conteúdo com 32
px de respiro (`--page-gutter`, 09/12/2026, no lugar de 24; 16 no celular); no Superadmin, ele vem do `SuperadminLayout` (`title`, `description`, `back`). Preparar
(`FocusLayout`): barra de 64 px na superfície com os botões de ícone de fechar e voltar e o título 22/28; no celular, a
barra de ações embaixo.

Páginas públicas (`AuthLayout`, `.ods-auth`): a entrada das contas do Google. Cartão de raio 28 na superfície, sobre o
canvas; no computador, duas colunas (à esquerda o logotipo, o ícone num círculo primary-container, o título 32/40 400,
o subtítulo 16/24 e o chip da conta com o e-mail; à direita o formulário), no celular uma coluna; `wide` para uma coluna
larga (Verificar documento, Instalação) e `still` preso pelo alto, para o cartão que cresce com a página aberta (Entrar, em que a
senha desliza por baixo do e-mail). Ações no pé do formulário (`.ods-auth-actions`): a secundária de texto à
esquerda e a principal preenchida à direita ("Esqueci minha senha" e **Entrar**; **Tentar de outra forma** e **Próxima**).
Verificação em duas etapas, código por SMS, confirmação do celular e cadastro: ícone da forma (`shield_lock`, WhatsApp, `sms`,
`phone_iphone`, `password`), a frase com o número mascarado (no cadastro, o e-mail; nas duas etapas, o app autenticador ou o
celular do WhatsApp), as caixas do código, **Reenviar código** de texto com a contagem (nas duas etapas, só no WhatsApp) e **Tentar de outra forma** como lista do M3 (`.ods-auth-options`: ícone, título, detalhe e o chevron). Cadastro em três
etapas com o indicador linear (`.ods-auth-progress`), no mesmo cartão.

## Componentes (resources/js/Components/ui)

| Componente | Desenho M3/Firebase |
|---|---|
| `UiButton` | `primary` preenchido; `secondary` contornado (texto primary); `tonal` (primary-container); `ghost`/`text` de texto; `danger` preenchido no destructive; `link` dentro de frases; `icon` 40 × 40 redondo. 40 px (12/12/2026; 32 no `sm`, só em linhas de lista e tabela; 42 no `lg`), pílula, texto de 15 (14 no `sm`, no `link`, nas tabelas e nas barras de filtro e de lote, que usam os de 32), ícone de 18. No pé de janelas, painéis e cartões, Cancelar em on-surface-variant. O botão ocupa só a largura do texto (`block` nas páginas públicas e nos cartões de plano) |
| `UiInput`, `UiTextarea`, `UiSelect`, `UiAutocomplete`, `UiDateInput`, `UiPhoneInput` | campo do Firebase: rótulo 13/20 em cima, caixa de 36 com raio 4 e texto 16/20, contorno `--outline` de 1 px por dentro, hover no `--on-surface`, foco 2 px primary por dentro; erro no destructive com o ícone e a mensagem 12/16; só leitura com o contorno leve. `+55` como prefixo dentro da caixa; em `UiInput`, `prefix` põe um começo fixo de qualquer tamanho, encostado no texto (`ods.li/` no final dos links curtos, 25/12/2026); seletor com **Selecione** quando vazio (nunca "-- Selecione --") e o valor em vigor sempre como valor, nunca como texto de exemplo; data e hora nos campos do kit, nunca nos seletores do navegador |
| `UiSearchInput` | a busca das listas do Firebase: 36 px, raio 12, on-surface a 8%, lupa de 24 à direita (12/12/2026; antes de 20, à esquerda); a da barra superior é a pílula de 40, com a mesma lupa à direita; a pesquisa espera 350 ms sem digitar e não puxa de volta quem já abriu outra página (`app.ts`, 23/12/2026) |
| `UiDateInput` | calendário do M3 (raio 16, elevação 3): os dias e, pelo botão do mês, os anos e os meses, tudo pelo teclado |
| `UiCodeInput` | seis caixas de 48 × 56, raio 8 (o M3 dos códigos de verificação), dígito 24/32, foco 2 px primary; com `autofocus`, como em `UiInput` e `UiPhoneInput`, o cursor já está no campo na tela aberta pelo app, no passo seguinte e na janela (`useAutofocus`, 23/12/2026); `UiCodeSubmit` e `UiResendButton` (botão de texto com a contagem) logo abaixo |
| `UiCheckbox`, `UiRadio`, `UiSwitch` | caixa 18 px raio 2 com borda de 2 px em on-surface-variant, marcada no primary; opção 20 px; interruptor do M3 52 × 32 com a bolinha de 16 (24 ligada, com o `check`); camada de estado de 40 px redonda |
| `.ods-choice-card` | cartão de escolha do Firebase (raio 8, `16px 20px`, com ícone e descrição desde 09/12/2026; escolhido no primary com o fundo a 8%; indisponível esmaecido): categoria, forma de pagamento, imagem ou desenho. Em grade, `.ods-choice-grid` |
| `.ods-metric-panel` | cartão de métricas do Firebase: cabeçalho com a legenda, os números do período e o gráfico com eixo e datas (Relatórios › Utilização) |
| `.ods-feature-card` | cartão de destaque (seção Cartão de destaque, no fim): o Como funciona do Aceite via WhatsApp (`.ods-howto`), os números de Relatórios, os envelopes do Início e o Incluído em todos os planos |
| `UiCard`, `.ods-panel` | cartão contornado do Firebase (12, contorno de 1 px, sem sombra), respiro de 24 (16 no celular); cabeçalho com título 16/24 500, a descrição e as ações (`.ods-card-actions`, botões de 36, sem aumentar a altura do cabeçalho); rodapé com as ações à direita. Botão de texto na ponta: o texto, e não a área dele, alinha com a borda do conteúdo. Frase no lugar da lista: `.ods-card-note` |
| `.ods-section-title` | título de seção dentro de cartão, janela ou painel (16/24 500), a seção separada por uma divisória com 24 px |
| `.ods-list-item` | linha de lista do M3 nas medidas do Firebase: 56 px, ícone de 20 ou avatar, texto 14/20 (`.ods-list-text`), detalhe 12/16 (`.ods-list-detail`) e o valor à direita (`.ods-list-value`); `--actions` com botões, que no celular descem para baixo do texto; `--top` com três linhas ou mais. Divisórias até a borda: `UiCard :padded="false"` ou, com respiro, `.ods-list--bleed` (também em tabelas) |
| `UiDetail` | par de rótulo e valor: `property` nas páginas (rótulo de 200 px e o valor ao lado, dentro de `.ods-properties`), `stacked` nas grades e o comum nos resumos |
| `.ods-detail-summary` | o único bloco preenchido dentro de cartões e janelas (surface-container-low, raio 8) |
| `.ods-dropzone` | área de soltar arquivos: tracejada, raio 16, o ícone num círculo primary-container; `--center` empilhada (Preparar, Verificar, imagem da assinatura) |
| `UiPageTabs`, `UiTabs` | abas do Firebase (40 px, só o texto, indicador de 3 px no primary, divisória embaixo); contador e bolinha de situação ao lado do rótulo |
| `UiDataTable`, `.ods-table` | tabela do Firebase dentro do cartão: cabeçalho com o espaço em cima e embaixo das linhas (10 px), linhas de 48 sem raio, hover a 4%, escolhida no primary-container a 50%. O nome que abre o item é `.ods-row-link` (no toque, a célula toda abre) e o ⋮ fica sempre à vista: a coluna do nome fica com o espaço que sobra em toda largura (`w-full max-w-0`, com reticências e a dica), as de texto livre têm um limite, e a da situação não quebra a linha, com largura própria para o motivo, quando há (23/12/2026) |
| `UiTableScroll` | a área em volta de uma tabela, que rola de lado (já vem no `UiDataTable`; numa tabela dentro de um cartão, no lugar de uma `div` com `overflow-x-auto`), com o foco do teclado enquanto há o que rolar (23/12/2026) |
| `UiFilterBar`, `UiFilterMenu` | a barra de ações de 56 px, no topo do cartão da lista: a busca, os filtros como chips do M3 com o nome dentro ("Situação: Todas") e os botões à direita, compactos de 32 com o texto de 14, como os das linhas da lista e da barra de lote (12/12/2026). Só o filtro fora do padrão (`defaultValue`) fica no primary-container |
| `UiChip`, `UiTogglePill`, `UiSegmented` | chips do M3 (32 px, raio 8, contorno `--outline-control`; `selected` no primary-container); `UiSegmented` como os botões segmentados do M3 (40 px, contorno, escolhido no primary-container com o `check`) |
| `UiBadge`, `UiStatus`, `UiCount` | selos de 24 px em pílula, 12/16 500, fundo da cor bem claro e texto na tinta da cor, sempre curtos ("Cancelada", com a data fora do selo); no `UiStatus`, quem falta em até 224 px, com "…" e a dica (23/12/2026) |
| `UiAlert` | callout do Firebase (raio 12, ícone 20, texto 14/20 500, tudo na tinta do contêiner); ações de texto no slot `action`; `prominent` (12/12/2026) para o aviso que abre uma tela, como o Aceite via WhatsApp no topo de Preparar: 16px 24px, contorno de 1 px na tinta a 24%, o ícone de 24 num círculo de 40 cheio e o título 16/24 |
| `UiModal`, `ConfirmDialog` | janela do Firebase: raio 16, `--surface`, elevação 4, título 20/28 500, o X de 40 no canto, texto 14/20, ações à direita; no celular, a folha inferior do M3 (raio 28 em cima). Em tela baixa (o teclado do celular aberto ou o aparelho deitado), a janela rola inteira, com o título e as ações, e o campo focado fica à vista (22/12/2026). Ao abrir, o foco vai ao campo com `autofocus`; ao fechar, volta a quem abriu. Enquanto há janela, painel ou gaveta do menu, a página de trás não rola (`lib/scrollLock.ts`, 23/12/2026) |
| `UiDrawer` | painel lateral modal do M3: cantos de 16 do lado de dentro, elevação 1, título 22/28, botão de fechar de ícone |
| `UiDropdown`, `UiRowMenu`, `.ods-menu` | o desenho do submenu do menu lateral (08/12/2026): raio 16, elevação 1, `12px 4px`, itens de 32 px (48 no toque) em pílula (`--shape-xl`), 14/20 400 (500 até 16/12/2026) em on-surface-variant, divisórias de 1 px; ícone de 20 só nas ações (⋮), e os menus da barra superior (conta, ajuda e perfil) só com o texto; o mesmo item nas listas dos seletores; nas buscas e nas sugestões do Nome do destinatário (22/12/2026), em duas linhas (`.ods-menu-item--double`, 56 px) |
| `UiToaster` | snackbar do M3: inverso, raio 4, 48 px, elevação 3, ação de texto no primary claro; acima das barras fixas de baixo e, no celular, dos botões da janela aberta (`useDialogFoot`, 23/12/2026) |
| `UiTooltip`, `v-tooltip` | dica simples do M3 (inverso, raio 4, 12/16, `4px 8px`) |
| `UiProgress`, `UiSpinner` | indicador linear de 4 px e circular do M3 (trilho no primary-container) |
| `UiMetricCard`, `StatCard`, `StatGrid` | o indicador do Início do Firebase: rótulo 14/20 500 e o número 26/32 500 em on-surface. Cor só quando pede atenção (`warning`, `danger`), com o ícone ao lado do rótulo; `StatGrid :columns` igual ao número de indicadores |
| `UiEmptyState` | ícone de 48 em on-surface-variant, título 16/24, texto 14/20 e a ação (como "Nenhum usuário para este projeto ainda") |
| `UiAvatar`, `UiIconAvatar` | círculos de 32/40 nos contêineres da paleta |
| `UiStepper` | passos do M3 (círculo de 24 no primary com o número 12/16 500, linha de 1 px) |
| `UiBulkBar` | barra de seleção (elevação 2, `--surface`, raio 12), centrada na área do conteúdo |
| `UiPagination` | "1–25 de 120" e os botões de ícone ‹ ›, como as tabelas do Firebase (o `meta` da lista leva `per_page`) |
| `.ods-fab` | botão flutuante estendido do M3 (56 px, raio 16, elevação 3): na assinatura, Iniciar, Próximo e, no último passo, **Assinar**, que abre a janela da assinatura |

Espaços: 24 px entre campos e 16 entre colunas (`space-y-6`, `gap-x-4 gap-y-6`), 36 de uma caixa de seleção a outra
(`gap-4`; 44 no toque, `pointer-coarse:gap-6`), 24 entre cartões e 16 entre indicadores.

Regras: as telas usam só os `Ui*` e as classes `ods-*`; nada de raio, sombra ou tamanho de fonte soltos fora da escala
(`rounded-[…]`, `shadow-[…]`, `text-[…]`). Foco, cursor e dicas continuam definidos uma vez (sem `focus:`,
`cursor-pointer` nem `title`).

## Ícones

Material Symbols Outlined (FILL 0, GRAD 0 e wght 300 desde 12/12/2026, no lugar dos 400 do console do Firebase: `WGHT` em `scripts/icons/material/extract.py`), nas telas web e no app do Android (o iPhone usa os SF Symbols desde 05/12/2026). O app do Android tem o peso 300 desde a versão 1.4.0 (16/12/2026), com os vetores gerados de novo.
`scripts/icons/map.json` liga o nome usado nas telas (o mesmo de antes: `Plus`, `Trash2`, `FileText`…) ao símbolo
(`add`, `delete`, `description`…); os desenhos ficam em `resources/icons/material-symbols/{20,24,48}` (tamanhos ópticos
20, 24 e 48, licença Apache 2.0 na pasta), extraídos da fonte variável oficial por
`scripts/icons/material/extract.py`. `node scripts/icons/build.mjs` gera `resources/js/icons/index.ts` (o componente
escolhe o tamanho óptico pelo `size`), os vetores de 24 dp do Android e, no iPhone, só a marca do WhatsApp. Marcas (WhatsApp, Apple)
seguem no Bootstrap Icons, e os PDFs também (os e-mails não têm ícones desde 11/12/2026). Tamanhos: 18 nos botões, chips e links com texto; 20 ao
lado do texto 14/20 (menus, listas, avisos e resultados da busca) e no botão só de ícone das linhas densas
(32 px); 24 no menu lateral e na lupa das buscas (12/12/2026), nos botões de ícone de 40, nas barras e na seta dos seletores.
Nos menus, listas e avisos o Firebase usa 24: aqui são 20, porque 24 pesava ao lado do texto de 14. 16 só ao lado de texto 12/16; 48 nos estados vazios, com o desenho próprio de 48 (`grandes` em `map.json`).

## Apps do celular

Desde 16/12/2026 (decisão do dono, no lugar do Material 3 próprio do Android de 04/12/2026 e do Liquid Glass do iPhone
de 05/12/2026) as telas dos dois apps são refeitas **no layout do app web**: o mesmo menu lateral, agora como uma gaveta
no estilo do app do Claude, o mesmo cabeçalho único com os botões nos mesmos lugares, as mesmas páginas (Início,
Envelopes, envelope, Preparar, Notificações, Configurações) e os mesmos papéis de cor de `resources/css/palette.css`,
claro e escuro, sempre com a composição nativa de cada plataforma (Jetpack Compose com o Material 3 no Android, SwiftUI
no iPhone). Só o app do cliente: nada do Superadmin. Núcleo de rede, modelos, regras e a sessão do Firebase (Fase 3) não
mudam (`ios/ODSignCore`, `android/core`).

**Cores (os dois apps).** Os papéis de `palette.css`, claro e escuro pelo tema do aparelho: primary `#2f4be3` (nos dois
temas, só como fundo no escuro), primary-container `#d2e4ff`/`#1b4975` com a tinta `#1b4975`/`#d2e4ff`, texto e traço no
primary pelo `--accent-600` (`#2f4be3`/`#a1c9fd`), canvas `#f7f9fd`/`#101416` (fundo das telas e da barra superior), card
`#ffffff`/`#181c1f` (cartões, gaveta, folhas e janelas), surface-container-low/sem sufixo/high/highest
(`#f1f4f7` `#eceef1` `#e6e8ec` `#e0e3e6` / `#1c2023` `#272a2d` `#323538` `#363a3c`), on-surface `#181c1f`/`#e0e3e6`,
on-surface-variant `#41484d`/`#c0c7cd`, outline `#71787e`/`#8b9297` (campos), outline-control `#c0c7cd`/`#41484d` (botão
contornado, chip, área de envio), outline-variant `#e6e8ec`/`#41484d` (linhas) e as situações
(cor, contêiner e tinta: danger `#ba1a1a` `#ffdad6` `#93000a`, success `#236a4c` `#aaf2cb` `#005236`, warning `#825500`
`#ffddb2` `#624000`, info `#0b61a4` `#d2e4ff` `#00497f`; no escuro, os da seção Cores). Nada fora deles (o selo da marca
`#098356` só no logotipo). Tipografia: Google Sans Flex no Android (a TTF oficial, em sp), SF Pro com Dynamic Type no
iPhone. Ícones: Material Symbols do gerador no Android (peso 300), SF Symbols em contorno no iPhone (o `paperplane.fill`
do Enviar documento é o único preenchido, como o `SendFilled` do web).

**Cabeçalho único.** Uma barra só em todas as telas da conta, no canvas, sem título, como a barra do web abaixo de
1024 px: à esquerda o botão **Menu** (abre a gaveta) e o símbolo do ODSign; nas telas empilhadas (envelope, histórico,
busca, notificações, uma seção de Configurações) a seta **Voltar** no lugar do Menu. À direita, nesta ordem: **Pesquisar**
(lupa), **Notificações** (sino com o número de não vistas; abre a página Notificações) e o **perfil** (avatar de 32 no
botão de 40, abre o menu do perfil: o nome e o e-mail no topo, Meu perfil, Segurança, Notificações, Central de ajuda e
Sair). Botões de ícone de 40 (48 de toque), ícones de 24. O título da página fica no conteúdo, como o `UiPageHeader`
(24/32 400; a descrição 14/20 em on-surface-variant; as ações na altura do título ou logo abaixo no celular), com 16 de
respiro lateral.

**Gaveta lateral (o menu lateral do web, no estilo do app do Claude).** Abre pelo Menu e pelo arrasto na página, fecha
no fundo escurecido, no arrasto, no voltar e ao escolher um item. Largura de 85% da tela até 320, no card, de ponta a
ponta (por baixo das barras do sistema). Nos dois apps a página desliza para a direita junto com a gaveta, acompanha o
dedo e escurece na mesma medida, como no app do Claude; escolher um item fecha a gaveta e só então troca a página.
Itens (16/12/2026, `docs/modulos/app-menu-e-configuracoes.md`): os do menu lateral do site, na mesma ordem. De cima para baixo:
logotipo do ODSign (28 de altura); **Enviar documento** (botão preenchido em pílula na largura toda, com o ícone de
enviar preenchido; só para quem envia); **Início**; **Envelopes**, com as situações do site abrindo na própria lista
(Todos, Rascunhos com o número, Em curso, Concluídos) e as pastas da pessoa; **Aceite via WhatsApp**; **Plano e
cobrança** (só o administrador; abre a página do site); **Modelos**, **Contatos** e **Relatórios** (fora do plano, com o
cadeado e o nome do plano); itens de 48 em pílula, ícone de 24 a 12 do texto 14/20, o da página atual no
primary-container com a tinta dele; no pé, acima de uma linha, **Configurações** e a conta (avatar de 32, o nome 14/20
500 e a empresa ou o papel 12/16), que abre Meu perfil. Sem os Recentes (16/12/2026).

**Celular estreito e letra grande no Android** (22/12/2026). Nenhum texto do app aparece cortado em 360 dp nem com a letra do
aparelho a 200% (`LargeTextTest`); reticências, só no que é da pessoa (assunto, nomes, conta) e na dica da busca. O botão quebra a
linha e cresce; Descartar e Enviar ficam lado a lado enquanto couberem e, senão, um embaixo do outro, com o Enviar por último
(`ActionPair`); os botões segmentados perdem os ícones e, se ainda não couberem, viram uma lista de escolha; o prazo do envelope
desce uma linha (`isTight`: menos de 400 dp ou letra acima do normal); as iniciais do avatar e o número do sino não crescem
(`inFixedShape`). De 400 dp para cima, com a letra no tamanho normal, o desenho é o de sempre.

**Páginas.**
- **Início** (o do site de 16/12/2026, sem a ordem nova de 24/12/2026): "Boas-vindas, Nome"; para o administrador com limite, o uso do mês no callout do
  `.ods-plan-banner` sem botão (contêiner do primary, raio 12, o ícone num círculo cheio, "**3** de 5 envelopes usados
  neste mês" e o indicador; âmbar a partir de 80% e vermelho no limite); a **área de envio** (`.ods-dropzone`: tracejada em
  outline-control, raio 16, o ícone de envio preenchido num círculo do primary-container, **Enviar documentos** 22/28 e
  "Toque para escolher os documentos"), que abre a escolha dos arquivos e, com eles, Preparar; **Visão geral** (título
  20/28 com o ícone de 24) em cartões de destaque (`.ods-feature-card`: contêiner do primary, raio 12, o ícone de 20 num
  círculo de 40 no card, o nome 14/20 600 e o número à direita): Aguardando outras pessoas, Rascunhos e Concluídos (6
  meses), que abrem a lista; **Acesso rápido**: Todos os envelopes, Notificações e Verificar autenticidade; **Aguardando você**
  (cartão de conteúdo com a lista: avatar, assunto, "De Fulano · há 2 h" e **Assinar**; a partir de 5, **Ver todos** no
  título, que abre a lista da situação). Sem os Últimos envelopes
  (16/12/2026).
- **Envelopes**: o título é a situação escolhida; a busca em pílula de 40 (surface-container-high, lupa à direita) e a lista
  num cartão (assunto 14/20 500, destinatários, o chip da situação, quem falta e o prazo; o indicador de progresso só em
  curso); puxar para atualizar e as páginas sob demanda.
- **Envelope** (como o `Show.vue`): o título é o assunto, com o chip da situação e a linha de quem enviou; a ação principal
  no topo (**Assinar** quando é a vez da pessoa; **Reenviar** em curso para quem gerencia; **Baixar** concluído); avisos de
  anulado, recusado e expirado no callout; cartões **Documentos** (prévia), **Destinatários** (avatar, nome, contato,
  forma de envio e autenticação, a etapa e o chip), **Mensagem**, **Documentos assinados** (baixar e compartilhar o
  assinado, o original e o pacote), **Provas** (SHA-256 e carimbo do tempo) e, no menu ⋮ do topo, **Histórico** e
  **Anular envelope** (com o motivo).
- **Enviar documento** (Preparar, `FocusLayout`): tela cheia por cima, com a barra de 64 (X que pede para descartar e o
  título) e, embaixo, a barra fixa com **Descartar** e **Enviar para assinatura** (ícone de enviar preenchido); conteúdo em
  cartões: **Documentos** (a área de envio enquanto vazia; depois a lista com a lixeira e a faixa **Adicionar mais
  documentos**, com arquivo, digitalização e fotos), **Destinatários** (um cartão com a lista: ordem, nome, contato, forma
  de envio, papel e autenticação; **Adicionar destinatário**; **Seguir a ordem da lista**) e **Mensagem** (assunto e
  mensagem); as conferências antes de enviar num callout de erro. O destinatário abre numa folha no iPhone e na tela
  cheia por cima no Android (Nome; Forma de envio em
  botões segmentados; e-mail ou celular; Papel; Forma de autenticação em lista com uma escolha, as indisponíveis fora;
  **Pedir CPF/CNPJ**; contatos e recentes para preencher; Remover).
- **Notificações**: o título, as abas de página do M3 (**Todas** e **Não lidas**, só o texto, alinhadas à margem) e o menu
  ⋮ (Marcar todas como lidas, Excluir lidas); avisos em linhas com o ícone no círculo cinza-claro, o título, o texto, o
  quando e o ponto de não lida; lida, não lida e Excluir pelo gesto e pelo toque longo, sempre com a confirmação antes.
- **Configurações** (as seções do web que a API do app tem): **Meu perfil** (o nome, a troca do e-mail de login pelo
  código e o celular só leitura), **Segurança** (Alterar senha, a verificação em duas etapas completa e o bloqueio pela
  biometria),
  **Notificações** (as do aparelho e o atalho para as do sistema), **Ajuda e informações** (Central de ajuda, Termos de
  uso, Política de privacidade e a versão), **Sair** e **Excluir minha conta**.
- Modelos, Contatos, Relatórios e Aceite via WhatsApp: `docs/modulos/app-menu-e-configuracoes.md`.
- Boas-vindas na tela inteira (o fundo do topo do site de ponta a ponta), com as opções de entrar num painel embutido
  embaixo, colado nas bordas e passando por baixo da barra do sistema (Primeiros passos e Já tenho uma conta dão lugar,
  no mesmo painel, ao Google, à Apple no iPhone, ao e-mail e aos termos), sem folha por cima.
- Entrada (Entrar, Criar conta, senha nova, duas etapas e o Google): o `AuthLayout` do web no celular (o
  logotipo, o ícone num círculo do primary-container, o título 24/32 centrado, o subtítulo, os campos contornados e as
  ações no pé), com as telas de código no desenho das contas do Google (caixas do código, **Reenviar código** com a
  contagem e **Tentar de outra forma**). Acesso suspenso e o bloqueio pela biometria no mesmo desenho.

Componentes: cartões de conteúdo no card, **sem borda** (24/12/2026: todo bloco branco direto na página, como o da tela de
entrada, a área de envio do Início inclusive), com raio 12 e sem sombra; o contorno fica só dentro de um bloco branco (a
área de envio tracejada de Preparar, as sugestões de contatos); botões em pílula de
40 (preenchido no primary, tonal no primary-container, contornado em outline-control, de texto); campos contornados de 56
com raio 4 e o foco de 2 no primary; chips da situação em pílula de 24 com o contêiner e a tinta da situação; callouts de
raio 8 (contêiner e tinta); folhas e janelas de raio 28 no card; avatares nas quatro cores do web (contêiner do primary,
verde, azul médio e neutro). Detalhes por plataforma: `docs/modulos/app-android.md` e `docs/modulos/app-ios.md`.

# Regras do app (cores, marca, tipografia, ícones, celular e interação)

> Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

## Simplicidade e organização das telas

Simplicidade (decisão de 15/11/2026; organização revista em 17/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas. Menu lateral curto (Início, Envelopes com as situações e as pastas no submenu e o contador de **Aguardando você**, Aceite via WhatsApp (12/12/2026), Plano e cobrança (12/12/2026, só para o administrador, logo abaixo do Aceite via WhatsApp; segue também em Configurações), Modelos, Contatos, Links curtos (25/12/2026, só com a funcionalidade ligada), Relatórios e Configurações, sem títulos de bloco, na ordem Meu perfil (dados pessoais, celular e medição de anúncios), Assinatura, Segurança, Dados da empresa, Notificações, Plano e cobrança (item próprio do menu de 03 a 08/12/2026), Usuários e API e automações (desde 28/11/2026; as da empresa só para o administrador); contadores da prop compartilhada `envelopeCounts`); as situações dos envelopes (Todos · Rascunhos · Em curso · Concluídos; Aguardando você e Expiram em breve saíram do menu em 12/12/2026 e seguem pela URL, que o Início e a Visão geral abrem) ficam no submenu de Envelopes do menu lateral, com o contador de Rascunhos, acima das pastas e de Nova pasta, e o título da lista diz a escolhida (12/12/2026, no lugar das abas); as visões de Modelos são abas no topo da página (`UiPageTabs`); com texto na busca, a lista procura em qualquer data; a situação mostra "1 de 3" e "Falta Ana e mais 1" (`Presenter::waiting`, só nas telas do app); na página do envelope, quem falta, **Lembrar** (`EnvelopeService::remind`, só a pessoa) e **Copiar link de assinatura**; o Início tem, abaixo da saudação, uma linha com a área de envio, a **Visão geral** e o **Acesso rápido** em 3 colunas da mesma altura (12/12/2026; a Visão geral e o Acesso rápido sem cartão, com o título 20/28 e o ícone de 24 e cada item no cartão de destaque (`.ods-feature-card` com `.ods-home-link`: o ícone num círculo branco, o nome 14/20 600 e o número à direita na Visão geral, sem Expiram em breve desde 12/12/2026); a área de envio alinhada aos blocos, abaixo dos títulos; no tablet, a área de envio na linha toda e os dois cartões lado a lado; no celular, um embaixo do outro; na coluna estreita, a área de envio empilha o ícone, o texto e o botão, centrados), depois **Aguardando você**, com **Primeiros passos** à direita (sem os **Últimos envelopes** desde 12/12/2026; nos apps eles seguem); a área de envio (04/12/2026, no lugar dos atalhos Enviar documento, Usar modelo, Escolher arquivo, Contatos e Relatórios; `.ods-dropzone`: tracejada, raio 16, o ícone de envio num círculo primary-container, desde 12/12/2026 o título **Enviar documentos** (24/32) e a frase "Clique aqui ou arraste os documentos" ("Toque para escolher os documentos" no toque), sem os formatos, o limite e o **escolher no computador**; o bloco inteiro é um botão que abre a escolha dos arquivos, sem o **Enviar documento** dentro, e com o mouse, o foco ou arrastando o traço vai ao primary (com o mouse, o fundo segue branco) o círculo do ícone ganha um tom e a seta sobe 3 px e para; arrastando, ela flutua devagar (`.ods-dropzone--button`, desde 24/12/2026 sem halo nem pulso); soltar ou escolher os arquivos já começa o envelope com eles), **Primeiros passos** (some ao concluir ou em Dispensar, `users.onboarding_dismissed_at`) e, para o administrador, a faixa do plano só quando importa (desde 02/12/2026 na largura toda, acima da saudação; desde 04/12/2026 o callout do Firebase, `.ods-plan-banner` em `workspace.css`: o contêiner da cor com raio 12 e respiro de 24, o ícone num círculo cheio, o texto todo na tinta do contêiner, com a data e os dias que faltam, a contagem e o indicador linear do uso do mês na cor da faixa, e o botão **Ver planos**; azul no normal e tudo em âmbar em aviso, com o uso em âmbar a partir de 80% e em vermelho no limite; no celular o botão desce na largura toda). Glossário: Excluir (nunca Eliminar; desde 02/12/2026 sempre de vez, com confirmação antes dizendo que não dá para desfazer, sem Lixeira, Restaurar nem Arquivar), Situação (nunca Estado), Duplicar, Código (das formas de autenticação; o token de API segue token), Comprovante. Na assinatura, o termo de uso é aceito ao selecionar Assinar (ou ao enviar os documentos pedidos), com a frase e o link do termo ao lado do botão: sem a janela "Antes de começar" (o servidor segue exigindo `consent_at` antes de CPF, câmera, documentos pedidos e conclusão). Em Preparar, os documentos ficam numa lista (nome inteiro, ordem e lixeira; a área de envio vira uma faixa depois do primeiro; desde 12/12/2026 as duas no desenho da do Início, `.ods-dropzone--button`: o bloco inteiro abre a escolha dos arquivos, sem o botão Carregar nem os formatos e o limite, com **Enviar documentos** e "Clique aqui ou arraste os documentos" (o bloco de 180 px, no lugar dos 230) e, na faixa, **Adicionar mais documentos**, `.ods-dropzone--compact`; o Word fora do plano segue avisado com o nome do plano) e o cartão do destinatário mostra só nome, forma de envio, **Papel** (o antigo Tipo entrou nele: "Só recebe uma cópia" e "Só visualiza"; "presencial" só pela API) e forma de autenticação, numa grade de duas colunas alinhadas (no celular, uma coluna, com o e-mail ou celular embaixo da forma de envio); desde 28/11/2026 o cartão tem duas colunas (uma no celular): à esquerda Nome, Forma de envio com o e-mail ou o celular e Papel; à direita a Forma de autenticação em lista (`AuthMethodList`: Autenticação padrão e Autenticação avançada, em caixas de seleção, várias por pessoa); embaixo, uma linha sempre visível, sem "Mais opções", com **Adicionar aos contatos**, **Pedir CPF/CNPJ**, **Rubricar todas as páginas** e o botão **Solicitar documentos em arquivo** (os pedidos em `UiBadge` embaixo e, depois, o código de acesso; a mensagem privada por destinatário saiu do app no mesmo dia); a cota de WhatsApp e SMS só aparece quando alguém usa o canal; lembretes e expiração são uma linha com o resumo ao lado da Categoria (**Alterar** abre a janela; os lembretes vêm ligados por padrão nos envelopes novos, `reminders.enabled` da conta; a Categoria é filtro da lista e coluna do CSV). Na correção, quem já assinou aparece resumido, e o envelope **A corrigir** tem a pílula própria (sem "Aguardando") e **Continuar correção** no topo da página (na lista, **Corrigir**). Na assinatura, um aviso no topo e uma frase na barra dizem tudo o que vem depois de Assinar (no celular, a barra é compacta e o botão fica só nela); os passos (documentos, CPF) abrem só quando faltam e seguem sozinhos para a confirmação final, que leva a rubrica junto.

Exclusão definitiva (decisão de 02/12/2026): acabaram a Lixeira, o soft delete, o **Restaurar**, o **Desfazer** de exclusões e o **Arquivar** em todo o app. O botão é sempre **Excluir** e apaga de vez, com a confirmação antes (`ConfirmDialog` + `useConfirm`) dizendo que não dá para desfazer; nenhuma lista tem aba ou pílula Lixeira. Vale para envelopes e modelos (qualquer envelope, inclusive concluído, sai com documentos, trilha, provas e arquivos, e a confirmação sugere baixar antes; em curso, anule antes), pastas, contatos, usuários da conta (Configurações › Usuários: os envelopes, modelos e pastas de quem sai passam para quem excluiu), webhooks, notificações (**Excluir** e **Excluir lidas** no lugar do Arquivar e da aba Arquivadas) e, no Superadmin, contas, usuários, planos, cupons e parceiros (`docs/superadmin.md`). Serviço central: `App\Services\Erasure`; o que sai só volta pelo backup (`docs/backup.md`). O "Desfazer" do toast continua só nas ações que têm volta (como marcar notificações como lidas).

## Cores

Cores (08/12/2026): só os papéis do M3 de `resources/css/palette.css`, com os tons do M3 (algoritmo HCT). O `--primary`
não muda: é o ultramar `#2f4be3` nos dois temas (já é o tom 40, o do primary claro do M3). Os tons derivados usam um
matiz azul, e não o do ultramar, que fica lilás nos tons claros (escolha do dono no mesmo dia).

| Paleta (matiz/croma) | Papéis | Claro (tom) | Escuro (tom) |
|---|---|---|---|
| primary 255/36 | `--primary-container` · `--on-primary-container` | `#d2e4ff` (90) · `#1b4975` (30) | `#1b4975` (30) · `#d2e4ff` (90) |
| primary 255/36 | `--accent-600` (texto, foco, traços) | o próprio `--primary` | `#a1c9fd` (80) |
| neutral 235/5 | `--canvas` · `--card` | `#f7f9fd` (98) · branco (100) | `#101416` (6) · `#181c1f` (10) |
| neutral 235/5 | `--surface-container-low`, sem sufixo, `-high`, `-highest` | 96, 94, 92, 90 | 12, 17, 22, 24 (um degrau acima do M3, porque o cartão ocupa o 10) |
| neutral e neutral-variant 235/8 | `--on-surface` · `--on-surface-variant` | 10 · 30 | 90 · 80 |
| neutral-variant 235/8 | `--outline` · `--outline-control` | 50 · 80 | 60 · 30 |
| neutral 235/5 (claro) e neutral-variant (escuro) | `--outline-variant` (linhas e cartões) | `#e6e8ec` (92; o M3 pede o 80) | 30 |
| error 25/84, success 164/36, warning 75/48, info 255/48 | cor (`-600`) · contêiner (`-100`) · texto no contêiner (`-ink`) | 40 · 90 · 30 | 80 · 30 · 90 |

As linhas e o contorno dos cartões usam, no claro, o tom da paleta mais próximo do console do Firebase, que põe preto a
10% (escolha do dono em 08/12/2026); no escuro, o do M3. Contorno que identifica um controle nunca usa esse tom, porque
sumiria: botão, chip, filtro e cartão de escolha ficam no `--outline-control`, e os campos, no `--outline`.

Sobre a cor de situação cheia, o texto é `--destructive-foreground` ou `--warning-foreground`, nunca branco fixo (no
escuro a cor é clara). No escuro, o ultramar só entra como fundo: em texto, foco e traços finos use `--accent-600`, porque
ele não chega a 3:1 sobre o cartão escuro. Também no escuro, o que flutua (menus, listas, submenu, calendário, barra de
seleção, janelas e painéis) sobe um tom sobre o cartão, como no M3: `--floating` (17) no lugar da superfície e
`--floating-container` (22) nos blocos e nos menus abertos dentro de uma janela (08/12/2026). Na impressão valem sempre as
cores do claro (a paleta escura fica em `@media not print`). Texto de situação sobre a superfície usa a cor (`-600`); a
tinta (`-ink`) só vale dentro do contêiner (`-100`). A câmera do documento pessoal e da selfie mantém as cores de antes
(`.ods-camera`). Nas telas, use as classes do Tailwind de `resources/css/theme.css` (`bg-canvas`,
`text-on-surface-variant`, `border-outline-variant`, `border-outline-control`, `bg-primary-container`; os nomes antigos `ink-*`, `accent-*`,
`surface*` continuam valendo). Na trilha em PDF e nos e-mails, os hex de `tokens.json`; exceção: o "G" do `GoogleIcon`,
nas cores do Google. A paleta padrão do Tailwind foi removida (`--color-*: initial`). Não use hex soltos nem `bg-[#...]`.
Links usam `primary`.


Exceção (23/12/2026): os esquemas de cores do terminal da CLI do Superadmin ficam em `resources/js/lib/cli/themes.ts`, com hex, porque são
as 16 cores que os programas pedem. A moldura dela (`ods-cli-*`, `resources/css/cli.css`) segue os papéis de sempre.

## E-mails

E-mails: um único layout em `resources/views/mail/envelope.blade.php` + versão texto, montado por `App\Mail\EnvelopeNotification` (modelo = `icon`, só para a campanha do link do site, `heading`, `lead`, botão ou `code`, `fromName`, `messages`, `details`, `note`). Desde 11/12/2026 (template v2, no lugar do v1.1 de `docs/identidade-visual/08-email`), corporativo e minimalista: fundo cinza bem claro (`#F7F7F8`, `apoio.fundoEmail` de `tokens.json`, só no e-mail), logotipo de 120 px à esquerda, um cartão branco com borda de 1 px na linha (`#E4E3E4`, raio 8, respiro 40) com o título 22/30 em nanquim, a frase de apoio em grafite e o botão no ultramar com texto branco (raio 6), o único elemento em cor; abaixo de uma divisória, o remetente, o texto, as mensagens em caixa cinza (`#F7F7F8` com borda, raio 6) e os detalhes em linhas separadas pela linha de tabela; código numa caixa cinza com algarismos tabulares; segurança e rodapé só em texto (sem o símbolo), em grafite 12/18. Sem fundos escuros e sem ícones: a única imagem é o logotipo (ou o PNG enviado no Superadmin). Os PNG antigos de `public/email/icone-*.png` e `simbolo.png` ficam no servidor só para os e-mails já enviados. Inter com a Arial de reserva. Novos e-mails passam por `Notifier` (ou `Notifier::plain(..., options)`), nunca outro layout. Tabelas e estilos inline com hex da paleta (exceção à regra de tokens, e-mail não lê CSS do app). Palavra longa (assunto que é nome de arquivo, nome ou e-mail sem espaço) quebra dentro do cartão, que cabe em 390 px (22/12/2026).

## Marca

Marca (identidade visual v2, `docs/identidade-visual`): o nome se escreve sempre **ODSign** (O e D maiúsculos; nunca
"OdSign"); o nome de Configurações gerais entra nos textos por `App\Support\Brand`;
logotipos oficiais em `public/brand` (nunca redesenhar com a fonte): `AppLogo` usa a horizontal em cor nos fundos claros,
a negativa nos escuros, só o símbolo onde `name=""` (menu recolhido e barra superior do celular, também no Superadmin) e a
horizontal oficial com selo no Superadmin, com a versão negativa no escuro. Favicon SVG,
ícones instaláveis e manifesto ficam em `public/`, com o Ultramar na cor do tema. Logotipo/favicon enviados em Superadmin
› Configurações gerais substituem os oficiais. As formas das telas são as do Material 3 (seção Tokens); nos e-mails, todo
objeto arredondado tem o mesmo raio nos quatro cantos (cartão 8, botão e caixas 6, desde 11/12/2026; o logotipo leva
`?v=` do conteúdo no endereço por `EnvelopeNotification::image`); a trilha em PDF não tem caixas nem cartões desde 02/12/2026.


## Avatares

Avatares: pessoas usam `UiAvatar` (foto de perfil `avatar_url` ou iniciais); contas usam `UiIconAvatar` com `Building2` e planos com `Package`. Sempre `:color-index` = id da entidade e tamanho `md` em todas as listas (`sm` só fora de listas: menu do cabeçalho, chip). As quatro cores vêm da paleta (contêiner do primary, verde, azul médio e neutro; `.ods-avatar[data-color]`), nunca de tons fora dela.

## Tipografia

Google Sans Flex (23/12/2026, no lugar da HubSpot Sans: fonte variável, licença OFL, do pacote
`@fontsource-variable/google-sans-flex` na web e a TTF oficial sem alteração no app do Android; o iPhone segue com a SF Pro
do sistema desde 05/12/2026) em todo texto do app, do Superadmin, da assinatura e das páginas
públicas, com a escala do M3 da seção Tokens (`--type-*` e as classes do Tailwind de `theme.css`: `text-sm`
14/20, `text-base` 16/24, `text-2xl` 24/32…; `font-semibold` = 500 e `font-bold` = 600, sem caixa-alta nem espaçamento
extra entre letras nos rótulos). Roboto Mono em códigos (`font-mono`). `tabular-nums` só onde os números precisam se
alinhar (colunas à direita, resumos de valores, contagens que mudam e o código de verificação): solto no texto, ele afasta
os algarismos. Milhares sempre com o ponto (`toLocaleString('pt-BR')`). E-mails seguem com Inter e Arial de reserva e os
PDFs com Arial (`App\Services\Pdf\PdfFont`); manuscritas só na assinatura digitada.


## Ícones (resumo)

Material Symbols Outlined nas telas e no app do Android (SF Symbols no iPhone desde 05/12/2026; seção Ícones: mapa, tamanhos ópticos e o comando de geração), sempre
pelos componentes de `@/icons`; marcas no Bootstrap Icons; PDFs no Bootstrap Icons em contorno; e-mails sem ícones (11/12/2026).


## Foco, cursor e tooltips

Foco único do M3, definido uma vez em `resources/css/app.css`: contorno de 2 px no primary, afastado 2 px, só no foco
por teclado (`:focus-visible`), em botões, links, itens de menu e de lista; os campos mostram o foco na própria borda
(2 px primary por dentro, com o rótulo no primary). O modo de cores forçadas usa o destaque do sistema. Os seletores
alinham a lista às bordas do campo. A seleção múltipla mantém as opções abertas e indica a seleção parcial em **Marcar
todos**. Não use `focus:` nos componentes.

Cursor: mãozinha em tudo que é clicável e "não permitido" quando desabilitado, definido uma vez em `resources/css/app.css`;
não adicione `cursor-pointer` nos componentes.

Tooltips: a dica simples do M3 (superfície inversa, raio 4, 12/16) em `resources/js/lib/tooltip.ts`. Use a diretiva
`v-tooltip` (`.truncated` para texto cortado, `.bottom` para abrir abaixo, `.right` à direita, como no menu lateral
recolhido, `.left` à esquerda) ou `<UiTooltip>` em botões desabilitados; não use o atributo
`title` como dica.


## Celular e layout responsivo

Abaixo de 1024 px o menu abre como gaveta modal do M3, com o fundo escurecido. A navegação fecha com Escape, no X, no fundo escurecido, ao mudar de página ou ao abrir outro painel. O foco retorna ao botão Menu. A busca abre pelo ícone na barra superior. No desktop, a preferência de menu recolhido é compartilhada pelas duas áreas e a lateral passa a 68 px. Os rótulos completos continuam disponíveis pelo teclado e pelo leitor de tela.

Nenhuma página rola de lado de 320 px em diante, em nenhum tamanho de texto do app (23/12/2026). Link, e-mail ou nome sem espaço quebra na linha (`overflow-wrap` no `body`), e os números de Relatórios (`.ods-feature-numbers`) ocupam menos colunas quando o nome não cabe.

**Início do site** (24/12/2026, `Home.vue`, `HomeEnvelope.vue`, `HomeController`), na ordem do trabalho: a área de envio numa faixa baixa, com o tracejado e o fundo um pouco mais escuro que o da página, com três cartões empilhados em cima (o do envio na frente, no primary) e o texto embaixo, no centro (com o mouse, o foco ou o arquivo por cima, a pilha se abre em leque e mostra as faíscas da IA e o WhatsApp; sem a IA na conta, o documento no lugar das faíscas: `.ods-dropzone-fan`), e **Uso e consumo do plano** ao lado a partir de 768 px (`HomeUsage.vue`; quem não é administrador vê o bloco com o cadeado no lugar dos números, que nem saem do servidor; abre Plano e cobrança: os envelopes do mês e, embaixo, quanto custam até agora no Pague pelo uso e no excedente, ou a barra do limite no plano fixo); **Precisa de você (N)**, com o que falta a pessoa assinar (**Assinar**) e, do que ela enviou, o convite que não chegou (**Resolver**, que abre o envelope) e o prazo que acaba em 7 dias (**Lembrar**); **Em andamento**, com os perto do prazo primeiro; **Últimos envelopes**, sem os rascunhos, ao lado de Em andamento quando os dois cabem (`.ods-home-pair`, a partir de 800 px de coluna). Embaixo de Em andamento, na mesma coluna, **Precisa de ajuda?**, com 3 artigos da central (`HomeController::ARTICLES`, com o título que eles têm lá) e **Abrir central de ajuda**, em outra aba; com `DOCS_DOMAIN` vazio, o bloco some. Sem modelos nem números no fim da página: eles ficam em Modelos, Envelopes e Relatórios. Nas três listas, cada envelope é um cartão de destaque, como os números de Relatórios (`HomeEnvelope.vue`: o ícone da situação, de 24, num círculo de 44 na cor do selo, e o selo e a ação à direita), direto no fundo da página, sem cartão branco atrás. Até 5 por lista e nenhum envelope em duas. Em andamento e Últimos envelopes vazios mostram uma ilustração (`HomeIllustration.vue`, em SVG, só com os papéis de cor) no `UiEmptyState`; Precisa de você só aparece quando há algo. Lembrar só aparece com uma pessoa na vez. Sem Primeiros passos: a conta nova vê a mesma página. As listas são da conta toda para quem a vê em Envelopes (`Envelope::visibleFor`).

Em 390 px as colunas do início se empilham. Abas rolam dentro da própria faixa, com a aba ativa à vista. Tabelas ocultam as colunas secundárias e repetem as informações essenciais sob o nome. A rolagem de tabelas largas fica no contêiner. O rodapé de `UiModal`, `UiDrawer` e `UiCard` empilha os botões no celular, com a ação principal acima de Cancelar. A página de detalhe do envelope mantém as ações de envio e assinatura junto do documento. Em Preparar (`FocusLayout`), abaixo de 640 px, as ações do fluxo (Descartar e **Enviar para assinatura**, **Enviar correções** ou **Salvar modelo**) saem do cabeçalho para uma barra fixa compacta embaixo, na zona do polegar, com a principal por último e na largura que sobra (desde 20/11/2026, revisão "App dos clientes").

Interruptores de preferência (Medição de anúncios, Notificações) salvam a cada mudança, uma gravação por vez (o toast igual substitui o anterior), sem botão Salvar. A margem lateral é a mesma na página, nos cartões e nos painéis (16 px). Datas dentro de frases com `formatDateTime` ("em 11/11/2026 às 10:17"); a barra " | " só em tabela. Páginas de detalhe do Superadmin usam `SuperadminLayout` com `back` (link de voltar no lugar do título da seção); lista → detalhe na mesma página com `useTabUrl(..., { push: true })`, para o Voltar do navegador voltar à lista.

## Cartão de destaque (12/12/2026)

`.ods-feature-card` (components.css), o desenho de **Incluído em todos os planos**, vale para todo cartão de destaque do app:
o **Como funciona** do Aceite via WhatsApp, os números de Relatórios, os cartões
de escolha (`.ods-choice-card`) e os incluídos do plano. Fundo no contêiner do primary, sem contorno nem sombra, raio 12,
12 px de respiro, o ícone de 20 num círculo de 40 na superfície (na tinta do contêiner) a 12 px do texto, o título 14/20
600 (`.ods-feature-card-title`; nos números, `.ods-feature-card-value` 24/32) e o texto 12/16 em on-surface-variant; o que
é link escurece um pouco com o mouse; grade `.ods-feature-grid` (1, 2 e 3 colunas). No cartão de escolha, o escolhido ganha
um anel de 2 px no primary e o indisponível vai ao surface-container. Os cartões de conteúdo (`UiCard`, com formulários,
tabelas e listas) seguem brancos e contornados. Itens do menu lateral no peso 400 (14/20), no lugar do 500.

Ícone de envio de arquivo (12/12/2026): o **Upload 2** preenchido (`UploadFilled`, `upload_2` com FILL 1) em toda área de envio e botão de carregar das telas web (Início, Preparar, Aceite via WhatsApp, envio em massa, verificação, assinatura, documentos pedidos e certificado do selo), no lugar do `cloud_upload` e do `upload`; no Android também desde 16/12/2026 (o iPhone usa o símbolo equivalente dos SF Symbols).

Logotipo do menu lateral do app (12/12/2026): 32 px de altura (`AppLogo size="xl"`; a barra do celular segue com 28), centrado na largura do menu, 6 px abaixo do meio da faixa de 54 px e com 12 px a mais até o **Enviar documento**; na gaveta do celular, à esquerda com o botão de fechar à direita.
