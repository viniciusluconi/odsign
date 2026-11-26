# Design system do ODSign

Tokens em `resources/css/tokens.css` / `resources/js/tokens.json`, componentes em `resources/js/Components/ui` (catálogo em
`/dev/ui`, só local) e identidade visual em `docs/identidade-visual` (handoff em `12-handoff-claude-code`). As **regras
do app** (cores, marca, tipografia, ícones, foco, cursor, tooltips, celular e organização das telas) estão no fim deste
arquivo, em "Regras do app"; as tabelas abaixo descrevem os componentes e guardam, nas linhas marcadas [observado], as
medições da análise de referência feita no início do projeto (11/2026), que serviram de ponto de partida.

Até 18/11/2026 este arquivo ficava em `docs/engenharia-reversa/DESIGN-SYSTEM.md`.

## Windows 11

Desde 26/11/2026 (pedido do dono) o aplicativo e o Superadmin usam o design system do **Windows 11**: o Fluent 2 do
WinUI 3, com a organização do Explorador de Arquivos. A assinatura, as páginas públicas (`.ods-auth`), os e-mails, os PDFs
e o iPhone seguem com a identidade do ODSign. Tudo fica em `:root[data-ods-workspace]` (`resources/css/workspace.css`),
que mapeia os papéis do app (`ink-*`, `accent-*`, `surface`...) e as cores da paleta nos recursos de tema do WinUI
(tokens `--win-*` de `resources/css/tokens.css`, claro e escuro); por isso as telas mudam sem mexer nelas.

| Elemento | Aplicação no ODSign |
|---|---|
| Moldura | Como o Explorador: **barra de título** de 40 px na Mica (menu ☰, marca, a aba da página aberta com o ícone da seção e, à direita, aparência, tamanho do texto, configurações, notificações e perfil) e **barra de endereço** de 48 px na camada (Voltar, Avançar, Acima, Atualizar, o caminho e a pesquisa). Sem os botões de minimizar, maximizar e fechar. |
| Caminho | `WorkspaceLayout` recebe `trail` do `AppLayout` (Início › seção do menu › subpágina ou pasta) e do `SuperadminLayout` (Superadmin › seção › Contas ou Usuários › página); o título do `UiPageHeader` entra no fim quando é outro (`resources/js/lib/pageTitle.ts`). Cada trecho leva à página dele; Acima vai ao anterior; Voltar e Avançar são os do navegador (a Navigation API diz se há para onde ir). No celular, ficam Voltar, Acima e os dois últimos trechos, e a lupa troca o caminho pela pesquisa. |
| Navegação | Painel de navegação de 240 px, encostado à esquerda, com a divisória fina; recolhido, 48 px (o ☰ alterna). No topo, a conta (ou o Superadmin) com o ícone em círculo de destaque e o menu da conta. Linhas de 32 px com cantos de 4 px, o ícone de 20 px e o nome; os grupos (Envelopes › Pastas, Configurações, Clientes) abrem como a árvore do Explorador, com a seta de expandir à esquerda. O item aberto tem o fundo sutil e o traço de destaque de 3 × 16 px à esquerda. |
| Conteúdo e barra de status | A área de conteúdo fica na camada (`--win-layer`), com os cartões brancos de borda fina e cantos de 8 px, sem sombra. No pé do app, a barra de status do Explorador (versão, quantos aguardam você, Verificar autenticidade). |
| Cabeçalho da página | Título em Title (28/36, Segoe UI Variable Display, 600) e os comandos da página à direita (`.ods-command-bar`), como no Configurações. |
| Controles | Altura de 32 px (compacto 28, grande 40; 44 no toque), cantos de 4 px. Botão padrão elevado (preenchimento claro, borda com o traço inferior mais escuro), de destaque (cor de destaque do Windows), sutil (sem fundo, realce ao passar) e hiperlink. Campos com o traço inferior forte e, no foco, o traço de destaque de 2 px embaixo (sem halo); rótulo acima em 14 px. Caixa de seleção e opção de 20 px; interruptor de 40 × 20. |
| Menus, janelas e avisos | Menus e listas como o MenuFlyout: acrílico, borda fina, 8 px, sombra de 16 px, itens de 32 px com 4 px; a opção escolhida com o fundo sutil e o traço de destaque. Janelas como o ContentDialog: 8 px, título em Subtitle (20/28), os botões na faixa de baixo na Mica, em larguras iguais, e o fundo escurecido sem desfoque. Dicas como o ToolTip (camada clara, 12 px). Avisos rápidos como as notificações do Windows, no canto inferior direito. |
| Abas | `UiPageTabs` e `UiTabs` como o SelectorBar: texto (e ícone), realce sutil ao passar e o traço de destaque de 16 px embaixo do item escolhido. |
| Listas | Como o modo Detalhes do Explorador: cabeçalho de 32 px em 12 px secundário, com divisórias verticais entre as colunas; linhas de 40 px sem divisória, o azul-claro ao passar e o azul de seleção na linha marcada. Filtros, paginação e lista formam um painel só; a seleção em lote vira a barra de comandos no rodapé. |
| Cores | Claro: Mica `#F3F3F3`, camada `#F9F9F9`, cartões `#FFFFFF`, texto `#1B1B1B`/`#5F5F5F`, destaque `#005FB8`. Escuro: Mica `#202020`, camada `#272727`, cartões `#2B2B2B`, texto branco/`#C5C5C5`, destaque `#60CDFF` com texto preto. Situações do InfoBar: sucesso `#0F7B0F`, atenção `#9D5D00`, crítico `#C42B1C` (no escuro, `#6CCB5F`, `#FCE100`, `#FF99A4`). |
| Tipografia | Rampa do Windows: Caption 12/16, Body 14/20, Body Strong 14/20 600, Subtitle 20/28, Title 28/36. Texto na Segoe UI Variable Text e títulos na Segoe UI Variable Display (do próprio Windows, sem arquivo servido: a licença não permite distribuir a Segoe); fora do Windows, a **Selawik** (SIL OFL, da Microsoft, com as métricas da Segoe UI), servida pelo app. |
| Ícones | **Fluent UI System Icons** (Microsoft, MIT, `@fluentui/svg-icons`), na grade de 20 × 20 e no traço regular, pelo mesmo `@/icons` (o mapa `web` de `scripts/icons/map.json`); as marcas que o Fluent não tem (WhatsApp) seguem no desenho do Bootstrap Icons. |
| Foco | O de dois traços do Windows: 2 px por fora na cor do texto e 1 px por dentro na cor oposta. Nos campos, o traço de destaque de 2 px embaixo. |
| Preferências | Tema claro ou escuro e quatro escalas de texto por navegador, com os botões de alternância do Windows; no celular, dentro do menu. |
| Largura | A moldura ocupa a janela inteira (`.ods-frame` em 100%), com recuo de 16 a 36 px na área de conteúdo; as páginas seguem sem `max-w-*`. |

