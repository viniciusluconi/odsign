# Componentes e design system

Área `ui.components` das Revisões de IA (Superadmin › Revisões de IA › Interface; ver `docs/interface/README.md`).
Transversal ao produto: o kit de componentes, os componentes do Superadmin que o embrulham, os tokens e os estilos
globais, e todas as telas que os usam (app, Superadmin, assinatura e acesso).

## O que a área cobre

- **Kit** em `resources/js/Components/ui` e os cartões `resources/js/Components/StatCard.vue` e `ResourceCard.vue`.
- **Superadmin** que embrulha o kit: `ViewPills.vue`, `SearchInput.vue`.
- **Confirmação** (app e Superadmin): `resources/js/Components/ConfirmDialog.vue` + `useConfirm.ts` (saiu de
  `Components/Superadmin` em 02/12/2026, quando todo Excluir passou a apagar de vez com confirmação antes).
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
| Indicador | `StatCard.vue`, `ResourceCard.vue` sobre `ui/UiMetricCard.vue` | 2 colunas no celular; número em `font-display` 600 tabular; `tone` com os nomes do kit (sem tom = nanquim, `accent`, `success`, `warning`, `danger`, `neutral` = grafite; os antigos `default` e `muted` saíram em 20/11/2026) |
| Lista de detalhes | `ui/UiDetail.vue` | dentro de `<dl>`: rótulo em grafite à esquerda, valor à direita (quebra alinhado à direita); `inherit` nas linhas de recibo (revisão "App dos clientes"); `stacked` (20/11/2026) na grade de detalhes, com o rótulo de 12 px em cima e o valor embaixo (também os detalhes da cobrança do Superadmin, 27/11/2026); `divided` (27/11/2026) nas linhas com divisória na largura do cartão (`divide-y`), com as ações da linha ao lado do valor: Sistema e Integrações do Dashboard, Rede e Sistema da VPS |
| Situação da integração | `Superadmin/IntegrationHealth.vue` (27/11/2026) | `integrationSituation` dá rótulo, tom, detalhe e ícone (Desligada, Via .env, Ativa, Com erro, Não testada) à lista e ao detalhe de Integrações e à aba Conexão do WhatsApp; o componente é o topo do cartão "Saúde da conexão" nas duas telas |
| Frase do log | `Superadmin/ActivitySentence.vue` (27/11/2026) | "{quem} {ação} {alvo} {descrição}" nas linhas do tempo da conta e do usuário, com a pílula `UiBadge warning` "via “acessar como”"; a bolinha usa o `actionTone` de `Superadmin/activityLabels.ts`, o mesmo da pílula do Log de atividades |
| Cabeçalho de detalhe | `Superadmin/DetailHeader.vue` (revisão "Painel Superadmin") | conta, usuário e integração; no app (envelope, envio em massa) segue em "Para decidir" |
| Voltar | `ui/UiBackLink.vue` (revisão "App dos clientes") | topo das páginas de detalhe do app e do `SuperadminLayout` com `back` |
| Controle segmentado | `ui/UiSegmented.vue` | `hint` na opção (vantagem em verde); Anual · Mensal de Plano e cobrança e do pagamento |
| Valor para copiar | `ui/UiCopyField.vue` | o único: nenhuma tela usa mais o `Superadmin/WhatsApp/CopyField.vue`, que ficou só como apelido obsoleto que repassa ao UiCopyField (ver "Para decidir"); dado técnico em 500 tabular, sem `font-mono`; `null` mostra "—" e desabilita; `compact` só com o ícone |
| Pílula de situação | `ui/UiBadge.vue`, `ui/UiStatus.vue` (envelope) | 12/700 (a classe estava em 600 até 20/11/2026); selo, rascunho, accent e as cores de feedback |
| Círculo de ícone | `ui/UiIconAvatar.vue` (com `tone`, novo) | entidade com `:color-index` (md nas listas); destaque/situação com `tone`; md 40/20, lg 56/28 |
| Barra de progresso | `ui/UiProgress.vue` (25/11/2026) | trilho ink-100 e preenchimento no `tone`; `size` sm 4 · md 6 · lg 8 px; `value: null` = sem medida (ilimitado, não incluído); consumo valor/limite com o `usageTone` (`lib/tones.ts`, 70% aviso, 90% perigo); com `label`, progressbar com o valor, sem ele decorativa; nunca a barra escrita à mão |
| Contador | `ui/UiCount.vue` (25/11/2026) | pílula de 20 px, 12/600 tabular, milhar com ponto; `tone` accent (menu do app e do Superadmin, iguais), neutral (abas de página), selo (não lidas do Chat); `max` → "99+"; `label` em `sr-only`; a bolha sobre ícone (sino, Ajuda) segue com o `badgeLabel` |
| Pessoa | `ui/UiAvatar.vue` | foto ou iniciais, `:color-index` = id, md nas listas |
| Situação → cor | `lib/tones.ts` | `TONE_TEXT` (ícone e texto de situação, também o ícone do `UiAlert`), `TONE_DOT` (bolinha, com texto ou `sr-only`; também o preenchimento do `UiProgress`), `TONE_SOFT` (círculo), `billingTone` (cobrança e assinatura, a mesma no app e no Superadmin) e `usageTone` (consumo valor/limite, 25/11/2026) |
| Aviso | `ui/UiAlert.vue` | canto reto; danger/warning com role alert, os demais role status; `icon` troca o ícone da situação pelo do canal (SMS, WhatsApp, Google) na caixa de destaque das telas de código (revisão "Assinatura e acesso") |
| Código de 6 dígitos | `ui/UiCodeInput.vue`, `ui/UiResendButton.vue` e `composables/useCountdown.ts` (revisão "Assinatura e acesso") | o campo só aceita números, com teclado numérico e `one-time-code`; o "Reenviar em N s" / "Enviando…" / "Reenviar código" como link do kit (`UiButton variant="link"`) de 44 px; o cronômetro desce a cada segundo e recomeça com o valor do servidor; o botão de confirmar desabilitado leva a dica `codeHint` (`lib/validation.ts`) pelo `UiTooltip` (revisão de 20/11/2026); desde 25/11/2026 o botão, a dica e a linha do reenviar com o link ao lado (slot `aside`) são o `ui/UiCodeSubmit.vue`, nas seis telas com o código no formulário (o código na hora de assinar segue na janela, com o botão no rodapé) |
| Toast | `ui/UiToaster.vue` + `lib/toast.ts` | sucesso, informação (ícone Info) e erro; "Desfazer" do flash `undo` (nas ações que têm volta; exclusão é definitiva e confirmada antes, desde 02/12/2026); o tempo para com o mouse ou o foco no aviso (revisão "Celular e acessibilidade"); acima das barras fixas de baixo pela `.ods-toaster` (`app.css`, 27/11/2026) |
| Vazio | `ui/UiEmptyState.vue` | ícone 28 no círculo 56, título, frase e a ação; `compact` nos painéis (sino) |
| Carregando | `ui/UiSpinner.vue` | sm 16 · md 24 · lg 48, com `role="status"`; `decorative` quando o texto ao lado já diz o que carrega (a região viva fica no texto; revisão "Celular e acessibilidade" de 27/11/2026) |
| Janela e gaveta | `ui/UiModal.vue`, `ui/UiDrawer.vue`, `composables/useDialogFocus.ts` (novo) | rodapé [Cancelar] [Principal]; folha no celular; foco entra, gira no Tab e volta a quem abriu; Esc fecha |
| Confirmação (app e Superadmin) | `ConfirmDialog.vue` + `useConfirm.ts` | impacto em frases curtas, dados do alvo com `UiDetail`; toda exclusão (definitiva desde 02/12/2026) passa por ela, com o texto de que não dá para desfazer |
| Abas | `ui/UiTabs.vue`, `ui/UiPageTabs.vue` | rolam de lado no celular; UiTabs com ← → Home End e só a ativa no Tab; bolinha do PageTabs com o texto em `sr-only`; `label` obrigatório nos dois (desde 25/11/2026, revisão "Celular e acessibilidade") |
| Campos | `ui/UiField.vue`, `UiInput`, `UiSelect`, `UiTextarea`, `UiPhoneInput`, `UiAutocomplete`, `UiCheckbox`, `UiRadio`, `UiSwitch` | rótulo ligado por `for`/id (gerado quando a tela não passa), erro e ajuda em aria-describedby (`fieldDescription`), asterisco só visual com aria-required/required; interruptor desligado em ink-500; `UiCheckbox` com `value` marca as linhas das tabelas (lista dos marcados) e põe o `aria-label` na caixa |
| Dica | `v-tooltip` (`lib/tooltip.ts`) e `ui/UiTooltip.vue` (botão desabilitado), `ui/UiInfoTip.vue` (ⓘ ao lado do rótulo, revisão "Celular e acessibilidade") | nunca o atributo `title`; o texto do `UiTooltip` também em `sr-only` ligado ao controle; a `v-tooltip` aberta pelo foco descreve o controle focado, também dentro de um invólucro |
| Foco do botão indisponível | `ui/UiButton.vue` + `focusNear` (`composables/useDialogFocus.ts`), revisão "Celular e acessibilidade" | o botão focado que passa a `loading` ou `disabled` devolve o foco a si quando se libera ou o passa ao controle seguinte, nunca ao início da página |
| Área de toque e atalhos | `.ods-hit` e `ui/UiSkipLink.vue` (`app.css`, revisão "Celular e acessibilidade") | 40 × 40 nos controles de 32 px sem mudar o desenho; "Pular para o conteúdo" nos layouts com menu |
| Foco e cursor | `app.css` | campo ativo com borda de 1 px e halo contínuo de 3 px no app e no Superadmin (`workspace.css`); cursor único, inclusive no rótulo que envolve caixa, opção, interruptor e arquivo; nada de `focus:`, `outline-none` ou `cursor-pointer` nos componentes |
| Datas | `lib/format.ts` | `formatDate` com a barra " \| " só em tabela; dentro de frase, `formatDateTime` ("em 17/11/2026 às 21:22") |

