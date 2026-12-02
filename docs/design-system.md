# Design system do ODSign

Tokens em `resources/css/tokens.css` / `resources/js/tokens.json`, componentes em `resources/js/Components/ui` (catálogo em
`/dev/ui`, só local) e identidade visual em `docs/identidade-visual` (handoff em `12-handoff-claude-code`). As **regras
do app** (cores, marca, tipografia, ícones, foco, cursor, tooltips, celular e organização das telas) estão no fim deste
arquivo, em "Regras do app"; as tabelas abaixo descrevem os componentes e guardam, nas linhas marcadas [observado], as
medições da análise de referência feita no início do projeto (11/2026), que serviram de ponto de partida.

Até 18/11/2026 este arquivo ficava em `docs/engenharia-reversa/DESIGN-SYSTEM.md`.

## Interface compartilhada do aplicativo e do Superadmin

As capturas do Efí Empresas fornecidas em 19/11/2026 orientam a disposição da interface web autenticada. O ODSign usa sua própria marca, os tons Ultramar, Névoa e Nanquim, as cores de situação da plataforma e a fonte Inter.

| Elemento | Aplicação no ODSign |
|---|---|
| Cabeçalho | Barra de 70 px com marca, Menu, busca, aparência, tamanho de texto, configurações, notificações e perfil. O perfil abre com foto ou iniciais, identificação e, na ordem das Configurações, Meu perfil, Assinatura, Segurança, Dados da empresa, Notificações e Plano e cobrança (os da empresa só para o administrador; no Superadmin, Voltar ao app no fim), e Sair (desde 28/11/2026). O sino abre um painel de até 448 px na lateral direita, entre o cabeçalho e o rodapé da janela, com rolagem da lista e marcação de leitura. Nas abas internas, como Todas e Não lidas, um sublinhado indica a seleção. O foco por teclado fica dentro da aba. |
| Navegação | Painel lateral de 240 a 312 px, separado do conteúdo por 16 a 32 px. O bloco escuro identifica a empresa ou o Superadmin. Os ícones e rótulos do primeiro nível ocupam as mesmas colunas nos links, grupos e itens com cadeado. A página atual tem uma barra vertical Ultramar, com o texto e o ícone em Ultramar e sem fundo; o grupo aberto fica em fundo névoa claro (`surface-tint`), com a seta para cima. Envelopes (Todos os envelopes, as pastas e Nova pasta, direto no grupo e sem o subgrupo Pastas, desde 30/11/2026; o Nova pasta, no hover, fica sem fundo e com o texto em Ultramar) e Superadmin › Clientes expandem os subitens, mais baixos (36 px) e com o texto na coluna do rótulo do grupo, e destacam a página aberta. O mesmo botão Menu recolhe e expande a lateral. |
| Superfícies e controles | Fundo de trabalho levemente tingido de Névoa, painéis com borda fina e raio de 8 px. A ação primária usa Ultramar e a secundária usa o contorno da marca. Os rótulos de campos simples e compostos usam 12 px, peso 500, alinhados à borda do campo, sem recuo lateral (desde 28/11/2026; antes, 12 px). As dicas ficam na linha do rótulo. Controles médios de 48 px, compactos de 36 px e alvo de toque de 44 px nos campos e botões de formulário. |
| Tipografia | Título de página de 24 a 32 px, saudação de 22 a 26 px, título de seção de 16 px, controles e linhas de 14 px, legendas de 12 px. As contagens, datas e valores usam algarismos tabulares. |
| Largura das páginas | Desde 22/11/2026, toda página do app e do Superadmin ocupa a coluna de conteúdo inteira, como o Início, no quadro centralizado de até 1.920 px (`.ods-frame`). Nas telas de foco (Preparar, `FocusLayout`), o quadro leva `.ods-frame--focus`: o conteúdo fica na área 4:3 da janela (largura de 4/3 da altura, centrada; 75% da largura numa tela 16:9) e, na janela em pé, ocupa a largura toda com 16 px de cada lado (desde 28/11/2026). Nada de `max-w-*` no contêiner da página, nas linhas de título (`SettingsLayout`), nas tabelas ou nos formulários; só os parágrafos de explicação mantêm a medida de leitura (`max-w-3xl`). |
| Início | O app reúne envio, modelos e escolha de arquivo numa faixa de ações, seguida dos documentos que aguardam assinatura e dos **Últimos envelopes** (desde 02/12/2026: os 5 mais recentes que a pessoa enviou ou assinou, também nos apps do celular, que mostram no topo só o uso do mês do administrador, sem plano, data nem botão). A coluna auxiliar traz o resumo da conta e os atalhos. O Dashboard administrativo usa a faixa para os recursos da plataforma, acompanhados de saúde e integrações. |
| Listagens | `UiPageTabs` usa abas com ícone opcional, rolagem horizontal e indicação da visão atual (slot `end` para uma contagem à direita, como o limite de usuários do plano). `UiFilterBar` reúne pesquisa e seletores com rótulos. Abas, filtros e lista formam um painel branco só (desde 28/11/2026, também sem filtros): a lista em tabela vai no `UiDataTable` e a que não é tabela no `UiListPanel` (Notificações), nunca num `UiCard` à parte. Em Envelopes e no Log de atividades, **Filtrar** aplica a edição e **Mais filtros** abre os critérios adicionais. A paginação fica acima da tabela. O seletor de quantidade aparece nas telas que aceitam esse parâmetro. O menu de reticências reúne as ações da linha. A seleção de linhas exibe a contagem e as ações em uma barra fixa no rodapé. |
| Preferências | Tema claro ou escuro e quatro escalas de texto (93,75%, 100%, 112,5% e 125%) por navegador. As preferências alcançam os menus, diálogos e o preparador do envelope. No celular, os controles de aparência ficam dentro do menu. |

O quadro, os painéis e os estados usam os tokens de `resources/css/tokens.css`, os componentes de `resources/js/Components/ui` e os estilos da área autenticada em `resources/css/workspace.css`. O catálogo de componentes fica em `/dev/ui` no ambiente local.

## Design system do preset shadcn-vue (01/12/2026)

Desde 01/12/2026 o app, o Superadmin, a assinatura e as páginas públicas usam o design system do preset shadcn-vue
`a3yk6PkB` (estilo Luma, base Reka UI, Inter). Onde as seções abaixo falam em Ultramar, Névoa, Nanquim, raio 8/11/16 ou
Bootstrap Icons nas telas web, vale o que está aqui; e-mails e PDFs seguem com a paleta de `tokens.json` e os Bootstrap
Icons.

- **Cores do preset.** As variáveis do shadcn (`--primary`, `--foreground`, `--muted`, `--border`, `--ring`, `--destructive`
  etc., claro e escuro) ficam no fim de `resources/css/app.css`. Em `resources/css/preset.css`, os nomes do ODSign
  apontam para elas: `ultramar`/`accent-600` → primary, `ink-900` → foreground, `ink-700`/`grafite` →
  muted-foreground, `nevoa`/`surface-tint` → muted/accent, `linha`/`ink-100` → border, `danger-600` → destructive,
  `focus-ring` → ring. As classes de sempre (`bg-accent-600`, `text-ink-700`…) continuam valendo e já saem nas cores do
  preset; nada de hex solto. Selo e as cores de aviso, sucesso e informação seguem os tons de antes (o preset não tem).
  O `--primary` e o `--sidebar-primary` são o ultramar do logotipo (`#2f4be3`, em oklch `0.499 0.23 268`), no claro e
  no escuro, no lugar do índigo do preset (02/12/2026); o resto do preset (gráficos, neutros) não muda. Texto branco sobre
  ele: 6,5:1.
  O tema escuro do app (`data-ods-workspace='dark'`) usa o `.dark` do preset, e a variante `dark:` vale nos dois.
- **Formas do Luma.** Botões e campos em pílula (`--ui-radius-control`, rounded-4xl), raios em camadas, o de dentro
  nunca maior que o de fora: painel do conteúdo 25 px, cartões e painéis 20 px (`--ui-radius-panel`), blocos dentro deles,
  itens da navegação 14 px, janelas soltas 36 px; campos preenchidos (`input` a 50%) sem borda
  visível até o foco, com a borda no `--ring` e o anel de 3 px (`--field-halo`); cartão com shadow-md, menu shadow-lg e
  janela shadow-xl; rótulo do botão com peso 500.
