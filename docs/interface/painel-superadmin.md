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
| Espaçamento de página | `Layouts/SuperadminLayout.vue` | o mesmo do app: `px-4 py-6 sm:px-8 lg:px-12 lg:py-8` no `<main>`; o cabeçalho com o mesmo recuo lateral (`px-4 sm:px-8 lg:px-12`), alinhando o botão de expandir e a busca ao título |
| Título e ações da página | `ui/UiPageHeader.vue` pelo slot `actions` do layout | uma ação principal (primary) por página; ações que só valem numa aba aparecem só nela (Cobranças, WhatsApp) |
| Voltar das páginas de detalhe | `back` do `SuperadminLayout` | `{ href, label }`; com `action`, volta sem nova visita (a página de uma integração, que é uma aba com `useTabUrl` em `push`) |
| Cabeçalho de detalhe | `Superadmin/DetailHeader.vue` (novo) | avatar ou ícone (slot `avatar`, lg), nome 20/24 px, pílulas (`badges`), dados (slot padrão), ações (`actions`, no celular numa linha própria) e a faixa de baixo (`footer`): conta, usuário e integração |
| Indicadores | `Components/StatCard.vue` | no topo, 2 colunas no celular e até 4 no `xl`; clicáveis quando levam a um filtro. Indicadores de toda a página ficam acima das abas (Clientes); os de uma aba com rota própria, abaixo delas (Planos) |
| Abas | `Superadmin/PageTabs.vue`, `Superadmin/useTabUrl.ts` | aba no endereço (`?tab=`), também nas páginas da conta e do usuário; abas de rota própria pelo `href` (`planTabs.ts`, `settingsTabs.ts`) |
| Busca e filtros | `ui/UiFilterBar.vue` (com `clearable`), `Superadmin/SearchInput.vue`, `Superadmin/ViewPills.vue`, `ui/UiFilterMenu.vue`, `Superadmin/RemotePicker.vue` | busca → filtros → "Limpar filtros" (do próprio `UiFilterBar`, num pedido só); o estado vazio com filtros repete o "Limpar filtros" |
| Seleção em lote | `ui/UiBulkBar.vue` (novo) | faixa entre os filtros e a tabela: quantos, as ações (`UiButton size="sm"`, Excluir em secondary-danger) e "Limpar seleção"; a caixa do cabeçalho é o `UiCheckbox` com `indeterminate` |
| Tabela | `ui/UiDataTable.vue` com `.ods-table` e a paginação pelo `meta` | célula principal `w-full max-w-0` (em todas as larguras quando há 6 colunas ou mais no `xl`: Planos, Cupons, Faturas, Assinaturas), secundárias `hidden …:table-cell` repetidas sob a primeira coluna (`…:hidden`), ⋮ pelo `UiRowMenu`, abrir a linha por `UiButton icon` (seta de 24 no botão de 40) |
| Criar e editar | `ui/UiDrawer.vue` | rodapé [Cancelar] [Principal]; carregamento com o spinner e erro com **Tentar de novo** (usos do cupom, ajustes próprios) |
| Confirmação | `Superadmin/ConfirmDialog.vue` + `useConfirm.ts` | todo o que não tem volta ou para algo na hora: desligar integração, provedor de SMS, WhatsApp e aplicativo OAuth; trocar o número que envia; excluir modelo da Meta; remover o certificado do selo; revogar membro da equipe; suspender, descartar job, cancelar cobrança |
| Primeiros passos do canal | `Superadmin/SetupSteps.vue` (novo) | passos numerados com o ícone de situação de 20 (feito em verde, pendente no círculo tracejado em ink-500), título, frase e a ação ao lado do passo que falta; some quando todos estão feitos (WhatsApp e SMS) |
| Canal sem conexão | `Superadmin/ChannelSetup.vue` (novo) | o cartão "Conecte o … da plataforma" (ícone lg em névoa, o que o canal faz, o passo a passo e a ação), fora da própria aba Conexão; sem conexão, as ações do cabeçalho que dependem dela não aparecem |
| Perfil de acesso da equipe | `Superadmin/ModuleAccess.vue` (novo) | perfis prontos em pílulas (qualquer ajuste vira "Personalizado") e a chave de cada módulo; a do próprio acesso à Equipe travada |
| Funcionalidades da conta e do usuário | `Superadmin/FeatureOverrides.vue` | é o próprio `UiCard` (título, a dica em `description`) com **Salvar funcionalidades** no rodapé |
| Cobranças | `Superadmin/paymentActions.ts` | `BILLING_TYPES` (formas de pagamento) e `billingTone` (situação → cor) únicos para Cobranças, a conta e as gavetas de assinatura e cobrança avulsa |
| Escolha entre poucas opções | `ui/UiSegmented.vue` (novo) | radiogroup com setas, Home e End e só a escolhida no Tab (funcionalidades na gaveta do plano; também o canal do código em Confirmar celular); grupos de cartões em rádio (categoria do modelo do WhatsApp) com as mesmas setas |
| Valor para copiar | `ui/UiCopyField.vue` (com `openable`) e `lib/clipboard.ts` | copiar sempre confirma no toast (endereço do cadastro, nome do host e IPs da VPS, código do cupom) |
| Pessoas, contas e itens | `ui/UiAvatar.vue`, `ui/UiIconAvatar.vue` | pessoas com `UiAvatar`, contas com `Building2`, planos com `Package`, `md` nas listas e `lg` no cabeçalho |
| Datas | `lib/format.ts` | barra " \| " só em tabela; em frase, metadado solto e detalhe da gaveta, `formatDateTime` |
| Aviso | `ui/UiAlert.vue` | nunca a caixa colorida escrita à mão (pedido em andamento da VPS) |

## Integridade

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
