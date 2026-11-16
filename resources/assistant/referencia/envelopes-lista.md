# Lista de envelopes, pastas e ações em lote

## Para que serve
É a área **Envelopes**, onde o cliente acompanha todos os envelopes que enviou ou recebeu. Nela é possível:
- pesquisar e filtrar envelopes;
- abrir, assinar, reenviar, corrigir, baixar, copiar, anular ou eliminar um envelope;
- organizar envelopes em pastas pessoais;
- aplicar ações em vários envelopes de uma vez;
- exportar a lista em CSV.

O título da página mostra a pasta que está aberta.

## Pastas do sistema
- **Todos os envelopes**: tudo o que a pessoa pode ver.
- **Ação necessária**: envelopes em andamento em que você é destinatário e ainda não assinou.
- **Rascunhos**: envelopes começados e ainda não enviados.
- **Em curso**: envelopes enviados que ainda estão em andamento, inclusive os que estão em correção.
- **Concluídos**: envelopes assinados por todos.
- **Expiram em breve**: envelopes em andamento com prazo de expiração nos próximos 7 dias.
- **Eliminados**: envelopes eliminados. Daqui eles podem ser restaurados.

## Quem vê o quê (perfis)
- **Administrador**: vê os envelopes de toda a conta e pode alterar qualquer um deles.
- **Remetente**: vê apenas os envelopes que enviou e os que recebeu. Pode alterar apenas os que ele mesmo enviou. O filtro **Remetente** não aparece para esse perfil.
- **Visualizador**: vê os envelopes de toda a conta, mas não envia. O botão **Enviar para assinatura** não aparece para ele, e ele não altera envelopes de outras pessoas.
- O botão **Enviar para assinatura** também depende de o plano permitir o envio de envelopes.

## Botões do topo
- **Enviar para assinatura**: cria um rascunho e abre a tela de preparação do envelope.
- **Exportar CSV**: baixa uma planilha com os envelopes da pasta e dos filtros atuais. O limite é de 5.000 envelopes por exportação. A planilha não depende dos envelopes que estão selecionados.
- **Excluir pasta**: aparece apenas dentro de uma pasta criada por você (veja "Pastas pessoais").

## Pesquisa e filtros
- **Pesquisar envelopes**: busca pelo nome do envelope, pelo nome ou e-mail de um destinatário, ou pelo código exato do envelope. A lista se atualiza sozinha logo depois que você para de digitar.
- **Data**: considera a data da última alteração do envelope. As opções são:
  - **Últimas 24 horas**
  - **Últimos 7 dias**
  - **Últimos 30 dias**
  - **Últimos 6 meses** (é o padrão)
  - **Últimos 12 meses**
  - **Qualquer data**
- **Remetente** (somente para administrador e visualizador): **Enviados por mim** ou **Todos os remetentes**.
- **Estado**: permite marcar mais de uma opção entre **Em curso**, **Concluído**, **Recusado**, **Anulado**, **Expirado** e **Rascunho**.
- Filtro **Envio em massa: (nome)**: aparece quando você chega à lista pelos envelopes de um envio em massa.
  - Clique nele para abrir o envio em massa.
  - Clique no X para remover o filtro.
- **Limpar filtros**: apaga a pesquisa e o estado, e volta a data para **Últimos 6 meses**. Ele não remove o filtro de envio em massa (que sai pelo X) nem muda o filtro **Remetente**.

## A tabela
- Colunas:
  - **Nome**, com a linha "Para:" listando os destinatários;
  - **Estado**, com o andamento das assinaturas;
  - **Última alteração**.
- Para ordenar, clique em **Nome**, **Estado** ou **Última alteração**. O primeiro clique ordena do maior para o menor; o segundo clique inverte. Sem escolha, a lista vem dos alterados mais recentemente para os mais antigos.
- Clique no nome do envelope para abrir os detalhes.
- No celular, o estado aparece embaixo do nome. Quando falta a sua assinatura, o botão **Assinar** também aparece ali.
- Paginação: 5, 10, 25 (padrão) ou 50 envelopes por página.

