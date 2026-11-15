# Lista de envelopes, pastas e ações em lote

## Para que serve
Esta é a tela principal da área **Envelopes**. Nela você pode:
- ver os envelopes que enviou ou recebeu;
- pesquisar e filtrar;
- organizar os envelopes em pastas;
- exportar a lista;
- agir sobre cada envelope ou sobre vários de uma vez.

O título da página mostra a visão aberta no momento. Pode ser uma das visões fixas ou o nome de uma pasta sua.

## Visões fixas
- **Todos os envelopes**: todos os envelopes que você pode ver.
- **Ação necessária**: envelopes em andamento em que você é destinatário e ainda falta a sua parte.
- **Rascunhos**: envelopes criados e ainda não enviados.
- **Em curso**: envelopes enviados e ainda não finalizados.
- **Concluídos**: envelopes finalizados.
- **Expiram em breve**: envelopes em andamento com data de expiração nos próximos 7 dias.
- **Eliminados**: envelopes que foram eliminados e ainda podem ser restaurados.

## Quem vê o quê (perfis)
- **Administrador**: vê os envelopes de toda a conta e pode alterar qualquer envelope.
- **Remetente**: vê apenas os envelopes que enviou ou recebeu. O filtro **Remetente** não aparece para este perfil. Só altera os envelopes que ele mesmo enviou.
- **Visualizador**: vê os envelopes de toda a conta e não tem o botão **Enviar para assinatura**. Pode abrir, baixar, copiar e ver o histórico. As ações de alteração valem apenas para envelopes que ele mesmo enviou. São elas: **Reenviar**, **Corrigir**, **Anular**, **Eliminar**, **Restaurar** e **Mover para pasta**.

## Botões do topo
- **Enviar para assinatura**: cria um rascunho e abre a tela de preparação do envelope.
  - Aparece só se o seu plano permitir envio.
  - Não aparece para o perfil visualizador.
- **Exportar CSV**: baixa uma planilha com os envelopes do filtro atual.
  - Inclui todas as páginas do resultado, até 5.000 envelopes.
  - Não depende da seleção feita na lista.
  - Colunas: ID, Assunto, Estado, Remetente, Destinatários, Enviado em, Concluído em e Última alteração.
  - Os dados são separados por ponto e vírgula e o arquivo abre no Excel com acentos corretos.
- **Excluir pasta**: aparece apenas quando uma pasta sua está aberta. Veja a seção "Pastas".

## Pesquisa e filtros
- **Pesquisar envelopes**: procura pelo nome do envelope, pelo nome ou e-mail de um destinatário, ou pelo ID exato do envelope. O resultado atualiza sozinho assim que você para de digitar.
- **Data**: filtra pela data da última alteração do envelope.
  - Opções: **Últimas 24 horas**, **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 6 meses**, **Últimos 12 meses** e **Qualquer data**.
  - O padrão é **Últimos 6 meses**.
- **Remetente**: escolha entre **Enviados por mim** e **Todos os remetentes**. Disponível para administrador e visualizador.
- **Estado**: permite marcar mais de uma opção ao mesmo tempo. Opções: **Em curso**, **Concluído**, **Recusado**, **Anulado**, **Expirado** e **Rascunho**.
- **Envio em massa: (nome)**: aparece quando você chega à lista pelos envelopes de um envio em massa.
  - Clicar no nome abre o envio em massa.
  - O "x" remove esse filtro.
- **Limpar filtros**: aparece quando há pesquisa, estado marcado ou data diferente do padrão.
  - Volta a pesquisa e o estado para vazio e a data para 6 meses.
  - Não altera o filtro **Remetente** nem o de envio em massa.

## A tabela
Cada linha mostra:
- **Nome**: o nome do envelope. Clicar nele abre os detalhes. Logo abaixo aparece "Para:" com os destinatários.
- **Estado**: a situação atual, com o andamento e de quem se espera a ação.
- **Última alteração**: data e hora da última mudança.

Ordenação:
- Clique em **Nome**, **Estado** ou **Última alteração** para ordenar. Clique de novo para inverter a ordem.
- O padrão é pela alteração mais recente primeiro.

Itens por página:
- Escolha entre 5, 10, 25 ou 50. O padrão é 25.

No celular:
- O estado aparece abaixo do nome e a coluna de data fica oculta.
- O botão principal da linha também fica oculto. Use o menu ⋮.

## Botão principal de cada linha
O botão muda conforme a situação do envelope:

| Situação do envelope | Botão | O que faz |
|---|---|---|
| Eliminado | **Restaurar** | Devolve o envelope à lista ("Restaurado.") |
| Rascunho | **Editar** | Abre a preparação |
| Aguardando a sua assinatura | **Assinar** (destacado) | Abre a assinatura |
| Enviado, aguardando outros | **Reenviar** | Reenvia aos destinatários pendentes ("**"(nome)" foi reenviado aos destinatários.**") |
| Concluído | **Baixar** | Baixa o documento assinado, com a trilha de assinaturas |
| Recusado, anulado, expirado etc. | **Copiar** | Cria uma cópia como rascunho e abre a preparação ("Cópia criada como rascunho.") |

## Menu ⋮ (mais ações)
- **Continuar editando**: para rascunhos.
- **Reenviar**: para envelopes em andamento.
- **Corrigir**: para envelopes em andamento.
  - Abre a preparação com o aviso "Faça as correções e envie novamente."
  - Os destinatários só voltam a assinar depois que você enviar as correções.
