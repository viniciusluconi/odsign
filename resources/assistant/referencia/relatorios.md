# Relatórios

## Para que serve
A página **Relatórios** mostra um panorama dos envelopes em um período: quantos foram enviados e concluídos, a taxa de conclusão, o tempo médio até a conclusão e a situação dos demais. Ela também mostra um gráfico de utilização e permite baixar a lista desses envelopes em planilha (**Exportar CSV**).

## Onde fica
É a página com o título **Relatórios**, aberta pelo menu do ODSign. No topo ficam o título e o botão **Exportar CSV**. Logo abaixo fica o filtro **Período**, seguido dos cartões de números e do gráfico **Utilização de envelopes**.

## O que cada perfil vê
- **Administrador:** vê os envelopes de toda a conta.
- **Remetente e visualizador:** veem apenas os envelopes que eles mesmos enviaram. Quem não enviou nenhum envelope no período verá os números zerados.

A mesma regra vale para os cartões, o gráfico e o arquivo exportado.

## Filtro Período
- Clique em **Período** e escolha uma das opções:
  - **Últimos 7 dias**
  - **Últimos 30 dias**
  - **Últimos 90 dias**
  - **Últimos 365 dias**
- O padrão é **Últimos 30 dias**.
- Não existe período personalizado, como escolher datas específicas. Só essas quatro opções estão disponíveis.
- O período considera a **data de criação** do envelope, contando a partir do início do dia correspondente. Um envelope criado antes do período não entra no relatório, mesmo que tenha sido enviado ou concluído dentro dele.
- Ao trocar o período, os cartões e o gráfico são atualizados na hora.

## Cartões de números
Os quatro principais ficam na primeira linha:
- **Enviados:** envelopes do período que já foram enviados. Rascunhos não entram.
- **Concluídos:** envelopes do período que estão concluídos.
- **Taxa de conclusão:** percentual de concluídos sobre enviados, arredondado para número inteiro, por exemplo **75%**.
- **Tempo médio até concluir:** média, em horas, entre o envio e a conclusão dos envelopes concluídos, com até uma casa decimal, por exemplo **26,5 h**.

A situação dos demais fica na segunda linha:
- **Em curso:** envelopes enviados que ainda estão em andamento, aguardando assinaturas ou em correção.
- **Recusados:** envelopes recusados por algum destinatário.
- **Anulados:** envelopes anulados.
- **Expirados:** envelopes que passaram do prazo.

Os rascunhos não aparecem em nenhum cartão.

## Gráfico "Utilização de envelopes"
- Cada barra mostra os envelopes **Enviados** (cor mais clara). Dentro dela, a parte em cor mais escura mostra quantos deles estão **Concluídos**. A legenda aparece no canto do cartão.
- O agrupamento das barras depende do período:
  - **7 e 30 dias:** uma barra por dia.
  - **90 dias:** uma barra por semana.
  - **365 dias:** uma barra a cada 30 dias.
- Os grupos são contados de hoje para trás. Por isso, a primeira barra (a mais antiga) pode cobrir menos dias que as outras.
- Passe o mouse (ou toque) em uma barra para ver os detalhes:
  - de um dia: "data: 3 enviados, 1 concluído";
  - de um intervalo: "data a data: 10 enviados, 4 concluídos".
- Abaixo do gráfico aparecem a data inicial e a data final.
- A altura das barras é proporcional à barra com mais envios no período.
- O gráfico organiza os envelopes pela **data de envio**. A parte "concluídos" de uma barra mostra os envelopes enviados naquele dia que já foram concluídos, e não os envelopes concluídos naquele dia.

## Exportar CSV
- Clique em **Exportar CSV** para baixar um arquivo de planilha com os envelopes do período selecionado.
- O arquivo segue o mesmo período e a mesma regra de perfil da tela, no formato da exportação da lista de envelopes.
- O nome do arquivo indica o período, por exemplo "relatorio-30-dias".
- O arquivo inclui todos os envelopes criados no período, inclusive os que ainda estão em rascunho.
- Os envelopes vêm do mais recente para o mais antigo, com limite de **5.000 envelopes**. Se houver mais que isso, só os 5.000 mais recentes entram. Para pegar os demais, escolha um período menor.

## Avisos e indicações na tela
- **"Nenhum envelope enviado no período."** aparece no gráfico quando nenhum envelope do período foi enviado. Para resolver:
  - escolha um período maior em **Período**;
  - se você não é administrador, lembre que só aparecem os envelopes enviados por você.
- **"—" em Taxa de conclusão** indica que não houve envelopes enviados no período, então não há como calcular o percentual.
- **"—" em Tempo médio até concluir** indica que nenhum envelope do período foi concluído ainda.

## Dúvidas comuns
- **"Meus números são diferentes dos do administrador."** É esperado. O administrador vê a conta inteira, e os demais perfis veem só os próprios envios.
- **"Enviei um envelope ontem e ele não aparece."** Provavelmente ele foi criado antes do início do período, que é contado pela data de criação. Escolha um período maior.
- **"A soma das barras não bate exatamente com o cartão Enviados."** Pode haver pequena diferença:
  - os cartões contam pela data de criação, e o gráfico organiza pela data de envio;
  - o gráfico cobre exatamente o número de dias do período, terminando hoje.
- **"Onde vejo os rascunhos?"** Eles não aparecem nos cartões nem no gráfico, mas estão no arquivo de **Exportar CSV**.
- **"O tempo médio está em horas; como leio em dias?"** Divida por 24. Por exemplo, **48 h** equivale a cerca de 2 dias.
- **"Posso escolher datas específicas?"** Não. Use uma das opções de **Período**: 7, 30, 90 ou 365 dias.