## Botão principal de cada envelope
O botão ao lado de cada envelope muda conforme a situação:

| Situação | Botão | O que acontece |
|---|---|---|
| Eliminado | **Restaurar** | O envelope volta. Aviso: "Restaurado." |
| Rascunho | **Editar** | Abre a preparação do envelope. |
| Em correção | **Corrigir** | Volta para a tela de correção. |
| Falta a sua assinatura | **Assinar** (em destaque) | Abre a assinatura do documento. |
| Enviado, aguardando outras pessoas | **Reenviar** | Reenvia aos destinatários. Aviso: ""(nome do envelope)" foi reenviado aos destinatários." |
| Concluído | **Baixar** | Baixa o documento assinado (o documento com a trilha de assinaturas). |
| Recusado, anulado ou expirado | **Copiar** | Cria uma cópia como rascunho. |

## Menu de mais ações (⋮)
- **Continuar editando**: aparece em rascunhos.
- **Continuar correção**: aparece em envelopes em correção.
- **Reenviar**: aparece em envelopes enviados e ainda em andamento.
- **Corrigir**: aparece em envelopes enviados e ainda em andamento. Abre a preparação com o aviso "Faça as correções e envie novamente."
- **Baixar documento**: baixa o documento assinado se o envelope estiver concluído. Nos outros casos, baixa o documento original. Cada download fica registrado no histórico do envelope.
- **Copiar**: cria um rascunho com o mesmo conteúdo e o abre. Aviso: "Cópia criada como rascunho."
- **Salvar como modelo**: aparece apenas se o plano incluir modelos. Aviso: "Modelo criado a partir do envelope."
- **Histórico**: abre os detalhes do envelope já mostrando o histórico.
- **Anular**: aparece em envelopes em andamento, inclusive em correção (veja a seção seguinte).
- **Eliminar**: aparece em envelopes que não estão em andamento.
  - O efeito é imediato.
  - Aviso: "Envelope eliminado.", com o botão **Desfazer**.
  - O envelope vai para **Eliminados**.
- Num envelope eliminado, o menu mostra apenas **Restaurar**.

As opções **Continuar editando**, **Continuar correção**, **Reenviar**, **Corrigir**, **Anular**, **Eliminar** e **Restaurar** só aparecem para o administrador ou para quem enviou o envelope.

## Anular um envelope
Ao escolher **Anular**, abre a janela **Anular envelope**, com este aviso: "Ao anular, as assinaturas pendentes são canceladas. Quem já assinou recebe um e-mail com o motivo; quem ainda não assinou perde o acesso ao documento. Não dá para desfazer."

- **Motivo da anulação** é obrigatório. As opções são:
  - **Uma ou mais partes recusaram os termos**
  - **É necessário atualizar e reenviar o documento**
  - **Outro motivo**: abre um campo **Descreva o motivo**, com até 200 caracteres. O botão **Anular** só fica ativo depois que o motivo é preenchido.
- Ao confirmar em **Anular**, aparece o aviso ""(nome do envelope)" foi anulado." Para desistir, use **Cancelar**.
- Erro "Informe o motivo da anulação.": escolha um motivo ou descreva o seu em **Outro motivo**.

## Ações em lote
1. Marque a caixa ao lado de cada envelope. A caixa **Selecionar tudo** marca todos os envelopes da página atual.
2. Aparece uma barra com "1 selecionado" ou "N selecionados" e os botões:
   - fora de **Eliminados**: **Mover para pasta** (apenas se o plano incluir pastas) e **Eliminar**;
   - em **Eliminados**: **Restaurar**;
   - **Limpar seleção**, que desmarca tudo.

