# Lista de envelopes, pastas e ações em lote

## Para que serve
Mostra os seus envelopes, separados por pasta. Nesta tela você pode:
- pesquisar e filtrar envelopes;
- agir sobre um envelope (assinar, reenviar, corrigir, anular, baixar, copiar, eliminar);
- eliminar, restaurar ou mover vários envelopes de uma vez;
- exportar a lista em CSV.

## Onde fica
Na área **Envelopes**. O título da página mostra a pasta aberta.

## Pastas do sistema
- **Todos os envelopes**: todos os envelopes que você pode ver.
- **Ação necessária**: envelopes em andamento em que você é destinatário e ainda não concluiu a sua parte.
- **Rascunhos**: envelopes criados e ainda não enviados.
- **Em curso**: envelopes enviados e aguardando assinaturas.
- **Concluídos**: envelopes com todas as assinaturas.
- **Expiram em breve**: envelopes em andamento com prazo de expiração nos próximos 7 dias.
- **Eliminados**: envelopes eliminados, que ainda podem ser restaurados.

## Pastas próprias
- Cada usuário tem as suas pastas. Elas não aparecem para os outros usuários da conta.
- O nome da pasta é obrigatório e pode ter até 80 caracteres.
- Ao criar uma pasta, aparece **Pasta criada.** e a pasta nova é aberta. Ao renomear, aparece **Pasta renomeada.**
- Um envelope dentro de uma pasta continua aparecendo em **Todos os envelopes** e nas demais pastas do sistema.
- **Excluir pasta**: aparece quando uma pasta própria está aberta.
  - A exclusão acontece na hora, sem pedido de confirmação.
  - Os envelopes não são apagados: apenas saem da pasta.
  - Mensagem: **Pasta eliminada. Os envelopes continuam em "Todos".**

## Quem vê o quê (perfis)
- **Administrador** e **visualizador**:
  - veem, por padrão, todos os envelopes da conta;
  - podem usar o filtro **Remetente**.
- **Remetente**:
  - vê apenas os envelopes que enviou e os que recebeu para assinar;
  - não vê o filtro **Remetente**.

## Botões do topo
- **Enviar para assinatura**
  - Cria um rascunho e abre a tela de preparação do envelope.
  - Não aparece para o perfil visualizador nem quando o plano não inclui envio de envelopes.
- **Exportar CSV**
  - Baixa um arquivo com os envelopes da pasta e dos filtros atuais. Inclui todas as páginas, até 5.000 envelopes.
  - Colunas: ID, Assunto, Estado, Remetente, Destinatários, Enviado em, Concluído em e Última alteração.
  - Os campos são separados por ponto e vírgula, e os acentos são preservados.
  - Disponível para todos os perfis.

## Pesquisa e filtros
- **Pesquisar envelopes**
  - Procura pelo nome (assunto) do envelope, pelo ID exato do envelope ou pelo nome ou e-mail de um destinatário.
  - A lista se atualiza sozinha logo depois que você para de digitar.
- **Data**
  - Opções: **Últimas 24 horas**, **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 6 meses**, **Últimos 12 meses** ou **Qualquer data**.
  - O filtro considera a data da última alteração do envelope.
  - **O padrão é Últimos 6 meses.**
- **Remetente** (apenas administrador e visualizador)
  - **Enviados por mim**: mostra só os envelopes que você enviou ou recebeu.
  - **Todos os remetentes**: mostra os envelopes de toda a conta.
- **Estado**
  - Permite marcar mais de uma opção: **Em curso**, **Concluído**, **Recusado**, **Anulado**, **Expirado** e **Rascunho**.
- **Limpar filtros**
  - Aparece quando há pesquisa, estado marcado ou data diferente de 6 meses.
  - Volta a data para 6 meses, mas não altera o filtro **Remetente**.

## A tabela
- **Colunas:**
  - **Nome**: clique para abrir os detalhes do envelope. Logo abaixo aparece "Para:" com os destinatários.
  - **Estado**: mostra o andamento das assinaturas.
  - **Última alteração**: data e hora.
- **Ordenação:** clique no título de uma coluna para ordenar; clique de novo para inverter. O padrão é a alteração mais recente primeiro.
- **Paginação:** escolha 5, 10, 25 ou 50 envelopes por página. O padrão é 25.
- **No celular:**
  - o estado aparece abaixo do nome e algumas colunas ficam ocultas;
  - o botão principal não aparece, apenas o menu de três pontos;
  - para assinar pelo celular, toque no nome do envelope para abrir os detalhes.

## Botão principal de cada envelope
O botão muda conforme a situação do envelope:

| Situação | Botão | O que faz |
|---|---|---|
| Eliminado | **Restaurar** | Devolve o envelope à lista |
| Rascunho | **Editar** | Abre a preparação |
| É a sua vez de assinar | **Assinar** (em destaque) | Abre a assinatura |
| Em andamento | **Reenviar** | Reenvia aos destinatários |
| Concluído | **Baixar** | Baixa o documento assinado |
| Recusado, anulado, expirado etc. | **Copiar** | Cria uma cópia em rascunho |

