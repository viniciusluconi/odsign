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
Fonte da referência: **DS Indigo** (proprietária) 400/500/600/700; assinatura usa também **Maven Pro**. Substituição: **Inter** (OFL) — proporções próximas; documentado.

| Uso | Tamanho/peso/linha [observado] |
|---|---|
| Título de página (h1) | 32 / 400 / 40 |
| Corpo, título da linha da tabela | 16 / 400 / 24 |
| Botão | 16 / 500 / 24 |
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
| **Button** primary | bg brand-900, texto branco, h 40, padding 4/12, raio 4, 16/500; hover escurece 8 %; disabled 40 % opacidade |
| Button accent (CTA) | bg accent-600 (Enviar, Seguinte, Concluir) |
| Button secondary | transparente, borda 0.8 px ink-500, texto ink-900 |
| Button ghost/tertiary | sem borda, hover ink-050 |
| Button sm | h 32, 14/400 (filtros "Estado ▾") |
| Input / Select | h 40 (form) ou 32 (filtro), borda ink-500, raio 4, foco anel 2 px accent |
| Combobox/autocomplete | input + lista (contactos, pesquisa) |
| Checkbox / Radio / Switch | 16–20 px; switch "Necessário" roxo |
| Chip de filtro | bg ink-050, h 32, botão ✕ à direita |
| Tabela | ver layout; linha hover ink-050; seleção com checkbox |
| Badge de estado | ícone 20 px + texto 14 (verde/vermelho/cinza) ou barra de progresso 4 px accent |
| Dropdown/menu | lista 14–16 px, itens 40 px, sombra suave |
| Modal | raio 12 (assinatura raio 4), título 20–24 px, rodapé com ações à direita; tela cheia para Histórico |
| Drawer | (próprio, para Superadmin) 480 px à direita |
| Tooltip | fundo branco borda cinza (ex.: "Obrigatório - Assinar aqui") |
| Toast | canto inferior esquerdo, "Sucesso: …"; nosso: + botão **Desfazer** |
| Alert/Banner | faixa roxo-claro com ícone e CTA ("Rever sugestões") |
| Tabs | sublinhado 2–3 px (ex.: Destinatários/Detalhes; abas maiúsculas no modal de adoção) |
| Empty state | ícone + título 20 px + frase |
| Loader | progressbar / spinner roxo 48 px |
| Stepper | trilho "Configurar envelope > Adicionar campos"; assistente Adicionar utilizador |
| Editor | toolbar, campo posicionável (borda 1 px cor do destinatário, alças nos cantos), barra flutuante, zoom, miniaturas |

## Ícones
Referência: fonte `olive-icons` + SVG 20/24 px, preenchidos. Substituição: **lucide-vue-next** (MIT, traço 2 px) em 20/24 px — documentado como diferença visual aceita.

## Marca
Nada da marca de referência é usado: nome do produto próprio (**OdSign**), logotipo próprio (monograma), paleta derivada mas não idêntica nos tons de destaque quando possível.
