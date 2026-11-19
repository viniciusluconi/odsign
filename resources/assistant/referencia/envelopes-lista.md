# Lista de envelopes, pastas e ações em lote

## Para que serve
Aqui você acompanha todos os envelopes que pode ver e age sobre eles: assinar, reenviar, corrigir, anular, baixar, duplicar, excluir e restaurar. Também organiza os envelopes em pastas e altera vários de uma vez.

## Onde fica
- Abra **Envelopes** no menu. O título da página é **Envelopes**.
- Quando você abre uma pasta, o título passa a ser o nome da pasta.

## Topo da página
- **Enviar para assinatura**: cria um envelope novo e abre a preparação.
  - Só aparece se o plano permite enviar envelopes e se você não tem o perfil Visualizador.
- Menu **⋮** (**Mais ações da lista**):
  - **Exportar CSV**: baixa uma planilha com os envelopes da lista, respeitando a aba e os filtros aplicados. O limite é de 5.000 envelopes por arquivo. A planilha inclui a categoria de cada envelope.
  - **Renomear pasta** e **Excluir pasta**: aparecem só quando você está dentro de uma pasta. Veja a seção "Pastas".

## Abas de situação
As abas ficam no topo da lista:
- **Todos**: todos os envelopes que você pode ver.
- **Aguardando você**: envelopes em que é a sua vez de assinar. Valem os envelopes enviados ao seu e-mail. Mostra um contador.
- **Rascunhos**: envelopes preparados e ainda não enviados. Mostra um contador. Por padrão aparecem só os seus rascunhos, inclusive para administradores.
- **Em curso**: envelopes enviados que ainda aguardam assinaturas, incluindo os que estão em correção.
- **Concluídos**: todos já assinaram.
- **Expiram em breve**: envelopes em curso cujo prazo de expiração vence nos próximos 7 dias.
- **Lixeira**: envelopes excluídos, que podem ser restaurados.

## Quem vê o quê
- **Remetente**: vê os envelopes que enviou e os que recebeu.
- **Administrador** e **Visualizador**: veem os envelopes de toda a conta. Podem usar o filtro **Remetente**:
  - **Enviados por mim**: mostra só os seus envelopes, enviados e recebidos.
  - **Todos os remetentes**: mostra os envelopes da conta inteira.
- Para administradores e Visualizadores, a linha mostra **De:** com o nome do remetente quando o envelope não foi enviado por você.

Sobre alterar envelopes:
- Só o **administrador** ou o **remetente do próprio envelope** pode alterá-lo. Isso inclui reenviar, corrigir, anular, excluir, restaurar, editar e mover para pasta.
- Quem apenas recebeu o envelope, ou é Visualizador, vê **Abrir** no lugar dessas ações.

## Busca e filtros
- **Pesquisar envelopes**: procura pelo nome do envelope, pelo código do envelope (completo) ou pelo nome ou e-mail de um destinatário. Pressione Enter ou clique em **Filtrar** para atualizar a lista.
- **Período** considera a data da última alteração.
  - Opções: **Últimas 24 horas**, **Últimos 7 dias**, **Últimos 15 dias**, **Últimos 30 dias**, **Últimos 6 meses**, **Últimos 12 meses** e **Qualquer data**. Em **Personalizado**, digite ou escolha **A partir de** e **Até** no calendário. O intervalo inclui os dois dias.
  - Se você não escolher nada, a lista mostra os últimos 6 meses.
  - Com texto na busca, ela procura em qualquer data.
- **Mais filtros** dá acesso a remetente e categoria. **Aplicar filtros** atualiza a lista e **Cancelar** descarta as alterações feitas nessa janela.
- **Remetente**: só para administrador e Visualizador (veja acima).
- **Situação** permite usar **Marcar todos** ou selecionar individualmente **Em curso**, **Concluído**, **Recusado**, **Anulado**, **Expirado** e **Rascunho**. Clique em **Filtrar** para aplicar.
- **Categoria**: só aparece se a conta já tem envelopes com categoria escolhida na preparação. A opção **Todas** remove o filtro.
- **Envio em massa: (nome)**:
  - Esse filtro aparece quando você chega pela tela de envios em massa, ao ver os envelopes de um envio.
  - Clicar no filtro abre o envio em massa.
  - O **X** remove o filtro.
- **Limpar filtros**: volta a busca, a situação, a categoria e a data ao padrão. Não remove o filtro de envio em massa nem a escolha de remetente.

