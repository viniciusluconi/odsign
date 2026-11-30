# Painel Superadmin

Área `ui.superadmin` das Revisões de IA (Superadmin › Revisões de IA › Interface; ver `docs/interface/README.md`). As
regras de cada tela estão em `docs/superadmin.md`; os controllers em `app/Http/Controllers/Superadmin` dão as props.

## O que a área cobre

- **Layout**: `resources/js/Layouts/SuperadminLayout.vue` (menu lateral aberto e recolhido, cabeçalho com a busca global,
  o sino e o menu do usuário, menu em tela cheia no celular, link de voltar das páginas de detalhe).
- **Páginas** em `resources/js/Pages/Superadmin`: Hoje (`Dashboard.vue`), Clientes (`Customers/Index.vue` com as abas
  Contas e Usuários, `Accounts/Show.vue`, `Users/Show.vue`), Atendimento (`Support/Index.vue`), Planos e Cupons
  (`Plans/Index.vue`, `Coupons/Index.vue`), Cobranças (`Billing/Index.vue`), Funcionalidades (`Features.vue`),
  Integrações (`Integrations.vue`), WhatsApp (`WhatsApp/Index.vue`), SMS (`Sms/Index.vue`), Revisões de IA
  (`Reviews/Index.vue`), Equipe (`Team/Index.vue`), Log de atividades (`Activity.vue`) e Configurações
  (`Settings/General.vue`, `Settings/Vps.vue`, `Settings/System.vue`).
- **Componentes** em `resources/js/Components/Superadmin` (gavetas, diálogos, abas, filtros, painéis, WhatsApp, SMS,
  provas, revisões) e quem usa os do kit que esta revisão mudou.

## Padrões e componentes adotados

