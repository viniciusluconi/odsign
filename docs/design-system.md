# Design system do ODSign

Tokens em `resources/css/tokens.css` / `resources/js/tokens.json`, componentes em `resources/js/Components/ui` (catálogo em
`/dev/ui`, só local) e identidade visual em `docs/identidade-visual` (handoff em `12-handoff-claude-code`). As **regras
do app** (cores, marca, tipografia, ícones, foco, cursor, tooltips, celular e organização das telas) estão no fim deste
arquivo, em "Regras do app"; as tabelas abaixo descrevem os componentes e guardam, nas linhas marcadas [observado], as
medições da análise de referência feita no início do projeto (11/2026), que serviram de ponto de partida.

Até 18/11/2026 este arquivo ficava em `docs/engenharia-reversa/DESIGN-SYSTEM.md`.

## Interface compartilhada do aplicativo e do Superadmin

As telas públicas do Efí mostram atalhos próximos da tarefa principal, cartões com ícone e rótulo e listas com filtros. No ODSign, os atalhos da visão geral abrem Envelopes já filtrados. O painel do Superadmin usa o mesmo cartão para recursos da plataforma, com gráficos e unidades próprios. Referências visuais consultadas em 18/11/2026. [Tela inicial do Efí Bank](https://sejaefi.com.br/blog/novidades-na-tela-inicial-do-app-efi-bank) · [Telas do aplicativo](https://apps.apple.com/br/app/ef%C3%AD-bank-conta-pj-digital/id1443363326) · [Filtros do extrato](https://sejaefi.com.br/central-de-ajuda/aplicativo/como-encontrar-seus-extratos-pelos-filtros).

| Papel | Aplicação |
|---|---|
| Superfícies | Fundo de trabalho derivado de Névoa com Branco. Painéis brancos, borda suave e raio de 16 px. A navegação usa o mesmo fundo claro nas duas áreas e identifica a área administrativa pela marca. |
| Texto | Commissioner. Títulos de página de 24 a 32 px, títulos de seção de 18 px, corpo de 16 px, controles e linhas de tabela de 14 px, legendas de 12 px. Valores usam algarismos tabulares. |
| Ações | `UiButton` usa texto de 14 px/600 em todos os tamanhos. Primária e CTA em Ultramar, secundária branca com contorno e destrutiva com cor semântica. Alturas mínimas de 34, 42 e 48 px. Botões e campos com entrada por toque têm no mínimo 44 px, exceto links de texto. |
| Campos e menus | `UiInput`, `UiSelect` e `UiSearchInput` usam a escala dos controles. Busca global em cápsula, situação ativa com fundo Névoa e texto escuro, halo de foco Ultramar de 2 px, deslocamento de 2 px. Campos de texto em telas de toque usam 16 px para digitação. |
| Painéis | `UiCard` organiza conteúdo e ações. `UiDataTable` compartilha moldura, cabeçalho e paginação. `UiMetricCard` é a base de `StatCard` e `ResourceCard`, inclusive para atalhos numéricos e indicadores com histórico. |
| Movimento | Mudanças de cor em 140 ms, realce e sombra discretos em superfícies clicáveis. A preferência por movimento reduzido continua centralizada em `app.css`. |

Novos componentes usam tokens de `resources/css/tokens.css` e classes de `resources/css/components.css`. Os exemplos interativos ficam em `/dev/ui` no ambiente local.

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

- **Tudo** (desde 18/11/2026, pedido do dono): **Commissioner** (SIL OFL, Google Fonts pelo Fontsource, pesos 100 a 900) e nenhuma outra família no app, no Superadmin, nas páginas de assinatura, no site, na central de ajuda, nos e-mails, nos PDFs gerados (trilha, comprovante, selos e campos da TCPDF, PDFs de exemplo), nas imagens geradas, no modelo .docx e no app do iPhone; pilha `'Commissioner', sans-serif`, e `font-mono` também é ela (códigos e chaves com algarismos tabulares). Pesos: 400 no texto, 500 em subtítulos, rótulos e legendas, 600 em display, títulos e botões, 700 em ênfases fortes. Web pelo `resources/css/fonts.css` (a variável, todos os pesos num arquivo); PDFs e iPhone pelos TTF estáticos; TCPDF `commissioner400`/`500`/`600` (`resources/fonts/README.md`). Só as cinco manuscritas da assinatura digitada ficam à parte.
- **Antes, em 18/11/2026**: TASA Orbiter na interface e DM Sans no resto (à tarde) e DM Sans em tudo.
- **Antes**: Museo Sans (18/11/2026, de manhã) e Mona Sans em tudo (17 e 18/11/2026), Outfit nos títulos e Inter no texto (app, site e central de ajuda, de 13 a 17/11/2026) e Museo Sans (e-mails e trilha em PDF de 12 a 17/11/2026; o site e a central até 13/11/2026; antes ainda Nunito Sans e Inter).

| Uso (app) | Tamanho/peso/linha |
|---|---|
| Título de página (h1) | 32 / 600 / 40 (24 / 600 / 32 no celular) |
| Título de seção, janela, gaveta e cartão | 16 a 24 / 600 |
| Subtítulo (h3) | 16 a 18 / 500 |
| Número grande (`font-display`) | 20 a 30 / 600 |
| Corpo, título da linha da tabela | 16 / 400 / 24 |
| Botão do aplicativo e do Superadmin | 14 / 600 em todos os tamanhos |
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
| **Button** primary | Ultramar, texto branco, altura mínima 42 px, raio 11 px e rótulo 14/600 |
| Button accent (CTA) | bg accent-600 (Enviar, Seguinte, Concluir) |
| Button secondary | Superfície branca, borda de controle e texto nanquim |
| Button ghost/tertiary | sem borda, hover ink-050 |
| Button sm | Altura mínima 34 px, rótulo 14/600 |
| Input / Select | Altura mínima 42 px, compacto 34 px, foco ultramar de 2 px |
| Combobox/autocomplete | input + lista (contactos, pesquisa) |
| Checkbox / Radio / Switch | 16–20 px; switch "Necessário" roxo; nosso interruptor ligado em ultramar e desligado em ink-500 (3:1 com o branco, o mínimo de um controle), com a descrição ligada por aria-describedby; o `UiCheckbox` também marca as linhas de uma tabela (`v-model="selected" :value="id"`, a lista dos marcados) e leva o `aria-label` para a própria caixa (desde 17/11/2026, revisão "App dos clientes") |
| Chip de filtro | bg ink-050, h 32, botão ✕ à direita |
| Tabela | ver layout; linha hover ink-050; seleção com checkbox |
| Badge de estado | ícone 20 px + texto 14 (verde/vermelho/cinza) ou barra de progresso 4 px accent |
| Dropdown/menu | lista 14–16 px, itens 40 px, sombra suave; nosso `UiDropdown` com teclado (Enter ou ↓ abre no primeiro item, ↑ ↓ Home End, Esc e Tab fecham e devolvem o foco), itens marcáveis (`checked`, a marca ✓ em ultramar nos filtros) e o ⋮ de mais ações sempre pelo `UiRowMenu` (`bordered` ao lado dos botões do cabeçalho) |
| Lista de detalhes | `UiDetail` dentro de um `<dl>`: rótulo em grafite à esquerda, valor à direita (quebra alinhado à direita); `inherit` nas linhas de recibo (o rótulo com a cor da linha: preço em nanquim, desconto em verde) |
| Voltar | `UiBackLink` no topo das páginas de detalhe (app e Superadmin): "← Envelopes", 14 px em grafite, seta de 18 |
| Valor para copiar | `UiCopyField` (token, segredo, endereço, link): dado técnico em 500 tabular, sem fonte monoespaçada; `compact` só com o ícone; `openable` abre o endereço em outra aba |
| Filtros e lote | `UiFilterBar` (busca → filtros → "Limpar filtros", este pelo `clearable`/`@clear`, nunca escrito à mão) e `UiBulkBar` (faixa da seleção em lote: quantos, as ações e "Limpar seleção") |
| Código de 6 dígitos | `UiCodeInput` (só números, teclado numérico, `one-time-code`, dígitos de 24 px espaçados) com o `UiResendButton` ("Reenviar em N s", "Enviando…", "Reenviar código"; link de 44 px de altura) e o cronômetro `useCountdown`: entrar por SMS, recuperar a senha, confirmar o celular, cadastro, confirmação do Google e os códigos da assinatura (desde 17/11/2026, revisão "Assinatura e acesso"); a caixa que diz para onde o código foi é o `UiAlert` `accent` com o `icon` do canal |
| Controle segmentado | `UiSegmented` (poucas opções lado a lado, `md` na largura toda ou `sm` compacto): radiogroup com setas, Home e End, só a escolhida no Tab; `hint` na opção para a vantagem em verde (Anual "−20%" em Plano e cobrança e no pagamento) |
| Modal | raio 12 (assinatura raio 4), título 20–24 px, rodapé com ações à direita; tela cheia para Histórico; nosso `UiModal` leva o foco para dentro ao abrir, gira o Tab dentro dele e devolve o foco a quem abriu (`useDialogFocus`) |
| Drawer | (próprio, para Superadmin) 480 px à direita; o mesmo foco do modal, e o Esc fecha sem precisar clicar dentro |
| Tooltip | fundo branco borda cinza (ex.: "Obrigatório - Assinar aqui"); nosso: fundo nanquim e texto branco (`v-tooltip`, `UiTooltip`), fecha no Esc com o foco em qualquer lugar, não repete como descrição o nome do controle; o `UiTooltip` (botão desabilitado, ⓘ do `UiInfoTip`) deixa o texto em `sr-only` ligado ao controle por aria-describedby, para o leitor de tela ler o motivo |
| Toast | canto inferior esquerdo, "Sucesso: …"; nosso: + botão **Desfazer**, uma região viva só (`aria-live="polite"`, sem `role` em cada aviso), "Erro:" em `sr-only` no de erro e o tempo parado enquanto o mouse ou o foco estão no aviso (`hold`/`release` de `lib/toast.ts`) |
| Pular para o conteúdo | `UiSkipLink` (classe `.ods-skip` do `app.css`): primeiro item do Tab no `AppLayout` e no `SuperadminLayout`, escondido até o foco, leva ao `<main id="conteudo" tabindex="-1">` (sem o halo, que é só dos controles) |
| Movimento | com `prefers-reduced-motion`, transições e animações instantâneas no app todo (`app.css`); o spinner segue girando, mais devagar |
| Alert/Banner | faixa roxo-claro com ícone e CTA ("Rever sugestões") |
| Tabs | sublinhado 2–3 px (ex.: Destinatários/Detalhes; abas maiúsculas no modal de adoção) |
| Empty state | ícone + título 20 px + frase |
| Loader | progressbar / spinner roxo 48 px |
| Stepper | trilho "Configurar envelope > Adicionar campos"; assistente Adicionar utilizador |
| Editor | toolbar, campo posicionável (borda 1 px cor do destinatário, alças nos cantos), barra flutuante, zoom, miniaturas |

## Ícones
Referência: fonte `olive-icons` + SVG 20/24 px, preenchidos. Substituição: **Hugeicons Stroke Rounded** (desde 18/11/2026: o estilo gratuito do pacote `@hugeicons/core-free-icons`, licença MIT; antes Material Symbols Rounded 500, Outlined 400 e, antes ainda, Lucide), gerados por `scripts/icons/build.mjs` a partir de `scripts/icons/map.json` — documentado como diferença visual aceita. Uma família só no app, no Superadmin, nas páginas de assinatura, nos e-mails e no app do iPhone (este desde 18/11/2026, com os mesmos nomes e o mesmo traço; veja "App do iPhone" no fim desta seção).

Por que Hugeicons, e como ele entra:
- Traço com pontas e cantos redondos, que acompanha o símbolo da marca e a Commissioner, numa grade de 24; o pacote 4.4 traz mais de 6 mil desenhos gratuitos. O mapa escolhe, para cada nome do app, o desenho mais próximo do antigo em significado; as escolhas que não são óbvias ficam em `$notas` no mapa.
- Traço óptico (`ICON_STROKE` em `resources/js/icons/icon.ts`): o desenho original tem 1,5 na grade de 24, o que dá 1 px num ícone de 16 e 1,25 px num de 20, mais fino que os rótulos ao lado (Commissioner de 12 a 16 px). A escala usa 1,25 px em 16, 1,35 em 18, 1,5 em 20, 1,6 em 24, 1,75 em 28, 2 em 32, 2,25 em 40 e 2,5 em 48: até 20 px o traço acompanha o dos rótulos; daí para cima cresce menos que o ícone, para as ilustrações e as confirmações não pesarem.
- O gerador guarda o desenho com duas casas na grade de 24 (no máximo 0,005 unidade, 0,01 px num ícone de 48 px) e só os atributos que fogem do padrão; o JS dos 138 ícones ficou menor que o dos Material Symbols.
- Tamanho (avaliado em 18/11/2026, com capturas do app no computador e no celular): no mesmo tamanho nominal, o Hugeicons já ocupa mais da caixa que o Material (o maior lado do desenho é uns 5% maior na mediana, e a área do contorno, de 11% a 17% maior). Um passo acima (16 → 18, 20 → 22, 24 → 26) deixou os ícones grandes ao lado do texto, aumentou as pílulas de situação (a linha de rótulos do catálogo quebrou), os botões e as linhas do menu lateral (que precisa caber sem rolar a 694 px) e cortou antes os nomes de arquivo. A escala ficou a mesma.

Escala (`IconSize` em `resources/js/icons/icon.ts`; o vue-tsc recusa outro valor):

| px | Onde |
|---|---|
| 16 | junto de texto de 12–13 px (badges, metadados, notas, cabeçalho de tabela); indicador no fim de texto de 14 px (link externo, chevron de filtro e de menu compacto); marcador de lista em texto de 14 px |
| 18 | controle com texto de 14 px: botão sm, abas (`PageTabs`), opções de select, links "Voltar", situação em tabela (`UiStatus`); ícone sozinho em botão compacto de 26 px (copiar dentro de campo) |
| 20 | padrão: botão md/lg (antes ou depois do rótulo), menu lateral, campos (lupa, chevron do select), alertas e toasts, item de lista com duas linhas, ícone sozinho em botão de 32 px (`UiButton icon size="sm"`, paginação) |
| 24 | ícone sozinho em botão de 40 px (menu, busca, fechar modal e gaveta, ⋮), seção recolhível, `StatCard`, resultado da verificação |
| 28 | dentro de círculo de 56 px (`UiEmptyState`, cabeçalho de página do Superadmin) |
| 32 / 40 | ilustração no topo de cartão (código de acesso, documento pessoal, documento sem miniatura) |
| 48 | confirmação ou situação final (pagamento aprovado, assinatura concluída, documento reconhecido) |

Ícone em círculo = metade do diâmetro (h-8 → 16, h-9/h-10 → 20, h-12 → 24, h-14 → 28). No app e no Superadmin, o
círculo é sempre o `UiIconAvatar` (desde 17/11/2026, revisão de interface "Componentes e design system"): entidade com
`:color-index` (conta, plano, token) ou destaque e situação com `tone` (accent = névoa com o ícone em ultramar; neutral,
success, danger, warning e info = fundo -100 com o ícone -600, de `TONE_SOFT` em `resources/js/lib/tones.ts`), nos
tamanhos md 40/20 (listas) e lg 56/28 (cabeçalho de página e de detalhe, também os que tinham 48/24), nunca escrito à
mão. Os mapas situação → cor do ícone e da bolinha também saem de `lib/tones.ts` (`TONE_TEXT`, `TONE_DOT`; neutro em
ink-500).

Preenchimento: nenhum (pedido do dono, 18/11/2026). Todos os ícones ficam em contorno, como o Stroke Rounded foi desenhado, inclusive o destino ativo do menu lateral, que se destaca pelo fundo e pela cor (no app, névoa com o ícone em ultramar; no Superadmin, a cor luz do item ativo), e os ícones de situação, que levam a cor de feedback (`CircleCheck`, `CircleAlert`, `CircleX`, `TriangleAlert`, `Info`, `CircleMinus`, `Clock`, `Ban`, `ShieldCheck`/`ShieldX`, `BadgeCheck`, `FilePen` no `UiStatus`; a nota em estrelas, `Star`, em `warning-600`). Etapa pendente: `CircleDashed`, o círculo tracejado, em `ink-500`. A versão cheia recortada do próprio desenho (prop `filled`, "fill" no mapa) existiu na tarde de 18/11/2026 e saiu no mesmo dia, no app web e no iPhone.

Cor:
- herdada do texto (`currentColor`): botão, link e menu não declaram cor no ícone;
- apoio ao lado de texto secundário: `ink-700`; situação neutra ou desligada: `ink-500` (3,3:1 sobre branco); nunca `ink-300` em ícone que informa algo (1,7:1);
- situação: `success/danger/warning/info-600`; na situação do envelope (`UiStatus`), o rótulo do `UiBadge`
  (fundo -100, texto de 12 px -600) com o ícone de 16 px na mesma cor: concluído `success`, recusado
  `danger`, expirado `warning`, anulado e rascunho `neutral`, a corrigir e em curso sem progresso `accent`; em curso com
  progresso, barra ultramar e "Aguardando Fulano" embaixo;
- destaque da marca (marcadores de vantagens, ilustração de cartão, ícone em círculo névoa): `accent-600`, com moderação (10% de ultramar);
- fundo escuro (menu do Superadmin, câmera): `white/80`, ativo em `accent-300` (luz).

Alinhamento: ao lado da primeira linha de texto em `items-start`, o ícone desce (altura da linha − ícone) ÷ 2: texto de 14 px (linha de 20) → 16 com `mt-0.5`, 18 com `mt-px`, 20 sem margem; texto de 16 px (linha de 24) → 20 com `mt-0.5`, 24 sem margem; texto de 12 px (linha de 16) → 16 sem margem. Em `items-center`, sem margem.

Área de toque: botão só de ícone com 40 px (ícone 24 + `p-2`) ou 32 px (ícone 20 + `p-1.5`); dentro de campo ou linha densa, 26 px (ícone 18 + `p-1`). O fechar dos cabeçalhos usa `-m-2 p-2`: ganha área sem aumentar o cabeçalho. Todo controle menor que 40 px leva a `.ods-hit` (`app.css`, desde 17/11/2026, revisão "Celular e acessibilidade"): uma área invisível de no mínimo 40 × 40 centrada nele, sem mudar o desenho. Já vem no `UiButton` sm e no `link`, no `UiSelect` sm, nas pílulas (`UiPills`, `UiFilterMenu pill`), no `UiChip` (o ✕ com 40 de largura), na paginação, no `UiSwitch`, no `UiCheckbox` sem texto (tabelas), no `UiSegmented` sm, no `UiSortHeader`, no `UiBackLink`, no "Limpar seleção", no abrir do `UiCopyField`, no fechar e no "Desfazer" do toast e no ⓘ (`UiInfoTip`); o elemento só precisa estar posicionado (a classe põe `relative`, e um `absolute` da tela vale por cima). Controles vizinhos com área ampliada ficam a 8 px um do outro (`gap-2`), para as áreas não se sobreporem.

Marca de terceiro: o logotipo do WhatsApp (`resources/js/Components/icons/WhatsAppIcon.vue`) e o "G" do Google (`GoogleIcon.vue`, no botão Continuar com o Google) são as exceções ao Hugeicons, com a mesma API (`size` da escala; os logotipos são formas cheias, como as marcas pedem) e a mesma área útil (20/24 da caixa, como os ícones redondos do Hugeicons).

Site e central de ajuda: ficam fora deste repositório desde 18/11/2026 (Hostinger), com os ícones de lá; a troca para o Hugeicons neles é à parte. E-mails: PNG 2x de 28 px no quadrado de 56 px (`scripts/icons/mail.mjs`: o desenho do nome do app indicado em "mail" no mapa, em contorno, com o traço de 28 px da escala).

App do iPhone (desde 18/11/2026; antes Material Symbols Rounded 500): os mesmos desenhos, nomes e escala do app web, no catálogo `ios/ODSign/Resources/Assets.xcassets/Icons`, gerado pelo mesmo `node scripts/icons/build.mjs` a partir de "ios" no mapa. No Swift, `Icon("CircleCheck", size: 20)`, sempre em contorno; na barra de abas e nos menus, que usam o tamanho natural da imagem, `Icon.image("Plus")` (24), e a aba ativa se destaca pela cor, com o mesmo ícone.
- Um imageset por nome e tamanho (`CircleCheck-16`), só nos tamanhos que as telas usam ("tamanhos" em "ios"), cada um com o traço óptico daquele tamanho (`ICON_STROKE`): um SVG só, redimensionado, levaria o traço de um tamanho para todos. Num tamanho que o mapa não gera, o `Icon` usa o imageset do tamanho mais próximo (o mesmo desenho, com o traço do outro tamanho); ícone ou tamanho novo no Swift = acrescente em "ios" e rode o gerador.
- Traço convertido em contorno: o CoreSVG do catálogo do Xcode não tem documentação de traço, máscara, `fill-rule` nem `currentColor`, então o gerador (`iosSvg`) entrega o mesmo tipo de SVG que os Material Symbols tinham ali e que o catálogo já desenhava, um caminho cheio, preto e na regra de preenchimento padrão (os contornos vão no sentido que dá a mesma área em nonzero e evenodd). A conversão é a do Skia (`pathkit-wasm`, BSD-3-Clause), ampliada 16× antes do traço para as curvas longas não perderem precisão; a cor vem do app (template rendering).
- Nomes que só o iPhone usa ("ios" › "icones"): `CircleUser` (aba Conta), `FileBadge` (Termos de uso), `FilePdf`, `FileUp`, `FolderOpen`, `Hourglass` (em curso), `ListOrdered` (ordem de assinatura), `LogOut`, `MailForward` (reenviar), `MoreHorizontal`, `Share` e `ShieldLock` (Política de privacidade). A assinatura manuscrita usa o `PenLine` do site e "Escolher dos contatos", o `Contact`.
- Conferido em 18/11/2026: os 67 imagesets, renderizados no Chromium, batem com o traço do app web (nenhum pixel com mais de 50% de diferença em 6×; nonzero e evenodd dão a mesma imagem). O glifo do WhatsApp (`brand-whatsapp`) sai do `WhatsAppIcon.vue`, com a mesma margem, e serve em qualquer tamanho.

## Marca
Nada da marca de referência é usado: nome do produto próprio (**ODSign**), logotipo próprio (monograma), paleta derivada mas não idêntica nos tons de destaque quando possível.

---

# Regras do app (cores, marca, tipografia, ícones, celular e interação)

## Simplicidade e organização das telas

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Simplicidade (decisão de 15/11/2026; organização revista em 17/11/2026): enviar, corrigir e principalmente assinar com o mínimo de campos, decisões e janelas. Menu lateral curto (Início, Envelopes com as pastas e o contador de **Aguardando você**, Modelos, Contatos, Relatórios e Configurações, com as páginas de cada um antes das da empresa, sem títulos de bloco; contadores da prop compartilhada `envelopeCounts`); as situações dos envelopes (Todos · Aguardando você · Rascunhos · Em curso · Concluídos · Expiram em breve · Lixeira) e as visões de Modelos são pílulas no topo da página (`UiPills`); com texto na busca, a lista procura em qualquer data; a situação mostra "1 de 3" e "Falta Ana e mais 1" (`Presenter::waiting`, só nas telas do app); na página do envelope, quem falta, **Lembrar** (`EnvelopeService::remind`, só a pessoa) e **Copiar link de assinatura**; o Início tem **Primeiros passos** (some ao concluir ou em Dispensar, `users.onboarding_dismissed_at`) e, para o administrador, a linha do plano só quando importa. Glossário: Excluir/Lixeira (nunca Eliminar), Situação (nunca Estado), Duplicar, Código (das formas de autenticação; o token de API segue token), Comprovante. Na assinatura, o termo de uso é aceito ao selecionar Assinar (ou ao enviar os documentos pedidos), com a frase e o link do termo ao lado do botão: sem a janela "Antes de começar" (o servidor segue exigindo `consent_at` antes de CPF, câmera, documentos pedidos e conclusão). Em Preparar, os documentos ficam numa lista (nome inteiro, ordem e lixeira; a área de envio vira uma faixa depois do primeiro) e o cartão do destinatário mostra só nome, forma de envio, **Papel** (o antigo Tipo entrou nele: "Só recebe uma cópia" e "Só visualiza"; "presencial" só pela API) e forma de autenticação, numa grade de duas colunas alinhadas (no celular, uma coluna, com o e-mail ou celular embaixo da forma de envio); CPF, rubrica, documentos pedidos, código de acesso, mensagem privada e **Adicionar aos contatos** ficam em **Mais opções**, com o resumo do que está ligado; a cota de WhatsApp e SMS só aparece quando alguém usa o canal; lembretes e expiração são uma linha com o resumo ao lado da Categoria (**Alterar** abre a janela; os lembretes vêm ligados por padrão nos envelopes novos, `reminders.enabled` da conta; a Categoria é filtro da lista e coluna do CSV). Na correção, quem já assinou aparece resumido, e o envelope **A corrigir** tem a pílula própria (sem "Aguardando") e **Continuar correção** no topo da página (na lista, **Corrigir**). Na assinatura, um aviso no topo e uma frase na barra dizem tudo o que vem depois de Assinar (no celular, a barra é compacta e o botão fica só nela); os passos (documentos, CPF) abrem só quando faltam e seguem sozinhos para a confirmação final, que leva a rubrica junto.

## Cores

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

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

Tipografia (decisão de 18/11/2026, revista no mesmo dia): **Commissioner** em tudo e nenhuma outra família (app, Superadmin, páginas de assinatura, site, central de ajuda, e-mails, trilha e comprovante em PDF, selos e campos da TCPDF, PDFs de exemplo, modelo .docx, imagens geradas e app do iPhone), no lugar da TASA Orbiter e da DM Sans. Pesos: 400 no corpo, 500 em subtítulos, rótulos e legendas, 600 em display, títulos e botões, 700 em ênfases fortes. `font-sans`, `font-display` e `font-mono` são a mesma família (`theme.css` zera as famílias do Tailwind com `--font-*: initial`; `tokens.css`; `h1`–`h4` com `font-display` pela base do `app.css` e do `site.css`; números grandes, `font-display`). Web pelo `resources/css/fonts.css` (a variável do Fontsource em `resources/fonts/web`, pesos 100 a 900, só normal, recortes latino e latino estendido), importado pelo `app.css` e pelo `site.css` e publicado com hash pelo Vite, sem serviço externo; os e-mails apontam para o latino pelo manifesto (`Vite::asset` no layout). Pilha sempre `'Commissioner', sans-serif` (sem outras famílias de reserva). Dados técnicos (hashes, IDs, IPs, códigos): `font-medium tabular-nums` (`.ods-table` já é tabular); `font-mono` só para código (é a Commissioner). No site, `.s-display`, `.s-h1`, `.s-h2` e `.s-h3` em 600, e os preços grandes, `font-display font-semibold`. PDF pelos TTF estáticos em `resources/fonts`: no DomPDF, `Trilha` (400, 400 itálico e 600 no negrito) e `TrilhaMedia` (500), com `fontHeightRatio` 1/1,223 (ascendente − descendente do hhea: entrelinhas, imagens e `inline-block` valem o que está escrito); na TCPDF, `commissioner400`/`500`/`600` em `resources/fonts/tcpdf`, inclusive no texto dos campos preenchidos (o atributo `font` dos campos não muda a fonte). Origem, licença e como regerar em `resources/fonts/README.md`. As fontes cursivas da assinatura digitada ficam à parte.

## Ícones (resumo)

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Ícones: só Hugeicons Stroke Rounded (`@hugeicons/core-free-icons`, o estilo gratuito, licença MIT), nunca outro pacote nem SVG solto (exceções: os logotipos `WhatsAppIcon` e `GoogleIcon`, marcas de terceiros, com a mesma API): no app `import { Nome } from '@/icons'`, no iPhone `Icon("Nome", size:)` (imagesets de "ios" no mapa, com o traço de cada tamanho em contorno), nos e-mails os PNG de `public/email` (`scripts/icons/mail.mjs`). Tamanho só da escala `IconSize` (16 · 18 · 20 · 24 · 28 · 32 · 40 · 48; o vue-tsc recusa o resto), com o traço óptico de `ICON_STROKE` (de 1,25 px em 16 a 2,5 px em 48; nunca `stroke-width` à mão): 16 com texto de 12 px e indicadores (link externo, chevron de filtro), 18 em controles de 14 px (botão sm, abas, opções, situação em tabela), 20 em botão md/lg, menu lateral, campos, alertas e toasts, 24 sozinho em botão de 40 px (menu, fechar, ⋮), metade do círculo onde estiver (h-10 → 20, h-14 → 28), 32/40 ilustração de cartão, 48 confirmação; um passo acima foi testado e não entra (18/11/2026). Sempre em contorno, sem versão cheia (nem no destino ativo do menu, nem nos ícones de situação, que levam a cor de feedback -600); neutro em `ink-500`, nunca `ink-300`; o resto herda a cor do texto, ultramar só para destaque. Ícone novo = nome e ícone do Hugeicons em `scripts/icons/map.json` + `node scripts/icons/build.mjs` (os nomes do app vêm do antigo Lucide; no iPhone, também o nome e o tamanho em "ios"). Regras completas (traço, alinhamento, área de toque, e-mail): a seção Ícones, acima.

## Foco, cursor e tooltips

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Foco por teclado e em campos de texto usa halo ultramar de 2 px com recuo de 2 px definido em `resources/css/app.css`; não adicione `focus:`/`focus-visible:`/`outline-none` nos componentes.

Cursor: mãozinha em tudo que é clicável e "não permitido" quando desabilitado, definido uma vez em `resources/css/app.css`; não adicione `cursor-pointer` nos componentes.

Tooltips: visual único (fundo nanquim, texto branco) em `resources/js/lib/tooltip.ts`. Use a diretiva `v-tooltip` (`.truncated` para texto cortado, `.bottom` para abrir abaixo, `.right` à direita, como no menu lateral recolhido) ou `<UiTooltip>` em botões desabilitados; não use o atributo `title` como dica.

## Celular e layout responsivo

> Texto trazido do `CLAUDE.md` em 18/11/2026, quando ele passou a ter só as regras de uma linha e o índice. Ao mudar uma regra daqui, atualize também a linha do `CLAUDE.md`.

Celular (todo o app e o Superadmin cabem em 390 px, sem rolagem lateral): menu em tela cheia abaixo do cabeçalho, que desce de trás dele com fade ao abrir e sobe ao fechar (`useMobileNav` no app e no Superadmin: mede a linha de baixo do cabeçalho, fecha com os outros painéis pelo `PANEL_EVENT`; no site, `#menu-celular` com `.s-mobile-menu`) e busca global no botão do cabeçalho; no computador, o menu lateral do app e o do Superadmin recolhem para só os ícones (`useSidebar`: escolha guardada no navegador, a mesma nos dois, dica `v-tooltip.right` em cada ícone, grupos levando à primeira página, logotipo só com o símbolo, o botão de recolher só com o ícone no topo do menu aberto e, recolhido, o de expandir no cabeçalho antes da busca (`useSidebarToggle`, que leva o foco de um ao outro pelo teclado; sem fundo no hover, o ícone escurece no fundo claro e clareia no escuro; o do cabeçalho com `-m-2 p-2`, no recuo dele, a busca a 12 px; o menu aberto do Superadmin, sem divisórias nem espaço entre os itens, cabe sem rolar a 694 px de altura, e o do app, com a marca horizontal e navegação clara, também, com Configurações aberto e o link do Superadmin no rodapé: sobram 5 px), e a largura em `--sidebar-w` para o que fica ao lado, como o Chat em tela cheia, que começa abaixo do cabeçalho); grades sempre com `grid-cols-1` na base (`grid grid-cols-1 lg:grid-cols-3`); indicadores (`StatCard`) em 2 colunas; tabelas escondem colunas secundárias (`hidden md:table-cell` no `th` e no `td`) e repetem o essencial sob a primeira coluna (`md:hidden`), com a célula principal encolhendo (`w-full max-w-0 md:w-auto md:max-w-none`; em tabela com muitas colunas, `w-full max-w-0` em todas as larguras e as secundárias só a partir de `xl`: do `lg` em diante o menu lateral de 256 px deixa o conteúdo mais estreito que no tablet, e a tabela precisa caber sem rolagem a 1024 e 1280 px com ele aberto); `.ods-table` fica em `@layer components`, então as utilitárias das células valem (`text-right` nas colunas de números, `whitespace-nowrap`, `align-top`); rolagem horizontal só dentro de container `relative overflow-x-auto` (sem `relative`, `sr-only` e absolutos alargam a página); texto ao lado de botões num `flex-wrap` usa largura mínima (`min-w-[12rem] flex-1`), não `min-w-0`. Espaçamento de página `px-4 py-6 sm:px-8 lg:px-12 lg:py-8`. Janelas (`UiModal`, menos `size="full"`) sobem da base da tela no celular, como folha, e os rodapés de `UiModal`, `UiDrawer` e `UiCard` (slot `footer`) empilham os botões na largura toda, com a ação principal (a última do slot) em cima: rodapé sempre [Cancelar] [Principal]; `UiCard` tem `description` (uma linha sob o título) e `footer` para as ações do cartão (ex.: Salvar), no lugar de botões soltos no meio do formulário. Abas (`UiTabs`, `PageTabs`) rolam de lado no celular com a aba ativa à vista e a borda esmaecida quando há mais. Cabeçalho: abaixo do `lg` o menu do usuário mostra só o avatar, e o menu aberto traz nome e e-mail no topo (slot `header` do `UiDropdown`). Interruptores de preferência (Comunicações, Notificações) salvam a cada mudança, uma gravação por vez (o toast igual substitui o anterior), sem botão Salvar. Datas dentro de frases com `formatDateTime` ("em 11/11/2026 às 10:17"); a barra " | " só em tabela. Páginas de detalhe do Superadmin usam `SuperadminLayout` com `back` (link de voltar no lugar do título da seção); lista → detalhe na mesma página com `useTabUrl(..., { push: true })`, para o Voltar do navegador voltar à lista.
