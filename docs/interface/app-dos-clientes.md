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
  quem falta, corrigir, usar um modelo e o envio em massa, achar um envelope pela busca e pelas abas, cadastrar
  contatos, ver relatórios, mudar as configurações da conta e o plano.

## Padrões e componentes adotados

| Padrão | Componente | Onde |
|---|---|---|
| Cabeçalho de lista | `Components/ui/UiPageHeader.vue` | título e as ações da página (uma principal) em todas as listas e em Configurações |
| Voltar | `Components/ui/UiBackLink.vue` (novo) | página do envelope, envio em massa (detalhe e novo) e `SuperadminLayout` com `back` |
| Visões da lista | `Components/ui/UiPageTabs.vue` | Envelopes (situações) e Modelos (Todos · Meus); Contatos e Usuários sem visões desde 02/12/2026, quando a Lixeira saiu (exclusão definitiva) |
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
| Recurso fora do plano | `useFeature().locked` e `openLocked` (`resources/js/composables/useFeature.ts`), `Components/Plans/PlanLock.vue` (`inline` desde 27/11) | menu e Início (Usar modelo) com `openLocked`; Preparar (documentos pedidos, código de acesso, lembretes) com o `PlanLock inline` e "Ver planos" em outra aba; Modelos, Dados da empresa e API com o `PlanLock`; o Word segue na dica da área de envio |
| Título que abre e fecha | `Components/ui/UiCollapseHeading.vue` (novo em 27/11) + `UiCollapse.vue` | as três seções de Preparar e, em Plano e cobrança, Incluído em todos os planos e Compare os planos |
| Rótulo estático e sugestão | `Components/ui/UiBadge.vue` (neutro) e `Components/ui/UiChip.vue` (sem o X) | resumo de "Mais opções" e documentos pedidos (Preparar), funções (Modelos), eventos (webhooks); sugestões de documentos pedidos |
| Dica de um selo ou texto | `Components/ui/UiInfoTip.vue` | situação dos Usuários (convite enviado ou vencido) e "Assinado, não muda" em Preparar (antes só no mouse) |
| Datas | `resources/js/lib/format.ts` | `formatDate` com a barra só em tabela; `formatDateTime` nas frases e nas listas de detalhes |
| Data e hora em tabela | `Components/ui/UiDateCell.vue` (novo em 20/11) | Última alteração de Envelopes e Modelos e a Data de Envios em massa (data em cima, hora embaixo) |
| Link de texto | `Components/ui/UiButton.vue` com `variant="link"` | "Ver todos", "Dispensar", "Ver detalhes", "Ver todas as notificações", "Pagar", "Abrir", "Remover" (cupom), "ou contratar agora" |
| Voltar nas Configurações | `Layouts/SettingsLayout.vue` com `back` (usa o `UiBackLink`) | Contratar plano: "← Plano e cobrança" |
| Ações de Preparar no celular | `Layouts/FocusLayout.vue` (slot `actions`) | abaixo de 640 px, numa barra fixa embaixo, com a principal por último e na largura que sobra |
| Avisos na página | `Components/ui/UiAlert.vue` | convite de dicas e ofertas do `AppLayout` (antes caixa à mão; a linha do plano do Início virou a faixa `.ods-plan-banner` em 02/12/2026) |
| Ação de um clique | `resources/js/composables/useBusyAction.ts` (novo em 25/11) | Enviar para assinatura (Início, Envelopes, Primeiros passos), Assinar, Reenviar e Duplicar (linha da lista e página do envelope), Enviar de novo, Usar e Criar modelo, Enviar documento (Contatos): carregamento no botão e um clique só |
| Botão só de ícone | `Components/ui/UiButton.vue` com `variant="ghost" icon size="sm"` | Preparar: subir, descer e excluir documento, tirar papel, remover destinatário e tirar documento pedido |
| Botão desabilitado com o motivo | `Components/ui/UiTooltip.vue` | Filtrar e Aplicar filtros (período inválido), Salvar de "Conte sobre você", Anular (envelope e envio em massa) sem motivo, Marcar todas como lidas |

## Integridade

