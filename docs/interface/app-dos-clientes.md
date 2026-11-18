# App dos clientes

Área `ui.app` das Revisões de IA (Superadmin › Revisões de IA › Interface; ver `docs/interface/README.md`). Revisão de
interface (UI/UX) transversal ao produto: tudo o que o cliente usa depois de entrar, no computador e no celular de 390 px.

## O que a área cobre

- **Moldura**: `resources/js/Layouts/AppLayout.vue` (menu lateral com Início, Envelopes com as pastas e o contador de
  **Aguardando você**, Modelos, Contatos, Relatórios e Configurações; cabeçalho com a busca, o sino e o menu do usuário; a
  Ajuda), `Layouts/SettingsLayout.vue` (título, ações e a linha de explicação das páginas de Configurações) e
  `Layouts/FocusLayout.vue` (Preparar).
- **Páginas**: `Pages/Home.vue`; `Pages/Envelopes/Index.vue`, `Prepare.vue` e `Show.vue`; `Pages/Templates/Index.vue`;
  `Pages/Batches/Index.vue`, `Create.vue` e `Show.vue`; `Pages/Contacts/Index.vue`; `Pages/Reports/Index.vue`;
  `Pages/Notifications/Index.vue`; `Pages/Settings/Profile.vue`, `Notifications.vue`, `Account.vue`, `Users.vue`,
  `Plan.vue`, `Checkout.vue` e `Api.vue`.
- **Componentes**: `Components/Settings` (abas da API e links de ajuda), `Components/Batches` (situação do envio em
  massa), `Components/Notifications` (sino, lista e aviso), `Components/Plans` (limites, incluído em todos e comparativo),
  `Components/Proofs/ProofStatus.vue`, `Components/Support` (Ajuda: botão, janela, conversa e central de ajuda),
  `Components/GlobalSearch.vue`, `Components/UserMenu.vue` e as janelas `CorrectDialog.vue`, `MoveDialog.vue` e
  `VoidDialog.vue`.
- **Fluxos**: enviar um documento (soltar o arquivo no Início, Preparar, Enviar para assinatura), acompanhar e lembrar
  quem falta, corrigir, usar um modelo e o envio em massa, achar um envelope pela busca e pelas pílulas, cadastrar
  contatos, ver relatórios, mudar as configurações da conta e o plano.

## Padrões e componentes adotados

| Padrão | Componente | Onde |
|---|---|---|
| Cabeçalho de lista | `Components/ui/UiPageHeader.vue` | título e as ações da página (uma principal) em todas as listas e em Configurações |
| Voltar | `Components/ui/UiBackLink.vue` (novo) | página do envelope, envio em massa (detalhe e novo) e `SuperadminLayout` com `back` |
| Visões da lista | `Components/ui/UiPills.vue` | Envelopes (situações), Modelos, Contatos e Usuários (Todos · Lixeira) |
| Filtros | `Components/ui/UiFilterBar.vue`, `UiFilterMenu.vue`, `UiSearchInput.vue`, `UiChip.vue` | busca → filtros → "Limpar filtros" |
| Tabela | `Components/ui/UiDataTable.vue`, `UiSortHeader.vue`, `UiPagination.vue`, `.ods-table` | célula principal encolhe, colunas secundárias escondidas, o essencial sob o nome |
| Seleção em lote | `Components/ui/UiCheckbox.vue` (`v-model="selected" :value="id"`) + `UiBulkBar.vue` | Envelopes e Contatos (e as abas de Clientes do Superadmin) |
| Mais ações | `Components/ui/UiRowMenu.vue` | linhas e cabeçalhos (lista e envelope) |
| Situação | `Components/ui/UiStatus.vue` (envelope), `UiBadge.vue`, `Components/Batches/BatchStatus.vue` | pílulas da v2 |
| Cartão | `Components/ui/UiCard.vue` com `description` e `footer` | Configurações, pagamento, envio em massa, Início |
| Detalhes e recibo | `Components/ui/UiDetail.vue` (`inherit` nas linhas de recibo) | Plano atual e o resumo do pedido do pagamento |
| Escolha curta | `Components/ui/UiSegmented.vue` (`hint` na opção) | Anual · Mensal em Plano e cobrança e no pagamento |
| Ícone em círculo | `Components/ui/UiIconAvatar.vue` + `resources/js/lib/notificationIcons.ts` (novo) | avisos do sino e Preferências de notificação, tokens, webhooks e aplicativos |
| Janela e gaveta | `Components/ui/UiModal.vue`, `UiDrawer.vue` | rodapé [Cancelar] [Principal]; folha no celular |
| Vazio | `Components/ui/UiEmptyState.vue` | todas as listas, com a próxima ação |
| Cópia | `Components/ui/UiCopyField.vue` e `resources/js/lib/clipboard.ts` (`copyText`) | tokens, segredos, link de assinatura, ID do envelope, Pix e boleto |
| Recurso fora do plano | `useFeature().locked` | menu, Início (Usar modelo), Preparar (Word, documentos pedidos, código de acesso, lembretes) |
| Datas | `resources/js/lib/format.ts` | `formatDate` com a barra só em tabela; `formatDateTime` nas frases e nas listas de detalhes |