O catálogo de componentes fica em `/dev/ui` no ambiente local.

Antes de 26/11/2026 (a interface inspirada nas capturas do Efí Empresas, com a paleta e a marca do ODSign): cabeçalho de
70 px com marca, Menu, busca e ferramentas; painel lateral flutuante com o bloco escuro da empresa e a barra Ultramar;
controles de 48 px com raio de 8 px; foco com borda e halo de 3 px; fonte Amazon Ember; Bootstrap Icons.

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

- Desde 25/11/2026 (decisão do dono), app, Superadmin, assinatura e páginas públicas usam a **Amazon Ember** (Dalton Maag para a Amazon), servida pelo próprio app, sem serviço externo: `'Amazon Ember'` no corpo, nos controles e em `font-mono`, e `'Amazon Ember Display'` em `font-display` (h1, h2, títulos de página e números grandes), seguidas de `-apple-system, BlinkMacSystemFont, system-ui, 'Segoe UI', Helvetica, Arial, sans-serif` (`resources/css/fonts.css`, `resources/css/tokens.css`). O corpo usa 400, rótulos e subtítulos 500, títulos e controles 600 (menos os botões do app e do Superadmin, em 400 desde 23/11/2026) e ênfase forte 700; a Amazon Ember tem os quatro e o itálico 400, com algarismos tabulares; a Display tem 400, 500 e 700 (o 600 dos títulos sai na Bold). O guia da Amazon libera as fontes às equipes internas dela e os arquivos pedem autorização da Dalton Maag para modificação: o dono decidiu usá-las mesmo assim e assumiu a licença. Os **e-mails** usam a Amazon Ember servida pelo app (400 a 700, com a Arial de reserva nos clientes que não baixam fontes, como o Gmail) e tudo o que o ODSign gera em PDF (trilha, comprovante, teste do selo e, nas páginas do documento, carimbo, rubricas, selo e texto dos campos) a Amazon Ember incorporada; as fontes do arquivo enviado para assinatura nunca mudam. As imagens geradas (cabeçalhos do WhatsApp) também usam a Amazon Ember, com a Display no título; a Roboto saiu de vez em 25/11/2026. Antes: Inter Tight, Sanchez e Slabo no app e Arial nos e-mails e Arimo nos PDFs (algumas horas de 25/11/2026); SF Pro no app e Roboto nos e-mails e PDFs (23 a 25/11/2026). As cinco fontes manuscritas servem à assinatura digitada. Origem dos arquivos em `resources/fonts/README.md`.
- Métricas verticais fixas (23/11/2026): cada `@font-face` declara a ascendente do arquivo e, como descendente, a ascendente menos a altura das maiúsculas, sem entrelinha extra (Amazon Ember e Amazon Ember Display: `ascent-override: 97.3%`, 973/1000, e `descent-override: 28%`, 973 − 693 = 280). O meio das maiúsculas cai no meio da linha, e texto e ícone ficam centrados juntos em botões, campos, abas e selos em qualquer sistema (sem isso, o Chrome no Windows arredonda as métricas e deixava o texto cerca de 1,5 px acima do centro). Não centralize texto com `padding` ou `translate` desiguais por componente; trocando a fonte, recalcule pelos valores do hhea e do `sCapHeight`.
- Nos PDFs gerados no servidor, o DomPDF (trilha, comprovante, teste do selo) incorpora a Amazon Ember regular, negrito e itálico, e a TCPDF (carimbo, rubricas, selo e texto dos campos, por `App\Services\Pdf\PdfFont`) a Amazon Ember regular e negrito, em subconjunto. No iPhone, por ora, os estilos semânticos do SwiftUI seguem com a fonte do sistema e o Dynamic Type. O site e a central de ajuda ficam fora deste repositório e trocam a fonte por lá. No modelo Word, a família de reserva é Arial.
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
| Button secondary | Superfície do painel com texto e contorno Ultramar |
| Button ghost/tertiary | sem borda, hover ink-050 |
| Button sm | Altura mínima 36 px no painel, rótulo 14/400 |
| Input / Select | Na área autenticada, altura mínima de 48 px ou 36 px no compacto, foco ultramar de 2 px |
| Combobox/autocomplete | input + lista (contactos, pesquisa) |
| Checkbox / Radio / Switch | 16–20 px; switch "Necessário" roxo; nosso interruptor ligado em ultramar e desligado em ink-500 (3:1 com o branco, o mínimo de um controle), com a descrição ligada por aria-describedby; o `UiCheckbox` também marca as linhas de uma tabela (`v-model="selected" :value="id"`, a lista dos marcados) e leva o `aria-label` para a própria caixa (desde 17/11/2026, revisão "App dos clientes") |
| Chip de filtro | bg ink-050, h 32, botão ✕ à direita |
| Tabela | ver layout; linha hover ink-050; seleção com checkbox |
| Badge de estado | ícone 20 px + texto 14 (verde/vermelho/cinza) ou barra de progresso 4 px accent |
| Dropdown/menu | lista 14–16 px, itens 40 px, sombra suave; nosso `UiDropdown` com teclado (Enter ou ↓ abre no primeiro item, ↑ ↓ Home End, Esc e Tab fecham e devolvem o foco), itens marcáveis (`checked`, a marca ✓ em ultramar nos filtros) e o ⋮ de mais ações sempre pelo `UiRowMenu` (`bordered` ao lado dos botões do cabeçalho e `inverse` na barra escura da assinatura, com ícone branco de 24 px em um botão de 40 px) |
| Lista de detalhes | `UiDetail` dentro de um `<dl>`: rótulo em grafite à esquerda, valor à direita (quebra alinhado à direita); `inherit` nas linhas de recibo (o rótulo com a cor da linha: preço em nanquim, desconto em verde); `stacked` na grade de detalhes (`grid gap-x-8 gap-y-4 sm:grid-cols-2`): rótulo de 12 px em grafite em cima e o valor embaixo, nos detalhes e no histórico do envelope, nos dados de cobrança do pagamento, no certificado do selo, no modelo do WhatsApp e no GitHub e na FreeTSA de Integrações (desde 20/11/2026, revisão "Componentes e design system") |
| Indicador | `StatCard` (e `ResourceCard`, com o minigráfico) sobre o `UiMetricCard`: número em `font-display` 600 tabular; `tone` com os nomes do kit (sem tom em nanquim, `accent`, `success`, `warning`, `danger`, `neutral` em grafite para "não conectado", "nada na fila"); no Superadmin, a faixa de indicadores do topo é o `Superadmin/StatGrid` (2 colunas no celular, uma linha no computador, o último cartão ímpar na linha toda no celular; desde 20/11/2026, revisão "Painel Superadmin") |
| Barra de progresso | `UiProgress` (desde 25/11/2026, revisão "Componentes e design system"): trilho em linha (ink-100) e preenchimento na cor do `tone` (accent, success, warning, danger); `size` sm 4 px (situação do envelope), md 6 px (consumo: cartões de uso da conta, resumo da conta do Atendimento, orçamento das jornadas do WhatsApp) e lg 8 px (envio em massa em andamento); `value: null` = sem medida (ilimitado, não incluído), com o trilho mais claro; no consumo valor/limite, a cor do `usageTone` de `lib/tones.ts` (70% aviso, 90% perigo); com `label`, `role="progressbar"` e o valor para o leitor de tela, sem ele decorativa (o número está escrito ao lado). Nunca a barra escrita à mão |
| Contador | `UiCount` (desde 25/11/2026, revisão "Componentes e design system"): pílula de 20 px, 12/600 tabular, milhar com ponto; `tone` accent (o "Aguardando você" do menu do app e as conversas aguardando a equipe do menu do Superadmin, iguais), neutral (contagem das abas de página, na cor da aba) e selo (não lidas do Chat); `max` mostra "99+"; `label` diz em `sr-only` o que o número conta. A bolha sobre um ícone (sino, botão da Ajuda) é outra forma, com o `badgeLabel` |
| Voltar | `UiBackLink` no topo das páginas de detalhe (app e Superadmin): "← Envelopes", 14 px em grafite, seta de 18; nas Configurações, pelo `back` do `SettingsLayout` (o pagamento: "← Plano e cobrança"; desde 20/11/2026, revisão "App dos clientes") |
| Data e hora em tabela | `UiDateCell` (desde 20/11/2026, revisão "App dos clientes"): a data em cima e a hora embaixo em 12 px grafite, num `<time>`, nas colunas Última alteração e Data (Envelopes, Modelos, Envios em massa); "—" sem data |
| Link de texto | `UiButton variant="link"` (14 px 600 ultramar, área de toque de 40 px) para "Ver todos", "Dispensar", "Ver detalhes", "Pagar", "Abrir" nos cabeçalhos de cartão e nas linhas, e para as ações de texto soltas (em Preparar: "Mais opções", "Adicionar papel", "Pedir documentos", "Remover código", "Adicionar instrução", "Ver planos"; "Marcar todas como lidas" no sino; "Cancelar troca" e o link da senha no Perfil; o cupom no pagamento), nunca o `<a class="text-sm text-accent-600 hover:underline">` escrito à mão; o link dentro de uma frase segue `<a>` (desde 25/11/2026, revisão "App dos clientes") |
| Ação de um clique | `useBusyAction()` (`resources/js/composables/useBusyAction.ts`, desde 25/11/2026, revisão "App dos clientes"): o POST que abre outra página ou recarrega (Enviar para assinatura, Assinar, Reenviar, Restaurar, Duplicar, Enviar de novo, Usar e Criar modelo) com `run(chave, url)`; o botão mostra `:loading="busy === chave"` e outro clique é ignorado até a resposta (o clique duplo criava dois rascunhos). Nunca `router.post` solto num `@click` desses |
| Foco do botão que fica indisponível | `UiButton` (desde 25/11/2026, revisão "Celular e acessibilidade"): o botão focado que passa a `loading` ou `disabled` não deixa mais o foco cair no início da página. Com `loading`, o foco volta a ele quando a resposta chega, se nada mais o pegou (uma janela, um campo). Desabilitado por um instante, o foco vai ao controle seguinte e volta ao botão quando ele se libera. Desabilitado de vez ("Marcar todas como lidas", subir no topo), o foco fica no seguinte (`focusNear` de `composables/useDialogFocus.ts`, dentro da janela em que o botão está). Os botões escritos à mão que se desabilitam pelo uso fazem o mesmo: a paginação (`UiPagination`) e o tamanho do texto (`WorkspaceAppearance`) |
| Botão só de ícone | `UiButton variant="ghost" icon size="sm"` (36 px, a `.ods-hit` e o foco do kit) nas linhas densas (subir, descer e excluir documento em Preparar, a ordem dos provedores de SMS, tirar papel, remover destinatário), nunca `<button class="rounded-sm p-2 hover:bg-ink-050">`; destrutivo com `class="text-danger-600"` |
| Valor para copiar | `UiCopyField` (token, segredo, endereço, link): dado técnico em 500 tabular, sem fonte monoespaçada; `compact` só com o ícone; `openable` abre o endereço em outra aba |
| Filtros e lote | `UiFilterBar` (busca → filtros → "Limpar filtros", este pelo `clearable`/`@clear`, nunca escrito à mão) e `UiBulkBar` (faixa da seleção em lote: quantos, as ações e "Limpar seleção") |
| Código de 6 dígitos | `UiCodeInput` (só números, teclado numérico, `one-time-code`, dígitos de 24 px espaçados) com o `UiResendButton` ("Reenviar em N s" em grafite, "Enviando…", "Reenviar código"; desde 20/11/2026 é o `UiButton variant="link"` com 44 px de altura, igual aos links ao lado dele) e o cronômetro `useCountdown`: entrar por SMS, recuperar a senha, confirmar o celular, cadastro, confirmação do Google e os códigos da assinatura (desde 17/11/2026, revisão "Assinatura e acesso"); a caixa que diz para onde o código foi é o `UiAlert` `accent` com o `icon` do canal; o botão que confirma fica desabilitado até os 6 dígitos, dentro do `UiTooltip` com `codeHint` de `lib/validation.ts` ("Digite os 6 dígitos do código.", desde 20/11/2026); desde 25/11/2026 o botão, a dica e a linha do reenviar (com o link ao lado no slot `aside`: "Entrar com a senha", "Usar outro número", "Alterar celular") são um componente só, o `UiCodeSubmit`, nunca montados à mão; o código na hora de assinar fica na janela, com o botão no rodapé |
| Controle segmentado | `UiSegmented` (poucas opções lado a lado, `md` na largura toda ou `sm` compacto): radiogroup com setas, Home e End, só a escolhida no Tab; `hint` na opção para a vantagem em verde (Anual "−20%" em Plano e cobrança e no pagamento) |
| Modal | raio 12 (assinatura raio 4), título 20–24 px, rodapé com ações à direita; tela cheia para Histórico; nosso `UiModal` leva o foco para dentro ao abrir, gira o Tab dentro dele e devolve o foco a quem abriu (`useDialogFocus`) |
| Drawer | (próprio, para Superadmin) 480 px à direita; o mesmo foco do modal, e o Esc fecha sem precisar clicar dentro |
| Tooltip | fundo branco borda cinza (ex.: "Obrigatório - Assinar aqui"); nosso: fundo nanquim e texto branco (`v-tooltip`, `UiTooltip`), fecha no Esc com o foco em qualquer lugar, não repete como descrição o nome do controle; o `UiTooltip` (botão desabilitado, ⓘ do `UiInfoTip`) deixa o texto em `sr-only` ligado ao controle por aria-describedby, para o leitor de tela ler o motivo; a `v-tooltip` aberta pelo foco liga a descrição ao controle focado, mesmo quando a diretiva está num invólucro (os campos sobre o PDF da assinatura: "Obrigatório", "Opcional" ou a instrução de quem enviou; desde 25/11/2026) |
| Toast | canto inferior esquerdo, "Sucesso: …"; nosso: + botão **Desfazer**, uma região viva só (`aria-live="polite"`, sem `role` em cada aviso), "Erro:" em `sr-only` no de erro e o tempo parado enquanto o mouse ou o foco estão no aviso (`hold`/`release` de `lib/toast.ts`) |
| Pular para o conteúdo | `UiSkipLink` (classe `.ods-skip` do `app.css`): primeiro item do Tab no `AppLayout` e no `SuperadminLayout`, escondido até o foco, leva ao `<main id="conteudo" tabindex="-1">` (sem o halo, que é só dos controles) |
| Movimento | Com `prefers-reduced-motion`, `app.css` torna as transições e animações instantâneas e reduz a velocidade do spinner. Para levar um destino à vista, `scrollToElement` em `resources/js/lib/scroll.ts` consulta a preferência a cada chamada e usa rolagem suave apenas quando o navegador permite movimento. |
| Alert/Banner | faixa roxo-claro com ícone e CTA ("Rever sugestões") |
| Tabs | sublinhado 2–3 px (ex.: Destinatários/Detalhes; abas maiúsculas no modal de adoção); nosso `UiTabs` e o `UiPageTabs` com `label` obrigatório, o nome do grupo para o leitor de tela ("Seções do envelope", "Seções da conta"; desde 25/11/2026) |
| Empty state | ícone + título 20 px + frase |
| Loader | progressbar / spinner roxo 48 px |
| Stepper | trilho "Configurar envelope > Adicionar campos"; assistente Adicionar utilizador |
| Editor | toolbar, campo posicionável (borda 1 px cor do destinatário, alças nos cantos), barra flutuante, zoom, miniaturas |