| Padrão | Componente | Regra |
|---|---|---|
| Espaçamento de página | `resources/js/Layouts/WorkspaceLayout.vue`, `resources/js/Layouts/SuperadminLayout.vue` e `resources/css/workspace.css` | Cabeçalho e conteúdo usam o mesmo `.ods-frame`. A coluna da página ocupa o espaço disponível ao lado do menu, que passa a 72 px quando recolhido na escala padrão. Abaixo de 1024 px, o menu abre sob o cabeçalho e a página ocupa a largura do quadro. |
| Título e ações da página | `ui/UiPageHeader.vue` pelo slot `actions` do layout | uma ação principal (primary) por página; ações que só valem numa aba aparecem só nela (Cobranças, WhatsApp) |
| Voltar das páginas de detalhe | `back` do `SuperadminLayout` | `{ href, label }`; com `action`, volta sem nova visita (a página de uma integração, que é uma aba com `useTabUrl` em `push`) |
| Cabeçalho de detalhe | `Superadmin/DetailHeader.vue` (novo) | avatar ou ícone (slot `avatar`, lg), nome 20/24 px, pílulas (`badges`), dados (slot padrão), ações (`actions`, no celular numa linha própria) e a faixa de baixo (`footer`): conta, usuário, integração e Origem dos clientes. Com `back`, o layout não mostra o título nem o slot `actions`: a página com voltar traz o próprio `DetailHeader`, cujo nome é o `h1` da página (desde 25/11/2026) |
| Indicadores | `Components/StatCard.vue` dentro de `Superadmin/StatGrid.vue` (novo em 20/11/2026) | no topo, na faixa única `StatGrid` (2 colunas no celular; `columns` 4 a partir do `xl`, 3 a partir do `sm`; com número ímpar, o último cartão ocupa a linha enquanto há 2 colunas; `mb-6`), nunca a grade escrita à mão; clicáveis quando levam a um filtro. Indicadores de toda a página ficam acima das abas (Clientes); os de uma aba com rota própria, abaixo delas (Planos). Hoje usa a mesma faixa (sem o fundo tingido) |
| Abas | `ui/UiPageTabs.vue` (importado como `PageTabs`), `Superadmin/useTabUrl.ts` | aba no endereço (`?tab=`), também nas páginas da conta e do usuário; abas de rota própria pelo `href` (`planTabs.ts`, `settingsTabs.ts`) |
| Grupo dentro da tabela | `Superadmin/TableGroupRow.vue` (novo) | nome do grupo em caixa-alta numa linha `scope="rowgroup"`, um `<tbody>` por grupo: Integrações › Visão geral, Mensagens do WhatsApp e do SMS |
| Saída de processo | `Superadmin/LogOutput.vue` (novo) | registro da troca de versão e dos pedidos ao agente do host: nanquim, 12 px, quebra a linha, rola até 256 px (`tall` 320), foco pelo Tab e nome para o leitor de tela |
| Ação em texto no cabeçalho do cartão | `ui/UiButton.vue` `variant="link"` | "Ver todos", "Trocar plano", "Gerenciar", "Mostrar menos", "Trocar", "Limpar" (os erros do Dashboard, com `text-danger-ink`); "Documentação da SMS Mais/Comtele" (`external`, em outra aba) e "Abrir Integrações" no slot `action` do aviso do assistente de IA; também os links de ação soltos ("Abrir conta" no Log, "Ver a conversa", "Ver as cobranças vencidas", "Editar os textos em SMS › Mensagens", "Mudar em Planos", "Conectar minha assinatura Codex", "Restaurar o texto padrão", "Ver os eventos do webhook", "Ver arquivos pendentes") e a ação do `UiAlert` (slot `action`, "Configurar o Asaas"): com a área de toque (`.ods-hit`), nunca o `<button class="text-accent-600 hover:underline">` ou o `<Link>` solto. Link no meio de uma frase continua link de texto |
| Botão desabilitado | `ui/UiTooltip.vue` | todo botão que pode ficar desabilitado diz o motivo pelo `UiTooltip` (o leitor de tela o ouve no botão); no rodapé de gaveta ou janela, o botão de dentro leva `max-sm:w-full`. Nunca o `v-tooltip` num botão desabilitado (não abre) |
| Envio de teste | `Superadmin/TestSend.vue` (novo em 25/11/2026) | o grupo "Enviar teste" das gavetas de ação do WhatsApp e do SMS: legenda, a frase do que o teste usa, o celular e o botão (no celular, embaixo), com o motivo de não poder testar (`blocked`) escrito embaixo e na dica |
| Busca e filtros | `ui/UiFilterBar.vue` (com `clearable`), `Superadmin/SearchInput.vue`, `Superadmin/ViewPills.vue`, `ui/UiFilterMenu.vue`, `Superadmin/RemotePicker.vue` | busca → filtros → "Limpar filtros" (do próprio `UiFilterBar`, num pedido só); o estado vazio com filtros repete o "Limpar filtros" |
| Seleção em lote | `ui/UiBulkBar.vue` (novo) | faixa entre os filtros e a tabela: quantos, as ações (`UiButton size="sm"`, Excluir em secondary-danger) e "Limpar seleção"; a caixa do cabeçalho é o `UiCheckbox` com `indeterminate` |
| Tabela | `ui/UiDataTable.vue` com `.ods-table` e a paginação pelo `meta` (também em Envios com falha e no Histórico de SMS desde 20/11/2026; o funil da Origem dos clientes também está nele) | célula principal `w-full max-w-0` (em todas as larguras quando há 6 colunas ou mais no `xl`: Planos, Cupons, Faturas, Assinaturas), secundárias `hidden …:table-cell` repetidas sob a primeira coluna (`…:hidden`), ⋮ pelo `UiRowMenu`, abrir a linha por `UiButton icon` (seta de 24 no botão de 40) |
| Criar e editar | `ui/UiDrawer.vue` | rodapé [Cancelar] [Principal]; carregamento com o spinner e erro com **Tentar de novo** (usos do cupom, ajustes próprios, modelos do Enviar modelo do Chat) |
| Confirmação | `Superadmin/ConfirmDialog.vue` + `useConfirm.ts` | todo o que não tem volta ou para algo na hora: desligar integração, provedor de SMS, WhatsApp e aplicativo OAuth; trocar o número que envia; excluir modelo da Meta; mandar modelos para a análise da Meta (recomendados e das jornadas, desde 25/11/2026, com a lista no slot); remover o certificado do selo; revogar membro da equipe; suspender, descartar job, cancelar cobrança; o pull, o push e o substituir o texto gerado da troca de versão (desde 27/11/2026, no lugar do `window.confirm`). Aberta de dentro de um modal ou gaveta, o `ConfirmDialog` vem depois dele no template, para abrir por cima |
| Salvar um ajuste | `Superadmin/SaveActions.vue` (novo em 27/11/2026) | "Há alterações não salvas." com alteração, Descartar (`discard`, ghost) e o principal desabilitado até haver alteração, com "Nenhuma alteração para salvar." no `UiTooltip`; sem raiz própria (no rodapé do `UiCard`, cada item segue o rodapé; fora dele, numa faixa `flex-col-reverse … sm:justify-end`). Inadimplência e Lembretes por SMS (Cobranças), Jornadas do WhatsApp, Revisões de IA › Configurações, Configurações gerais e as funcionalidades da conta e do usuário (`FeatureOverrides`) |
| Pílula de ligar e desligar | `ui/UiTogglePill.vue` (novo em 27/11/2026) | `aria-pressed` no desenho da pílula do kit (`UiFilterMenu pill`: 32 px, `.ods-hit`, ink-050; escolhida em Névoa e ultramar), num `role="group"` com nome: dias dos Lembretes por SMS, perfil de acesso da Equipe (`ModuleAccess`, com "Personalizado" tracejado ao lado) e a triagem do Atendimento (`WaChat`) |
| Primeiros passos do canal | `Superadmin/SetupSteps.vue` (novo) | passos numerados com o ícone de situação de 20 (feito em verde, pendente no círculo tracejado em ink-500), título, frase e a ação ao lado do passo que falta; some quando todos estão feitos (WhatsApp e SMS) |
| Canal sem conexão | `Superadmin/ChannelSetup.vue` (novo) | o cartão "Conecte o … da plataforma" (ícone lg em névoa, o que o canal faz, o passo a passo e a ação), fora da própria aba Conexão; sem conexão, as ações do cabeçalho que dependem dela não aparecem |
| Perfil de acesso da equipe | `Superadmin/ModuleAccess.vue` (novo) | perfis prontos em pílulas (qualquer ajuste vira "Personalizado") e a chave de cada módulo; a do próprio acesso à Equipe travada |
| Funcionalidades da conta e do usuário | `Superadmin/FeatureOverrides.vue` | é o próprio `UiCard` (título, a dica em `description`) com **Salvar funcionalidades** no rodapé |
| Cobranças | `Superadmin/paymentActions.ts`, `lib/tones.ts` | `BILLING_TYPES` (formas de pagamento) único para Cobranças, a conta e as gavetas de assinatura e cobrança avulsa; `billingTone` (situação → cor) desde 20/11/2026 em `lib/tones.ts`, o mesmo do app (Plano e cobrança) |
| Escolha entre poucas opções | `ui/UiSegmented.vue` (novo) | radiogroup com setas, Home e End e só a escolhida no Tab (funcionalidades na gaveta do plano; também o canal do código em Confirmar celular); grupos de cartões em rádio (categoria do modelo do WhatsApp) com as mesmas setas |
| Valor para copiar | `ui/UiCopyField.vue` (com `openable`) e `lib/clipboard.ts` | copiar sempre confirma no toast (endereço do cadastro, nome do host e IPs da VPS, código do cupom) |
| Pessoas, contas e itens | `ui/UiAvatar.vue`, `ui/UiIconAvatar.vue` | pessoas com `UiAvatar`, contas com `Building2`, planos com `Package`, `md` nas listas e `lg` no cabeçalho |
| Datas | `lib/format.ts` | barra " \| " só em tabela; em frase, metadado solto e detalhe da gaveta, `formatDateTime` |
| Aviso | `ui/UiAlert.vue` | nunca a caixa colorida escrita à mão (pedido em andamento da VPS) |

