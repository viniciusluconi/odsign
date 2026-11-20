# Componentes e design system

Área `ui.components` das Revisões de IA (Superadmin › Revisões de IA › Interface; ver `docs/interface/README.md`).
Transversal ao produto: o kit de componentes, os componentes do Superadmin que o embrulham, os tokens e os estilos
globais, e todas as telas que os usam (app, Superadmin, assinatura e acesso).

## O que a área cobre

- **Kit** em `resources/js/Components/ui` e os cartões `resources/js/Components/StatCard.vue` e `ResourceCard.vue`.
- **Superadmin** que embrulha o kit: `ViewPills.vue`, `SearchInput.vue`,
  `ConfirmDialog.vue` + `useConfirm.ts`.
- **Tokens e estilos**: `resources/css/tokens.css` (espelho em `resources/js/tokens.json`), `theme.css` (o tema do
  Tailwind, só a paleta oficial e as cores de feedback), `app.css` (foco, cursor, barra de rolagem, `.ods-table`) e
  `fields.css` (rótulo, ajuda e erro).
- **Ícones** em `resources/js/icons` (gerados de `scripts/icons/map.json`, escala `IconSize`), **formatação** em
  `resources/js/lib/format.ts`, **dicas** em `resources/js/lib/tooltip.ts`, **situação → cor** em `resources/js/lib/tones.ts`.
- **Vitrine** em `resources/js/Pages/Dev/Ui.vue` (só no ambiente local).

## Padrões e componentes adotados