## Ícones

Na web (app, Superadmin e as páginas do navegador), desde 26/11/2026, os **Fluent UI System Icons** (Microsoft, MIT, `@fluentui/svg-icons` fixado no lockfile), na grade de 20 × 20 e no traço regular: o mapa `web` de `scripts/icons/map.json` dá o nome Fluent de cada função, e `scripts/icons/catalog.mjs` gera `resources/js/icons/index.ts` (o que não está no mapa `web`, como o WhatsApp, sai do Bootstrap na grade de 16 × 16). Bootstrap Icons 1.13.2 (MIT) segue nos e-mails, no iPhone e nos PDFs. O catálogo em `scripts/icons/map.json` associa cada função ao desenho do pacote. O componente Vue de `@/icons` usa a grade original de cada pacote, conserva os espaços internos e herda a cor do texto. Um ícone com rótulo acessível é anunciado como imagem. Os que acompanham um texto são decorativos.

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
- situação: `success/danger/warning/info-600`; na situação do envelope (`UiStatus`), o rótulo do `UiBadge`
  (fundo -100, texto de 12 px -600) com o ícone de 16 px na mesma cor: concluído `success`, recusado
  `danger`, expirado `warning`, anulado e rascunho `neutral`, a corrigir e em curso sem progresso `accent`; em curso com
  progresso, barra ultramar e "Aguardando Fulano" embaixo;