As revisões abaixo são anteriores à exclusão definitiva de 02/12/2026: a Lixeira, o Restaurar e o Desfazer de exclusões que elas citam não existem mais (Excluir apaga de vez, com confirmação antes).

### Revisão de 27/11/2026 22:38

**Status: íntegro.** A responsividade em 390 px e 1534 × 694 foi conferida pelo código (classes, quebras e contêineres), sem medição em navegador. Os fluxos do escopo (enviar pelo Início e por Preparar, acompanhar e lembrar, corrigir, modelo e envio em massa, busca e abas, contatos, relatórios, configurações e plano) seguem com uma ação principal por tela, os extras em Mais opções com o resumo e o rodapé [Cancelar] [Principal] nas janelas; os achados abaixo são o que ainda fugia do kit ou da acessibilidade.

**Achados**

1. Títulos de seção que sumiam para o leitor de tela (o mais grave). Em Preparar, Adicionar documentos, Adicionar destinatários e Adicionar mensagem eram um `<h2>` dentro do `<button>` que abre e fecha a seção. O botão anula a semântica do que tem dentro, e as três seções saíam da lista de títulos: quem navega por títulos não achava as etapas do envio. Em Plano e cobrança, os dois cartões que abrem e fecham estavam certos (o botão dentro do `h3`), mas escritos à mão, um igual ao outro.
2. Cadeado de plano copiado à mão. Em Preparar, três linhas ("Pedir documentos a quem assina…", "O código de acesso…" e a dos lembretes na janela) repetiam o `PlanLock` à mão, sem o caminho para o administrador resolver, e a da janela sem a cor do ícone. O clique no atalho com cadeado (o administrador vai a Plano e cobrança, os outros recebem o aviso) estava copiado no `AppLayout` (menu lateral) e no Início (Usar modelo).
3. Rótulos e sugestões fora do kit em Preparar. O resumo de "Mais opções" ("Pede CPF", "Rubrica"…) e os documentos pedidos eram `span`/`li` com `rounded-sm bg-ink-050` à mão, enquanto Modelos e os webhooks já usam o `UiBadge` neutro para rótulos. As sugestões de documentos pedidos eram botões de 32 px à mão, sem a área de toque de 40 px, a 6 px uma da outra.
4. Dica que o teclado não alcançava:
   - "Assinado, não muda" (documento de uma correção com assinaturas) explicava o motivo só no `v-tooltip` de um parágrafo;
   - a situação dos Usuários ("Convite enviado", "Convite vencido") explicava o prazo e o que fazer só no selo (já registrado como "Para decidir");
   - a ordem de quem já assinou, em Preparar, era um número solto para o leitor de tela.
5. Áreas de toque sobrepostas: subir, descer e excluir documento em Preparar ficavam colados (`gap-0`), e as áreas de 40 px dos botões de 36 se cobriam.
6. Estado e kit:
   - "Dispensar" dos Primeiros passos era um `router.post` solto, sem carregamento nem trava;
   - os links da Ajuda ("Abrir a central de ajuda") e os de Configurações › API (`HelpLinks`) eram `<a class="text-accent-600 hover:underline">` fora de frase, sem a área de toque do link do kit.

**Correções**