## Integridade

### Revisão de 27/11/2026 22:07

**Status: íntegro.** A revisão foi feita pelo código: classes, componentes, estados e textos. Não houve medição em
navegador a 390 px e 1534 × 694. As trocas mantêm as medidas, com duas exceções descritas abaixo. Em 390 px, as linhas
com divisória passaram a quebrar o valor para a linha de baixo, em vez de espremê-lo.

**O que foi conferido.** Foram conferidos:
- os 53 componentes do kit, `StatCard`, `ResourceCard`, `ViewPills`, `SearchInput` e `ConfirmDialog` + `useConfirm`;
- os tokens (`tokens.css`, `theme.css` e `tokens.json`, este com as cores conferidas contra as misturas do CSS);
- `app.css`, `components.css`, `workspace.css`, `lib/format.ts`, `lib/tooltip.ts`, `lib/tones.ts` e a vitrine.

As buscas em `resources/js` não acharam nada disto:
- hex solto, exceto o "G" do `GoogleIcon`, que é exceção;
- `bg-[#…]`, `cursor-pointer`, `focus:`/`focus-visible:`/`outline-none` em classe;
- atributo `title` em elemento nativo, ícone fora da escala `IconSize`, ⋮ fora do `UiRowMenu`, spinner escrito à mão ou
  componente do kit sem uso.