- destaque da marca (marcadores de vantagens, ilustração de cartão, ícone em círculo névoa): `accent-600`, com moderação (10% de ultramar);
- fundo escuro (barra da assinatura, câmera): `white/80`, ativo em `accent-300` (luz). O menu lateral do Superadmin é o mesmo menu claro do app: ícones e contadores seguem as regras de fundo claro (desde 25/11/2026, o contador do Atendimento deixou o Luz da época do menu escuro).

Alinhamento: ao lado da primeira linha de texto em `items-start`, o ícone desce (altura da linha − ícone) ÷ 2: texto de 14 px (linha de 20) → 16 com `mt-0.5`, 18 com `mt-px`, 20 sem margem; texto de 16 px (linha de 24) → 20 com `mt-0.5`, 24 sem margem; texto de 12 px (linha de 16) → 16 sem margem. Em `items-center`, sem margem.

Área de toque: botão só de ícone com 40 px (ícone 24 + `p-2`) ou 32 px (ícone 20 + `p-1.5`); dentro de campo ou linha densa, 26 px (ícone 18 + `p-1`). O fechar dos cabeçalhos usa `-m-2 p-2`: ganha área sem aumentar o cabeçalho. Todo controle menor que 40 px leva a `.ods-hit` (`app.css`, desde 17/11/2026, revisão "Celular e acessibilidade"): uma área invisível de no mínimo 40 × 40 centrada nele, sem mudar o desenho. Já vem no `UiButton` sm e no `link`, no `UiSelect` sm, nas pílulas (`UiPills`, `UiFilterMenu pill`), no `UiChip` (o ✕ com 40 de largura), na paginação, no `UiSwitch`, no `UiCheckbox` sem texto (tabelas), no `UiSegmented` (sm e md), no `UiSortHeader`, no `UiBackLink`, no "Limpar seleção" do `UiBulkBar` (32 px de altura no celular), no abrir do `UiCopyField`, no fechar e no "Desfazer" do toast, no remover dos recentes da busca e no ⓘ (`UiInfoTip`); o elemento só precisa estar posicionado (a classe põe `relative`, e um `absolute` da tela vale por cima). Controles vizinhos com área ampliada ficam a 8 px um do outro (`gap-2`), para as áreas não se sobreporem. Onde os vizinhos ficam colados no computador (lida e arquivar do aviso, mês e ano do calendário), o controle passa a 40 px só na tela de toque (`[@media(hover:none)]:h-10` ou `pointer: coarse` no `workspace.css`), sem mudar o desenho com o mouse (desde 20/11/2026). Opção de lista que se escolhe com o mouse usa `@mousedown.prevent` (o campo não perde o foco) e escolhe no `@click`, que também chega pelo leitor de tela e pelo toque.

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