## Integridade

### Revisão de 27/11/2026 22:25

**Status: íntegro.** A revisão foi feita pelo código, porque a IA não vê as telas. As larguras de 390 px, 1024, 1280 e 1534 × 694 foram conferidas pelas classes, sem medição no navegador. Nenhum arquivo PHP, rota, prop do Inertia, permissão, regra de negócio ou texto jurídico mudou.

**Achados**

1. Padrões copiados no lugar de um componente:
   - "Há alterações não salvas." + Salvar escrito à mão em seis lugares (Inadimplência, Lembretes por SMS, Jornadas do WhatsApp, Revisões de IA › Configurações, Configurações gerais e `FeatureOverrides`, nas funcionalidades da conta e do usuário), com respiros e o `text-center` do celular diferentes;
   - pílulas de ligar e desligar (`aria-pressed`) escritas à mão em três desenhos: dias dos Lembretes por SMS (borda e 36 px), perfis de acesso da Equipe (borda, escolhido em nanquim cheio) e triagem do Atendimento (o desenho do kit). Nenhuma tinha a área de toque de 40 px (`.ods-hit`), e o grupo de perfis não tinha nome.
2. Botões desabilitados sem o motivo, contra a regra "desabilitado com a dica":
   - os seis Salvar do item 1 e o Descartar das Configurações gerais;
   - no modal Alterar versão (Dashboard): Fazer commit, Pull remote, Push GitHub, Verificar GitHub, Gerar Notas da revisão e Gerar Alterações realizadas;
   - Testar conexão do WhatsApp e da SMS Mais e da Comtele, com alteração não salva (o motivo estava só no texto, e no SMS em outro lugar do cartão);
   - Salvar da ação do SMS com variável que falta ou que a ação não oferece;
   - Adicionar botão do modelo do WhatsApp, no limite de 3.
3. Confirmação fora do padrão: o pull e o push do GitHub e o "substituir o texto gerado" da troca de versão usavam o `window.confirm` do navegador, fora do tema, da fonte e do foco do kit, contra o item 7 do Padrão das páginas.
4. Links e botões em texto escritos à mão: "Limpar" dos erros (Dashboard), "Documentação da …" (Conexão do SMS) e "Abrir Integrações", dentro do texto do aviso do assistente de IA e fora do slot `action`. Esse link ia sempre à Anthropic, mesmo com um modelo da OpenAI.
5. Texto desatualizado na gaveta do assistente de IA: dizia que o modelo é escolhido em Integrações e que o atendimento pode usar a assinatura ChatGPT. Pela decisão registrada (`CLAUDE.md`, `AiSettings`), o modelo é escolhido em Revisões de IA › Configurações, e o atendimento usa só a chave de API.
6. Links no meio da frase da integração Google (Search Console, Branding) sem a cor de link (`accent-600`).

**Correções**

- Novos componentes:
  - `Components/Superadmin/SaveActions.vue`, usado nos seis lugares do item 1. O visual não muda: o principal fica à direita e, no celular, em cima, na largura toda. Ganham a dica "Nenhuma alteração para salvar.". As Configurações gerais passam a ter o Salvar desabilitado sem alteração, como as outras;
  - `Components/ui/UiTogglePill.vue`, no desenho da pílula do kit, com `.ods-hit`. Substitui as pílulas em `BillingReminders.vue` (as duas listas de dias), `ModuleAccess.vue` (com `role="group"` nomeado e o "Personalizado" tracejado em Névoa) e `WhatsApp/WaChat.vue`. O componente também entrou no catálogo `Pages/Dev/Ui.vue`.
- `UiTooltip` com o motivo:
  - em `SystemPanel.vue`, pelos novos `gitHint` e `generateHint`, que dizem por que falta (alteração sem commit, token do GitHub, branch fora do GitHub, nada a trazer, provedor de IA, operação em andamento);
  - em `WaConnection.vue` e `Sms/SmsProviderCard.vue`, com o Testar conexão em `max-sm:w-full` no rodapé;
  - em `Sms/SmsActionDrawer.vue`, pelo `saveHint`, que repete o erro do texto;
  - em `WhatsApp/WaTemplateDrawer.vue`: "A Meta aceita até 3 botões por modelo."
- `SystemPanel.vue`: o pull, o push e o substituir o texto gerado confirmam pelo `ConfirmDialog`, com o que acontece. A janela fecha na hora e o andamento aparece no próprio modal. O `ConfirmDialog` passou para depois do modal da versão, para abrir por cima dele, como na Equipe.
- `UiButton variant="link"` nos três itens do item 4:
  - o "Limpar" em `text-danger-ink`;
  - a documentação com `external` em outra aba;
  - o "Abrir Integrações" no slot `action` do `UiAlert`, na aba do provedor do modelo (`gpt-…` na OpenAI), como no Dashboard.
- `WaAssistantDrawer.vue`: o texto diz onde se escolhe o modelo (Revisões de IA › Configurações) e que o atendimento usa a chave de API da plataforma.
- `Integrations.vue`: os dois links da integração Google em `text-accent-600`.
- Documentação: este registro (tabela de padrões com `SaveActions`, `UiTogglePill`, a confirmação e as ações em texto), `docs/superadmin.md` (Padrão das páginas, item 7) e `docs/design-system.md` (Pílula de ligar e desligar e a lista da `.ods-hit`).

**Verificações executadas**: `vue_tsc`, `eslint` e `build` passaram durante o trabalho e no fim. A conclusão roda todas outra vez (testes PHP, Pint, tipos, lint e build). Nenhum teste PHP lê os arquivos alterados.

**Para decidir**

