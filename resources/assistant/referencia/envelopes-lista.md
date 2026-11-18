# Envelopes: lista, pastas e ações em lote

## Para que serve
Mostra os envelopes da conta: os que você enviou, os que recebeu e, para quem tem acesso, os da equipe. Nesta tela você pode:
- encontrar envelopes;
- abrir, assinar, reenviar, corrigir, anular, baixar, duplicar ou excluir um envelope;
- organizar os envelopes em pastas;
- exportar a lista.

O título da página é **Envelopes**. Quando uma pasta está aberta, o título passa a ser o nome da pasta.

## O que cada perfil vê
- **Administrador:** vê os envelopes de toda a conta e pode alterar qualquer envelope.
- **Remetente:** vê só os envelopes que enviou ou recebeu. Não tem o filtro **Remetente** e só altera os envelopes que ele mesmo enviou.
- **Visualizador:** vê os envelopes da conta, mas não tem **Enviar para assinatura**, **Duplicar** nem **Salvar como modelo**. Só altera os envelopes que ele mesmo enviou. Pode abrir, baixar, ver o histórico e assinar quando for a vez dele.
- Quem apenas recebeu um envelope pode abrir e assinar, mas não pode reenviar, editar, anular nem excluir.
- Para administradores e visualizadores, a linha mostra **De:** com o nome de quem enviou, quando o envelope não foi enviado por você.

## Topo da página
- **Enviar para assinatura:** cria um rascunho e abre a tela de preparação. Aparece apenas se o plano permite enviar envelopes e o perfil não é Visualizador.
- Menu **⋮** (Mais ações da lista):
  - **Exportar CSV:** baixa uma planilha da lista com os filtros que estão aplicados. A planilha traz no máximo 5.000 envelopes.
  - **Renomear pasta** e **Excluir pasta:** aparecem só com uma pasta aberta.

## Abas de situação
As abas ficam no topo da lista:
- **Todos**
- **Aguardando você:** envelopes em que é a sua vez de assinar. Mostra um contador.
- **Rascunhos:** envelopes começados e ainda não enviados. Mostra um contador. Por padrão, aparecem só os seus rascunhos.
- **Em curso**
- **Concluídos**
- **Expiram em breve:** envelopes em andamento que expiram em até 7 dias.
- **Lixeira:** envelopes excluídos, que podem ser restaurados.

## Busca e filtros
- **Pesquisar envelopes:** procura pelo nome do envelope, pelo nome ou e-mail de um destinatário, ou pelo código completo do envelope. A lista se atualiza sozinha logo depois que você para de digitar.
- **Data:** filtra pela data da última alteração. As opções são **Últimas 24 horas**, **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 6 meses**, **Últimos 12 meses** e **Qualquer data**.
  - O padrão é **Últimos 6 meses**.
  - Com texto na busca e nenhuma data escolhida, a busca procura em qualquer data.
- **Remetente:** disponível para administrador e visualizador.
  - **Enviados por mim** mostra só os seus envelopes, ou seja, os que você enviou ou recebeu.
  - **Todos os remetentes** mostra os da conta. É o padrão, exceto na aba **Rascunhos**.
- **Situação:** permite marcar várias opções entre **Em curso**, **Concluído**, **Recusado**, **Anulado**, **Expirado** e **Rascunho**.
- **Categoria:** aparece só se a conta já usou alguma categoria, que é escolhida ao preparar o envelope. A opção **Todas** remove o filtro.
- **Envio em massa: (nome):** aparece quando você chega por Envios em massa › Ver envelopes.
  - Clicar nele abre o envio em massa.
  - O **X** remove esse filtro.
- **Limpar filtros:** volta a busca, a situação, a categoria e a data ao padrão. Não remove o filtro de envio em massa (use o **X** dele) nem a escolha de **Remetente**.

## Colunas, ordenação e páginas
- **Nome:** clique no nome para abrir o envelope. Abaixo do nome aparece **Para:** com os destinatários, ou "—" se ainda não há destinatários.
- **Situação:** mostra a situação e o andamento das assinaturas.
- **Última alteração:** data e hora da última mudança.
- Em telas menores, a situação e o tempo desde a última alteração aparecem abaixo do nome. No celular, o botão **Assinar** aparece logo ali quando é a sua vez.
- Clique em **Nome**, **Situação** ou **Última alteração** para ordenar a lista. Clicar de novo inverte a ordem. O padrão é a alteração mais recente primeiro.
- Você pode mostrar 5, 10, 25 ou 50 envelopes por página. O padrão é 25.

## Botão principal de cada linha
O botão muda conforme a situação do envelope e o que você pode fazer nele:
- **Assinar:** aparece quando é a sua vez e abre a assinatura.
- **Editar:** para rascunhos. Abre a preparação.
- **Corrigir:** para envelopes em correção. Volta à tela de correção.
- **Reenviar:** para envelopes enviados que aguardam assinatura. Mostra o aviso **"(nome)" foi reenviado aos destinatários.**
- **Baixar:** para envelopes concluídos. Baixa o documento assinado.
- **Duplicar:** para envelopes recusados, anulados ou expirados, se você pode enviar.
- **Restaurar:** para envelopes na **Lixeira**.
- **Abrir:** aparece quando você não pode alterar o envelope.

## Menu ⋮ de cada envelope
Cada opção aparece só quando se aplica ao envelope. As opções que alteram o envelope são só para o administrador ou para quem enviou.
- **Continuar editando:** para rascunhos.
- **Continuar correção:** para envelopes em correção.
- **Reenviar:** para envelopes em andamento.
- **Corrigir:** para envelopes em andamento.
  - Antes de continuar, abre uma confirmação, porque a correção pausa as assinaturas.
  - Depois, abre a preparação com o aviso **Faça as correções e envie novamente.**