O `font-mono` aparece só em código: chaves, arquivos, modelos, o registro da revisão e os campos alterados do log.

**Achados**

1. **Situação da integração copiada.** A regra que dá rótulo, tom, detalhe e ícone de uma integração estava escrita
   duas vezes, igual, em `Pages/Superadmin/Integrations.vue` (`status`) e em
   `Components/Superadmin/WhatsApp/WaConnection.vue` (`health`). O topo do cartão "Saúde da conexão" (ícone, situação,
   detalhe e data do teste) também estava escrito à mão nas duas telas, com o ícone sem `aria-hidden`.
2. **Três mapas ação → cor para o mesmo log.** O Log de atividades usa o `actionTone` de `activityLabels.ts`.
   `ActivityTimeline.vue` (aba Atividade do usuário) tinha classes próprias, e `AccountTimeline.vue` (linha do tempo da
   conta) tinha um terceiro mapa. Nos dois, só quatro ações tinham cor própria e o resto ficava em ultramar. Assim, a
   mesma ação (por exemplo, "restaurou" ou "cancelou o plano") aparecia com uma cor no log e outra na linha do tempo.
   - As duas linhas do tempo repetiam a frase do registro inteira.
   - Elas também repetiam a marca "via “acessar como”", escrita à mão (`rounded-sm bg-warning-100 text-warning-600`). O
     Log de atividades usa o `UiBadge warning`, com o texto em `warning-ink`, de melhor contraste.
3. **Linhas rótulo/valor com divisória escritas à mão.** Era o item "Para decidir" de 20/11/2026: quatro cartões
   (Sistema e Integrações do Dashboard em `SystemPanel.vue`; Rede e identificação e Sistema da VPS em
   `Pages/Superadmin/Settings/Vps.vue`) montavam o `dt`/`dd` com recuos diferentes.
   - No Dashboard eram `px-5` sem quebra, que espremia o valor a 390 px.
   - Na VPS eram `px-4 py-3 sm:px-5` com quebra.
4. **Detalhes da cobrança fora do `UiDetail`.** A janela "Detalhes da cobrança" (`Pages/Superadmin/Billing/Index.vue`)
   usava `dt`/`dd` crus, estilizados por duas regras próprias no `workspace.css`.
   - O código da cobrança e o vencimento estavam sem `tabular-nums`.
   - O valor de 20 px estava sem `font-display`, que é a fonte dos números grandes.