- **Raio das linhas (02/12/2026).** Toda linha de lista, tabela e menu usa o raio das linhas da lista de notificações:
  12 px, `--ui-radius-row` (`rounded-row`; itens de menu e opções do `UiSelect` também). O fundo da linha (hover, foco,
  aberta ou escolhida) fica arredondado e as divisórias encostadas nela somem (`preset.css`): na `.ods-table` o fundo vai
  nas células e a linha escolhida usa `data-selected` (nunca uma classe `bg-*` no `<tr>`, que não arredonda); nas listas
  com `divide-y`, a linha ou o link/botão dentro dela leva `rounded-row`; lista sem divisória, como a das notificações e a
  caixa de e-mail do Superadmin, separa as linhas com 4 px.
- **Abas, tabelas e janelas (etapa 2).** `UiPageTabs` na trilha em pílula do Tabs do Luma (fundo muted, 4 px de
  respiro, aba ativa em background com shadow-sm), acima do painel da lista e separada dele por 16 px: o painel tem os
  quatro cantos arredondados (filtros, seleção em lote e lista continuam um painel só, com a sombra do cartão nas partes,
  recortada na emenda por `clip-path`). `UiTabs` na variante "line"
  (texto em foreground a 60%, ativa em foreground com o sublinhado). Tabelas com cabeçalho de 48 px em foreground 14/500 sem fundo,
  células com 12 px de respiro e 14 px (título da linha 14/500, detalhe 12 px em muted-foreground), linhas de no mínimo
  48 px, divisórias na `--border` e hover em muted/50. As listas com divisórias nos cartões sem respiro (`UiCard :padded="false"`,
  `UiListPanel`) usam as mesmas margens laterais da tabela, com as linhas no respiro das células (12 px). Janelas com o fundo preto a 30% e desfoque de 4 px, contorno
  foreground/5, shadow-xl e o Fechar em pílula `--secondary`. Sem canto reto: `rounded-canto*` tem o mesmo raio nos quatro
  cantos (alertas como o rounded-2xl do Luma). Selos com peso 500; dicas com rounded-xl.
- **Navegação (etapa 3).** Layout "inset" do Sidebar (`WorkspaceLayout`): no computador, o menu lateral (`--sidebar`, de 224 a
  256 px) na altura toda com o logotipo no topo, centralizado e com 36 px de altura (só o símbolo no menu recolhido) e o conteúdo num painel arredondado
  (`--background`, borda de 1 px em `--border`, raio de 25 px e shadow-sm) com o cabeçalho dentro: o botão de recolher (ícone do painel
  lateral), um divisor, a busca e as ferramentas. A janela não rola: o painel tem a altura dela e só o corpo rola
  (`scroll-region`, para o Inertia guardar a posição), com o cabeçalho parado e as bordas sempre à vista; no celular, o cabeçalho no topo com o logotipo e o menu abrindo abaixo
  dele. Os menus (`.ods-menu`: seletores, listas, calendário, buscas, sino e menus de ação) seguem o tema da página, com
  o fundo `--popover` e a shadow-lg (`menuColor` "default" no `components.json`). Ferramentas e o botão de recolher em
  pílula com hover muted; o grupo de tamanho do texto na trilha em pílula. Itens do menu lateral com 36 px (subitens
  28 px, com a linha vertical do SidebarMenuSub em `--sidebar-border` no centro do ícone do grupo), hover em
  `--sidebar-accent`; o ativo no mesmo fundo com o texto e o ícone no primary (`accent-600`), sem a barra vertical (num
  grupo aberto, o ativo é o subitem e o grupo fica no foreground). Subitens e o "Nova pasta" em muted-foreground (o
  foreground no hover). No topo do menu lateral do app, o botão primário
  "Enviar documento", só o texto, sem ícone nem carregamento ao clicar (02/12/2026), com 16 px acima e abaixo (só o ícone no menu recolhido; só para quem envia); o bloco da empresa (ou do Superadmin), com
  48 px, sem fundo (`--sidebar-accent` no hover e aberto) e o ícone num quadrado `--sidebar-primary`, fica no rodapé, com a lista abrindo para cima na largura do botão; o
  link do Superadmin fica no menu do perfil do cabeçalho (fora do "acessar como"). Painel lateral (`UiDrawer`) com o fundo desfocado e o fechar em pílula;
  avisos (`UiToaster`) com raio 16, fundo `--popover` e, no erro, texto e borda em destructive. Páginas de entrar e
  cadastro (`.ods-auth`) com fundo muted e o cartão branco. A assinatura tem o cabeçalho claro (background a 90% com
  desfoque e borda embaixo), sem o bloco escuro.
- **Tamanhos.** Botão e campo h-9 (36 px), pequeno 32 px e grande 40 px (`--control-*`); cabeçalho 64 px; abas de página
  28 px na trilha de 36; linhas de tabela 48 px; o mínimo de 44 px no toque (`pointer: coarse`) continua.
- **Cores neutras nos detalhes.** O primary fica para a ação principal, os links, o escolhido (aba, caixa, dia) e o foco;
  ícones de listas, resumos e menus de ação em muted-foreground, os dos atalhos em foreground. Rótulos de campos e filtros
  como o Label do Luma (14/500 em foreground, sem mudar de cor no foco); títulos de cartão (`.ods-section-title`), de
  janela e de painel em 500. No Início (sem o "Enviar documento" ao lado da saudação), a faixa Documentos (sem o bloco: só os atalhos, com o
  título em `sr-only`) traz também Contatos e Relatórios (com o cadeado fora do plano), com os atalhos no primary bem claro (8%; 14% e a sombra do cartão no hover) e o ícone no primary, e o círculo do Acesso rápido fica no primary no hover. Paginação e ações da linha em pílula ghost; barra em lote translúcida; calendário como o Calendar do Luma (dias de 32
  px em pílula, dias da semana em 12 px muted-foreground, hoje em muted, escolhido no primary) e o botão do campo de data
  sem fundo, com o ícone em muted-foreground.
- **Controles (etapa 4).** Caixas de seleção com canto de 6 px, marcadas no primary com o traço do Lucide (a borda
  desmarcada continua no `ink-500`); opção com o ponto no primary. `UiSegmented` na trilha em pílula (muted, escolhida em
  background com shadow-sm), `UiChip` e `UiTogglePill` em pílula (ligada em primary), `UiEmptyState` com o ícone num
  quadrado arredondado muted, `UiCount` e `UiStepper` em peso 500, e os botões do cabeçalho do Preparar em pílula.
- **Foco.** O contorno e o anel do foco usam o `--primary` (o `--ring` cinza do preset não chega a 3:1 com o fundo).
  O interruptor desligado continua no `ink-500` (o `input` do Luma deixaria a bolinha sem contraste).
- **Apps do celular (02/12/2026).** iPhone (`ios/ODSign/Design`) e Android (`android/app/.../design/Theme.kt`) seguem os
  mesmos tokens: primária `#2f4be3`, texto `#0A0A0A`, secundário `#737373`, bordas `#E5E5E5`, muted `#F5F5F5`, secundária
  `#F4F4F5`, fundo das telas `#FAFAFA`, cartões brancos com raio 20, borda e sombra leve; botões e campos em pílula com 44
  de toque, rótulo em peso médio; campos preenchidos (muted) com a borda na primária no foco; atalhos na primária a 8%. O
  Início dos apps segue o do web: uso do mês (administrador, sem plano), saudação, atalho Enviar documento, Aguardando a
  sua assinatura, Últimos envelopes e o cartão Visão geral em linhas (ícone em muted-foreground, número e chevron). Os
  ícones dos apps continuam os Bootstrap Icons.