## Colunas, ordenação e paginação
- **Nome**: nome do envelope, **Para:** com os destinatários e, quando for o caso, **De:**. Clique no nome para abrir o envelope.
- **Situação**: andamento das assinaturas. Em telas pequenas, aparece abaixo do nome.
- **Última alteração**: data e hora. Em telas menores, aparece como tempo relativo ao lado dos destinatários.
- Para ordenar, clique no título de **Nome**, **Situação** ou **Última alteração**. Cada clique alterna entre ordem crescente e decrescente. O padrão é a última alteração, da mais recente para a mais antiga.
- Na barra acima dos resultados, escolha 5, 10, 25 ou 50. O padrão é 25.

## Botão principal de cada linha
O botão muda conforme a situação do envelope e a sua permissão:

| Situação | Quem pode alterar o envelope | Os demais |
|---|---|---|
| Na **Lixeira** | **Restaurar** | **Abrir** |
| É a sua vez de assinar | **Assinar** (em destaque) | **Assinar** |
| Rascunho | **Editar** | **Abrir** |
| Em correção | **Corrigir** (volta à tela de correção) | **Abrir** |
| Enviado, aguardando assinaturas | **Reenviar** | **Abrir** |
| Concluído | **Baixar** (documento assinado) | **Baixar** |
| Recusado, anulado ou expirado | **Duplicar**, se você pode enviar | **Abrir** |

No celular, o botão **Assinar** aparece logo abaixo do nome.

## Menu de reticências de cada envelope (Mais ações)
- **Continuar editando**: em rascunhos. Só para quem pode alterar o envelope.
- **Continuar correção**: em envelopes em correção. Só para quem pode alterar o envelope.
- **Reenviar**: envia de novo aos destinatários. Aparece em envelopes enviados que aguardam assinaturas. Só para quem pode alterar o envelope.
  - Mensagem: **"(nome)" foi reenviado aos destinatários.**
- **Corrigir**: abre uma confirmação. A correção pausa as assinaturas e leva à tela de preparação. Só para quem pode alterar o envelope.
  - Mensagem: **Faça as correções e envie novamente.**
- **Baixar documento**: em envelopes concluídos, baixa o documento assinado; nos demais, o original. Disponível para todos que veem o envelope.
- **Mover para pasta**: exige pastas no plano e permissão para alterar o envelope.
- **Duplicar**: cria uma cópia como rascunho e abre a preparação. Aparece para quem pode enviar envelopes, ou seja, fora do perfil Visualizador.
  - Mensagem: **Cópia criada como rascunho.**
- **Salvar como modelo**: cria um modelo a partir do envelope. Exige modelos no plano e permissão para enviar.
  - Mensagem: **Modelo criado a partir do envelope.**
- **Histórico**: abre o envelope já no histórico.
- **Anular**: para envelopes em curso, inclusive em correção. Só para quem pode alterar o envelope. Veja a seção abaixo.
- **Excluir**: move o envelope para a **Lixeira**. Só para envelopes que não estão em curso e para quem pode alterá-los.
  - Mensagem: **Envelope excluído.**, com o botão **Desfazer**.
- Na **Lixeira**, o menu só tem **Restaurar**.
  - Mensagem: **Restaurado.**

## Anular envelope
Ao clicar em **Anular**, abre a janela **Anular envelope**. O aviso diz que:
- as assinaturas pendentes são canceladas;
- quem já assinou recebe um e-mail com o motivo;
- quem ainda não assinou perde o acesso ao documento;
- não dá para desfazer.

Como preencher:
- **Motivo da anulação** é obrigatório. Escolha uma das opções:
  - **Uma ou mais partes recusaram os termos**
  - **É necessário atualizar e reenviar o documento**
  - **Outro motivo**: abre o campo **Descreva o motivo**, com até 200 caracteres.
- Com **Outro motivo**, o botão **Anular** só fica disponível depois que você escreve o motivo.
- **Cancelar** fecha a janela sem anular.

O que acontece depois:
- Se der certo, aparece **"(nome)" foi anulado.**
- Se aparecer **Informe o motivo da anulação.**, escolha uma opção ou escreva o motivo.

## Pastas
- As pastas são **pessoais**: cada pessoa vê e usa só as próprias pastas.
- Mover envelopes para pastas exige pastas no plano.
- Se você tentar abrir uma pasta excluída ou de outra pessoa, volta para a lista de todos os envelopes.

Criar uma pasta:
- Abra **Envelopes › Pastas › Nova pasta** no menu.
- O nome é obrigatório e tem até 80 caracteres.
- Depois de criada, aparece **Pasta criada.** e a pasta é aberta.