## Integridade

### Revisão de 17/11/2026 22:25

**Status: íntegro.**

**Achados**

1. Padrões copiados no lugar do kit:
   - o link "← Voltar" (`mb-4 inline-flex … <ArrowLeft :size="18" />`) escrito à mão em 5 lugares: página do envelope,
     detalhe e novo envio em massa e as duas formas do `SuperadminLayout`;
   - a escolha Anual/Mensal escrita à mão (botões com `aria-pressed`, raio 4) em Plano e cobrança e no pagamento, com o
     `UiSegmented` (radiogroup com setas) no kit;
   - as linhas de recibo e de detalhes (`flex justify-between` com `dt`/`dd`) em Plano atual e no resumo do pedido, que a
     revisão "Componentes e design system" deixou para esta (o desconto em verde não cabia no `UiDetail`);
   - as caixas de seleção das linhas (`<input type="checkbox" class="h-4 w-4 …">`) em Envelopes, Contatos e nas abas de
     Clientes do Superadmin, ao lado do `UiCheckbox` do cabeçalho;
   - o círculo do ícone (`flex h-8 w-8 rounded-full` com um mapa de cores próprio) em Preferências de notificação, e o
     mapa nome → ícone dos avisos copiado entre o sino (`NotificationItem`) e essa página;
   - a cópia para a área de transferência reescrita no pagamento e na página do envelope (esta sem o aviso de erro do
     `copyText`);
   - os blocos do pagamento (Dados de cobrança, Forma de pagamento, Pix, boleto, pedido antigo) como caixas à mão, com o
     título em 18 px (cartão é 16 px 600) e as ações soltas no fim;
   - as pílulas de desconto à mão (`rounded-sm bg-success-100 …`) em Plano e cobrança, no lugar do `UiBadge`.
2. Consistência e simplicidade:
   - a Lixeira de Contatos e Usuários num menu "Exibir" (Ativos/Lixeira), enquanto Envelopes e Modelos usam as pílulas no
     topo;
   - o Salvar de Dados da empresa solto abaixo dos cartões (o padrão é o rodapé do `UiCard`);
   - o aviso de limite do mês em Preparar e no envio em massa mandava o administrador procurar "Configurações › Plano e
     cobrança" no texto, sem o link;
   - Preparar com o espaçamento próprio (`px-6 py-8`, 24 px nas laterais a 390 px) fora do padrão de página, e a página do
     envelope com `sm:py-8` no lugar de `lg:py-8`.