- **Variáveis da ação do SMS**: as pílulas `{{variavel}}` inserem no texto e mostram em Névoa as que já estão nele. Não são de ligar e desligar, por isso ficaram fora do `UiTogglePill`. Unir pede decidir se clicar numa usada a tira do texto.
- **Fonte de 11 e 13 px no Chat** (`WaChatThread`, `WaPreview`): imitam o WhatsApp, fora da escala de 12/14. Mudar é decisão do desenho do Chat, junto dos raios `xl/2xl/3xl` já registrados.
- Continuam valendo os itens das revisões anteriores (abaixo): tabelas dentro de cartões, ação na barra de filtros, excluir modelo desativado, voltar de WhatsApp e SMS, ⋮ da Equipe, confirmação ao encerrar sessões, faixa de introdução com ação, nota cinza das gavetas, senha definida pelo Superadmin, ações em destaque na conta, triagem do Atendimento (agora no `UiTogglePill`, falta decidir entre quebrar e rolar na coluna estreita) e rótulo de grupo em caixa-alta.

### Revisão de 25/11/2026 08:39

**Status: íntegro.** A revisão foi feita pelo código, porque a IA não vê as telas. Larguras de 390 px, 1024, 1280 e 1534 × 694 foram conferidas pelas classes, sem medição no navegador. Nenhum arquivo PHP, rota, prop do Inertia, permissão, regra de negócio ou texto jurídico mudou.

**Achados**

1. Acessibilidade: as páginas de detalhe (conta, usuário, integração e Origem dos clientes) não tinham `h1`. Com `back`, o layout esconde o título da seção, e o nome no `DetailHeader` era um `h2`.
2. Botões desabilitados sem o motivo, contra a regra "desabilitado com a dica":
   - Mover (lote de Usuários), Adicionar à equipe, Validar e ativar (selo), Enviar modelo (Chat);
   - Ação ligada e Enviar teste (ação do WhatsApp), Enviar teste (ação do SMS);
   - Criar modelos (Jornadas), Configurar webhook e Criar modelos recomendados (Visão geral e Conexão do WhatsApp), Criar recomendados e Novo modelo (Modelos);
   - Alterar versão (Dashboard, com uma troca em andamento);
   - no Atendimento, Nova conversa usava o `v-tooltip`, que não abre em botão desabilitado e não dizia o motivo.
3. Padrões copiados no lugar de um componente:
   - "Criar modelos recomendados" (WhatsApp) e "Criar os modelos das jornadas" eram confirmações num `UiModal` escrito à mão, contra o item 7 do Padrão das páginas;
   - o grupo "Enviar teste" tinha dois desenhos nas ações do WhatsApp e do SMS (`fieldset` e campo médio de um lado, `div` e campo compacto do outro);
   - dez links e botões em texto escritos à mão (`<Link class="text-accent-600 hover:underline">`, `<button>` de 12 px), sem a área de toque de 40 px. Estavam no Log, Lembretes por SMS, resumo da conta no Chat, Configurações das Revisões de IA, Configurações gerais, gaveta da ação do SMS, Conexão do WhatsApp, troca de versão, Envios com falha e no aviso do Asaas, este fora do slot `action` do `UiAlert`.
4. Hierarquia: em Revisões de IA › Configurações, o único Salvar da aba era secundário, solto à esquerda e sem o aviso de alterações não salvas. Em Configurações gerais, Descartar era secundário (no padrão, a ação ao lado da principal é `ghost`).
5. Estados: a gaveta Enviar modelo do Chat mostrava a falha ao carregar os modelos sem **Tentar de novo**.
6. Toque: as variáveis da gaveta da ação do SMS eram pílulas de 24 px a 6 px uma da outra, sem `.ods-hit`.
7. Glossário e datas:
   - "Duplicar como novo" no ⋮ dos modelos do WhatsApp (a gaveta já dizia Duplicar);
   - o grupo "Clientes" da busca global trazia só as contas, ao lado do grupo Usuários;
   - datas com a barra " | " em frase ou detalhe: "a partir de" do cupom agendado, "Falhou" na confirmação de descartar job, linha do Histórico de versões.

**Correções**

- Novo `Components/Superadmin/TestSend.vue`, usado em `WhatsApp/WaActionDrawer.vue` e `Sms/SmsActionDrawer.vue`. Os dois usos foram trocados, e o motivo do bloqueio aparece embaixo e na dica.
- `Superadmin/DetailHeader.vue`: o nome passou a `h1`, com as mesmas classes. O visual não muda porque `h1` e `h2` usam a mesma família em `app.css`. Vale para os quatro usos.
- `UiTooltip` com o motivo em todos os botões do item 2: `UsersTab.vue`, `Team/Index.vue`, `Proofs/SealCertificatePanel.vue`, `WaChatTemplateDrawer.vue` (o motivo sai de `sendHint`), `WaActionDrawer.vue`, `WaJourneys.vue`, `WaOverview.vue`, `WaConnection.vue`, `WaTemplates.vue`, `SystemPanel.vue` e `WaChat.vue`. Nos rodapés, o botão de dentro leva `max-sm:w-full`.
- As duas confirmações foram para o `ConfirmDialog` + `useConfirm`. Em `WhatsApp/Index.vue`, a lista dos modelos e o aviso da confirmação do celular (agora um `UiAlert`) ficam no slot. A janela só abre quando falta algum modelo.
- Links e botões em texto trocados por `UiButton variant="link"`. O "Configurar o Asaas" foi para o slot `action` do `UiAlert`.
- `Reviews/AiSettings.vue`: **Salvar configurações** é o principal, fica à direita como nos rodapés, aparece desabilitado sem alteração e mostra "Há alterações não salvas.". Em `Settings/General.vue`, Descartar passou a `ghost`.
- `WaChatTemplateDrawer.vue`: **Tentar de novo** no slot `action` do aviso de falha ao carregar.
- `Sms/SmsActionDrawer.vue`: as variáveis ganharam `.ods-hit`, a 8 px uma da outra.
- "Duplicar" no ⋮ dos modelos e o grupo "Contas" na busca global (`SuperadminSearch.vue`).
- `formatDateTime` no cupom agendado, na confirmação de descartar job (`FailedJobs.vue`) e no Histórico de versões. Também `formatDate(…, false)` no vencimento mais antigo do resumo da conta no Chat, que é data pura.
- Documentação: este registro (tabela de padrões: `DetailHeader` como `h1`, ação em texto, botão desabilitado, `TestSend`, confirmação e Tentar de novo) e `docs/superadmin.md` (Padrão das páginas, itens 6 e 7).