- **Cartões no Superadmin.** Integrações (com os aplicativos OAuth em seguida, na mesma grade e sem os títulos dos
  grupos), Funcionalidades e Planos em cartões (`ods-panel`, 1, 2 e 3 colunas), no lugar das tabelas: o cartão inteiro
  abre o item e o menu de ações fica por cima. Os indicadores (`UiMetricCard`/`StatCard`) seguem os atalhos do Início:
  primary bem claro, sem borda nem sombra, cantos de 14 px e, como link, a sombra no hover.
- **Atendimento (chat).** O chat do Superadmin segue os componentes de chat do Luma (`Item`, `Message`, `Bubble`,
  `InputGroup`), adaptados nos `Wa*`: conversas com cantos de 16 px (aberta em muted, nome 14/500); balões de 24 px com
  14 × 10 px de respiro, sem o "rabinho", recebidas em muted e enviadas no primary bem claro ("tinted"); datas e eventos em
  pílulas muted; fundo do tema; caixa de mensagem preenchida com o enviar no primary. Em tela cheia, o chat ocupa o painel
  do conteúdo abaixo do cabeçalho (layout inset).
- **Ícones Lucide nas telas.** `@/icons` (gerado por `node scripts/icons/build.mjs`) exporta os componentes do
  `@lucide/vue` com os mesmos nomes e a prop `size` da escala `IconSize`; as marcas (`map.web.bootstrap` em
  `scripts/icons/map.json`, hoje o WhatsApp) seguem no Bootstrap Icons, e `map.web.lucide` guarda os nomes que mudam
  (`Dialpad` → `Grid3x3`). E-mails, PDFs, iPhone e Android continuam lendo o Bootstrap Icons pelo mesmo mapa. Nunca
  importe o `@lucide/vue` direto numa tela.
- **Componentes.** As telas usam os `Ui*` de `resources/js/Components/ui`. Os do shadcn-vue
  (`npx shadcn-vue@latest add <nome>`, em `@/components/ui`; `cn` em `resources/js/lib/utils.ts`) servem de base para
  um `Ui*` novo ou refeito, nunca direto numa tela; foco, cursor e tooltips continuam os definidos aqui (sem `focus:`,
  `cursor-pointer` nem `title`).
- **Fonte.** A Inter servida pelo app (`fonts.css`), sem o Google Fonts. Rodar o `init` de novo (ou trocar de preset)
  pede revisar o diff do `app.css`: tirar o `@import` do Google Fonts, o `--font-sans`, os `--radius-*` e o `@apply` em
  `body` e `*`, e manter o `:root[data-ods-workspace='dark']` junto do `.dark`.

## Medições históricas de referência

As tabelas de cores, dimensões e layout a seguir registram o estudo inicial de novembro. Os papéis atuais estão na seção de interface compartilhada e nos tokens.

## Cores
| Token próprio | Valor | Origem [observado] |
|---|---|---|
| `--ink-900` | `rgba(19,0,50,.9)` | texto principal (1045 ocorrências) |
| `--ink-700` | `rgba(19,0,50,.7)` | texto secundário, links do menu, ícones |
| `--ink-500` | `rgba(19,0,50,.5)` | bordas de botão/inputs |
| `--ink-100` | `rgba(19,0,50,.1)` | divisores |
| `--ink-050` | `rgba(19,0,50,.05)` | fundo de chip / hover |
| `--brand-900` | `#260559` | botão primário, indicador da aba ativa, laterais |
| `--brand-950` | `#130032` | cabeçalho escuro da assinatura |
| `--accent-600` | `#4C00FB` | CTA "Enviar"/"Seguinte", campo Assinar |
| `--accent-700` | `#4200CA` | seleção/alças no editor |
| `--success-600` | `#00875C` | "Concluído" |
| `--danger-600` | `#EC004C` | "Recusado", erros |
| `--info-600` | `#2463D1` | links/abas do modal de adoção |
| `--teal-700` | `#035A6C` | detalhes de status |
| `--surface` | `#FFFFFF` | fundo |
| `--surface-muted` | `#F7F6F7` | fundo de páginas de preparação |
| `--banner` | `#ECE7FD` (aprox.) | faixa de sugestões (roxo claro) [observado visualmente] |
| Cores de destinatário | `#CAF4FC` (ciano), `#C5F2DE` (verde), `#FFE6A8`, `#FFD3E1`, `#E1D8FF`, `#D9E8FF` | 1º e 2º observados; demais próprios |

## Tipografia
Fonte da referência inicial: **DS Indigo** (proprietária) 400/500/600/700; assinatura usa também **Maven Pro**.

- Desde 27/11/2026, app, Superadmin, assinatura e páginas públicas usam a **Inter** (Rasmus Andersson, versão 4.1, licença SIL OFL 1.1), servida pelo próprio app, sem serviço externo: `'Inter'` no corpo, nos controles e em `font-mono`, e `'Inter Display'` (o corte de títulos da mesma família) em `font-display` (h1, h2, títulos de página e números grandes), seguidas de `-apple-system, BlinkMacSystemFont, system-ui, 'Segoe UI', Helvetica, Arial, sans-serif` (`resources/css/fonts.css`, `resources/css/tokens.css`). O corpo usa 400, rótulos e subtítulos 500, títulos e controles 600 (menos os botões do app e do Superadmin, em 400 desde 23/11/2026) e ênfase forte 700; a Inter tem os quatro e o itálico 400, com algarismos tabulares; a Display tem 400, 500, 600 e 700. Os **e-mails** usam a Inter servida pelo app (400 a 700, com a Arial de reserva nos clientes que não baixam fontes, como o Gmail) e, desde 02/12/2026, tudo o que o ODSign gera em PDF (trilha, comprovante, teste do selo e, nas páginas do documento, carimbo, rubricas, assinatura e texto dos campos) a **Arial** incorporada, com a licença assumida pelo dono (de 27/11 a 02/12/2026, a Inter); as fontes do arquivo enviado para assinatura nunca mudam. As imagens geradas (cabeçalhos do WhatsApp) passam para a Inter, com a Display no título, quando forem regeradas (`scripts/whatsapp-headers`). Antes: Amazon Ember (Display nos títulos) em tudo, com a licença assumida pelo dono (25 a 27/11/2026; saiu de vez, arquivos e pilhas); Inter Tight, Sanchez e Slabo no app e Arial nos e-mails e Arimo nos PDFs (algumas horas de 25/11/2026); SF Pro no app e Roboto nos e-mails e PDFs (23 a 25/11/2026). As cinco fontes manuscritas servem à assinatura digitada. Origem dos arquivos em `resources/fonts/README.md`.
- Métricas verticais fixas (23/11/2026): cada `@font-face` declara a ascendente do arquivo e, como descendente, a ascendente menos a altura das maiúsculas, sem entrelinha extra (Inter e Inter Display: `ascent-override: 96.875%`, 1984/2048, e `descent-override: 24.121%`, 1984 − 1490 = 494, que na Inter é a própria descendente do arquivo). O meio das maiúsculas cai no meio da linha, e texto e ícone ficam centrados juntos em botões, campos, abas e selos em qualquer sistema (sem isso, o Chrome no Windows arredonda as métricas e deixava o texto cerca de 1,5 px acima do centro). Não centralize texto com `padding` ou `translate` desiguais por componente; trocando a fonte, recalcule pelos valores do hhea e do `sCapHeight`.
- Nos PDFs gerados no servidor, o DomPDF (trilha, comprovante, teste do selo) incorpora a Arial regular, negrito e itálico, e a TCPDF (carimbo, rubricas, assinatura e texto dos campos, por `App\Services\Pdf\PdfFont`, família `odsarial`) a Arial regular e negrito, em subconjunto (02/12/2026). A trilha e o comprovante são minimalistas: sem caixas, fundos nem o selo com moldura, linhas finas só entre os itens, tudo em sequência sem quebra de página forçada e todo endereço como link (`docs/modulos/provas-do-envelope.md`). No iPhone, por ora, os estilos semânticos do SwiftUI seguem com a fonte do sistema e o Dynamic Type. O site e a central de ajuda ficam fora deste repositório e trocam a fonte por lá. No modelo Word, a família de reserva é Arial.
- **Antes, de 19 a 22/11/2026**: pilha do sistema iniciada por `-apple-system` na web, nos e-mails e nas imagens, e DejaVu Sans nos PDFs.
- **Antes, em 18/11/2026**: TASA Orbiter na interface e DM Sans no resto (à tarde) e DM Sans em tudo.
- **Antes**: Museo Sans (18/11/2026, de manhã) e Mona Sans em tudo (17 e 18/11/2026), Outfit nos títulos e Inter no texto (app, site e central de ajuda, de 13 a 17/11/2026) e Museo Sans (e-mails e trilha em PDF de 12 a 17/11/2026; o site e a central até 13/11/2026; antes ainda Nunito Sans e Inter).

