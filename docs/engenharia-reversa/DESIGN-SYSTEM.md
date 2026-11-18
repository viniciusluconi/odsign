# Design system — valores medidos e tokens próprios

Medidos por CSS computado em `/send/documents`, editor e assinatura (`evidencias/estilos/acordos-tokens.json`). A referência não expõe tokens como CSS custom properties (apenas `--dxp-version`) — os valores abaixo foram extraídos dos elementos [observado]. Os tokens da nossa app ficam em `resources/css/tokens.css` / `resources/js/tokens.json`.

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
Fonte da referência: **DS Indigo** (proprietária) 400/500/600/700; assinatura usa também **Maven Pro**.

- **Tudo** (desde 17/11/2026): **Mona Sans** (GitHub, SIL OFL) no app, no Superadmin, nas páginas de assinatura, no site, na central de ajuda, nos e-mails, nos PDFs gerados (trilha, comprovante e selos da TCPDF), nas imagens geradas e no app do iPhone: SemiBold 600 em display e títulos, Medium 500 em subtítulos, rótulos e legendas, Regular 400 no corpo, 600/700 em botões e ênfases, algarismos tabulares nos dados. Na web pelo `@fontsource/mona-sans`; nos PDFs pelos TTF oficiais (`resources/fonts/README.md`). `h1`–`h4` usam `font-display` (a mesma família) pela base do `app.css`; números grandes levam `font-display`.
- **Antes**: Outfit nos títulos e Inter no texto (app, site e central de ajuda, de 13 a 17/11/2026) e Museo Sans (e-mails e trilha em PDF até 17/11/2026; o site e a central até 13/11/2026; antes ainda Nunito Sans e Inter).

| Uso (app) | Tamanho/peso/linha |
|---|---|
| Título de página (h1) | 32 / 600 / 40 (24 / 600 / 32 no celular) |
| Título de seção, janela, gaveta e cartão | 16 a 24 / 600 |
| Subtítulo (h3) | 16 a 18 / 500 |
| Número grande (`font-display`) | 20 a 30 / 600 |
| Corpo, título da linha da tabela | 16 / 400 / 24 |
| Botão (app, desde 13/11/2026) | 14 / 500, sem caixa-alta nem espaçamento extra (antes, 13 / 700 em caixa-alta com 0,9 px) |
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
| **Button** primary | bg brand-900, texto branco, h 40, padding 0/16, raio 8, 13/700 em caixa-alta com espaçamento 0,9 px (identidade visual v2; antes raio 4 e 16/500); hover escurece 8 %; disabled 40 % opacidade |
| Button accent (CTA) | bg accent-600 (Enviar, Seguinte, Concluir) |
| Button secondary | transparente, borda 0.8 px ink-500, texto ink-900 |
| Button ghost/tertiary | sem borda, hover ink-050 |
| Button sm | h 32, mesmo rótulo de 13/700 |
| Input / Select | h 40 (form) ou 32 (filtro), borda ink-500, raio 8 (identidade visual v2), foco anel 2 px accent |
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
Referência: fonte `olive-icons` + SVG 20/24 px, preenchidos. Substituição: **Material Symbols Rounded, peso 500** (Apache-2.0; antes Outlined 400 e, antes ainda, Lucide), gerados por `scripts/icons/build.mjs` a partir de `scripts/icons/map.json` — documentado como diferença visual aceita.

Por que Rounded 500:
- O pacote `@material-symbols/svg-*` só traz o tamanho óptico de 48 px. No peso 400 o traço é 60/960 da caixa (1 px num ícone de 16 px, 1,25 px em 20 px), uns 20% a 25% mais fino que o desenho do próprio Material para 20 e 24 px (72 e 80/960), e sumia ao lado dos rótulos. O peso 500 (68/960) fica perto do traço óptico de 20 px e do traço dos rótulos em 500 (na Museo Sans, 99/1000 do corpo: 1,4 px em 14 px, 1,6 px em 16 px), sem pesar ao lado do texto corrido.
- Pontas e cantos arredondados acompanham o traço de ponta redonda do símbolo da marca.
- O gerador arredonda as coordenadas na grade de 960 (em absoluto, sem acumular erro: no máximo 0,7 unidade, 0,015 px num ícone de 20 px); os pesos interpolados vêm com duas casas decimais e mais que dobravam o JS.