- **Baixar documento**: baixa o documento assinado, se o envelope estiver concluído. Nos demais casos, baixa o documento original.
- **Copiar**: cria um rascunho igual ao envelope.
- **Salvar como modelo**: cria um modelo a partir do envelope ("Modelo criado a partir do envelope."). Aparece só se o seu plano incluir modelos.
- **Histórico**: abre os detalhes do envelope com o histórico.
- **Anular**: para envelopes em andamento, inclusive os que estão em correção.
- **Eliminar**: para envelopes que não estão em andamento.
  - Mostra a mensagem "Envelope eliminado." com o botão **Desfazer**.
- Em envelopes eliminados, o menu mostra apenas **Restaurar**.

As opções **Continuar editando**, **Reenviar**, **Corrigir**, **Anular**, **Eliminar** e **Restaurar** só aparecem para o administrador ou para quem enviou o envelope.

## Anular envelope
Ao clicar em **Anular**, abre a janela **Anular envelope**. Ela avisa que:
- as assinaturas pendentes serão canceladas;
- quem já assinou recebe um e-mail com o motivo;
- quem ainda não assinou perde o acesso ao documento.

Como preencher:
1. Em **Motivo da anulação \***, escolha uma opção:
   - **Uma ou mais partes recusaram os termos**
   - **É necessário atualizar e reenviar o documento**
   - **Outro motivo**
2. Se escolher **Outro motivo**, descreva o motivo em até 200 caracteres. O botão **Anular** só fica ativo depois que o campo é preenchido.
3. Clique em **Anular** para confirmar, ou em **Cancelar** para desistir.

Depois de confirmar, aparece a mensagem "**"(nome)" foi anulado.**"

Se aparecer "**Informe o motivo da anulação.**", escolha ou escreva um motivo e tente de novo.

## Ações em lote
1. Marque as caixas das linhas desejadas. A caixa **Selecionar tudo** marca apenas os envelopes da página atual.
2. Uma barra mostra "**N selecionado(s)**" com as ações disponíveis:
   - Na visão **Eliminados**: **Restaurar**. Mensagem: "N envelope(s) restaurado(s)."
   - Nas demais visões:
     - **Mover para pasta**: aparece só se o seu plano incluir pastas. Mensagem: "N envelope(s) movido(s)."
     - **Eliminar**: mensagem "N envelope(s) eliminado(s)." com o botão **Desfazer**.
   - **Limpar seleção**: desmarca tudo.

Regras:
- Quem não é administrador só altera em lote os envelopes que enviou. Os demais selecionados são ignorados, por isso o número na mensagem pode ser menor que o de selecionados.
- Envelopes em andamento não são eliminados. A mensagem acrescenta: "**M em curso não foram alterados (anule antes).**" Para resolver, anule esses envelopes e elimine depois.
- Ao trocar de página ou de filtro, a seleção mantém apenas os envelopes que continuam visíveis.

## Pastas
- As pastas são pessoais: cada usuário vê apenas as próprias pastas.
- O nome da pasta é obrigatório e pode ter até 80 caracteres.
  - Ao criar, a pasta abre e aparece a mensagem "Pasta criada."
  - Ao renomear, aparece a mensagem "Pasta renomeada."
- A janela **Mover para pasta**:
  - lista as suas pastas;
  - tem a opção **Remover da pasta**;
  - mostra "Crie uma pasta primeiro." se você ainda não tiver nenhuma.
- Um envelope fica em uma pasta por vez. Movê-lo para outra pasta tira ele da anterior.
- **Excluir pasta** apaga a pasta na hora, sem pedir confirmação.
  - Os envelopes não são apagados.
  - Aparece a mensagem "Pasta eliminada. Os envelopes continuam em "Todos"."

## Lista vazia
- Com pesquisa ativa, aparece "**Nenhum resultado**" com a dica "Tente outro termo ou limpe os filtros."
- Sem pesquisa, aparece "**Nenhum envelope aqui**" com a dica "Envie um documento para assinatura para começar." e o botão **Enviar para assinatura**, se o seu perfil e o seu plano permitirem.

## Mensagens de erro
- "**Você não tem permissão para alterar este envelope.**": apenas o administrador ou quem enviou o envelope pode editar, reenviar, corrigir, anular, eliminar ou restaurar. Peça a essa pessoa ou a um administrador da conta.
- "**Você não tem acesso a este envelope.**": o envelope não está visível para o seu perfil. O perfil remetente vê apenas o que enviou ou recebeu.

## Dúvidas comuns
- **Não encontro um envelope antigo.** O filtro **Data** começa em **Últimos 6 meses**. Escolha **Qualquer data** e confira também os filtros **Estado** e **Remetente**.
- **Não vejo os envelopes dos colegas.** O perfil remetente vê apenas os próprios envelopes. Administrador e visualizador podem escolher **Todos os remetentes**.
- **Não consigo eliminar um envelope em andamento.** É preciso anulá-lo antes.
- **Não aparece Mover para pasta ou Salvar como modelo.** Essas opções dependem do plano contratado.
- **Eliminei por engano.** Clique em **Desfazer** logo após eliminar, ou abra **Eliminados** e use **Restaurar**.
- **Não vejo a pasta de um colega.** As pastas são individuais de cada usuário.