Renomear uma pasta:
1. Dentro da pasta, abra o menu **⋮** e clique em **Renomear pasta**.
2. Preencha o campo **Nome da pasta** (obrigatório, até 80 caracteres).
3. Clique em **Salvar**. O botão fica indisponível enquanto o campo está vazio. **Cancelar** fecha sem salvar.

Ao salvar, aparece **Pasta renomeada.**

Excluir uma pasta:
- Dentro da pasta, abra o menu **⋮** e clique em **Excluir pasta**. A exclusão vale na hora, sem pedir confirmação.
- Aparece **Pasta excluída. Os envelopes continuam em "Todos os envelopes".**, com o botão **Desfazer**.
- Os envelopes não são excluídos. Se você clicar em **Desfazer**, a pasta volta com os mesmos envelopes e aparece **Pasta restaurada.**

Mover um envelope:
- Use **Mover para pasta** no menu **⋮** do envelope.
- As mensagens possíveis são **Envelope movido para a pasta.** ou **Envelope tirado da pasta.**

## Ações em lote
- Exigem ações em lote no plano. Sem esse recurso, as caixas de seleção nem aparecem.
- Marque a caixa de cada envelope, ou use **Selecionar todos**, que marca os envelopes da página atual.
- Uma barra fixa no rodapé mostra **1 envelope selecionado** ou **N envelopes selecionados**. O **X** desmarca tudo.
- Fora da Lixeira, a barra oferece:
  - **Mover para pasta**: só com pastas no plano.
  - **Excluir**.
- Na **Lixeira**, a barra oferece **Restaurar**.
- O limite é de até 500 envelopes por ação.
- Quem não é administrador só altera os envelopes que enviou. Os outros selecionados são ignorados.

Mensagens das ações em lote:
- **N envelope(s) excluído(s).**, com **Desfazer**. O Desfazer restaura apenas os envelopes excluídos nessa ação.
- **N envelope(s) restaurado(s).**
- **N envelope(s) movido(s).**
- Se a mensagem terminar com **N em curso não foram alterados (anule antes).**, esses envelopes ainda aguardam assinaturas. Anule-os primeiro e depois exclua.

## Mensagens de erro e como resolver
- **A pasta escolhida não existe mais. Atualize a página e tente de novo.**: a pasta foi excluída. Atualize a página e escolha outra pasta.
- **Funcionalidade não disponível no seu plano.**: o recurso de pastas não faz parte do plano. Fale com o administrador da conta sobre mudar de plano.
- **Você não tem permissão para alterar este envelope.** ou **Você não tem permissão para mover este envelope.**: só o administrador ou quem enviou o envelope pode fazer isso.
- **Você não tem acesso a este envelope.**: o envelope não está entre os que você pode ver.

## Lista vazia
- Com filtros aplicados: **Nenhum resultado** – "Tente outro termo ou limpe os filtros." Use o botão **Limpar filtros**.
- **Lixeira**: **A lixeira está vazia** – "Os envelopes excluídos ficam aqui e podem ser restaurados."
- **Aguardando você**: **Nada para você assinar** – "Quando alguém enviar um documento para você, ele aparece aqui."
- **Rascunhos**: **Nenhum rascunho** – "Os envelopes que você começa a preparar e ainda não enviou ficam aqui." Mostra **Enviar para assinatura**, se você pode enviar.
- Demais abas: **Nenhum envelope aqui** – "Envie um documento para assinatura para começar." Mostra **Enviar para assinatura**, se você pode enviar.

## Dúvidas comuns
- **"Não acho um envelope antigo."**
  - Sem busca, a lista mostra só os últimos 6 meses.
  - Digite o nome do envelope, o nome ou e-mail do destinatário, ou escolha **Qualquer data** em **Data**.
- **"Não aparece Excluir no envelope."** Envelopes em curso não podem ser excluídos. Anule o envelope antes.
- **"Não vejo as caixas de seleção."** O plano não inclui ações em lote.
- **"Não vejo Enviar para assinatura nem Duplicar."** Você tem o perfil Visualizador ou o plano não permite enviar.
- **"Sou administrador e não vejo os rascunhos dos colegas."** Por padrão, **Rascunhos** mostra só os seus. Escolha **Todos os remetentes** em **Remetente**.
- **"Sou remetente e não vejo os envelopes dos colegas."** O perfil Remetente vê apenas o que enviou e o que recebeu.
- **"Excluí uma pasta sem querer."** Clique em **Desfazer** no aviso. Os envelopes continuam disponíveis em **Todos**.
- **"Excluí um envelope sem querer."** Clique em **Desfazer** no aviso, ou abra a **Lixeira** e use **Restaurar**.