Escala (`IconSize` em `resources/js/icons/symbol.ts`; o vue-tsc recusa outro valor):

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

Preenchimento (`filled`, só nos nomes listados em `fill` no mapa; os demais ignoram):
- destino ativo do menu lateral (no app, preenchido e em ultramar; no Superadmin, na cor luz do item ativo);
- ícones de situação: sucesso, erro, aviso, informação e neutro (`CircleCheck`, `CircleAlert`, `CircleX`, `TriangleAlert`, `Info`, `CircleMinus`, `Clock`, `Ban`, `ShieldCheck`/`ShieldX`, `BadgeCheck`, `FilePen` no `UiStatus`) e a nota em estrelas (`Star`). Etapa pendente (`CircleDashed`) continua vazada.

O resto é contorno.

Cor:
- herdada do texto (`currentColor`): botão, link e menu não declaram cor no ícone;
- apoio ao lado de texto secundário: `ink-700`; situação neutra ou desligada: `ink-500` (3,3:1 sobre branco); nunca `ink-300` em ícone que informa algo (1,7:1);
- situação: `success/danger/warning/info-600` com `filled`; na situação do envelope (`UiStatus`), o rótulo do `UiBadge`
  (fundo -100, texto de 12 px -600) com o ícone preenchido de 16 px na mesma cor: concluído `success`, recusado
  `danger`, expirado `warning`, anulado e rascunho `neutral`, a corrigir e em curso sem progresso `accent`; em curso com
  progresso, barra ultramar e "Aguardando Fulano" embaixo;
- destaque da marca (marcadores de vantagens, ilustração de cartão, ícone em círculo névoa): `accent-600`, com moderação (10% de ultramar);
- fundo escuro (menu do Superadmin, câmera): `white/80`, ativo em `accent-300` (luz).

Alinhamento: ao lado da primeira linha de texto em `items-start`, o ícone desce (altura da linha − ícone) ÷ 2: texto de 14 px (linha de 20) → 16 com `mt-0.5`, 18 com `mt-px`, 20 sem margem; texto de 16 px (linha de 24) → 20 com `mt-0.5`, 24 sem margem; texto de 12 px (linha de 16) → 16 sem margem. Em `items-center`, sem margem.

Área de toque: botão só de ícone com 40 px (ícone 24 + `p-2`) ou 32 px (ícone 20 + `p-1.5`); dentro de campo ou linha densa, 26 px (ícone 18 + `p-1`). O fechar dos cabeçalhos usa `-m-2 p-2`: ganha área sem aumentar o cabeçalho. Todo controle menor que 40 px leva a `.ods-hit` (`app.css`, desde 17/11/2026, revisão "Celular e acessibilidade"): uma área invisível de no mínimo 40 × 40 centrada nele, sem mudar o desenho. Já vem no `UiButton` sm e no `link`, no `UiSelect` sm, nas pílulas (`UiPills`, `UiFilterMenu pill`), no `UiChip` (o ✕ com 40 de largura), na paginação, no `UiSwitch`, no `UiCheckbox` sem texto (tabelas), no `UiSegmented` sm, no `UiSortHeader`, no `UiBackLink`, no "Limpar seleção", no abrir do `UiCopyField`, no fechar e no "Desfazer" do toast e no ⓘ (`UiInfoTip`); o elemento só precisa estar posicionado (a classe põe `relative`, e um `absolute` da tela vale por cima). Controles vizinhos com área ampliada ficam a 8 px um do outro (`gap-2`), para as áreas não se sobreporem.

Marca de terceiro: o logotipo do WhatsApp (`resources/js/Components/icons/WhatsAppIcon.vue`) é a única exceção aos Material Symbols, com a mesma API (`size` da escala, `filled` aceito e ignorado) e a mesma área útil (20/24 da caixa).

Site e central de ajuda: os mesmos símbolos (`resources/site/icons.php`), em classes do Tailwind (`size-4` = 16 px como piso, `size-5` padrão, `size-6`/`size-7` em blocos de destaque). E-mails: PNG 2x de 28 px no quadrado de 56 px (`scripts/icons/mail.mjs`).

## Marca
Nada da marca de referência é usado: nome do produto próprio (**ODSign**), logotipo próprio (monograma), paleta derivada mas não idêntica nos tons de destaque quando possível.
