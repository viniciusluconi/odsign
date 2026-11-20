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
| Menu do celular | `composables/useMobileNav.ts` + os dois layouts | ao abrir, o foco entra no primeiro item; o conteúdo, o rodapé e o aviso de comunicações ficam `inert` (o cabeçalho, com o fechar, segue no Tab); Esc fecha e devolve o foco ao botão; fechou por outro painel ou navegação com o foco dentro, o foco volta ao botão |
| Menu recolhido | `useSidebar.ts` + layouts | nome de cada ícone para o leitor de tela (no Superadmin, `sr-only` no lugar do `aria-label`, para o número de conversas aguardando do Atendimento continuar no nome); "Voltar ao app" é link |
| Área de toque | `.ods-hit` (`app.css`) | 40 × 40 centrado nos controles de 32 px, sem mudar o desenho: `UiButton` sm e `link`, `UiSelect` sm, `UiPills`, `UiFilterMenu pill`, `UiChip`, `UiPagination`, `UiSwitch`, `UiCheckbox` sem texto, `UiSegmented` sm, `UiSortHeader`, `UiBackLink`, `UiBulkBar`, `UiCopyField` (abrir), toast, sino e o ⓘ |
| ⓘ ao lado do rótulo | `Components/ui/UiInfoTip.vue` (novo) | o ícone de 16 com a explicação no `UiTooltip`, área de toque de 40 e o nome em `label` (Preparar: Papel, Forma de autenticação, Código de acesso) |
| Dica | `lib/tooltip.ts` (`v-tooltip`) e `Components/ui/UiTooltip.vue` | Esc fecha com o foco em qualquer lugar (WCAG 1.4.13); a dica que só repete o nome do controle não vira descrição; no `UiTooltip`, o texto também em `sr-only` ligado ao controle por aria-describedby (o motivo do botão desabilitado é lido); o cursor "não permitido" do invólucro vem do `app.css` (`data-disabled-hint`) |
| Avisos rápidos | `Components/ui/UiToaster.vue` + `lib/toast.ts` (`hold`/`release`) | uma região viva só (`aria-live="polite"`), "Erro:" em `sr-only` no aviso de erro, o tempo parado com o mouse ou o foco no aviso (o "Desfazer" pelo teclado não some no meio, WCAG 2.2.1) |
| Carregando | `Components/ui/UiSpinner.vue` | `role="status"` com o texto em `sr-only` (o `aria-label` numa região vazia não era anunciado) |
| Lista de opções | `Components/ui/UiSelect.vue` | a lista cabe na tela (no máximo a largura da tela menos 16 px, volta para a esquerda quando passaria da borda; no celular as opções quebram a linha) |
| Filtro em chip | `Components/ui/UiFilterMenu.vue` | o botão diz a escolha e o filtro ("Últimos 6 meses, Período") |
| Busca do celular | `AppLayout`/`SuperadminLayout` | o botão com `aria-controls="busca-celular"` e o nome "Fechar a pesquisa" quando aberta |
| Painel do sino | `Components/Notifications/NotificationBell.vue` | Shift+Tab no primeiro item volta ao sino; Tab no último fecha e devolve o foco ao sino (o painel fica no fim do `<body>`) |
| Movimento reduzido | `app.css` | com `prefers-reduced-motion`, transições e animações instantâneas no app todo; o spinner segue girando, mais devagar |
| Janelas e gavetas | `UiModal`, `UiDrawer`, `useDialogFocus` (revisão "Componentes e design system") | Esc, foco preso e devolvido, folha no celular, rodapé [Cancelar] [Principal] (conferido) |
| Celular | `CLAUDE.md` › Celular | grades com `grid-cols-1` na base, tabelas no `UiDataTable` (`relative overflow-x-auto`), rolagem lateral só em container `relative` (agora também no `UiPills`) |

## Integridade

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
