# Relatórios

## Para que serve
Mostra um resumo dos envelopes de um período: quantos foram enviados, concluídos, recusados, anulados e expirados, a taxa de conclusão e o tempo médio até a conclusão. Também traz um gráfico de uso e permite baixar os dados em planilha.

## Onde fica
No menu do app, em **Relatórios**.

## Quem vê o quê
- **Administrador:** vê os números de todos os envelopes da conta.
- **Remetente e visualizador:** veem apenas os envelopes que eles mesmos enviaram.

A mesma regra vale para o gráfico, para a exportação e para as listas abertas pelos cartões.

## Período
- No filtro **Período**, escolha **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 90 dias** ou **Últimos 365 dias**.
- O período padrão é **Últimos 30 dias**.
- Entram no relatório os envelopes **criados** dentro do período, contando desde o início do primeiro dia.
- Ao trocar o período, a página se atualiza com os novos números.

## Cartões de números
- **Enviados:** envelopes do período que já foram enviados, em qualquer situação.
- **Concluídos:** envelopes finalizados.
- **Taxa de conclusão:** concluídos divididos por enviados, em porcentagem arredondada. Aparece **—** quando nenhum envelope foi enviado.
- **Tempo médio até concluir:** média de horas entre o envio e a conclusão, considerando só os concluídos, com uma casa decimal (ex.: **12,5 h**). Aparece **—** quando não há envelope concluído.
- **Em curso:** envelopes enviados que ainda não terminaram.
- **Recusados**, **Anulados** e **Expirados:** envelopes em cada uma dessas situações.

### Ao clicar em um cartão
- Os cartões de contagem (**Enviados**, **Concluídos**, **Em curso**, **Recusados**, **Anulados**, **Expirados**) abrem a lista de envelopes já filtrada por aquela situação, com o mesmo recorte de remetente.
- O período da lista acompanha o do relatório: 7 dias abre em 7 dias e 30 dias abre em 30 dias. Como a lista não tem a opção de 90 dias, **90 dias abre em 6 meses** e **365 dias abre em 12 meses**.
- **Taxa de conclusão** e **Tempo médio até concluir** são cálculos e não abrem lista.

## Gráfico "Utilização de envelopes"
- Cada barra mostra os envelopes **Enviados** (cor mais clara). Dentro dela, a parte mais escura mostra quantos desses já estão **Concluídos**.
- O tamanho de cada barra depende do período:
  - 7 e 30 dias: um dia por barra.
  - 90 dias: uma semana por barra.
  - 365 dias: 30 dias por barra.
- Os grupos são contados de hoje para trás. Por isso, a primeira barra pode cobrir menos dias que as outras.
- Ao passar o cursor ou tocar em uma barra, aparecem a data ou o intervalo e os totais. Exemplo: "10/11/2026 a 16/11/2026: 5 enviados, 3 concluídos".
- Abaixo do gráfico aparecem a data inicial e a data final.
- Sem envios no período, aparece **Nenhum envelope enviado no período.**

## Exportar CSV
- O botão **Exportar CSV**, no topo, baixa uma planilha com os envelopes do período escolhido.
- A planilha segue o mesmo recorte de remetente da tela e o mesmo formato da exportação da lista de envelopes.
- O nome do arquivo indica o período, por exemplo "relatorio-30-dias".
- O arquivo traz no máximo **5.000 envelopes**, os mais recentes primeiro.
- Também podem vir rascunhos criados no período, que não aparecem nos cartões.

## Dúvidas comuns
- **"A lista aberta pelo cartão mostra mais envelopes que o número do cartão."** Isso é esperado nos períodos de 90 e 365 dias, porque a lista abre em 6 ou 12 meses. Ajuste o período na própria lista, se precisar.
- **"Não vejo os envelopes dos meus colegas."** Só o administrador vê a conta inteira. Os demais perfis veem apenas o que enviaram.
- **"Taxa ou tempo médio aparecem com —."** Não houve envio (taxa) ou não houve conclusão (tempo médio) no período.
- **"Um envelope concluído agora não aparece."** O relatório considera a data de **criação** do envelope. Se ele foi criado antes do período, escolha um período maior.
- **"Rascunhos não aparecem nos cartões."** Os cartões contam apenas envelopes enviados e suas situações. Rascunhos só podem aparecer no CSV.
- **"O que significa 'concluídos' em cada barra?"** São os envelopes enviados naquele dia ou intervalo que já estão concluídos. Não indica o dia em que foram concluídos.