5. **Branco escrito à mão no lugar da superfície.** O anel das bolinhas das linhas do tempo, o ponto do minigráfico do
   `ResourceCard`, a divisória do X do `UiChip`, o anel das bolhas do sino e da Ajuda e a borda do ponto verde do
   `ChatIdentity` usavam `ring-white`/`border-white`. No tema escuro, isso desenhava um anel branco sobre o painel escuro.
6. **Comentários desatualizados ou curtos.** O do `UiInput` dava 40/32 px, mas os campos têm 48/36 px no app e 42/34 px
   nas páginas públicas. O do `UiFilterMenu` não dizia como usar o `v-model`, o `multiple`, o `count`, o `short` nem o
   `pill`. O do `UiDateInput` não dizia o `label` obrigatório, a ajuda, o erro nem o que o `disabled` faz.

**Correções**

- **Situação da integração.** Novo `resources/js/Components/Superadmin/IntegrationHealth.vue`, com a função
  `integrationSituation` exportada. As duas cópias foram trocadas: a pílula da tabela e do cabeçalho de Integrações e o
  topo dos dois cartões "Saúde da conexão". Os textos não mudaram. A data do teste ganhou `tabular-nums`, e o ícone, o
  `aria-hidden`.
- **Frase do log.** Novo `resources/js/Components/Superadmin/ActivitySentence.vue`, com a frase e o `UiBadge warning`
  "via “acessar como”". As duas linhas do tempo usam a frase nova e pintam a bolinha com o `TONE_DOT[actionTone(...)]`.
  Os mapas próprios saíram, e o IP do registro ganhou `tabular-nums`. As ações sem cor de destaque passam do ultramar
  ao azul de informação, como no log (é a primeira exceção do status).
- **Linhas com divisória.** O `ui/UiDetail.vue` ganhou a forma `divided`, com 10 px de respiro, `px-4 sm:px-5` (o
  recuo do `UiCard`), as ações ao lado do valor e a quebra para a linha de baixo quando o valor não cabe. Os quatro
  cartões passaram a usá-la. Os IPs da VPS ganharam `font-medium tabular-nums`. A VPS fica 2 px mais densa por linha:
  as linhas com o botão Editar seguem com 56 px (é a segunda exceção).
- **Detalhes da cobrança.** A janela usa o `UiDetail stacked`. As duas regras de `dt`/`dd` saíram do `workspace.css`, e
  a grade (`.ods-payment-summary`, `.ods-payment-details`) ficou. O "—" vale também para a forma de pagamento
  desconhecida.
- **Superfície.** Os anéis e as divisórias passaram a usar `ring-surface`/`border-surface`. No tema claro, nada muda.
- **Comentários.** Os do `UiInput`, do `UiFilterMenu` e do `UiDateInput` foram reescritos.
- **Vitrine.** `resources/js/Pages/Dev/Ui.vue` ganhou as linhas `divided` (IPv4 com o Copiar e a fila com a bolinha) no
  cartão de detalhes.
- **Documentos.** `docs/design-system.md` ganhou as formas `divided` e `stacked` na cobrança, na linha "Lista de
  detalhes". `docs/superadmin.md` registra a situação das integrações em Integrações e o `actionTone` e o
  `ActivitySentence` no Log de atividades.

**Verificações executadas**
- `vue_tsc`, `eslint` e `build` passaram depois da última mudança no frontend.
- `php_tests` teve 842 testes aprovados, 1 ignorado e 13.847 asserções.
- `pint` passou nos 543 arquivos.
- Nenhum arquivo PHP, rota, prop do Inertia, permissão ou regra de negócio mudou.

**Para decidir**

- **Limite de cor do `ResourceCard`.** CPU, memória e disco do Dashboard ficam em aviso a partir de 75% e em perigo a
  partir de 90%. O consumo valor/limite (`usageTone`) usa 70% e 90%. Unificar muda quando o cartão fica amarelo.
- **Bolha sobre ícone.** O sino tem 18 px em ultramar e a Ajuda tem 20 px em nanquim, os dois em `text-[11px]`. Unir as
  duas segue pendente da escolha do tamanho.
- **Linhas rótulo/valor ainda à mão.** Seguem assim a grade `auto 1fr` do registro da revisão (`ReviewDrawer.vue`), a
  grade com a coluna do rótulo da verificação de documento (`Pages/Verify.vue`), as frases do carimbo e do selo em
  `Proofs/ProofStatus.vue` e os números da conta (`Accounts/Show.vue`). As linhas com divisória deixaram de ser
  pendência.
- **Fechar das janelas.** O X do `UiModal`, do `UiDrawer`, do sino, da Ajuda e do toast usa a mesma marcação à mão, com
  três tamanhos (24/40, 20/32 e 18/26). Um botão de fechar do kit pede escolher se o do painel lateral segue menor.