3. Glossário e formatação:
   - "token" nas mensagens e nos rótulos da forma de autenticação em Preparar ("Informe o celular que recebe o token", "O
     token por e-mail exige…", rótulos do celular), contra o glossário (Código) e os próprios nomes das formas ("Código
     por SMS");
   - datas com a barra " | " fora de tabela na página do envelope (Detalhes, cabeçalho do Histórico, fotos do documento
     pessoal, documentos enviados);
   - o celular sem formatação na confirmação "Enviar as correções?".
4. Ícones: o WhatsApp com o balão genérico (`MessageCircle`) na página do envelope, enquanto Preparar usa o logotipo
   (`WhatsAppIcon`, a exceção aos Material Symbols).
5. Acessibilidade:
   - o `aria-label` do `UiCheckbox` ia para o `<label>` em volta, não para a caixa ("Selecionar todos" das tabelas);
   - a caixa "Selecionar todos" de Envelopes sem o estado parcial (Contatos já tinha);
   - a função do modelo no cartão do destinatário (12 px) em `ink-500`;
   - links da central de ajuda (painel Ajuda) abrindo em outra aba sem avisar, e as amostras de cor da legenda de
     Relatórios lidas como conteúdo.

**Correções**

- Kit: `UiBackLink` (novo); `UiCheckbox` genérico, com `value` (a lista dos marcados) e o `aria-label` na caixa; `hint`
  no `UiSegmented`; `inherit` e o slot `label` no `UiDetail`; `resources/js/lib/notificationIcons.ts` (ícone de cada tipo
  de aviso e os de situação preenchidos).
- Cópias trocadas: os 5 links de voltar → `UiBackLink`; Anual/Mensal → `UiSegmented` (no pagamento, com o "−X%" pelo
  `hint`); Plano atual e o resumo do pedido → `UiDetail` (descontos com `inherit` e `text-success-600`); as 4 caixas das
  linhas → `UiCheckbox` (também em `Superadmin/AccountsTab.vue` e `UsersTab.vue`); Preferências de notificação →
  `UiIconAvatar` md (o mesmo do sino) e `notificationIcons`; `copyText` no pagamento e no ID do envelope; os blocos do
  pagamento → `UiCard` (status no `actions`, botões no `footer`, a principal por último); descontos → `UiBadge`
  `success`; campo do Pix com o raio 8 dos campos.
- Contatos e Usuários com Todos · Lixeira em `UiPills` (o link mantém a pesquisa); Dados da empresa com o Salvar no
  rodapé de cada cartão (um formulário só); "Ver planos" no aviso de limite de Preparar (abre em outra aba, o rascunho
  fica) e "Plano e cobrança" no limite do envio em massa, só para o administrador; espaçamento de página em Preparar e na
  página do envelope.
- "Código" no lugar de "token" em Preparar; `formatDateTime` nas listas de detalhes e legendas da página do envelope;
  `formatPhone` na confirmação da correção; `WhatsAppIcon` na página do envelope; "Selecionar todos" com o estado parcial
  em Envelopes; a função do modelo em `ink-700`; "(abre em outra aba)" e `aria-hidden` na Ajuda e na legenda de
  Relatórios.
- Vitrine (`Pages/Dev/Ui.vue`) com o `UiBackLink`, a seleção em lista, o `UiSegmented` com `hint` e as linhas de recibo;
  `docs/engenharia-reversa/DESIGN-SYSTEM.md` e `docs/interface/componentes-e-design-system.md` atualizados.

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js`, `vite build`, `php artisan test` (783 passando,
1 ignorado), `vendor/bin/pint --test` e `sanitize-evidence --check`, todos passando. Nenhum arquivo PHP, rota, prop do
Inertia, permissão ou regra de negócio mudou.

**Para decidir**

- **Cabeçalho de detalhe** (já registrado em "Componentes e design system"): a página do envelope e a do envio em massa
  montam o cabeçalho cada uma do seu jeito (situação, título, metadados, ação principal e ⋮); um `UiDetailHeader`
  depende de escolher o padrão.
- **Contraste do `ink-500` em texto**: segue em metadados pequenos (canal "WhatsApp"/"SMS" sob o celular na página do
  envelope, categoria dos artigos da Ajuda); trocar o token ou os textos é decisão de identidade, como registrado antes.
- **Notificações em abas, listas em pílulas**: a página Notificações e o sino usam `UiTabs` (Todas · Não lidas ·
  Arquivadas, filtradas na própria página), enquanto as listas do servidor usam `UiPills`. Mudar pede decidir se as
  visões da caixa de entrada também vão para o endereço como pílulas.
- **Restaurar na Lixeira de Contatos**: em Envelopes e Modelos o Restaurar é o botão da linha; em Contatos e Usuários fica
  só no ⋮ (e na seleção em lote). Trazer o botão para a linha muda a coluna de ações dessas tabelas.
- **Escolher pasta sem rodapé**: "Mover para pasta" (`MoveDialog`) é uma lista de opções que age no clique, sem o rodapé
  [Cancelar] [Principal]; fechar fica no X e no Esc. Manter assim (um clique a menos) ou passar a escolher e confirmar.