| Uso (app) | Tamanho/peso/linha |
|---|---|
| Título de página (h1) | 32 / 600 / 40 (24 / 600 / 32 no celular) |
| Título de seção, janela, gaveta e cartão | 16 a 24 / 600 |
| Subtítulo (h3) | 16 a 18 / 500 |
| Número grande (`font-display`) | 20 a 30 / 600 |
| Corpo, título da linha da tabela | 16 / 400 / 24 |
| Botão do aplicativo e do Superadmin | 14 / 400 em todos os tamanhos (desde 23/11/2026; 600 na assinatura e nas páginas públicas) |
| Item de menu do cabeçalho | 16 / 600 / 24 |
| Texto pequeno, célula, chip, item da lateral | 14 / 400 / 19.6 (ativo 600) |
| Cabeçalho de tabela | 12 / 600 / 18 |
| Subtítulo da linha ("Para: …") | 12 / 500 / 18 |
| Rodapé legal | 10 / 400 / 12 |

Fontes de assinatura: referência usa 8 fontes cursivas próprias ("1_DocuSign"…"8_DocuSign") + Mistral/Rage. Substituição OFL: *Dancing Script, Great Vibes, Allura, Sacramento, Parisienne, Satisfy, Caveat, Homemade Apple*.

## Espaçamento, raio, sombra, movimento
- Grade de 4 px (paddings observados: 4/8/12/16/24).
- Raio: **4 px** (botões, inputs, chips — 29 ocorrências), 12 px (cartões/modais), 9999 px (avatar, pílulas).
- Sombra: praticamente plana; menus/modais com sombra suave (próprio: `0 4px 16px rgba(19,0,50,.16)`).
- Transição: `background-color .1s cubic-bezier(.33,0,.67,1)` em botões; `.2s` no menu do cabeçalho.
- z-index próprio: header 30, drawer 40, modal 50, toast 60, tooltip 70.

## Layout
| Elemento | Valor [observado] |
|---|---|
| Cabeçalho | 64 px, padding 0 16 px, branco, borda inferior 1 px ink-100 |
| Aba do cabeçalho | padding 0 24 px, altura 64, indicador inferior 4 px brand-900 na ativa |
| Barra lateral | 280 px, itens 41–48 px, padding 11/15/11/23, ativo com fundo ink-050 + barra esquerda 4 px |
| Conteúdo | padding lateral ~48 px, título 32 px |
| Tabela | cabeçalho 65 px (12/600, padding 12/16), linhas ~67 px, células padding 4/16 |
| Rodapé | 50 px, 10 px |
| Editor | paleta ~400 px · documento flexível · miniaturas ~280 px; barra de ferramentas 70 px |
| Breakpoints próprios | 640 / 768 / 1024 / 1280 |