- Seguem as pendências anteriores:
  - os valores de 26 px no Plano e cobrança;
  - a ação principal "Ações ▾" do cabeçalho da conta e o cabeçalho de detalhe do app;
  - o contraste do ink-500 em texto de 12 px;
  - os raios `xl/2xl/3xl` do Tailwind (Chat e `UiTextarea pill`);
  - as sombras do Chat em `rgba`;
  - os vazios de uma linha nos cartões do Superadmin;
  - a medição da referência do assistente com `count_tokens`.

### Revisão de 25/11/2026 08:22

**Status: íntegro.** Revisão feita pelo código (classes, componentes, estados e textos), sem medição em navegador a
390 px e 1534 × 694. As mudanças trocam marcação por componentes com as mesmas medidas e não mudam a disposição das telas.

**O que foi conferido.** Os 50 componentes do kit, `StatCard`, `ResourceCard`, `ViewPills`, `SearchInput`,
`ConfirmDialog`, os tokens (`tokens.css`, `theme.css`, `tokens.json`), `app.css`, `workspace.css`, `lib/format.ts`,
`lib/tooltip.ts`, `lib/tones.ts` e a vitrine. Buscas em `resources/js` não acharam hex solto (só o "G" do `GoogleIcon`,
que é exceção), `bg-[#…]`, `cursor-pointer`, `focus:`/`focus-visible:`/`outline-none` em classe, `title` como dica, ícone
fora da escala `IconSize`, círculo de ícone escrito à mão nem ⋮ fora do `UiRowMenu`. Todos os componentes do kit têm uso
e comentário no topo.

**Achados**

1. **Barra de progresso e de consumo copiada em 5 lugares**, cada uma com a sua altura, o seu trilho e o seu limite de
   cor: situação do envelope (`ui/UiStatus.vue`, 4 px), envio em massa em andamento (`Pages/Batches/Show.vue`, 8 px com
   trilho ink-050, a única com `progressbar`), cartões de uso da conta (`Superadmin/UsageMeter.vue`), resumo da conta no
   Atendimento (`Superadmin/WhatsApp/WaAccountSummary.vue`) e orçamento das jornadas (`Superadmin/WhatsApp/WaJourneys.vue`).
   O limite 70% aviso / 90% perigo estava repetido em `UsageMeter` e `WaAccountSummary`.
2. **Contador em pílula copiado e diferente entre o app e o Superadmin**: o "Aguardando você" do menu do app
   (`Layouts/AppLayout.vue`, duas cópias, 16 px de altura, sem `tabular-nums`) em névoa e ultramar; as conversas
   aguardando a equipe do menu do Superadmin (`Superadmin/supportNav.ts`) em Luz com texto Nanquim e, no menu
   recolhido, um ponto Luz com anel Nanquim, sobra da época do menu escuro (o menu do Superadmin é o mesmo menu claro do
   app, regra de 22/11/2026); a contagem das abas de página (`ui/UiPageTabs.vue`) e as não lidas do Chat
   (`Superadmin/WhatsApp/WaChat.vue`), esta só com o número para o leitor de tela.
3. **Código morto no menu do app**: o contador dos subitens (`NavChild.count`) não recebia valor em lugar nenhum.
4. **Mapa repetido na mesma tela**: o tom da linha sem envelope do envio em massa escrito duas vezes (celular e
   computador) em `Pages/Batches/Show.vue`.
5. **Comentário desatualizado**: o `UiStepper` dizia "a atual em 500"; o código usa 600 em ultramar.

**Correções**

- Novo `resources/js/Components/ui/UiProgress.vue`, com `usageTone` em `resources/js/lib/tones.ts`; as 5 barras
  trocadas. As alturas de cada tela ficaram (sm, md e lg); o envio em massa passou ao trilho ink-100 dos demais e
  continua `progressbar` ("Enviando", com o valor); as outras são decorativas, porque o número está escrito ao lado;
  "Ilimitado" e "Não incluído" do `UsageMeter` usam `value: null` (trilho claro, sem preenchimento, como antes).
- Novo `resources/js/Components/ui/UiCount.vue`; trocados os contadores do menu do app, do menu do Superadmin (agora
  iguais aos do app: névoa e ultramar, ponto ultramar no menu recolhido, "99+" acima de 99), das abas de página
  (`neutral`, na cor da aba) e das não lidas do Chat (`selo`, com "mensagens não lidas" em `sr-only`). Os contadores
  passam a 20 px de altura e com o milhar com ponto.