- **Novo `resources/js/Components/ui/UiCollapseHeading.vue`.** O botão fica dentro do título (`as` h2 ou h3, `aria-expanded` e `aria-controls`), com as formas `section` e `card`. Ele substitui as três seções de Preparar e os dois cartões de Plano e cobrança, com o mesmo desenho. A vitrine (`Pages/Dev/Ui.vue`) ganhou o exemplo.
- **`Components/Plans/PlanLock.vue` com `inline`.** Mostra o cadeado, a frase do slot (com o `plan` no escopo) e, para o administrador, "Ver planos" em outra aba, para o rascunho ficar onde está (o mesmo caminho do aviso de limite do mês). As três linhas de Preparar passaram a usá-lo. **`useFeature().openLocked(chave, nome)`** reúne o clique do menu lateral e o do Usar modelo do Início. A referência do assistente (`resources/assistant/referencia/envelope-preparar.md`) acompanha.
- **Rótulos e sugestões:** o resumo de "Mais opções" e os documentos pedidos usam o `UiBadge` neutro (o "(opcional)" sem negrito). As sugestões usam o `UiChip` sem o X, a 8 px uma da outra. O botão do `UiChip` passou a `inline-flex` com `gap-1`, para o ícone antes do texto, sem mudar o chip do filtro de Envelopes.
- **Dicas pelo teclado:** "Assinado, não muda" e a situação dos Usuários ganharam o ⓘ do `UiInfoTip`, com o nome do documento ou da pessoa. A ordem de quem já assinou ganhou "Ordem de assinatura:" em `sr-only`.
- **Toque:** `gap-2` entre subir, descer e excluir documento.
- **Estado e kit:** "Dispensar" usa o `useBusyAction`, com o carregamento no link. "Abrir a central de ajuda" (`Components/Support/HelpArticles.vue`) e os `Components/Settings/HelpLinks.vue` passaram a `UiButton variant="link" external`, com o aviso de outra aba.
- **`docs/design-system.md`:** novas linhas Título que abre e fecha, Recurso fora do plano e Rótulo estático na tabela de componentes.

**Verificações executadas:** `vue_tsc`, `eslint`, `build` e `php_tests` (842 aprovados, 1 ignorado, 13.847 asserções), todos passando, e `pint` na conclusão. Nenhuma rota, prop do Inertia, permissão, controller, texto jurídico ou regra de negócio mudou. A única mudança de comportamento é o "Ver planos" ao lado dos três cadeados de Preparar, só para o administrador e em outra aba, igual ao do aviso de limite.

**Para decidir**

- **Escolher numa lista dentro da janela:** "Mover para pasta" (`MoveDialog`) e "Novo envio em massa" (escolha do modelo em `Pages/Batches/Index.vue`) repetem a mesma opção à mão (`rounded-sm px-3 py-2.5 hover:bg-ink-050`), que age no clique e fica sem o rodapé [Cancelar] [Principal]. Um componente de lista de escolha depende da decisão já registrada (manter o clique único ou passar a escolher e confirmar).
- **Várias ações principais na mesma tela:** no Início (Aguardando você) e na lista de Envelopes, cada linha "Assinar" é um botão principal. Hoje é intencional, porque é a ação da vez de quem assina, mas pede a regra de qual principal vale numa lista.
- Seguem os itens das revisões anteriores: "Ver todos" da busca global pelo teclado (12 px, `tabindex="-1"`), o cabeçalho de detalhe (`UiDetailHeader`), o contraste do `ink-500` em metadados e Restaurar na linha da Lixeira de Contatos e Usuários. A central de ajuda continua fora deste repositório e pode citar o "Ver planos" novo dos cadeados de Preparar. Saíram desta lista, por terem sido resolvidos hoje, as linhas de cadeado em Preparar, o tom "etiqueta" (o `UiBadge` neutro já servia) e a dica dos Usuários.

### Revisão de 25/11/2026 08:54

**Status: íntegro.** A responsividade em 390 px e 1534 × 694 foi conferida pelo código (classes, quebras e contêineres), sem medição em navegador. O `UiProgress` e o `UiCount` da revisão "Componentes e design system" de hoje já estavam adotados em toda a área (menu, abas, envio em massa e consumo do plano), sem cópia à mão.

**Achados**

1. Estado que faltava (o mais grave). As ações que criam ou mandam algo com um clique chamavam `router.post` solto, sem carregamento e sem trava. Um clique duplo em **Enviar para assinatura** criava dois rascunhos, em **Usar** criava dois envelopes do mesmo modelo, e em **Reenviar** mandava o convite duas vezes. Os lugares eram o Início (o bloco de envio, Primeiros passos e Assinar), Envelopes (o cabeçalho, o vazio e a ação da linha: Assinar, Reenviar, Restaurar e Duplicar), a página do envelope (Assinar, Restaurar, Reenviar e os dois Enviar de novo), Modelos (Criar, Usar e Restaurar) e Contatos (Enviar documento). Sem carregamento também ficavam "Cancelar pedido" em Plano e cobrança e "Cancelar o que falta" no envio em massa.
2. Links de texto à mão (`text-accent-600 hover:underline`, sem a área de toque de 40 px nem o foco do kit). Em Preparar eram seis: Ver planos, Adicionar papel, Mais opções, Pedir/Alterar documentos pedidos, Remover código e Adicionar instrução (estes dois em 12 px). Fora dele:
   - na página do envelope, Ver selfie/documento pessoal e Ver os arquivos enviados;
   - no Perfil, Cancelar troca e "Receba um link por e-mail";
   - em Plano e cobrança, "Tudo o que vem em todos os planos";
   - no pagamento, "Tenho um cupom de desconto";
   - no sino, Marcar todas como lidas (12 px);
   - no `AppLayout`, Voltar ao Superadmin.