**Verificações executadas**: `vue_tsc`, `eslint` e `build` passaram durante o trabalho e no fim. A conclusão roda todas outra vez (testes PHP, Pint, tipos, lint e build).

**Para decidir**

- **Tabelas dentro de cartões**: os números conectados do WhatsApp, as etapas e as últimas etapas das Jornadas e os cadastros não concluídos da Origem usam `<div class="relative overflow-x-auto">` com a `ods-table` dentro de um `UiCard`, e o vazio é um `<p>`. O `UiDataTable` traz a moldura `ods-panel`, que dentro do cartão faria uma borda dupla. Unir pede uma variante sem moldura no kit (área "Componentes e design system").
- **Ação na barra de filtros**: "Criar recomendados" (Modelos do WhatsApp) e "Comissão em CSV" (Parceiros) ficam dentro do `UiFilterBar`. Levá-los ao cabeçalho da página põe três botões no WhatsApp; a CSV depende do mês filtrado ao lado.
- **Excluir modelo desativado**: no WhatsApp, Excluir fica desabilitado sem dica quando a Meta desativou o modelo (`DISABLED`). A dica certa depende de confirmar a regra da Meta.
- Continuam valendo os itens das revisões anteriores (abaixo): voltar de WhatsApp e SMS, ⋮ da Equipe, confirmação ao encerrar sessões, faixa de introdução com ação, nota cinza das gavetas, senha definida pelo Superadmin, ações em destaque na conta, triagem do Atendimento e rótulo de grupo em caixa-alta.

### Revisão de 22/11/2026 22:40

**Status da verificação local.** As cinco verificações passaram. A suíte PHP teve 840 testes aprovados, um ignorado e 14.035 asserções. O Pint aprovou 547 arquivos. A revisão de responsividade foi feita pelo código, sem medição no navegador.

- Em `resources/js/Components/Superadmin/LogoUpload.vue`, descartar a troca ou a remoção de uma imagem podia deixar a prévia diferente da marca salva. Os quatro campos de logotipo e favicon agora derivam a prévia do formulário e liberam a URL temporária ao trocar o arquivo ou sair da tela.
- Em `resources/js/Components/Superadmin/RemotePicker.vue`, as setas mantêm o resultado ativo à vista. Escape devolve o foco ao filtro e a escolha de uma conta leva o foco ao controle disponível. O botão Trocar ganhou área de toque ampliada. A busca de usos identificou oito seletores em Clientes, Cobranças e Log de atividades.
- Em `resources/js/Components/Superadmin/Reviews/ReviewDrawer.vue`, uma resposta atrasada podia substituir o relatório escolhido ou reiniciar a atualização depois do fechamento. A gaveta agora valida o pedido antes de aplicar a resposta, oferece **Tentar de novo** na falha inicial e anuncia o resultado de cada verificação ao leitor de tela.
- Em `resources/js/Pages/Superadmin/Reviews/Index.vue`, a confirmação passou a explicar o consumo da conexão selecionada nas configurações.
- Em `resources/js/Pages/Superadmin/Origin/Index.vue`, a etapa e a data do cadastro aparecem sob a identificação quando as respectivas colunas ficam ocultas.
- As ações em texto das gavetas de conta, revisão e ação do WhatsApp e das visões gerais de WhatsApp e SMS passaram a usar `resources/js/Components/ui/UiButton.vue` com `variant="link"`.

**Verificações executadas.** `vue_tsc`, `eslint` e `build` passaram após os ajustes do seletor e novamente após as demais alterações de frontend. A conclusão pelo painel inclui a suíte PHP e o Pint.

**Para decidir**

As decisões de produto pendentes estão registradas nas revisões anteriores, abaixo.

### Revisão de 20/11/2026 20:41

**Status: íntegro.** Revisão pelo código (a IA não vê as telas); as medidas a 390 px, 1024, 1280 e 1534 × 694 foram
conferidas pelas classes, sem medição no navegador.

**Achados**

1. Defeito: **Origem dos clientes** passava `back` ao `SuperadminLayout`, que nesse caso mostra só o link de voltar; o
   título da página e o botão **Exportar CSV** (slot `actions`) nunca apareciam. O funil, logo depois dos filtros,
   estava numa `div` com rolagem escrita à mão, fora do `UiDataTable`.
2. Padrões copiados no lugar de um componente:
   - a grade de indicadores escrita em 14 páginas com variações (`mb-5` em Hoje, dentro de uma faixa tingida própria;
     3 colunas no `sm` em Funcionalidades e Equipe, no `xl` em Parceiros; o terceiro cartão de Parceiros sozinho pela
     metade no celular, enquanto Funcionalidades e Equipe o esticavam à mão);
   - a linha de grupo das tabelas (caixa-alta, `scope="rowgroup"`) copiada em Integrações e nas Mensagens do WhatsApp e
     do SMS;
   - o bloco de saída de processo (`<pre>` nanquim, 11 px) copiado 4 vezes no Dashboard e na VPS, sem foco pelo Tab
     para rolar e sem nome para o leitor de tela;
   - a troca de versão em andamento como caixa azul escrita à mão, no lugar do `UiAlert`;
   - a paginação solta embaixo da tabela em Envios com falha (WhatsApp e SMS) e no Histórico de SMS (contra o item 5
     do Padrão das páginas).
3. Hierarquia e uso:
   - Revisões de IA com a ação **Revisão completa / Revisar todos** ao lado da barra de filtros, numa linha própria
     que separava os filtros da tabela; as outras páginas põem a ação da aba no cabeçalho (Cobranças, WhatsApp);
   - o Histórico de SMS com quatro filtros (busca, situação, ação, provedor) sem **Limpar filtros**, também no vazio;
   - "Cancelar" como botão secundário na troca de versão e em Parceiros (o padrão é `ghost`, ao lado da ação principal);
   - "Limpar filtros" do estado vazio em tamanho `sm` em Funcionalidades e Revisões de IA (nas outras listas, `md`);
   - parceiros sem avatar e sem abrir pela linha, e o vazio com "Novo parceiro" sem o ícone.