- Removido o contador morto dos subitens do menu do app; `rowTone` único em `Pages/Batches/Show.vue`; comentário do
  `UiStepper` corrigido.
- Vitrine (`resources/js/Pages/Dev/Ui.vue`): o `UiCount` nos três tons e com `max`, e o `UiProgress` com o
  `usageTone`, sem medida e como progressbar.
- Documentos: `docs/design-system.md` (linhas Barra de progresso e Contador; a regra de ícone em fundo escuro não cita
  mais o menu do Superadmin) e `docs/superadmin.md` (o contador do Atendimento no menu).

**Verificações executadas**: `vue_tsc`, `eslint` e `build` passando depois da última mudança no frontend; `php_tests`
com 853 testes passando, 1 ignorado e 14.218 asserções; `pint` com 549 arquivos passando. Nenhum arquivo PHP, rota, prop
do Inertia ou regra de negócio mudou.

**Para decidir**

- **Bolha sobre ícone**: o sino (`Notifications/NotificationBell.vue`, 18 px em ultramar) e o botão da Ajuda
  (`Support/HelpFab.vue`, 20 px em Nanquim, porque o botão é ultramar) repetem a bolha com o `badgeLabel` e o texto de
  11 px (`text-[11px]`, fora da escala de 12 px). Uni-las numa forma `overlay` do `UiCount` pede escolher um tamanho e o
  texto de 12 px num círculo de 18 a 20 px.
- **Linhas rótulo/valor ainda à mão**: a grade `auto 1fr` do registro da revisão (`Superadmin/Reviews/ReviewDrawer.vue`),
  as linhas com divisória da verificação de documento (`Pages/Verify.vue`) e os números da conta
  (`Pages/Superadmin/Accounts/Show.vue`, valor em `font-display`) são variações que o `UiDetail` não tem; seguem junto da
  terceira forma (linhas com divisória do Sistema e da VPS) já registrada em 20/11/2026.
- **Valores de 26 px no Plano e cobrança** (`xl:text-[26px]` nos preços de `Pages/Settings/Plan.vue`): entre o 24 e o 30
  da escala de números grandes; trocar muda o desenho dos cartões de plano e fica para a revisão "App dos clientes".
- Seguem as da revisão anterior: a ação principal "Ações ▾" do cabeçalho da conta, o contraste do ink-500 em texto de
  12 px, os raios `xl/2xl/3xl` do Tailwind (Chat e `UiTextarea pill`), as sombras do Chat em `rgba` e a medição da
  referência do assistente com `count_tokens`.

### Revisão de 22/11/2026 22:24

**Achado e correção.** A agenda em `resources/js/Components/Superadmin/WhatsApp/WaChatContacts.vue` repetia o círculo de ícone nas ações Novo contato e Conversar com um número fora da agenda. As duas ações passaram a usar `resources/js/Components/ui/UiIconAvatar.vue` com `tone="selo"`. O círculo mantém 40 px, o ícone branco mantém 20 px e o texto ao lado dá nome ao botão. A variante está na vitrine `resources/js/Pages/Dev/Ui.vue` e em `docs/design-system.md`.

**Verificações.** A busca em `resources/js` identificou os consumidores de `UiIconAvatar`. `vue_tsc`, `eslint` e `build` passaram após a alteração. A conferência de dimensões foi feita pelo código, sem medição em navegador a 390 px ou 1534 × 694.

**Seleção por teclado e leitor de tela.** Em `resources/js/Components/ui/UiSelect.vue`, a lista agora recebe o rótulo externo usado pela paginação. Ao abrir, o destaque começa em uma opção habilitada. Se a lista mudar, Enter ignora uma opção removida, e o campo só anuncia uma opção ativa existente e habilitada. Desabilitar o campo fecha a lista e impede a escolha pelo mouse. A busca pelos usos do componente confirmou que sua API pública foi preservada. A análise de tipos, o lint e o build passaram.

**Calendário e nome do destinatário.** Em `resources/js/Components/ui/UiDateInput.vue`, desabilitar o campo fecha o calendário e impede a escolha de uma data pelo painel. O botão referencia o diálogo apenas enquanto ele existe. Em `resources/js/Components/ui/UiAutocomplete.vue`, o campo aplica `required` ao input quando a tela exige o nome. O nome opcional de um modelo continua opcional. Ambos os componentes têm exemplos em `resources/js/Pages/Dev/Ui.vue`.

**Menus.** Em `resources/js/Components/ui/UiDropdown.vue`, o botão de abertura agora informa `aria-controls` apenas enquanto o menu está presente. O ajuste alcança os filtros, as ações de linha e o perfil.