## Componentes e estados
| Componente | Especificação |
|---|---|
| **Button** primary | Ultramar, texto branco, altura mínima 48 px na área autenticada, raio de 8 px e rótulo 14/400 no app e no Superadmin (14/600 na assinatura e nas páginas públicas) |
| Button accent (CTA) | bg accent-600 (Enviar, Seguinte, Concluir) |
| Button secondary | Superfície do painel com texto e contorno Ultramar, também nas linhas das tabelas (Reenviar, Baixar, Duplicar; desde 28/11/2026, antes sem contorno até o hover) |
| Button ghost/tertiary | sem borda, hover ink-050 |
| Button sm | Altura mínima 36 px no painel, rótulo 14/400 |
| Input / Select | Na área autenticada, altura mínima de 48 px ou 36 px no compacto, foco ultramar de 2 px; com `counter` (`UiInput`, `UiTextarea`), a contagem "12/80" é só visual e o limite vai para a descrição do campo ("Até 80 caracteres.", desde 27/11/2026) |
| Combobox/autocomplete | input + lista (contactos, pesquisa) |
| Checkbox / Radio / Switch | 16–20 px; switch "Necessário" roxo; nosso interruptor ligado em ultramar e desligado em ink-500 (3:1 com o branco, o mínimo de um controle), com a descrição ligada por aria-describedby; o `UiCheckbox` também marca as linhas de uma tabela (`v-model="selected" :value="id"`, a lista dos marcados) e leva o `aria-label` para a própria caixa (desde 17/11/2026, revisão "App dos clientes") |
| Chip de filtro | bg ink-050, h 32, botão ✕ à direita |
| Tabela | ver layout; linha hover ink-050; seleção com checkbox |
| Badge de estado | ícone 20 px + texto 14 (verde/vermelho/cinza) ou barra de progresso 4 px accent |
| Dropdown/menu | lista 14–16 px, itens 40 px, sombra suave; nosso `UiDropdown` com teclado (Enter ou ↓ abre no primeiro item, ↑ ↓ Home End, Esc e Tab fecham e devolvem o foco), itens marcáveis (`checked`, a marca ✓ em ultramar nos filtros) e o ⋮ de mais ações sempre pelo `UiRowMenu` (`bordered` ao lado dos botões do cabeçalho e `inverse` na barra escura da assinatura, com ícone branco de 24 px em um botão de 40 px) |
| Lista de detalhes | `UiDetail` dentro de um `<dl>`: rótulo em grafite à esquerda, valor à direita (quebra alinhado à direita); `inherit` nas linhas de recibo (o rótulo com a cor da linha: preço em nanquim, desconto em verde); `stacked` na grade de detalhes (`grid gap-x-8 gap-y-4 sm:grid-cols-2`): rótulo de 12 px em grafite em cima e o valor embaixo, nos detalhes e no histórico do envelope, nos dados de cobrança do pagamento, no certificado do selo, no modelo do WhatsApp e no GitHub e na FreeTSA de Integrações (desde 20/11/2026, revisão "Componentes e design system"), e nos detalhes da cobrança do Superadmin (27/11/2026); `divided` nas linhas com divisória na largura de um `UiCard :padded="false"` (`<dl class="divide-y divide-ink-100 text-sm">`, 10 px de respiro, o valor à direita com as ações da linha, copiar e editar, e descendo para a linha de baixo quando não cabe): Sistema e Integrações do Dashboard e Rede e Sistema da VPS (desde 27/11/2026, revisão "Componentes e design system") |
| Indicador | `StatCard` (e `ResourceCard`, com o minigráfico) sobre o `UiMetricCard`: número em `font-display` 600 tabular; `tone` com os nomes do kit (sem tom em nanquim, `accent`, `success`, `warning`, `danger`, `neutral` em grafite para "não conectado", "nada na fila"); no Superadmin, a faixa de indicadores do topo é o `Superadmin/StatGrid` (2 colunas no celular, uma linha no computador, o último cartão ímpar na linha toda no celular; desde 20/11/2026, revisão "Painel Superadmin") |
| Barra de progresso | `UiProgress` (desde 25/11/2026, revisão "Componentes e design system"): trilho em linha (ink-100) e preenchimento na cor do `tone` (accent, success, warning, danger); `size` sm 4 px (situação do envelope), md 6 px (consumo: cartões de uso da conta, resumo da conta do Atendimento, orçamento das jornadas do WhatsApp) e lg 8 px (envio em massa em andamento); `value: null` = sem medida (ilimitado, não incluído), com o trilho mais claro; no consumo valor/limite, a cor do `usageTone` de `lib/tones.ts` (70% aviso, 90% perigo); com `label`, `role="progressbar"` e o valor para o leitor de tela, sem ele decorativa (o número está escrito ao lado). Nunca a barra escrita à mão |
| Contador | `UiCount` (desde 25/11/2026, revisão "Componentes e design system"): pílula de 20 px, 12/600 tabular, milhar com ponto; `tone` accent (o "Aguardando você" do menu do app e as conversas aguardando a equipe do menu do Superadmin, iguais), neutral (contagem das abas de página, na cor da aba) e selo (não lidas do Chat); `max` mostra "99+"; `label` diz em `sr-only` o que o número conta. A bolha sobre um ícone (sino, botão da Ajuda) é outra forma, com o `badgeLabel` |
| Voltar | `UiBackLink` no topo das páginas de detalhe (app e Superadmin): "← Envelopes", 14 px em grafite, seta de 18; nas Configurações, pelo `back` do `SettingsLayout` (o pagamento: "← Plano e cobrança"; desde 20/11/2026, revisão "App dos clientes") |
| Data e hora em tabela | `UiDateCell` (desde 20/11/2026, revisão "App dos clientes"): a data em cima e a hora embaixo em 12 px grafite, num `<time>`, nas colunas Última alteração e Data (Envelopes, Modelos, Envios em massa); "—" sem data |
| Link de texto | `UiButton variant="link"` (14 px 600 ultramar, área de toque de 40 px) para "Ver todos", "Dispensar", "Ver detalhes", "Pagar", "Abrir" nos cabeçalhos de cartão e nas linhas, e para as ações de texto soltas (em Preparar: "Mais opções", "Adicionar papel", "Pedir documentos", "Remover código", "Adicionar instrução", "Ver planos"; "Marcar todas como lidas" no sino; "Cancelar troca" e o link da senha no Perfil; o cupom no pagamento), nunca o `<a class="text-sm text-accent-600 hover:underline">` escrito à mão; o link dentro de uma frase segue `<a>` (desde 25/11/2026, revisão "App dos clientes") |
| Ação de um clique | `useBusyAction()` (`resources/js/composables/useBusyAction.ts`, desde 25/11/2026, revisão "App dos clientes"): o POST que abre outra página ou recarrega (Assinar, Reenviar, Duplicar, Enviar de novo, Usar e Criar modelo) com `run(chave, url)`; o botão mostra `:loading="busy === chave"` e outro clique é ignorado até a resposta (o clique duplo criava dois rascunhos). O **Enviar documento**, que cria o envelope (menu lateral, Início e Envelopes), usa o mesmo `run`, mas sem `:loading` nem ícone de carregamento (02/12/2026); no Início, o atalho mantém o ícone como os outros da faixa. Nunca `router.post` solto num `@click` desses |
| Foco do botão que fica indisponível | `UiButton` (desde 25/11/2026, revisão "Celular e acessibilidade"): o botão focado que passa a `loading` ou `disabled` não deixa mais o foco cair no início da página. Com `loading`, o foco volta a ele quando a resposta chega, se nada mais o pegou (uma janela, um campo). Desabilitado por um instante, o foco vai ao controle seguinte e volta ao botão quando ele se libera. Desabilitado de vez ("Marcar todas como lidas", subir no topo), o foco fica no seguinte (`focusNear` de `composables/useDialogFocus.ts`, dentro da janela em que o botão está). Os botões escritos à mão que se desabilitam pelo uso fazem o mesmo: a paginação (`UiPagination`) e o tamanho do texto (`WorkspaceAppearance`) |
| Título que abre e fecha | `UiCollapseHeading` (desde 27/11/2026, revisão "App dos clientes"), com o `UiCollapse` logo abaixo (`controls` = o id dele): o botão dentro do título (`h2`/`h3`), nunca o título dentro do botão, que some da lista de títulos do leitor de tela; `section` nas seções de Preparar (Adicionar documentos, destinatários e mensagem) e `card` no cabeçalho de um `UiCard :padded="false"` (Incluído em todos os planos e Compare os planos, com a linha `description`) |
| Recurso fora do plano | `PlanLock` (`Components/Plans`): o cadeado e o nome do plano; o administrador vê o botão para Plano e cobrança (cabeçalhos e cartões) ou, com `inline` (desde 27/11/2026), a frase do slot e "Ver planos" em outra aba, para o formulário em andamento ficar onde está (Preparar: documentos pedidos, código de acesso e lembretes). O atalho com cadeado (menu lateral, Usar modelo do Início) usa `useFeature().openLocked(chave, nome)`: o administrador vai a Plano e cobrança e os outros recebem o aviso de quem pode contratar |
| Rótulo estático | `UiBadge` neutro (funções do modelo, eventos do webhook, os documentos pedidos em Preparar, desde 27/11/2026); a sugestão que entra com um clique é o `UiChip` sem o X (documentos pedidos), nunca o `<span class="rounded-sm bg-ink-050">` escrito à mão |
| Botão só de ícone | `UiButton variant="ghost" icon size="sm"` (36 px, a `.ods-hit` e o foco do kit) nas linhas densas (subir, descer e excluir documento em Preparar, a ordem dos provedores de SMS, tirar papel, remover destinatário), nunca `<button class="rounded-sm p-2 hover:bg-ink-050">`; destrutivo com `class="text-danger-600"` |
| Valor para copiar | `UiCopyField` (token, segredo, endereço, link): dado técnico em 500 tabular, sem fonte monoespaçada; `compact` só com o ícone; `openable` abre o endereço em outra aba |
| Filtros e lote | `UiFilterBar` (busca → filtros → "Limpar filtros", este pelo `clearable`/`@clear`, nunca escrito à mão) e `UiBulkBar` (faixa da seleção em lote: quantos, as ações e "Limpar seleção") |
| Código de 6 dígitos | `UiCodeInput` (só números, teclado numérico, `one-time-code`, dígitos de 24 px espaçados) com o `UiResendButton` ("Reenviar em N s" em grafite, "Enviando…", "Reenviar código"; desde 20/11/2026 é o `UiButton variant="link"` com 44 px de altura, igual aos links ao lado dele) e o cronômetro `useCountdown`: entrar por SMS, recuperar a senha, confirmar o celular, cadastro, confirmação do Google e os códigos da assinatura (desde 17/11/2026, revisão "Assinatura e acesso"); a caixa que diz para onde o código foi é o `UiAlert` `accent` com o `icon` do canal; o botão que confirma fica desabilitado até os 6 dígitos, dentro do `UiTooltip` com `codeHint` de `lib/validation.ts` ("Digite os 6 dígitos do código.", desde 20/11/2026); desde 25/11/2026 o botão, a dica e a linha do reenviar (com o link ao lado no slot `aside`: "Entrar com a senha", "Usar outro número", "Alterar celular") são um componente só, o `UiCodeSubmit`, nunca montados à mão; o código na hora de assinar fica na janela, com o botão no rodapé |
| Controle segmentado | `UiSegmented` (poucas opções lado a lado, `md` na largura toda ou `sm` compacto): radiogroup com setas, Home e End, só a escolhida no Tab; `hint` na opção para a vantagem em verde (Anual "−20%" em Plano e cobrança e no pagamento) |
| Pílula de ligar e desligar | `UiTogglePill` (desde 27/11/2026, revisão "Painel Superadmin"): botão com `aria-pressed` no desenho da pílula do `UiFilterMenu pill` (32 px, `.ods-hit`, ink-050; escolhida em Névoa com o texto em ultramar), num `role="group"` com nome e a 8 px uma da outra; contagem no slot. Dias dos lembretes por SMS (várias), perfil de acesso da Equipe e triagem do Atendimento (uma), nunca o `<button class="rounded-full border …">` escrito à mão |
| Modal | raio 12 (assinatura raio 4), título 20–24 px, rodapé com ações à direita; tela cheia para Histórico; nosso `UiModal` leva o foco para dentro ao abrir, gira o Tab dentro dele e devolve o foco a quem abriu (`useDialogFocus`); as câmeras da assinatura (documento pessoal e selfie), em tela cheia, usam o mesmo foco (desde 27/11/2026, revisão "Assinatura e acesso") |
| Drawer | (próprio, para Superadmin) 480 px à direita; o mesmo foco do modal, e o Esc fecha sem precisar clicar dentro |
| Tooltip | fundo branco borda cinza (ex.: "Obrigatório - Assinar aqui"); nosso: fundo nanquim e texto branco (`v-tooltip`, `UiTooltip`), fecha no Esc com o foco em qualquer lugar, não repete como descrição o nome do controle; o `UiTooltip` (botão desabilitado, ⓘ do `UiInfoTip`) deixa o texto em `sr-only` ligado ao controle por aria-describedby, para o leitor de tela ler o motivo; a `v-tooltip` aberta pelo foco liga a descrição ao controle focado, mesmo quando a diretiva está num invólucro (os campos sobre o PDF da assinatura: "Obrigatório", "Opcional" ou a instrução de quem enviou; desde 25/11/2026) |
| Toast | canto inferior esquerdo, "Sucesso: …"; nosso: + botão **Desfazer** quando a ação tem volta (como marcar notificações como lidas; exclusão nunca tem, desde 02/12/2026), uma região viva só (`aria-live="polite"`, sem `role` em cada aviso), "Erro:" em `sr-only` no de erro e o tempo parado enquanto o mouse ou o foco estão no aviso (`hold`/`release` de `lib/toast.ts`); acima de qualquer barra fixa de baixo (`.ods-toaster` do `app.css`, desde 27/11/2026, revisão "Celular e acessibilidade"): a faixa das ações em lote (`--ods-selection-height`, do `UiBulkBar`) e a barra do Assinar e a do fluxo de Preparar no celular (`--ods-bottom-bar`, que a tela com a barra define), para o aviso não cobrir a ação principal |
| Pular para o conteúdo | `UiSkipLink` (classe `.ods-skip` do `app.css`): primeiro item do Tab no `AppLayout` e no `SuperadminLayout`, escondido até o foco, leva ao `<main id="conteudo" tabindex="-1">` (sem o halo, que é só dos controles) |
| Movimento | Com `prefers-reduced-motion`, `app.css` torna as transições e animações instantâneas e reduz a velocidade do spinner. Para levar um destino à vista, `scrollToElement` em `resources/js/lib/scroll.ts` consulta a preferência a cada chamada e usa rolagem suave apenas quando o navegador permite movimento. |
| Alert/Banner | faixa roxo-claro com ícone e CTA ("Rever sugestões") |
| Tabs | (desde 01/12/2026 em pílula, veja "Design system do preset shadcn-vue") toda página usa a aba do `UiPageTabs`, com ícone (desde 28/11/2026: Notificações, detalhe do envelope e do envio em massa, Configurações › API e os detalhes da conta e do usuário no Superadmin deixaram as sublinhadas); o `UiTabs` sublinhado (2–3 px) fica só onde a pasta não cabe: janela, menu do sino, painel de ajuda e adoção da assinatura (abas maiúsculas); os dois com `label` obrigatório, o nome do grupo para o leitor de tela ("Seções do envelope", "Seções da conta"; desde 25/11/2026) |
| Empty state | ícone + título 20 px + frase |
| Loader | progressbar / spinner roxo 48 px; nosso `UiSpinner` é uma região viva (`role="status"` com o `label` em `sr-only`) e, com `decorative` (desde 27/11/2026, revisão "Celular e acessibilidade"), só o anel escondido do leitor de tela, quando o texto ao lado já diz o que carrega ("Pesquisando…", "Buscando…", "Finalizando a sua assinatura…"): a região viva fica no texto (`role="status"` em quem usa), nunca uma região dentro da outra nem a leitura dupla ("Carregando... Pesquisando…") |
| Stepper | trilho "Configurar envelope > Adicionar campos"; assistente Adicionar utilizador |
| Editor | toolbar, campo posicionável (borda 1 px cor do destinatário, alças nos cantos), barra flutuante, zoom, miniaturas |

