# Relatórios

No menu do ODSign, selecione **Relatórios** para acompanhar quantos envelopes foram enviados, em que situação estão e quanto tempo levaram para ser concluídos.

## Quem vê quais envelopes

- **Administrador:** vê os envelopes de todos os remetentes da conta.
- **Remetente e visualizador:** veem apenas os envelopes em que constam como remetente. Receber um envelope para assinar não faz com que ele entre no relatório de quem o recebeu.

Essa regra vale para os indicadores, o gráfico, as listas abertas pelos cartões e a exportação. A página não indica regras diferentes por plano.

## Escolher o período

Em **Período**, escolha **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 90 dias** ou **Últimos 365 dias**. A seleção padrão é **Últimos 30 dias**, também usada quando o período informado não é válido.

Ao mudar o período, os cartões e o gráfico são atualizados, e **Exportar CSV** passa a usar a nova seleção. O relatório seleciona os envelopes pela **data de criação**, não pela data de conclusão. Assim, um envelope criado antes do período não entra na contagem apenas por ter sido concluído dentro dele.

## Ler os cartões

| Cartão | O que mostra |
|---|---|
| **Enviados** | Total de envelopes do período que chegaram a ser enviados, inclusive os que já foram concluídos, recusados, anulados ou expiraram. Rascunhos não entram nesse total. |
| **Concluídos** | Quantos envelopes do período estão concluídos. |
| **Taxa de conclusão** | Percentual de enviados que estão concluídos, arredondado para um número inteiro. Mostra **—** se não houver envios e **0%** se houver envios, mas nenhuma conclusão. |
| **Tempo médio até concluir** | Tempo médio entre o envio e a conclusão dos envelopes concluídos, em horas, com até uma casa decimal. Mostra **—** quando não há conclusão para calcular a média. |
| **Em curso** | Quantos envelopes continuam em andamento, incluindo os enviados, entregues ou em correção. |
| **Recusados** | Quantos envelopes estão recusados. |
| **Anulados** | Quantos envelopes estão anulados. |
| **Expirados** | Quantos envelopes estão expirados. |

Selecione um cartão de contagem para abrir a lista de envelopes já filtrada pela situação e pelo remetente. **Enviados** abre a lista com todas as situações de envelopes enviados. **Taxa de conclusão** e **Tempo médio até concluir** são cálculos e não abrem listas.

**Por que a lista pode mostrar mais envelopes que o cartão?** Para relatórios de 7 e 30 dias, a lista abre no período correspondente; para 365 dias, abre em 12 meses. No caso de **Últimos 90 dias**, a lista não tem um filtro de 90 dias e abre em **6 meses**, podendo incluir envelopes anteriores. A exportação feita em **Relatórios** mantém os 90 dias selecionados.

## Entender o gráfico

Em **Utilização de envelopes**, a altura total de cada barra representa **Enviados**. A parte mais escura, dentro da mesma barra, representa **Concluídos**. Não some as duas: os concluídos já fazem parte dos enviados. Cada envelope aparece na barra da **data de envio**, mesmo que tenha sido concluído depois.

- Em **Últimos 7 dias** e **Últimos 30 dias**, cada barra representa um dia.
- Em **Últimos 90 dias**, cada barra agrupa até 7 dias.
- Em **Últimos 365 dias**, cada barra agrupa até 30 dias.

Os grupos são contados de hoje para trás; o mais antigo pode ser mais curto. As datas abaixo do gráfico indicam o início e o fim do intervalo exibido. Passe o ponteiro sobre uma coluna para consultar a data ou o intervalo e as quantidades de enviados e concluídos.

Se aparecer **Nenhum envelope enviado no período.**, não há envios para a combinação de período e remetente que você está consultando. Escolha um intervalo maior em **Período** para verificar envios anteriores.

## Exportar os dados

Selecione **Exportar CSV** no topo da página para baixar uma lista de envelopes, não apenas os totais dos cartões. O arquivo usa o mesmo formato da exportação da lista de envelopes e respeita o período de criação e o remetente do relatório.

A exportação inclui **até 5.000 envelopes**, dos mais recentes para os mais antigos. Ela pode incluir rascunhos criados no período, embora eles não sejam contados em **Enviados**. Por isso, a quantidade de envelopes no arquivo não é necessariamente igual ao número desse cartão.
