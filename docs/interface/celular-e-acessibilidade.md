# Celular e acessibilidade

Área `ui.access` das Revisões de IA (Superadmin › Revisões de IA › Interface; ver `docs/interface/README.md`). Revisão de
interface (UI/UX) transversal ao produto: usar o ODSign só pelo teclado (Tab, Shift+Tab, Enter, Esc), por um leitor de
tela e no celular de 390 px, em todas as áreas (app, Superadmin, assinatura e acesso), além do computador (1534 × 694
sem cortes). As regras estão no `CLAUDE.md` (Celular, Foco, Cursor, Tooltips).

## O que a área cobre

- **Layouts**: `resources/js/Layouts/AppLayout.vue`, `SuperadminLayout.vue`, `SettingsLayout.vue`, `FocusLayout.vue` e
  `AuthLayout.vue` (menu lateral aberto e recolhido, menu do celular em tela cheia, busca do celular, cabeçalho, rodapé).
- **Composables**: `resources/js/composables/useMobileNav.ts` (menu do celular), `useSidebar.ts` (menu recolhido e os
  botões de recolher e expandir), `useDialogFocus.ts` (foco das janelas e gavetas), `useFeature.ts`, `useCountdown.ts`.
- **Kit** em `resources/js/Components/ui` (todos os componentes) e quem os usa; o sino (`Components/Notifications/NotificationBell.vue`)
  e o menu do usuário (`Components/UserMenu.vue`) do cabeçalho.
