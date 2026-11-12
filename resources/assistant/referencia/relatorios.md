# Relatórios

## Para que serve
Mostra um resumo de como os envelopes estão sendo usados: quantos foram enviados, concluídos, recusados, anulados ou expirados, quantos ainda estão em andamento, a taxa de conclusão e o tempo médio até a conclusão. Também traz um gráfico diário e um botão para exportar os dados em planilha.

## Onde fica
Na área **Relatórios** do app. O título da página é **Relatórios**.

## Quem vê o quê
- **Administrador:** vê os números de todos os envelopes da conta.
- **Demais perfis (remetente, visualizador):** veem apenas os envelopes em que a própria pessoa é a remetente. Se ela não enviou nenhum envelope no período, os números aparecem zerados.

## Escolher o período
- No canto superior direito há o seletor de período, com as opções **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 90 dias** e **Últimos 365 dias**.
- O período padrão é **Últimos 30 dias**.
- Ao trocar a opção, a página é atualizada automaticamente com os novos números.
- O período considera a **data de criação** do envelope. Um envelope criado antes do início do período não entra nos números, mesmo que tenha sido enviado ou concluído dentro dele.

## Cartões de resumo
| Cartão | O que mostra |
|---|---|
| **Enviados** | Envelopes do período que já foram enviados, qualquer que seja a situação atual (concluído, recusado, expirado etc.). |
| **Concluídos** | Envelopes finalizados. |
| **Em curso** | Envelopes enviados que ainda aguardam ação dos destinatários, incluindo os que estão em correção. |
| **Recusados** | Envelopes recusados por algum destinatário. |
| **Anulados** | Envelopes anulados. |
| **Expirados** | Envelopes que passaram do prazo sem serem concluídos. |
| **Taxa de conclusão** | Percentual de concluídos sobre enviados, arredondado para número inteiro (ex.: 85%). |
| **Tempo médio até concluir** | Média, em horas, entre o envio e a conclusão dos envelopes concluídos, com uma casa decimal (ex.: 12,5 h). |

- **Taxa de conclusão** mostra **—** quando não há nenhum envelope enviado no período.
- **Tempo médio até concluir** mostra **—** quando não há nenhum envelope concluído no período.
- Rascunhos, que são envelopes criados e ainda não enviados, não aparecem nos cartões.

## Gráfico "Utilização de envelopes"
- Cada barra corresponde a um dia do período, do mais antigo (à esquerda) para hoje (à direita).
- A parte clara da barra (**Enviados**) indica quantos envelopes foram enviados naquele dia. A parte escura (**Concluídos**) indica quantos desses já foram concluídos.
- A altura das barras é proporcional ao dia com mais envios no período.
- Ao passar o mouse sobre uma barra, aparece o detalhe do dia, por exemplo: "2026-11-10: 5 enviados, 3 concluídos". A data aparece no formato ano-mês-dia.
- O dia é contado pela data de **envio** do envelope.

## Exportar CSV
- O botão **Exportar CSV** baixa a exportação de envelopes em formato de planilha (CSV).
- O período do arquivo não é exatamente o mesmo da tela:
  - com **Últimos 7 dias** ou **Últimos 30 dias** selecionado, o arquivo traz os **últimos 30 dias**;
  - com **Últimos 90 dias**, traz os **últimos 6 meses**;
  - com **Últimos 365 dias**, traz os **últimos 12 meses**.
- A exportação é feita considerando todos os remetentes.

## Dúvidas comuns
- **"A soma dos cartões não bate com Enviados."** Isso é esperado. Os cartões mostram a situação atual de cada envelope, e um envelope pode ter sido anulado antes mesmo de ser enviado. Por isso as contagens não precisam somar exatamente o total de **Enviados**.
- **"O total do gráfico é um pouco diferente do cartão Enviados."** O gráfico agrupa os envios por dia dentro do período exibido. Os cartões contam desde o início do primeiro dia do período, o que pode incluir um dia a mais na borda.
- **"Enviei um envelope antigo esta semana e ele não aparece."** Os números consideram envelopes **criados** dentro do período. Escolha um período maior, como **Últimos 90 dias** ou **Últimos 365 dias**.
- **"Meus números estão zerados / não vejo os envelopes da equipe."** Quem não é administrador vê apenas os envelopes que enviou. Para ver os números de toda a conta, é preciso o perfil de administrador.
- **"Escolhi 7 dias, mas o CSV veio com 30."** É o comportamento da exportação: o menor período disponível no arquivo é de 30 dias.
- **"Por que aparece — na taxa ou no tempo médio?"** Não houve envelopes enviados (no caso da taxa) ou concluídos (no caso do tempo médio) no período escolhido.