## Ícones

Bootstrap Icons 1.13.2 (MIT) fornece os SVGs locais. O catálogo em `scripts/icons/map.json` associa cada função ao desenho do pacote. O componente Vue de `@/icons` usa a grade original de 16 × 16, conserva os espaços internos e herda a cor do texto. Um ícone com rótulo acessível é anunciado como imagem. Os que acompanham um texto são decorativos.

Escala (`IconSize` em `resources/js/icons/icon.ts`; o vue-tsc recusa outro valor):

| px | Onde |
|---|---|
| 16 | junto de texto de 12–13 px (badges, metadados, notas, cabeçalho de tabela); indicador no fim de texto de 14 px (link externo, chevron de filtro e de menu compacto); marcador de lista em texto de 14 px |
| 18 | controle com texto de 14 px: botão sm, abas (`UiPageTabs`), opções de select, links "Voltar", situação em tabela (`UiStatus`); ícone sozinho em botão compacto de 26 px (copiar dentro de campo) |
| 20 | padrão: botão md/lg (antes ou depois do rótulo), menu lateral, campos (lupa, chevron do select), alertas e toasts, item de lista com duas linhas, ícone sozinho em botão de 32 px (`UiButton icon size="sm"`, paginação) |
| 24 | ícone sozinho em botão de 40 px (menu, busca, fechar modal e gaveta, ⋮), seção recolhível, `StatCard`, resultado da verificação |
| 28 | dentro de círculo de 56 px (`UiEmptyState`, cabeçalho de página do Superadmin) |
| 32 / 40 | ilustração no topo de cartão (código de acesso, documento pessoal, documento sem miniatura) |
| 48 | confirmação ou situação final (pagamento aprovado, assinatura concluída, documento reconhecido) |

Ícone em círculo = metade do diâmetro (h-8 → 16, h-9/h-10 → 20, h-12 → 24, h-14 → 28). No app e no Superadmin, o
círculo é sempre o `UiIconAvatar` (desde 17/11/2026, revisão de interface "Componentes e design system"): entidade com
`:color-index` (conta, plano, token) ou destaque e situação com `tone` (accent = névoa com o ícone em ultramar; neutral,
success, danger, warning e info = fundo -100 com o ícone -600, de `TONE_SOFT` em `resources/js/lib/tones.ts`), nos
tamanhos md 40/20 (listas) e lg 56/28 (cabeçalho de página e de detalhe, também os que tinham 48/24). Na agenda do WhatsApp, `tone="selo"` usa o ícone branco sobre o fundo Selo nas ações de criar contato e iniciar conversa. Os mapas situação → cor do ícone e da bolinha também saem de `lib/tones.ts` (`TONE_TEXT`, `TONE_DOT`; neutro em
ink-500), assim como a pílula da cobrança e da assinatura (`billingTone`, a mesma no app e no Superadmin).

Prefira a versão em contorno. A cor identifica a situação e o destino ativo. Em etapas de configuração, um círculo vazio indica pendência e um círculo com marca de verificação indica conclusão.

Cor:
- herdada do texto (`currentColor`): botão, link e menu não declaram cor no ícone;
- apoio ao lado de texto secundário: `ink-700`; situação neutra ou desligada: `ink-500` (3,3:1 sobre branco); nunca `ink-300` em ícone que informa algo (1,7:1);
- situação: `success/danger/warning/info-600`; as pílulas de situação (`UiBadge`, no `UiStatus` e em todo o app e o
  Superadmin) não levam ícone e o texto fica em 400 (desde 28/11/2026). Na situação do envelope (`UiStatus`), o rótulo do
  `UiBadge` (fundo -100, texto de 12 px -600): concluído `success`, recusado
  `danger`, expirado `warning`, anulado e rascunho `neutral`, a corrigir e em curso sem progresso `accent`; em curso com
  progresso, barra ultramar e "Aguardando Fulano" embaixo;
- destaque da marca (marcadores de vantagens, ilustração de cartão, ícone em círculo névoa): `accent-600`, com moderação (10% de ultramar);
- fundo escuro (barra da assinatura, câmera): `white/80`, ativo em `accent-300` (luz). O menu lateral do Superadmin é o mesmo menu claro do app: ícones e contadores seguem as regras de fundo claro (desde 25/11/2026, o contador do Atendimento deixou o Luz da época do menu escuro).