3. Botões só de ícone à mão em Preparar: subir, descer e excluir documento (36 px sem a `.ods-hit`), tirar papel (28 px), remover destinatário e tirar documento pedido. Faltava a dica em quatro deles, e o remover dizia "destinatário 2" no lugar do nome.
4. Botão desabilitado sem dizer o motivo:
   - Filtrar e Aplicar filtros com o período inválido;
   - Salvar em "Conte sobre você";
   - Anular sem motivo, no envelope (`VoidDialog`) e no envio em massa. O `VoidDialog` também aceitava um motivo só de espaços.
5. Acessibilidade:
   - os botões da linha (Assinar, Reenviar, Baixar, Restaurar, Usar) se repetiam sem dizer de qual envelope ou modelo;
   - as abas da página do envelope e da página Notificações não tinham nome de grupo.

**Correções**

- **Novo composable `resources/js/composables/useBusyAction.ts`.** `run(chave, url)` faz o POST e mantém `busy` até a resposta, e o botão usa `:loading="busy === chave"`. Ele cobre todas as cópias do achado 1: `Pages/Home.vue` (o bloco mostra o anel e fica desabilitado), `Pages/Envelopes/Index.vue`, `Pages/Envelopes/Show.vue`, `Pages/Templates/Index.vue` e `Pages/Contacts/Index.vue`. "Cancelar pedido" (`Pages/Settings/Plan.vue`) e "Cancelar o que falta" (`Pages/Batches/Show.vue`) ganharam o carregamento próprio. A lista de envelopes e a de modelos põem o nome em `sr-only` no botão da linha, e o Início faz o mesmo no Assinar.
- **Os 14 links passaram a `UiButton variant="link"`.** No Perfil, Cancelar troca e o link da senha mostram o carregamento. Nos que abrem uma janela, o nome da pessoa ou do documento vai em `sr-only` ou no `aria-label`. O "Ver planos" continua abrindo em outra aba (`external`, `target="_blank"`), para o rascunho ficar onde está. Os links dentro de uma frase continuam como `<a>`: "verificar", o e-mail do remetente, "Plano e cobrança" no limite do envio em massa, "Fale com o suporte" e "Abra a cobrança".
- **Os seis botões de ícone de Preparar passaram a `UiButton variant="ghost" icon size="sm"`, com a dica.** O remover usa o nome da pessoa e fica `relative` no computador, para a `.ods-hit` não cobrir o cartão.
- **`UiTooltip` com o motivo** nos botões do achado 4, crescendo com o rodapé no celular (`max-sm:flex-1`). No `VoidDialog`, o motivo é conferido sem os espaços.
- **`label` no `UiTabs`:** "Seções do envelope" e "Filtrar notificações".
- **`docs/design-system.md`:** a linha Link de texto ampliada e as linhas Ação de um clique e Botão só de ícone na tabela de componentes.

**Verificações executadas:** `vue_tsc`, `eslint`, `build`, `pint` e `php_tests` (853 aprovados, 1 ignorado, 14.218 asserções), todos passando. Nenhuma rota, prop do Inertia, permissão, controller, texto jurídico ou regra de negócio mudou.

**Para decidir**