Regras:
- O limite é de até 500 envelopes por ação.
- Quem não é administrador altera apenas os envelopes que enviou. Os demais selecionados são ignorados, e por isso o número no aviso pode ser menor que o de selecionados. Um visualizador, por exemplo, normalmente verá "0 envelope(s) eliminado(s)."
- Envelopes em andamento não são eliminados. É preciso anulá-los antes.

Avisos:
- "N envelope(s) eliminado(s).", com o botão **Desfazer**, que restaura os envelopes.
- "N envelope(s) restaurado(s)."
- "N envelope(s) movido(s)."
- Quando algum envelope foi pulado, o aviso acrescenta: "N em curso não foram alterados (anule antes)." Para resolver, anule esses envelopes e repita a ação.

## Pastas pessoais
- As pastas são de cada usuário: só você vê e organiza as suas.
- O nome da pasta é obrigatório e tem até 80 caracteres.
  - Ao criar, aparece o aviso "Pasta criada." e a pasta abre.
  - Ao renomear, aparece o aviso "Pasta renomeada."
- **Mover para pasta** abre uma janela com a lista das suas pastas. Clique em uma pasta para mover os envelopes selecionados para ela.
  - **Remover da pasta** tira os envelopes da pasta.
  - Se você ainda não tem pastas, a janela mostra "Crie uma pasta primeiro."
- Um envelope colocado numa pasta continua aparecendo também em **Todos os envelopes**.
- **Excluir pasta** (dentro da pasta):
  - Vale na hora, sem pedido de confirmação.
  - Aviso: "Pasta eliminada. Os envelopes continuam em "Todos os envelopes".", com o botão **Desfazer**.
  - Os envelopes não são apagados. Se a pasta for restaurada, eles voltam com ela, e aparece o aviso "Pasta restaurada."
- Ao tentar abrir uma pasta eliminada ou que não é sua, você é levado para **Todos os envelopes**.

## Lista vazia
- Com filtros ativos: "Nenhum resultado – Tente outro termo ou limpe os filtros.", com o botão **Limpar filtros**.
- Em **Eliminados**: "Nenhum envelope eliminado – Os envelopes eliminados ficam aqui e podem ser restaurados."
- Em **Ação necessária**: "Nada para você assinar – Quando alguém enviar um documento para você, ele aparece aqui."
- Em **Rascunhos**: "Nenhum rascunho – Os envelopes que você começa a preparar e ainda não enviou ficam aqui."
- Nas outras pastas: "Nenhum envelope aqui – Envie um documento para assinatura para começar."
- Em **Rascunhos** e nas outras pastas, quem pode enviar vê também o botão **Enviar para assinatura**.

## Mensagens de erro de permissão
- "Você não tem permissão para alterar este envelope.": aparece ao tentar editar, corrigir, reenviar, anular, eliminar ou restaurar um envelope que você não enviou, sem ser administrador. Peça a ação a quem enviou o envelope ou a um administrador da conta.
- "Você não tem acesso a este envelope.": aparece ao tentar ver, copiar ou baixar um envelope que não aparece na sua lista. Peça acesso a um administrador ou a quem enviou o envelope.

## Dúvidas comuns
- **"Meu envelope antigo sumiu."** O filtro **Data** começa em **Últimos 6 meses**. Mude para **Últimos 12 meses** ou **Qualquer data**.
- **"Não vejo envelopes dos colegas."** O remetente vê apenas os próprios envelopes e os que recebeu. O administrador e o visualizador precisam escolher **Todos os remetentes** no filtro **Remetente**.
- **"Não consigo eliminar um envelope."** Envelopes em andamento não podem ser eliminados. Use **Anular** primeiro.
- **"Eliminei sem querer."** Clique em **Desfazer** no aviso. Se o aviso já sumiu, abra **Eliminados** e use **Restaurar**.
- **"Não aparece Mover para pasta / Salvar como modelo."** Esses recursos dependem do plano da conta.
- **"Excluí a pasta e perdi os envelopes?"** Não. Eles continuam em **Todos os envelopes**.