Alinhamento: ao lado da primeira linha de texto em `items-start`, o ícone desce (altura da linha − ícone) ÷ 2: texto de 14 px (linha de 20) → 16 com `mt-0.5`, 18 com `mt-px`, 20 sem margem; texto de 16 px (linha de 24) → 20 com `mt-0.5`, 24 sem margem; texto de 12 px (linha de 16) → 16 sem margem. Em `items-center`, sem margem.

Área de toque: botão só de ícone com 40 px (ícone 24 + `p-2`) ou 32 px (ícone 20 + `p-1.5`); dentro de campo ou linha densa, 26 px (ícone 18 + `p-1`). O fechar dos cabeçalhos usa `-m-2 p-2`: ganha área sem aumentar o cabeçalho. Todo controle menor que 40 px leva a `.ods-hit` (`app.css`, desde 17/11/2026, revisão "Celular e acessibilidade"): uma área invisível de no mínimo 40 × 40 centrada nele, sem mudar o desenho. Já vem no `UiButton` sm e no `link`, no `UiSelect` sm, nas pílulas (`UiPills`, `UiFilterMenu pill`, `UiTogglePill`), no `UiChip` (o ✕ com 40 de largura), na paginação, no `UiSwitch`, no `UiCheckbox` sem texto (tabelas), no `UiSegmented` (sm e md), no `UiSortHeader`, no `UiBackLink`, no "Limpar seleção" do `UiBulkBar` (32 px de altura no celular), no abrir do `UiCopyField`, no fechar e no "Desfazer" do toast, no remover dos recentes da busca e no ⓘ (`UiInfoTip`); o elemento só precisa estar posicionado (a classe põe `relative`, e um `absolute` da tela vale por cima). Controles vizinhos com área ampliada ficam a 8 px um do outro (`gap-2`), para as áreas não se sobreporem. Onde os vizinhos ficam colados no computador (lida e excluir do aviso, mês e ano do calendário), o controle passa a 40 px só na tela de toque (`[@media(hover:none)]:h-10` ou `pointer: coarse` no `workspace.css`), sem mudar o desenho com o mouse (desde 20/11/2026). Opção de lista que se escolhe com o mouse usa `@mousedown.prevent` (o campo não perde o foco) e escolhe no `@click`, que também chega pelo leitor de tela e pelo toque.

O WhatsApp usa o glifo do Bootstrap Icons. O botão de autenticação do Google usa sua marca colorida oficial.

- App, Superadmin, assinatura e iPhone compartilham o mapa. `node scripts/icons/build.mjs` gera os componentes Vue, os SVGs para TCPDF e os imagesets vetoriais nos tamanhos usados pelos controles nativos. O iOS aplica a cor do controle pelo modo template.
- O site e a central de ajuda têm seu próprio mapa e gerador no projeto `odsign-site`. O Blade renderiza os SVGs também com JavaScript desligado.
- Nos e-mails, `node scripts/icons/mail.mjs` gera PNGs 2× com o desenho de 28 px centralizado no quadrado de 56 px.
- Nos campos de documentos PDF, a caixa selecionada recebe uma marca de verificação e o botão de opção selecionado recebe um ponto. Ambos acompanham a cor e as dimensões do campo.

## Marca
Nada da marca de referência é usado: nome do produto próprio (**ODSign**), logotipo próprio (monograma), paleta derivada mas não idêntica nos tons de destaque quando possível.

---

# Regras do app (cores, marca, tipografia, ícones, celular e interação)

