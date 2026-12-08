# Design system do ODSign

Desde 04/12/2026 o app web (app, Superadmin, assinatura e páginas públicas) e o app do Android usam o
**Material Design 3** (https://m3.material.io) espelhado nos componentes do **console do Firebase**
(`console.firebase.google.com`, medido em 04/12/2026 no projeto `odsign-76992`). Do design anterior (preset shadcn-vue
Luma, Inter, Lucide) fica **só o `--primary`**, o ultramar `#2f4be3`: desde 08/12/2026 as outras cores do app web também
são os papéis de cor do M3 (`resources/css/palette.css`, claro e escuro; seção Cores). Os apps do celular seguem com as
cores de antes. Formas, tipografia, elevação, estados, componentes, layout e ícones seguem as tabelas abaixo.
O app do iPhone segue o Liquid Glass do iOS 26 desde 05/12/2026 (seção Apps do celular).

Arquivos: papéis de cor do M3 em `resources/css/palette.css`, os demais tokens do M3 em
`resources/css/tokens.css`, tema do Tailwind em `resources/css/theme.css`, componentes em `resources/css/components.css`
e `resources/css/workspace.css`, fonte em `resources/css/fonts.css`; componentes Vue em `resources/js/Components/ui`
(catálogo em `/dev/ui`, só local). E-mails e PDFs ficam fora do redesenho (seguem a paleta de `tokens.json`, Arial nos
PDFs e Bootstrap Icons nos e-mails).

## Referência medida no console do Firebase (04/12/2026)

| Elemento | Medida no Firebase | No ODSign |
|---|---|---|
| Fonte | Google Sans (títulos, navegação, botões) e Roboto (corpo); ícones Google Symbols 20/24 | **Google Sans Flex** (OFL 1.1, a versão aberta da Google Sans) em tudo; **Material Symbols Outlined** (Apache 2.0) |
| Fundo da página | canvas `#fafafa`, cartões brancos | `--canvas` (neutro claro da paleta) e `--surface` (cartão) |
| Menu lateral | 256 px, fundo branco sem borda; itens 240 × 32, raio 16, `6px 14px`, ícone 20 + 16 de espaço, 14/500 em ink-2 (60%); selecionado com fundo neutro a 4–6% e texto ink-1; títulos de bloco 12/16 400 ink-2 (`8px 12px 6px 14px`); divisórias de 1 px entre blocos; grupos com `chevron_right`; rodapé com o plano e um botão de texto; botão de recolher embaixo | igual: `--nav-w` 256 px, `.ods-nav-item` |
| Barra superior | 48 px, seletor do projeto ("ODSign ▾") 14/500 à esquerda; à direita, botões de ícone de 40 (no Firebase, numa coluna de 56 px; no ODSign, na própria barra desde 04/12/2026) e o avatar no fim; logotipo do menu, itens da barra e o avatar centralizados na mesma faixa de 48 px | `.ods-topbar`, `.ods-topbar-actions` |
| Título da página | 26/32, peso 400, ink-1; 24 px de respiro lateral | `.ods-page-title` (headline) |
| Abas | 40 px, `0 16px`, 14/500 com 0,25 px de espaço entre letras; ativa no primary com o indicador de 3 px arredondado em cima; divisória de 1 px embaixo de toda a faixa | `UiPageTabs` e `UiTabs` (o mesmo desenho) |
| Cartão | o mat-card contornado: branco, contorno de 1 px em preto a 10% (no ODSign, o `--outline-variant` do M3 desde 08/12/2026, `--card-outline`), raio 12, sem sombra; tabela dentro do cartão sem a segunda moldura; barra de ações de 56 px (`0 8px 0 16px`); seções com 24 px | `UiCard`, `.ods-panel` |
| Rótulo acima do cartão | 14/500/24 ink-2 | `.ods-section-label` |
| Tabela | cabeçalho 12/16 500 ink-2, `8px 4px 8px 24px`, divisória 1 px; ordenado em ink-1 com a seta; células 14/20 | `.ods-table`, `UiDataTable` |
| Botão | 36 px, pílula, `0 16px`, 14/500; preenchido (primary, texto branco), contornado (contorno de 1 px por dentro, texto primary ou ink-2), texto (primary); desativado com fundo neutro a 6% e texto a 30% | `UiButton` |
| Botão de ícone | 40 × 40, redondo, ícone 24 em ink-2, `padding: 8px` | `UiButton variant="icon"` |
| Campo | rótulo em cima 13/20 ink-2; caixa de 36 px, raio 4, `8px 12px`, contorno de 1 px por dentro; foco com 2 px no primary por dentro | `UiField`, `UiInput`, `UiSelect`… |
| Chip | 32 px, pílula, fundo primary bem claro, 14/500 | `UiChip` |
| Selo | 24 px, pílula, `0 8px`, 12/16 500, contorno de 1 px na cor | `UiBadge`, `UiStatus` |
| Aviso (callout) | fundo da cor bem claro, raio 8, ícone de 20 na cor, texto 14/20, ações em botão de texto à direita | `UiAlert` |
| Editor e janela | cartão de 12 (editor no lugar) e janela do Material com raio 28, título 24/32 400, ações à direita (Cancelar de texto, ação preenchida) | `UiModal`, `ConfirmDialog` |
| Dica | fundo escuro (inverso), 12/16, raio 4 | `v-tooltip` |
| Foco | contorno de 2 px no primary | regra única em `app.css` |

## Tokens (resources/css/tokens.css)

**Tipografia (Google Sans Flex, pesos 400 e 500; 600 só em números de destaque).** Escala do M3 nas medidas do
Firebase:

| Papel | Tamanho/linha | Peso | Uso |
|---|---|---|---|
| display | 36/44 | 400 | números grandes (indicadores) |
| headline-large | 26/32 | 400 | título da página (`h1`, `.ods-page-title`) |
| headline-small | 24/32 | 400 | título de janela e de painel lateral |
| title-large | 20/28 | 500 | saudação, título de seção grande |
| title-medium | 16/24 | 500 | título de cartão (`.ods-section-title`) |
| title-small | 14/20 | 500 | subtítulos, nome na linha da lista |
| body-large | 16/24 | 400 | texto corrido longo |
| body-medium | 14/20 | 400 | texto padrão, células, campos |
| body-small | 12/16 | 400 | legendas, ajuda dos campos |
| label-large | 14/20 | 500 | botões, abas, itens do menu lateral |
| label-medium | 12/16 | 500 | cabeçalho de tabela, selos |
| label-small | 11/16 | 500 | contadores |

No Tailwind (`theme.css`) a escala substitui a padrão: `text-xs` 12/16, `text-sm` 14/20, `text-base` 16/24, `text-lg`
18/24, `text-xl` 20/28, `text-2xl` 24/32, `text-3xl` 26/32 (headline do Firebase), `text-4xl` 36/44; `font-semibold` e
`font-medium` saem em 500 (o M3 não usa 600 em texto) e `font-bold` em 600. `font-display` é a mesma família (a Google
Sans Flex tem o eixo óptico, que o navegador ajusta sozinho pelo tamanho).

**Forma (shape scale do M3).** `--shape-xs` 4 px (campos, menus, dicas, avisos rápidos), `--shape-sm` 8 px (avisos,
chips de filtro, blocos dentro de cartões), `--shape-md` 12 px (cartões, editor), `--shape-lg` 16 px (painel lateral,
itens do menu lateral), `--shape-xl` 28 px (janelas), `--shape-full` (botões, chips, selos, abas de navegação). No
Tailwind: `rounded-sm` 4, `rounded-md` 8, `rounded-lg` 12, `rounded-xl` 16, `rounded-2xl` 16, `rounded-3xl` 28,
`rounded-full`; `rounded-row` é 0 (linhas de lista e tabela sem raio, como no Firebase).

**Elevação.** Só no que flutua (04/12/2026, como no console do Firebase): `--elevation-2` (menus, seletores, barra de
seleção), `--elevation-3` (janelas, avisos rápidos, painel lateral), com a sombra dupla do
Material (chave e ambiente) em preto, como no M3. Cartões, listas, barras de filtro e botões não têm sombra: o
cartão é contornado (`--card-outline`) e o mouse por cima pinta a camada de estado.

**Estados (state layers).** Hover 8%, foco 10%, pressionado 10% da cor do conteúdo por cima do fundo
(`--state-hover`, `--state-focus`, `--state-pressed`); arrastando 16%. Desativado: conteúdo a 38% e fundo a 12% (botão
preenchido), como no M3; o botão desativado do Firebase usa fundo a 6% e texto a 30%, que é o que fica.

**Papéis de cor (`palette.css`).** `--canvas` fundo da página e do menu lateral recolhido; `--surface` cartões, menu lateral,
janelas; `--surface-container` blocos dentro de cartões; `--on-surface` texto (ink-1); `--on-surface-variant` texto
secundário e ícones (ink-2); `--outline` contorno de campos (3:1); `--outline-variant` divisórias e contorno de botões;
`--primary`/`--primary-foreground` (fundos); `--accent-600` (texto, ícone, foco e traços finos no primary);
`--primary-container` e `--on-primary-container`; `--inverse-surface`/`--inverse-on-surface` (dicas, avisos rápidos);
`--scrim` (preto a 32% atrás da janela). Os valores e os tons estão na seção Cores.

**Movimento.** `--motion-standard` 200 ms `cubic-bezier(.2,0,0,1)`, `--motion-emphasized` 400 ms
`cubic-bezier(.05,.7,.1,1)` (entrada de janelas e painéis), `--motion-exit` 150 ms `cubic-bezier(.3,0,1,1)`.

**Tamanhos.** Controles 36 px (`--control-md`), pequeno 32, grande 40; no toque (`pointer: coarse`) o mínimo de 44 px
continua (48 no Material para alvos isolados). Menu lateral 256 px (recolhido 72 px), barra superior 48 px.

## Layout (WorkspaceLayout)

Como o console do Firebase: menu lateral fixo à esquerda (`--surface`, sem borda, `.ods-nav`), conteúdo no `--canvas`,
barra superior de 48 px no conteúdo (`.ods-topbar`: o nome da empresa ou "Superadmin" à esquerda com o menu da conta,
como o seletor do projeto, a busca em pílula e, à direita, as ferramentas: no computador, Atividades no Superadmin,
Configurações, o tamanho do texto e o tema claro/escuro entre divisórias de 1 px, notificações e, no fim, o avatar com o
menu do perfil; no app, também o botão Ajuda, com a Central de ajuda e Falar com a equipe, 08/12/2026, que no celular ficam
no menu do perfil, e o botão flutuante do chat (`.ods-chat-fab`: igual ao do Chatwoot, círculo de 64 com o balão cheio de
24, primary, a 20 px do canto inferior direito, acima das ações em lote e fora do Preparar); botões de ícone de 40 com as dicas abaixo; sem a coluna da direita desde 04/12/2026). O painel das
notificações abre abaixo da barra, encostado à direita com 8 px de folga até o pé, com raio 16 e elevação 3. O menu
lateral tem, de cima para baixo: logotipo, **Enviar documento** (botão preenchido do app; ícone no recolhido), os itens
(Início, Envelopes com as pastas, Modelos, Contatos, Relatórios, Configurações; 32 px, raio 16, `6px 14px`, ícone de 20,
14/20 500 em on-surface-variant; o da página atual com on-surface a 6%), divisórias de 1 px entre blocos, o rodapé da
área (plano da conta, versão do Superadmin) e o botão de recolher (`left_panel_close`). Recolhido: 72 px, só os ícones.
Abaixo de 1024 px: barra superior de 56 px com o botão Menu, o símbolo, o menu da conta, a busca (abre pelo ícone), o
sino e o avatar; o menu lateral abre como gaveta modal (até 360 px, cantos de 16 do lado de dentro, fundo escurecido;
itens de 56 px em pílula) com a aparência no pé. As páginas usam `UiPageHeader` (título headline e, embaixo, as abas da
página) e o conteúdo com 24 px de respiro (16 no celular). Preparar (`FocusLayout`): barra de 64 px na superfície com os
botões de ícone de fechar e voltar e o título 22/28; no celular, a barra de ações embaixo.

Páginas públicas (`AuthLayout`, `.ods-auth`): a entrada das contas do Google. Cartão de raio 28 na superfície, sobre o
canvas; no computador, duas colunas (à esquerda o logotipo, o ícone num círculo primary-container, o título 32/40 400,
o subtítulo 16/24 e o chip da conta com o e-mail; à direita o formulário), no celular uma coluna; `wide` para uma coluna
larga (Verificar documento, Instalação). Ações no pé do formulário (`.ods-auth-actions`): a secundária de texto à
esquerda e a principal preenchida à direita ("Esqueci minha senha" e **Entrar**; **Tentar de outra forma** e **Próxima**).
Verificação em duas etapas, código por SMS, confirmação do celular e cadastro: ícone da forma (`shield_lock`, `sms`,
`phone_iphone`, `password`), a frase com o número mascarado (no cadastro, o e-mail; nas duas etapas, o app autenticador), as
caixas do código, **Reenviar código** de texto com a contagem (fora das duas etapas) e **Tentar de outra forma** como lista do M3 (`.ods-auth-options`: ícone, título, detalhe e o chevron). Cadastro em três
etapas com o indicador linear (`.ods-auth-progress`), no mesmo cartão.

## Componentes (resources/js/Components/ui)

| Componente | Desenho M3/Firebase |
|---|---|
| `UiButton` | `primary` preenchido; `secondary` contornado (texto primary); `tonal` (primary-container); `ghost`/`text` de texto; `danger` preenchido no destructive; `icon` 40 × 40 redondo. 36 px, pílula, ícone de 18 à esquerda (`0 16px 0 12px`). Camada de estado no hover e no toque |
| `UiInput`, `UiTextarea`, `UiSelect`, `UiAutocomplete`, `UiDateInput`, `UiPhoneInput`, `UiSearchInput` | campo do Firebase: rótulo 13/20 em cima, caixa de 36 com raio 4, contorno `--outline` de 1 px por dentro, hover no `--on-surface`, foco 2 px primary por dentro; erro 2 px destructive com a mensagem 12/16; ícone do seletor `arrow_drop_down`. A busca é um campo em pílula com fundo `--surface-container` (como a busca do Firebase) |
| `UiCodeInput` | seis caixas de 48 × 56, raio 8 (o M3 dos códigos de verificação), dígito 24/32, foco 2 px primary; `UiCodeSubmit` e `UiResendButton` (botão de texto com a contagem) logo abaixo |
| `UiCheckbox`, `UiRadio`, `UiSwitch` | caixa 18 px raio 2 com borda de 2 px em on-surface-variant, marcada no primary; opção 20 px; interruptor do M3 52 × 32 com a bolinha de 16 (24 ligada, com o `check`); camada de estado de 40 px redonda |
| `UiCard`, `.ods-panel` | cartão contornado do Firebase (12, contorno de 1 px a 10%, sem sombra); cabeçalho com título 16/24 500, barra de ações de 56 px; rodapé com as ações à direita |
| `UiPageTabs`, `UiTabs` | abas do Firebase (40 px, indicador de 3 px no primary, divisória embaixo) |
| `UiDataTable`, `.ods-table` | tabela do Firebase dentro do cartão: barra de ações de 56 px no topo (busca e filtros à esquerda, botões à direita), cabeçalho 12/16 500 ink-2, linhas de 52 px sem raio, hover a 4%, escolhida em primary-container |
| `UiFilterBar`, `UiFilterMenu`, `UiChip`, `UiTogglePill`, `UiSegmented` | filtros como chips do M3 (32 px, contorno `--outline-variant`, escolhido em primary-container com o `check`); `UiSegmented` como os botões segmentados do M3 (40 px, contorno, escolhido em primary-container com o `check`) |
| `UiBadge`, `UiStatus`, `UiCount` | selos de 24 px em pílula, 12/16 500, fundo da cor bem claro e texto na tinta da cor |
| `UiAlert` | callout do Firebase (raio 8, ícone 20, ações de texto) |
| `UiModal`, `ConfirmDialog` | janela do M3: raio 28, `--surface`, elevação 3, título 24/32 400, texto 14/20 em on-surface-variant, ações à direita; scrim a 32% |
| `UiDrawer` | painel lateral modal do M3: cantos de 16 do lado de dentro, título 22/28, botão de fechar de ícone |
| `UiDropdown`, `UiRowMenu`, `.ods-menu` | menu do M3: raio 4, elevação 2, `8px 0`, itens de 40 px (`0 12px`, ícone 20 em on-surface-variant, 14/20), divisórias de 1 px |
| `UiToaster` | snackbar do M3: inverso, raio 4, 48 px, ação de texto no primary claro |
| `UiTooltip`, `v-tooltip` | dica simples do M3 (inverso, raio 4, 12/16, `4px 8px`) |
| `UiProgress`, `UiSpinner` | indicador linear de 4 px e circular do M3 (trilho no primary-container) |
| `UiEmptyState` | ícone de 48 em on-surface-variant, título 16/24 500, texto 14/20 e a ação (como "Nenhum usuário para este projeto ainda") |
| `UiAvatar`, `UiIconAvatar` | círculos de 32/40 com as cores da paleta |
| `UiStepper` | passos do M3 (círculo de 24 no primary com o número 12/16 500, linha de 1 px) |
| `UiBulkBar` | barra de seleção (elevação 2, `--surface`, raio 12) |
| `UiPagination` | "1–25 de 120" e os botões de ícone `chevron_left`/`chevron_right`, como as tabelas do Firebase |

Regras: as telas usam só os `Ui*` e as classes `ods-*`; nada de raio, sombra ou tamanho de fonte soltos fora da escala
(`rounded-[…]`, `shadow-[…]`, `text-[…]`). Foco, cursor e dicas continuam definidos uma vez (sem `focus:`,
`cursor-pointer` nem `title`).

## Ícones

Material Symbols Outlined (FILL 0, wght 400, GRAD 0), os do console do Firebase, nas telas web e no app do Android (o iPhone usa os SF Symbols desde 05/12/2026).
`scripts/icons/map.json` liga o nome usado nas telas (o mesmo de antes: `Plus`, `Trash2`, `FileText`…) ao símbolo
(`add`, `delete`, `description`…); os desenhos ficam em `resources/icons/material-symbols/{20,24,48}` (tamanhos ópticos
20, 24 e 48, licença Apache 2.0 na pasta), extraídos da fonte variável oficial por
`scripts/icons/material/extract.py`. `node scripts/icons/build.mjs` gera `resources/js/icons/index.ts` (o componente
escolhe o tamanho óptico pelo `size`), os vetores de 24 dp do Android e, no iPhone, só a marca do WhatsApp. Marcas (WhatsApp, Apple)
seguem no Bootstrap Icons, e os e-mails e PDFs também. Tamanhos: 20 em listas, menus, botões e menu lateral; 24 em
botões de ícone e barras; 16/18 dentro de texto e selos; 48 em estados vazios.

## Apps do celular

**Android** (`android/app/.../design`) segue os mesmos tokens no padrão móvel do M3: Google Sans Flex (a fonte variável
oficial, sem alteração, em `android/app/src/main/res/font`, com a escala do M3), Material Symbols, as cores de antes
(primária `#2f4be3`, texto `#0A0A0A`, secundário `#737373`, bordas `#E5E5E5`, muted `#F5F5F5`, fundo das telas
`#FAFAFA`; a paleta de 08/12/2026 é só do app web), barra superior do M3 (64 dp, título 22/28), barra de navegação inferior do M3 (80 dp, indicador em pílula de
64 × 32 no primary-container), cartões contornados de 12 (contorno de 1 dp em texto a 10%, sem sombra), botões em pílula
de 40 dp (48 de toque), campos contornados do M3 (56 dp, raio 4, rótulo flutuante), caixas do código de 48 × 56, janelas
de 28 e snackbar. Verificação em duas etapas e código por SMS seguem o desenho das telas de verificação do Google: ícone,
título 24/32, a frase com o número mascarado, as caixas do código, **Reenviar código** de texto com a contagem e
**Tentar de outra forma** (nas duas etapas, o app autenticador e o código de recuperação, sem SMS nem Reenviar desde
07/12/2026) como lista do M3.

**iPhone** (`ios/ODSign/Design`, desde 05/12/2026): o **Liquid Glass do iOS 26** nos componentes do próprio sistema
(barra de abas sempre inteira, barras de navegação e de ferramentas, busca, folhas, alertas e menus), listas e
formulários do sistema, SF Pro (a fonte do sistema) com Dynamic Type, SF Symbols em contorno (nunca preenchidos, 07/12/2026), claro e escuro pela escolha do iPhone e
só as cores do ODSign como cor (primária `#2f4be3`, no escuro `#5f78f0`, a mistura com o azul claro; neutros e fundos do
sistema; `Theme.swift`). Botões de ação no vidro (`.glassProminent` na primária, `.glass` nos demais) só dentro de
`if #available(iOS 26.0, *)`, com o estilo de antes do sistema no iOS 17 e 18 (`Design/Glass.swift`). As telas de código
mantêm a ordem de sempre (símbolo, título, a frase com o número mascarado, seis caixas, o botão, **Reenviar código** com a
contagem e **Tentar de outra forma** no cartão agrupado do sistema). Detalhes em `docs/modulos/app-ios.md` › Design.

# Regras do app (cores, marca, tipografia, ícones, celular e interação)

> Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

## Simplicidade e organização das telas

Simplicidade (decisão de 15/11/2026; organização revista em 17/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas. Menu lateral curto (Início, Envelopes com as pastas e o contador de **Aguardando você**, Modelos, Contatos, Relatórios e Configurações, sem títulos de bloco, na ordem Meu perfil (dados pessoais, celular e medição de anúncios), Assinatura, Segurança, Dados da empresa, Notificações, Plano e cobrança, Usuários e API e automações (desde 28/11/2026; as da empresa só para o administrador); contadores da prop compartilhada `envelopeCounts`); as situações dos envelopes (Todos · Aguardando você · Rascunhos · Em curso · Concluídos · Expiram em breve) e as visões de Modelos são abas no topo da página (`UiPageTabs`); com texto na busca, a lista procura em qualquer data; a situação mostra "1 de 3" e "Falta Ana e mais 1" (`Presenter::waiting`, só nas telas do app); na página do envelope, quem falta, **Lembrar** (`EnvelopeService::remind`, só a pessoa) e **Copiar link de assinatura**; o Início tem, abaixo da saudação, a área de envio (04/12/2026, no lugar dos atalhos Enviar documento, Usar modelo, Escolher arquivo, Contatos e Relatórios; `.ods-dropzone`: tracejada, raio 16, o ícone de envio num círculo primary-container, "Arraste os documentos até aqui" com os formatos, até 25 MB e **escolher no computador**, e **Enviar documento**, que cria o envelope; soltar ou escolher os arquivos já começa o envelope com eles; no celular, "Envie os seus documentos", **escolher no celular** e o botão na largura toda), **Primeiros passos** (some ao concluir ou em Dispensar, `users.onboarding_dismissed_at`) e, para o administrador, a faixa do plano só quando importa (desde 02/12/2026 na largura toda, acima da saudação; desde 04/12/2026 o callout do Firebase, `.ods-plan-banner` em `workspace.css`: primary-container com raio 16, o ícone num círculo primary, a data e os dias que faltam em destaque, a contagem e o indicador linear do uso do mês em primary, âmbar a partir de 80% e vermelho no limite, e o botão **Ver planos**; no celular o botão desce na largura toda; em aviso, tudo em âmbar). Glossário: Excluir (nunca Eliminar; desde 02/12/2026 sempre de vez, com confirmação antes dizendo que não dá para desfazer, sem Lixeira, Restaurar nem Arquivar), Situação (nunca Estado), Duplicar, Código (das formas de autenticação; o token de API segue token), Comprovante. Na assinatura, o termo de uso é aceito ao selecionar Assinar (ou ao enviar os documentos pedidos), com a frase e o link do termo ao lado do botão: sem a janela "Antes de começar" (o servidor segue exigindo `consent_at` antes de CPF, câmera, documentos pedidos e conclusão). Em Preparar, os documentos ficam numa lista (nome inteiro, ordem e lixeira; a área de envio vira uma faixa depois do primeiro) e o cartão do destinatário mostra só nome, forma de envio, **Papel** (o antigo Tipo entrou nele: "Só recebe uma cópia" e "Só visualiza"; "presencial" só pela API) e forma de autenticação, numa grade de duas colunas alinhadas (no celular, uma coluna, com o e-mail ou celular embaixo da forma de envio); desde 28/11/2026 o cartão tem duas colunas (uma no celular): à esquerda Nome, Forma de envio com o e-mail ou o celular e Papel; à direita a Forma de autenticação em lista (`AuthMethodList`: Autenticação padrão e Autenticação avançada, em caixas de seleção, várias por pessoa); embaixo, uma linha sempre visível, sem "Mais opções", com **Adicionar aos contatos**, **Pedir CPF/CNPJ**, **Rubricar todas as páginas** e o botão **Solicitar documentos em arquivo** (os pedidos em `UiBadge` embaixo e, depois, o código de acesso; a mensagem privada por destinatário saiu do app no mesmo dia); a cota de WhatsApp e SMS só aparece quando alguém usa o canal; lembretes e expiração são uma linha com o resumo ao lado da Categoria (**Alterar** abre a janela; os lembretes vêm ligados por padrão nos envelopes novos, `reminders.enabled` da conta; a Categoria é filtro da lista e coluna do CSV). Na correção, quem já assinou aparece resumido, e o envelope **A corrigir** tem a pílula própria (sem "Aguardando") e **Continuar correção** no topo da página (na lista, **Corrigir**). Na assinatura, um aviso no topo e uma frase na barra dizem tudo o que vem depois de Assinar (no celular, a barra é compacta e o botão fica só nela); os passos (documentos, CPF) abrem só quando faltam e seguem sozinhos para a confirmação final, que leva a rubrica junto.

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
| neutral-variant 235/8 | `--outline` · `--outline-variant` | 50 · 80 | 60 · 30 |
| error 25/84, success 164/36, warning 75/48, info 255/48 | cor (`-600`) · contêiner (`-100`) · texto no contêiner (`-ink`) | 40 · 90 · 30 | 80 · 30 · 90 |

Sobre a cor de situação cheia, o texto é `--destructive-foreground` ou `--warning-foreground`, nunca branco fixo (no
escuro a cor é clara). No escuro, o ultramar só entra como fundo: em texto, foco e traços finos use `--accent-600`, porque
ele não chega a 3:1 sobre o cartão escuro. A câmera do documento pessoal e da selfie mantém as cores de antes
(`.ods-camera`). Nas telas, use as classes do Tailwind de `resources/css/theme.css` (`bg-canvas`, `text-on-surface-variant`,
`border-outline-variant`, `bg-primary-container`; os nomes antigos `ink-*`, `accent-*`, `surface*` continuam valendo).
Na trilha em PDF e nos e-mails, os hex de `tokens.json`; exceção: o "G" do `GoogleIcon`, nas cores do Google. A paleta
padrão do Tailwind foi removida (`--color-*: initial`). Não use hex soltos nem `bg-[#...]`. Links usam `primary`.


## E-mails

E-mails: um único layout (template v1.1, `docs/identidade-visual/08-email`, Museo Sans em tudo, sem fonte monoespaçada) em `resources/views/mail/envelope.blade.php` + versão texto, montado por `App\Mail\EnvelopeNotification` (modelo = `icon`, `heading`, `lead`, botão, `fromName`, `messages`, `details`, `note`); imagens PNG 2x em `public/email/` (logo, símbolo e 6 ícones, estes gerados por `scripts/icons/mail.mjs`). Novos e-mails passam por `Notifier` (ou `Notifier::plain(..., options)`), nunca outro layout. Tabelas e estilos inline com hex da paleta (exceção à regra de tokens, e-mail não lê CSS do app).

## Marca

Marca (identidade visual v2, `docs/identidade-visual`): o nome se escreve sempre **ODSign** (O e D maiúsculos; nunca
"OdSign"), e os textos do site e da ajuda passam por `SiteKit::brand`, que troca pelo nome de Configurações gerais;
logotipos oficiais em `public/brand` (nunca redesenhar com a fonte): `AppLogo` usa a horizontal em cor nos fundos
claros, a negativa nos escuros, só o símbolo onde `name=""` (menu recolhido e barra superior do celular) e a horizontal
oficial com selo no Superadmin. O site usa `<x-site.logo>`. Favicon SVG, ícones instaláveis e manifesto ficam em
`public/`, com o Ultramar na cor do tema. Logotipo/favicon enviados em Superadmin › Configurações gerais substituem os
oficiais. As formas das telas são as do Material 3 (seção Tokens); nos e-mails, todo objeto arredondado tem o mesmo raio
nos quatro cantos (destaque e cartão 16, botão e caixa de mensagem 10, ícones 12 em `scripts/icons/mail.mjs`, com `?v=`
do conteúdo no endereço por `EnvelopeNotification::image`); a trilha em PDF não tem caixas nem cartões desde 02/12/2026.


## Avatares

Avatares: pessoas usam `UiAvatar` (foto de perfil `avatar_url` ou iniciais); contas usam `UiIconAvatar` com `Building2` e planos com `Package`. Sempre `:color-index` = id da entidade e tamanho `md` em todas as listas (`sm` só fora de listas: menu do cabeçalho, chip).

## Tipografia

Google Sans Flex (fonte variável, licença OFL; `@fontsource-variable/google-sans-flex` na web, a TTF oficial sem
alteração no app do Android; o iPhone usa a SF Pro do sistema desde 05/12/2026) em todo texto do app, do Superadmin, da assinatura e das páginas públicas, com a escala do M3 da
seção Tokens (`--type-*` e as classes do Tailwind de `theme.css`: `text-sm` 14/20, `text-base` 16/24, `text-2xl` 24/32…;
`font-semibold` = 500 e `font-bold` = 600, sem caixa-alta nem espaçamento extra entre letras nos rótulos). Roboto Mono
em códigos (`font-mono`). Códigos, IDs e valores numéricos usam `tabular-nums`. E-mails seguem com Inter e Arial de
reserva e os PDFs com Arial (`App\Services\Pdf\PdfFont`); manuscritas só na assinatura digitada.


## Ícones (resumo)

Material Symbols Outlined nas telas e no app do Android (SF Symbols no iPhone desde 05/12/2026; seção Ícones: mapa, tamanhos ópticos e o comando de geração), sempre
pelos componentes de `@/icons`; marcas no Bootstrap Icons; e-mails e PDFs no Bootstrap Icons em contorno.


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

Abaixo de 1024 px o menu abre como gaveta modal do M3, com o fundo escurecido. A navegação fecha com Escape, no fundo escurecido, ao mudar de página ou ao abrir outro painel. O foco retorna ao botão Menu. A busca abre pelo ícone na barra superior. No desktop, a preferência de menu recolhido é compartilhada pelas duas áreas e a lateral passa a 72 px. Os rótulos completos continuam disponíveis pelo teclado e pelo leitor de tela.

Em 390 px as colunas do início se empilham. Abas rolam dentro da própria faixa, com a aba ativa à vista. Tabelas ocultam as colunas secundárias e repetem as informações essenciais sob o nome. A rolagem de tabelas largas fica no contêiner. O rodapé de `UiModal`, `UiDrawer` e `UiCard` empilha os botões no celular, com a ação principal acima de Cancelar. A página de detalhe do envelope mantém as ações de envio e assinatura junto do documento. Em Preparar (`FocusLayout`), abaixo de 640 px, as ações do fluxo (Descartar e **Enviar para assinatura**, **Enviar correções** ou **Salvar modelo**) saem do cabeçalho para uma barra fixa compacta embaixo, na zona do polegar, com a principal por último e na largura que sobra (desde 20/11/2026, revisão "App dos clientes").

Interruptores de preferência (Medição de anúncios, Notificações) salvam a cada mudança, uma gravação por vez (o toast igual substitui o anterior), sem botão Salvar. Datas dentro de frases com `formatDateTime` ("em 11/11/2026 às 10:17"); a barra " | " só em tabela. Páginas de detalhe do Superadmin usam `SuperadminLayout` com `back` (link de voltar no lugar do título da seção); lista → detalhe na mesma página com `useTabUrl(..., { push: true })`, para o Voltar do navegador voltar à lista.