- **Linhas de cadeado em Preparar.** "Pedir documentos… faz parte do plano X", "O código de acesso faz parte do plano X" e a dos lembretes na janela repetem à mão o que o `Components/Plans/PlanLock.vue` faz. O `PlanLock` do administrador é um botão que vai a Plano e cobrança na mesma aba, o que faria perder o rascunho. Centralizar pede uma forma em linha, com o link em outra aba, e a escolha de qual desenho vale.
- **Resumo de "Mais opções" e documentos pedidos.** Os rótulos "Pede CPF", "Rubrica" e as pílulas dos documentos pedidos são escritos à mão (`rounded-sm bg-ink-050`). O `UiChip` é interativo e o `UiBadge` é a pílula de situação, e nenhum dos dois serve para um rótulo estático. Isso pede um tom "etiqueta" no kit.
- **Dica dos Usuários.** A dica da situação ("Convite vencido…") fica num `UiBadge` sem foco e não chega pelo teclado.
- Seguem os itens das revisões anteriores: "Ver todos" da busca global pelo teclado, o cabeçalho de detalhe (`UiDetailHeader`), o contraste do `ink-500` em metadados, Restaurar na linha da Lixeira de Contatos e Usuários, e a escolha de pasta sem rodapé. A central de ajuda continua fora deste repositório.

### Revisão de 22/11/2026 22:57

**Status da revisão por código:** correções aplicadas. A avaliação de 390 px e 1534 × 694 considera as classes, as quebras e os contêineres de rolagem, sem medição em navegador.

- **Início e Preparar.** Ao selecionar mais de dez arquivos, o Início descartava silenciosamente os excedentes. Agora explica o limite antes de criar o envelope e orienta a acrescentar os demais em Preparar. Os dois seletores consultam `resources/js/lib/envelopeFiles.ts`. Em Preparar, nomes longos de documentos quebram por inteiro. `resources/js/Layouts/FocusLayout.vue` identifica a etapa com um título também no celular, e o formulário usa a largura de `.ods-frame` de `resources/css/workspace.css`.
- **Autenticação e datas.** Preparar, o detalhe do envelope e a página de assinatura usam o mesmo mapa de Bootstrap Icons em `resources/js/lib/authMethodIcons.ts`. O Início usa `formatDateTime` de `resources/js/lib/format.ts` nas frases do plano e no nome acessível da data da atividade.
- **Listas.** Em `resources/js/Pages/Envelopes/Index.vue`, Limpar filtros também remove remetente, período explícito e envio em massa, inclusive no resultado vazio. A aba e a ordenação são preservadas. Em `resources/js/Pages/Batches/Show.vue`, a aba Não enviadas inclui as linhas canceladas e as que falharam, em acordo com a contagem do resumo.
- **Notificações.** `resources/js/Components/Notifications/NotificationList.vue` mostra o carregamento na troca de filtro e oferece Tentar de novo se a consulta falhar, inclusive depois de uma consulta bem-sucedida. Isso evita apresentar avisos da aba anterior sob o novo filtro no sino e na página.
- **Configurações.** Dados da empresa usa `resources/js/Components/Plans/PlanLock.vue` para identificar o plano dos lembretes automáticos. O desligamento administrativo oculta o controle. Em `resources/js/Components/Settings/ApiConnectedApps.vue`, as permissões ficam sob o nome quando a coluna não cabe, e o último uso ganha rótulo no celular.

**Verificações executadas.** Passaram `vue_tsc`, `eslint`, `build`, `pint` e `php_tests`. A suíte PHP registrou 840 testes aprovados, 1 ignorado e 14.035 asserções.

**Para decidir.** Seguem em aberto os itens das revisões anteriores, incluindo a navegação até Ver todos na busca global, o padrão de cabeçalho de detalhe e a confirmação ao mover para pasta.

### Revisão de 20/11/2026 20:56

**Status: íntegro.**

**Achados**

