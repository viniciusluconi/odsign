# Relatórios

## Para que serve
Mostra um resumo dos envelopes de assinatura em um período: quantos foram enviados, concluídos, recusados, anulados e expirados, quantos estão em curso, a taxa de conclusão e o tempo médio até a conclusão. Também traz um gráfico diário e um botão para baixar os dados em planilha (CSV).

## Onde fica
Na página **Relatórios**, que tem esse título no topo da tela.

## O que cada perfil vê
- **Administrador**: vê os números de **todos os envelopes da conta**.
- **Remetente**, **visualizador** e qualquer outro perfil que não seja administrador: vê **apenas os envelopes que a própria pessoa enviou**.
- Por isso, duas pessoas da mesma conta podem ver números diferentes na mesma tela. Isso é esperado.

## Escolher o período
- No canto superior direito há um seletor com as opções **Últimos 7 dias**, **Últimos 30 dias**, **Últimos 90 dias** e **Últimos 365 dias**.
- O período padrão é **Últimos 30 dias**.
- Ao trocar a opção, os cartões e o gráfico são atualizados na hora.
- O período considera os envelopes **criados** dentro dele. Um envelope criado antes do período não entra na conta, mesmo que tenha sido concluído dentro do período.

## Cartões de indicadores
- **Enviados**: envelopes do período que chegaram a ser enviados. Eles continuam contando aqui mesmo que depois tenham sido concluídos, recusados, anulados ou expirados. Rascunhos nunca enviados não entram.
- **Concluídos**: envelopes finalizados, com todas as assinaturas feitas.
- **Em curso**: envelopes enviados que ainda aguardam ação dos destinatários, incluindo os que estão em correção.
- **Recusados**: envelopes recusados por um destinatário.
- **Anulados**: envelopes cancelados pelo remetente.
- **Expirados**: envelopes que passaram do prazo sem conclusão.
- **Taxa de conclusão**: percentual de concluídos sobre os enviados, arredondado para número inteiro (ex.: **75%**).
- **Tempo médio até concluir**: média, em horas com uma casa decimal, entre o envio e a conclusão dos envelopes concluídos (ex.: **36,5 h**).
- Quando aparece **—**:
  - em **Taxa de conclusão**, nenhum envelope foi enviado no período;
  - em **Tempo médio até concluir**, nenhum envelope foi concluído no período.

Os rascunhos não aparecem em nenhum cartão.

## Gráfico "Utilização de envelopes"
- Mostra uma barra por dia do período escolhido, terminando no dia de hoje.
- Cada barra tem duas cores, explicadas na legenda:
  - **Enviados** (cor clara): envelopes enviados naquele dia.
  - **Concluídos** (cor escura, dentro da barra): quantos dos envelopes enviados naquele dia já estão concluídos.
- O envelope conta no **dia em que foi enviado**, não no dia em que foi concluído.
- A altura das barras é proporcional ao dia com mais envios no período.
- Ao passar o mouse sobre uma barra, aparece o detalhe do dia, no formato "data: X enviados, Y concluídos". A data aparece como ano-mês-dia.
- Dias sem envios aparecem sem barra.

## Exportar CSV
- O botão **Exportar CSV** baixa a planilha de envelopes.
- O período do arquivo nem sempre é igual ao escolhido na tela:
  - com **Últimos 7 dias** ou **Últimos 30 dias**, o arquivo traz os últimos 30 dias;
  - com **Últimos 90 dias**, o arquivo traz os últimos 6 meses;
  - com **Últimos 365 dias**, o arquivo traz os últimos 12 meses.
- O arquivo é pedido com todos os remetentes.

## Mensagens de erro e aviso
Esta tela não mostra mensagens de erro ou aviso próprias. Se algum indicador estiver com **—**, veja a explicação na seção dos cartões.

## Dúvidas comuns
- **"A soma dos cartões não bate com Enviados."** **Enviados** conta tudo o que foi enviado. Os demais cartões mostram a situação atual de cada envelope. Os números se sobrepõem e não precisam somar exatamente.
- **"Um envelope concluído esta semana não aparece."** Provavelmente ele foi criado antes do início do período escolhido. Aumente o período.
- **"Meu colega vê números maiores que os meus."** Só o administrador vê a conta inteira. Os demais perfis veem apenas os envelopes que eles mesmos enviaram.
- **"Escolhi 7 dias, mas o CSV veio com mais dados."** Com 7 dias, a exportação traz os últimos 30 dias. Veja a seção **Exportar CSV**.
- **"O tempo médio está em horas e o número é alto."** O valor é sempre em horas. Por exemplo, **48 h** equivale a 2 dias.
- **"Um dia antigo do gráfico mudou depois."** O gráfico mostra a situação atual. Se um envelope enviado naquele dia for concluído depois, a parte **Concluídos** daquele dia aumenta.