**Verificações adicionais.** A suíte PHP passou com 840 testes aprovados, um ignorado e 14.035 asserções. O Pint passou nos 547 arquivos.

**Status de integridade dos itens corrigidos.** Íntegro por inspeção de código. Após a última alteração no menu, `vue_tsc`, `eslint` e `build` passaram novamente. Os resultados de `php_tests` e `pint` estão registrados acima. A avaliação de responsividade se limita às regras de layout no código.

**Para decidir.** A adoção do tom Selo preserva o desenho existente da agenda. As decisões de produto pendentes estão registradas nas revisões anteriores.

### Revisão de 20/11/2026 20:17

**Status: íntegro.** Revisão feita pelo código (classes, componentes, estados e textos), sem medição em navegador a
390 px e 1534 × 694; nenhuma mudança alterou a disposição das telas.

**Achados**

1. Padrões repetidos fora do kit:
   - a grade de detalhes com o rótulo em cima e o valor embaixo (`<div><dt class="text-xs text-ink-700">…</dt><dd>…`)
     copiada em cerca de 40 linhas de 6 arquivos: aba Detalhes e resumo do histórico do envelope
     (`Pages/Envelopes/Show.vue`), dados de cobrança do pagamento (`Pages/Settings/Checkout.vue`), certificado do selo
     (`Superadmin/Proofs/SealCertificatePanel.vue`), modelo do WhatsApp (`Superadmin/WhatsApp/WaTemplates.vue`) e GitHub
     e FreeTSA (`Pages/Superadmin/Integrations.vue`), com o rótulo ora em 14 px, ora em 12 px;
   - o mapa situação → cor da cobrança e da assinatura reescrito em `Pages/Settings/Plan.vue`, igual ao `billingTone` do
     Superadmin para as cobranças e diferente dele para a assinatura (cancelada em azul no app, neutra no Superadmin);
   - a cor do ícone do `UiAlert` num mapa próprio, cópia do `TONE_TEXT`;
   - a bolinha de situação dos serviços e integrações do Dashboard (`Superadmin/SystemPanel.vue`) num mapa próprio, com o
     desligado em ink-300 (1,7:1, o tom que a regra proíbe em ícone que informa algo) e sem dizer a situação ao leitor
     de tela quando a linha não traz o texto (Banco de dados "pgsql" só com a bolinha verde).
2. APIs incoerentes no kit: o `tone` do `StatCard` usava `default` e `muted`, nomes que nenhum outro componente usa
   (`neutral` em todos); o `UiAutocomplete` não aceitava `help`, como os outros campos, e realçava a opção ativa em
   ink-050, enquanto `UiSelect` e `UiDropdown` usam a névoa (`surface-tint`).
3. Comentário de topo faltando em `UiDataTable`, `UiPagination`, `UiBulkBar`, `UiMetricCard`, `UiNavGroup` e
   `UiSearchError`; o do `UiRowMenu` não dizia os tamanhos de cada forma.
4. Tipografia e tokens: a pílula (`UiBadge`) em 600, com o design system, o handoff da identidade v2 e o próprio
   comentário dizendo 12 px em 700; peso 650 (fora da escala 400/500/600/700) no título da página do app e do
   Superadmin, no rótulo do botão Menu e no nome da conta do menu lateral (`workspace.css`); o número dos indicadores
   (`.ods-metric-value`) sem `font-display`; `--shadow-sm` do tema com `rgba(14, 19, 47, …)` escrito à mão; a data
   "Atualizado" do modelo do WhatsApp com a barra " | ", que é só de tabela.
5. Vitrine sem a grade de detalhes, o tom neutro do indicador, o `ResourceCard`, as abas de página, a tabela com
   ordenação e o cabeçalho de página com a ação principal.
6. Fora da interface, mas travando a suíte: 4 testes de `SupportAssistantTest` falhavam por um motivo que nada desta
   revisão toca (a falha depende só dos arquivos gerados e do limite, sem alteração aqui): a referência do produto regenerada (`resources/assistant/referencia`, 228.891 caracteres) passou do
   `REFERENCE_INLINE_CHARS` de 200 mil; com isso o assistente do WhatsApp em produção caía sozinho para "só o mapa".

**Correções**

- `ui/UiDetail.vue` ganhou `stacked` (rótulo de 12 px em grafite em cima, valor embaixo, quebrando onde precisar); as
  cópias dos 6 arquivos foram trocadas, com os dados técnicos em `font-medium tabular-nums` no próprio conteúdo. O rótulo
  da aba Detalhes do envelope e do pagamento passou de 14 para 12 px, como nos demais; o ícone do hash, de 18 para 16
  (texto de 12 px).