1. Padrões copiados no lugar do kit:
   - a célula "data em cima, hora embaixo" escrita em três listas (Envelopes, Modelos e Envios em massa), duas com um
     `time()` local e a terceira inline, todas tirando a hora com `formatDate(x).split('| ')[1]`;
   - links de texto à mão (`text-sm font-medium text-accent-600 hover:underline`, sem a área de toque de 40 px) nos
     cabeçalhos de cartão e nas linhas: "Ver todos" (2) e "Dispensar" no Início, "Ver detalhes" na página do envelope,
     "Ver todas as notificações" no sino, "Pagar" (2) e "ou contratar agora" em Plano e cobrança, "Ver plano e
     cobrança" em Dados da empresa, "Remover" do cupom no pagamento e "Abrir" (2) no detalhe do envio em massa;
   - a linha do plano do Início e o convite de dicas e ofertas do `AppLayout` como caixas à mão (raio de cartão, sem o
     canto reto nem o papel de aviso do `UiAlert`);
   - o "Voltar aos planos" do pagamento como botão fantasma nas ações do título, no lugar do `UiBackLink` das páginas
     de detalhe;
   - a tabela de linhas do detalhe do envio em massa fora do painel do `UiDataTable`;
   - os dois "Carregar" da área de envio de Preparar desenhados à mão (`rounded-md`, 500, 32 e 40 px), fora das medidas
     do botão do kit.
2. Medidas e identidade:
   - "Lembretes e expiração" em Preparar com 40 px e raio próprio, ao lado da Categoria (campo de 48 px) na mesma linha;
   - o campo do Pix copia e cola com 40 px, ao lado do botão Copiar de 48 px;
   - os marcadores numerados dos Primeiros passos redondos (a marca pede canto reto, como a ordem de assinatura na página
     do envelope);
   - o atalho "Usar modelo" fora do plano trocava o ícone do recurso pelo cadeado (no menu lateral, o ícone fica e o
     cadeado vai no fim).
3. Celular: em Preparar, **Enviar para assinatura** (a ação principal do fluxo) ficava no cabeçalho, no alto da tela,
   longe do polegar, e encurtado para "Enviar"/"Salvar".
4. Estados e próxima ação:
   - "Marcar todas como lidas" (sino e página Notificações) e "Responder" (Primeiros passos, no "acessar como")
     desabilitados sem dizer o motivo;
   - Modelos e Contatos sem resultado na pesquisa, sem o botão para limpar a pesquisa (Envelopes já tinha);
   - o Cancelar da janela "Conte sobre você" como botão secundário (nas outras janelas é o fantasma).
5. Acessibilidade:
   - links que abrem em outra aba sem avisar: o PDF em Preparar (também sem `rel="noopener"`), "Abrir" dos documentos
     enviados na página do envelope, "Fale com o suporte"/"Fale com a gente" em Plano e cobrança, "Abra a cobrança",
     "Baixar boleto (PDF)" e "Abrir a cobrança" no pagamento;
   - "Abrir" e "Pagar" repetidos nas linhas sem dizer de qual envelope ou cobrança;
   - o fechar da Ajuda (32 px) e o enviar da conversa (32 px) sem a `.ods-hit`.

**Correções**

- Kit: `Components/ui/UiDateCell.vue` (novo), com a data, a hora e o `<time>`; as três cópias trocadas e os `time()`
  locais removidos; exemplo na vitrine (`Pages/Dev/Ui.vue`, coluna Última alteração).
- Os 13 links de texto passaram a `UiButton variant="link"` (com o nome da linha em `sr-only` em "Abrir" e "Pagar", e
  o cupom no `aria-label` do "Remover").
- Início: linha do plano e o convite de dicas e ofertas (`AppLayout`) com o `UiAlert` (`accent`, ou `warning` quando
  pede ação; o convite com o ícone do WhatsApp da conversa e as respostas embaixo do texto, sem mudar o texto);
  marcadores em `rounded-canto-sm`; "Usar modelo" fora do plano com o ícone do recurso, o cadeado no fim e o plano no
  nome acessível; Cancelar fantasma; a dica do "Responder" no "acessar como".
- `Layouts/SettingsLayout.vue` com o `back` (o `UiBackLink`); o pagamento usa "← Plano e cobrança" e deixa o botão das
  ações; a referência do assistente (`resources/assistant/referencia/plano-e-cobranca.md`) acompanha.