- **Estilos e dicas**: `resources/css/app.css` (foco, cursor, `.ods-table`, movimento reduzido, área de toque, "Pular
  para o conteúdo") e `resources/js/lib/tooltip.ts`;
  avisos em `resources/js/lib/toast.ts`.

## Padrões e componentes adotados

| Padrão | Componente | Regra |
|---|---|---|
| Foco | `resources/css/app.css` | halo único de 2 px accent-100, sem `focus:`/`outline-none` nos componentes; os alvos que não são controles (`<main tabindex="-1">`, janela e gaveta que recebem o foco ao abrir) ficam sem o halo |
| Pular para o conteúdo | `Components/ui/UiSkipLink.vue` (novo) + `.ods-skip` (`app.css`) | primeiro item do Tab no `AppLayout` e no `SuperadminLayout`, escondido até o foco; leva ao `<main id="conteudo" tabindex="-1">` |
| Menu do celular | `composables/useMobileNav.ts` + os dois layouts (`Layouts/WorkspaceLayout.vue`) | ao abrir, o foco entra no primeiro item; o conteúdo, o rodapé, o aviso de comunicações e a camada `overlays` (o botão da Ajuda, que fica atrás do menu) ficam `inert` (o cabeçalho, com o fechar, segue no Tab); Esc fecha e devolve o foco ao botão; fechou por outro painel ou navegação com o foco dentro, o foco volta ao botão |
| Foco do botão que fica indisponível | `Components/ui/UiButton.vue` + `focusNear` e `tabbables` (`composables/useDialogFocus.ts`) | com `loading`, o foco volta ao botão quando a resposta chega (se nada mais o pegou); desabilitado por um instante, o foco vai ao controle seguinte e volta quando o botão se libera; desabilitado de vez, fica no seguinte (dentro da janela). O mesmo à mão na paginação (`UiPagination`) e no tamanho do texto (`WorkspaceAppearance`) |
| Nome dos grupos | `Components/ui/UiTabs.vue` (`label` obrigatório), `UiRadio` com `aria-labelledby` | toda lista de abas e todo grupo de opções com nome para o leitor de tela |
| Controle fora do kit dentro do `UiField` | `Components/Superadmin/LogoUpload.vue` (`id`), `Superadmin/Proofs/SealCertificatePanel.vue` | o `for` do `UiField` aponta o controle, que leva a ajuda e o erro em aria-describedby (`fieldDescription` ou `<id>-help`/`<id>-error`) |
| Menu recolhido | `useSidebar.ts` + layouts | nome de cada ícone para o leitor de tela (no Superadmin, `sr-only` no lugar do `aria-label`, para o número de conversas aguardando do Atendimento continuar no nome); "Voltar ao app" é link |
| Área de toque | `.ods-hit` (`app.css`) | 40 × 40 centrado nos controles de 32 px, sem mudar o desenho: `UiButton` sm e `link`, `UiSelect` sm, `UiPills`, `UiFilterMenu pill`, `UiChip`, `UiPagination`, `UiSwitch`, `UiCheckbox` sem texto, `UiSegmented` (sm e md), `UiSortHeader`, `UiBackLink`, `UiBulkBar` (Limpar seleção), `UiCopyField` (abrir), toast, sino, remover dos recentes da busca e o ⓘ |
| Toque com vizinhos colados | `Components/Notifications/NotificationItem.vue`, `resources/css/workspace.css` (`pointer: coarse`) | lida e excluir do aviso (o arquivar virou Excluir em 02/12/2026) e mês/ano do calendário (`UiDateInput`) com 40 px só na tela de toque; com o mouse, o desenho de antes |
| Nome e descrição dos controles com rótulo | `Components/ui/UiSwitch.vue`, `UiCheckbox.vue`, `UiRadio.vue` | o nome é só o rótulo (`aria-labelledby`) e a `description` vai por `aria-describedby` (antes era lida duas vezes) |
| Código do país do celular | `Components/ui/UiPhoneInput.vue` | "Brasil (+55). Para outro país, comece com +" também em `sr-only`, na descrição do campo (o "+55" é visual e a dica só abre com o mouse) |
| Escolher na lista com o mouse | `GlobalSearch`, `SuperadminSearch`, `Superadmin/RemotePicker`, `WaChatComposer` (como no `UiAutocomplete`) | `@mousedown.prevent` (o campo não perde o foco) e a escolha no `@click`, que também chega pelo leitor de tela; opções com 40 px no `RemotePicker` |
| Janela da Ajuda no celular | `Components/Support/ChatWindow.vue` + `trapTabWithin` (`composables/useDialogFocus.ts`) | na tela cheia do celular, `aria-modal`, o foco entra no painel ao abrir (sem abrir o teclado), o Tab gira dentro e, ao fechar, volta ao botão flutuante (`HelpPanel`, depois da renderização) |
| Região principal | `Layouts/FocusLayout.vue`, `Pages/Auth/Signup.vue` | Preparar com `<main id="conteudo" tabindex="-1">`, como o app, o Superadmin, a assinatura e o acesso; as etapas 2 e 3 do cadastro também num `<main>` (só a primeira tinha) |
| ⓘ ao lado do rótulo | `Components/ui/UiInfoTip.vue` (novo) | o ícone de 16 com a explicação no `UiTooltip`, área de toque de 40 e o nome em `label` (Preparar: Papel, Forma de autenticação, Código de acesso) |
| Dica | `lib/tooltip.ts` (`v-tooltip`) e `Components/ui/UiTooltip.vue` | Esc fecha com o foco em qualquer lugar (WCAG 1.4.13); a dica que só repete o nome do controle não vira descrição; aberta pelo foco, a `v-tooltip` descreve o controle focado, também quando a diretiva está num invólucro (campos sobre o PDF da assinatura); no `UiTooltip`, o texto também em `sr-only` ligado ao controle por aria-describedby (o motivo do botão desabilitado é lido); o cursor "não permitido" do invólucro vem do `app.css` (`data-disabled-hint`) |
| Avisos rápidos | `Components/ui/UiToaster.vue` + `lib/toast.ts` (`hold`/`release`) + `.ods-toaster` (`app.css`) | uma região viva só (`aria-live="polite"`), "Erro:" em `sr-only` no aviso de erro, o tempo parado com o mouse ou o foco no aviso (o "Desfazer" pelo teclado não some no meio, WCAG 2.2.1; exclusões não têm Desfazer desde 02/12/2026); acima das barras fixas de baixo: ações em lote (`--ods-selection-height`, do `UiBulkBar`), barra do Assinar (`Pages/Signing/Show.vue`) e barra do fluxo de Preparar no celular (`Layouts/FocusLayout.vue`), as duas por `--ods-bottom-bar` |
| Carregando | `Components/ui/UiSpinner.vue` | `role="status"` com o texto em `sr-only` (o `aria-label` numa região vazia não era anunciado); `decorative` quando o texto ao lado já diz o que carrega: só o anel `aria-hidden`, e a região viva (`role="status"`) fica no texto, em quem usa |
| Limite de caracteres | `Components/ui/UiInput.vue`, `UiTextarea.vue` (`counter`) | a contagem "12/80" é visual (`aria-hidden`); "Até 80 caracteres." em `sr-only` na descrição do campo (`<id>-limite`) |
| Campos sobre o PDF da assinatura | `Pages/Signing/Show.vue` | assinatura e rubrica preenchidas dizem "Assinatura aplicada. Trocar a assinatura" (antes, "Assinar aqui" mesmo feitas); contorno dos campos de texto opcionais ou preenchidos em `ink-500` (o `ink-300` ficava abaixo dos 3:1 de um controle) |
| Recentes da busca | `Components/GlobalSearch.vue` | Delete tira o recente ativo (`aria-keyshortcuts`); o ✕ segue para o mouse, fora do Tab |
| Seletor de conta do menu | `Layouts/WorkspaceLayout.vue` | aberto, o nome é o texto visível (a conta e o papel, "Administrador"); recolhido, o `aria-label` com o nome da conta |
| Lista de opções | `Components/ui/UiSelect.vue` | a lista cabe na tela (no máximo a largura da tela menos 16 px, volta para a esquerda quando passaria da borda; no celular as opções quebram a linha) |
| Filtro em chip | `Components/ui/UiFilterMenu.vue` | o botão diz a escolha e o filtro ("Últimos 6 meses, Período") |
| Busca do celular | `AppLayout`/`SuperadminLayout` | o botão com `aria-controls="busca-celular"` e o nome "Fechar a pesquisa" quando aberta |
| Painel do sino | `Components/Notifications/NotificationBell.vue` | Shift+Tab no primeiro item volta ao sino; Tab no último fecha e devolve o foco ao sino (o painel fica no fim do `<body>`) |
| Movimento reduzido | `app.css` | com `prefers-reduced-motion`, transições e animações instantâneas no app todo; o spinner segue girando, mais devagar |
| Janelas e gavetas | `UiModal`, `UiDrawer`, `useDialogFocus` (revisão "Componentes e design system") | Esc, foco preso e devolvido, folha no celular, rodapé [Cancelar] [Principal] (conferido) |
| Celular | `CLAUDE.md` › Celular | grades com `grid-cols-1` na base, tabelas no `UiDataTable` (`relative overflow-x-auto`), rolagem lateral só em container `relative` (agora também no `UiPills`) |

## Integridade

### Revisão de 27/11/2026 23:02

**Status: íntegro.** Revisão por código dos layouts (`AppLayout`, `SuperadminLayout`, `WorkspaceLayout`, `SettingsLayout`,
`FocusLayout`, `AuthLayout`), de todo o kit (`Components/ui`), de `useMobileNav`, `useSidebar`, `useDialogFocus`,
`useAnchoredPopover`, `useRemoteSearch`, `useWorkspaceAppearance`, `app.css`, `workspace.css` e `lib/tooltip.ts`, do
cabeçalho (sino, busca global e do Superadmin, menu do usuário, aparência) e das telas que usam o kit, com atenção à
assinatura (`Pages/Signing/Show.vue`), ao cadastro e às buscas remotas.

**Achados**

1. Leitor de tela:
   - o `UiSpinner` é sempre uma região viva com "Carregando...": ao lado de um texto que já dizia o que carregava, o
     leitor lia duas vezes ("Carregando... Pesquisando…", "Aguardando Aguardando pagamento") e, em quatro lugares, havia
     uma região viva dentro de outra ("Finalizando a sua assinatura…", "Buscando usuários…", o carregar da revisão de IA, o
     Pix aguardando). Uma tela já escondia o spinner à mão (`aria-hidden` no "digitando" da Ajuda);
   - "Pesquisando…", "Buscando…" e "Nenhum resultado" das buscas (global, do Superadmin e o `RemotePicker`) apareciam sem
     ser anunciados;
   - na assinatura, os campos de assinatura e de rubrica seguiam com o nome "Assinar aqui"/"Rubricar aqui" depois de
     preenchidos (o `aria-label` encobria a imagem "Assinatura aplicada");
   - o seletor de conta do menu lateral tinha o `aria-label` com só o nome da conta: o papel exibido embaixo
     ("Administrador", "Administração da plataforma") não chegava ao leitor de tela;
   - o limite de caracteres dos campos com `counter` (`UiInput`, `UiTextarea`) era só visual ("12/80");
   - as etapas 2 e 3 do cadastro sem região principal (`<main>`).
2. Teclado: o ✕ que tira um item dos recentes da busca global só funcionava com o mouse (fica fora do Tab, dentro da
   lista).
3. Celular e contraste:
   - os avisos rápidos ficavam fixos a 16 px da base e cobriam, por 6 a 8 s, a barra do **Assinar**, a barra do fluxo de
     Preparar no celular e a faixa das ações em lote (o erro e o "Desfazer" caíam por cima da ação principal; o botão da
     Ajuda já subia acima da faixa de seleção);
   - os campos de texto opcionais ou preenchidos sobre o PDF da assinatura com o contorno em `ink-300` (cerca de 1,8:1,
     abaixo dos 3:1 de um controle).

**Correções**

- `Components/ui/UiSpinner.vue`: `decorative` (só o anel, `aria-hidden`, sem região viva própria). Usado com a região
  viva no texto (`role="status"` em quem usa) em `GlobalSearch`, `Superadmin/SuperadminSearch`, `Superadmin/RemotePicker`
  (as duas formas, com a dica também anunciada), `Superadmin/CouponUsesDrawer`, `Superadmin/FeatureOverridesDrawer`,
  `Superadmin/Reviews/ReviewDrawer`, `Superadmin/Reviews/ReviewQueue`, `Pages/Settings/Checkout.vue` (Pix),
  `Pages/Superadmin/Integrations.vue` (teste da FreeTSA), `Pages/Superadmin/Team/Index.vue`, `Pages/Signing/Show.vue`
  (Finalizando) e `Support/ChatThread.vue` (no lugar do `aria-hidden` à mão). Spinner sozinho, dentro de botão com nome
  próprio (fila de revisões, foto do perfil) ou no `loading` do `UiButton` segue como estava.
- `resources/css/app.css`: `.ods-toaster`, a distância da base pela maior barra fixa (`--ods-selection-height` do
  `UiBulkBar` ou `--ods-bottom-bar`); `UiToaster` com ela; `Pages/Signing/Show.vue` define `--ods-bottom-bar` com a
  altura medida da barra e `Layouts/FocusLayout.vue` com a da barra do celular (só abaixo de 640 px e com ações).
- `Pages/Signing/Show.vue`: nome "Assinatura aplicada. Trocar a assinatura" (ou "Rubrica aplicada. Trocar a rubrica";
  sem o "Trocar" quando o toque não troca) e o contorno dos campos de texto em `ink-500`.
- `Layouts/WorkspaceLayout.vue`: o `aria-label` do seletor de conta só no menu recolhido.
- `UiInput` e `UiTextarea`: a contagem `aria-hidden` e "Até N caracteres." em `sr-only`, ligada ao campo por
  aria-describedby (`<id>-limite`).
- `Components/GlobalSearch.vue`: Delete tira o recente ativo, com `aria-keyshortcuts="Delete"` nas opções dos recentes.
- `Pages/Auth/Signup.vue`: etapas 2 e 3 num `<main>`.
- Documentação: `docs/design-system.md` (Input, Toast e Loader) e `docs/interface/componentes-e-design-system.md`
  (Toast e Carregando).

Conferido e já de acordo (sem mudança): "Pular para o conteúdo" e `inert` com o menu do celular; o foco do menu do
celular, do sino, das janelas e gavetas (Esc, foco preso e devolvido, folha no celular); `UiDropdown`, `UiSelect`,
`UiAutocomplete`, `UiDateInput`, período dos envelopes, `UiSegmented` e `UiTabs` pelo teclado; nomes de todos os botões
só de ícone; `alt` em todas as imagens; nenhum `title` como dica, `focus:`, `outline-none` nem `cursor-pointer`; nenhum
texto em `ink-300` ou `ink-400`; rolagem lateral só em `relative overflow-x-auto`; grades de 2 colunas na base só em
indicadores e pares curtos; larguras mínimas de 12rem ao lado dos botões; linhas clicáveis com um botão na linha;
movimento reduzido global (também o pulso do botão da Ajuda).

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js` e `vite build` passaram durante e no fim do
trabalho. A conclusão roda todas outra vez (`php artisan test`, `vendor/bin/pint --test`). Nenhum arquivo PHP, rota,
prop do Inertia, permissão, texto jurídico nem regra de negócio mudou; nas câmeras da assinatura (documento pessoal e
selfie), nada mudou (a tela e as mensagens dependem de decisão). A leitura por voz e as medidas de 390 px e 1534 × 694
não foram feitas num navegador.

**Para decidir**

- **Abas sem painel ligado** (`UiTabs`): as abas não apontam o conteúdo (`aria-controls` e `role="tabpanel"`), que cada
  tela desenha. Ligar pede uma prop com o id do painel em cada uso (detalhe do envelope, conta e usuário do Superadmin,
  sino, adoção da assinatura): decidir se vale o padrão.
- **Região viva dentro de outra nas câmeras** (`Signing/IdDocumentCapture.vue`, `SelfieCapture.vue`): o "conferindo" tem
  `role="status"` em volta do spinner (que já é status). Mexer exige a decisão do documento pessoal (16/11/2026); com
  ela, basta o `decorative`.
- Seguem as das revisões anteriores: botão desabilitado fora do Tab (`aria-disabled`), "A+" e "A−" (WCAG 2.5.3), ícone do
  modo escuro fora dos Bootstrap Icons (o catálogo de `@/icons` segue sem `moon` e o gerador é somente leitura), "Ver
  todos" da busca global pelo teclado, anunciar a página nova, contraste do `ink-500`, rodapé em 10 px e "Guardar e
  fechar".

### Revisão de 25/11/2026 09:20

**Status: íntegro.** Revisão por código dos layouts (`AppLayout`, `SuperadminLayout`, `WorkspaceLayout`, `SettingsLayout`,
`FocusLayout`, `AuthLayout`), de todo o kit (`Components/ui`), de `useMobileNav`, `useSidebar`, `useDialogFocus`,
`useAnchoredPopover`, `app.css`, `workspace.css` e `lib/tooltip.ts`, e das telas que usam o kit (app, Superadmin,
assinatura e acesso).

**Achados**

1. Teclado e foco:
   - o `UiButton` focado que passava a `loading` (toda gravação) ou a `disabled` deixava o foco cair no início da página:
     depois de Salvar pelo teclado, o Tab recomeçava do "Pular para o conteúdo"; o mesmo em "Marcar todas como lidas"
     (sino e Notificações), em subir e descer documento de Preparar no topo ou no fim e no Reenviar do código;
   - o mesmo nos botões escritos à mão que se desabilitam pelo uso: Anterior e Próxima da paginação (`UiPagination`) na
     primeira e na última página, e Aumentar e Diminuir texto (`WorkspaceAppearance`) no limite;
   - com o menu do celular aberto, o botão da Ajuda (camada `overlays`) seguia no Tab, escondido atrás do menu (o foco
     chegava a um controle que não se via);
   - a ordem dos provedores de SMS (subir e descer) em botões escritos à mão, fora do `UiButton` do kit (regra "Botão só de
     ícone"), com a mesma perda de foco.
2. Leitor de tela:
   - nos campos sobre o PDF da assinatura, a dica ("Obrigatório", "Opcional" ou a instrução de quem enviou) estava na
     `v-tooltip` do invólucro: o aria-describedby ia para um `<div>` sem foco e nunca era lido;
   - Superadmin › Integrações › Anthropic: o grupo "Conexão usada" (`UiRadio`) sem nome, com um `<label>` do `UiField`
     sem campo a que se ligar;
   - Superadmin › Configurações gerais: Logotipo e Favicon (app e Superadmin) com o `<label>` solto e a ajuda e o erro
     fora do botão de envio; o arquivo do certificado do selo (Integrações) com a ajuda e o erro fora do campo;
   - abas (`UiTabs`) sem nome no detalhe da conta e do usuário (Superadmin), em Equipe › Adicionar e em Adotar sua
     assinatura.

**Correções**

- `composables/useDialogFocus.ts`: `tabbables(root)` (o filtro do foco preso, agora exportado) e `focusNear(el)` (o
  controle seguinte, ou o anterior, dentro da janela do botão).
- `Components/ui/UiButton.vue`: o foco perdido por `loading` volta ao botão quando a resposta chega, se nada mais o pegou
  (uma janela que abriu, um campo); desabilitado por um instante, o foco vai ao seguinte e volta quando o botão se libera;
  desabilitado de vez, fica no seguinte. Vale para todas as telas, sem mudar nenhum uso.
- `UiPagination` e `WorkspaceAppearance`: o foco passa ao outro botão do par quando o usado se desabilita.
- `Layouts/WorkspaceLayout.vue`: a camada `overlays` `inert` com o menu do celular aberto (janelas e o painel da Ajuda
  vão para o `<body>`; a Ajuda fecha quando o menu abre).
- `lib/tooltip.ts`: aberta pelo foco, a dica descreve o controle focado (o `focusin` traz o alvo); pelo mouse, o próprio
  elemento, como antes; ao fechar, tira só a própria referência do elemento certo.
- `Superadmin/Sms/SmsOverview.vue`: subir e descer pelo `UiButton variant="ghost" icon size="sm"` (ícone de 20).
- `Pages/Superadmin/Integrations.vue`: "Conexão usada" como título do grupo, ligado por `aria-labelledby`.
- `Superadmin/LogoUpload.vue` com `id` (o `for` do `UiField`; ajuda ou erro em aria-describedby) e
  `Pages/Superadmin/Settings/General.vue` com os quatro `for`/`id`; `Superadmin/Proofs/SealCertificatePanel.vue` com
  `fieldDescription` e `aria-invalid` no arquivo do certificado.
- `UiTabs` com `label` obrigatório (o vue-tsc barra abas sem nome) e os nomes "Seções da conta", "Seções do usuário",
  "Quem adicionar" e "Como fazer a assinatura".
- Documentação: `docs/design-system.md` (foco do botão indisponível, dica pelo foco, `label` das abas, ordem dos
  provedores de SMS no botão só de ícone) e `docs/interface/componentes-e-design-system.md` (abas, dica e foco do botão).

Conferido e já de acordo (sem mudança): "Pular para o conteúdo" e `inert` do conteúdo com o menu do celular; menu
recolhido com os nomes; `UiModal` e `UiDrawer` (todos com título, Esc, foco preso e devolvido, folha no celular);
`UiDropdown`, `UiSelect`, `UiAutocomplete`, `UiDateInput`, `UiSegmented` e `UiTabs` pelo teclado; toasts numa região
viva só; nenhum `title` como dica, `focus:`, `outline-none` nem `cursor-pointer` nos componentes; nenhum texto em
`ink-300` ou `ink-400`; rolagem lateral só em `relative overflow-x-auto`; grades de 2 colunas na base só em indicadores e
pares curtos (validade e CVV, versão atual e nova); botões só de ícone com nome; movimento reduzido global e nenhuma
rolagem suave fora de `lib/scroll.ts`.

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js` e `vite build` passaram durante e no fim do
trabalho. A conclusão roda todas outra vez (`php artisan test`, `vendor/bin/pint --test`). Nenhum arquivo PHP, rota,
prop do Inertia, permissão, texto jurídico nem regra de negócio mudou. A leitura por voz e as medidas de 390 px e
1534 × 694 não foram feitas num navegador.

**Para decidir**

- **Botão desabilitado fora do Tab** (desde 17/11/2026): o `UiButton` agora não perde o foco, mas o botão desabilitado
  segue fora do Tab (o motivo do `UiTooltip` só chega pelo leitor de tela). Trocar `disabled` por `aria-disabled` segue
  como decisão de padrão; com ele, o `loading` de um botão de envio precisaria barrar o Enter do formulário.
- **"A+" e "A−"** (`WorkspaceAppearance`): o nome ("Aumentar texto") não contém o texto visível (WCAG 2.5.3, quem usa
  comando de voz diz "A mais"). Mudar o desenho dos botões ou o nome é decisão de interface.
- Seguem as demais das revisões anteriores (ícone do modo escuro fora dos Bootstrap Icons, "Ver todos" da busca global,
  anunciar a página nova, contraste do `ink-500`, rodapé em 10 px, "Guardar e fechar").

### Revisão de 22/11/2026 23:26

**Navegação no celular.** No app e no Superadmin, o link «Pular para o conteúdo» continuava no percurso do Tab enquanto o menu tornava seu destino inerte. `resources/js/Layouts/WorkspaceLayout.vue` agora exibe `resources/js/Components/ui/UiSkipLink.vue` quando o conteúdo principal está disponível. Ao fechar o menu, o atalho volta a ser o primeiro link.

**Movimento reduzido.** Quatro telas pediam rolagem suave diretamente ao navegador, inclusive para quem havia escolhido reduzir movimento. `resources/js/lib/scroll.ts` consulta a preferência no momento da ação. Preparar (`resources/js/Pages/Envelopes/Prepare.vue`), assinatura (`resources/js/Pages/Signing/Show.vue`), Plano e cobrança (`resources/js/Pages/Settings/Plan.vue`) e conexão de SMS (`resources/js/Components/Superadmin/Sms/SmsConnection.vue`) usam a mesma função e preservam o alinhamento de cada destino.

**Status e verificações.** Correções aplicadas. `vue_tsc`, `eslint` e `build` passaram. A inspeção de foco, semântica e rolagem foi feita pelo código. A navegação com leitor de tela e as dimensões de 390 px e 1534 × 694 aguardam validação em navegador.

**Para decidir.** Estas duas correções seguem as regras vigentes. As decisões em aberto nas revisões anteriores permanecem registradas abaixo.

### Revisão de 20/11/2026 21:28

**Status: íntegro.** Revisão por código (layouts, kit, `useMobileNav`, `useSidebar`, `useDialogFocus`, `app.css`,
`workspace.css`, `lib/tooltip.ts` e as telas que usam o kit).

**Achados**

1. Teclado e foco:
   - a janela da Ajuda (`ChatWindow`) cobre a tela inteira no celular, mas era uma janela não modal: o Tab e o leitor de
     tela seguiam para a página escondida atrás, e o foco não entrava nela ao abrir (no celular o campo não recebe o
     foco, para o teclado não subir sozinho);
   - ao fechar a Ajuda no celular, o foco não voltava ao botão flutuante: ele ainda estava escondido (`max-sm:hidden`)
     no instante do `focus()`.
2. Leitor de tela:
   - `UiSwitch`, `UiCheckbox` e `UiRadio` com `description`: a descrição ficava dentro do `<label>` e entrava no nome do
     controle, além do aria-describedby (lida duas vezes);
   - `UiPhoneInput`: o "+55" é `aria-hidden` e a dica "Para outro país, comece com +" só abria com o mouse (nem o
     teclado nem o leitor de tela sabiam como digitar um número de outro país);
   - `UiStatus`: com mais de uma pessoa na vez, os nomes completos só apareciam na dica do mouse;
   - Preparar (`FocusLayout`) sem a região principal (`<main>`);
   - `UiCard` só com ações e sem título deixava um `<h3>` vazio;
   - busca global, busca do Superadmin, `RemotePicker` e respostas rápidas do Chat escolhiam a opção no `mousedown`: o
     acionamento pelo leitor de tela (que dispara `click`) não escolhia nada (o mesmo corrigido no `UiAutocomplete` na
     revisão anterior);
   - registro da revisão de IA (`ReviewDrawer`): a hora em branco a 30% sobre o nanquim (abaixo de 3:1), o "⎿" lido
     pelo leitor de tela e a área com rolagem própria fora do Tab.
3. Celular e toque:
   - "Limpar seleção" do `UiBulkBar` com 32 px de altura no celular (`workspace.css`) e sem a `.ods-hit`, embora o
     registro anterior a desse como aplicada;
   - lida e arquivar do aviso (`NotificationItem`) com 32 px na tela de toque;
   - mês e ano anterior e seguinte do calendário (`UiDateInput`) com 32 × 36 px também no toque;
   - `UiSegmented` md com 36 px de altura;
   - remover dos recentes da busca global com 24 px; opções do `RemotePicker` com 36 px.

**Correções**

- `composables/useDialogFocus.ts`: `trapTabWithin(el, e)` exportado (o mesmo cálculo do `UiModal` e do `UiDrawer`);
  `ChatWindow` com `aria-modal`, `tabindex="-1"`, foco no painel ao abrir e o Tab preso, só no celular (no computador a
  Ajuda continua ao lado da página); `HelpPanel` devolve o foco depois da renderização.
- `UiSwitch`, `UiCheckbox` (com `description`) e `UiRadio` (opção com `description`): nome por `aria-labelledby` só no
  rótulo.
- `UiPhoneInput`: o texto da dica também em `sr-only`, ligado ao campo por aria-describedby (some com o "+" digitado).
- `UiStatus`: o texto visível `aria-hidden` e "Falta Ana, Bruno e Carla" em `sr-only`.
- `FocusLayout`: `<main id="conteudo" tabindex="-1">`. `UiCard`: o `<h3>` só com `title`.
- `GlobalSearch`, `SuperadminSearch`, `RemotePicker` e `WaChatComposer`: `@mousedown.prevent` + `@click`; `RemotePicker`
  com opções de 40 px; o remover dos recentes com `.ods-hit`.
- `ReviewDrawer`: hora em branco a 60%, "⎿" `aria-hidden`, o registro com nome, `tabindex="0"` e `relative`.
- `UiBulkBar` e `UiSegmented` md com `.ods-hit`; `NotificationItem` com 40 px na tela de toque
  (`[@media(hover:none)]:h-10 w-10`, sem mudar o desenho com o mouse); `workspace.css`: as setas do calendário com
  40 × 40 em `pointer: coarse`.
- Documentação: `docs/design-system.md` (área de toque e a escolha no `@click`) e `docs/interface/app-dos-clientes.md`
  (o "Para decidir" dos botões do aviso, resolvido sem mudar o desenho com o mouse).

Conferido e já de acordo (sem mudança): ícones de `@/icons` escondidos do leitor de tela por padrão (só com
`aria-label` viram imagem); "Pular para o conteúdo" e `inert` com o menu do celular; `UiModal`/`UiDrawer` (Esc, foco
preso e devolvido, folha no celular, todos com título); `UiDropdown`, `UiSelect`, `UiTabs`, `UiSegmented` e calendário
pelo teclado; nenhum `title` como dica, `focus:`, `outline-none` nem `cursor-pointer` nos componentes; nenhum texto em
`ink-300`; grades de 2 colunas na base só nos indicadores e pares curtos; rolagem lateral só em `relative
overflow-x-auto`; larguras fixas com `max-w-full`; botões só de ícone com nome; campos soltos com `aria-label` ou
`for`; movimento reduzido global.

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js` e `vite build` passando durante e no fim do
trabalho; a conclusão roda todas outra vez (`php artisan test`, `vendor/bin/pint --test`). Nenhum arquivo PHP, rota,
prop do Inertia, permissão, texto jurídico nem regra de negócio mudou. A leitura por voz e as medidas de 390 px e
1534 × 694 não foram feitas num navegador.

**Para decidir**

- **Ícone do modo escuro**: o botão usa o caractere "☾" (`WorkspaceAppearance.vue`, `.ods-moon`), fora dos Bootstrap
  Icons; o catálogo de `@/icons` não tem `moon` e o gerador de ícones é somente leitura nesta revisão: incluir `moon`
  (contorno, 16 × 16) pelo gerador e trocar o caractere.
- **"Ver todos" da busca global pelo teclado**: segue em `docs/interface/app-dos-clientes.md`.
- **Altura das abas**: no app e no Superadmin as abas internas (`.ods-section-tabs`) já têm 44 px (`workspace.css`);
  a decisão anterior vale só para as abas fora deles.
- Seguem as demais da revisão de 17/11/2026 (anunciar a página nova, contraste do `ink-500`, rodapé em 10 px, botão
  desabilitado fora do Tab).

### Revisão de 19/11/2026 20:49

**Status da revisão por código.** Correções aplicadas. Tipos, lint e build passaram.

- Em `resources/js/composables/useDialogFocus.ts`, o cálculo do primeiro e do último destino de Tab incluía botões com `tabindex` negativo e controles invisíveis ou inertes. `UiModal` e `UiDrawer` agora consideram essas condições ao manter o foco no painel.
- Em `resources/js/Components/ui/UiModal.vue`, o botão Fechar tinha 36 px na escala padrão. O ícone de 24 px com 8 px de cada lado dá ao botão os mesmos 40 px do controle equivalente em `resources/js/Components/ui/UiDrawer.vue`.
- Em `resources/js/lib/tooltip.ts`, campos que já descreviam um erro ou uma ajuda perdiam a descrição adicional da dica. A diretiva agora acrescenta sua referência e remove apenas essa referência ao fechar, inclusive quando o controle recebe foco durante o hover.
- Em `resources/js/Components/ui/UiAutocomplete.vue`, as sugestões de destinatário tinham menos de 40 px de altura e dependiam de `mousedown` para selecionar. Cada linha agora tem altura mínima de 40 px na escala padrão e aceita `click`, inclusive o acionamento por tecnologia assistiva. Enter continua selecionando a opção ativa.

**Verificações executadas.** `vue_tsc`, `eslint` e `build` passaram. A busca transversal nos templates Vue encontrou contêineres relativos nos usos explícitos de `overflow-x-auto`. A inspeção foi estática. A leitura por voz e as dimensões de 390 px e 1534 × 694 não foram medidas em navegador.

**Para decidir.** Seguem registradas abaixo as questões de produto da revisão anterior.

### Revisão de 17/11/2026 23:03

**Status: íntegro.**

**Achados**

1. Teclado e foco:
   - nenhum layout tinha "Pular para o conteúdo": a cada página, o Tab passava por todo o menu lateral e pelo cabeçalho
     antes do conteúdo (o `<main>` do Superadmin nem tinha id);
   - o menu do celular abria sem levar o foco para dentro: no DOM ele vem antes do cabeçalho, então o Tab seguia do botão
     para a página escondida atrás do menu, que continuava alcançável pelo Tab e pelo leitor de tela;
   - o painel do sino fica no fim do `<body>`: o Tab depois do último item saía da página e o Shift+Tab no primeiro não
     voltava ao sino;
   - toasts sumiam em 6 a 8 s mesmo com o mouse ou o foco neles (o "Desfazer" de Excluir sumia enquanto se chegava a ele
     pelo teclado);
   - as dicas abertas pelo mouse só fechavam no Esc com o foco no próprio controle.
2. Leitor de tela:
   - o `UiTooltip` (botões desabilitados e os ⓘ de Preparar) punha o aria-describedby no invólucro, que não é lido: o
     motivo do botão desabilitado e a explicação do ⓘ nunca chegavam ao leitor de tela;
   - a `v-tooltip` repetia como descrição o nome do controle ("Recolher o menu, Recolher o menu");
   - toasts com uma região viva dentro de outra (o contêiner com `aria-live` e cada aviso com `role="status"`); o erro só
     pela cor da borda e do ícone;
   - o contador do menu lateral lido só como número ("Envelopes 3"); no Superadmin recolhido, o `aria-label` de cada item
     escondia o "N conversas aguardando a equipe" do Atendimento;
   - "Voltar ao app" do Superadmin era um botão com `router.visit` (navegação deve ser link);
   - o filtro em chip (`UiFilterMenu`) dizia só a escolha ("Últimos 6 meses"), sem dizer o que filtra;
   - o `UiSpinner` com `aria-label` numa região vazia (o carregamento não era anunciado);
   - o botão da busca do celular sem `aria-controls`.
3. Celular e toque:
   - controles de 32 px ou menos sem a área de toque de 40 px: botão sm, link de texto, select sm, pílulas, chips,
     paginação, interruptor (20 px), caixa das tabelas (16 px), segmentado sm, cabeçalho ordenável, Voltar, "Limpar
     seleção", fechar do toast (26 px), botões do sino, abrir do `UiCopyField` e os ⓘ de Preparar (16 px);
   - a lista do `UiSelect` começava na esquerda do campo com as opções sem quebra: perto da borda direita, no celular,
     saía da tela;
   - `UiPills` com rolagem lateral sem `relative` no container (regra do `CLAUDE.md`).
4. Contraste e movimento:
   - a paginação com a borda em ink-300 (1,7:1, abaixo dos 3:1 de um controle; os botões secundários usam ink-500);
   - "Versão" do menu do Superadmin em branco a 40% sobre o nanquim, em 11 px (abaixo de 4,5:1);
   - sem regra global de `prefers-reduced-motion`: janelas, gavetas, toasts, expansões e interruptores animavam sempre
     (só o menu do celular, o sino e a Ajuda tinham `motion-reduce:`).
5. Padrão repetido: o ⓘ ao lado do rótulo (`UiTooltip` + botão com `Info` de 16) escrito à mão 3 vezes em Preparar; o
   cursor "não permitido" do `UiTooltip` declarado no componente (`has-[:disabled]:cursor-not-allowed`).

**Correções**

- `app.css`: `.ods-skip`, `.ods-hit`, alvos de foco sem halo (`main` e `[role=dialog]` com `tabindex="-1"`), regra
  global de `prefers-reduced-motion` e o cursor do `data-disabled-hint`.
- Novos no kit: `UiSkipLink.vue` e `UiInfoTip.vue` (as 3 cópias de Preparar trocadas).
- `useMobileNav` com o menu (`menu`): foco no primeiro item ao abrir e de volta ao botão; `AppLayout` e
  `SuperadminLayout` com o "Pular para o conteúdo", `<main id="conteudo" tabindex="-1">`, `inert` no conteúdo, no rodapé
  e no aviso de comunicações com o menu aberto, `aria-controls` e o nome do botão da busca do celular, o contador com
  "aguardando você" em `sr-only`; no Superadmin, os nomes do menu recolhido em `sr-only`, "Voltar ao app" como `Link` e
  a versão em branco a 60%.
- `lib/tooltip.ts`: Esc em qualquer lugar e sem descrição repetida; `UiTooltip`: texto em `sr-only` ligado ao controle
  por aria-describedby, bolha `aria-hidden`, Esc em qualquer lugar, cursor pelo `app.css`.
- `lib/toast.ts` com `hold`/`release` e `UiToaster` com uma região viva só, "Erro:" em `sr-only`, "Fechar o aviso" e a
  área de toque.
- Kit: `.ods-hit` nos controles listados acima (sem mudar o desenho; o ✕ do `UiChip` com 40 px de largura e os cantos
  em cada botão, a paginação e os botões do sino com `gap-2` para as áreas não se sobreporem); borda ink-500 na
  paginação; `UiSelect` dentro da tela; `UiFilterMenu` com o nome "escolha, filtro"; `UiSpinner` com o texto `sr-only`;
  `relative` no `UiPills`; sino com o Tab e o Shift+Tab nas pontas do painel.
- Documentação: `docs/design-system.md` (área de toque, dica, toast, "Pular para o conteúdo",
  movimento) e `docs/interface/componentes-e-design-system.md` (toast, dica, área de toque).

Conferido e já de acordo (sem mudança): `UiModal`/`UiDrawer` (Esc, foco preso e devolvido, folha no celular),
`UiDropdown` (setas, Home, End, Esc e Tab), `UiTabs` e `UiSegmented` (setas e só a ativa no Tab), campos com rótulo e
erro ligados (`UiField`/`fieldDescription`), `aria-current` nos menus, abas e pílulas, `aria-expanded`/`aria-controls`
nos grupos do menu, no "Mais opções" de Preparar, no sino e na Ajuda; títulos das páginas pelo `<Head>`; grades com
`grid-cols-1` na base; rolagem lateral das tabelas em `relative overflow-x-auto`; nenhum `title` como dica, `focus:`,
`outline-none` nem `cursor-pointer` nos componentes; nenhum texto em `ink-300` (só o estado desabilitado da paginação).

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js` e `vite build` passando durante e no fim do
trabalho; a conclusão roda todas outra vez (`php artisan test`, `vendor/bin/pint --test`, tipos, lint, build e
`sanitize-evidence --check`). Nenhum arquivo PHP, rota, prop do Inertia, permissão, texto jurídico nem regra de negócio
mudou.

**Para decidir**

- **Altura das abas** (`UiTabs`, `PageTabs`): 32 px de altura (texto de 20 + `pb-3`), dentro de uma linha que rola de
  lado (o `overflow` corta a área de toque ampliada). Chegar a 40 px pede `pt-2` nas abas, o que muda o espaço acima de
  todas as abas do app e do Superadmin.
- **Anunciar a página nova**: no Inertia a troca de página não move o foco nem diz o título ao leitor de tela (o foco
  volta ao início do documento; o "Pular para o conteúdo" ajuda). Levar o foco ao `<main>` ou anunciar o título a cada
  visita muda o comportamento dos filtros que recarregam a mesma página (`preserveState`): decidir quando vale.
- **Contraste do `ink-500` em texto** (herdado das revisões anteriores): o token (~3,3:1) segue em metadados de 12 px;
  trocar o token ou os textos é decisão de identidade.
- **Rodapé do app em 10 px** (versão e "Verificar autenticidade", em `ink-700`): segue o "Rodapé legal 10/400" do design
  system; subir para 12 px muda a referência.
- **Botão desabilitado fora do Tab**: com o `UiTooltip`, o motivo agora chega ao leitor de tela, mas quem usa só o
  teclado não alcança o botão desabilitado para ver a dica. Trocar `disabled` por `aria-disabled` (o botão no Tab, o
  clique ignorado) muda o `UiButton` e todos os formulários: decidir o padrão.