- **Baixar documento:** baixa o assinado se o envelope está concluído; caso contrário, baixa o original.
- **Mover para pasta:** só se o plano inclui pastas. Os avisos são **Envelope movido para a pasta.** ou **Envelope tirado da pasta.**
- **Duplicar:** cria uma cópia e abre a preparação, com o aviso **Cópia criada como rascunho.**
- **Salvar como modelo:** só se o plano inclui modelos. Mostra o aviso **Modelo criado a partir do envelope.**
- **Histórico:** abre o envelope já no histórico.
- **Anular:** para envelopes em andamento, inclusive em correção.
- **Excluir:** para envelopes que não estão em andamento.
  - O envelope vai para a **Lixeira** com o aviso **Envelope excluído.**
  - O aviso traz o botão **Desfazer**.
- Na **Lixeira**, o menu tem só **Restaurar**, que mostra o aviso **Restaurado.**

## Anular envelope
- A janela **Anular envelope** avisa: "Ao anular, as assinaturas pendentes são canceladas. Quem já assinou recebe um e-mail com o motivo; quem ainda não assinou perde o acesso ao documento. Não dá para desfazer."
- **Motivo da anulação** (obrigatório). Escolha uma das opções:
  - **Uma ou mais partes recusaram os termos**
  - **É necessário atualizar e reenviar o documento**
  - **Outro motivo:** abre o campo **Descreva o motivo**, com até 200 caracteres.
- O botão **Anular** fica desativado enquanto **Outro motivo** estiver marcado e o campo estiver vazio.
- Depois de anular, aparece o aviso **"(nome)" foi anulado.**

## Pastas
- Cada pasta é pessoal: só quem a criou vê a pasta e pode renomeá-la ou excluí-la.
- Quando uma pasta é criada, a lista abre nela com o aviso **Pasta criada.**
- **Renomear pasta:**
  - O campo **Nome da pasta** é obrigatório e aceita até 80 caracteres.
  - **Salvar** fica desativado se o nome estiver vazio.
  - Depois de salvar, aparece o aviso **Pasta renomeada.**
- **Excluir pasta:**
  - A pasta é excluída na hora, sem confirmação.
  - Aparece o aviso **Pasta excluída. Os envelopes continuam em "Todos os envelopes".**, com o botão **Desfazer**.
  - Ao desfazer, a pasta volta com os mesmos envelopes e aparece o aviso **Pasta restaurada.**
- Se você abrir uma pasta que foi excluída, ou que não é sua, a tela volta para a lista geral.

## Ações em lote
- Só existem se o plano inclui ações em lote. Sem essa funcionalidade, as caixas de seleção nem aparecem.
- Marque os envelopes um a um, ou use a caixa do cabeçalho para selecionar todos os envelopes **da página atual**.
- A barra de seleção mostra quantos estão marcados, por exemplo "3 selecionados", e permite limpar a seleção.
- Ao trocar de página, a seleção da página anterior se perde.
- Ações disponíveis fora da Lixeira:
  - **Mover para pasta:** só se o plano inclui pastas.
  - **Excluir:** mostra o aviso **N envelope(s) excluído(s).** com **Desfazer**. O Desfazer restaura apenas os envelopes excluídos nessa ação.
- Ação disponível na **Lixeira**:
  - **Restaurar:** mostra o aviso **N envelope(s) restaurado(s).**
- Ao mover, aparece o aviso **N envelope(s) movido(s).**
- Quem não é administrador só altera os envelopes que enviou. Os outros envelopes selecionados são ignorados sem aviso, por isso o número no aviso pode ser menor que o de selecionados.
- Envelopes em andamento não são excluídos. Nesse caso, o aviso termina com **N em curso não foram alterados (anule antes).** Para resolver, anule o envelope e depois exclua.

## Lista vazia
- Com filtros aplicados, aparece **Nenhum resultado**, com **Limpar filtros**.
  - Se o único filtro for o de envio em massa, não há esse botão: remova o filtro pelo **X**.
- Na Lixeira: **A lixeira está vazia**.
- Em Aguardando você: **Nada para você assinar**.
- Em Rascunhos: **Nenhum rascunho**, com **Enviar para assinatura** se você pode enviar.
- Nas outras abas: **Nenhum envelope aqui**, com **Enviar para assinatura** se você pode enviar.

## Mensagens de erro e como resolver
- **Você não tem permissão para alterar este envelope.** ou **Você não tem permissão para mover este envelope.**
  - Só o administrador ou quem enviou o envelope pode fazer isso. Peça a um deles.
- **Você não tem acesso a este envelope.**
  - O envelope não está visível para o seu perfil.
- **A pasta escolhida não existe mais. Atualize a página e tente de novo.**
  - A pasta foi excluída. Atualize a página e escolha outra pasta.
- **Funcionalidade não disponível no seu plano.**
  - O plano não inclui pastas. É preciso mudar de plano para usar essa opção.
- **Informe o motivo da anulação.**
  - Escolha um motivo ou descreva o motivo em **Outro motivo**.

## Dúvidas comuns
- **"Não acho um envelope antigo":**
  - A lista mostra só os últimos 6 meses. Escolha **Qualquer data** ou digite algo na busca.
  - Confira também o filtro **Remetente** e a aba que está aberta.
- **"Não vejo as caixas de seleção":** o plano não inclui ações em lote.
- **"Não vejo Mover para pasta":** o plano não inclui pastas, ou você não é o administrador nem quem enviou o envelope.
- **"Não consigo excluir um envelope":** envelopes em andamento precisam ser anulados antes.
- **"Excluí uma pasta e sumiram os envelopes":** os envelopes não foram apagados. Eles continuam na lista geral, em **Todos**.