4. Visual e tokens: chips de módulo da Equipe em 11 px (`text-[11px]`, fora da escala) com o desligado em ink-500 sobre
   ink-050; os números de "Precisa de atenção" em `-600`, enquanto o `StatCard` usa `-ink`; os atalhos de preenchimento
   do DNS como pílulas escritas à mão com borda ink-300; a situação do plano no celular como texto solto, sem pílula;
   `mb-4` sem efeito em 6 barras de filtro (a regra que une filtros e tabela zera a margem).
5. Acessibilidade e toque: ações em texto nos cabeçalhos de cartão (conta, Dashboard, Equipe, teste de webhook) sem a
   área de toque de 40 px; as setas de ordem dos provedores de SMS com 26 px, sem `.ods-hit` e a 4 px uma da outra; o
   remover servidor DNS como botão escrito à mão; o módulo desligado da Equipe só riscado (o leitor de tela não sabe).

**Correções**

- Novos: `Components/Superadmin/StatGrid.vue`, `Components/Superadmin/TableGroupRow.vue` e
  `Components/Superadmin/LogOutput.vue`.
- Todas as cópias trocadas: `StatGrid` em Hoje, Clientes (`CustomersHeader.vue`), Log de atividades, Cobranças,
  Funcionalidades, Integrações, Origem dos clientes, Parceiros, Planos, Revisões de IA, SMS, Equipe e WhatsApp;
  `TableGroupRow` em `Integrations.vue`, `Sms/SmsActions.vue` e `WhatsApp/WaActions.vue`; `LogOutput` em
  `SystemPanel.vue` (2) e `Settings/Vps.vue` (2).
- Origem dos clientes: `DetailHeader` com o título, o ícone e **Exportar CSV**; o funil no `UiDataTable`, unido aos filtros.
- Dashboard: a troca de versão em andamento no `UiAlert` (com **Cancelar pedido** no slot `action`); "Cancelar" em `ghost`.
- Paginação pelo `meta` do `UiDataTable` em `ChannelFailures.vue` e `Sms/SmsMessages.vue`; o Histórico de SMS com
  `clearable` (um pedido só) e o vazio filtrado com **Limpar filtros**.
- Revisões de IA: a ação em lote no cabeçalho da página, só nas abas de categoria (com a dica quando bloqueada); filtros
  e tabela num painel só; "Limpar filtros" em `md`, também em Funcionalidades e no Histórico.
- Parceiros: `UiAvatar` md na primeira coluna, o nome abre a gaveta, "Cancelar" em `ghost`, o `Plus` no vazio e o plural de contas.
- Visual: chips da Equipe em 12 px com o desligado em ink-700 e "(com acesso)/(sem acesso)" em `sr-only`; números de
  Hoje em `danger-ink`/`warning-ink`; atalhos do DNS como `UiButton sm` e o remover como `UiButton icon` (24 em botão de
  48); situação do plano no celular em `UiBadge`; `mb-4` sem efeito retirado.
- Toque: ações dos cabeçalhos de cartão por `UiButton variant="link"` (Conta: Trocar plano, Ver todos, Ver tudo, Ver tudo
  no Log; Dashboard: Gerenciar, Ver todos, Ver todas, com `aria-expanded`; Equipe: Trocar; Integrações: receptor de
  teste); "Limpar" erros com `.ods-hit`; setas do SMS com `.ods-hit`, `gap-2` e desabilitado em 50%.