## Menu de três pontos (Mais ações)
"Pode gerenciar" significa ser administrador ou o remetente do envelope.

| Ação | Quando aparece | Resultado |
|---|---|---|
| **Continuar editando** | Rascunho, se você pode gerenciar | Abre a preparação |
| **Reenviar** | Em andamento, se você pode gerenciar | **"[assunto]" foi reenviado aos destinatários.** |
| **Corrigir** | Em andamento, se você pode gerenciar | Abre a preparação com **Faça as correções e envie novamente.** Ao reenviar: **Correções enviadas aos destinatários.** |
| **Baixar documento** | Sempre | Concluído: documento assinado. Nos demais casos: documento original |
| **Copiar** | Sempre | **Cópia criada como rascunho.** e abre a preparação da cópia |
| **Salvar como modelo** | Se o plano inclui modelos | **Modelo criado a partir do envelope.** |
| **Histórico** | Sempre | Abre os detalhes do envelope com o histórico |
| **Anular** | Em andamento, se você pode gerenciar | Abre a janela de anulação (veja abaixo) |
| **Eliminar** | Quando não está em andamento, se você pode gerenciar | **Envelope eliminado.** com a opção **Desfazer** |
| **Restaurar** | Na pasta **Eliminados**, se você pode gerenciar | **Restaurado.** |

Um envelope em andamento não pode ser eliminado: é preciso anulá-lo antes.

## Anular envelope
- A janela informa que:
  - as assinaturas pendentes são canceladas;
  - quem já assinou recebe um e-mail com o motivo;
  - quem ainda não assinou perde o acesso ao documento.
- **Motivo da anulação \*** (obrigatório). Opções:
  - **Uma ou mais partes recusaram os termos**
  - **É necessário atualizar e reenviar o documento**
  - **Outro motivo**: abre um campo de texto de até 200 caracteres. O botão **Anular** só fica ativo depois que o texto é preenchido.
- Confirme em **Anular**. Mensagem: **"[assunto]" foi anulado.**
- Para sair sem anular, use **Cancelar**.
- Erro **Informe o motivo da anulação.**: escolha um motivo ou descreva o motivo em **Outro motivo**.

## Ações em lote
- **Como selecionar:**
  - marque a caixa de cada envelope, ou use a caixa do cabeçalho para selecionar todos da página atual;
  - surge uma barra com **N selecionado(s)** e **Limpar seleção**;
  - a seleção vale apenas para a página exibida.
- **Fora da pasta Eliminados:**
  - **Mover para pasta**
    - Aparece apenas se o plano inclui pastas.
    - Escolha uma das suas pastas ou **Remover da pasta**.
    - Se você ainda não tem pastas, aparece **Crie uma pasta primeiro.**
    - Mensagem: **N envelope(s) movido(s).**
  - **Eliminar**
    - Mensagem: **N envelope(s) eliminado(s).** com a opção **Desfazer**.
    - Envelopes em andamento não são eliminados. A mensagem acrescenta: **N em curso não foram alterados (anule antes).**
- **Na pasta Eliminados:**
  - **Restaurar**. Mensagem: **N envelope(s) restaurado(s).**
- **Permissões:** quem não é administrador só consegue alterar em lote os envelopes que enviou. Os demais selecionados são ignorados e não entram na contagem da mensagem.

## Listas vazias
- Com pesquisa e sem resultados: **Nenhum resultado** – "Tente outro termo ou limpe os filtros."
- Pasta vazia: **Nenhum envelope aqui** – "Envie um documento para assinatura para começar.", com o botão **Enviar para assinatura** (se o seu perfil e o seu plano permitirem).

## Mensagens de erro
- **Você não tem permissão para alterar este envelope.**
  - Aparece quando você tenta editar, reenviar, corrigir, anular, eliminar ou restaurar um envelope que não enviou.
  - Como resolver: peça ao remetente ou a um administrador da conta.
- **Você não tem acesso a este envelope.**
  - Aparece quando o envelope não está visível para o seu usuário.
  - Como resolver: peça ao remetente ou a um administrador para verificar o acesso.

## Dúvidas comuns
- **"Não encontro um envelope antigo."**
  1. Por padrão, a lista mostra apenas os últimos 6 meses. Mude **Data** para **Qualquer data**.
  2. Confira se você está em **Todos os envelopes**.
  3. Confira os filtros **Estado** e **Remetente**.
- **"Moví/eliminei menos envelopes do que selecionei."**
  - Envelopes em andamento não são eliminados.
  - Quem não é administrador só altera os envelopes que enviou.
- **"Não aparece o botão Eliminar."**
  - O envelope está em andamento. Anule-o primeiro.
- **"Eliminei por engano."**
  - Clique em **Desfazer** na mensagem que aparece logo após a exclusão.
  - Se a mensagem já sumiu, abra **Eliminados** e use **Restaurar**.
- **"Não vejo Mover para pasta / Salvar como modelo / Enviar para assinatura."**
  - Essas opções dependem do plano.
  - **Enviar para assinatura** também não aparece para o perfil visualizador.
- **"O envelope está em Ação necessária, mas não aparece Assinar."**
  - Com ordem de assinatura, o botão só aparece quando chega a sua vez.