| Padrão | Componente | Regra |
|---|---|---|
| Botão | `ui/UiButton.vue` | `variant` primary · accent · secondary · secondary-danger · ghost · danger · link; `size` sm/md/lg; `icon` quadrado só com ícone; `loading` com spinner e `aria-busy`; uma ação principal por área |
| ⋮ de mais ações | `ui/UiRowMenu.vue` (novo) | sempre ele, nunca o botão escrito à mão; na linha sem moldura, `bordered` ao lado dos botões do cabeçalho; `label` é o nome do botão e do menu |
| Menu suspenso | `ui/UiDropdown.vue` | no `<body>`, dentro da tela; teclado completo; gatilho com aria-haspopup/aria-expanded automáticos; `checked` para opções de filtro |
| Filtros | `ui/UiFilterBar.vue`, `ui/UiFilterMenu.vue`, `ui/UiChip.vue`, `ui/UiSearchInput.vue` | busca → filtros → "Limpar filtros"; a opção escolhida com a marca ✓ e aria-checked; visões da lista em pílulas no topo |
| Tabela | `ui/UiDataTable.vue`, `ui/UiPagination.vue`, `ui/UiSortHeader.vue`, `.ods-table` (`app.css`) | célula principal encolhe, secundárias `hidden md:table-cell`, essencial repetido sob a primeira coluna; ordenação com a seta e aria-sort; linha que abre detalhe com `data-clickable` e um botão na linha |
| Cartão | `ui/UiCard.vue` | raio 10, título 16/600, `description` numa linha, ações no `footer` |
| Indicador | `StatCard.vue`, `ResourceCard.vue` | 2 colunas no celular; número em `font-display` 600 tabular |
| Lista de detalhes | `ui/UiDetail.vue` (novo) | dentro de `<dl>`: rótulo em grafite à esquerda, valor à direita (quebra alinhado à direita); `inherit` nas linhas de recibo (revisão "App dos clientes") |
| Voltar | `ui/UiBackLink.vue` (revisão "App dos clientes") | topo das páginas de detalhe do app e do `SuperadminLayout` com `back` |
| Controle segmentado | `ui/UiSegmented.vue` | `hint` na opção (vantagem em verde); Anual · Mensal de Plano e cobrança e do pagamento |
| Valor para copiar | `ui/UiCopyField.vue` | o único: nenhuma tela usa mais o `Superadmin/WhatsApp/CopyField.vue`, que ficou só como apelido obsoleto que repassa ao UiCopyField (ver "Para decidir"); dado técnico em 500 tabular, sem `font-mono`; `null` mostra "—" e desabilita; `compact` só com o ícone |
| Pílula de situação | `ui/UiBadge.vue`, `ui/UiStatus.vue` (envelope) | 12/700; selo, rascunho, accent e as cores de feedback |
| Círculo de ícone | `ui/UiIconAvatar.vue` (com `tone`, novo) | entidade com `:color-index` (md nas listas); destaque/situação com `tone`; md 40/20, lg 56/28 |
| Pessoa | `ui/UiAvatar.vue` | foto ou iniciais, `:color-index` = id, md nas listas |
| Situação → cor | `lib/tones.ts` (novo) | `TONE_TEXT` (ícone e texto de situação), `TONE_DOT` (bolinha, com texto ou `sr-only`), `TONE_SOFT` (círculo) |
| Aviso | `ui/UiAlert.vue` | canto reto; danger/warning com role alert, os demais role status; `icon` troca o ícone da situação pelo do canal (SMS, WhatsApp, Google) na caixa de destaque das telas de código (revisão "Assinatura e acesso") |
| Código de 6 dígitos | `ui/UiCodeInput.vue`, `ui/UiResendButton.vue` e `composables/useCountdown.ts` (revisão "Assinatura e acesso") | o campo só aceita números, com teclado numérico e `one-time-code`; o "Reenviar em N s" / "Enviando…" / "Reenviar código" como link de 44 px; o cronômetro desce a cada segundo e recomeça com o valor do servidor |
| Toast | `ui/UiToaster.vue` + `lib/toast.ts` | sucesso, informação (ícone Info) e erro; "Desfazer" do flash `undo`; o tempo para com o mouse ou o foco no aviso (revisão "Celular e acessibilidade") |
| Vazio | `ui/UiEmptyState.vue` | ícone 28 no círculo 56, título, frase e a ação; `compact` nos painéis (sino) |
| Carregando | `ui/UiSpinner.vue` | sm 16 · md 24 · lg 48, com `role="status"` |
| Janela e gaveta | `ui/UiModal.vue`, `ui/UiDrawer.vue`, `composables/useDialogFocus.ts` (novo) | rodapé [Cancelar] [Principal]; folha no celular; foco entra, gira no Tab e volta a quem abriu; Esc fecha |
| Confirmação do Superadmin | `Superadmin/ConfirmDialog.vue` + `useConfirm.ts` | impacto em frases curtas, dados do alvo com `UiDetail` |
| Abas | `ui/UiTabs.vue`, `ui/UiPageTabs.vue` | rolam de lado no celular; UiTabs com ← → Home End e só a ativa no Tab; bolinha do PageTabs com o texto em `sr-only` |
| Campos | `ui/UiField.vue`, `UiInput`, `UiSelect`, `UiTextarea`, `UiPhoneInput`, `UiAutocomplete`, `UiCheckbox`, `UiRadio`, `UiSwitch` | rótulo ligado por `for`/id (gerado quando a tela não passa), erro e ajuda em aria-describedby (`fieldDescription`), asterisco só visual com aria-required/required; interruptor desligado em ink-500; `UiCheckbox` com `value` marca as linhas das tabelas (lista dos marcados) e põe o `aria-label` na caixa |
| Dica | `v-tooltip` (`lib/tooltip.ts`) e `ui/UiTooltip.vue` (botão desabilitado), `ui/UiInfoTip.vue` (ⓘ ao lado do rótulo, revisão "Celular e acessibilidade") | nunca o atributo `title`; o texto do `UiTooltip` também em `sr-only` ligado ao controle |
| Área de toque e atalhos | `.ods-hit` e `ui/UiSkipLink.vue` (`app.css`, revisão "Celular e acessibilidade") | 40 × 40 nos controles de 32 px sem mudar o desenho; "Pular para o conteúdo" nos layouts com menu |
| Foco e cursor | `app.css` | campo ativo com borda de 1 px e halo contínuo de 3 px no app e no Superadmin (`workspace.css`); cursor único, inclusive no rótulo que envolve caixa, opção, interruptor e arquivo; nada de `focus:`, `outline-none` ou `cursor-pointer` nos componentes |
| Datas | `lib/format.ts` | `formatDate` com a barra " \| " só em tabela; dentro de frase, `formatDateTime` ("em 17/11/2026 às 21:22") |

## Integridade

### Revisão de 19/11/2026 19:47

**Status da revisão por código: íntegro nos itens corrigidos.** As cinco verificações automatizadas passaram. A inspeção não incluiu medição em navegador a 390 px e 1534 × 694.

- A barra de assinatura duplicava o botão de mais ações. `resources/js/Pages/Signing/Show.vue` agora usa `resources/js/Components/ui/UiRowMenu.vue` com `inverse`, mantendo o ícone branco de 24 px e o alvo de 40 px.
- Em Preparar, uma consulta antiga podia mostrar sugestões de outro nome ou reabrir a lista depois da saída do campo. `resources/js/Components/ui/UiAutocomplete.vue` descarta respostas desatualizadas e informa ao leitor de tela quando o nome é obrigatório.
- A única ocorrência da variante `outline` de `resources/js/Components/ui/UiFilterMenu.vue` era um exemplo de seleção múltipla em que ela não tinha efeito. A prop e seu uso foram removidos.
- `resources/js/Pages/Dev/Ui.vue` demonstra o menu na barra escura, a busca de destinatário e o calendário de `resources/js/Components/ui/UiDateInput.vue`.
- `vue_tsc`, `eslint` e `build` passaram após a última alteração no frontend. A suíte PHP teve 825 testes aprovados, um ignorado e 13.852 asserções. O Pint passou nos 546 arquivos verificados.