- `billingTone` mudou de `Superadmin/paymentActions.ts` para `resources/js/lib/tones.ts` e serve a Cobranças, à conta do
  Superadmin e a Plano e cobrança (a assinatura cancelada agora neutra também no app; o "Cancelada" do cancelamento em
  vigor segue em aviso).
- `UiAlert` com o `TONE_TEXT`; `SystemPanel` com o `TONE_DOT` (desligado em ink-500) e a situação em `sr-only`
  ("funcionando", "pede atenção", "com falha", "desligado").
- `StatCard`: `tone` com os nomes do kit (`neutral` no lugar de `muted`, sem tom no lugar de `default`), trocado nos 8
  arquivos que usavam (Envio em massa, Atividades, Cobranças, Dashboard, Revisões de IA, SMS, usuário, WhatsApp).
- `UiAutocomplete` com `help` (no aria-describedby por `fieldDescription`) e o realce névoa.
- Comentários de topo escritos nos 6 componentes e o do `UiRowMenu` refeito.
- `UiBadge` em `font-bold` (12/700); o peso 650 virou 600 (o título da página volta ao 600 de `.ods-page-title`);
  `.ods-metric-value` com `font-display`; `--shadow-sm` com `color-mix` do nanquim; "Atualizado" com `formatDateTime`.
- Vitrine (`Pages/Dev/Ui.vue`): `UiPageHeader` com a ação principal, grade de detalhes `stacked`, `StatCard` sem tom e
  `neutral`, `ResourceCard` com o minigráfico e um cartão "Listagem" com `UiPageTabs`, `UiDataTable`, `UiSortHeader`,
  avatar, pílula repetida sob o nome no celular e o `UiRowMenu` da linha.
- `REFERENCE_INLINE_CHARS` (`app/Services/WhatsApp/SupportAssistant.php`) subiu para 300 mil caracteres, pela regra do
  próprio comentário: na proporção medida em 13/11/2026 (~2,3 caracteres por token), a referência atual dá ~99,5 mil
  tokens (~112 mil no prompt inteiro) e o novo limite, ~143 mil, abaixo dos 200 mil tokens indicados pela Anthropic.
- Documentos atualizados: `docs/design-system.md` (lista de detalhes, indicador e `billingTone`),
  `docs/interface/painel-superadmin.md` (onde fica o `billingTone`), `docs/integracoes/whatsapp.md` e
  `docs/estrategia-suporte-ia.md` (o novo limite).

**Verificações executadas**: `vue_tsc`, `eslint` e `build` passando depois da última mudança no frontend; `pint` com
546 arquivos passando; `php_tests` com 825 testes passando, 1 ignorado e 13.852 asserções (antes da correção do limite,
4 falhas em `SupportAssistantTest`, todas do item 6).

**Para decidir**

- **Medir a referência com `count_tokens`**: o limite de 300 mil é estimativa pela proporção de 13/11/2026; medir o
  prompt com a referência atual confirma o número e o custo de gravar o cache (perto de US$ 0,36 com 70 mil tokens).
- **Vazio de uma linha nos cartões do Superadmin**: "Nenhum job com falha", "Nenhuma prova pendente", "Nenhum erro
  registrado no log", "Nenhuma troca de versão", "Nenhuma rota carregada", "Nenhuma etapa ainda", "Nenhuma alteração
  feita pelo painel" e o cadastro parado da Origem usam só a frase, cada um com um recuo (`px-4 py-5`, `p-5`, `py-8
  text-center`...). Virar `UiEmptyState compact` (com o ícone) ou uma variação só de texto no kit depende de decidir a
  densidade do painel.
- **Linhas rótulo/valor com divisória** (`dl` com `divide-y` e `px-5 py-2.5`, valor cortado com dica) no Sistema do
  Dashboard e na VPS: um terceiro formato do `UiDetail`, com ações na linha (copiar, editar), a decidir junto com a
  revisão "Painel Superadmin".
- **Sombras do Chat** (`WaChatThread.vue`, `shadow-[0_1px_0.5px_rgba(14,19,47,0.13)]`) e o véu da câmera do documento
  pessoal (`IdDocumentCapture.vue`, `rgba(14, 19, 47, 0.66)`): o nanquim em `rgba` escrito à mão. O do Chat fica para a
  revisão "Atendimento"; o da câmera não muda sem nova decisão (regra do documento pessoal).
- Seguem as da revisão anterior: a ação principal "Ações ▾" do cabeçalho da conta (o `DetailHeader` já existe no
  Superadmin; no app, envelope e envio em massa montam o cabeçalho à mão), o contraste do ink-500 em texto de 12 px e
  os raios `xl/2xl/3xl` do Tailwind (Chat e `UiTextarea pill`).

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