- Documentação: este registro (tabela de padrões: `StatGrid`, `TableGroupRow`, `LogOutput`, ação em texto, `UiPageTabs`
  no lugar do inexistente `Superadmin/PageTabs.vue`, `DetailHeader` com `back`), `docs/superadmin.md` (Padrão das
  páginas, itens 2 e 6) e `docs/design-system.md` (Indicador).

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js` e `vite build` passando durante e no fim do
trabalho. A conclusão roda todas outra vez (testes PHP, Pint, tipos, lint e build). Nenhum arquivo PHP, rota, prop do
Inertia, texto jurídico ou regra de negócio mudou.

**Para decidir**

- **Voltar de WhatsApp e SMS**: as duas páginas abrem por Integrações (que fica aceso no menu), mas não têm o link
  "← Integrações" das outras páginas de detalhe. Com o `back`, o layout esconde o título e as ações (Sincronizar, Novo
  modelo, Atualizar saldos), e as páginas teriam de passar ao `DetailHeader`; muda a disposição de duas telas inteiras.
- **Equipe sem ⋮ por linha**: cada membro tem "Ver atividade" e "Permissões" à vista, e revogar fica dentro da gaveta.
  Levar ao padrão [Principal] ⋮ depende de escolher qual ação fica à vista.
- **Encerrar sessões** (página do usuário e lote em Usuários) desconecta na hora sem confirmação; a pessoa entra de
  novo, então não é irreversível. Pedir confirmação é decisão de produto.
- **Faixa de introdução com ação** (texto + botão num `ods-panel`) repetida em Mensagens do WhatsApp e do SMS e no
  "Plano das novas contas do cadastro" de Planos: virar componente pede decidir o desenho único (hoje com respiros e
  alinhamentos diferentes).
- **Nota cinza** (`rounded-canto-sm bg-ink-050`, 12 px) nas gavetas de Plano e Cupom: não é um aviso (`UiAlert`), mas
  também não tem componente; fica como está até o kit ter uma "nota" neutra (área "Componentes e design system").
- Continuam valendo os itens das revisões anteriores: senha definida pelo Superadmin, ações em destaque na conta,
  triagem do Atendimento e o rótulo de grupo em caixa-alta fora das tabelas (`.ods-overline`).

### Revisão de 19/11/2026 20:01

**Status da verificação local.** As cinco verificações passaram. A suíte PHP concluiu 825 testes com sucesso, com 1 ignorado e 13.852 asserções. O Pint aprovou 546 arquivos. A conferência de responsividade foi feita pelo código.

- **Busca.** Uma resposta atrasada podia mostrar resultados de outra consulta e levar à escolha da conta ou pessoa errada. As buscas do cabeçalho do app e do Superadmin, o seletor `resources/js/Components/Superadmin/RemotePicker.vue` e a busca de candidatos da Equipe usam `resources/js/composables/useRemoteSearch.ts`. A edição do termo limpa a lista anterior. Falhas oferecem **Tentar de novo** por `resources/js/Components/ui/UiSearchError.vue`. O seletor associa erro e ajuda ao campo para leitores de tela.
- **Atendimento.** Em `resources/js/Components/Superadmin/WhatsApp/WaChat.vue`, uma resposta atrasada de abertura, atualização automática ou ação podia substituir a conversa escolhida. A abertura verifica a versão do pedido, e a atualização verifica a conversa exibida antes de aplicar os dados.
- **Navegação.** Os onze destinos, os subitens de Clientes e o rodapé disputavam a altura disponível a 1534 × 694. `resources/js/Layouts/SuperadminLayout.vue` identifica a área para a regra compacta em `resources/css/workspace.css`, aplicada ao desktop com ponteiro preciso e altura de até 760 px. A rolagem continua disponível quando a escala de texto exige mais espaço.
- **Filtros e tabelas.** Funcionalidades, categorias de Revisões de IA e Histórico oferecem **Limpar filtros** na barra e no resultado vazio. Em `resources/js/Components/Superadmin/Reviews/ReviewItemsTable.vue`, os achados aparecem sob o nome até a largura em que sua coluna fica visível. O celular também informa quando o item nunca foi revisado.
- **Verificações executadas.** `vue_tsc`, `eslint` e `build` passaram após as correções. A análise de dimensões foi feita pelo código, sem medição no navegador.

**Para decidir**

Continuam registradas na revisão anterior as decisões sobre convite por link no Superadmin, ações em destaque na conta e disposição dos filtros de triagem do Atendimento.

### Revisão de 17/11/2026 21:55

**Status: íntegro.**

**Achados**

1. Fora do design system:
   - o `<main>` do `SuperadminLayout` com `sm:px-6 lg:p-8`, fora do espaçamento de página (`sm:px-8 lg:px-12 lg:py-8`),
     e o cabeçalho com outro recuo (pendência da revisão "Componentes e design system");
   - a página de uma integração com o próprio botão "Todas as integrações" e o título "Integrações" em cima, no lugar
     do link de voltar das outras páginas de detalhe;
   - `disabled:cursor-not-allowed` na categoria do modelo do WhatsApp (o cursor vem do `app.css`);
   - datas com a barra " | " fora de tabela: detalhe do evento no Log, último teste das integrações e da Conexão do
     WhatsApp, indicador "Último teste" e "Enviado por" do certificado do selo;
   - seta de abrir a linha escrita à mão em dois tamanhos (20 em 36 px no Log, 24 em 40 px no Histórico de revisões).
2. Padrões copiados no lugar de um componente:
   - 7 confirmações num `UiModal` escrito à mão (desligar integração, desligar a SMS Mais ou a Comtele, desligar o
     WhatsApp, remover o certificado do selo, revogar membro da equipe, excluir modelo da Meta, trocar o número que
     envia), em vez do `ConfirmDialog`;
   - o "Limpar filtros" escrito à mão em Contas, Usuários, Faturas e Envelopes (app);
   - a faixa de seleção em lote copiada em Contas, Usuários, Contatos e Envelopes (app);
   - os cabeçalhos de detalhe da conta, do usuário e da integração, cada um com a sua moldura;
   - "Primeiros passos" do WhatsApp e do SMS com desenhos diferentes (ícones de 24 e 18, ações juntas no fim no SMS);
   - o cartão "Conecte o … da plataforma" igual nas páginas do WhatsApp e do SMS;
   - o bloco "Perfil de acesso + Módulos" duas vezes na Equipe;
   - as formas de pagamento (3 cópias) e o mapa situação → cor da cobrança (2 cópias);
   - o controle segmentado escrito à mão em Planos e em Confirmar celular;
   - copiar sem o `copyText` (VPS com ícone de ✓ sem toast; cupom com o próprio tratamento) e o endereço do cadastro
     montando à mão o `UiCopyField`;
   - linhas rótulo/valor escritas à mão no usuário (Conta, Celular) e na conta (Origem do cadastro);
   - a aba da conta no endereço feita à mão (o `useTabUrl` já faz) e a do usuário fora do endereço;
   - o `UiPagination` solto embaixo da tabela em Contas, Usuários, Faturas, Assinaturas e Log, fora do `UiDataTable`;
   - o aviso do pedido em andamento da VPS como caixa colorida à mão, no lugar do `UiAlert`.
3. Hierarquia e uso:
   - WhatsApp com "Novo modelo" (primary) e "Sincronizar" em todas as abas, inclusive Conexão, Jornadas e Envios com
     falha, e desabilitados sem explicação enquanto o canal não está conectado (concorrendo com "Configurar a
     conexão"); o SMS com "Atualizar saldos" desabilitado sem conexão;
   - o cartão "Conecte" aparecendo também na própria aba Conexão, com o botão que leva a ela mesma;
   - o Salvar das funcionalidades da conta e do usuário solto no fim do cartão, fora do rodapé;
   - Assinaturas e Log de atividades sem "Limpar filtros" (o Log com cinco filtros) e o vazio filtrado das Assinaturas
     sem ação;
   - desligar um aplicativo OAuth (corta todas as contas na hora) sem confirmação;
   - nos "Primeiros passos" do SMS, os botões "Configurar" e "Revisar mensagens" apareciam mesmo com o passo feito.
4. Estados: os erros de carregamento das gavetas "Usos" do cupom e "Ajustes próprios" diziam "Tente de novo" sem o
   botão.
5. Acessibilidade: os controles segmentados e a categoria do modelo do WhatsApp com `role="radio"` sem as setas nem o
   Tab só na escolhida; os passos sem dizer, ao leitor de tela, se estão feitos.
6. Responsivo: Planos, Cupons, Faturas e Assinaturas com a célula principal sem encolher do `sm`/`md`/`xl` em diante,
   com 6 a 7 colunas no `xl` (a 1280 px, com o menu lateral aberto, sobram ~930 px).

**Correções**

- Layout: `<main>` em `px-4 py-6 sm:px-8 lg:px-12 lg:py-8` e cabeçalho em `px-4 sm:px-8 lg:px-12`; `back` com
  `action` (link sem nova visita), usado pela página da integração.
- Novos: `ui/UiBulkBar.vue`, `ui/UiSegmented.vue`, `clearable` no `ui/UiFilterBar.vue`, `openable` no
  `ui/UiCopyField.vue`; `Superadmin/DetailHeader.vue`, `Superadmin/SetupSteps.vue`, `Superadmin/ChannelSetup.vue`,
  `Superadmin/ModuleAccess.vue`; `BILLING_TYPES` e `billingTone` em `Superadmin/paymentActions.ts`.
- Todas as cópias trocadas: as 7 confirmações → `ConfirmDialog` (com os dados do alvo onde ajudam); "Limpar filtros"
  → `UiFilterBar clearable` (também em Envelopes); seleção em lote → `UiBulkBar` (também em Contatos e Envelopes), com
  o `UiCheckbox` indeterminado no cabeçalho; cabeçalhos da conta, do usuário e da integração → `DetailHeader`;
  "Primeiros passos" → `SetupSteps` (no SMS, com título e a ação de cada passo); "Conecte" → `ChannelSetup`; perfil de
  acesso → `ModuleAccess`; formas de pagamento e cores → `paymentActions.ts`; segmentados → `UiSegmented` (também em
  Confirmar celular); copiar → `copyText`/`UiCopyField`; linhas rótulo/valor → `UiDetail`; abas da conta e do usuário
  → `useTabUrl`; paginação pelo `meta` do `UiDataTable`; aviso da VPS → `UiAlert`.
- Hierarquia: no WhatsApp, Sincronizar e Novo modelo só com o canal conectado e nas abas Visão geral, Mensagens e
  Modelos; no SMS, Atualizar saldos só com um provedor conectado; o cartão "Conecte" fora da aba Conexão;
  `FeatureOverrides` virou o próprio cartão, com o Salvar no rodapé; "Limpar filtros" em Assinaturas (também no vazio)
  e no Log (também no vazio); confirmação ao desligar um aplicativo OAuth.
- Estados: **Tentar de novo** nas gavetas de usos do cupom e de ajustes próprios.
- Acessibilidade: setas, Home e End e Tab só na escolhida nos segmentados e na categoria do modelo; "(feito)" ou
  "(pendente)" em `sr-only` nos passos; a faixa do lote anuncia quantos estão selecionados.
- Datas: `formatDateTime` nas frases e metadados citados; seta da linha por `UiButton icon` (24 em 40 px) no Log e no
  Histórico de revisões; sem `cursor-not-allowed` no componente.
- Responsivo: célula principal `w-full max-w-0` em todas as larguras em Planos, Cupons, Faturas e Assinaturas.
- Documentação: `docs/superadmin.md` (Padrão das páginas, itens 4 a 8) e `docs/design-system.md`
  (cópia, filtros e lote, controle segmentado).

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js` e `vite build` passando durante e no fim do
trabalho; `php artisan test` com 783 testes passando (1 ignorado). A conclusão roda todas outra vez (testes, Pint,
tipos, lint, build e evidências mascaradas). Nenhum arquivo PHP, rota, prop do Inertia ou regra de negócio mudou.