**Para decidir** — A ação principal do cabeçalho de detalhe continua dependendo da escolha de produto registrada na revisão anterior.

### Revisão de 17/11/2026 21:22

**Status: íntegro.**

**Achados**

1. Padrões copiados no lugar do kit:
   - o círculo de ícone escrito à mão (`flex h-10 w-10 … rounded-full bg-accent-100`) em 13 lugares: ações do SMS e do
     WhatsApp, Atendimento, Integrações (lista e cabeçalho), "Conecte" do SMS e do WhatsApp, barra da assinatura, Hoje
     (dois), linha do tempo da conta, notificações e Funcionalidades;
   - o botão ⋮ (`MoreVertical` em `rounded-sm p-2` dentro do `UiDropdown`) em 18 lugares, um deles com `MoreHorizontal`
     (Superadmin › usuário) e vários sem nome no menu;
   - a linha rótulo/valor (`flex justify-between gap-3` com `dt`/`dd`) em cerca de 45 linhas de 9 arquivos;
   - os mapas situação → cor (`{ success: 'text-success-600', … }`) copiados em 8 componentes, com a bolinha neutra em
     ink-300;
   - `Superadmin/WhatsApp/CopyField.vue` duplicava o `UiCopyField` (com cópia sem confirmação e o `font-mono` opcional);
   - o estado vazio do sino escrito à mão.
2. Acessibilidade:
   - o `UiDropdown` não tinha teclado: o menu vai para o fim do `<body>` e o Tab saía da página sem passar pelos itens;
   - a gaveta (`UiDrawer`) só fechava no Esc depois de um clique dentro, e nenhuma janela levava o foco para dentro nem
     o devolvia;
   - `UiInput`, `UiTextarea`, `UiPhoneInput` e `UiAutocomplete` sem `id` deixavam o rótulo solto do campo, e erro e
     ajuda não eram anunciados;
   - o `UiAutocomplete` não ligava a lista ao campo (sem aria-controls nem aria-activedescendant) e mostrava uma caixa
     vazia quando o texto encurtava;
   - `UiTabs` sem setas; a bolinha de situação do `PageTabs` só com cor;
   - `UiAlert` com `role="alert"` em todo aviso (o leitor de tela interrompia a cada página);
   - interruptor desligado em ink-300 (1,7:1, abaixo dos 3:1 de um controle) e etapas futuras do `UiStepper` em ink-500;
   - o "Resultados por página" com `id` fixo, repetido quando há duas listas na página.
3. Fora dos tokens e das regras:
   - `cursor-pointer` e `cursor-not-allowed` em `UiCheckbox`, `UiRadio`, `UiSwitch`, `UiAutocomplete`, `UiButton`,
     `UiSelect`, `UiPagination`, busca global, assinatura (adotar), envio de documentos de Preparar e linhas do Log de
     atividades;
   - `font-mono` no `UiCopyField` (token, segredo e endereço são dados técnicos);
   - hex solto no traço da assinatura desenhada (`SignatureAdopt`);
   - `--sidebar-w` em 280 px no token, com o menu de 256 px;
   - os botões falsos "Carregar" de Preparar com raio 4 e rótulo de 16 px.
4. Glossário e formatação: "Eliminar" na dica de Preparar e na vitrine; " | " fora de tabela no cabeçalho do envelope;
   `formatDate` (com a barra) dentro de frases em Provas, SMS, tokens da API, certificado do selo e Verificar; o toast
   informativo ("Terminar mais tarde") saía com o ícone de sucesso.
5. Vitrine desatualizada: sem os campos de celular, busca, filtros, menus, detalhes, cópia, indicadores e as variações
   de estado; espaçamento fora do padrão de página.
6. Comentário de topo faltando em `UiButton`, `UiModal`, `UiDrawer`, `UiSelect`, `UiField`, `UiInput`, `UiCheckbox`,
   `UiRadio`, `UiChip`, `UiStepper`, `UiSpinner`, `UiPagination`, `UiToaster`, `UiEmptyState` e `UiAlert`; a ordenação da
   lista de envelopes nunca mostrava a seta nem o aria-sort.

**Correções**