- Preparar: "Lembretes e expiração" com a `ods-field` (48 px, o raio e a borda dos campos); os "Carregar" com as
  classes do botão do kit (`ods-button--primary`, sm e md; continuam `span`, porque a área toda é o rótulo do campo de
  arquivo); o PDF com `rel="noopener"` e o aviso de outra aba; "elimina" → "exclui" nos comentários.
- `Layouts/FocusLayout.vue`: abaixo de 640 px, as ações saem do cabeçalho para uma barra fixa compacta embaixo (com a
  margem da área segura do iPhone), a principal por último e na largura que sobra; o botão mostra sempre o nome inteiro
  (**Enviar para assinatura**, **Enviar correções**, **Salvar modelo**); a referência do assistente
  (`envelope-preparar.md`) acompanha.
- Pagamento: o campo do Pix com a `ods-field` (a altura do Copiar); avisos de outra aba nos links e botões externos.
- Detalhe do envio em massa: as linhas dentro do `UiDataTable`.
- "Marcar todas como lidas" com a dica "Nenhuma notificação não lida." (`UiTooltip`) no sino e na página; Modelos e
  Contatos com **Limpar pesquisa** no estado vazio da busca; `.ods-hit` no fechar da Ajuda e no enviar da conversa.
- `docs/design-system.md`: linhas Voltar (o `back` do `SettingsLayout`), Data e hora em tabela e Link de texto na
  tabela de componentes; a barra de baixo de Preparar em "Celular e layout responsivo".

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js`, `vite build`, `vendor/bin/pint --test` e
`php artisan test` (825 passando, 1 ignorado, 13.852 asserções), todos passando. Nenhuma rota, prop do Inertia,
permissão, controller ou regra de negócio mudou. A responsividade em 390 px e em 1534 × 694 foi conferida pelo código
(classes e quebras), sem medição em navegador.

**Para decidir**

- **"Ver todos" da busca global pelo teclado**: o link de cada grupo (Envelopes, Modelos, Contatos) fica fora das
  setas (`tabindex="-1"`), e o Enter sem item escolhido abre o primeiro resultado. Pôr "Ver todos" como a última opção
  de cada grupo muda a ordem visual da lista de resultados.
- **Central de ajuda (fora deste repositório)**: os artigos que citam "no celular, **Enviar**" em Preparar ou o "Voltar
  aos planos" do pagamento precisam do texto novo (barra de baixo com **Enviar para assinatura**; "← Plano e cobrança").
- ~~**Botões de lida e arquivar do aviso** (`NotificationItem`): 26 px a 2 px um do outro; a `.ods-hit` pede 8 px entre
  vizinhos, o que muda o desenho da linha do sino.~~ Resolvido em 20/11/2026 (revisão "Celular e acessibilidade"): 40 px
  só na tela de toque, sem mudar o desenho com o mouse.
- Seguem as decisões registradas antes: cabeçalho de detalhe (`UiDetailHeader`), contraste do `ink-500` em metadados,
  Restaurar na linha da Lixeira de Contatos e Usuários, escolher pasta sem rodapé e "Guardar e fechar" no `FocusLayout`
  (`docs/interface/assinatura-e-acesso.md`).

### Revisão de 19/11/2026 20:20

**Pastas e envelopes.** Criar e renomear pasta usavam formulários distintos, sem indicar a gravação ou associar o erro ao nome. `resources/js/Components/FolderNameDialog.vue` atende aos dois fluxos com `UiModal`, `UiInput` e `UiButton`. A lista de envelopes agora usa **Continuar correção** para retomar uma correção aberta. A janela de mover indica o caminho Envelopes › Pastas › Nova pasta. O histórico recente usa `formatDateTime`. Ao compartilhar um link, o aviso de cópia vem do resultado da operação.

**Modelos, planos e configurações.** `resources/js/Components/Plans/PlanLock.vue` identifica o plano dos envios em massa em Modelos e dos webhooks em Configurações › API. O administrador consegue abrir Plano e cobrança pelo cadeado. Em Preparar, o bloqueio dos lembretes pelo plano identifica a oferta, e o desligamento administrativo oculta os controles. Os destaques de recursos incluídos usam `resources/js/Components/ui/UiIconAvatar.vue`.

**Envio em massa.** Escolher uma planilha acima de 2 MB mantinha a prévia anterior disponível para envio. A escolha de outro arquivo agora invalida a prévia, e a troca fica bloqueada durante o envio. `resources/js/Components/Batches/BatchPeople.vue` apresenta função, nome e contato na conferência e no acompanhamento, com quebra de linha no celular.

**Ajuda e acessibilidade.** A busca de artigos usa `resources/js/Components/ui/UiSearchError.vue` para permitir repetir a consulta após uma falha. Ao mudar o termo, descarta a resposta anterior. Os grupos de abas da Ajuda e da API têm nomes acessíveis.

**Status das verificações: aprovado.** Após as correções, passaram `vue-tsc --noEmit`, `eslint resources/js`, `vite build` e `vendor/bin/pint --test`. A suíte `php artisan test` concluiu com 825 testes aprovados, 1 ignorado e 13.852 asserções. A avaliação de responsividade em 390 px e 1534 × 694 foi feita por inspeção do código, sem medição em navegador.

**Para decidir.** Permanecem as decisões registradas em 17/11 sobre o cabeçalho de detalhe, contraste, restauração na linha e confirmação ao mover para pasta.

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
   (`WhatsAppIcon`, glifo do Bootstrap Icons).
5. Acessibilidade:
   - o `aria-label` do `UiCheckbox` ia para o `<label>` em volta, não para a caixa ("Selecionar todos" das tabelas);
   - a caixa "Selecionar todos" de Envelopes sem o estado parcial (Contatos já tinha);
   - a função do modelo no cartão do destinatário (12 px) em `ink-500`;
   - links da central de ajuda (painel Ajuda) abrindo em outra aba sem avisar, e as amostras de cor da legenda de
     Relatórios lidas como conteúdo.

**Correções**

- Kit: `UiBackLink` (novo); `UiCheckbox` genérico, com `value` (a lista dos marcados) e o `aria-label` na caixa; `hint`
  no `UiSegmented`; `inherit` e o slot `label` no `UiDetail`; `resources/js/lib/notificationIcons.ts` (ícone de cada tipo
  de aviso).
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
  `docs/design-system.md` e `docs/interface/componentes-e-design-system.md` atualizados.

**Verificações executadas**: `vue-tsc --noEmit`, `eslint resources/js`, `vite build`, `php artisan test` (783 passando,
1 ignorado), `vendor/bin/pint --test` e `sanitize-evidence --check`, todos passando. Nenhum arquivo PHP, rota, prop do
Inertia, permissão ou regra de negócio mudou.

**Para decidir**

- **Cabeçalho de detalhe** (já registrado em "Componentes e design system"): a página do envelope e a do envio em massa
  montam o cabeçalho cada uma do seu jeito (situação, título, metadados, ação principal e ⋮); um `UiDetailHeader`
  depende de escolher o padrão.
- **Contraste do `ink-500` em texto**: segue em metadados pequenos (canal "WhatsApp"/"SMS" sob o celular na página do
  envelope, categoria dos artigos da Ajuda); trocar o token ou os textos é decisão de identidade, como registrado antes.
- A caixa de entrada usa o `UiPageTabs` para trocar o feed (desde 28/11/2026; antes o `UiTabs` sublinhado), com o filtro e a lista no mesmo painel branco (`UiFilterBar` e `UiListPanel`); o menu do sino segue com o `UiTabs`. As listas do servidor usam `UiPageTabs` e cada visão conserva seu endereço, inclusive quando a navegação parte da visão geral.
- **Restaurar na Lixeira de Contatos**: em Envelopes e Modelos o Restaurar é o botão da linha; em Contatos e Usuários fica
  só no ⋮ (e na seleção em lote). Trazer o botão para a linha muda a coluna de ações dessas tabelas.
- **Escolher pasta sem rodapé**: "Mover para pasta" (`MoveDialog`) é uma lista de opções que age no clique, sem o rodapé
  [Cancelar] [Principal]; fechar fica no X e no Esc. Manter assim (um clique a menos) ou passar a escolher e confirmar.