**Para decidir**

- **Senha definida pelo Superadmin**: Clientes › Usuários (Novo usuário e Editar), Nova conta (o administrador) e
  Equipe › Novo acesso pedem a senha, e o `Superadmin\UserController::store` a exige. A decisão de 17/11/2026 ("o
  administrador nunca define a senha de ninguém", link `password.create` por `App\Services\Auth\PasswordLinks`) está no
  app; estender ao Superadmin muda o backend e o fluxo de criação (o convite em vez da senha).
- **Ações da conta**: o cabeçalho da conta já é o `DetailHeader`, mas segue com um botão principal "Ações ▾" que junta
  tudo (Trocar plano, Dar cortesia, Estender teste e dias grátis, Acessar como admin, Editar, Suspender, Excluir). O
  usuário usa [Acessar como] [Editar] ⋮. Levar a conta ao mesmo padrão (ex.: [Acessar como admin] [Trocar plano] ⋮)
  depende de escolher as ações à vista.
- **Triagem do Atendimento**: as pílulas Todas · Aguardando equipe · Comigo · Não lidas do Chat (`WaChat.vue`) são
  botões escritos à mão com o desenho do `UiPills`, que é de links e rola de lado; na coluna de 340 px elas quebram a
  linha junto do filtro de canal. Unir pede um modo botão no `UiPills` e decidir entre quebrar ou rolar na coluna
  estreita.
- **Rótulo de grupo em caixa-alta** (12 px, 600, `tracking-wide uppercase`, em grafite): repetido em ~15 lugares
  (grupos das tabelas de Integrações, Mensagens do WhatsApp e do SMS, gavetas de usos e ajustes, busca global, sino,
  API, Plano e cobrança). Virar uma classe única (`.ods-overline`) é da área "Componentes e design system".
- **`Superadmin/ModuleReviewDrawer.vue`**: aparece na lista automática do escopo com 0 linhas, mas não existe mais no
  disco nem tem uso (substituído por `Reviews/ReviewDrawer.vue`); confirmar a exclusão no próximo commit.
- Herdados da revisão "Componentes e design system": ~~tirar o `WhatsApp/CopyField.vue` do catálogo e do disco~~ (feito em 18/11/2026); contraste
  do ink-500 em textos de 12 px (mantido como está nas telas desta área); raios `xl/2xl/3xl` do Chat.