- Novos no kit: `UiRowMenu` (⋮), `UiDetail` (rótulo/valor), `tone` no `UiIconAvatar`, `compact` no
  `UiEmptyState`, `checked` no item do `UiDropdown`, `label` no `UiTabs`, `removeLabel` no `UiChip`, `toneLabel` no
  `PageTab`, `resources/js/lib/tones.ts` e `resources/js/composables/useDialogFocus.ts`.
- Todas as cópias trocadas: 13 círculos → `UiIconAvatar` (os de 48 px viraram lg 56/28, o tamanho de cabeçalho do design
  system); 18 ⋮ → `UiRowMenu` (o de Superadmin › usuário com `MoreVertical`, como os demais); as linhas rótulo/valor de
  Atendimento/WhatsApp, SMS, lembretes de cobrança, conta, usuário, log, cobranças e `ConfirmDialog` → `UiDetail`; os
  mapas de cor → `lib/tones.ts`; Conexão do WhatsApp e provedores de SMS no `UiCopyField compact`, e o
  `WhatsApp/CopyField.vue` reduzido a um apelido obsoleto sem markup próprio nem uso (o escopo desta revisão no
  catálogo ainda lista o caminho); o vazio do sino no `UiEmptyState compact`.
- `UiDropdown` com teclado; `UiModal`/`UiDrawer` com o foco dentro e de volta (Esc da gaveta sempre); campos com id,
  aria-describedby e aria-required; `UiAutocomplete` completo; `UiTabs` com setas; `PageTabs` com o texto da bolinha;
  `UiAlert` com role alert só em erro e aviso; interruptor desligado em ink-500; `UiStepper` em grafite; id único na
  paginação; `aria-busy` no botão carregando; nome no menu ⋮ da assinatura.
- Cursor só no `app.css` (rótulos que envolvem caixa, opção, interruptor e arquivo, `menuitemcheckbox`, opção
  desabilitada e `data-clickable`), sem nenhum `cursor-pointer` nos componentes; `UiCopyField` sem `font-mono`; o traço
  da assinatura pelo `tokens.json`; `--sidebar-w` em 16rem (e `layout.sidebar` 256px no `tokens.json`); "Carregar" com
  raio 8 e 14 px.
- "Excluir" na dica de Preparar; " · " no cabeçalho do envelope; `formatDateTime` nas frases; toast informativo com o
  ícone Info.
- Vitrine refeita com todos os componentes e variações (inclusive desabilitado com a dica, toasts, filtros e menus).
- Comentário de topo em todos os componentes do kit citados; seta e aria-sort na lista de envelopes.
- `docs/design-system.md` atualizado (círculo de ícone, menu, detalhes, cópia, janelas, interruptor).

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js`, `vite build` e `sanitize-evidence --check`
passando; `php artisan test` com 782 testes passando e 1 falha (o escopo desta revisão apontava para o `CopyField.vue`
excluído), corrigida com o apelido e conferida de novo no `ModuleReviewTest`; a conclusão roda todas outra vez (testes,
Pint, tipos, lint, build e evidências mascaradas). Nenhum arquivo PHP, rota, prop do
Inertia ou regra de negócio mudou.

**Para decidir**

- ~~**Tirar o `CopyField.vue` de vez**~~: feito em 18/11/2026 (alinhamento para a divulgação): o caminho saiu dos `paths`
  e da `guidance` do `InterfaceReviewCatalog` e o arquivo foi excluído.

- **Cabeçalho de detalhe**: conta (Superadmin › Clientes), usuário, integração, envelope e envio em massa montam o
  cabeçalho cada um do seu jeito, e a conta usa um botão principal "Ações ▾" com todas as ações, contra a regra de uma
  ação principal. Um `UiDetailHeader` (ícone ou avatar, título, pílulas, linha de metadados, uma ação principal e o ⋮)
  depende de escolher o padrão.
- **Contraste do ink-500 em texto**: o token (70% do grafite, ~3,3:1) aparece em metadados de 12 px por todo o app,
  abaixo dos 4,5:1 do texto pequeno. Trocar por ink-700 nos textos ou escurecer o token (que também é a borda dos
  campos) é decisão de identidade.
- **Raios fora do design system**: o tema zera cores e sombras, mas os raios `xl/2xl/3xl` do Tailwind seguem valendo
  (Chat do Atendimento, que imita o WhatsApp, e o `UiTextarea pill`). Zerar `--radius-*` no `theme.css` pede decidir o
  raio desses lugares.
- **Linhas de recibo do app** (Plano e cobrança e Pagamento, com desconto e `flex-wrap`) seguem escritas à mão; ficam
  para a revisão "App dos clientes", junto do espaçamento do Superadmin (`sm:px-6 lg:p-8`, fora do padrão de página
  `sm:px-8 lg:px-12`), para a revisão "Painel Superadmin".