Simplicidade (decisão de 15/11/2026; organização revista em 17/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas. Menu lateral curto (Início, Envelopes com as pastas e o contador de **Aguardando você**, Modelos, Contatos, Relatórios e Configurações, com as páginas de cada um antes das da empresa, sem títulos de bloco; contadores da prop compartilhada `envelopeCounts`); as situações dos envelopes (Todos · Aguardando você · Rascunhos · Em curso · Concluídos · Expiram em breve · Lixeira) e as visões de Modelos são abas no topo da página (`UiPageTabs`); com texto na busca, a lista procura em qualquer data; a situação mostra "1 de 3" e "Falta Ana e mais 1" (`Presenter::waiting`, só nas telas do app); na página do envelope, quem falta, **Lembrar** (`EnvelopeService::remind`, só a pessoa) e **Copiar link de assinatura**; o Início tem **Primeiros passos** (some ao concluir ou em Dispensar, `users.onboarding_dismissed_at`) e, para o administrador, a linha do plano só quando importa. Glossário: Excluir/Lixeira (nunca Eliminar), Situação (nunca Estado), Duplicar, Código (das formas de autenticação; o token de API segue token), Comprovante. Na assinatura, o termo de uso é aceito ao selecionar Assinar (ou ao enviar os documentos pedidos), com a frase e o link do termo ao lado do botão: sem a janela "Antes de começar" (o servidor segue exigindo `consent_at` antes de CPF, câmera, documentos pedidos e conclusão). Em Preparar, os documentos ficam numa lista (nome inteiro, ordem e lixeira; a área de envio vira uma faixa depois do primeiro) e o cartão do destinatário mostra só nome, forma de envio, **Papel** (o antigo Tipo entrou nele: "Só recebe uma cópia" e "Só visualiza"; "presencial" só pela API) e forma de autenticação, numa grade de duas colunas alinhadas (no celular, uma coluna, com o e-mail ou celular embaixo da forma de envio); CPF, rubrica, documentos pedidos, código de acesso, mensagem privada e **Adicionar aos contatos** ficam em **Mais opções**, com o resumo do que está ligado; a cota de WhatsApp e SMS só aparece quando alguém usa o canal; lembretes e expiração são uma linha com o resumo ao lado da Categoria (**Alterar** abre a janela; os lembretes vêm ligados por padrão nos envelopes novos, `reminders.enabled` da conta; a Categoria é filtro da lista e coluna do CSV). Na correção, quem já assinou aparece resumido, e o envelope **A corrigir** tem a pílula própria (sem "Aguardando") e **Continuar correção** no topo da página (na lista, **Corrigir**). Na assinatura, um aviso no topo e uma frase na barra dizem tudo o que vem depois de Assinar (no celular, a barra é compacta e o botão fica só nela); os passos (documentos, CPF) abrem só quando faltam e seguem sozinhos para a confirmação final, que leva a rubrica junto.

## Cores

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

No aplicativo e no Superadmin, desde 26/11/2026, as cores são as do Windows 11 (tokens `--win-*`, claro e escuro, em `resources/css/tokens.css`, mapeados nos papéis por `resources/css/workspace.css`; veja "Windows 11" acima). Na assinatura, nas páginas públicas, nos e-mails e nos PDFs:

Cores: só a paleta oficial (branco, nanquim, ultramar, luz, névoa, grafite, selo + linha `#E4E3E4` + as de apoio do handoff `linha-tabela` #F0EEF4 e `rascunho` #F0EFF0; na trilha em PDF e nos e-mails, hex da paleta e das cores de apoio; exceção: as cores de feedback `success/danger/warning/info-*` mantêm os tons antigos para alertas, banners, toasts, badges e status; e o "G" do `GoogleIcon`, nas cores do Google, que a regra de marca do botão Continuar com o Google exige) em `resources/css/tokens.css`/`tokens.json`; a paleta padrão do Tailwind foi removida (`--color-*: initial`). Não use hex soltos nem `bg-[#...]`: use os tokens (`ink-*`, `accent-*`, `success-*`...) ou tintas da paleta. Links usam `accent-600` (ultramar), não `info-600`.

## E-mails

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

E-mails: um único layout (template v1.1, `docs/identidade-visual/08-email`, Museo Sans em tudo, sem fonte monoespaçada) em `resources/views/mail/envelope.blade.php` + versão texto, montado por `App\Mail\EnvelopeNotification` (modelo = `icon`, `heading`, `lead`, botão, `fromName`, `messages`, `details`, `note`); imagens PNG 2x em `public/email/` (logo, símbolo e 6 ícones, estes gerados por `scripts/icons/mail.mjs`). Novos e-mails passam por `Notifier` (ou `Notifier::plain(..., options)`), nunca outro layout. Tabelas e estilos inline com hex da paleta (exceção à regra de tokens, e-mail não lê CSS do app).

## Marca

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Marca (identidade visual v2, `docs/identidade-visual`, handoff em `12-handoff-claude-code`): o nome se escreve sempre **ODSign** (O e D maiúsculos; nunca "OdSign"), e os textos do site e da ajuda passam por `SiteKit::brand`, que troca pelo nome de Configurações gerais; logotipos oficiais em `public/brand` (nunca redesenhar com a fonte): `AppLogo` usa a horizontal em cor nos fundos claros, a negativa nos escuros, só o símbolo onde `name=""`, a horizontal em cor no menu lateral aberto das duas áreas e a horizontal oficial com selo no Superadmin. O site usa `<x-site.logo>`. Favicon SVG, ícones instaláveis e manifesto ficam em `public/`, com o Ultramar na cor do tema. Logotipo/favicon enviados em Superadmin › Configurações gerais substituem os oficiais (hoje não há nenhum). Componentes: botões e campos com raio 11, rótulo do botão em 14 px, 600, sem caixa-alta nem espaçamento extra entre letras; situação em pílula (Concluído em `selo`, Rascunho/Anulado em `rascunho`, em curso em névoa); cartões com raio 16 e título 18 px 600; tabelas com linhas de no mínimo 56 px e divisória `linha-tabela`; canto reto (`rounded-canto-sm`/`rounded-canto`/`rounded-canto-lg`) em alertas, marcadores numerados e caixas de destaque, só no app: nos e-mails e na trilha em PDF (decisão de 17/11/2026, apesar do canto reto nos modelos de `docs/identidade-visual`), todo objeto arredondado tem o mesmo raio nos quatro cantos (e-mail: destaque e cartão 16, botão e caixa de mensagem 10, ícones 12 em `scripts/icons/mail.mjs`, com `?v=` do conteúdo no endereço por `EnvelopeNotification::image`; trilha: caixas e cartões 8, ponto da situação redondo), e o selo segue só com as linhas de cima e da esquerda.

## Avatares

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Avatares: pessoas usam `UiAvatar` (foto de perfil `avatar_url` ou iniciais); contas usam `UiIconAvatar` com `Building2` e planos com `Package`. Sempre `:color-index` = id da entidade e tamanho `md` em todas as listas (`sm` só fora de listas: menu do cabeçalho, chip).

## Tipografia

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

No aplicativo e no Superadmin (desde 26/11/2026), `font-sans` e `font-mono` usam a pilha da Segoe UI Variable Text e `font-display` a da Segoe UI Variable Display, com a Selawik servida pelo app fora do Windows (`--win-font-text` e `--win-font-display`), na rampa do Windows (seção "Windows 11"). Na assinatura e nas páginas públicas, a escala da seção **Tipografia**, com a pilha iniciada pela Amazon Ember e a Amazon Ember Display. Códigos, IDs e valores numéricos usam `tabular-nums`.

## Ícones (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Na web (`@/icons`), os Fluent UI System Icons de 20 × 20 desde 26/11/2026 (mapa `web` de `scripts/icons/map.json`); nos e-mails, no iPhone e nos PDFs, o Bootstrap Icons (mapa `app`). Consulte a seção Ícones para os tamanhos dos controles e os comandos de geração.

## Foco, cursor e tooltips

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

No app e no Superadmin (Windows 11, desde 26/11/2026), o foco por teclado é o de dois traços do Windows (2 px por fora na cor do texto, 1 px por dentro na cor oposta) e o campo focado ou aberto ganha o traço de destaque de 2 px embaixo, sem halo. Nas páginas públicas (entrar, recuperar a senha, cadastro, verificar documento e as demais em `.ods-auth`, desde 23/11/2026), o campo focado ou aberto tem borda de 1 px no tom de foco, halo de 3 px encostado à borda e rótulo realçado; botões e links ganham o mesmo halo no foco por teclado. O modo de cores forçadas usa o destaque do sistema. Os seletores alinham a lista às bordas do campo. A seleção múltipla mantém as opções abertas e indica a seleção parcial em **Marcar todos**. O período dos envelopes aceita datas digitadas e calendário por teclado. As regras ficam em `resources/css/workspace.css` e o foco das demais superfícies vem de `resources/css/app.css`.

Cursor: mãozinha em tudo que é clicável e "não permitido" quando desabilitado, definido uma vez em `resources/css/app.css`; não adicione `cursor-pointer` nos componentes.

Tooltips: visual único em `resources/js/lib/tooltip.ts` (fundo nanquim e texto branco; no app e no Superadmin, o ToolTip do Windows 11: camada clara, borda fina, 4 px e texto de 12 px, pela classe `ods-tooltip`). Use a diretiva `v-tooltip` (`.truncated` para texto cortado, `.bottom` para abrir abaixo, `.right` à direita, como no menu lateral recolhido) ou `<UiTooltip>` em botões desabilitados; não use o atributo `title` como dica.

## Celular e layout responsivo

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Abaixo de 1024 px o menu ocupa a largura da janela sob o cabeçalho. A navegação fecha com Escape, ao mudar de página ou ao abrir outro painel. O foco retorna ao botão Menu. A busca abre pelo ícone no cabeçalho. No desktop, a preferência de menu recolhido é compartilhada pelas duas áreas e a lateral passa a 48 px (Windows 11). Os rótulos completos continuam disponíveis pelo teclado e pelo leitor de tela.

Em 390 px as colunas do início se empilham. Abas rolam dentro da própria faixa, com a aba ativa à vista. Tabelas ocultam as colunas secundárias e repetem as informações essenciais sob o nome. A rolagem de tabelas largas fica no contêiner. O rodapé de `UiModal`, `UiDrawer` e `UiCard` empilha os botões no celular, com a ação principal acima de Cancelar. A página de detalhe do envelope mantém as ações de envio e assinatura junto do documento. Em Preparar (`FocusLayout`), abaixo de 640 px, as ações do fluxo (Descartar e **Enviar para assinatura**, **Enviar correções** ou **Salvar modelo**) saem do cabeçalho para uma barra fixa compacta embaixo, na zona do polegar, com a principal por último e na largura que sobra (desde 20/11/2026, revisão "App dos clientes").

Interruptores de preferência (Comunicações, Notificações) salvam a cada mudança, uma gravação por vez (o toast igual substitui o anterior), sem botão Salvar. Datas dentro de frases com `formatDateTime` ("em 11/11/2026 às 10:17"); a barra " | " só em tabela. Páginas de detalhe do Superadmin usam `SuperadminLayout` com `back` (link de voltar no lugar do título da seção); lista → detalhe na mesma página com `useTabUrl(..., { push: true })`, para o Voltar do navegador voltar à lista.