## Simplicidade e organização das telas

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Simplicidade (decisão de 15/11/2026; organização revista em 17/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas. Menu lateral curto (Início, Envelopes com as pastas e o contador de **Aguardando você**, Modelos, Contatos, Relatórios e Configurações, sem títulos de bloco, na ordem Meu perfil (dados pessoais, celular e comunicações), Assinatura, Segurança, Dados da empresa, Notificações, Plano e cobrança, Usuários e API e automações (desde 28/11/2026; as da empresa só para o administrador); contadores da prop compartilhada `envelopeCounts`); as situações dos envelopes (Todos · Aguardando você · Rascunhos · Em curso · Concluídos · Expiram em breve) e as visões de Modelos são abas no topo da página (`UiPageTabs`); com texto na busca, a lista procura em qualquer data; a situação mostra "1 de 3" e "Falta Ana e mais 1" (`Presenter::waiting`, só nas telas do app); na página do envelope, quem falta, **Lembrar** (`EnvelopeService::remind`, só a pessoa) e **Copiar link de assinatura**; o Início tem **Primeiros passos** (some ao concluir ou em Dispensar, `users.onboarding_dismissed_at`) e, para o administrador, a faixa do plano só quando importa (desde 02/12/2026 na largura toda, acima da saudação, `.ods-plan-banner` em `workspace.css`: ícone de 28 num quadrado primary, a data e os dias que faltam em destaque, a contagem e a barra do uso do mês em primary, âmbar a partir de 80% e vermelho no limite, e o botão primary **Ver planos** com a seta; no celular o botão desce na largura toda; em aviso, tudo em âmbar). Glossário: Excluir (nunca Eliminar; desde 02/12/2026 sempre de vez, com confirmação antes dizendo que não dá para desfazer, sem Lixeira, Restaurar nem Arquivar), Situação (nunca Estado), Duplicar, Código (das formas de autenticação; o token de API segue token), Comprovante. Na assinatura, o termo de uso é aceito ao selecionar Assinar (ou ao enviar os documentos pedidos), com a frase e o link do termo ao lado do botão: sem a janela "Antes de começar" (o servidor segue exigindo `consent_at` antes de CPF, câmera, documentos pedidos e conclusão). Em Preparar, os documentos ficam numa lista (nome inteiro, ordem e lixeira; a área de envio vira uma faixa depois do primeiro) e o cartão do destinatário mostra só nome, forma de envio, **Papel** (o antigo Tipo entrou nele: "Só recebe uma cópia" e "Só visualiza"; "presencial" só pela API) e forma de autenticação, numa grade de duas colunas alinhadas (no celular, uma coluna, com o e-mail ou celular embaixo da forma de envio); desde 28/11/2026 o cartão tem duas colunas (uma no celular): à esquerda Nome, Forma de envio com o e-mail ou o celular e Papel; à direita a Forma de autenticação em lista (`AuthMethodList`: Autenticação padrão e Autenticação avançada, em caixas de seleção, várias por pessoa); embaixo, uma linha sempre visível, sem "Mais opções", com **Adicionar aos contatos**, **Pedir CPF/CNPJ**, **Rubricar todas as páginas** e o botão **Solicitar documentos em arquivo** (os pedidos em `UiBadge` embaixo e, depois, o código de acesso; a mensagem privada por destinatário saiu do app no mesmo dia); a cota de WhatsApp e SMS só aparece quando alguém usa o canal; lembretes e expiração são uma linha com o resumo ao lado da Categoria (**Alterar** abre a janela; os lembretes vêm ligados por padrão nos envelopes novos, `reminders.enabled` da conta; a Categoria é filtro da lista e coluna do CSV). Na correção, quem já assinou aparece resumido, e o envelope **A corrigir** tem a pílula própria (sem "Aguardando") e **Continuar correção** no topo da página (na lista, **Corrigir**). Na assinatura, um aviso no topo e uma frase na barra dizem tudo o que vem depois de Assinar (no celular, a barra é compacta e o botão fica só nela); os passos (documentos, CPF) abrem só quando faltam e seguem sozinhos para a confirmação final, que leva a rubrica junto.

Exclusão definitiva (decisão de 02/12/2026): acabaram a Lixeira, o soft delete, o **Restaurar**, o **Desfazer** de exclusões e o **Arquivar** em todo o app. O botão é sempre **Excluir** e apaga de vez, com a confirmação antes (`ConfirmDialog` + `useConfirm`) dizendo que não dá para desfazer; nenhuma lista tem aba ou pílula Lixeira. Vale para envelopes e modelos (qualquer envelope, inclusive concluído, sai com documentos, trilha, provas e arquivos, e a confirmação sugere baixar antes; em curso, anule antes), pastas, contatos, usuários da conta (Configurações › Usuários: os envelopes, modelos e pastas de quem sai passam para quem excluiu), webhooks, notificações (**Excluir** e **Excluir lidas** no lugar do Arquivar e da aba Arquivadas) e, no Superadmin, contas, usuários, planos, cupons, parceiros e as mensagens de Superadmin › E-mail (`docs/superadmin.md`). Serviço central: `App\Services\Erasure`; o que sai só volta pelo backup (`docs/backup.md`). O "Desfazer" do toast continua só nas ações que têm volta (como marcar notificações como lidas).

## Cores

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Cores: só a paleta oficial (branco, nanquim, ultramar, luz, névoa, grafite, selo + linha `#E4E3E4` + as de apoio do handoff `linha-tabela` #F0EEF4 e `rascunho` #F0EFF0; na trilha em PDF e nos e-mails, hex da paleta e das cores de apoio; exceção: as cores de feedback `success/danger/warning/info-*` mantêm os tons antigos para alertas, banners, toasts, badges e status; e o "G" do `GoogleIcon`, nas cores do Google, que a regra de marca do botão Continuar com o Google exige) em `resources/css/tokens.css`/`tokens.json`; a paleta padrão do Tailwind foi removida (`--color-*: initial`). Não use hex soltos nem `bg-[#...]`: use os tokens (`ink-*`, `accent-*`, `success-*`...) ou tintas da paleta. Links usam `accent-600` (ultramar), não `info-600`.

## E-mails

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

E-mails: um único layout (template v1.1, `docs/identidade-visual/08-email`, Museo Sans em tudo, sem fonte monoespaçada) em `resources/views/mail/envelope.blade.php` + versão texto, montado por `App\Mail\EnvelopeNotification` (modelo = `icon`, `heading`, `lead`, botão, `fromName`, `messages`, `details`, `note`); imagens PNG 2x em `public/email/` (logo, símbolo e 6 ícones, estes gerados por `scripts/icons/mail.mjs`). Novos e-mails passam por `Notifier` (ou `Notifier::plain(..., options)`), nunca outro layout. Tabelas e estilos inline com hex da paleta (exceção à regra de tokens, e-mail não lê CSS do app).

## Marca

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Marca (identidade visual v2, `docs/identidade-visual`, handoff em `12-handoff-claude-code`): o nome se escreve sempre **ODSign** (O e D maiúsculos; nunca "OdSign"), e os textos do site e da ajuda passam por `SiteKit::brand`, que troca pelo nome de Configurações gerais; logotipos oficiais em `public/brand` (nunca redesenhar com a fonte): `AppLogo` usa a horizontal em cor nos fundos claros, a negativa nos escuros, só o símbolo onde `name=""`, a horizontal em cor no menu lateral aberto das duas áreas e a horizontal oficial com selo no Superadmin. O site usa `<x-site.logo>`. Favicon SVG, ícones instaláveis e manifesto ficam em `public/`, com o Ultramar na cor do tema. Logotipo/favicon enviados em Superadmin › Configurações gerais substituem os oficiais (hoje não há nenhum). Componentes: botões e campos com raio 11, rótulo do botão em 14 px, 600, sem caixa-alta nem espaçamento extra entre letras; situação em pílula (Concluído em `selo`, Rascunho/Anulado em `rascunho`, em curso em névoa); cartões com raio 16 e título 18 px 600; tabelas com linhas de no mínimo 56 px e divisória `linha-tabela`; canto reto (`rounded-canto-sm`/`rounded-canto`/`rounded-canto-lg`) em alertas, marcadores numerados e caixas de destaque, só no app: nos e-mails e na trilha em PDF (decisão de 17/11/2026, apesar do canto reto nos modelos de `docs/identidade-visual`), todo objeto arredondado tem o mesmo raio nos quatro cantos (e-mail: destaque e cartão 16, botão e caixa de mensagem 10, ícones 12 em `scripts/icons/mail.mjs`, com `?v=` do conteúdo no endereço por `EnvelopeNotification::image`; a trilha em PDF não tem caixas nem cartões desde 02/12/2026).

## Avatares

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Avatares: pessoas usam `UiAvatar` (foto de perfil `avatar_url` ou iniciais); contas usam `UiIconAvatar` com `Building2` e planos com `Package`. Sempre `:color-index` = id da entidade e tamanho `md` em todas as listas (`sm` só fora de listas: menu do cabeçalho, chip).

## Tipografia

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

A escala de tipografia da seção **Tipografia** vale também para a assinatura, o site e o Superadmin. `font-sans` e `font-mono` usam a pilha iniciada pela Inter, e `font-display` a iniciada pela Inter Display. Códigos, IDs e valores numéricos usam `tabular-nums`.

## Ícones (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Consulte a seção Ícones para o mapa do Bootstrap Icons, os tamanhos dos controles e os comandos de geração.

## Foco, cursor e tooltips

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

No app, no Superadmin e nas páginas públicas (entrar, recuperar a senha, cadastro, verificar documento e as demais em `.ods-auth`, desde 23/11/2026), o campo focado ou aberto tem borda de 1 px no tom de foco, halo de 3 px encostado à borda e rótulo realçado; botões e links ganham o mesmo halo no foco por teclado. O tema escuro (só no app e no Superadmin) usa Luz. O modo de cores forçadas usa o destaque do sistema. Os seletores alinham a lista às bordas do campo. A seleção múltipla mantém as opções abertas e indica a seleção parcial em **Marcar todos**. O período dos envelopes aceita datas digitadas e calendário por teclado. As regras ficam em `resources/css/workspace.css` e o foco das demais superfícies vem de `resources/css/app.css`.

Cursor: mãozinha em tudo que é clicável e "não permitido" quando desabilitado, definido uma vez em `resources/css/app.css`; não adicione `cursor-pointer` nos componentes.

Tooltips: visual único (fundo nanquim, texto branco) em `resources/js/lib/tooltip.ts`. Use a diretiva `v-tooltip` (`.truncated` para texto cortado, `.bottom` para abrir abaixo, `.right` à direita, como no menu lateral recolhido) ou `<UiTooltip>` em botões desabilitados; não use o atributo `title` como dica.

## Celular e layout responsivo

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Abaixo de 1024 px o menu ocupa a largura da janela sob o cabeçalho. A navegação fecha com Escape, ao mudar de página ou ao abrir outro painel. O foco retorna ao botão Menu. A busca abre pelo ícone no cabeçalho. No desktop, a preferência de menu recolhido é compartilhada pelas duas áreas e a lateral passa a 72 px. Os rótulos completos continuam disponíveis pelo teclado e pelo leitor de tela.

Em 390 px as colunas do início se empilham. Abas rolam dentro da própria faixa, com a aba ativa à vista. Tabelas ocultam as colunas secundárias e repetem as informações essenciais sob o nome. A rolagem de tabelas largas fica no contêiner. O rodapé de `UiModal`, `UiDrawer` e `UiCard` empilha os botões no celular, com a ação principal acima de Cancelar. O rodapé do `UiCard` é branco como o cartão, separado só pela divisória (desde 30/11/2026). A página de detalhe do envelope mantém as ações de envio e assinatura junto do documento. Em Preparar (`FocusLayout`), abaixo de 640 px, as ações do fluxo (Descartar e **Enviar para assinatura**, **Enviar correções** ou **Salvar modelo**) saem do cabeçalho para uma barra fixa compacta embaixo, na zona do polegar, com a principal por último e na largura que sobra (desde 20/11/2026, revisão "App dos clientes").

Interruptores de preferência (Comunicações, Notificações) salvam a cada mudança, uma gravação por vez (o toast igual substitui o anterior), sem botão Salvar. Datas dentro de frases com `formatDateTime` ("em 11/11/2026 às 10:17"); a barra " | " só em tabela. Páginas de detalhe do Superadmin usam `SuperadminLayout` com `back` (link de voltar no lugar do título da seção); lista → detalhe na mesma página com `useTabUrl(..., { push: true })`, para o Voltar do navegador voltar à lista.
